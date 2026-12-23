<?php

namespace Tests\Feature\Privacy;

use App\Models\Course;
use App\Models\CourseAttendance;
use App\Models\CourseCertificate;
use App\Models\CourseGroup;
use App\Models\CourseMember;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CourseContactDetailsNotLeakedTest extends TestCase
{
    use RefreshDatabase;

    private const VIEWERS = ['owner', 'instructor', 'admin'];

    private Course $course;

    private CourseGroup $group;

    private User $victim;

    private CourseMember $victimMember;

    private array $users = [];

    private array $members = [];

    protected function setUp(): void
    {
        parent::setUp();

        User::factory()->create(['id' => 1, 'pp' => 100000]);

        foreach (['owner', 'instructor', 'admin'] as $name) {
            $this->users[$name] = User::factory()->create([
                'pp' => 100000,
                'email_verified_at' => now(),
            ]);
        }

        $this->victim = User::factory()->create([
            'email' => 'victim-secret-leak-probe@example.test',
            'phone_number' => '0899999001',
            'personal_code' => '99000001',
            'name' => 'Victim Probe Student',
            'pp' => 100000,
            'email_verified_at' => now(),
        ]);

        Role::firstOrCreate(['name' => 'SUPER_ADMIN'], ['display_name' => 'Super Admin', 'status' => 1]);

        $this->course = Course::factory()->create([
            'user_id' => $this->users['owner']->id,
            'instructor_id' => $this->users['instructor']->id,
            'total_score' => 100,
            'min_sessions_for_eligibility_check' => 3,
        ]);

        $this->group = CourseGroup::factory()->create([
            'course_id' => $this->course->id,
            'user_id' => $this->users['owner']->id,
        ]);

        $this->victimMember = CourseMember::create([
            'course_id' => $this->course->id,
            'user_id' => $this->victim->id,
            'member_name' => $this->victim->name,
            'course_member_status' => 1,
            'role' => 1,
            'status' => 1,
            'group_id' => $this->group->id,
            'achieved_score' => 20,
            'bonus_points' => 0,
            'completion_status' => 'completed',
            'final_grade' => 'B',
            'final_percentage' => 75,
            'final_grade_point' => 3.0,
        ]);

        $this->members['admin'] = CourseMember::create([
            'course_id' => $this->course->id,
            'user_id' => $this->users['admin']->id,
            'member_name' => 'admin',
            'course_member_status' => 0,
            'role' => 4,
            'status' => 1,
            'group_id' => null,
            'achieved_score' => 0,
            'bonus_points' => 0,
        ]);

        for ($i = 0; $i < 3; $i++) {
            CourseAttendance::create([
                'course_id' => $this->course->id,
                'group_id' => $this->group->id,
                'instructor_id' => $this->users['instructor']->id,
                'date' => now()->subDays($i)->toDateString(),
            ]);
        }
    }

    private function login(string $viewer): void
    {
        $this->actingAs($this->users[$viewer]->fresh(), 'api');
    }

    private function url(string $suffix): string
    {
        return "/api/courses/{$this->course->id}/{$suffix}";
    }

    private function assertNoContactDetailsLeaked(string $suffix): void
    {
        $url = $this->url($suffix);

        foreach (self::VIEWERS as $viewer) {
            $this->login($viewer);

            $res = $this->getJson($url)->assertOk();
            $body = $res->getContent();

            $this->assertStringNotContainsString($this->victim->email, $body, "{$url} leaked email to {$viewer}");
            $this->assertStringNotContainsString($this->victim->phone_number, $body, "{$url} leaked phone to {$viewer}");
            $this->assertStringNotContainsString($this->victim->personal_code, $body, "{$url} leaked personal_code to {$viewer}");
            $this->assertStringContainsString($this->victim->name, $body, "{$url} returned no victim row at all for {$viewer}");
        }
    }

    public function test_feeds_does_not_leak_contact_details_to_course_staff(): void
    {
        $this->assertNoContactDetailsLeaked('feeds');
    }

    public function test_groups_does_not_leak_contact_details_to_course_staff(): void
    {
        $this->assertNoContactDetailsLeaked('groups');
    }

    public function test_progress_does_not_leak_contact_details_to_course_staff(): void
    {
        $this->assertNoContactDetailsLeaked('progress');
    }

    public function test_instructor_dashboard_at_risk_does_not_leak_contact_details_to_course_staff(): void
    {
        $this->assertNoContactDetailsLeaked('instructor-dashboard/at-risk');
    }

    public function test_certificates_does_not_leak_contact_details_to_course_staff(): void
    {
        CourseCertificate::create([
            'course_member_id' => $this->victimMember->id,
            'course_id' => $this->course->id,
            'student_id' => $this->victim->id,
            'type' => CourseCertificate::TYPE_COMPLETION,
            'grade' => 'B',
            'score' => 75.00,
            'grade_point' => 3.00,
            'student_name' => $this->victim->name,
            'course_title' => $this->course->name,
            'instructor_name' => $this->users['instructor']->name,
            'completion_date' => now()->toDateString(),
            'issue_date' => now()->toDateString(),
            'status' => CourseCertificate::STATUS_ISSUED,
            'issued_at' => now(),
            'issued_by' => $this->users['owner']->id,
        ]);

        $this->assertNoContactDetailsLeaked('certificates');
    }

    public function test_certificates_eligible_does_not_leak_contact_details_to_course_staff(): void
    {
        $this->assertNoContactDetailsLeaked('certificates/eligible');
    }

    public function test_completion_export_does_not_leak_contact_details_to_course_staff(): void
    {
        $this->assertNoContactDetailsLeaked('completion/export');
    }

    public function test_victim_can_still_see_own_email_on_me_endpoint(): void
    {
        $this->actingAs($this->victim->fresh(), 'api');

        $this->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('data.email', $this->victim->email);
    }
}
