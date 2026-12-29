<?php

namespace Tests\Feature;

use App\Http\Resources\UserResource;
use App\Models\Course;
use App\Models\CourseGroup;
use App\Models\CourseMember;
use App\Models\CoursePost;
use App\Models\Post;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * โพสต์ในกระดานวิชาบนหน้าโปรไฟล์ใช้กติกาเดียวกับฟีดและกระดานวิชา (เจ้าของเคาะ 2026-12-07)
 * โพสต์ทั้งวิชา = สมาชิกที่อนุมัติแล้ว · โพสต์กลุ่ม = คนในกลุ่ม · ผู้ดูแลวิชา = ทุกกลุ่ม
 * จำนวนโพสต์ต้องตรงกับรายการที่ผู้ชมคนนั้นเห็น
 */
class ProfileCoursePostsTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    /** @var array<string, User> */
    private array $users = [];

    /** @var array<string, CourseGroup> */
    private array $groups = [];

    /** @var array<string, int> ชื่อโพสต์ => id ของกิจกรรม */
    private array $posts = [];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['author', 'owner', 'instructor', 'coAdmin', 'member', 'grouped', 'assigned', 'groupPending',
            'pending', 'inactiveAdmin', 'friend', 'outsider', 'superAdmin'] as $name) {
            $this->users[$name] = User::factory()->create(['pp' => 1000]);
        }

        $this->users['author']->befriend($this->users['friend']);
        $this->users['friend']->acceptFriendRequest($this->users['author']);
        Role::firstOrCreate(['name' => 'SUPER_ADMIN'], ['display_name' => 'Super Admin', 'status' => 1]);
        $this->users['superAdmin']->assignRole('SUPER_ADMIN');

        $this->course = Course::factory()->create([
            'user_id' => $this->users['owner']->id,
            'instructor_id' => $this->users['instructor']->id,
        ]);
        foreach (['group1', 'group2'] as $name) {
            $this->groups[$name] = CourseGroup::factory()->create(['course_id' => $this->course->id]);
        }

        foreach (['author', 'member', 'grouped', 'groupPending'] as $name) {
            $this->join($name);
        }
        $this->join('assigned', ['group_id' => $this->groups['group1']->id]);
        $this->join('pending', ['course_member_status' => 0, 'group_id' => $this->groups['group1']->id]);
        $this->join('coAdmin', ['course_member_status' => 0, 'role' => 4]);
        $this->join('inactiveAdmin', ['course_member_status' => 0, 'role' => 4, 'status' => 0]);
        foreach (['author' => 'approved', 'grouped' => 'approved', 'groupPending' => 'pending'] as $name => $status) {
            DB::table('course_group_members')->insert([
                'course_id' => $this->course->id, 'group_id' => $this->groups['group1']->id,
                'user_id' => $this->users[$name]->id, 'request_status' => $status,
            ]);
        }
    }

    private function join(string $name, array $attributes = []): void
    {
        CourseMember::create($attributes + [
            'course_id' => $this->course->id, 'user_id' => $this->users[$name]->id,
            'course_member_status' => 1, 'role' => 1, 'status' => 1,
        ]);
    }

    private function publish(string $model, array $attributes = [], ?User $author = null): int
    {
        $author ??= $this->users['author'];
        $post = $model::create($attributes + ['user_id' => $author->id, 'content' => 'ข้อความ', 'privacy_settings' => 3]);

        return $post->activity()->create(['user_id' => $author->id, 'activity_type' => 'create_post'])->id;
    }

    private function coursePost(?string $group = null, ?User $author = null): int
    {
        return $this->publish(CoursePost::class, [
            'course_id' => $this->course->id, 'group_id' => $group ? $this->groups[$group]->id : null,
        ], $author);
    }

    /** โพสต์ครบทุกแบบของ author */
    private function seedPosts(): void
    {
        $this->posts = [
            'public' => $this->publish(Post::class),
            'friends' => $this->publish(Post::class, ['privacy_settings' => 2]),
            'private' => $this->publish(Post::class, ['privacy_settings' => 1]),
            'course' => $this->coursePost(),
            'group1' => $this->coursePost('group1'),
            'group2' => $this->coursePost('group2'),
        ];

        // โพสต์ของคนอื่นในวิชาเดียวกัน ต้องไม่ปนมาในโปรไฟล์นี้
        $this->publish(Post::class, [], $this->users['owner']);
        $this->coursePost(null, $this->users['owner']);
    }

    private function as(string $name): static
    {
        return $this->actingAs($this->users[$name]->fresh(), 'api');
    }

    private function profileUrl(string $tab): string
    {
        return "/api/users/{$this->users['author']->id}/{$tab}";
    }

    public static function audiences(): array
    {
        return [
            'the author' => ['author', ['public', 'friends', 'private', 'course', 'group1', 'group2']],
            'the course owner' => ['owner', ['public', 'course', 'group1', 'group2']],
            'the instructor' => ['instructor', ['public', 'course', 'group1', 'group2']],
            'a course co-admin' => ['coAdmin', ['public', 'course', 'group1', 'group2']],
            'an approved member' => ['member', ['public', 'course']],
            'an approved group member' => ['grouped', ['public', 'course', 'group1']],
            'a member assigned to the group' => ['assigned', ['public', 'course', 'group1']],
            'a member waiting for the group' => ['groupPending', ['public', 'course']],
            'someone waiting for the course' => ['pending', ['public']],
            'an inactive co-admin' => ['inactiveAdmin', ['public']],
            'a friend outside the course' => ['friend', ['public', 'friends']],
            'someone outside the course' => ['outsider', ['public']],
            // ฟีดข่าวไม่ให้สิทธิ์พิเศษกับผู้ดูแลแพลตฟอร์ม หน้าโปรไฟล์จึงเหมือนกัน
            'a super admin outside the course' => ['superAdmin', ['public']],
        ];
    }

    #[DataProvider('audiences')]
    public function test_the_profile_lists_only_the_posts_each_viewer_can_open(string $viewer, array $visible): void
    {
        $this->seedPosts();

        $response = $this->as($viewer)->getJson($this->profileUrl('activities'))->assertOk()
            ->assertJsonPath('meta.total', count($visible));

        $names = array_map(fn ($id) => array_search($id, $this->posts, true), array_column($response->json('activities'), 'id'));
        $this->assertEqualsCanonicalizing($visible, $names);
    }

    /** ตัวเลขทุกจุดนับเท่ากับรายการ ยกเว้นการ์ดผู้ใช้ที่ไม่นับโพสต์ระดับเพื่อนของคนอื่น (แบบเดิม) */
    #[DataProvider('audiences')]
    public function test_every_post_count_matches_what_the_viewer_can_open(string $viewer, array $visible): void
    {
        $this->seedPosts();
        $author = $this->users['author'];

        $this->as($viewer)->getJson($this->profileUrl('show'))->assertOk()
            ->assertJsonPath('data.posts_count', count($visible))
            ->assertJsonPath('data.counts.posts', count($visible));
        $this->getJson($this->profileUrl('stats'))->assertOk()->assertJsonPath('data.posts', count($visible));

        $onCards = count($viewer === 'author' ? $visible : array_diff($visible, ['friends']));
        foreach ([$author->fresh(), User::withCardCounts()->findOrFail($author->id)] as $user) {
            $card = (new UserResource($user))->resolve(request());
            $this->assertSame([$onCards, $onCards], [$card['posts_count'], $card['posts']]);
        }
    }

    /** โพสต์จริงที่สร้างจากกระดานวิชา ทั้งโพสต์ทั้งวิชาและโพสต์กลุ่ม */
    public function test_a_post_made_on_the_course_board_stays_inside_the_course(): void
    {
        foreach ([null, $this->groups['group1']->id] as $group) {
            $this->as('author')->postJson("/api/courses/{$this->course->id}/posts", ['content' => 'เฉพาะในวิชา', 'group_id' => $group])->assertCreated();
        }

        $this->as('grouped')->getJson($this->profileUrl('activities'))->assertOk()->assertJsonCount(2, 'activities');
        $this->as('member')->getJson($this->profileUrl('activities'))->assertOk()->assertJsonCount(1, 'activities');
        $response = $this->as('outsider')->getJson($this->profileUrl('activities'))->assertOk()
            ->assertJsonCount(0, 'activities')->assertJsonPath('meta.total', 0);
        $this->assertStringNotContainsString('เฉพาะในวิชา', json_encode($response->json(), JSON_UNESCAPED_UNICODE));
    }

    /** กรองในคิวรี: โพสต์ที่ซ่อนต้องไม่ทำให้หน้าแหว่งหรือจำนวนหน้าเกิน */
    public function test_hidden_course_posts_do_not_leave_gaps_between_pages(): void
    {
        $open = [];
        foreach (range(1, 12) as $minute) {
            $this->travelTo(now()->addMinutes($minute));
            $open[] = $this->publish(Post::class);
            $this->coursePost();
            $this->coursePost('group1');
        }

        $pages = [];
        foreach ([1, 2] as $page) {
            $response = $this->as('outsider')->getJson($this->profileUrl('activities')."?page={$page}")->assertOk()
                ->assertJsonPath('meta.total', 12)->assertJsonPath('meta.last_page', 2);
            $pages[] = array_column($response->json('activities'), 'id');
        }

        $this->assertSame([array_slice(array_reverse($open), 0, 10), array_slice(array_reverse($open), 10)], $pages);
    }

    /** ลิสต์ผู้ใช้นับแยกตามวิชาของแต่ละโพสต์ ไม่ใช่นับทุกโพสต์ของคนที่ผู้ชมรู้จัก */
    public function test_user_lists_count_only_posts_from_courses_the_viewer_can_open(): void
    {
        $this->coursePost();
        $elsewhere = Course::factory()->create(['user_id' => $this->users['owner']->id])->id;
        $this->publish(CoursePost::class, ['course_id' => $elsewhere]);
        $this->publish(CoursePost::class, ['course_id' => $elsewhere], $this->users['owner']);

        $this->as('member');
        $counts = User::withCardCounts()->findMany([$this->users['author']->id, $this->users['owner']->id])->pluck('posts_count', 'id');

        $this->assertEquals([$this->users['author']->id => 1, $this->users['owner']->id => 0], $counts->all());
    }

    public function test_a_visitor_without_an_account_gets_no_course_posts(): void
    {
        $this->seedPosts();

        $this->getJson($this->profileUrl('activities'))->assertUnauthorized();
        $this->assertSame(1, (int) User::withCardCounts()->findOrFail($this->users['author']->id)->posts_count);
    }
}
