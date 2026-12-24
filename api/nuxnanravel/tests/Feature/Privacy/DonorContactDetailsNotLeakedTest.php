<?php

namespace Tests\Feature\Privacy;

use App\Models\Academy;
use App\Models\AcademyDonate;
use App\Models\Course;
use App\Models\CourseDonate;
use App\Models\Donate;
use App\Models\PlearndAdmin;
use App\Models\User;
use App\Services\AcademyDonateService;
use App\Services\CourseDonateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DonorContactDetailsNotLeakedTest extends TestCase
{
    use RefreshDatabase;

    private function makePlatformAdmin(): User
    {
        $admin = User::factory()->create(['email_verified_at' => now()]);
        PlearndAdmin::create(['user_id' => $admin->id]);

        return $admin->fresh();
    }

    /**
     * @return array{0: User, 1: User, 2: Academy, 3: AcademyDonate}
     */
    private function makeAcademyDonationFixture(): array
    {
        $owner = User::factory()->create(['pp' => 0, 'email_verified_at' => now()]);
        $donor = User::factory()->create([
            'email' => 'academy-donor-secret@example.test',
            'pp' => 1000,
            'email_verified_at' => now(),
        ]);
        $academy = Academy::factory()->create([
            'user_id' => $owner->id,
            'donation_enabled' => true,
        ]);
        $donation = app(AcademyDonateService::class)->createPointDonation($donor, $academy, 100, [], 'privacy-academy-1');

        return [$owner, $donor, $academy, $donation];
    }

    /**
     * @return array{0: User, 1: User, 2: Course, 3: CourseDonate}
     */
    private function makeCourseDonationFixture(): array
    {
        $owner = User::factory()->create(['pp' => 0, 'email_verified_at' => now()]);
        $donor = User::factory()->create([
            'email' => 'course-donor-secret@example.test',
            'pp' => 1000,
            'email_verified_at' => now(),
        ]);
        $course = Course::factory()->create([
            'user_id' => $owner->id,
        ]);
        $donation = app(CourseDonateService::class)->createPointDonation($donor, $course, 100, [], 'privacy-course-1');

        return [$owner, $donor, $course, $donation];
    }

    private function makePlatformDonation(User $donor): Donate
    {
        return Donate::create([
            'donor_id' => $donor->id,
            'user_id' => $donor->id,
            'donor_name' => $donor->name,
            'amounts' => 100,
            'slip' => 'fixture.jpg',
            'transfer_date' => now()->toDateString(),
            'transfer_time' => '12:00:00',
            'status' => 1,
            'remaining_points' => 10000,
            'payment_method' => 'slip',
            'transaction_id' => 'TX-PRIVACY-1',
        ]);
    }

    public function test_academy_owner_does_not_see_donor_email(): void
    {
        [$owner, $donor, $academy, $donation] = $this->makeAcademyDonationFixture();

        $res = $this->actingAs($owner, 'api')
            ->getJson("/api/academies/{$academy->id}/donations")
            ->assertOk();

        $rows = $res->json('data');
        $this->assertNotEmpty($rows);
        $row = collect($rows)->firstWhere('id', $donation->id);

        $this->assertNotNull($row);
        $this->assertSame($donation->id, $row['id']);
        $this->assertSame($donor->name, $row['donor_display_name']);
        $this->assertIsArray($row['donor']);
        $this->assertArrayHasKey('email', $row['donor']);
        $this->assertNull($row['donor']['email']);
    }

    public function test_platform_admin_sees_donor_email_on_academy_donations(): void
    {
        [, $donor, $academy, $donation] = $this->makeAcademyDonationFixture();
        $admin = $this->makePlatformAdmin();

        $res = $this->actingAs($admin, 'api')
            ->getJson("/api/academies/{$academy->id}/donations")
            ->assertOk();

        $rows = $res->json('data');
        $this->assertNotEmpty($rows);
        $row = collect($rows)->firstWhere('id', $donation->id);

        $this->assertNotNull($row);
        $this->assertSame($donation->id, $row['id']);
        $this->assertIsArray($row['donor']);
        $this->assertArrayHasKey('email', $row['donor']);
        $this->assertSame($donor->email, $row['donor']['email']);
    }

    public function test_course_owner_does_not_see_donor_email(): void
    {
        [$owner, $donor, $course, $donation] = $this->makeCourseDonationFixture();

        $res = $this->actingAs($owner, 'api')
            ->getJson("/api/courses/{$course->id}/donations")
            ->assertOk();

        $rows = $res->json('data');
        $this->assertNotEmpty($rows);
        $row = collect($rows)->firstWhere('id', $donation->id);

        $this->assertNotNull($row);
        $this->assertSame($donation->id, $row['id']);
        $this->assertSame($donor->name, $row['donor_display_name']);
        $this->assertIsArray($row['donor']);
        $this->assertArrayHasKey('email', $row['donor']);
        $this->assertNull($row['donor']['email']);
    }

    public function test_platform_admin_sees_donor_email_on_course_donations(): void
    {
        [, $donor, $course, $donation] = $this->makeCourseDonationFixture();
        $admin = $this->makePlatformAdmin();

        $res = $this->actingAs($admin, 'api')
            ->getJson("/api/courses/{$course->id}/donations")
            ->assertOk();

        $rows = $res->json('data');
        $this->assertNotEmpty($rows);
        $row = collect($rows)->firstWhere('id', $donation->id);

        $this->assertNotNull($row);
        $this->assertSame($donation->id, $row['id']);
        $this->assertIsArray($row['donor']);
        $this->assertArrayHasKey('email', $row['donor']);
        $this->assertSame($donor->email, $row['donor']['email']);
    }

    public function test_donor_sees_own_email_on_academy_donations(): void
    {
        [, $donor, , $donation] = $this->makeAcademyDonationFixture();

        $res = $this->actingAs($donor->fresh(), 'api')
            ->getJson('/api/me/academy-donations')
            ->assertOk();

        $rows = $res->json('data');
        $this->assertNotEmpty($rows);
        $row = collect($rows)->firstWhere('id', $donation->id);

        $this->assertNotNull($row);
        $this->assertSame($donation->id, $row['id']);
        $this->assertIsArray($row['donor']);
        $this->assertArrayHasKey('email', $row['donor']);
        $this->assertSame($donor->email, $row['donor']['email']);
    }

    public function test_donate_listing_does_not_expose_personal_code_to_strangers(): void
    {
        $donor = User::factory()->create([
            'personal_code' => '99887766',
            'email_verified_at' => now(),
        ]);
        $stranger = User::factory()->create(['email_verified_at' => now()]);
        $donate = $this->makePlatformDonation($donor);

        $res = $this->actingAs($stranger, 'api')
            ->getJson('/api/donates')
            ->assertOk();

        $rows = $res->json('donates.data');
        $this->assertNotEmpty($rows);
        $row = collect($rows)->firstWhere('id', $donate->id);

        $this->assertNotNull($row);
        $this->assertIsArray($row['donor']);
        $this->assertArrayNotHasKey('personal_code', $row['donor']);
        $this->assertArrayHasKey('id', $row['donor']);
        $this->assertArrayHasKey('name', $row['donor']);
        $this->assertArrayHasKey('username', $row['donor']);
        $this->assertSame($donor->id, $row['donor']['id']);
    }

    public function test_welcome_page_still_exposes_personal_code_on_donates(): void
    {
        User::factory()->create(['id' => 1]);
        $donor = User::factory()->create([
            'personal_code' => '99887755',
            'email_verified_at' => now(),
        ]);
        $donate = $this->makePlatformDonation($donor);

        $res = $this->getJson('/api/welcome')->assertOk();

        $rows = $res->json('donates');
        $this->assertNotEmpty($rows);
        $row = collect($rows)->firstWhere('id', $donate->id);

        $this->assertNotNull($row);
        $this->assertIsArray($row['donor']);
        $this->assertArrayHasKey('personal_code', $row['donor']);
        $this->assertSame($donor->personal_code, $row['donor']['personal_code']);
    }
}
