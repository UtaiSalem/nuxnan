<?php

namespace Tests\Feature\Campaign;

use App\Enums\CampaignPaymentStatus;
use App\Enums\CampaignReviewStatus;
use App\Enums\CampaignScopeType;
use App\Enums\CampaignType;
use App\Models\Advert;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use RuntimeException;
use Tests\TestCase;

class GuestAdvertSchemaTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $user;

    private string $adminToken;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'SUPER_ADMIN']);
        Role::firstOrCreate(['name' => 'MEMBER']);

        $this->admin = User::factory()->create([
            'email' => 'admin-guest-schema@nuxnan.com',
            'email_verified_at' => now(),
            'personal_code' => '99999998',
            'wallet' => 1000.00,
            'pp' => 10000,
        ]);
        $this->admin->assignRole('SUPER_ADMIN');
        $this->adminToken = JWTAuth::fromUser($this->admin);

        $this->user = User::factory()->create([
            'email' => 'member-guest-schema@nuxnan.com',
            'email_verified_at' => now(),
            'wallet' => 5000.00,
            'pp' => 20000,
        ]);
        $this->user->assignRole('MEMBER');
    }

    private function createAdvert(array $attributes = []): Advert
    {
        return Advert::create(array_merge([
            'user_id' => $this->user->id,
            'campaign_type' => CampaignType::ADVERTISEMENT,
            'scope_type' => CampaignScopeType::PUBLIC,
            'amounts' => 100,
            'budget_amount' => 100.00,
            'duration' => 10,
            'total_views' => 100,
            'remaining_views' => 100,
            'slip' => '',
            'media_image' => '',
            'status' => 0,
            'exchange_points' => 0,
            'transfer_date' => '2026-12-28',
            'transfer_time' => '12:00:00',
            'payment_status' => CampaignPaymentStatus::PENDING_SLIP,
            'review_status' => CampaignReviewStatus::PENDING,
        ], $attributes));
    }

    public function test_can_create_guest_advert_and_detect_guest_status(): void
    {
        $guestAdvert = $this->createAdvert([
            'user_id' => null,
            'guest_name' => 'สมชาย ผู้สนับสนุน',
            'guest_email' => 'somchai@example.com',
            'guest_phone' => '0812345678',
            'guest_transfer_ref' => 'TXN-20261228-001',
            'tracking_token' => str_repeat('a', 64),
        ]);

        $memberAdvert = $this->createAdvert();

        $this->assertDatabaseHas('adverts', [
            'id' => $guestAdvert->id,
            'user_id' => null,
            'guest_name' => 'สมชาย ผู้สนับสนุน',
            'guest_email' => 'somchai@example.com',
            'tracking_token' => str_repeat('a', 64),
        ]);

        $this->assertTrue($guestAdvert->fresh()->isGuest());
        $this->assertFalse($memberAdvert->fresh()->isGuest());
    }

    public function test_guest_contact_fields_and_tracking_token_are_hidden_from_array_serialization(): void
    {
        $guestAdvert = $this->createAdvert([
            'user_id' => null,
            'guest_name' => 'สมหญิง ผู้สนับสนุน',
            'guest_email' => 'somying@example.com',
            'guest_phone' => '0899999999',
            'guest_transfer_ref' => 'REF-001',
            'tracking_token' => str_repeat('b', 64),
        ]);

        $serialized = $guestAdvert->fresh()->toArray();

        $this->assertArrayNotHasKey('guest_email', $serialized);
        $this->assertArrayNotHasKey('guest_phone', $serialized);
        $this->assertArrayNotHasKey('guest_transfer_ref', $serialized);
        $this->assertArrayNotHasKey('tracking_token', $serialized);
        $this->assertSame('somying@example.com', $guestAdvert->guest_email);
    }

    public function test_tracking_token_must_be_unique(): void
    {
        $token = str_repeat('c', 64);

        $this->createAdvert([
            'user_id' => null,
            'guest_name' => 'ผู้ลงโฆษณา 1',
            'tracking_token' => $token,
        ]);

        $this->expectException(QueryException::class);

        $this->createAdvert([
            'user_id' => null,
            'guest_name' => 'ผู้ลงโฆษณา 2',
            'tracking_token' => $token,
        ]);
    }

    public function test_admin_reject_persists_and_returns_rejection_reason(): void
    {
        $campaign = $this->createAdvert([
            'payment_status' => CampaignPaymentStatus::PENDING_SLIP,
            'review_status' => CampaignReviewStatus::PENDING,
        ]);

        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->adminToken}",
        ])->patchJson("/api/campaigns/{$campaign->id}/review", [
            'action' => 'reject',
            'rejection_reason' => 'สลิปไม่ชัด',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('campaign.rejection_reason', 'สลิปไม่ชัด');

        $this->assertDatabaseHas('adverts', [
            'id' => $campaign->id,
            'review_status' => CampaignReviewStatus::REJECTED->value,
            'rejection_reason' => 'สลิปไม่ชัด',
        ]);
    }

    public function test_admin_approve_sets_rejection_reason_to_null(): void
    {
        $campaign = $this->createAdvert([
            'payment_status' => CampaignPaymentStatus::PENDING_SLIP,
            'review_status' => CampaignReviewStatus::PENDING,
            'rejection_reason' => 'เหตุผลเก่าก่อนส่งใหม่',
        ]);

        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->adminToken}",
        ])->patchJson("/api/campaigns/{$campaign->id}/review", [
            'action' => 'approve',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('campaign.rejection_reason', null);

        $this->assertNull($campaign->fresh()->rejection_reason);
    }

    public function test_rejecting_paid_guest_advert_skips_wallet_refund_without_error(): void
    {
        $guestAdvert = $this->createAdvert([
            'user_id' => null,
            'guest_name' => 'Guest Paid',
            'guest_email' => 'guest-paid@example.com',
            'tracking_token' => str_repeat('d', 64),
            'amounts' => 300,
            'budget_amount' => 300.00,
            'payment_status' => CampaignPaymentStatus::PAID,
            'review_status' => CampaignReviewStatus::PENDING,
        ]);

        $totalWalletBefore = (float) User::sum('wallet');

        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->adminToken}",
        ])->patchJson("/api/campaigns/{$guestAdvert->id}/review", [
            'action' => 'reject',
            'rejection_reason' => 'สลิปไม่ชัด',
            'seen_resubmitted_at' => $guestAdvert->fresh()->resubmitted_at?->toJSON(),
        ]);

        $response->assertStatus(200);

        $guestAdvert->refresh();
        $this->assertEquals(CampaignReviewStatus::REJECTED, $guestAdvert->review_status);
        $this->assertEquals(CampaignPaymentStatus::PAID, $guestAdvert->payment_status);
        $this->assertNull($guestAdvert->refunded_at);
        $this->assertSame('สลิปไม่ชัด', $guestAdvert->rejection_reason);
        $this->assertSame($totalWalletBefore, (float) User::sum('wallet'));
    }

    public function test_migration_down_throws_runtime_exception_when_guest_rows_exist(): void
    {
        $this->createAdvert([
            'user_id' => null,
            'guest_name' => 'Guest Guard',
            'tracking_token' => str_repeat('e', 64),
        ]);

        $migration = require database_path('migrations/2026_12_28_010000_add_guest_fields_to_adverts_table.php');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('ย้อน migration ไม่ได้');

        $migration->down();
    }
}
