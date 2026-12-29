<?php

namespace Tests\Feature\Wallet;

use App\Models\Academy;
use App\Models\AcademyPost;
use App\Models\Course;
use App\Models\CourseMember;
use App\Models\CoursePost;
use App\Models\PointsTransaction;
use App\Models\Poll;
use App\Models\PollVote;
use App\Models\Post;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\User;
use App\Services\PointsService;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\AssertsPointsLedger;
use Tests\TestCase;

/**
 * ค่าแชร์ ค่าสร้างโพสต์ โพล และโรงเรียน รวมถึงแต้มรางวัลโพล ต้องมีแถวประวัติคู่กับยอดที่เปลี่ยน
 */
class ContentPointsLedgerTest extends TestCase
{
    use AssertsPointsLedger;
    use RefreshDatabase;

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

    private function as(User $user): static
    {
        return $this->actingAs($user->fresh(), 'api');
    }

    private function giveAwayAllBut(User $user, int $left): void
    {
        app(PointsService::class)->spend($user, $user->pp - $left, 'test_spend', metadata: ['seed' => true]);
    }

    private function failSource(string $source): void
    {
        PointsTransaction::creating(function (PointsTransaction $row) use ($source) {
            if ($row->source_type === $source) {
                throw new \RuntimeException('points ledger write failed');
            }
        });
    }

    // ---- แชร์ (36 แต้ม เจ้าของได้ 18) ----

    public static function shareRoutes(): array
    {
        // เส้นทาง, ชนิดโพสต์, source_type, ระบบได้
        return [
            'post' => ['post', Post::class, 'post_share', 18],
            'course post' => ['course', CoursePost::class, 'course_post_share', 18],
            'generic post' => ['generic', Post::class, 'post_share', 0],
            'generic course post' => ['generic', CoursePost::class, 'course_post_share', 0],
            'generic academy post' => ['generic', AcademyPost::class, 'academy_post_share', 0],
        ];
    }

    private function shareable(string $class): Post|CoursePost|AcademyPost
    {
        $by = ['user_id' => $this->owner->id, 'content' => 'โพสต์', 'privacy_settings' => 3];

        return match ($class) {
            Post::class => Post::create($by + ['status' => 1]),
            CoursePost::class => CoursePost::create($by + ['course_id' => $this->course->id, 'post_type' => 'questions']),
            AcademyPost::class => AcademyPost::create($by + ['academy_id' => Academy::factory()->create(['user_id' => $this->owner->id])->id]),
        };
    }

    private function share(string $route, Post|CoursePost|AcademyPost $post, ?User $as = null): TestResponse
    {
        $this->actingAs($as ?? $this->payer->fresh(), 'api');

        return match ($route) {
            'post' => $this->postJson("/api/posts/{$post->id}/share"),
            'course' => $this->postJson("/api/courses/{$this->course->id}/posts/{$post->id}/share"),
            'generic' => $this->postJson('/api/shares', ['shareable_type' => class_basename($post), 'shareable_id' => $post->id]),
        };
    }

    #[DataProvider('shareRoutes')]
    public function test_sharing_writes_a_row_for_every_account(string $route, string $class, string $source, int $fee): void
    {
        $post = $this->shareable($class);

        $this->share($route, $post)->assertOk()->assertJsonPath('user_points', 964);

        $row = $this->ledger($this->payer)->sole();
        $this->assertRow($row, 'spend', 36, 1000, 964, $source);
        $this->assertSame($post->id, (int) $row->source_id);
        $this->assertRow($this->ledger($this->owner)->sole(), 'earn', 18, 1000, 1018, "{$source}_reward");
        $this->assertPoints($this->payer, 964);
        $this->assertPoints($this->owner, 1018);
        $this->assertPoints($this->platform, 1000 + $fee);
        $this->assertSame(1, $post->fresh()->shares);

        $this->share($route, $post)->assertStatus(400);
        $this->assertPoints($this->payer, 964);
    }

    #[DataProvider('shareRoutes')]
    public function test_sharing_locks_the_accounts_first(string $route, string $class): void
    {
        $post = $this->shareable($class);

        $this->assertAccountsLockedBeforeAnyOtherRead(fn () => $this->share($route, $post)->assertOk());
    }

    #[DataProvider('shareRoutes')]
    public function test_sharing_with_insufficient_points_changes_nothing(string $route, string $class): void
    {
        $post = $this->shareable($class);
        $stale = $this->payer->fresh();
        $this->giveAwayAllBut($this->payer, 35);

        foreach ([$this->payer->fresh(), $stale] as $user) {
            $response = $this->share($route, $post, $user)->assertStatus(400);
            $this->assertStringContainsString('35 แต้ม', $response->json('message'));
        }

        $this->assertDatabaseCount('shares', 0);
        $this->assertCount(0, $this->ledger($this->payer));
        $this->assertPoints($this->payer, 35);
        $this->assertPoints($this->owner, 1000);
    }

