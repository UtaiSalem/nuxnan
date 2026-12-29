<?php

namespace Tests\Feature\Wallet;

use App\Http\Resources\Play\PollResource;
use App\Models\Academy;
use App\Models\AcademyPost;
use App\Models\Course;
use App\Models\CourseMember;
use App\Models\CoursePost;
use App\Models\CoursePostComment;
use App\Models\CoursePostImage;
use App\Models\CoursePostImageComment;
use App\Models\DislikedPoll;
use App\Models\Lesson;
use App\Models\LessonComment;
use App\Models\LikedPoll;
use App\Models\PointsTransaction;
use App\Models\Poll;
use App\Models\Post;
use App\Models\PostComment;
use App\Models\PostImageComment;
use App\Models\Share;
use App\Models\ShareComment;
use App\Models\User;
use App\Services\PointsService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\AssertsPointsLedger;
use Tests\TestCase;

/**
 * ปุ่มถูกใจ/ไม่ถูกใจทุกหน้านอกฟีดหลักต้องมีแถวประวัติครบทั้งผู้กด เจ้าของ และระบบ
 */
class ReactionPointsLedgerTest extends TestCase
{
    use AssertsPointsLedger;
    use RefreshDatabase;

    /** ตารางถูกใจ, ตารางไม่ถูกใจ, รหัสตอบกลับเมื่อแต้มไม่พอ */
    private const SUBJECTS = [
        'course_post' => ['course_post_likes', 'course_post_dislikes', 200],
        'course_post_comment' => ['course_post_comment_likes', 'course_post_comment_dislikes', 200],
        'course_post_image' => ['course_post_image_likes', 'course_post_image_dislikes', 200],
        'course_post_image_comment' => ['course_post_image_comment_likes', 'course_post_image_comment_dislikes', 200],
        'lesson' => ['lesson_likes', 'lesson_dislikes', 200],
        'lesson_comment' => ['lesson_comment_likes', 'lesson_comment_dislikes', 200],
        'academy_post' => ['academy_post_likes', 'academy_post_dislikes', 422],
        'post_comment' => ['liked_post_comments', 'disliked_post_comments', 200],
        'post_image_comment' => ['post_image_comment_likes', 'post_image_comment_dislikes', 200],
        'poll' => ['liked_polls', 'disliked_polls', 422],
        'share' => ['share_likes', 'share_dislikes', 400],
    ];

    private User $platform;

    private User $owner;

