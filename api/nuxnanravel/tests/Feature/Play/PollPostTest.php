<?php

namespace Tests\Feature\Play;

use App\Models\Activity;
use App\Models\Course;
use App\Models\CourseMember;
use App\Models\CoursePost;
use App\Models\CoursePostImageComment;
use App\Models\Poll;
use App\Models\PollComment;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * โพลที่แนบกับโพสต์ในฟีดและกระดานวิชา: ความเห็นเก่า จำนวนคนโหวตสูงสุด และการลบ
 */
class PollPostTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $voter;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        User::factory()->create(['id' => 1]);
        $this->owner = User::factory()->create(['pp' => 5000]);
        $this->voter = User::factory()->create(['pp' => 5000]);
        $this->owner->befriend($this->voter);
        $this->voter->acceptFriendRequest($this->owner);
        $this->course = Course::factory()->create(['user_id' => $this->owner->id]);
        CourseMember::create(['course_id' => $this->course->id, 'user_id' => $this->voter->id, 'course_member_status' => 1, 'role' => 1, 'status' => 1]);
    }

    public static function kinds(): array
    {
        return ['feed post' => ['feed'], 'course post' => ['course']];
    }

    private function as(User $user): static
    {
        return $this->actingAs($user->fresh(), 'api');
    }

    /** สร้างผ่าน API จริงของแต่ละหน้า */
    private function pollPost(string $kind, array $extra = []): Post|CoursePost
    {
        [$url, $question, $model] = $kind === 'feed'
            ? ['/api/posts', ['is_poll' => true, 'privacy_settings' => 3, 'poll_title' => 'เลือกอะไรดี'], Post::class]
            : ["/api/courses/{$this->course->id}/posts", ['poll_question' => 'เลือกอะไรดี'], CoursePost::class];
        $this->as($this->owner)->postJson($url, $extra + $question + ['content' => 'ข้อความของโพสต์', 'poll_options' => ['ก', 'ข']])->assertCreated();

        return $model::latest('id')->firstOrFail();
    }

    private function comment(Poll $poll, User $user): PollComment
    {
        return PollComment::create(['poll_id' => $poll->id, 'user_id' => $user->id, 'content' => 'ความเห็นของ '.$user->name]);
    }

    private function deletePoll(User $user, int $poll)
    {
        return $this->as($user)->deleteJson("/api/polls/{$poll}");
    }

    // ---- ความเห็นเก่าใต้โพล ----

    #[DataProvider('kinds')]
    public function test_the_newsfeed_sends_every_poll_comment_newest_first(string $kind): void
    {
        $poll = $this->pollPost($kind)->poll;
        $ids = collect(range(1, 5))->map(fn ($i) => $this->comment($poll, $i % 2 ? $this->voter : $this->owner)->id);

        $this->as($this->voter)->getJson('/api/newsfeed/activities')->assertOk()
            ->assertJsonCount(1, 'activities')
            ->assertJsonPath('activities.0.target_resource.poll.comments.*.id', $ids->reverse()->values()->all())
            ->assertJsonPath('activities.0.target_resource.poll.comments.0.user.id', $this->voter->id)
            ->assertJsonPath('activities.0.target_resource.poll.comments.1.user.name', $this->owner->name)
            ->assertJsonPath('activities.0.target_resource.poll.reaction_counts.comments', 5);
    }

    public function test_more_poll_comments_do_not_add_newsfeed_queries(): void
    {
        $poll = $this->pollPost('feed')->poll;
        $counts = [];
        foreach ([1, 6] as $more) {
            User::factory()->count($more)->create()->each(fn (User $user) => $this->comment($poll, $user));
            $this->as($this->voter);
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson('/api/newsfeed/activities')->assertOk();
            $counts[] = count(DB::getQueryLog());
            DB::disableQueryLog();
        }

        $this->assertSame($counts[0], $counts[1]);
    }

    /** บัญชีที่ลบแล้วไม่มีข้อมูลผู้ใช้ให้แสดง แต่ความเห็นยังนับอยู่ */
    public function test_a_comment_from_a_deleted_account_does_not_break_the_newsfeed(): void
    {
        $this->comment($this->pollPost('feed')->poll, $gone = User::factory()->create());
        $gone->delete();

        $this->as($this->voter)->getJson('/api/newsfeed/activities')->assertOk()
            ->assertJsonPath('activities.0.target_resource.poll.comments.0.user', null)
            ->assertJsonPath('activities.0.target_resource.poll.comments.0.content', 'ความเห็นของ '.$gone->name);
    }

    public function test_the_profile_feed_sends_poll_comments(): void
    {
        $poll = $this->pollPost('feed')->poll;
        $ids = [$this->comment($poll, $this->voter)->id, $this->comment($poll, $this->owner)->id];

        $this->as($this->voter)->getJson("/api/users/{$this->owner->id}/activities")->assertOk()
            ->assertJsonPath('activities.0.target_resource.poll.comments.*.id', array_reverse($ids));
    }

    /** คนที่เข้ากระดานวิชาไม่ได้ต้องไม่ได้ความเห็นใต้โพลจากหน้าโปรไฟล์ (ตัวโพสต์เองก็ไม่ได้ — ดู ProfileCoursePostsTest) */
    public function test_the_profile_feed_keeps_board_poll_comments_inside_the_course(): void
    {
        $comment = $this->comment($this->pollPost('course')->poll, $this->voter);
        $url = "/api/users/{$this->owner->id}/activities";

        foreach ([$this->voter, $this->owner] as $member) {
            $this->as($member)->getJson($url)->assertOk()->assertJsonPath('activities.0.target_resource.poll.comments.*.id', [$comment->id]);
        }
        $this->as(User::factory()->create())->getJson($url)->assertOk()->assertJsonMissingPath('activities.0.target_resource.poll.comments');
    }

    // ---- จำนวนคนโหวตสูงสุด ----

    #[DataProvider('kinds')]
    public function test_the_voter_limit_sets_the_prize_for_each_vote(string $kind): void
    {
        $poll = $this->pollPost($kind, ['poll_points_pool' => 1000, 'poll_max_votes' => 20])->poll;

        $this->assertSame([20, 50], [(int) $poll->max_votes, (int) $poll->points_per_vote]);
    }

    public function test_a_feed_poll_needs_room_for_at_least_one_voter(): void
    {
        $body = ['is_poll' => true, 'privacy_settings' => 3, 'poll_title' => 'เลือกอะไรดี', 'poll_options' => ['ก', 'ข'], 'poll_points_pool' => 1000];

        foreach ([0, 2.5] as $limit) {
            $this->as($this->owner)->postJson('/api/posts', $body + ['poll_max_votes' => $limit])->assertUnprocessable()
                ->assertJsonPath('errors.poll_max_votes.0', 'จำนวนคนโหวตสูงสุดต้องเป็นจำนวนเต็มตั้งแต่ 1 ขึ้นไป / Maximum votes must be a whole number of at least 1');
        }
        $this->assertSame(5000, (int) $this->owner->fresh()->pp);

        // เว้นว่างไว้ = ค่าตั้งต้นที่แสดงในช่อง
        $this->as($this->owner)->postJson('/api/posts', $body + ['poll_max_votes' => ''])->assertCreated();
        $this->assertSame(100, (int) Poll::sole()->max_votes);
    }

    // ---- แต้มรางวัลต้องพอแจกทุกคน ----

    /** ทุกทางที่สร้างโพลได้ */
    public static function pollForms(): array
    {
        return self::kinds() + ['poll on its own' => ['poll']];
    }

    private function createPoll(string $form, int $prize, ?int $voters): TestResponse
    {
        [$url, $prefix, $body] = match ($form) {
            'feed' => ['/api/posts', 'poll_', ['is_poll' => true, 'privacy_settings' => 3, 'poll_title' => 'เลือกอะไรดี', 'poll_options' => ['ก', 'ข']]],
            'course' => ["/api/courses/{$this->course->id}/posts", 'poll_', ['poll_question' => 'เลือกอะไรดี', 'poll_options' => ['ก', 'ข']]],
            'poll' => ['/api/polls', '', ['question' => 'เลือกอะไรดี', 'options' => ['ก', 'ข'], 'duration' => 24]],
        };

        return $this->as($this->owner)->postJson($url, $body + [$prefix.'points_pool' => $prize] + ($voters === null ? [] : [$prefix.'max_votes' => $voters]));
    }

    #[DataProvider('pollForms')]
    public function test_a_prize_that_leaves_voters_with_nothing_is_refused(string $form): void
    {
        $field = $form === 'poll' ? 'points_pool' : 'poll_points_pool';

        // ไม่ได้ส่งจำนวนคนโหวต = 100 คน
        foreach ([[19, 20], [99, null]] as [$prize, $voters]) {
            $message = $this->createPoll($form, $prize, $voters)->assertUnprocessable()->json("errors.{$field}.0");
            $this->assertStringStartsWith("แต้มรางวัล {$prize} แต้มไม่พอแจกคนโหวต ".($voters ?? 100).' คน', $message);
        }
        $this->assertDatabaseCount('polls', 0);
        $this->assertSame(5000, (int) $this->owner->fresh()->pp);
    }

    public static function fairPrizes(): array
    {
        $cases = [];
        foreach (self::pollForms() as $name => [$form]) {
            $cases["{$name}, one point each"] = [$form, 20, 1];
            $cases["{$name}, no prize"] = [$form, 0, 0];
        }

        return $cases;
    }

    #[DataProvider('fairPrizes')]
    public function test_a_prize_for_every_voter_or_no_prize_is_accepted(string $form, int $prize, int $each): void
    {
        $this->createPoll($form, $prize, 20)->assertCreated();

        $this->assertSame([$prize, $each], [(int) Poll::sole()->points_pool, (int) Poll::sole()->points_per_vote]);
    }

    /** แต้มรางวัลที่ส่งมาโดยไม่ได้สร้างโพลถูกละไว้เหมือนเดิม โพสต์ต้องไม่ถูกปฏิเสธ */
    #[DataProvider('kinds')]
    public function test_a_small_prize_without_a_poll_does_not_block_the_post(string $kind): void
    {
        $body = ['content' => 'โพสต์ธรรมดา', 'privacy_settings' => 3, 'is_poll' => false, 'poll_points_pool' => 5];

        $this->as($this->owner)->postJson($kind === 'feed' ? '/api/posts' : "/api/courses/{$this->course->id}/posts", $body)->assertCreated();

        $this->assertDatabaseCount('polls', 0);
    }

    // ---- ลบโพล ----

    #[DataProvider('kinds')]
    public function test_deleting_a_poll_deletes_the_post_that_carries_it(string $kind): void
    {
        $post = $this->pollPost($kind);
        $keep = $this->pollPost($kind === 'feed' ? 'course' : 'feed');
        [$images, $comments, $folder] = $kind === 'feed'
            ? [$post->postImages(), $post->postComments(), 'images/posts']
            : [$post->post_images(), $post->post_comments(), 'images/courses/posts'];
        $image = $images->create(['filename' => 'poll.jpg']);
        $comment = $comments->create(['user_id' => $this->voter->id, 'content' => 'ความเห็นใต้โพสต์']);
        $pollComment = $this->comment($post->poll, $this->voter);
        Storage::disk('public')->put("{$folder}/poll.jpg", 'x');

        $this->deletePoll($this->owner, $post->poll_id)->assertOk()->assertJsonPath('success', true);

        foreach ([$post, $image, $comment, $pollComment] as $row) {
            $this->assertModelMissing($row);
        }
        $this->assertDatabaseMissing('polls', ['id' => $post->poll_id]);
        $this->assertDatabaseMissing('question_options', ['optionable_type' => Poll::class, 'optionable_id' => $post->poll_id]);
        Storage::disk('public')->assertMissing("{$folder}/poll.jpg");

        // โพลอีกใบของคนเดียวกันต้องอยู่ครบ
        $this->assertSame($keep->poll_id, $keep->fresh()->poll_id);
        $this->as($this->voter)->getJson('/api/newsfeed/activities')->assertOk()
            ->assertJsonPath('activities.*.target_resource.id', [$keep->id]);
    }

    /** API รับ poll_id ของคนอื่นได้ โพสต์ที่ไม่ใช่ของเจ้าของโพลจึงห้ามหายตาม */
    public function test_deleting_a_poll_only_detaches_it_from_other_peoples_posts(): void
    {
        $post = $this->pollPost('feed');
        $this->as($this->voter)->postJson('/api/posts', ['content' => 'ชวนโหวต', 'privacy_settings' => 3, 'poll_id' => $post->poll_id])->assertCreated();
        $other = Post::where('user_id', $this->voter->id)->sole();

        $this->deletePoll($this->owner, $post->poll_id)->assertOk();

        $this->assertModelMissing($post);
        $this->assertSame([null, 'ชวนโหวต'], [$other->fresh()->poll_id, $other->fresh()->content]);
        $this->assertSame(1, Activity::where('activityable_type', Post::class)->where('activityable_id', $other->id)->count());
    }

    #[DataProvider('kinds')]
    public function test_only_the_owner_deletes_a_poll_and_its_post(string $kind): void
    {
        $post = $this->pollPost($kind);

        $this->deletePoll($this->voter, $post->poll_id)->assertForbidden();

        $this->assertModelExists($post);
        $this->assertSame($post->poll_id, $post->fresh()->poll_id);
    }

    /** ลบไม่สำเร็จต้องเหลือครบทั้งโพลและโพสต์ */
    #[DataProvider('kinds')]
    public function test_a_failed_delete_keeps_the_poll_and_the_post(string $kind): void
    {
        $post = $this->pollPost($kind);
        $comment = $this->comment($post->poll, $this->voter);
        $post::deleting(fn () => throw new \RuntimeException('post delete failed'));

        $this->deletePoll($this->owner, $post->poll_id)->assertStatus(500);

        foreach ([$post, $post->poll, $comment, $post->activity] as $row) {
            $this->assertModelExists($row);
        }
        $this->assertSame(2, $post->poll->options()->count());
    }

    /** เส้นทางลบโพสต์ของกระดานวิชาใช้ขั้นตอนลบชุดเดียวกัน */
    public function test_a_course_post_is_deleted_with_everything_under_it(): void
    {
        $post = $this->pollPost('course');
        $image = $post->post_images()->create(['filename' => 'board.jpg']);
        $imageComment = CoursePostImageComment::forceCreate(['course_post_image_id' => $image->id, 'user_id' => $this->voter->id, 'content' => 'ใต้รูป']);
        $image->postImageLikes()->attach($this->voter->id);
        $post->post_likes()->forceCreate(['user_id' => $this->voter->id]);
        $comment = $post->post_comments()->create(['user_id' => $this->voter->id, 'content' => 'ใต้โพสต์']);
        $comment->comment_likes()->attach($this->owner->id);
        Storage::disk('public')->put('images/courses/posts/board.jpg', 'x');

        $this->as($this->voter)->deleteJson("/api/courses/{$this->course->id}/posts/{$post->id}")->assertForbidden();
        $this->as($this->owner)->deleteJson("/api/courses/{$this->course->id}/posts/{$post->id}")->assertOk()->assertJsonPath('success', true);

        foreach ([$post, $image, $imageComment, $comment] as $row) {
            $this->assertModelMissing($row);
        }
        foreach (['course_post_likes', 'course_post_image_likes', 'course_post_comment_likes'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertDatabaseMissing('activities', ['activityable_type' => CoursePost::class, 'activityable_id' => $post->id]);
        Storage::disk('public')->assertMissing('images/courses/posts/board.jpg');
    }
}
