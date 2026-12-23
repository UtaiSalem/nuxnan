<?php

namespace Tests\Feature\Privacy;

use App\Models\Course;
use App\Models\CourseMember;
use App\Models\PlearndAdmin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * D9: /api/users/search must not let ordinary members look up accounts by
 * email/phone, and must not return email or personal_code to them.
 * Only platform admins may search by contact details and receive them.
 */
class UserSearchContactDetailsTest extends TestCase
{
    use RefreshDatabase;

    private User $victim;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->victim = User::factory()->create([
            'name' => 'สมหญิง ทดสอบค้นหา',
            'email' => 'search-probe-victim@example.test',
            'phone_number' => '0899999123',
            'personal_code' => '99000123',
            'email_verified_at' => now(),
        ]);

        $this->member = User::factory()->create(['email_verified_at' => now()]);
    }

    private function makePlatformAdmin(): User
    {
        $admin = User::factory()->create(['email_verified_at' => now()]);
        PlearndAdmin::create(['user_id' => $admin->id]);

        return $admin->fresh();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function search(?User $as, string $q): array
    {
        $req = $as ? $this->actingAs($as, 'api') : $this;

        return $req->getJson('/api/users/search?q='.urlencode($q))
            ->assertOk()
            ->json('data');
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<string, mixed>|null
     */
    private function victimRow(array $rows): ?array
    {
        return collect($rows)->firstWhere('id', $this->victim->id);
    }

    public function test_member_cannot_search_by_email(): void
    {
        $rows = $this->search($this->member, 'search-probe-victim');

        $this->assertSame([], $rows);
    }

    public function test_member_cannot_search_by_phone(): void
    {
        $rows = $this->search($this->member, '0899999123');

        $this->assertSame([], $rows);
    }

    public function test_member_can_still_search_by_name(): void
    {
        $rows = $this->search($this->member, 'สมหญิง');

        $row = $this->victimRow($rows);
        $this->assertNotNull($row, 'Member must still find the victim by name.');
        $this->assertSame($this->victim->name, $row['name']);
        $this->assertArrayNotHasKey('email', $row);
        $this->assertArrayNotHasKey('personal_code', $row);
    }

    public function test_member_search_result_has_username(): void
    {
        $rows = $this->search($this->member, 'สมหญิง');

        $row = $this->victimRow($rows);
        $this->assertNotNull($row);
        $this->assertArrayHasKey('username', $row);
        $this->assertSame($this->victim->username, $row['username']);
    }

    public function test_platform_admin_can_search_by_email(): void
    {
        $admin = $this->makePlatformAdmin();

        $rows = $this->search($admin, 'search-probe-victim');

        $row = $this->victimRow($rows);
        $this->assertNotNull($row, 'Platform admin must find the victim by email.');
        $this->assertArrayHasKey('email', $row);
        $this->assertSame($this->victim->email, $row['email']);
    }

    public function test_platform_admin_gets_personal_code(): void
    {
        $admin = $this->makePlatformAdmin();

        $rows = $this->search($admin, 'สมหญิง');

        $row = $this->victimRow($rows);
        $this->assertNotNull($row);
        $this->assertArrayHasKey('personal_code', $row);
        $this->assertSame($this->victim->personal_code, $row['personal_code']);
    }

    public function test_guest_cannot_search(): void
    {
        // Route sits inside Route::middleware(['auth:api']) in routes/api.php.
        $this->getJson('/api/users/search?q='.urlencode('สมหญิง'))
            ->assertUnauthorized();
    }

    public function test_course_member_search_does_not_match_email(): void
    {
        $owner = User::factory()->create(['email_verified_at' => now()]);
        $course = Course::factory()->create([
            'user_id' => $owner->id,
            'instructor_id' => $owner->id,
        ]);

        CourseMember::create([
            'course_id' => $course->id,
            'user_id' => $this->victim->id,
            'course_member_status' => 1,
            'role' => 1,
            'status' => 1,
        ]);

        $emailRows = $this->actingAs($owner, 'api')
            ->getJson("/api/courses/{$course->id}/members?search=".urlencode('search-probe-victim'))
            ->assertOk()
            ->json('members');

        $this->assertNull(collect($emailRows)->firstWhere('user_id', $this->victim->id));

        $nameRows = $this->actingAs($owner, 'api')
            ->getJson("/api/courses/{$course->id}/members?search=".urlencode('สมหญิง'))
            ->assertOk()
            ->json('members');

        $this->assertNotNull(collect($nameRows)->firstWhere('user_id', $this->victim->id));
    }
}