    #[DataProvider('shareRoutes')]
    public function test_sharing_rolls_back_when_a_row_fails(string $route, string $class, string $source): void
    {
        $post = $this->shareable($class);
        $this->failSource("{$source}_reward");

        $this->share($route, $post)->assertStatus(500);

        $this->assertDatabaseCount('shares', 0);
        $this->assertSame(0, (int) $post->fresh()->shares);
        $this->assertCount(0, $this->ledger($this->payer));
        $this->assertPoints($this->payer, 1000);
        $this->assertPoints($this->owner, 1000);
        $this->assertPoints($this->platform, 1000);
    }

    #[DataProvider('shareRoutes')]
    public function test_suspended_accounts_can_still_share_and_be_credited(string $route, string $class): void
    {
        $post = $this->shareable($class);
        foreach ([$this->payer, $this->owner] as $user) {
            $user->forceFill(['points_suspended' => true])->save();
        }

        $this->share($route, $post)->assertOk();

        $this->assertPoints($this->payer, 964);
        $this->assertPoints($this->owner, 1018);
    }

    // ---- สร้างโพสต์และโพล (180 แต้ม + แต้มรางวัลโพล) ----

    public static function prizeCreations(): array
    {
        return array_filter(self::creations(), fn (array $case) => $case[3]);
    }

    public static function creations(): array
    {
        // หน้า, source_type, ตาราง, ใส่แต้มรางวัลโพลได้
        return [
            'course post' => ['course', 'course_post_create', 'course_posts', true],
            'academy post' => ['academy', 'academy_post_create', 'academy_posts', false],
            'poll' => ['poll', 'poll_create', 'polls', true],
        ];
    }

    private function publish(string $page, int $pool = 0, ?User $as = null): TestResponse
    {
        $this->actingAs($as ?? $this->payer->fresh(), 'api');
        $academy = $page === 'academy' ? (Academy::first() ?? Academy::factory()->create(['user_id' => $this->owner->id])) : null;

        return match ($page) {
            'course' => $this->postJson("/api/courses/{$this->course->id}/posts", ['content' => 'โพสต์ใหม่'] + ($pool ? [
                'poll_question' => 'เลือกอะไรดี', 'poll_options' => ['ก', 'ข'], 'poll_points_pool' => $pool, 'poll_max_votes' => 10,
            ] : [])),
            'academy' => $this->postJson("/api/academies/{$academy->id}/posts", ['content' => 'โพสต์ใหม่']),
            'poll' => $this->postJson('/api/polls', ['question' => 'เลือกอะไรดี', 'options' => ['ก', 'ข'], 'duration' => 24, 'points_pool' => $pool, 'max_votes' => 10]),
        };
    }

    #[DataProvider('creations')]
    public function test_publishing_writes_a_row(string $page, string $source, string $table): void
    {
        $this->publish($page)->assertSuccessful()->assertJsonPath('success', true);

        $row = $this->ledger($this->payer)->sole();
        $this->assertRow($row, 'spend', 180, 1000, 820, $source);
        $this->assertDatabaseHas($table, ['id' => $row->source_id, 'user_id' => $this->payer->id]);
        $this->assertPoints($this->payer, 820);
    }

    #[DataProvider('prizeCreations')]
    public function test_a_poll_prize_gets_its_own_row(string $page, string $source): void
    {
        $this->publish($page, 500)->assertSuccessful();

        [$fee, $prize] = $this->ledger($this->payer)->all();
        $this->assertRow($fee, 'spend', 180, 1000, 820, $source);
        $this->assertRow($prize, 'spend', 500, 820, 320, 'poll_points_pool');
        $this->assertSame(500, Poll::findOrFail($prize->source_id)->points_pool);
        $this->assertPoints($this->payer, 320);
    }

    #[DataProvider('creations')]
    public function test_publishing_with_insufficient_points_changes_nothing(string $page, string $source, string $table, bool $hasPool): void
    {
        $stale = $this->payer->fresh();
        $this->giveAwayAllBut($this->payer, $hasPool ? 679 : 179);

        foreach ([$this->payer->fresh(), $stale] as $user) {
            $this->publish($page, $hasPool ? 500 : 0, $user)->assertForbidden()->assertJsonPath('success', false);
        }

        $this->assertDatabaseCount($table, 0);
        $this->assertDatabaseCount('activities', 0);
        $this->assertCount(0, $this->ledger($this->payer));
        $this->assertPoints($this->payer, $hasPool ? 679 : 179);
    }

