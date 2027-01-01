<?php

namespace Tests\Feature\Feed;

use App\Http\Resources\Learn\Academy\AcademyPostResource;
use App\Models\AcademyPost;
use App\Models\CoursePost;
use App\Models\DonateRecipient;
use App\Models\Post;
use App\Models\Share;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class NewsfeedEndpointTest extends TestCase
{
    use RefreshDatabase;

    private User $viewer;

    private User $friend;

    protected function setUp(): void
    {
        parent::setUp();
        $this->viewer = User::factory()->create();
        $this->friend = User::factory()->create();
        $this->friendship($this->viewer, $this->friend, 'accepted');
    }

    private function insert(string $table, array $attributes): int
    {
        return DB::table($table)->insertGetId($attributes + ['created_at' => now(), 'updated_at' => now()]);
    }

    private function friendship(User $sender, User $recipient, string $status): void
    {
        $this->insert('friendships', [
            'sender_type' => User::class, 'sender_id' => $sender->id,
            'recipient_type' => User::class, 'recipient_id' => $recipient->id, 'status' => $status,
        ]);
    }

    private function course(User $owner, ?User $instructor = null): int
    {
        return $this->insert('courses', [
            'user_id' => $owner->id, 'instructor_id' => ($instructor ?? $owner)->id, 'name' => fake()->uuid(),
        ]);
    }

    private function group(int $course): int
    {
        return $this->insert('course_groups', ['course_id' => $course, 'name' => fake()->uuid()]);
    }

    private function member(User $user, int $course, array $attributes = []): void
    {
        $this->insert('course_members', $attributes + [
            'user_id' => $user->id, 'course_id' => $course, 'course_member_status' => 1, 'status' => 0, 'role' => 1,
        ]);
    }

    private function academy(User $owner, array $attributes = []): int
    {
        return $this->insert('academies', $attributes + ['user_id' => $owner->id, 'name' => fake()->uuid()]);
    }

    private function schoolMember(User $user, int $academy, int $status = 2): void
    {
        $this->insert('academy_members', ['user_id' => $user->id, 'academy_id' => $academy, 'status' => $status]);
    }

    private function academyPost(User $user, int $academy, array $attributes = []): int
    {
        return $this->insert('academy_posts', $attributes + [
            'user_id' => $user->id,
            'academy_id' => $academy,
            'content' => 'academy fixture',
            'scope_type' => 'academy',
            'status' => '1',
        ]);
    }

    private function fixturePost(User $user, string $privacy = '3', int $published = 1): int
    {
        return $this->insert('posts', [
            'user_id' => $user->id, 'content' => 'visibility fixture',
            'privacy_settings' => $privacy, 'is_published' => $published,
        ]);
    }

    private function coursePost(User $user, int $course, ?int $group = null): int
    {
        return $this->insert('course_posts', [
            'user_id' => $user->id, 'course_id' => $course, 'group_id' => $group, 'content' => 'course fixture',
        ]);
    }

    private function share(User $user, string $type, int $id, string $privacy = 'public'): int
    {
        return $this->insert('shares', [
            'user_id' => $user->id, 'shareable_type' => $type, 'shareable_id' => $id, 'privacy' => $privacy,
        ]);
    }

    private function activity(User $user, string $type, int $id): int
    {
        return $this->insert('activities', [
            'user_id' => $user->id, 'activityable_type' => $type, 'activityable_id' => $id, 'activity_type' => 'fixture',
        ]);
    }

    private function feedIds(string $query = ''): array
    {
        $response = $this->actingAs($this->viewer, 'api')->getJson('/api/newsfeed/activities'.$query)
            ->assertOk()->assertJsonPath('success', true);
        $this->assertIsArray($response->json('activities'));
        $this->assertTrue(array_is_list($response->json('activities')));

        return array_column($response->json('activities'), 'id');
    }

    public function test_endpoint_filters_posts_course_posts_and_recipient_activities(): void
    {
        $stranger = User::factory()->create();
        $mate = User::factory()->create();
        $course = $this->course($mate);
        $this->member($this->viewer, $course);
        $this->member($mate, $course);
        $otherCourse = $this->course($stranger);
        $this->activity($stranger, Post::class, $this->fixturePost($stranger));
        $this->activity($mate, Post::class, $this->fixturePost($mate));
        $expected = [
            $this->activity($this->friend, Post::class, $this->fixturePost($this->friend, '2')),
            $this->activity($this->viewer, Post::class, $this->fixturePost($this->viewer, '1')),
            $this->activity($mate, CoursePost::class, $this->coursePost($mate, $course)),
        ];
        $this->activity($stranger, CoursePost::class, $this->coursePost($stranger, $otherCourse));
        $this->activity($this->viewer, DonateRecipient::class, $this->insert('donate_recipients', ['user_id' => $this->viewer->id]));
        $this->assertEqualsCanonicalizing($expected, $this->feedIds());
    }

    public function test_newsfeed_includes_friends_friends_only_posts(): void
    {
        $friendPost = $this->activity($this->friend, Post::class, $this->fixturePost($this->friend, '2'));
        $this->assertSame([$friendPost], $this->feedIds());
    }

    public function test_newsfeed_includes_friends_public_posts(): void
    {
        $friendPost = $this->activity($this->friend, Post::class, $this->fixturePost($this->friend, '3'));
        $this->assertSame([$friendPost], $this->feedIds());
    }

    public function test_newsfeed_includes_own_unpublished_draft_posts(): void
    {
        $draft = $this->activity($this->viewer, Post::class, $this->fixturePost($this->viewer, '1', 0));
        $this->assertSame([$draft], $this->feedIds());
    }

    public function test_newsfeed_excludes_non_friend_schoolmate_public_posts(): void
    {
        $owner = User::factory()->create();
        $schoolmate = User::factory()->create();
        $academy = $this->academy($owner);
        $this->schoolMember($this->viewer, $academy);
        $this->schoolMember($schoolmate, $academy);
        $this->activity($schoolmate, Post::class, $this->fixturePost($schoolmate, '3'));
        $this->assertSame([], $this->feedIds());
    }

    public function test_newsfeed_excludes_non_friend_coursemate_public_shares(): void
    {
        $coursemate = User::factory()->create();
        $course = $this->course($coursemate);
        $this->member($this->viewer, $course);
        $this->member($coursemate, $course);
        $publicPost = $this->fixturePost($this->friend, '3');
        $this->activity($coursemate, Share::class, $this->share($coursemate, Post::class, $publicPost, 'public'));
        $friendShare = $this->activity($this->friend, Share::class, $this->share($this->friend, Post::class, $publicPost, 'public'));
        $this->assertSame([$friendShare], $this->feedIds());
    }

    public function test_shared_posts_and_course_posts_exclude_authors_blocked_in_either_direction(): void
    {
        $course = $this->course($this->friend);
        $this->member($this->viewer, $course);
        $group = $this->group($course);
        $this->insert('course_group_members', [
            'course_id' => $course, 'group_id' => $group,
            'user_id' => $this->viewer->id, 'request_status' => 'approved',
        ]);
        $expected = [];
        foreach (['outgoing', 'incoming', 'unblocked'] as $direction) {
            $author = User::factory()->create();
            $this->member($author, $course);
            if ($direction !== 'unblocked') {
                $this->friendship(
                    $direction === 'outgoing' ? $this->viewer : $author,
                    $direction === 'outgoing' ? $author : $this->viewer,
                    'blocked',
                );
            }
            foreach ([Post::class => $this->fixturePost($author), CoursePost::class => $this->coursePost($author, $course, $group)] as $type => $id) {
                $activity = $this->activity($this->friend, Share::class, $this->share($this->friend, $type, $id));
                if ($direction === 'unblocked') {
                    $expected[] = $activity;
                }
            }
        }
        $this->assertEqualsCanonicalizing($expected, $this->feedIds());
    }

    public function test_shared_unpublished_posts_are_visible_only_to_their_author(): void
    {
        $author = User::factory()->create();
        $this->activity($this->friend, Share::class, $this->share($this->friend, Post::class, $this->fixturePost($author, '3', 0)));
        $own = $this->activity($this->viewer, Share::class, $this->share($this->viewer, Post::class, $this->fixturePost($this->viewer, '3', 0)));
        $this->assertSame([$own], $this->feedIds());
    }

    public function test_per_page_is_clamped_to_one_through_fifty(): void
    {
        $stranger = User::factory()->create();
        for ($i = 0; $i < 51; $i++) {
            $this->activity($this->viewer, Post::class, $this->fixturePost($this->viewer));
            if ($i % 5 === 0) {
                $this->activity($stranger, Post::class, $this->fixturePost($stranger));
            }
        }
        $this->assertCount(50, $this->feedIds('?per_page=1000'));
        foreach (['0', '-5', 'abc'] as $perPage) {
            $this->assertCount(1, $this->feedIds('?per_page='.$perPage));
        }
    }

    public function test_visible_pagination_is_ordered_and_ties_never_duplicate_or_skip_rows(): void
    {
        $visible = [];
        $stranger = User::factory()->create();
        for ($i = 0; $i < 7; $i++) {
            $id = $this->activity($this->viewer, Post::class, $this->fixturePost($this->viewer));
            DB::table('activities')->where('id', $id)->update(['created_at' => now()->startOfDay()->addMinutes($i)]);
            $visible[] = $id;
            $this->activity($stranger, Post::class, $this->fixturePost($stranger));
        }
        // The lower ID was inserted first; the newest tied pair must reverse that order.
        $lowerId = $visible[0];
        $higherId = $visible[1];
        $expected = [$higherId, $lowerId, ...array_reverse(array_slice($visible, 2))];
        $this->assertGreaterThan($lowerId, $higherId);
        DB::table('activities')->whereIn('id', [$lowerId, $higherId])
            ->update(['created_at' => now()->startOfDay()->addMinutes(10)]);
        $this->assertSame([$higherId, $lowerId], $this->feedIds('?page=1&per_page=2'));
        $this->assertSame(array_slice($expected, 2, 2), $this->feedIds('?page=2&per_page=2'));
        $all = [];
        for ($page = 1; $page <= count($visible); $page++) {
            $all = [...$all, ...$this->feedIds('?page='.$page.'&per_page=1')];
        }
        $this->assertSame($expected, $all);
        $this->assertCount(count($visible), array_unique($all));
        $this->assertSame([], $this->feedIds('?page=8&per_page=1'));
    }

    public function test_post_request_query_count_is_constant_for_three_and_twelve_activities(): void
    {
        $counts = [];
        for ($i = 1; $i <= 12; $i++) {
            $author = User::factory()->create();
            if ($i % 2 === 1) {
                $this->friendship($this->viewer, $author, 'accepted');
                $this->activity($author, Post::class, $this->fixturePost($author));
            } else {
                $academy = $this->academy($author, ['logo' => 'school-'.$i.'.png']);
                $this->schoolMember($this->viewer, $academy, 2);
                $group = $this->insert('academy_groups', [
                    'academy_id' => $academy,
                    'name' => 'กลุ่มงาน '.$i,
                    'type' => 'department',
                ]);
                $postId = $this->academyPost($author, $academy, [
                    'posted_as_group_id' => $group,
                    'hashtags' => json_encode(['ข่าวโรงเรียน']),
                ]);
                $this->activity($author, AcademyPost::class, $postId);
            }
            if (! in_array($i, [3, 12], true)) {
                continue;
            }
            DB::flushQueryLog();
            DB::enableQueryLog();
            try {
                $ids = $this->feedIds();
                $counts[] = count(DB::getQueryLog());
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
            $this->assertCount($i, $ids);
        }
        $this->assertLessThanOrEqual(2, abs($counts[1] - $counts[0]), 'Request query counts: '.implode(', ', $counts));
    }

    public function test_newsfeed_returns_academy_post_with_slim_academy_payload_posted_as_group_and_array_hashtags(): void
    {
        $owner = User::factory()->create();
        $director = User::factory()->create();
        $academyId = $this->academy($owner, [
            'name' => 'โรงเรียนทดสอบฟีด',
            'logo' => 'school-logo.png',
            'email' => 'secret-school@example.com',
            'phone' => '02-999-8888',
            'address' => '999 ถนนความลับ',
            'director' => (string) $director->id,
        ]);
        $this->insert('academy_settings', ['academy_id' => $academyId]);
        $this->schoolMember($this->viewer, $academyId, 2);

        $groupId = $this->insert('academy_groups', [
            'academy_id' => $academyId,
            'name' => 'ฝ่ายวิชาการ',
            'type' => 'department',
        ]);

        $postId = $this->academyPost($owner, $academyId, [
            'content' => 'ประกาศเปิดภาคเรียน #ข่าวโรงเรียน #ประกาศ',
            'posted_as_group_id' => $groupId,
            'hashtags' => json_encode(['ข่าวโรงเรียน', 'ประกาศ'], JSON_UNESCAPED_UNICODE),
        ]);
        $this->insert('academy_post_likes', [
            'academy_post_id' => $postId,
            'user_id' => $this->viewer->id,
        ]);
        $activityId = $this->activity($owner, AcademyPost::class, $postId);

        $response = $this->actingAs($this->viewer, 'api')
            ->getJson('/api/newsfeed/activities')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'activities')
            ->assertJsonPath('activities.0.id', $activityId)
            ->assertJsonPath('activities.0.action_to', 'AcademyPost');

        $target = $response->json('activities.0.target_resource');

        // พิสูจน์งานที่ 4: academy เป็นก้อนเบา ไม่มี PII/setting ของโรงเรียน
        $this->assertSame(['id', 'name', 'logo_url'], array_keys($target['academy']));
        $this->assertSame($academyId, $target['academy']['id']);
        $this->assertSame('โรงเรียนทดสอบฟีด', $target['academy']['name']);
        $this->assertStringContainsString('school-logo.png', $target['academy']['logo_url']);
        foreach (['email', 'phone', 'address', 'director', 'setting', 'creater', 'student_editable_fields'] as $piiKey) {
            $this->assertArrayNotHasKey($piiKey, $target['academy']);
        }

        // พิสูจน์งานที่ 3: posted_as_group และ relation ต่าง ๆ โหลดมาครบ
        $this->assertSame($groupId, $target['posted_as_group']['id']);
        $this->assertSame('ฝ่ายวิชาการ', $target['posted_as_group']['name']);
        $this->assertSame('department', $target['posted_as_group']['type']);
        $this->assertIsArray($target['posted_as_group']['type_meta']);
        $this->assertTrue($target['isLikedByAuth']);
        $this->assertFalse($target['isDislikedByAuth']);
        $this->assertSame(0, $target['comments_count']);

        // พิสูจน์งานที่ 5: hashtags เป็น array ไม่ใช่ string ดิบ
        $this->assertIsArray($target['hashtags']);
        $this->assertSame(['ข่าวโรงเรียน', 'ประกาศ'], $target['hashtags']);
    }

    public function test_academy_post_resource_uses_loaded_relations_and_falls_back_when_unloaded(): void
    {
        $owner = User::factory()->create();
        $academyId = $this->academy($owner, ['name' => 'โรงเรียนทดสอบ fallback']);
        $postId = $this->academyPost($owner, $academyId, [
            'hashtags' => json_encode(['ทั่วไป'], JSON_UNESCAPED_UNICODE),
        ]);
        $this->insert('academy_post_dislikes', [
            'academy_post_id' => $postId,
            'user_id' => $this->viewer->id,
        ]);
        $this->insert('academy_post_comments', [
            'academy_post_id' => $postId,
            'user_id' => $owner->id,
            'content' => 'คอมเมนต์ทดสอบ 1',
        ]);
        $this->insert('academy_post_comments', [
            'academy_post_id' => $postId,
            'user_id' => $this->viewer->id,
            'content' => 'คอมเมนต์ทดสอบ 2',
        ]);

        $this->actingAs($this->viewer, 'api');

        // 1. ไม่ได้ eager-load (จำลองเส้นทางหน้าโรงเรียน) → fallback query ต้องยังทำงานถูก
        $unloaded = AcademyPost::findOrFail($postId);
        $this->assertFalse($unloaded->relationLoaded('likedPost'));
        $this->assertFalse($unloaded->relationLoaded('dislikedPost'));
        $this->assertFalse($unloaded->relationLoaded('comments'));

        $fallbackPayload = (new AcademyPostResource($unloaded))->resolve(request());
        $this->assertFalse($fallbackPayload['isLikedByAuth']);
        $this->assertTrue($fallbackPayload['isDislikedByAuth']);
        $this->assertSame(2, $fallbackPayload['comments_count']);
        $this->assertSame(['id', 'name', 'logo_url'], array_keys($fallbackPayload['academy']));
        $this->assertSame(['ทั่วไป'], $fallbackPayload['hashtags']);

        // 2. eager-load + loadCount มาแล้ว (จำลองเส้นทางฟีด) → อ่านจากในหน่วยความจำโดยไม่ยิงคิวรีเพิ่ม
        $authId = $this->viewer->id;
        $loaded = AcademyPost::with([
            'user',
            'academy:id,name,logo',
            'postedAsGroup',
            'images',
            'likedPost' => fn ($q) => $q->where('user_id', $authId),
            'dislikedPost' => fn ($q) => $q->where('user_id', $authId),
            'comments' => fn ($q) => $q->latest()->limit(3)->with('user'),
        ])->withCount('comments')->findOrFail($postId);

        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $loadedPayload = (new AcademyPostResource($loaded))->resolve(request());
            $queryCount = count(DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $this->assertSame(0, $queryCount);
        $this->assertFalse($loadedPayload['isLikedByAuth']);
        $this->assertTrue($loadedPayload['isDislikedByAuth']);
        $this->assertSame(2, $loadedPayload['comments_count']);
    }

    public function test_unauthenticated_request_is_rejected(): void
    {
        $this->getJson('/api/newsfeed/activities')->assertUnauthorized();
    }
}
