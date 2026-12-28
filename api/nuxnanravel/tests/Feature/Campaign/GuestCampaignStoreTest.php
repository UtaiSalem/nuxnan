<?php

namespace Tests\Feature\Campaign;

use App\Enums\CampaignPaymentStatus;
use App\Enums\CampaignReviewStatus;
use App\Enums\CampaignScopeType;
use App\Enums\CampaignType;
use App\Enums\CourseLifecycleState;
use App\Models\Academy;
use App\Models\Advert;
use App\Models\Course;
use App\Models\PlearndAdmin;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GuestCampaignStoreTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');
        config([
            'campaign.transfer_account' => ['bank_name' => 'Test Bank', 'account_number' => 'test-account', 'account_name' => 'Test Account'],
            'campaign.ad_price_per_view_second' => 0.10,
            'campaign.guest.rate_limits.create_per_hour' => 3,
            'campaign.guest.rate_limits.requests_per_hour' => 20,
        ]);
        foreach (['SUPER_ADMIN', 'ADMIN', 'PLEARND_ADMIN', 'MEMBER'] as $role) {
            Role::firstOrCreate(['name' => $role]);
        }
    }

    private function activeCourse(array $override = []): Course
    {
        $course = Course::factory()->create(array_merge([
            'status' => 1,
            'end_date' => null,
            'academy_id' => Academy::factory()->create()->id,
        ], $override));
        $this->assertSame(CourseLifecycleState::Active, $course->lifecycleState());

        return $course;
    }

    private function validPayload(Course $course, array $override = []): array
    {
        return array_merge([
            'course_id' => $course->id,
            'title' => 'โฆษณาทดสอบ',
            'duration' => 10,
            'total_views' => 100,
            'budget_amount' => 100.00,
            'media_image' => UploadedFile::fake()->image('ad.png'),
            'slip' => UploadedFile::fake()->image('slip.png'),
            'transfer_date' => today()->toDateString(),
            'transfer_time' => '10:30',
            'guest_name' => 'ร้านทดสอบ',
            'guest_email' => 'shop@example.com',
        ], $override);
    }

    private function guestCampaign(Course $course): Advert
    {
        $response = $this->postJson('/api/campaigns/guest', $this->validPayload($course, [
            'guest_phone' => '081-234-5678',
            'guest_transfer_ref' => 'guest-transfer-private',
        ]))->assertCreated();

        return Advert::findOrFail($response->json('campaign.id'));
    }

    private function actor(string $role = 'MEMBER'): User
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->assignRole($role);

        return $user;
    }

    private function authenticate(User $user): void
    {
        $this->app['auth']->forgetGuards();
        $this->app['tymon.jwt']->unsetToken();
        $this->withToken(JWTAuth::fromUser($user));
    }

    public function test_creates_guest_campaign_with_private_slip_without_activity(): void
    {
        $course = $this->activeCourse();
        $activitiesBefore = DB::table('activities')->count();
        $response = $this->postJson('/api/campaigns/guest', $this->validPayload($course, [
            'guest_phone' => '081-234-5678',
            'guest_transfer_ref' => 'transfer-123',
            'description' => 'รายละเอียดโฆษณา',
            'media_link' => 'https://example.com/shop',
        ]))->assertCreated()->assertJsonPath('success', true)->assertJsonPath('replayed', false);

        $campaign = Advert::findOrFail($response->json('campaign.id'));
        $this->assertNull($campaign->user_id);
        $this->assertNull($campaign->advertiser_id);
        $this->assertNull($campaign->beneficiary_id);
        $this->assertSame(CampaignType::ADVERTISEMENT, $campaign->campaign_type);
        $this->assertSame(CampaignScopeType::COURSE, $campaign->scope_type);
        $this->assertEquals($course->id, $campaign->course_id);
        $this->assertEquals($course->academy_id, $campaign->academy_id);
        $this->assertFalse($campaign->inherit_to_academy);
        $this->assertSame(CampaignPaymentStatus::PENDING_SLIP, $campaign->payment_status);
        $this->assertSame(CampaignReviewStatus::PENDING, $campaign->review_status);
        $this->assertSame(0, (int) $campaign->status);
        $this->assertSame('ร้านทดสอบ', $campaign->guest_name);
        $this->assertSame('shop@example.com', $campaign->guest_email);
        $this->assertSame('081-234-5678', $campaign->guest_phone);
        $this->assertSame('transfer-123', $campaign->guest_transfer_ref);
        $this->assertSame('รายละเอียดโฆษณา', $campaign->description);
        $this->assertSame('https://example.com/shop', $campaign->media_link);
        $this->assertSame('100.00', $campaign->budget_amount);
        $this->assertSame(100, (int) $campaign->amounts);
        $this->assertSame(100, (int) $campaign->remaining_views);
        $this->assertSame(0, (int) $campaign->exchange_points);
        $this->assertNull($campaign->active_from);
        $this->assertNull($campaign->active_until);
        $this->assertNull($campaign->idempotency_key);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $campaign->tracking_token);
        $response->assertJsonPath('tracking_token', $campaign->tracking_token)
            ->assertJsonPath('tracking_path', '/advertise/track/'.$campaign->tracking_token);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        Storage::disk('public')->assertExists('images/adverts/medias/'.$campaign->getRawOriginal('media_image'));
        Storage::disk('local')->assertExists('images/adverts/slips/'.$campaign->getRawOriginal('slip'));
        Storage::disk('public')->assertMissing('images/adverts/slips/'.$campaign->getRawOriginal('slip'));
        $this->assertSame($activitiesBefore, DB::table('activities')->count());
    }

    public function test_ignores_unvalidated_owner_scope_and_status_fields(): void
    {
        $course = $this->activeCourse();
        $other = $this->actor();
        $response = $this->postJson('/api/campaigns/guest', $this->validPayload($course, [
            'user_id' => $other->id, 'advertiser_id' => $other->id, 'beneficiary_id' => $other->id,
            'scope_type' => 'public', 'campaign_type' => 'x', 'payment_status' => 'paid',
            'review_status' => 'approved', 'status' => 1, 'academy_id' => null,
            'inherit_to_academy' => true, 'amounts' => 1, 'exchange_points' => 999,
            'remaining_views' => 999, 'tracking_token' => 'attacker-token', 'idempotency_key' => 'attacker-key',
            'active_from' => today()->toDateString(), 'active_until' => today()->addDay()->toDateString(),
        ]))->assertCreated();

        $campaign = Advert::findOrFail($response->json('campaign.id'));
        $this->assertDatabaseHas('adverts', [
            'id' => $campaign->id, 'user_id' => null, 'advertiser_id' => null, 'beneficiary_id' => null,
            'scope_type' => 'course', 'campaign_type' => 'advertisement', 'academy_id' => $course->academy_id,
            'payment_status' => 'pending_slip', 'review_status' => 'pending', 'status' => 0,
            'inherit_to_academy' => false, 'amounts' => 100, 'exchange_points' => 0,
            'remaining_views' => 100, 'idempotency_key' => null, 'active_from' => null, 'active_until' => null,
        ]);
        $this->assertNotSame('attacker-token', $campaign->tracking_token);
    }

    public function test_valid_member_jwt_still_creates_a_guest(): void
    {
        $course = $this->activeCourse();
        $this->authenticate($this->actor());
        $campaign = $this->guestCampaign($course);
        $this->assertNull($campaign->user_id);
        $this->assertNull($campaign->advertiser_id);
    }

    public function test_invalid_jwt_is_ignored(): void
    {
        $course = $this->activeCourse();
        $this->withToken('invalid.jwt.token');
        $this->assertNull($this->guestCampaign($course)->user_id);
    }

    public function test_accepts_email_only_phone_only_and_empty_honeypot(): void
    {
        $course = $this->activeCourse();
        $email = $this->postJson('/api/campaigns/guest', $this->validPayload($course))->assertCreated();
        $this->assertDatabaseHas('adverts', ['id' => $email->json('campaign.id'), 'guest_email' => 'shop@example.com', 'guest_phone' => null]);
        $phone = $this->postJson('/api/campaigns/guest', $this->validPayload($course, [
            'guest_email' => null, 'guest_phone' => '081-234-5678',
        ]))->assertCreated();
        $this->assertDatabaseHas('adverts', ['id' => $phone->json('campaign.id'), 'guest_email' => null, 'guest_phone' => '081-234-5678']);
        $this->postJson('/api/campaigns/guest', $this->validPayload($course, ['hp_website' => '']))->assertCreated();
    }

    public static function invalid_payloads(): array
    {
        return [
            'invalid_submission_key' => [['submission_key' => 'not-a-uuid'], ['submission_key']],
            'missing_contact' => [['guest_email' => null, 'guest_phone' => null], ['guest_email', 'guest_phone']],
            'phone_without_digits' => [['guest_phone' => '---'], ['guest_phone']],
            'short_phone' => [['guest_phone' => '12345'], ['guest_phone']],
            'long_phone' => [['guest_phone' => '1234567890123456'], ['guest_phone']],
            'phone_letters' => [['guest_phone' => '081abc5678'], ['guest_phone']],
            'honeypot' => [['hp_website' => 'https://spam.test'], ['hp_website']],
            'price_mismatch' => [['budget_amount' => 99], ['budget_amount']],
            'zero_duration' => [['duration' => 0], ['duration']],
            'zero_views' => [['total_views' => 0], ['total_views']],
            'invalid_budget' => [['budget_amount' => 'invalid'], ['budget_amount']],
            'invalid_link_protocol' => [['media_link' => 'ftp://example.com/ad'], ['media_link']],
            'long_title' => [['title' => str_repeat('a', 256)], ['title']],
            'old_transfer_date' => [['transfer_date' => '2019-12-31'], ['transfer_date']],
            'invalid_transfer_time' => [['transfer_time' => '25:00'], ['transfer_time']],
            'missing_course' => [['course_id' => 2147483647], ['course_id']],
        ];
    }

    #[DataProvider('invalid_payloads')]
    public function test_rejects_invalid_payload_without_storing_files(array $override, array $errors): void
    {
        $this->postJson('/api/campaigns/guest', $this->validPayload($this->activeCourse(), $override))
            ->assertUnprocessable()->assertJsonValidationErrors($errors);
        $this->assertDatabaseCount('adverts', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_preserves_fractional_budget_and_rounds_legacy_amounts(): void
    {
        $response = $this->postJson('/api/campaigns/guest', $this->validPayload($this->activeCourse(), [
            'duration' => 5, 'total_views' => 101, 'budget_amount' => 50.50,
        ]))->assertCreated();
        $campaign = Advert::findOrFail($response->json('campaign.id'));
        $this->assertSame('50.50', $campaign->budget_amount);
        $this->assertSame(51, (int) $campaign->amounts);
    }

    public static function unavailable_course_states(): array
    {
        return [
            'draft' => [['status' => 2]],
            'finalized' => [['finalization_status' => 'finalized']],
            'archived' => [['finalization_status' => 'archived']],
        ];
    }

    #[DataProvider('unavailable_course_states')]
    public function test_rejects_unavailable_course_lifecycle(array $state): void
    {
        $course = $this->activeCourse();
        $course->update($state);
        $this->postJson('/api/campaigns/guest', $this->validPayload($course))
            ->assertUnprocessable()->assertJsonValidationErrors('course_id');
    }

    public function test_rejects_archived_academy(): void
    {
        $course = $this->activeCourse();
        $course->academy->forceFill(['archived_at' => now()])->save();
        $this->postJson('/api/campaigns/guest', $this->validPayload($course))
            ->assertUnprocessable()->assertJsonValidationErrors('course_id');
    }

    public function test_rejects_video_and_oversized_media(): void
    {
        $course = $this->activeCourse();
        foreach ([UploadedFile::fake()->create('ad.mp4', 100, 'video/mp4'), UploadedFile::fake()->image('large.png')->size(2049)] as $file) {
            $this->postJson('/api/campaigns/guest', $this->validPayload($course, ['media_image' => $file]))
                ->assertUnprocessable()->assertJsonValidationErrors('media_image');
        }
    }

    public function test_successful_create_throttle_is_per_ip_and_expires(): void
    {
        $this->freezeTime();
        $course = $this->activeCourse();
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1']);
        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/campaigns/guest', $this->validPayload($course))->assertCreated();
        }
        $response = $this->postJson('/api/campaigns/guest', $this->validPayload($course))
            ->assertStatus(429)->assertJsonPath('success', false)->assertJsonPath('retry_after', 3600);
        $response->assertHeader('Retry-After', '3600');
        $this->assertCount(3, Storage::disk('public')->allFiles());
        $this->assertCount(3, Storage::disk('local')->allFiles());
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])
            ->postJson('/api/campaigns/guest', $this->validPayload($course))->assertCreated();
        $this->travel(61)->minutes();
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
            ->postJson('/api/campaigns/guest', $this->validPayload($course))->assertCreated();
    }

    public function test_validation_errors_do_not_consume_create_quota(): void
    {
        $course = $this->activeCourse();
        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/campaigns/guest', $this->validPayload($course, ['duration' => 0]))->assertUnprocessable();
        }
        $this->assertSame(0, RateLimiter::attempts('guest-campaign-create|127.0.0.1'));
        $this->postJson('/api/campaigns/guest', $this->validPayload($course))->assertCreated();
    }

    public function test_outer_throttle_counts_validation_errors(): void
    {
        config(['campaign.guest.rate_limits.requests_per_hour' => 3]);
        $course = $this->activeCourse();
        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/campaigns/guest', $this->validPayload($course, ['duration' => 0]))->assertUnprocessable();
        }
        $this->postJson('/api/campaigns/guest', $this->validPayload($course))->assertStatus(429);
        $this->assertDatabaseCount('adverts', 0);
    }

    public function test_cleans_up_both_files_when_database_insert_fails(): void
    {
        $course = $this->activeCourse();
        $dispatcher = Advert::getEventDispatcher();
        Advert::setEventDispatcher(clone $dispatcher);
        try {
            Advert::creating(fn () => throw new \RuntimeException('boom'));
            $this->postJson('/api/campaigns/guest', $this->validPayload($course))->assertStatus(500);
        } finally {
            Advert::setEventDispatcher($dispatcher);
        }

        $this->assertDatabaseCount('adverts', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame(0, RateLimiter::attempts('guest-campaign-create|127.0.0.1'));
    }

    public function test_course_owner_cannot_review_guest_but_super_admin_can(): void
    {
        $owner = $this->actor();
        $course = $this->activeCourse(['user_id' => $owner->id]);
        $campaign = $this->guestCampaign($course);
        $this->assertTrue($course->isAdmin($owner));
        $this->authenticate($owner);
        $this->patchJson('/api/campaigns/'.$campaign->id.'/review', ['action' => 'approve'])->assertForbidden();
        $this->assertSame(CampaignReviewStatus::PENDING, $campaign->fresh()->review_status);

        $this->authenticate($this->actor('SUPER_ADMIN'));
        $this->patchJson('/api/campaigns/'.$campaign->id.'/review', [
            'action' => 'approve',
            'seen_resubmitted_at' => $campaign->fresh()->resubmitted_at?->toJSON(),
        ])->assertOk();
        $this->assertSame(CampaignReviewStatus::APPROVED, $campaign->fresh()->review_status);
    }

    public function test_course_admin_cannot_review_guest(): void
    {
        $course = $this->activeCourse();
        $admin = $this->actor();
        $course->courseMembers()->create(['user_id' => $admin->id, 'role' => 4, 'status' => 1]);
        $this->assertTrue($course->isAdmin($admin));
        $campaign = $this->guestCampaign($course);
        $this->authenticate($admin);
        $this->patchJson('/api/campaigns/'.$campaign->id.'/review', ['action' => 'approve'])->assertForbidden();
    }

    public function test_academy_admin_cannot_update_guest_campaign(): void
    {
        $admin = $this->actor();
        $academy = Academy::factory()->create(['user_id' => $admin->id]);
        $course = $this->activeCourse(['academy_id' => $academy->id]);
        $campaign = $this->guestCampaign($course);
        $this->assertTrue($academy->userCan($admin, 'finance.manage'));
        $this->authenticate($admin);
        $url = '/api/academies/'.$academy->id.'/revenue/campaigns/';
        $this->patchJson($url.$campaign->id, ['status' => 1])->assertForbidden();
        $this->assertSame(0, (int) $campaign->fresh()->status);

        // Positive control proves the actor passes the academy middleware.
        $member = Advert::factory()->create(['user_id' => $admin->id, 'academy_id' => $academy->id, 'status' => 0]);
        $this->patchJson($url.$member->id, ['status' => 1])->assertOk();
    }

    public function test_guest_refund_is_blocked_and_member_payment_update_is_unchanged(): void
    {
        $campaign = $this->guestCampaign($this->activeCourse());
        $member = $this->actor();
        $memberCampaign = Advert::factory()->create(['user_id' => $member->id, 'payment_status' => 'paid']);
        $this->authenticate($this->actor('SUPER_ADMIN'));
        $this->patchJson('/api/campaigns/'.$campaign->id.'/payment', ['payment_status' => 'refunded'])->assertUnprocessable();
        $this->assertSame(CampaignPaymentStatus::PENDING_SLIP, $campaign->fresh()->payment_status);
        $this->assertNull($campaign->fresh()->refunded_at);
        $this->patchJson('/api/campaigns/'.$memberCampaign->id.'/payment', ['payment_status' => 'refunded'])->assertOk();
        $this->assertSame(CampaignPaymentStatus::REFUNDED, $memberCampaign->fresh()->payment_status);
    }

    public static function legacy_review_actions(): array
    {
        return ['approve' => ['approve'], 'reject' => ['reject']];
    }

    #[DataProvider('legacy_review_actions')]
    public function test_legacy_review_rejects_guest_without_changing_status(string $action): void
    {
        $campaign = $this->guestCampaign($this->activeCourse());
        $admin = $this->actor('PLEARND_ADMIN');
        PlearndAdmin::create(['user_id' => $admin->id]);
        $this->authenticate($admin);
        $this->patchJson('/api/plearnd-admin/advertises/'.$campaign->id.'/'.$action)->assertUnprocessable();
        $this->assertSame(0, (int) $campaign->fresh()->status);

        $member = Advert::factory()->create(['user_id' => $admin->id, 'status' => 0]);
        $this->patchJson('/api/plearnd-admin/advertises/'.$member->id.'/'.$action)->assertOk();
        $this->assertSame($action === 'approve' ? 1 : 2, (int) $member->fresh()->status);
    }

    public function test_course_widget_includes_approved_guest_without_private_data(): void
    {
        $course = $this->activeCourse();
        $campaign = $this->guestCampaign($course);
        $this->authenticate($this->actor('SUPER_ADMIN'));
        $this->patchJson('/api/campaigns/'.$campaign->id.'/review', [
            'action' => 'approve',
            'seen_resubmitted_at' => $campaign->fresh()->resubmitted_at?->toJSON(),
        ])->assertOk();
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $this->app['tymon.jwt']->unsetToken();

        $response = $this->getJson('/api/campaigns/widget?scope=course&course_id='.$course->id)->assertOk();
        $this->assertContains($campaign->id, array_column($response->json('campaigns'), 'id'));
        foreach (['tracking_token', 'guest_email', 'guest_phone', 'guest_transfer_ref',
            $campaign->tracking_token, $campaign->guest_email, $campaign->guest_phone,
            $campaign->guest_transfer_ref, $campaign->getRawOriginal('slip')] as $private) {
            $this->assertStringNotContainsString($private, $response->getContent());
        }
    }

    public function test_legacy_widget_excludes_guest_course_ads_and_keeps_public_ads(): void
    {
        $campaign = $this->guestCampaign($this->activeCourse());
        $campaign->update(['status' => 1, 'review_status' => 'approved', 'payment_status' => 'paid']);
        $owner = $this->actor();
        $public = Advert::factory()->create(['user_id' => $owner->id, 'scope_type' => 'public', 'status' => 1]);

        $response = $this->getJson('/api/advertises/widget')->assertOk();
        $ids = array_column($response->json('advertises'), 'id');
        $this->assertNotContains($campaign->id, $ids);
        $this->assertContains($public->id, $ids);
    }

    public function test_incomplete_transfer_account_rejects_without_files_or_rows(): void
    {
        $course = $this->activeCourse();
        foreach (['bank_name', 'account_number', 'account_name'] as $field) {
            $original = config('campaign.transfer_account.'.$field);
            foreach ([null, '   '] as $value) {
                config(['campaign.transfer_account.'.$field => $value]);
                $this->postJson('/api/campaigns/guest', $this->validPayload($course))
                    ->assertUnprocessable()->assertJsonValidationErrors('transfer_account')
                    ->assertJsonPath('errors.transfer_account.0', 'ระบบยังไม่เปิดรับโฆษณาจากบุคคลทั่วไป');
            }
            config(['campaign.transfer_account.'.$field => $original]);
        }
        $this->assertDatabaseCount('adverts', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame(0, RateLimiter::attempts('guest-campaign-create|127.0.0.1'));
    }

    public function test_same_submission_replays_even_at_full_creation_quota(): void
    {
        config(['campaign.guest.rate_limits.create_per_hour' => 1]);
        $course = $this->activeCourse();
        $key = 'abcdefab-1234-4234-8234-abcdefabcdef';
        $first = $this->postJson('/api/campaigns/guest', $this->validPayload($course, ['submission_key' => $key]))
            ->assertCreated()->assertJsonPath('replayed', false);
        $files = [Storage::disk('public')->allFiles(), Storage::disk('local')->allFiles()];
        $token = hash_hmac('sha256', 'guest-campaign|'.$key, (string) config('app.key'));
        $first->assertJsonPath('tracking_token', $token);
        $expected = $first->json();
        $expected['replayed'] = true;
        foreach ([$key, strtoupper($key)] as $submissionKey) {
            $response = $this->postJson('/api/campaigns/guest', $this->validPayload($course, ['submission_key' => $submissionKey]))
                ->assertOk()->assertExactJson($expected)->assertHeader('Referrer-Policy', 'no-referrer');
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        }
        $this->assertDatabaseCount('adverts', 1);
        $this->assertNull(Advert::sole()->idempotency_key);
        $this->assertSame($files, [Storage::disk('public')->allFiles(), Storage::disk('local')->allFiles()]);
        $this->assertSame(1, RateLimiter::attempts('guest-campaign-create|127.0.0.1'));
        $blocked = $this->postJson('/api/campaigns/guest', $this->validPayload($course))->assertStatus(429)
            ->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringContainsString('no-store', $blocked->headers->get('Cache-Control'));
    }

    public function test_distinct_submission_keys_create_distinct_rows(): void
    {
        $course = $this->activeCourse();
        $tokens = [];
        foreach (['abcdefab-1234-4234-8234-abcdefabcdef', 'abcdefab-1234-4234-8234-abcdefabcdea'] as $key) {
            $tokens[] = $this->postJson('/api/campaigns/guest', $this->validPayload($course, ['submission_key' => $key]))
                ->assertCreated()->assertJsonPath('replayed', false)->json('tracking_token');
        }
        $this->assertNotSame($tokens[0], $tokens[1]);
        $this->assertDatabaseCount('adverts', 2);
        $this->assertSame(2, RateLimiter::attempts('guest-campaign-create|127.0.0.1'));
    }

    public function test_racing_submission_returns_winner_and_deletes_only_losing_files(): void
    {
        $course = $this->activeCourse();
        $dispatcher = Advert::getEventDispatcher();
        Advert::setEventDispatcher(clone $dispatcher);
        $winnerId = null;
        try {
            Advert::creating(function (Advert $advert) use (&$winnerId) {
                $attributes = $advert->getAttributes();
                $attributes['media_image'] = 'winner.png';
                $attributes['slip'] = 'winner-slip.png';
                $winnerId = DB::table('adverts')->insertGetId($attributes);
                Storage::disk('public')->put('images/adverts/medias/winner.png', 'winner');
                Storage::disk('local')->put('images/adverts/slips/winner-slip.png', 'winner');
            });
            $response = $this->postJson('/api/campaigns/guest', $this->validPayload($course, [
                'submission_key' => 'abcdefab-1234-4234-8234-abcdefabcdef',
            ]))->assertOk()->assertJsonPath('replayed', true);
        } finally {
            Advert::setEventDispatcher($dispatcher);
        }
        $this->assertNotNull($winnerId);
        $response->assertJsonPath('campaign.id', $winnerId)->assertJsonPath('tracking_token', Advert::findOrFail($winnerId)->tracking_token);
        $this->assertDatabaseCount('adverts', 1);
        $this->assertNull(Advert::sole()->idempotency_key);
        $this->assertSame(['images/adverts/medias/winner.png'], Storage::disk('public')->allFiles());
        $this->assertSame(['images/adverts/slips/winner-slip.png'], Storage::disk('local')->allFiles());
        $this->assertSame(0, RateLimiter::attempts('guest-campaign-create|127.0.0.1'));
    }
}
