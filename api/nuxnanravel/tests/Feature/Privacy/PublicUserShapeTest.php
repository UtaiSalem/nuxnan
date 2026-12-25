<?php

namespace Tests\Feature\Privacy;

use App\Models\Assignment;
use App\Models\Course;
use App\Models\CourseMember;
use App\Models\Lesson;
use App\Models\LessonComment;
use App\Models\PlearndAdmin;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicUserShapeTest extends TestCase
{
    use RefreshDatabase;

    private const PUBLIC_KEYS = [
        'id',
        'name',
        'display_name',
        'username',
        'avatar',
        'profile_photo_url',
        'reference_code',
        'xp_level',
        'level',
    ];

    private const FORBIDDEN_KEYS = [
        'email',
        'phone',
        'phone_number',
        'wallet',
        'personal_code',
        'points',
        'profile',
        'roles',
        'created_at',
        'posts_count',
        'is_email_verified',
    ];

    private User $victim;

    private User $viewer;

    private User $teacher;

    private User $courseAdmin;

    private User $plearndAdmin;

    private User $superAdmin;

    private Course $victimCourse;

    private Course $staffCourse;

    protected function setUp(): void
    {
        parent::setUp();

        User::factory()->create(['id' => 1, 'pp' => 100000]);

        Role::firstOrCreate(['name' => 'SUPER_ADMIN'], ['display_name' => 'Super Admin', 'status' => 1]);

        $this->victim = User::factory()->create([
            'email' => 'victim-secret-leak-probe@example.test',
            'phone_number' => '0899999001',
            'personal_code' => '99000001',
            'name' => 'Victim Probe Student',
            'pp' => 100000,
            'email_verified_at' => now(),
        ]);

        $this->viewer = User::factory()->create([
            'pp' => 100000,
            'email_verified_at' => now(),
        ]);

        $this->teacher = User::factory()->create([
            'name' => 'Teacher Probe Owner',
            'email' => 'teacher-secret-probe@example.test',
            'phone_number' => '0899999002',
            'personal_code' => '99000002',
            'pp' => 100000,
            'email_verified_at' => now(),
        ]);

        $this->courseAdmin = User::factory()->create([
            'pp' => 100000,
            'email_verified_at' => now(),
        ]);

        $this->plearndAdmin = User::factory()->create([
            'pp' => 100000,
            'email_verified_at' => now(),
        ]);
        PlearndAdmin::create(['user_id' => $this->plearndAdmin->id]);

        $this->superAdmin = User::factory()->create([
            'pp' => 100000,
            'email_verified_at' => now(),
        ]);
        $this->superAdmin->assignRole('SUPER_ADMIN');

        $this->victimCourse = Course::factory()->create([
            'user_id' => $this->victim->id,
            'instructor_id' => $this->victim->id,
        ]);

        $this->staffCourse = Course::factory()->create([
            'user_id' => $this->teacher->id,
            'instructor_id' => $this->teacher->id,
        ]);

        CourseMember::create([
            'course_id' => $this->staffCourse->id,
            'user_id' => $this->courseAdmin->id,
            'member_name' => $this->courseAdmin->name,
            'course_member_status' => 1,
            'role' => 4,
            'status' => 1,
            'group_id' => null,
            'achieved_score' => 0,
            'bonus_points' => 0,
        ]);
    }

    private function assertPublicUserShape(mixed $payload, string $context): void
    {
        $this->assertIsArray($payload, "{$context} must be an array");

        foreach (self::PUBLIC_KEYS as $key) {
            $this->assertArrayHasKey($key, $payload, "{$context} missing public key '{$key}'");
        }

        foreach (self::FORBIDDEN_KEYS as $key) {
            $this->assertArrayNotHasKey($key, $payload, "{$context} leaked forbidden key '{$key}'");
        }

        $this->assertSame(self::PUBLIC_KEYS, array_keys($payload), "{$context} keys must match PublicUserResource exactly");
    }

    private function assertVictimPresentWithoutPrivateProbe(string $body, string $context): void
    {
        $this->assertStringContainsString($this->victim->name, $body, "{$context} returned no victim row");
        $this->assertStringNotContainsString($this->victim->email, $body, "{$context} leaked victim email");
        $this->assertStringNotContainsString($this->victim->phone_number, $body, "{$context} leaked victim phone_number");
        $this->assertStringNotContainsString($this->victim->personal_code, $body, "{$context} leaked victim personal_code");
    }

    public function test_course_show_returns_public_user_shape_for_owner(): void
    {
        $this->actingAs($this->viewer->fresh(), 'api');

        // CourseController::show() redirects to course.feeds, which returns CourseResource under `course`
        $res = $this->followingRedirects()
            ->getJson("/api/courses/{$this->victimCourse->id}")
            ->assertOk();

        $this->assertVictimPresentWithoutPrivateProbe($res->getContent(), 'GET /api/courses/{course}');
        $res->assertJsonMissingPath('course.user.email');

        $user = $res->json('course.user');
        $this->assertPublicUserShape($user, 'GET /api/courses/{course} -> course.user');
        $this->assertSame($this->victim->id, $user['id']);
    }

    public function test_course_lesson_show_returns_public_user_shape_for_creater(): void
    {
        $lesson = Lesson::factory()->create([
            'course_id' => $this->victimCourse->id,
            'user_id' => $this->victim->id,
            'publication_status' => Lesson::STATUS_PUBLISHED,
            'access_type' => Lesson::ACCESS_FREE,
        ]);

        $this->actingAs($this->viewer->fresh(), 'api');

        $res = $this->getJson("/api/courses/{$this->victimCourse->id}/lessons/{$lesson->id}")
            ->assertOk();

        $this->assertVictimPresentWithoutPrivateProbe($res->getContent(), 'GET /api/courses/{course}/lessons/{lesson}');
        $res->assertJsonMissingPath('lesson.creater.email');

        $creater = $res->json('lesson.creater');
        $this->assertPublicUserShape($creater, 'GET /api/courses/{course}/lessons/{lesson} -> lesson.creater');
        $this->assertSame($this->victim->id, $creater['id']);
    }

    public function test_lesson_comments_index_returns_public_user_shape_for_comment_user(): void
    {
        $lesson = Lesson::factory()->create([
            'course_id' => $this->staffCourse->id,
            'user_id' => $this->teacher->id,
            'publication_status' => Lesson::STATUS_PUBLISHED,
            'access_type' => Lesson::ACCESS_FREE,
        ]);

        LessonComment::create([
            'lesson_id' => $lesson->id,
            'user_id' => $this->victim->id,
            'content' => 'Probe comment from victim',
        ]);

        $this->actingAs($this->viewer->fresh(), 'api');

        $res = $this->getJson("/api/lessons/{$lesson->id}/comments")
            ->assertOk();

        $this->assertVictimPresentWithoutPrivateProbe($res->getContent(), 'GET /api/lessons/{lesson}/comments');
        $res->assertJsonMissingPath('data.0.user.email');

        $commentUser = $res->json('data.0.user');
        $this->assertPublicUserShape($commentUser, 'GET /api/lessons/{lesson}/comments -> data.0.user');
        $this->assertSame($this->victim->id, $commentUser['id']);
    }

    public function test_course_admin_search_returns_public_user_shape(): void
    {
        $this->actingAs($this->courseAdmin->fresh(), 'api');

        $res = $this->postJson("/api/courses/{$this->staffCourse->id}/admins/search", [
            'query' => 'Victim Probe',
        ])->assertOk();

        $this->assertVictimPresentWithoutPrivateProbe($res->getContent(), 'POST /api/courses/{course}/admins/search');
        $res->assertJsonMissingPath('users.0.email');

        $users = $res->json('users');
        $this->assertIsArray($users);
        $this->assertNotEmpty($users);

        foreach ($users as $index => $row) {
            $this->assertPublicUserShape($row, "POST /api/courses/{course}/admins/search -> users.{$index}");
            $this->assertNotEmpty($row['name']);
            $this->assertNotEmpty($row['username']);
            $this->assertNotEmpty($row['reference_code']);
        }
    }

    public function test_assignment_answers_index_returns_public_user_shape_for_student(): void
    {
        $assignment = Assignment::factory()->create([
            'assignmentable_type' => Course::class,
            'assignmentable_id' => $this->staffCourse->id,
        ]);

        $assignment->answers()->create([
            'user_id' => $this->victim->id,
            'content' => 'Victim probe assignment answer',
            'status' => 'submitted',
        ]);

        $this->actingAs($this->teacher->fresh(), 'api');

        $res = $this->getJson("/api/assignments/{$assignment->id}/answers")
            ->assertOk();

        $this->assertVictimPresentWithoutPrivateProbe($res->getContent(), 'GET /api/assignments/{assignment}/answers');
        $res->assertJsonMissingPath('data.0.student.email');

        $student = $res->json('data.0.student');
        $this->assertPublicUserShape($student, 'GET /api/assignments/{assignment}/answers -> data.0.student');
        $this->assertSame($this->victim->id, $student['id']);
    }

    public function test_mixed_list_containing_viewer_own_row_and_others_has_identical_key_schema(): void
    {
        // Teacher owns staffCourse (so isAdmin is true) and is not in course_members,
        // so searching 'Probe' returns both teacher's own row and victim's row together.
        $this->actingAs($this->teacher->fresh(), 'api');

        $res = $this->postJson("/api/courses/{$this->staffCourse->id}/admins/search", [
            'query' => 'Probe',
        ])->assertOk();

        $body = $res->getContent();
        $this->assertVictimPresentWithoutPrivateProbe($body, 'POST /api/courses/{course}/admins/search (mixed list)');
        $this->assertStringContainsString($this->teacher->name, $body);
        $this->assertStringNotContainsString($this->teacher->email, $body);
        $this->assertStringNotContainsString($this->teacher->phone_number, $body);
        $this->assertStringNotContainsString($this->teacher->personal_code, $body);

        $users = $res->json('users');
        $this->assertIsArray($users);
        $this->assertGreaterThanOrEqual(2, count($users));

        $ids = array_column($users, 'id');
        $this->assertContains($this->teacher->id, $ids, 'Expected viewer own row to appear in list');
        $this->assertContains($this->victim->id, $ids, 'Expected other user row to appear in list');

        $expectedKeys = array_keys($users[0]);
        foreach ($users as $index => $row) {
            $this->assertSame($expectedKeys, array_keys($row), "Row {$index} key schema differed from row 0");
            $this->assertPublicUserShape($row, "Mixed list row {$index}");
        }
    }

    public function test_platform_admins_also_do_not_receive_email_on_public_user_routes(): void
    {
        $plearndAdmin = $this->plearndAdmin->fresh();
        $superAdmin = $this->superAdmin->fresh();

        $this->assertNotSame($plearndAdmin->id, $superAdmin->id);
        $this->assertTrue($plearndAdmin->isPlearndAdmin());
        $this->assertFalse($plearndAdmin->isSuperAdmin());
        $this->assertTrue($superAdmin->isSuperAdmin());
        $this->assertFalse($superAdmin->isPlearndAdmin());

        foreach (['plearnd_admin' => $plearndAdmin, 'super_admin' => $superAdmin] as $label => $admin) {
            $this->actingAs($admin, 'api');

            $res = $this->followingRedirects()
                ->getJson("/api/courses/{$this->victimCourse->id}")
                ->assertOk();

            $this->assertVictimPresentWithoutPrivateProbe($res->getContent(), "GET /api/courses/{course} as {$label}");
            $res->assertJsonMissingPath('course.user.email');

            $user = $res->json('course.user');
            $this->assertPublicUserShape($user, "GET /api/courses/{course} -> course.user as {$label}");
            $this->assertSame($this->victim->id, $user['id']);
        }
    }
}