    private User $payer;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();
        $this->platform = $this->member(1000, attributes: ['id' => 1]);
        $this->owner = $this->member(1000);
        $this->payer = $this->member(1000);
        $this->course = Course::factory()->create(['user_id' => $this->owner->id]);
        CourseMember::create(['course_id' => $this->course->id, 'user_id' => $this->payer->id, 'course_member_status' => 1, 'role' => 1, 'status' => 1]);
    }

    public static function subjects(): array
    {
        return array_combine(array_keys(self::SUBJECTS), array_map(fn ($name) => [$name], array_keys(self::SUBJECTS)));
    }

    /** @return array{Model, string} สิ่งที่ถูกกดและ URL ของมัน */
    private function target(string $subject): array
    {
        $by = ['user_id' => $this->owner->id];
        $post = fn () => Post::create($by + ['content' => 'โพสต์', 'privacy_settings' => 3, 'status' => 1]);
        $coursePost = fn () => CoursePost::create($by + ['course_id' => $this->course->id, 'content' => 'โพสต์', 'post_type' => 'questions', 'privacy_settings' => 3]);
        $courseImage = fn () => CoursePostImage::create(['course_post_id' => $coursePost()->id, 'filename' => 'a.jpg']);
        $lesson = fn () => Lesson::factory()->create($by + ['course_id' => $this->course->id]);

        $model = match ($subject) {
            'course_post' => $coursePost(),
            'course_post_comment' => CoursePostComment::create($by + ['course_post_id' => $coursePost()->id, 'content' => 'ความเห็น']),
            'course_post_image' => $courseImage(),
            'course_post_image_comment' => CoursePostImageComment::create($by + ['course_post_image_id' => $courseImage()->id, 'content' => 'ความเห็น']),
            'lesson' => $lesson(),
            'lesson_comment' => LessonComment::create($by + ['lesson_id' => $lesson()->id, 'content' => 'ความเห็น']),
            'academy_post' => AcademyPost::create($by + ['academy_id' => Academy::factory()->create($by)->id, 'content' => 'โพสต์']),
            'post_comment' => PostComment::create($by + ['post_id' => $post()->id, 'content' => 'ความเห็น']),
            'post_image_comment' => PostImageComment::create($by + ['post_image_id' => $post()->postImages()->create(['filename' => 'a.jpg'])->id, 'content' => 'ความเห็น']),
            'poll' => Poll::create($by + ['title' => 'โพล', 'start_date' => now(), 'end_date' => now()->addDay()]),
            'share' => Share::create($by + ['shareable_type' => Post::class, 'shareable_id' => $post()->id]),
        };
        $url = match ($subject) {
            'course_post' => "courses/{$this->course->id}/posts/{$model->id}",
            'course_post_comment' => "courses/posts/comments/{$model->id}",
            'course_post_image' => "courses/{$this->course->id}/posts/{$model->course_post_id}/images/{$model->id}",
            'course_post_image_comment' => "courses/posts/images/comments/{$model->id}",
            'lesson' => "courses/{$this->course->id}/lessons/{$model->id}",
            'lesson_comment' => "lessons/{$model->lesson_id}/comments/{$model->id}",
            'academy_post' => "academies/{$model->academy_id}/posts/{$model->id}",
            'post_comment' => "post_comments/{$model->id}",
            'post_image_comment' => "post_image_comments/{$model->id}",
            'poll' => "polls/{$model->id}",
            'share' => "shares/{$model->id}",
        };

        return [$model->fresh(), "/api/{$url}"];
    }

    private function press(string $url, string $button, ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->payer->fresh(), 'api')->postJson("{$url}/{$button}");
    }

    /** @return array{int, int} จำนวนถูกใจและไม่ถูกใจ ทั้งแถวและตัวนับต้องตรงกัน */
    private function counts(string $subject, Model $target): array
    {
        [$likes, $dislikes] = self::SUBJECTS[$subject];
        $target = $target->fresh();
        $rows = [DB::table($likes)->count(), DB::table($dislikes)->count()];
        $counters = match ($subject) {
            'lesson' => [$target->like_count, $target->dislike_count],
            // โพลไม่มีคอลัมน์ตัวนับ หน้าเว็บได้จำนวนจาก PollResource
            'poll' => array_slice(array_values((new PollResource($target))->resolve()['reaction_counts']), 0, 2),
            default => [$target->likes, $target->dislikes],
        };
        $this->assertSame($rows, array_map('intval', $counters));

        return $rows;
    }

    private function giveAwayAllBut(User $user, int $left): void
    {
        app(PointsService::class)->spend($user, $user->pp - $left, 'test_spend', metadata: ['seed' => true]);
    }

    #[DataProvider('subjects')]
    public function test_like_and_unlike_write_a_row_for_every_account(string $subject): void
    {
        [$target, $url] = $this->target($subject);
        $fee = $subject === 'academy_post' ? 0 : 12;

        $this->press($url, 'like')->assertOk()->assertJsonPath('success', true);

        $this->assertSame([1, 0], $this->counts($subject, $target));
        $this->assertRow($this->ledger($this->payer)->sole(), 'spend', 24, 1000, 976, "{$subject}_like");
        $this->assertRow($this->ledger($this->owner)->sole(), 'earn', 12, 1000, 1012, "{$subject}_like_reward");
        $this->assertSame($target->id, (int) $this->ledger($this->payer)->sole()->source_id);
        if ($fee) {
            $this->assertRow($this->ledger($this->platform)->sole(), 'earn', 12, 1000, 1012, 'feed_platform_fee');
        }

        $this->press($url, 'like')->assertOk()->assertJsonPath('success', true);

        $this->assertSame([0, 0], $this->counts($subject, $target));
        $this->assertRow($this->ledger($this->payer)->last(), 'spend', 12, 976, 964, "{$subject}_unlike");
        $this->assertPoints($this->payer, 964);
        $this->assertPoints($this->owner, 1012);
        $this->assertPoints($this->platform, 1000 + 2 * $fee);
    }

    #[DataProvider('subjects')]
    public function test_dislike_and_undislike_write_a_row_for_every_account(string $subject): void
    {
        [$target, $url] = $this->target($subject);
        $fee = $subject === 'academy_post' ? 0 : 12;
        $fine = in_array($subject, ['academy_post', 'share'], true) ? 0 : 12;

        $this->press($url, 'dislike')->assertOk()->assertJsonPath('success', true);

        $this->assertSame([0, 1], $this->counts($subject, $target));
        $this->assertRow($this->ledger($this->payer)->sole(), 'spend', 12, 1000, 988, "{$subject}_dislike");
        $this->assertRow($this->ledger($this->owner)->sole(), 'spend', 12, 1000, 988, "{$subject}_dislike_fine");
        $this->assertPoints($this->platform, 1000 + $fee + $fine);

        $this->press($url, 'dislike')->assertOk()->assertJsonPath('success', true);

        $this->assertSame([0, 0], $this->counts($subject, $target));
        $this->assertRow($this->ledger($this->payer)->last(), 'spend', 12, 988, 976, "{$subject}_undislike");
        $this->assertPoints($this->payer, 976);
        $this->assertPoints($this->owner, 988);
        $this->assertPoints($this->platform, 1000 + 2 * $fee + $fine);
    }

    #[DataProvider('subjects')]
    public function test_dislike_skips_the_fine_when_the_owner_cannot_afford_it(string $subject): void
    {
        [$target, $url] = $this->target($subject);
        $this->giveAwayAllBut($this->owner, 11);

        $this->press($url, 'dislike')->assertOk()->assertJsonPath('success', true);

        $this->assertSame([0, 1], $this->counts($subject, $target));
        $this->assertCount(0, $this->ledger($this->owner));
        $this->assertPoints($this->owner, 11);
        $this->assertPoints($this->payer, 988);
        $this->assertPoints($this->platform, $subject === 'academy_post' ? 1000 : 1012);
    }

    #[DataProvider('subjects')]
    public function test_switching_buttons_never_refunds(string $subject): void
    {
        [$target, $url] = $this->target($subject);
        // ความคิดเห็นใต้รูปคิดค่าสลับเพิ่ม 12 · รูปในรายวิชากดสองปุ่มพร้อมกันได้
        $switchFee = $subject === 'course_post_image_comment' ? 12 : 0;

        $this->press($url, 'like')->assertOk();
        $this->press($url, 'dislike')->assertOk();
        $this->assertSame([$subject === 'course_post_image' ? 1 : 0, 1], $this->counts($subject, $target));
        $this->assertPoints($this->payer, 1000 - 24 - 12 - $switchFee);

        if ($subject !== 'course_post_image') {
            $this->press($url, 'like')->assertOk();
            $this->assertSame([1, 0], $this->counts($subject, $target));
            $this->assertPoints($this->payer, 1000 - 24 - 12 - 24 - 2 * $switchFee);
            $this->assertPoints($this->owner, 1000 + 12 - 12 + 12);
        }
    }

    #[DataProvider('subjects')]
    public function test_insufficient_points_change_nothing(string $subject): void
    {
        [$target, $url] = $this->target($subject);
        $stale = $this->payer->fresh();
        $this->giveAwayAllBut($this->payer, 11);

        foreach (['like', 'dislike'] as $button) {
            foreach ([$this->payer->fresh(), clone $stale] as $user) {
                $response = $this->press($url, $button, $user)->assertStatus(self::SUBJECTS[$subject][2])->assertJsonPath('success', false);
                $this->assertStringNotContainsString('SQLSTATE', $response->json('message'));
            }
        }

        $this->assertSame([0, 0], $this->counts($subject, $target));
        $this->assertCount(0, $this->ledger($this->payer));
        $this->assertPoints($this->payer, 11);
        $this->assertPoints($this->owner, 1000);
        $this->assertPoints($this->platform, 1000);
    }

    #[DataProvider('subjects')]
    public function test_the_last_points_can_be_used(string $subject): void
    {
        [$target, $url] = $this->target($subject);
        // สองหน้านี้บังคับให้มีมากกว่า 24 แต้มมาแต่เดิม
        $strict = in_array($subject, ['course_post_image', 'course_post_image_comment'], true);
        $this->giveAwayAllBut($this->payer, 24);

        $this->press($url, 'like')->assertJsonPath('success', ! $strict);

        $this->assertSame([$strict ? 0 : 1, 0], $this->counts($subject, $target));
        $this->assertPoints($this->payer, $strict ? 24 : 0);
    }

    public function test_poll_buttons_return_the_numbers_to_show(): void
    {
        [$target, $url] = $this->target('poll');
        // ปุ่มของโพลอื่นต้องไม่ถูกนับรวม
        LikedPoll::create(['poll_id' => $this->target('poll')[0]->id, 'user_id' => $this->payer->id]);

        // คนกด, ปุ่ม, ถูกใจ, ไม่ถูกใจ, แต้มคงเหลือของคนกด
        foreach ([
            [$this->owner, 'like', 1, 0, 1000 - 24 + 12],
            [$this->payer, 'like', 2, 0, 1000 - 24],
            [$this->payer, 'dislike', 1, 1, 976 - 12],
            [$this->payer, 'dislike', 1, 0, 964 - 12],
        ] as [$user, $button, $likes, $dislikes, $balance]) {
            $this->press($url, $button, $user->fresh())->assertOk()
                ->assertJsonPath('poll.id', $target->id)
                ->assertJsonPath('poll.reaction_counts', ['likes' => $likes, 'dislikes' => $dislikes, 'comments' => 0])
                ->assertJsonPath('poll.user_reactions', ['is_liked' => $button === 'like', 'is_disliked' => $button === 'dislike' && $dislikes === 1])
                ->assertJsonPath('user_pp', $balance);
            $this->assertPoints($user, $balance);
            $this->assertSame($likes, LikedPoll::where('poll_id', $target->id)->count());
            $this->assertSame($dislikes, DislikedPoll::where('poll_id', $target->id)->count());
        }
    }

    public function test_switching_on_an_image_comment_needs_the_switch_fee_too(): void
    {
        [$target, $url] = $this->target('course_post_image_comment');
        $this->press($url, 'dislike')->assertOk();
        $this->giveAwayAllBut($this->payer->fresh(), 35);

        $this->press($url, 'like')->assertOk()->assertJsonPath('success', false);

        $this->assertSame([0, 1], $this->counts('course_post_image_comment', $target));
        $this->assertPoints($this->payer, 35);
    }

    public static function failingRows(): array
    {
        $cases = [];
        foreach (array_keys(self::SUBJECTS) as $subject) {
            $cases["{$subject} charge"] = [$subject, 'like', "{$subject}_like"];
            $cases["{$subject} reward"] = [$subject, 'like', "{$subject}_like_reward"];
            $cases["{$subject} fine"] = [$subject, 'dislike', "{$subject}_dislike_fine"];
        }

        return $cases;
    }

    #[DataProvider('failingRows')]
    public function test_a_failing_row_rolls_back_the_reaction_and_every_balance(string $subject, string $button, string $source): void
    {
        [$target, $url] = $this->target($subject);
        PointsTransaction::creating(function (PointsTransaction $row) use ($source) {
            if ($row->source_type === $source) {
                throw new \RuntimeException('points ledger write failed');
            }
        });

        $this->assertNotTrue($this->press($url, $button)->json('success'));

        $this->assertSame([0, 0], $this->counts($subject, $target));
        foreach ([$this->payer, $this->owner, $this->platform] as $user) {
            $this->assertCount(0, $this->ledger($user));
            $this->assertPoints($user, 1000);
        }
    }

    #[DataProvider('subjects')]
    public function test_suspended_accounts_are_still_charged_and_credited(string $subject): void
    {
        [, $url] = $this->target($subject);
        foreach ([$this->payer, $this->owner] as $user) {
            $user->forceFill(['points_suspended' => true])->save();
        }

        $this->press($url, 'like')->assertOk()->assertJsonPath('success', true);
        $this->assertPoints($this->payer, 976);
        $this->assertPoints($this->owner, 1012);

        $this->press($url, 'dislike')->assertOk()->assertJsonPath('success', true);
        $this->assertPoints($this->owner, 1000);
    }

    #[DataProvider('subjects')]
    public function test_reactions_lock_the_accounts_first(string $subject): void
    {
        [, $url] = $this->target($subject);

        $this->assertAccountsLockedBeforeAnyOtherRead(fn () => $this->press($url, 'like')->assertOk());
    }

    public function test_reacting_to_your_own_post_keeps_both_rows(): void
    {
        [, $url] = $this->target('course_post');

        $this->press($url, 'like', $this->owner->fresh())->assertOk()->assertJsonPath('success', true);

        [$charge, $reward] = $this->ledger($this->owner)->all();
        $this->assertRow($charge, 'spend', 24, 1000, 976, 'course_post_like');
        $this->assertRow($reward, 'earn', 12, 976, 988, 'course_post_like_reward');
        $this->assertPoints($this->owner, 988);
    }

    public function test_the_platform_account_can_react(): void
    {
        [, $url] = $this->target('post_comment');

        $this->press($url, 'like', $this->platform->fresh())->assertOk();
        $this->assertPoints($this->platform, 1000 - 24 + 12);

        $this->press($url, 'dislike', $this->platform->fresh())->assertOk();
        $this->assertPoints($this->platform, 988 - 12 + 12 + 12);
        $this->assertPoints($this->owner, 1000);
    }

    public function test_reacting_to_content_of_a_deleted_member_still_works(): void
    {
        [$target, $url] = $this->target('post_comment');
        $this->owner->delete();

        $this->press($url, 'like')->assertOk()->assertJsonPath('success', true);
        $this->press($url, 'dislike')->assertOk()->assertJsonPath('success', true);

        $this->assertSame([0, 1], $this->counts('post_comment', $target));
        $this->assertPoints($this->payer, 964);
        $this->assertPoints($this->platform, 1024);
        $this->assertSame(1000, (int) User::withTrashed()->find($this->owner->id)->pp);
    }

    // ---- ความคิดเห็นในแชร์: เสียแต้มตอนกด ได้คืนเต็มตอนยกเลิก ไม่มีส่วนแบ่ง ----

    private function shareComment(): ShareComment
    {
        return ShareComment::create(['share_id' => $this->target('share')[0]->id, 'user_id' => $this->owner->id, 'content' => 'ความเห็น']);
    }

    public static function shareCommentButtons(): array
    {
        return ['like' => ['like', 'likes', 24], 'dislike' => ['dislike', 'dislikes', 12]];
    }

    #[DataProvider('shareCommentButtons')]
    public function test_share_comment_reactions_are_charged_then_refunded(string $button, string $counter, int $cost): void
    {
        $comment = $this->shareComment();
        $url = "/api/share-comments/{$comment->id}";

        $this->press($url, $button)->assertOk()->assertJsonPath('pp', 1000 - $cost);
        $this->assertRow($this->ledger($this->payer)->sole(), 'spend', $cost, 1000, 1000 - $cost, "share_comment_{$button}");

        $this->press($url, $button)->assertOk()->assertJsonPath('pp', 1000);
        $this->assertCount(2, $this->ledger($this->payer));
        $this->assertRow($this->ledger($this->payer)->last(), 'refund', $cost, 1000 - $cost, 1000, "share_comment_un{$button}");

        $this->assertSame(1000, (int) $this->payer->fresh()->pp);
        $this->assertSame(0, $comment->fresh()->{$counter});
        $this->assertPoints($this->owner, 1000);
        $this->assertPoints($this->platform, 1000);
    }

    public function test_switching_on_a_share_comment_refunds_the_other_button_first(): void
    {
        $comment = $this->shareComment();
        $url = "/api/share-comments/{$comment->id}";

        $this->press($url, 'like')->assertJsonPath('pp', 976);
        $this->press($url, 'dislike')->assertJsonPath('pp', 988);
        $this->press($url, 'like')->assertJsonPath('pp', 976);

        $this->assertSame(
            ['share_comment_like', 'share_comment_unlike', 'share_comment_dislike', 'share_comment_undislike', 'share_comment_like'],
            $this->ledger($this->payer)->pluck('source_type')->all(),
        );
        $this->assertSame([1, 0], [$comment->fresh()->likes, $comment->fresh()->dislikes]);
    }

    public function test_share_comment_reactions_with_insufficient_points_change_nothing(): void
    {
        $comment = $this->shareComment();
        $url = "/api/share-comments/{$comment->id}";
        $this->press($url, 'dislike')->assertOk();
        $this->giveAwayAllBut($this->payer->fresh(), 11);

        // คืน 12 จากปุ่มเดิมแล้วมี 23 ยังไม่ถึง 24 การคืนต้องถูกย้อนกลับด้วย
        $this->press($url, 'like')->assertStatus(400)->assertJsonPath('message', 'คุณมีแต้มไม่เพียงพอ (ต้องการ 24 แต้ม)');

        $this->assertSame([0, 1], [$comment->fresh()->likes, $comment->fresh()->dislikes]);
        $this->assertCount(1, $this->ledger($this->payer));
        $this->assertPoints($this->payer, 11);
    }

    public static function shareCommentRows(): array
    {
        return ['charge' => ['spend', [0, 1], 988], 'refund' => ['refund', [0, 1], 988]];
    }

    #[DataProvider('shareCommentRows')]
    public function test_share_comment_reactions_roll_back_when_a_row_fails(string $type, array $counts, int $left): void
    {
        $comment = $this->shareComment();
        $url = "/api/share-comments/{$comment->id}";
        $this->press($url, 'dislike')->assertOk();
        $this->failPointsRow($type);

        $this->press($url, 'like')->assertStatus(500);

        $this->assertSame($counts, [$comment->fresh()->likes, $comment->fresh()->dislikes]);
        $this->assertCount(1, $this->ledger($this->payer));
        $this->assertPoints($this->payer, $left);
    }

    public function test_suspended_accounts_can_still_react_to_share_comments(): void
    {
        $url = "/api/share-comments/{$this->shareComment()->id}";
        $this->payer->forceFill(['points_suspended' => true])->save();

        $this->press($url, 'like')->assertOk()->assertJsonPath('pp', 976);
        $this->press($url, 'like')->assertOk()->assertJsonPath('pp', 1000);
    }
}
