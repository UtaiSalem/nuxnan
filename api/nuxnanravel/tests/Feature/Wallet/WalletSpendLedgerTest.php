<?php

namespace Tests\Feature\Wallet;

use App\Enums\CampaignPaymentStatus;
use App\Enums\CampaignReviewStatus;
use App\Enums\CampaignScopeType;
use App\Enums\CampaignType;
use App\Models\Advert;
use App\Models\Course;
use App\Models\Donate;
use App\Models\Role;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Campaign\CampaignRefundService;
use App\Services\Campaign\SupportPaymentService;
use App\Services\WalletReconciliationService;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * ค่าโฆษณา เงินคืนค่าโฆษณา และการบริจาคทั่วไป ต้องมีแถว wallet_transactions คู่กับยอดที่เปลี่ยนเสมอ
 */
class WalletSpendLedgerTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');

        // เติมเงินผ่าน WalletService เพื่อให้ยอดตั้งต้นมีแถวประวัติรองรับ
        $this->member = User::factory()->create(['wallet' => 0, 'pp' => 0, 'email_verified_at' => now()]);
        app(WalletService::class)->deposit($this->member, 500, 'test');
        $this->member->refresh();
    }

    public static function restrictedWallets(): array
    {
        return [
            'suspended' => [['wallet_suspended' => true]],
            'fraud frozen' => [['wallet_frozen_at' => '2026-12-01 00:00:00']],
        ];
    }

    private function createCampaign(string $key = 'ad-key', int $views = 100): TestResponse
    {
        return $this->withHeader('Authorization', 'Bearer '.JWTAuth::fromUser($this->member))->postJson('/api/campaigns', [
            'campaign_type' => 'advertisement',
            'scope_type' => 'public',
            'title' => 'โฆษณาทดสอบ',
            'budget_amount' => $views,
            'duration' => 10,
            'total_views' => $views,
            'payment_method' => 'wallet',
            'idempotency_key' => $key,
            'media_image' => UploadedFile::fake()->image('ad.png'),
        ]);
    }

    private function donate(int|float|string $amount = 100): TestResponse
    {
        return $this->withHeader('Authorization', 'Bearer '.JWTAuth::fromUser($this->member))->postJson('/api/supports/donates', [
            'amounts' => $amount,
            'transfer_date' => '2026-12-29',
            'transfer_time' => '10:00',
            'payment_method' => 'wallet',
        ]);
    }

    private function paidAdvert(array $attributes = []): Advert
    {
        return Advert::create(array_merge([
            'user_id' => $this->member->id,
            'campaign_type' => CampaignType::ADVERTISEMENT,
            'scope_type' => CampaignScopeType::PUBLIC,
            'title' => 'โฆษณาทดสอบ',
            'amounts' => 100,
            'budget_amount' => 100,
            'duration' => 10,
            'total_views' => 100,
            'remaining_views' => 100,
            'slip' => '',
            'media_image' => '',
            'status' => 0,
            'exchange_points' => 0,
            'transfer_date' => '2026-12-29',
            'transfer_time' => '12:00:00',
            'payment_status' => CampaignPaymentStatus::PAID,
            'review_status' => CampaignReviewStatus::PENDING,
        ], $attributes));
    }

    /** แถวประวัติทั้งหมดยกเว้นยอดเติมตั้งต้น */
    private function ledger()
    {
        return WalletTransaction::where('user_id', $this->member->id)
            ->where('transaction_type', '!=', 'deposit')
            ->orderBy('id')
            ->get();
    }

    private function assertRow(WalletTransaction $row, string $type, string $amount, string $before, string $after, string $reason): void
    {
        $this->assertSame(
            [$type, $amount, $before, $after, 'THB', 'completed', $reason],
            [$row->transaction_type, $row->amount, $row->balance_before, $row->balance_after, $row->currency, $row->status, $row->metadata['reason']],
        );
        $this->assertNotEmpty($row->description);
    }

    private function assertWallet(string $expected): void
    {
        $result = app(WalletReconciliationService::class)->reconcileUser($this->member->fresh());
        $this->assertSame($expected, $result['wallet']);
        $this->assertTrue($result['balanced'], 'ledger diff = '.$result['diff']);
    }

    private function failLedgerWrites(): void
    {
        WalletTransaction::creating(fn () => throw new \RuntimeException('ledger write failed'));
    }

    // ---- ค่าโฆษณา ----

    public function test_campaign_payment_writes_one_purchase_row(): void
    {
        $id = $this->createCampaign()->assertCreated()->json('campaign.id');

        $rows = $this->ledger();
        $this->assertCount(1, $rows);
        $this->assertRow($rows[0], 'purchase', '100.00', '500.00', '400.00', 'campaign_payment');
        $this->assertSame($id, $rows[0]->metadata['campaign_id']);
        $this->assertStringContainsString('โฆษณาทดสอบ', $rows[0]->description);
        $this->assertWallet('400.00');
    }

    public function test_campaign_payment_with_insufficient_wallet_changes_nothing(): void
    {
        $this->createCampaign(views: 600)->assertStatus(500);

        $this->assertDatabaseCount('adverts', 0);
        $this->assertCount(0, $this->ledger());
        $this->assertWallet('500.00');
    }

    public function test_campaign_payment_can_use_the_exact_remaining_balance(): void
    {
        $this->createCampaign(views: 500)->assertCreated();

        $this->assertRow($this->ledger()->sole(), 'purchase', '500.00', '500.00', '0.00', 'campaign_payment');
        $this->assertWallet('0.00');
    }

    #[DataProvider('restrictedWallets')]
    public function test_campaign_payment_keeps_accepting_restricted_wallets(array $state): void
    {
        $this->member->forceFill($state)->save();

        $this->createCampaign()->assertCreated();

        $this->assertCount(1, $this->ledger());
        $this->assertWallet('400.00');
    }

    public function test_resending_the_same_campaign_charges_once(): void
    {
        $this->createCampaign()->assertCreated();
        $this->createCampaign()->assertStatus(500);

        $this->assertDatabaseCount('adverts', 1);
        $this->assertCount(1, $this->ledger());
        $this->assertWallet('400.00');
    }

    public function test_campaign_payment_rolls_back_when_the_ledger_row_fails(): void
    {
        $this->failLedgerWrites();

        $this->createCampaign()->assertStatus(500);

        $this->assertDatabaseCount('adverts', 0);
        $this->assertWallet('500.00');
    }

    public function test_paying_for_a_course_ad_does_not_look_like_buying_the_course(): void
    {
        $course = Course::factory()->create(['user_id' => User::factory()]);
        $advert = $this->paidAdvert([
            'scope_type' => CampaignScopeType::COURSE,
            'course_id' => $course->id,
            'payment_status' => CampaignPaymentStatus::UNPAID,
        ]);

        app(SupportPaymentService::class)->payWithWallet($advert, $this->member);

        $this->assertCount(1, $this->ledger());
        $this->assertFalse(app(WalletService::class)->hasPurchased($this->member, $course));
    }

    // ---- เงินคืนค่าโฆษณา ----

    public function test_rejecting_a_paid_campaign_writes_one_refund_row(): void
    {
        $id = $this->createCampaign()->assertCreated()->json('campaign.id');
        Role::firstOrCreate(['name' => 'SUPER_ADMIN']);
        $admin = User::factory()->create(['email_verified_at' => now()]);
        $admin->assignRole('SUPER_ADMIN');

        $this->withoutHeader('Authorization')->actingAs($admin, 'api')
            ->patchJson("/api/campaigns/{$id}/review", ['action' => 'reject', 'rejection_reason' => 'ภาพไม่ชัด'])
            ->assertOk();

        $rows = $this->ledger();
        $this->assertCount(2, $rows);
        $this->assertRow($rows[1], 'refund', '100.00', '400.00', '500.00', 'campaign_refund');
        $this->assertSame($id, $rows[1]->metadata['campaign_id']);
        $this->assertWallet('500.00');

        // เงินคืนค่าโฆษณาต้องไม่ถูกนับเป็นเงินคืนของคำขอถอน
        $this->assertTrue(app(WalletReconciliationService::class)->checkWithdrawalRefundIntegrity()['balanced']);
    }

    public function test_refunding_twice_pays_once(): void
    {
        $advert = $this->paidAdvert();
        $refunds = app(CampaignRefundService::class);

        $refunds->refundWallet($advert);
        $again = $refunds->refundWallet($advert);

        $this->assertSame(CampaignPaymentStatus::REFUNDED, $again->payment_status);
        $this->assertCount(1, $this->ledger());
        $this->assertWallet('600.00');
    }

    #[DataProvider('restrictedWallets')]
    public function test_refund_still_reaches_restricted_wallets(array $state): void
    {
        $this->member->forceFill($state)->save();

        app(CampaignRefundService::class)->refundWallet($this->paidAdvert());

        $this->assertRow($this->ledger()->sole(), 'refund', '100.00', '500.00', '600.00', 'campaign_refund');
        $this->assertWallet('600.00');
    }

    public function test_refund_of_a_zero_budget_campaign_adds_no_row(): void
    {
        $refunded = app(CampaignRefundService::class)->refundWallet($this->paidAdvert(['amounts' => 0, 'budget_amount' => 0]));

        $this->assertSame(CampaignPaymentStatus::REFUNDED, $refunded->payment_status);
        $this->assertCount(0, $this->ledger());
        $this->assertWallet('500.00');
    }

    public function test_refund_rolls_back_when_the_ledger_row_fails(): void
    {
        $advert = $this->paidAdvert();
        $this->failLedgerWrites();

        try {
            app(CampaignRefundService::class)->refundWallet($advert);
            $this->fail('Refund succeeded without a ledger row');
        } catch (\RuntimeException $e) {
            $this->assertSame('ledger write failed', $e->getMessage());
        }

        $this->assertSame(CampaignPaymentStatus::PAID, $advert->fresh()->payment_status);
        $this->assertNull($advert->fresh()->refunded_at);
        $this->assertWallet('500.00');
    }

    // ---- บริจาคทั่วไป ----

    public function test_wallet_donation_writes_one_purchase_row(): void
    {
        $this->donate()->assertOk()->assertJsonPath('success', true);

        $donate = Donate::sole();
        $this->assertSame(1, (int) $donate->status);
        $this->assertSame('wallet', $donate->payment_method);
        $this->assertEquals(100 * config('economy.donation_pp_per_baht'), $donate->remaining_points);
        $row = $this->ledger()->sole();
        $this->assertRow($row, 'purchase', '100.00', '500.00', '400.00', 'donation');
        $this->assertSame($donate->id, $row->metadata['donate_id']);
        $this->assertWallet('400.00');
    }

    public static function donationAmounts(): array
    {
        return [
            'satang string' => ['10.55', '10.55', '489.45'],
            'json float' => [10.55, '10.55', '489.45'],
            'exponent string' => ['1e2', '100.00', '400.00'],
            'exact balance' => ['500', '500.00', '0.00'],
        ];
    }

    #[DataProvider('donationAmounts')]
    public function test_wallet_donation_accepts_every_numeric_format(int|float|string $sent, string $charged, string $left): void
    {
        $this->donate($sent)->assertOk();

        $this->assertRow($this->ledger()->sole(), 'purchase', $charged, '500.00', $left, 'donation');
        $this->assertWallet($left);
    }

    public function test_wallet_donation_with_insufficient_wallet_changes_nothing(): void
    {
        $this->donate(501)
            ->assertStatus(402)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'ยอดเงินในกระเป๋าไม่เพียงพอ')
            ->assertJsonStructure(['wallet_balance']);

        $this->assertDatabaseCount('donates', 0);
        $this->assertCount(0, $this->ledger());
        $this->assertWallet('500.00');
    }

    #[DataProvider('restrictedWallets')]
    public function test_wallet_donation_keeps_accepting_restricted_wallets(array $state): void
    {
        $this->member->forceFill($state)->save();

        $this->donate()->assertOk();

        $this->assertCount(1, $this->ledger());
        $this->assertWallet('400.00');
    }

    public function test_each_wallet_donation_request_has_its_own_row(): void
    {
        $this->donate()->assertOk();
        $this->donate()->assertOk();

        $this->assertDatabaseCount('donates', 2);
        $this->assertCount(2, $this->ledger());
        $this->assertWallet('300.00');
    }

    public function test_wallet_donation_rolls_back_when_the_ledger_row_fails(): void
    {
        $this->failLedgerWrites();

        $this->donate()->assertStatus(500);

        $this->assertDatabaseCount('donates', 0);
        $this->assertWallet('500.00');
    }
}
