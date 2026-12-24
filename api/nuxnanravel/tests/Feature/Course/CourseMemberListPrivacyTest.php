<?php

namespace Tests\Feature\Course;

use App\Http\Resources\Learn\Course\groups\CourseGroupResource;
use App\Models\Course;
use App\Models\CourseAttendance;
use App\Models\CourseGroup;
use App\Models\CourseMember;
use App\Models\Role;
use App\Models\User;
use App\Services\Feed\CourseMemberPrivacy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CourseMemberListPrivacyTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    private CourseGroup $group;

    private array $users = [];

    private array $members = [];

    protected function setUp(): void
    {
        parent::setUp();
        User::factory()->create(['id' => 1, 'pp' => 100000]);
        foreach (['owner', 'instructor', 'admin', 'student', 'classmate', 'ungrouped', 'pending', 'outsider', 'super'] as $name) {
            $this->users[$name] = User::factory()->create(['pp' => 100000, 'email_verified_at' => now()]);
        }
        Role::firstOrCreate(['name' => 'SUPER_ADMIN'], ['display_name' => 'Super Admin', 'status' => 1]);
        $this->users['super']->assignRole('SUPER_ADMIN');
        $this->course = Course::factory()->create([
            'user_id' => $this->users['owner']->id,
            'instructor_id' => $this->users['instructor']->id,
            'total_score' => 100,
            'min_sessions_for_eligibility_check' => 3,
        ]);
        $this->group = $this->makeGroup();
        foreach (['student', 'classmate', 'ungrouped', 'pending', 'admin'] as $name) {
            $this->members[$name] = CourseMember::create([
                'course_id' => $this->course->id,
                'user_id' => $this->users[$name]->id,
                'member_name' => $name,
                'course_member_status' => in_array($name, ['pending', 'admin']) ? 0 : 1,
                'role' => $name === 'admin' ? 4 : 1,
                'status' => 1,
                'group_id' => in_array($name, ['student', 'classmate']) ? $this->group->id : null,
                'achieved_score' => 47,
                'bonus_points' => 9,
            ]);
        }
        for ($i = 0; $i < 3; $i++) {
            CourseAttendance::create([
                'course_id' => $this->course->id,
                'group_id' => $this->group->id,
                'instructor_id' => $this->users['instructor']->id,
                'date' => now()->subDays($i)->toDateString(),
            ]);
        }
    }

    private function makeGroup(): CourseGroup
    {
        return CourseGroup::factory()->create(['course_id' => $this->course->id, 'user_id' => $this->users['owner']->id]);
    }

    private function login(string $name): void
    {
        $this->actingAs($this->users[$name]->fresh(), 'api');
    }

    private function url(string $suffix): string
    {
        return "/api/courses/{$this->course->id}/{$suffix}";
    }

    private function row(array $rows, string $name): array
    {
        $this->assertNotEmpty($rows);
        $row = collect($rows)->firstWhere('user_id', $this->users[$name]->id);
        $this->assertIsArray($row, "Missing {$name} member");
        $this->assertIsArray($row['user']);

        return $row;
    }

    public function test_outsiders_and_pending_members_get_no_rows_but_real_group_counts(): void
    {
        foreach (['outsider', 'pending'] as $name) {
            $this->login($name);
            $feed = $this->getJson($this->url('feeds'))->assertOk();
            $groups = $feed->json('courseGroups');
            $this->assertNotEmpty($groups);
            foreach ($groups as $group) {
                $this->assertSame([], $group['members']);
                $this->assertSame(2, $group['members_count']);
                $this->assertArrayHasKey('name', $group);
            }
            $feed->assertJsonPath('ungroupedMembers', []);
            $groupsResponse = $this->getJson($this->url('groups'))->assertOk();
            $this->assertNotEmpty($groupsResponse->json('groups'));
            $groupsResponse->assertJsonPath('groups.0.members', [])->assertJsonPath('groups.0.members_count', 2)
                ->assertJsonPath('ungrouped_members', []);
            foreach (['members', 'members?api_version=v2&per_page=7'] as $suffix) {
                $response = $this->getJson($this->url($suffix))->assertOk()->assertJsonPath('members', []);
                if (str_contains($suffix, 'v2')) {
                    $response->assertJsonPath('success', true)->assertJsonPath('pagination.total', 0)
                        ->assertJsonPath('pagination.per_page', 7)->assertJsonPath('pagination.current_page', 1);
                } else {
                    $response->assertJsonStructure(['course', 'members', 'groups', 'isCourseAdmin', 'courseMemberOfAuth', 'filters']);
                }
            }
        }
    }

    public function test_student_sees_ranking_but_no_contact_details_and_only_own_attendance(): void
    {
        $this->login('student');
        $response = $this->getJson($this->url('feeds'))->assertOk();
        $this->assertNotEmpty($response->json('courseGroups'));
        $rows = $response->json('courseGroups.0.members');
        $own = $this->row($rows, 'student');
        $other = $this->row($rows, 'classmate');
        $this->assertArrayNotHasKey('email', $own['user']);
        $this->assertArrayHasKey('eligibility_status', $own);
        $this->assertArrayHasKey('absence_percent', $own);
        $this->assertArrayNotHasKey('email', $other['user']);
        $this->assertNull($other['eligibility_status']);
        $this->assertNull($other['absence_percent']);
        $this->assertEquals(47, $other['achieved_score']);
        $this->assertEquals(9, $other['bonus_points']);
        $otherUngrouped = $this->row($response->json('ungroupedMembers'), 'ungrouped');
        $this->assertArrayNotHasKey('email', $otherUngrouped['user']);
        $this->assertNull($otherUngrouped['attendance_rate']);

        $groups = $this->getJson($this->url('groups'))->assertOk();
        $this->assertNotEmpty($groups->json('groups'));
        $own = $this->row($groups->json('groups.0.members'), 'student');
        $other = $this->row($groups->json('groups.0.members'), 'classmate');
        $this->assertSame('ineligible', $own['eligibility_status']);
        $this->assertEquals(100, $own['absence_percent']);
        $this->assertArrayNotHasKey('email', $other['user']);
        $this->assertNull($other['eligibility_status']);
        $this->assertNull($other['absence_percent']);
        $ungrouped = $this->row($groups->json('ungrouped_members'), 'ungrouped');
        foreach (['attendance_rate', 'eligibility_status', 'absence_percent'] as $field) {
            $this->assertNull($ungrouped[$field]);
        }
        $this->assertArrayNotHasKey('email', $ungrouped['user']);

        $this->members['student']->update(['group_id' => null]);
        foreach (['feeds' => 'ungroupedMembers', 'groups' => 'ungrouped_members'] as $endpoint => $key) {
            $response = $this->getJson($this->url($endpoint))->assertOk();
            $own = $this->row($response->json($key), 'student');
            $this->assertArrayNotHasKey('email', $own['user']);
            $this->assertEquals($this->members['student']->fresh()->attendance_rate ?? 0, $own['attendance_rate']);
            if ($endpoint === 'groups') {
                $this->assertSame('ineligible', $own['eligibility_status']);
                $this->assertEquals(100, $own['absence_percent']);
            }
        }
    }

    public function test_board_admins_see_eligibility_but_no_contact_details(): void
    {
        foreach (['owner', 'instructor', 'admin', 'super'] as $name) {
            $this->login($name);
            $feed = $this->getJson($this->url('feeds'))->assertOk();
            $this->assertNotEmpty($feed->json('courseGroups'));
            $rows = $feed->json('courseGroups.0.members');
            $this->assertNotEmpty($rows);
            foreach ($rows as $row) {
                $this->assertIsArray($row['user']);
                $this->assertArrayNotHasKey('email', $row['user']);
                $this->assertArrayHasKey('eligibility_status', $row);
                $this->assertArrayHasKey('absence_percent', $row);
            }
            $ungrouped = $this->row($feed->json('ungroupedMembers'), 'ungrouped');
            $this->assertArrayNotHasKey('email', $ungrouped['user']);
            $this->assertNotNull($ungrouped['attendance_rate']);

            $groups = $this->getJson($this->url('groups'))->assertOk();
            $this->assertNotEmpty($groups->json('groups'));
            $rows = $groups->json('groups.0.members');
            $this->assertNotEmpty($rows);
            foreach ($rows as $row) {
                $this->assertIsArray($row['user']);
                $this->assertArrayNotHasKey('email', $row['user']);
                $this->assertSame('ineligible', $row['eligibility_status']);
                $this->assertEquals(100, $row['absence_percent']);
            }
            $ungrouped = $this->row($groups->json('ungrouped_members'), 'ungrouped');
            $this->assertArrayNotHasKey('email', $ungrouped['user']);
            $this->assertSame('ineligible', $ungrouped['eligibility_status']);
            $this->assertEquals(100, $ungrouped['absence_percent']);
        }
    }

    public function test_member_index_both_versions_redact_classmates_and_preserve_private_own_rows(): void
    {
        foreach (['student', 'owner', 'instructor', 'admin'] as $viewer) {
            $this->login($viewer);
            foreach (['members', 'members?api_version=v2'] as $suffix) {
                $response = $this->getJson($this->url($suffix))->assertOk();
                $other = $this->row($response->json('members'), 'classmate');
                $this->assertEquals(47, $other['achieved_score']);
                $this->assertEquals(9, $other['bonus_points']);
                $this->assertArrayHasKey('grade_progress', $other);
                if ($viewer === 'student') {
                    foreach (['email', 'phone', 'wallet'] as $key) {
                        $this->assertArrayNotHasKey($key, $other['user']);
                    }
                    foreach (['member_email', 'can_take_exam', 'eligibility_status', 'absence_percent', 'eligibility_unlocked_at', 'unlock_options'] as $key) {
                        $this->assertNull($other[$key]);
                    }
                    $own = $this->row($response->json('members'), 'student');
                    $this->assertSame($this->users['student']->email, $own['user']['email']);
                    $this->assertSame($this->members['student']->fresh()->member_email, $own['member_email']);
                    $this->assertSame('ineligible', $own['eligibility_status']);
                    $this->assertEquals(100, $own['absence_percent']);
                } else {
                    // D9: ครู/เจ้าของคอร์ส/ผู้ดูแลกระดาน ไม่เข้าข่ายผู้มีสิทธิ์เห็นข้อมูลติดต่อ
                    $this->assertArrayNotHasKey('email', $other['user']);
                    $this->assertSame($this->members['classmate']->fresh()->member_email, $other['member_email']);
                    $this->assertSame('ineligible', $other['eligibility_status']);
                    $this->assertEquals(100, $other['absence_percent']);
                }
            }
        }
    }

    public function test_group_query_count_stays_constant_for_outsider_and_admin(): void
    {
        $this->makeGroup();
        $this->makeGroup();
        $counts = [];
        foreach ([3, 6] as $size) {
            if ($size === 6) {
                for ($i = 0; $i < 3; $i++) {
                    $this->makeGroup();
                }
            }
            foreach (['outsider', 'admin'] as $viewer) {
                $this->login($viewer);
                DB::flushQueryLog();
                DB::enableQueryLog();
                try {
                    $response = $this->getJson($this->url('feeds'))->assertOk()->assertJsonCount($size, 'courseGroups');
                    $this->assertNotEmpty($response->json('courseGroups'));
                    $counts[$viewer][$size] = count(DB::getQueryLog());
                } finally {
                    DB::disableQueryLog();
                    DB::flushQueryLog();
                }
            }
        }
        foreach ($counts as $viewer => $sizes) {
            $this->assertLessThanOrEqual(2, abs($sizes[6] - $sizes[3]), $viewer.' query counts: '.json_encode($sizes));
        }
    }

    public function test_request_cache_separates_viewers_and_courses_and_guests_have_no_rows(): void
    {
        $request = Request::create('/');
        $guest = CourseMemberPrivacy::for($request, $this->course->id);
        $this->assertNull($guest->viewerId);
        $this->assertFalse($guest->isAdmin);
        $this->assertFalse($guest->canEnter);
        $this->assertFalse($guest->canSeePrivate(null));
        $data = (new CourseGroupResource($this->group->load('members.user')))->resolve($request);
        $this->assertSame([], $data['members']);
        $this->assertSame(2, $data['members_count']);
        $request->setUserResolver(fn () => $this->users['student']);
        $student = CourseMemberPrivacy::for($request, $this->course->id);
        $this->assertTrue($student->canEnter);
        $this->assertFalse($student->isAdmin);
        $this->assertSame($student, CourseMemberPrivacy::for($request, $this->course->id));
        $this->assertTrue($student->canSeePrivate($this->users['student']->id));
        $this->assertFalse($student->canSeePrivate($this->users['classmate']->id));
        $request->setUserResolver(fn () => $this->users['owner']);
        $owner = CourseMemberPrivacy::for($request, $this->course->id);
        $this->assertTrue($owner->isAdmin);
        $this->assertTrue($owner->canEnter);
        $otherCourse = Course::factory()->create(['user_id' => $this->users['outsider']->id, 'instructor_id' => $this->users['outsider']->id]);
        $this->assertFalse(CourseMemberPrivacy::for($request, $otherCourse->id)->canEnter);
    }
}