    #[DataProvider('creations')]
    public function test_publishing_rolls_back_when_a_row_fails(string $page, string $source, string $table, bool $hasPool): void
    {
        $this->failSource($hasPool ? 'poll_points_pool' : $source);

        $this->publish($page, $hasPool ? 500 : 0)->assertStatus(500);

        $this->assertDatabaseCount($table, 0);
        $this->assertDatabaseCount('polls', 0);
        $this->assertDatabaseCount('activities', 0);
        $this->assertCount(0, $this->ledger($this->payer));
        $this->assertPoints($this->payer, 1000);
    }

    #[DataProvider('creations')]
    public function test_suspended_accounts_can_still_publish(string $page): void
    {
        $this->payer->forceFill(['points_suspended' => true])->save();

        $this->publish($page)->assertSuccessful();

        $this->assertPoints($this->payer, 820);
    }

    public static function prizesWithoutAPoll(): array
    {
        return [
            'no question' => [[]],
            'blank question' => [['poll_question' => ' ', 'poll_options' => ['ก', 'ข']]],
            'one option' => [['poll_question' => 'เลือกอะไรดี', 'poll_options' => ['ก']]],
        ];
    }

    #[DataProvider('prizesWithoutAPoll')]
    public function test_a_prize_without_a_poll_is_not_charged(array $poll): void
    {
        // มีพอค่าโพสต์พอดี: แต้มรางวัลต้องไม่ถูกหัก และไม่ถูกนับว่าต้องมี
        $this->giveAwayAllBut($this->payer, 180);

        $this->as($this->payer)->postJson("/api/courses/{$this->course->id}/posts", ['content' => 'โพสต์ใหม่', 'poll_points_pool' => 500] + $poll)->assertCreated();

        $this->assertRow($this->ledger($this->payer)->sole(), 'spend', 180, 180, 0, 'course_post_create');
        $this->assertDatabaseCount('polls', 0);
        $this->assertPoints($this->payer, 0);
    }

    public function test_a_course_poll_needs_room_for_at_least_one_voter(): void
    {
        $body = ['content' => 'โพสต์ใหม่', 'poll_question' => 'เลือกอะไรดี', 'poll_options' => ['ก', 'ข'], 'poll_points_pool' => 500];

        $this->as($this->payer)->postJson("/api/courses/{$this->course->id}/posts", $body + ['poll_max_votes' => 0])->assertJsonValidationErrors('poll_max_votes');
        $this->assertPoints($this->payer, 1000);

        // ช่องว่างใช้ค่าเริ่มต้น 100 คน
        $this->as($this->payer)->postJson("/api/courses/{$this->course->id}/posts", $body + ['poll_max_votes' => ''])->assertCreated();
        $this->assertSame([100, 5], [Poll::sole()->max_votes, Poll::sole()->points_per_vote]);
    }

    public function test_a_newsfeed_poll_prize_gets_its_own_row(): void
    {
        $body = ['content' => 'โพลในฟีด', 'privacy_settings' => 3, 'is_poll' => true, 'poll_title' => 'เลือกอะไรดี', 'poll_options' => ['ก', 'ข'], 'poll_points_pool' => 100];

        $this->as($this->payer)->postJson('/api/posts', $body)->assertCreated()->assertJsonPath('user_pp', 420);

        [$fee, $prize] = $this->ledger($this->payer)->all();
        $this->assertRow($fee, 'spend', 480, 1000, 520, 'feed_post_create');
        $this->assertRow($prize, 'spend', 100, 520, 420, 'poll_points_pool');
        $this->assertPoints($this->payer, 420);

        $this->failSource('poll_points_pool');
        $this->as($this->owner)->postJson('/api/posts', $body)->assertStatus(500);
        $this->assertDatabaseCount('posts', 1);
        $this->assertDatabaseCount('polls', 1);
        $this->assertPoints($this->owner, 1000);
    }

    // ---- โหวตโพล ----

    private function vote(Poll $poll, User $user, int $option = 0): TestResponse
    {
        return $this->as($user)->postJson('/api/polls/vote', ['poll_id' => $poll->id, 'option_id' => $poll->options()->where('position', $option)->sole()->id]);
    }

