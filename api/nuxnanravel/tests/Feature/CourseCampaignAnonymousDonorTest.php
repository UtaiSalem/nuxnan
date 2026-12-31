<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseDonate;
use App\Models\CourseMember;
use App\Models\CoursePointAccount;
use App\Models\CoursePointCampaign;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * หน้าจอ "ดูผู้บริจาคก่อนรับแต้ม" ของ campaign (POST .../campaigns/{campaign}/view)
 * ต้องไม่ปล่อยข้อมูลผู้บริจาคที่ติ๊ก "ไม่ประสงค์ออกนาม" ออกไปให้สมาชิกคนอื่นเห็น
 */
class CourseCampaignAnonymousDonorTest extends TestCase
{
    use RefreshDatabase;

    private const ANONYMOUS_LABEL = 'ผู้ไม่ประสงค์ออกนาม';

    private const DONOR_NAME = 'SecretDonorRealName';

    private const DONOR_ALIAS = 'DonorChosenAliasXYZ';

    public function test_view_hides_identity_of_anonymous_donor(): void
    {
        [$course, $campaign, $student] = $this->fixture();
        $donor = $this->donor(['profile_photo_path' => 'profile-photos/secret.jpg']);
        $this->donate($course, $donor, true);

        $response = $this->actingAs($student, 'api')
            ->postJson("/api/courses/{$course->id}/points/campaigns/{$campaign->id}/view")
            ->assertOk()
            ->assertJsonPath('donation.anonymous', true)
            ->assertJsonPath('donation.donor_display_name', self::ANONYMOUS_LABEL)
            ->assertJsonPath('donor.username', null)
            ->assertJsonPath('donor.avatar', null)
            ->assertJsonMissingPath('donor.id')
            ->assertJsonMissingPath('donor.name')
            ->assertJsonMissingPath('donor.personal_code')
            ->assertJsonMissingPath('donor.profile');

        // ชื่อ/ชื่อที่ตั้งเองเป็น ASCII โดยตั้งใจ — response()->json() จะ escape อักษรไทยเป็น \uXXXX
        // ทำให้ assertStringNotContainsString ของข้อความไทยผ่านทั้งที่ข้อมูลหลุดจริง
        $body = $response->getContent();
        foreach ([$donor->name, $donor->username, $donor->personal_code, $donor->email, self::DONOR_ALIAS, 'secret.jpg'] as $secret) {
            $this->assertStringNotContainsString($secret, $body);
        }
    }

    /**
     * กับดัก: User::getAvatarAttribute() ไม่เคยคืน null — ถ้าไม่มี profile_photo_path
     * มันคืน URL ของ ui-avatars.com ที่ฝังชื่อจริงไว้ ผู้บริจาคนิรนามที่ไม่มีรูปจึงหลุดชื่อได้
     */
    public function test_view_does_not_leak_ui_avatars_url_of_anonymous_donor_without_photo(): void
    {
        [$course, $campaign, $student] = $this->fixture();
        $donor = $this->donor(['profile_photo_path' => null]);
        $this->donate($course, $donor, true);

        $body = $this->actingAs($student, 'api')
            ->postJson("/api/courses/{$course->id}/points/campaigns/{$campaign->id}/view")
            ->assertOk()
            ->assertJsonPath('donor.avatar', null)
            ->getContent();

        $this->assertStringNotContainsString('ui-avatars.com', $body);
        $this->assertStringNotContainsString($donor->name, $body);
        $this->assertStringNotContainsString(urlencode($donor->name), $body);
    }

    public function test_view_still_shows_donor_who_did_not_ask_to_be_anonymous(): void
    {
        [$course, $campaign, $student] = $this->fixture();
        $donor = $this->donor(['profile_photo_path' => 'profile-photos/open.jpg']);
        $this->donate($course, $donor, false);

        $this->actingAs($student, 'api')
            ->postJson("/api/courses/{$course->id}/points/campaigns/{$campaign->id}/view")
            ->assertOk()
            ->assertJsonPath('donation.anonymous', false)
            ->assertJsonPath('donation.donor_display_name', self::DONOR_ALIAS)
            ->assertJsonPath('donor.username', $donor->username)
            ->assertJsonPath('donor.avatar', $donor->avatar);
    }

