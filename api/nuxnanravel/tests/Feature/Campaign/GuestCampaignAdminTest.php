<?php

namespace Tests\Feature\Campaign;

use App\Enums\CampaignPaymentStatus;
use App\Enums\CampaignReviewStatus;
use App\Models\Academy;
use App\Models\Advert;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\PlearndAdmin;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GuestCampaignAdminTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET_NAME = 'ร้านลับ-G4N';

    private const SECRET_EMAIL = 'g4-secret@example.test';

    private const SECRET_PHONE = '0899990004';

    private const SECRET_REF = 'REF-G4-SECRET';

    private const SECRET_SLIP = 'g4-secret-slip.png';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');
        config([
            'campaign.guest.rate_limits.track_per_minute' => 60,
            'campaign.guest.rate_limits.requests_per_hour' => 20,
            'campaign.guest.rate_limits.resubmit_per_hour' => 5,
        ]);
        foreach (['SUPER_ADMIN', 'ADMIN', 'PLEARND_ADMIN', 'MEMBER'] as $role) {
            Role::firstOrCreate(['name' => $role]);
        }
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

    private function clearAuth(): void
    {
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $this->app['tymon.jwt']->unsetToken();
    }

    private function guestCampaign(array $overrides = [], ?Course $course = null): Advert
    {
        $course ??= Course::factory()->create([
            'status' => 1,
            'end_date' => null,
            'academy_id' => Academy::factory()->create()->id,
        ]);

        $slip = $overrides['slip'] ?? self::SECRET_SLIP;

        $campaign = Advert::factory()->create(array_merge([
            'user_id' => null,
            'advertiser_id' => null,
            'scope_type' => 'course',
            'campaign_type' => 'advertisement',
            'course_id' => $course->id,
            'academy_id' => $course->academy_id,
            'tracking_token' => bin2hex(random_bytes(32)),
            'review_status' => 'pending',
            'payment_status' => 'pending_slip',
            'status' => 0,
            'rejection_reason' => null,
            'resubmitted_at' => null,
            'guest_name' => self::SECRET_NAME,
            'guest_email' => self::SECRET_EMAIL,
            'guest_phone' => self::SECRET_PHONE,
            'guest_transfer_ref' => self::SECRET_REF,
            'slip' => $slip,
            'media_image' => 'g4-media.png',
            'remaining_views' => 100,
            'total_views' => 100,
            'active_from' => null,
            'active_until' => null,
            'transfer_date' => '2026-12-28',
            'transfer_time' => '09:00',
        ], $overrides));

        Storage::disk('local')->put('images/adverts/slips/'.$slip, 'slip-bytes');
        Storage::disk('public')->put('images/adverts/medias/g4-media.png', 'media-bytes');

        return $campaign;
    }

    private function memberCampaign(array $overrides = []): Advert
    {
        $member = $this->actor();

        return Advert::factory()->create(array_merge([
            'user_id' => $member->id,
            'advertiser_id' => $member->id,
            'scope_type' => 'public',
            'campaign_type' => 'advertisement',
            'review_status' => 'pending',
            'payment_status' => 'paid',
            'status' => 0,
            'remaining_views' => 100,
            'total_views' => 100,
        ], $overrides));
    }

    private function resubmitPayload(array $overrides = []): array
    {
        return array_merge([
            'slip' => UploadedFile::fake()->image('resubmit-slip.png'),
            'transfer_date' => today()->toDateString(),
            'transfer_time' => '14:30',
        ], $overrides);
    }

    public function test_admin_index_returns_guest_contact_and_pagination_meta(): void
    {
        $token = str_repeat('e', 64);
        $guest = $this->guestCampaign(['tracking_token' => $token]);
        $member = $this->memberCampaign();

        $this->authenticate($this->actor('SUPER_ADMIN'));

        $page1 = $this->getJson('/api/campaigns/admin?per_page=1')->assertOk();
        $page2 = $this->getJson('/api/campaigns/admin?per_page=1&page=2')->assertOk();

        $this->assertGreaterThanOrEqual(2, $page1->json('campaigns.meta.last_page'));
        $this->assertSame(1, $page1->json('campaigns.meta.current_page'));
        $this->assertSame(1, $page1->json('campaigns.meta.per_page'));
        $this->assertGreaterThanOrEqual(2, $page1->json('campaigns.meta.total'));
        $this->assertNotNull($page1->json('campaigns.links'));

        $rows = collect(array_merge(
            $page1->json('campaigns.data', []),
            $page2->json('campaigns.data', []),
        ));

        $guestRow = $rows->firstWhere('id', $guest->id);
        $memberRow = $rows->firstWhere('id', $member->id);

        $this->assertNotNull($guestRow);
        $this->assertNotNull($memberRow);

        $this->assertTrue($guestRow['is_guest']);
        $this->assertSame([
            'name' => self::SECRET_NAME,
            'email' => self::SECRET_EMAIL,
            'phone' => self::SECRET_PHONE,
            'transfer_ref' => self::SECRET_REF,
            'tracking_path' => '/advertise/track/'.$token,
        ], $guestRow['guest']);

        $this->assertFalse($memberRow['is_guest']);
        $this->assertNull($memberRow['guest']);

        $this->assertStringNotContainsString(self::SECRET_SLIP, $page1->getContent());
        $this->assertStringNotContainsString(self::SECRET_SLIP, $page2->getContent());
    }

    public function test_admin_index_forbidden_for_non_platform_admin(): void
    {
        $this->authenticate($this->actor('MEMBER'));

        $this->getJson('/api/campaigns/admin')->assertForbidden();
    }

    public function test_guest_private_values_never_leave_non_admin_endpoints(): void
    {
        $academyAdmin = $this->actor();
        $courseAdmin = $this->actor();
        $academy = Academy::factory()->create(['user_id' => $academyAdmin->id]);
        $course = Course::factory()->create([
            'user_id' => $courseAdmin->id,
            'academy_id' => $academy->id,
            'status' => 1,
            'end_date' => null,
        ]);

        $token = str_repeat('e', 64);
        $guest = $this->guestCampaign(['tracking_token' => $token], $course);
        $secrets = [
            self::SECRET_NAME,
            self::SECRET_EMAIL,
            self::SECRET_PHONE,
            self::SECRET_REF,
            $token,
            self::SECRET_SLIP,
        ];

        $modelJson = $guest->fresh()->toJson();
        $this->assertStringNotContainsString('guest_name', $modelJson);
        foreach ($secrets as $secret) {
            $this->assertStringNotContainsString($secret, $modelJson);
        }

        // 1. PATCH /api/campaigns/{campaign}/review
        $this->authenticate($this->actor('SUPER_ADMIN'));
        $reviewResponse = $this->patchJson('/api/campaigns/'.$guest->id.'/review', [
            'action' => 'approve',
            'seen_resubmitted_at' => null,
        ])->assertOk();
        foreach ($secrets as $secret) {
            $this->assertStringNotContainsString($secret, $reviewResponse->getContent());
        }

        // 2. GET /api/campaigns/widget
        $this->clearAuth();
        $widgetResponse = $this->getJson('/api/campaigns/widget?scope=course&course_id='.$course->id)->assertOk();
        $this->assertContains($guest->id, array_column($widgetResponse->json('campaigns'), 'id'));
        foreach ($secrets as $secret) {
            $this->assertStringNotContainsString($secret, $widgetResponse->getContent());
        }

        // 3. GET /api/courses/{course}/campaigns/manage
        $this->authenticate($courseAdmin);
        $courseManageResponse = $this->getJson('/api/courses/'.$course->id.'/campaigns/manage')->assertOk();
        $this->assertContains($guest->id, array_column($courseManageResponse->json('campaigns'), 'id'));
        foreach ($secrets as $secret) {
            $this->assertStringNotContainsString($secret, $courseManageResponse->getContent());
        }

        // 4. GET /api/academies/{academy}/campaigns/manage
        $this->authenticate($academyAdmin);
        $academyManageResponse = $this->getJson('/api/academies/'.$academy->id.'/campaigns/manage')->assertOk();
        $this->assertContains($guest->id, array_column($academyManageResponse->json('campaigns'), 'id'));
        foreach ($secrets as $secret) {
            $this->assertStringNotContainsString($secret, $academyManageResponse->getContent());
        }

        // 5. GET /api/academies/{academy}/revenue/campaigns
        $academyRevenueResponse = $this->getJson('/api/academies/'.$academy->id.'/revenue/campaigns')->assertOk();
        $this->assertContains($guest->id, array_column($academyRevenueResponse->json('campaigns'), 'id'));
        foreach ($secrets as $secret) {
            $this->assertStringNotContainsString($secret, $academyRevenueResponse->getContent());
        }

        // 6. GET /api/plearnd-admin/advertises
        $plearndAdmin = $this->actor('PLEARND_ADMIN');
        PlearndAdmin::create(['user_id' => $plearndAdmin->id]);
        $this->authenticate($plearndAdmin);
        $legacyAdminResponse = $this->getJson('/api/plearnd-admin/advertises')->assertOk();
        $this->assertContains($guest->id, array_column($legacyAdminResponse->json('advertises'), 'id'));
        foreach ($secrets as $secret) {
            $this->assertStringNotContainsString($secret, $legacyAdminResponse->getContent());
        }
    }

    public function test_review_guest_without_seen_key_is_422(): void
    {
        $guest = $this->guestCampaign();
        $this->authenticate($this->actor('SUPER_ADMIN'));

        $this->patchJson('/api/campaigns/'.$guest->id.'/review', [
            'action' => 'approve',
        ])->assertUnprocessable()->assertJsonValidationErrors('seen_resubmitted_at');
        $this->assertSame(CampaignReviewStatus::PENDING, $guest->fresh()->review_status);

        $this->patchJson('/api/campaigns/'.$guest->id.'/review', [
            'action' => 'reject',
            'rejection_reason' => 'สลิปไม่ชัด',
        ])->assertUnprocessable()->assertJsonValidationErrors('seen_resubmitted_at');
        $this->assertSame(CampaignReviewStatus::PENDING, $guest->fresh()->review_status);
    }

    public function test_review_guest_with_stale_seen_is_409_and_unchanged(): void
    {
        $t1 = now()->subMinutes(5);
        $t2 = now();
        $guest = $this->guestCampaign(['resubmitted_at' => $t2]);

        $this->authenticate($this->actor('SUPER_ADMIN'));

        $this->patchJson('/api/campaigns/'.$guest->id.'/review', [
            'action' => 'approve',
            'seen_resubmitted_at' => $t1->toJSON(),
        ])->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'campaign_changed');

        $this->assertSame(CampaignReviewStatus::PENDING, $guest->fresh()->review_status);

        $this->patchJson('/api/campaigns/'.$guest->id.'/review', [
            'action' => 'reject',
            'rejection_reason' => 'สลิปไม่ชัด',
            'seen_resubmitted_at' => $t1->toJSON(),
        ])->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'campaign_changed');

        $this->assertSame(CampaignReviewStatus::PENDING, $guest->fresh()->review_status);
    }

    public function test_review_guest_seen_null_vs_value(): void
    {
        $this->authenticate($this->actor('SUPER_ADMIN'));

        $nullRow = $this->guestCampaign(['resubmitted_at' => null]);
        $this->patchJson('/api/campaigns/'.$nullRow->id.'/review', [
            'action' => 'approve',
            'seen_resubmitted_at' => now()->toJSON(),
        ])->assertStatus(409)->assertJsonPath('code', 'campaign_changed');
        $this->assertSame(CampaignReviewStatus::PENDING, $nullRow->fresh()->review_status);

        $this->patchJson('/api/campaigns/'.$nullRow->id.'/review', [
            'action' => 'approve',
            'seen_resubmitted_at' => null,
        ])->assertOk();
        $this->assertSame(CampaignReviewStatus::APPROVED, $nullRow->fresh()->review_status);

        $datedRow = $this->guestCampaign(['resubmitted_at' => now()]);
        $this->patchJson('/api/campaigns/'.$datedRow->id.'/review', [
            'action' => 'approve',
            'seen_resubmitted_at' => null,
        ])->assertStatus(409)->assertJsonPath('code', 'campaign_changed');
        $this->assertSame(CampaignReviewStatus::PENDING, $datedRow->fresh()->review_status);
    }

    public static function isoVariants(): array
    {
        return [
            'laravel_to_json' => ['toJSON'],
            'js_milliseconds_z' => ['js'],
            'bangkok_offset' => ['bangkok'],
        ];
    }

    #[DataProvider('isoVariants')]
    public function test_review_guest_seen_accepts_iso_variants(string $variant): void
    {
        $t = now()->startOfSecond();
        $guest = $this->guestCampaign(['resubmitted_at' => $t]);

        $formatted = match ($variant) {
            'toJSON' => $t->toJSON(),
            'js' => $t->copy()->utc()->format('Y-m-d\TH:i:s.v\Z'),
            'bangkok' => $t->copy()->setTimezone('Asia/Bangkok')->toIso8601String(),
        };

        $this->authenticate($this->actor('SUPER_ADMIN'));
        $this->patchJson('/api/campaigns/'.$guest->id.'/review', [
            'action' => 'approve',
            'seen_resubmitted_at' => $formatted,
        ])->assertOk();

        $this->assertSame(CampaignReviewStatus::APPROVED, $guest->fresh()->review_status);
    }

    public function test_review_guest_seen_invalid_date_is_422(): void
    {
        $guest = $this->guestCampaign();
        $this->authenticate($this->actor('SUPER_ADMIN'));

        $this->patchJson('/api/campaigns/'.$guest->id.'/review', [
            'action' => 'approve',
            'seen_resubmitted_at' => 'not-a-date',
        ])->assertUnprocessable()->assertJsonValidationErrors('seen_resubmitted_at');
    }

    public function test_review_state_error_wins_over_revision(): void
    {
        $guest = $this->guestCampaign([
            'review_status' => 'approved',
            'status' => 1,
            'resubmitted_at' => now(),
        ]);

        $this->authenticate($this->actor('SUPER_ADMIN'));

        $this->patchJson('/api/campaigns/'.$guest->id.'/review', [
            'action' => 'approve',
            'seen_resubmitted_at' => now()->subHour()->toJSON(),
        ])->assertUnprocessable();
    }

    public function test_pause_guest_without_seen_key_is_ok(): void
    {
        $guest = $this->guestCampaign([
            'review_status' => 'approved',
            'payment_status' => 'paid',
            'status' => 1,
            'resubmitted_at' => now(),
        ]);

        $this->authenticate($this->actor('SUPER_ADMIN'));

        $this->patchJson('/api/campaigns/'.$guest->id.'/review', [
            'action' => 'pause',
        ])->assertOk();

        $this->assertSame(CampaignReviewStatus::PENDING, $guest->fresh()->review_status);
    }

    public function test_review_member_campaign_without_seen_key_still_ok(): void
    {
        $member = $this->memberCampaign();
        $this->authenticate($this->actor('SUPER_ADMIN'));

        $this->patchJson('/api/campaigns/'.$member->id.'/review', [
            'action' => 'approve',
        ])->assertOk();

        $this->assertSame(CampaignReviewStatus::APPROVED, $member->fresh()->review_status);
    }

    public function test_resubmit_round_two_rejects_round_one_timestamp(): void
    {
        $this->freezeTime();
        $guest = $this->guestCampaign();
        $admin = $this->actor('SUPER_ADMIN');
        $reviewUrl = '/api/campaigns/'.$guest->id.'/review';
        $resubmitUrl = '/api/campaigns/track/'.$guest->tracking_token.'/resubmit';

        $this->authenticate($admin);
        $this->patchJson($reviewUrl, [
            'action' => 'reject',
            'rejection_reason' => 'รอบแรกไม่ผ่าน',
            'seen_resubmitted_at' => null,
        ])->assertOk();

        $this->postJson($resubmitUrl, $this->resubmitPayload())->assertOk();
        $t1 = $guest->fresh()->resubmitted_at;
        $this->assertNotNull($t1);

        $this->authenticate($admin);
        $this->patchJson($reviewUrl, [
            'action' => 'reject',
            'rejection_reason' => 'รอบสองไม่ผ่าน',
            'seen_resubmitted_at' => $t1->toJSON(),
        ])->assertOk();

        $this->travel(5)->seconds();

        $this->postJson($resubmitUrl, $this->resubmitPayload())->assertOk();
        $t2 = $guest->fresh()->resubmitted_at;
        $this->assertNotNull($t2);
        $this->assertGreaterThan($t1->getTimestamp(), $t2->getTimestamp());

        $this->authenticate($admin);
        $this->patchJson($reviewUrl, [
            'action' => 'approve',
            'seen_resubmitted_at' => $t1->toJSON(),
        ])->assertStatus(409)->assertJsonPath('code', 'campaign_changed');
        $this->assertSame(CampaignReviewStatus::PENDING, $guest->fresh()->review_status);

        $this->patchJson($reviewUrl, [
            'action' => 'approve',
            'seen_resubmitted_at' => $t2->toJSON(),
        ])->assertOk();
        $this->assertSame(CampaignReviewStatus::APPROVED, $guest->fresh()->review_status);
    }

    public function test_payment_guest_unpaid_and_refunded_are_422(): void
    {
        $guest = $this->guestCampaign();
        $this->authenticate($this->actor('SUPER_ADMIN'));

        $this->patchJson('/api/campaigns/'.$guest->id.'/payment', [
            'payment_status' => CampaignPaymentStatus::UNPAID->value,
        ])->assertUnprocessable();
        $this->assertSame(CampaignPaymentStatus::PENDING_SLIP, $guest->fresh()->payment_status);

        $this->patchJson('/api/campaigns/'.$guest->id.'/payment', [
            'payment_status' => CampaignPaymentStatus::REFUNDED->value,
        ])->assertUnprocessable();
        $this->assertSame(CampaignPaymentStatus::PENDING_SLIP, $guest->fresh()->payment_status);
        $this->assertNull($guest->fresh()->refunded_at);
    }

    public function test_payment_guest_pending_slip_blocked_when_approved_or_no_views(): void
    {
        $this->authenticate($this->actor('SUPER_ADMIN'));

        $approved = $this->guestCampaign([
            'review_status' => 'approved',
            'payment_status' => 'paid',
            'status' => 1,
            'remaining_views' => 50,
        ]);
        $this->patchJson('/api/campaigns/'.$approved->id.'/payment', [
            'payment_status' => CampaignPaymentStatus::PENDING_SLIP->value,
        ])->assertUnprocessable();
        $this->assertSame(CampaignPaymentStatus::PAID, $approved->fresh()->payment_status);

        $exhausted = $this->guestCampaign([
            'review_status' => 'rejected',
            'payment_status' => 'paid',
            'status' => 2,
            'remaining_views' => 0,
        ]);
        $this->patchJson('/api/campaigns/'.$exhausted->id.'/payment', [
            'payment_status' => CampaignPaymentStatus::PENDING_SLIP->value,
        ])->assertUnprocessable();
        $this->assertSame(CampaignPaymentStatus::PAID, $exhausted->fresh()->payment_status);
    }

    public function test_payment_guest_paid_and_pending_slip_ok_when_allowed(): void
    {
        $this->authenticate($this->actor('SUPER_ADMIN'));

        $pending = $this->guestCampaign([
            'review_status' => 'pending',
            'payment_status' => 'pending_slip',
            'remaining_views' => 50,
        ]);
        $this->patchJson('/api/campaigns/'.$pending->id.'/payment', [
            'payment_status' => CampaignPaymentStatus::PAID->value,
        ])->assertOk();
        $this->assertSame(CampaignPaymentStatus::PAID, $pending->fresh()->payment_status);

        $this->patchJson('/api/campaigns/'.$pending->id.'/payment', [
            'payment_status' => CampaignPaymentStatus::PENDING_SLIP->value,
        ])->assertOk();
        $this->assertSame(CampaignPaymentStatus::PENDING_SLIP, $pending->fresh()->payment_status);

        $rejected = $this->guestCampaign([
            'review_status' => 'rejected',
            'payment_status' => 'paid',
            'status' => 2,
            'remaining_views' => 10,
        ]);
        $this->patchJson('/api/campaigns/'.$rejected->id.'/payment', [
            'payment_status' => CampaignPaymentStatus::PENDING_SLIP->value,
        ])->assertOk();
        $this->assertSame(CampaignPaymentStatus::PENDING_SLIP, $rejected->fresh()->payment_status);
    }

    public function test_payment_member_can_still_set_unpaid(): void
    {
        $member = $this->memberCampaign(['payment_status' => 'paid']);
        $this->authenticate($this->actor('SUPER_ADMIN'));

        $this->patchJson('/api/campaigns/'.$member->id.'/payment', [
            'payment_status' => CampaignPaymentStatus::UNPAID->value,
        ])->assertOk();

        $this->assertSame(CampaignPaymentStatus::UNPAID, $member->fresh()->payment_status);
    }

    public function test_resubmit_audit_redacts_transfer_ref(): void
    {
        $guest = $this->guestCampaign([
            'review_status' => 'rejected',
            'payment_status' => 'pending_slip',
            'status' => 2,
            'rejection_reason' => 'สลิปไม่ชัด',
            'guest_transfer_ref' => self::SECRET_REF,
        ]);

        $this->postJson('/api/campaigns/track/'.$guest->tracking_token.'/resubmit', $this->resubmitPayload([
            'guest_transfer_ref' => 'REF-G4-NEW',
        ]))->assertOk();

        $audit = AuditLog::where('action', 'advert.guest_resubmitted')
            ->where('entity_type', Advert::class)
            ->where('entity_id', $guest->id)
            ->latest('id')
            ->firstOrFail();

        $this->assertSame('[redacted]', $audit->old_values['guest_transfer_ref']);
        $this->assertSame('[redacted]', $audit->new_values['guest_transfer_ref']);
        $this->assertStringNotContainsString(self::SECRET_REF, $audit->toJson());
        $this->assertStringNotContainsString('REF-G4-NEW', $audit->toJson());
    }
}