    private function poll(int $pool, int $perVote, array $attributes = []): Poll
    {
        $poll = Poll::create($attributes + [
            'user_id' => $this->owner->id, 'title' => 'โพลชิงแต้ม', 'start_date' => now(), 'end_date' => now()->addDay(),
            'points_pool' => $pool, 'points_per_vote' => $perVote, 'max_votes' => 10,
        ]);
        $poll->options()->createMany([['text' => 'ก', 'position' => 0], ['text' => 'ข', 'position' => 1]]);

        return $poll->fresh();
    }

    /** ตัวเลขที่ API ส่งต้องตรงกับแถวจริงใน poll_votes */
    private function assertVotes(Poll $poll, TestResponse $response, array $votes, array $percentages): void
    {
        $rows = $poll->options()->orderBy('position')->get()->map(fn ($option) => PollVote::where('poll_option_id', $option->id)->count())->all();
        $this->assertSame($votes, $rows);
        $response->assertOk()
            ->assertJsonPath('poll.options.*.votes', $votes)
            ->assertJsonPath('poll.options.*.percentage', $percentages)
            ->assertJsonPath('poll.total_votes', array_sum($votes));
        $this->assertSame(array_sum($votes), (int) $poll->fresh()->total_votes);
        $this->assertSame((int) PollVote::where('poll_id', $poll->id)->sum('points_earned'), $poll->fresh()->points_distributed);
    }

    /** จำลองโหวตของคนอื่นที่บันทึกเสร็จระหว่างที่คำขอนี้เพิ่งเปิด transaction และกำลังรอล็อก */
    private function voteLandsWhileWaiting(Poll $poll, User $user, int $earned): void
    {
        $done = false;
        Event::listen(TransactionBeginning::class, function () use (&$done, $poll, $user, $earned) {
            if ($done) {
                return;
            }
            $done = true;
            PollVote::create(['poll_id' => $poll->id, 'poll_option_id' => $poll->options()->first()->id, 'user_id' => $user->id, 'points_earned' => $earned]);
            Poll::whereKey($poll->id)->update(['points_distributed' => $earned, 'total_votes' => 1]);
        });
    }

    public function test_voting_returns_the_numbers_to_show(): void
    {
        $poll = $this->poll(100, 10);

        $this->assertVotes($poll, $this->vote($poll, $this->payer, 1), [0, 1], [0, 100]);
        $this->assertVotes($poll, $this->vote($poll, $this->owner), [1, 1], [50, 50]);
        $last = $this->vote($poll, $this->platform);
        $this->assertVotes($poll, $last, [2, 1], [67, 33]);

        $last->assertJsonPath('poll.user_voted', true)
            ->assertJsonPath('poll.options.*.is_user_vote', [true, false])
            ->assertJsonPath('poll.points_distributed', 30);
    }

    public function test_voting_stops_at_the_voter_limit(): void
    {
        $poll = $this->poll(100, 50, ['max_votes' => 2]);
        $this->vote($poll, $this->payer)->assertOk();
        $this->vote($poll, $this->owner)->assertOk();

        $this->vote($poll, $this->platform)->assertStatus(422)->assertJsonPath('message', 'โพลนี้มีผู้โหวตครบจำนวนแล้ว');

        $this->assertDatabaseCount('poll_votes', 2);
        $this->assertPoints($this->platform, 1000);
    }

    public function test_a_vote_that_lands_first_uses_up_the_pool(): void
    {
        $poll = $this->poll(70, 50);
        $this->voteLandsWhileWaiting($poll, $this->owner, 50);

        $response = $this->vote($poll, $this->payer, 1)->assertOk()->assertJsonPath('points_earned', 20);

        $this->assertVotes($poll, $response, [1, 1], [50, 50]);
        $this->assertSame(70, $poll->fresh()->points_distributed);
        $this->assertPoints($this->payer, 1020);
    }

    public function test_a_vote_that_lands_first_takes_the_last_place(): void
    {
        $poll = $this->poll(70, 50, ['max_votes' => 1]);
        $this->voteLandsWhileWaiting($poll, $this->owner, 50);

        $this->vote($poll, $this->payer)->assertStatus(422);

        $this->assertDatabaseCount('poll_votes', 1);
        $this->assertSame(50, $poll->fresh()->points_distributed);
        $this->assertPoints($this->payer, 1000);
    }

    public function test_voting_locks_the_account_then_the_poll(): void
    {
        $poll = $this->poll(70, 50);

        $reads = $this->assertAccountsLockedBeforeAnyOtherRead(fn () => $this->vote($poll, $this->payer)->assertOk());

        $this->assertStringStartsWith('select * from "polls" where "polls"."id" = ?', $reads[1]);
        if (DB::getDriverName() === 'mysql') {
            $this->assertStringEndsWith('for update', $reads[1]);
        }
    }