    public function test_view_falls_back_to_donor_name_when_donation_has_no_display_name(): void
    {
        [$course, $campaign, $student] = $this->fixture();
        $donor = $this->donor();
        $this->donate($course, $donor, false, ['donor_display_name' => null]);

        $this->actingAs($student, 'api')
            ->postJson("/api/courses/{$course->id}/points/campaigns/{$campaign->id}/view")
            ->assertOk()
            ->assertJsonPath('donation.donor_display_name', $donor->name);
    }

    public function test_claim_records_viewed_donor_from_donation_not_from_client(): void
    {
        [$course, $campaign, $student] = $this->fixture();
        $donor = $this->donor();
        $donation = $this->donate($course, $donor, true);
        $impostor = User::factory()->create();

        $this->actingAs($student, 'api')
            ->postJson("/api/courses/{$course->id}/points/campaigns/{$campaign->id}/claim", [
                'viewed_donation_id' => $donation->id,
                'viewed_donor_id' => $impostor->id,
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('course_point_campaign_claims', [
            'campaign_id' => $campaign->id,
            'user_id' => $student->id,
            'viewed_donation_id' => $donation->id,
            'viewed_donor_id' => $donor->id,
        ]);
        $this->assertDatabaseMissing('course_point_campaign_claims', [
            'campaign_id' => $campaign->id,
            'viewed_donor_id' => $impostor->id,
        ]);
    }

    public function test_claim_ignores_a_donation_from_another_course(): void
    {
        [$course, $campaign, $student] = $this->fixture();
        $other = Course::factory()->create(['user_id' => User::factory()->create()->id]);
        $foreign = $this->donate($other, $this->donor(), false);

        $this->actingAs($student, 'api')
            ->postJson("/api/courses/{$course->id}/points/campaigns/{$campaign->id}/claim", [
                'viewed_donation_id' => $foreign->id,
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('course_point_campaign_claims', [
            'campaign_id' => $campaign->id,
            'viewed_donation_id' => $foreign->id,
        ]);
        $this->assertSame(60, $foreign->fresh()->remaining_points);
    }

    private function donor(array $attributes = []): User
    {
        return User::factory()->create($attributes + ['name' => self::DONOR_NAME]);
    }

    private function donate(Course $course, User $donor, bool $anonymous, array $attributes = []): CourseDonate
    {
        return CourseDonate::create($attributes + [
            'course_id' => $course->id,
            'donor_id' => $donor->id,
            'donor_display_name' => self::DONOR_ALIAS,
            'donation_type' => CourseDonate::TYPE_POINT,
            'points_amount' => 100,
            'remaining_points' => 60,
            'status' => CourseDonate::STATUS_APPROVED,
            'anonymous' => $anonymous,
        ]);
    }

    /** @return array{0: Course, 1: CoursePointCampaign, 2: User} */
    private function fixture(): array
    {
        $owner = User::factory()->create();
        $student = User::factory()->create();
        $course = Course::factory()->create(['user_id' => $owner->id]);
        CourseMember::create(['course_id' => $course->id, 'user_id' => $student->id]);
        $account = CoursePointAccount::create(['course_id' => $course->id, 'balance' => 100]);
        $campaign = CoursePointCampaign::create(['course_point_account_id' => $account->id, 'course_id' => $course->id, 'title' => 'Test', 'points_per_claim' => 50, 'max_claims' => null, 'status' => 'active', 'campaign_type' => 'manual_claim', 'eligible_type' => 'all_enrolled', 'created_by' => $owner->id]);

        return [$course, $campaign, $student];
    }
}
