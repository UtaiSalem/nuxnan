<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseMember;
use App\Models\User;
use App\Services\CourseDonateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A donation ticked "ไม่ประสงค์ออกนาม" must not identify its donor on the
 * claimable list, which every course member can open. The display name and the
 * personal code were already masked; the avatar was not.
 */
class CourseDonorAnonymityTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: User, 1: User, 2: Course} */
    private function setupDonationTest(): array
    {
        $owner = User::factory()->create();
        $donor = User::factory()->create([
            'name' => 'สมชาย ใจดี',
            'pp' => 1000,
            'profile_photo_path' => 'donor-avatars/somchai.jpg',
        ]);
        $claimer = User::factory()->create(['pp' => 0]);
        $course = Course::factory()->create(['user_id' => $owner->id, 'donation_enabled' => true]);
        CourseMember::create(['course_id' => $course->id, 'user_id' => $claimer->id]);

        return [$donor, $claimer, $course];
    }

    public function test_anonymous_donation_hides_the_donor_avatar(): void
    {
        [$donor, $claimer, $course] = $this->setupDonationTest();

        app(CourseDonateService::class)->createPointDonation($donor, $course, 270, ['anonymous' => true], 'anon-key-1');

        $response = $this->actingAs($claimer, 'api')
            ->getJson("/api/courses/{$course->id}/donations/claimable")
            ->assertOk()
            ->assertJsonPath('donations.0.donor_display_name', 'ผู้ไม่ประสงค์ออกนาม')
            ->assertJsonPath('donations.0.donor_avatar', null)
            ->assertJsonPath('donations.0.donor_personal_code', null);

        // The avatar accessor falls back to a ui-avatars URL carrying the donor's
        // name, so an unmasked avatar leaks the name even without a photo.
        $body = $response->getContent();
        $this->assertStringNotContainsString('somchai.jpg', $body);
        $this->assertStringNotContainsString($donor->personal_code, $body);
        $this->assertStringNotContainsString('ui-avatars.com', $body);
    }

    public function test_named_donation_still_shows_the_donor_avatar(): void
    {
        [$donor, $claimer, $course] = $this->setupDonationTest();

        app(CourseDonateService::class)->createPointDonation($donor, $course, 270, ['anonymous' => false], 'named-key-1');

        $this->actingAs($claimer, 'api')
            ->getJson("/api/courses/{$course->id}/donations/claimable")
            ->assertOk()
            ->assertJsonPath('donations.0.donor_avatar', $donor->avatar)
            ->assertJsonPath('donations.0.donor_personal_code', $donor->personal_code);

        $this->assertStringContainsString('/storage/donor-avatars/somchai.jpg', $donor->avatar);
    }
}