    public function test_an_ended_poll_or_an_option_from_elsewhere_is_rejected(): void
    {
        $ended = $this->poll(70, 50, ['end_date' => now()->subMinute()]);
        $this->vote($ended, $this->payer)->assertStatus(422)->assertJsonPath('message', 'โพลนี้สิ้นสุดแล้ว');

        $examOption = QuestionOption::create(['optionable_type' => Question::class, 'optionable_id' => 1, 'text' => 'ตัวเลือกข้อสอบ']);
        foreach ([$examOption->id, $ended->options()->first()->id] as $option) {
            $this->as($this->payer)->postJson('/api/polls/vote', ['poll_id' => $this->poll(70, 50)->id, 'option_id' => $option])->assertStatus(422);
        }

        $this->assertDatabaseCount('poll_votes', 0);
        $this->assertPoints($this->payer, 1000);
    }

    public function test_voting_credits_the_prize_until_the_pool_runs_out(): void
    {
        $poll = $this->poll(70, 50);

        $this->vote($poll, $this->payer)->assertOk()->assertJsonPath('points_earned', 50);
        $this->assertRow($this->ledger($this->payer)->sole(), 'earn', 50, 1000, 1050, 'poll_vote_reward');
        $this->assertSame($poll->id, (int) $this->ledger($this->payer)->sole()->source_id);
        $this->vote($poll, $this->payer)->assertStatus(422);
        $this->assertPoints($this->payer, 1050);

        $this->vote($poll, $this->owner)->assertOk()->assertJsonPath('points_earned', 20);
        $this->assertPoints($this->owner, 1020);

        $this->vote($poll, $this->platform)->assertOk()->assertJsonPath('points_earned', 0);
        $this->assertCount(0, $this->ledger($this->platform));
        $this->assertSame(70, $poll->fresh()->points_distributed);
    }

    public function test_voting_rolls_back_when_the_row_fails(): void
    {
        $poll = $this->poll(70, 50);
        $this->failSource('poll_vote_reward');

        $this->vote($poll, $this->payer)->assertStatus(500);

        $this->assertDatabaseCount('poll_votes', 0);
        $this->assertSame(0, $poll->fresh()->points_distributed);
        $this->assertPoints($this->payer, 1000);
    }

    public function test_suspended_voters_are_still_credited(): void
    {
        $this->payer->forceFill(['points_suspended' => true])->save();

        $this->vote($this->poll(70, 50), $this->payer)->assertOk()->assertJsonPath('points_earned', 50);

        $this->assertPoints($this->payer, 1050);
    }

    // ---- สร้างโรงเรียน (ต้องมี 1,000,000 หัก 860,000) ----

    private function createAcademy(User $user): TestResponse
    {
        return $this->actingAs($user, 'api')->postJson('/api/academies', [
            'name' => 'โรงเรียนทดสอบ', 'slogan' => 'คำขวัญ', 'address' => 'ที่อยู่', 'autoAcceptMember' => 'true', 'membershipFees' => 0,
        ]);
    }

    public function test_creating_an_academy_writes_a_row(): void
    {
        $founder = $this->member(1000000);
        $founder->forceFill(['points_suspended' => true])->save();

        $id = $this->createAcademy($founder->fresh())->assertOk()->assertJsonPath('success', true)->json('academy');

        $row = $this->ledger($founder)->sole();
        $this->assertRow($row, 'spend', 860000, 1000000, 140000, 'academy_create');
        $this->assertSame($id, (int) $row->source_id);
        $this->assertPoints($founder, 140000);
        $this->assertSame('open', Academy::findOrFail($id)->academySetting->join_mode);
    }

    public function test_creating_an_academy_with_insufficient_points_changes_nothing(): void
    {
        $founder = $this->member(1000000);
        $stale = $founder->fresh();
        $this->giveAwayAllBut($founder, 999999);

        foreach ([$founder->fresh(), $stale] as $user) {
            $this->createAcademy($user)->assertOk()->assertJsonPath('success', false);
        }

        $this->assertDatabaseCount('academies', 0);
        $this->assertPoints($founder, 999999);
    }

    public function test_creating_an_academy_rolls_back_when_the_row_fails(): void
    {
        $founder = $this->member(1000000);
        $this->failSource('academy_create');

        $this->createAcademy($founder)->assertStatus(500);

        $this->assertDatabaseCount('academies', 0);
        $this->assertDatabaseCount('academy_settings', 0);
        $this->assertPoints($founder, 1000000);
    }
}
