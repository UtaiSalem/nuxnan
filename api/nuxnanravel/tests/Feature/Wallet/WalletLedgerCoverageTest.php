<?php

namespace Tests\Feature\Wallet;

use App\Enums\CampaignPaymentStatus;
use App\Enums\CampaignReviewStatus;
use App\Enums\CampaignScopeType;
use App\Enums\CampaignType;
use App\Jobs\CloneCourseJob;
use App\Models\Academy;
use App\Models\AcademyStore;
use App\Models\Advert;
use App\Models\Course;
use App\Models\CoursePurchase;
use App\Models\PlearndAdmin;
use App\Models\StoreOrder;
use App\Models\StoreProduct;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\CoursePurchaseService;
use App\Services\SchoolStoreService;
use App\Services\WalletReconciliationService;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * รางวัลดูโฆษณา โฆษณาทางเก่า ร้านโรงเรียน รีเซ็ตรหัสผ่าน และการดึงรายได้ผู้ขายคืน
 * ต้องมีแถว wallet_transactions คู่กับยอดที่เปลี่ยนเสมอ
 */
class WalletLedgerCoverageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
    }

    public static function restrictedWallets(): array
    {
        return [
            'suspended' => [['wallet_suspended' => true]],
            'fraud frozen' => [['wallet_frozen_at' => '2026-12-01 00:00:00']],
        ];
    }

    /** ผู้ใช้ที่ยอดตั้งต้นมีแถวประวัติรองรับ */
    private function funded(float $wallet, array $attributes = []): User
    {
        $user = User::factory()->create(array_merge([
            'wallet' => 0, 'pp' => 0, 'email_verified_at' => now(), 'suggester_code' => '99999999',
        ], $attributes));
        if ($wallet > 0) {
            app(WalletService::class)->deposit($user, $wallet, 'test');
        }

        return $user->refresh();
    }

    private function platform(): User
    {
        return $this->funded(0, ['personal_code' => '99999999']);
    }

    private function advert(User $owner, array $attributes = []): Advert
    {
        return Advert::create(array_merge([
            'user_id' => $owner->id,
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
            'status' => 1,
            'exchange_points' => 0,
            'transfer_date' => '2026-12-29',
            'transfer_time' => '12:00:00',
            'payment_status' => CampaignPaymentStatus::PAID,
            'review_status' => CampaignReviewStatus::APPROVED,
        ], $attributes));
    }

    private function ledger(User $user)
    {
        return WalletTransaction::where('user_id', $user->id)->where('transaction_type', '!=', 'deposit')->orderBy('id')->get();
    }

    private function assertRow(WalletTransaction $row, string $type, string $amount, string $before, string $after, string $reason): void
    {
        $this->assertSame(
            [$type, $amount, $before, $after, 'completed', $reason],
            [$row->transaction_type, $row->amount, $row->balance_before, $row->balance_after, $row->status, $row->metadata['reason']],
        );
        $this->assertNotEmpty($row->description);
    }

    private function assertWallet(User $user, string $expected): void
    {
        $result = app(WalletReconciliationService::class)->reconcileUser($user->fresh());
        $this->assertSame($expected, $result['wallet']);
        $this->assertTrue($result['balanced'], 'ledger diff = '.$result['diff']);
    }

    private function failLedgerWrites(): void
    {
        WalletTransaction::creating(fn () => throw new \RuntimeException('ledger write failed'));
    }

    // ---- รางวัลดูโฆษณา ----

    public static function viewRoutes(): array
    {
        return ['campaign' => ['/api/campaigns/%d/view'], 'legacy advert' => ['/api/advertises/%d/view']];
    }

    private function watch(string $route, Advert $advert, User $viewer, string $key = 'view-1'): TestResponse
    {
        return $this->actingAs($viewer, 'api')->postJson(sprintf($route, $advert->id), ['idempotency_key' => $key]);
    }

    #[DataProvider('viewRoutes')]
    public function test_ad_view_writes_one_reward_row_for_viewer_and_referrer(string $route): void
    {
        $this->platform();
        $referrer = $this->funded(5);
        $viewer = $this->funded(20, ['pp' => 1000, 'suggester_code' => $referrer->personal_code]);
        $advert = $this->advert($referrer);

        $this->watch($route, $advert, $viewer)->assertOk();

        // 10 วินาที: 0.06 x 10 + 200 แต้ม / 1200 = 0.77 · ผู้แนะนำ 0.02 x 10 = 0.20
        $this->assertRow($this->ledger($viewer)->sole(), 'reward', '0.77', '20.00', '20.77', 'campaign_view_reward');
        $this->assertRow($this->ledger($referrer)->sole(), 'reward', '0.20', '5.00', '5.20', 'campaign_referral_reward');
        $this->assertSame($advert->id, $this->ledger($viewer)->sole()->metadata['campaign_id']);
        $this->assertWallet($viewer, '20.77');
        $this->assertWallet($referrer, '5.20');
        $this->assertEquals(800, $viewer->fresh()->pp);
        $this->assertSame(99, $advert->fresh()->remaining_views);
    }

    #[DataProvider('viewRoutes')]
    public function test_ad_view_without_referrer_rewards_the_platform_account(string $route): void
    {
        $platform = $this->platform();
        $viewer = $this->funded(0, ['pp' => 1000]);

        $this->watch($route, $this->advert($platform), $viewer)->assertOk();

        $this->assertWallet($viewer, '0.77');
        $this->assertCount(1, $this->ledger($platform));
        $this->assertWallet($platform, '0.20');
    }

    #[DataProvider('viewRoutes')]
    public function test_ad_view_rolls_back_the_reward_when_the_ledger_row_fails(string $route): void
    {
        $platform = $this->platform();
        $viewer = $this->funded(20, ['pp' => 1000]);
        $this->failLedgerWrites();

        $this->watch($route, $this->advert($platform), $viewer)->assertStatus(500);

        $this->assertWallet($viewer, '20.00');
        $this->assertWallet($platform, '0.00');
        $this->assertEquals(1000, $viewer->fresh()->pp);
    }

    public function test_replaying_a_campaign_view_rewards_once(): void
    {
        $platform = $this->platform();
        $viewer = $this->funded(0, ['pp' => 1000]);
        $advert = $this->advert($platform);

        $this->watch('/api/campaigns/%d/view', $advert, $viewer)->assertOk();
        $this->watch('/api/campaigns/%d/view', $advert, $viewer)->assertOk();

        $this->assertCount(1, $this->ledger($viewer));
        $this->assertCount(1, $this->ledger($platform));
        $this->assertWallet($viewer, '0.77');
    }

    #[DataProvider('restrictedWallets')]
    public function test_ad_view_keeps_rewarding_restricted_wallets(array $state): void
    {
        $platform = $this->platform();
        $viewer = $this->funded(0, ['pp' => 1000]);
        $viewer->forceFill($state)->save();

        $this->watch('/api/campaigns/%d/view', $this->advert($platform), $viewer)->assertOk();

        $this->assertWallet($viewer, '0.77');
    }

    // ---- จ่ายค่าโฆษณาทางเก่า ----

    private function legacyAdvert(User $user, int $views = 100): TestResponse
    {
        // ทางเก่านี้บันทึก slip เป็น null ทั้งที่คอลัมน์ห้าม null จึงได้ 500 เสมอ เติมให้เพื่อทดสอบส่วนหักเงิน
        Advert::creating(fn (Advert $advert) => $advert->slip = '');

        return $this->actingAs($user, 'api')->postJson('/api/advertises', [
            'title' => 'โฆษณาทางเก่า',
            'amounts' => $views,
            'duration' => 10,
            'total_views' => $views,
            'transfer_date' => '2026-12-29',
            'transfer_time' => '10:00',
            'media_image' => UploadedFile::fake()->image('ad.png'),
        ]);
    }

    public function test_legacy_advert_payment_writes_one_purchase_row(): void
    {
        $user = $this->funded(500);

        $this->legacyAdvert($user)->assertOk();

        $row = $this->ledger($user)->sole();
        $this->assertRow($row, 'purchase', '100.00', '500.00', '400.00', 'campaign_payment');
        $this->assertSame(Advert::sole()->id, $row->metadata['campaign_id']);
        $this->assertWallet($user, '400.00');
    }

    public function test_legacy_advert_with_insufficient_wallet_changes_nothing(): void
    {
        $user = $this->funded(50);

        $this->legacyAdvert($user)->assertStatus(402)->assertJsonPath('message', 'ยอดเงินในกระเป๋าไม่เพียงพอ');

        $this->assertDatabaseCount('adverts', 0);
        $this->assertCount(0, $this->ledger($user));
        $this->assertWallet($user, '50.00');
    }

    #[DataProvider('restrictedWallets')]
    public function test_legacy_advert_keeps_accepting_restricted_wallets(array $state): void
    {
        $user = $this->funded(500);
        $user->forceFill($state)->save();

        $this->legacyAdvert($user)->assertOk();

        $this->assertWallet($user, '400.00');
    }

    // ---- ร้านโรงเรียน ----

    /** @return array{0: AcademyStore, 1: StoreProduct} */
    private function store(float $price = 50): array
    {
        $academy = Academy::factory()->create(['user_id' => User::factory()]);
        $store = AcademyStore::create(['academy_id' => $academy->id, 'name' => 'ร้านทดสอบ', 'allow_wallet_payment' => true]);
        $product = StoreProduct::create([
            'academy_store_id' => $store->id, 'name' => 'สมุด', 'price' => $price, 'stock_quantity' => 10,
        ]);

        return [$store->refresh(), $product->refresh()];
    }

    private function order(AcademyStore $store, StoreProduct $product, User $user, int $quantity = 2): StoreOrder
    {
        return app(SchoolStoreService::class)->createOrder($store, $user, [['product_id' => $product->id, 'quantity' => $quantity]], 'wallet');
    }

    public function test_store_order_and_cancellation_each_write_one_row(): void
    {
        [$store, $product] = $this->store(50.25);
        $buyer = $this->funded(500);

        $order = $this->order($store, $product, $buyer);
        $this->assertWallet($buyer, '399.50');
        app(SchoolStoreService::class)->cancelOrder($order, 'เปลี่ยนใจ', $buyer);

        $rows = $this->ledger($buyer);
        $this->assertCount(2, $rows);
        $this->assertRow($rows[0], 'purchase', '100.50', '500.00', '399.50', 'store_purchase');
        $this->assertRow($rows[1], 'refund', '100.50', '399.50', '500.00', 'store_refund');
        $this->assertSame([$order->id, $order->id], [$rows[0]->metadata['store_order_id'], $rows[1]->metadata['store_order_id']]);
        $this->assertWallet($buyer, '500.00');
        $this->assertSame(StoreOrder::PAYMENT_REFUNDED, $order->fresh()->payment_status);
    }

    public function test_store_order_with_insufficient_wallet_changes_nothing(): void
    {
        [$store, $product] = $this->store();
        $buyer = $this->funded(99);

        try {
            $this->order($store, $product, $buyer);
            $this->fail('Order accepted without enough money');
        } catch (\Exception $e) {
            $this->assertStringContainsString('ยอดเงินในกระเป๋าไม่เพียงพอ', $e->getMessage());
        }

        $this->assertDatabaseCount('store_orders', 0);
        $this->assertSame(10, (int) $product->fresh()->stock_quantity);
        $this->assertWallet($buyer, '99.00');
    }

    public function test_store_order_checks_the_current_balance_not_a_stale_one(): void
    {
        [$store, $product] = $this->store();
        $buyer = $this->funded(150);
        $stale = User::find($buyer->id);
        $this->order($store, $product, $buyer);

        try {
            $this->order($store, $product, $stale);
            $this->fail('Second order overdrew the wallet');
        } catch (\Exception $e) {
            $this->assertStringContainsString('ยอดเงินในกระเป๋าไม่เพียงพอ', $e->getMessage());
        }

        $this->assertDatabaseCount('store_orders', 1);
        $this->assertWallet($buyer, '50.00');
    }

    public function test_free_store_order_adds_no_row(): void
    {
        [$store, $product] = $this->store(0);
        $buyer = $this->funded(10);

        app(SchoolStoreService::class)->cancelOrder($this->order($store, $product, $buyer), 'เปลี่ยนใจ', $buyer);

        $this->assertCount(0, $this->ledger($buyer));
        $this->assertWallet($buyer, '10.00');
    }

    #[DataProvider('restrictedWallets')]
    public function test_store_keeps_accepting_restricted_wallets(array $state): void
    {
        [$store, $product] = $this->store();
        $buyer = $this->funded(500);
        $buyer->forceFill($state)->save();

        $order = $this->order($store, $product, $buyer);
        $this->assertWallet($buyer, '400.00');
        app(SchoolStoreService::class)->cancelOrder($order, 'เปลี่ยนใจ', $buyer);
        $this->assertWallet($buyer, '500.00');
    }

    // ---- แอดมินรีเซ็ตรหัสผ่าน (4,800 แต้ม · 1 บาท = 1,080 แต้ม) ----

    private function resetPassword(User $user): TestResponse
    {
        $admin = User::factory()->create(['email_verified_at' => now()]);
        PlearndAdmin::create(['user_id' => $admin->id]);

        return $this->actingAs($admin, 'api')->postJson("/api/forgot-password/reset/{$user->id}");
    }

    public static function resetCharges(): array
    {
        return [
            'wallet only' => [20, 0, '5.00', '15.00', 600],
            'points first' => [20, 4000, '1.00', '19.00', 280],
            // เดิมปัดขึ้นเป็น 5 บาท เกินยอดที่มี (MySQL ได้ 500 · sqlite ยอดติดลบ)
            'less than a whole baht left' => [4.5, 0, '4.50', '0.00', 60],
        ];
    }

    #[DataProvider('resetCharges')]
    public function test_password_reset_writes_one_purchase_row(float $wallet, int $points, string $charged, string $left, int $pointsLeft): void
    {
        $user = $this->funded($wallet, ['pp' => $points]);

        $this->resetPassword($user)
            ->assertOk()
            ->assertJsonPath('money_deducted', fn ($value) => (float) $value === (float) $charged)
            ->assertJsonPath('user_remaining_wallet', fn ($value) => (float) $value === (float) $left);

        $this->assertRow($this->ledger($user)->sole(), 'purchase', $charged, number_format($wallet, 2, '.', ''), $left, 'password_reset');
        $this->assertWallet($user, $left);
        $this->assertEquals($pointsLeft, $user->fresh()->pp);
    }

    public function test_password_reset_paid_with_points_adds_no_wallet_row(): void
    {
        $user = $this->funded(20, ['pp' => 5000]);

        $this->resetPassword($user)->assertOk();

        $this->assertCount(0, $this->ledger($user));
        $this->assertWallet($user, '20.00');
    }

    #[DataProvider('restrictedWallets')]
    public function test_password_reset_keeps_accepting_restricted_wallets(array $state): void
    {
        $user = $this->funded(20);
        $user->forceFill($state)->save();

        $this->resetPassword($user)->assertOk();

        $this->assertWallet($user, '15.00');
    }

    public function test_password_reset_rolls_back_when_the_ledger_row_fails(): void
    {
        $user = $this->funded(20);
        $password = $user->password;
        $this->failLedgerWrites();

        $this->resetPassword($user)->assertStatus(500);

        $this->assertSame($password, $user->fresh()->password);
        $this->assertWallet($user, '20.00');
    }

    // ---- ดึงรายได้ผู้ขายคืน ----

    /** @return array{0: User, 1: User, 2: Course, 3: CoursePurchase} */
    private function soldCourse(): array
    {
        $seller = $this->funded(30);
        $buyer = $this->funded(500);
        $course = Course::factory()->create([
            'user_id' => $seller->id, 'price' => 200, 'price_type' => 'wallet', 'is_for_marketplace' => true, 'status' => 1,
        ]);
        app(CoursePurchaseService::class)->purchase($buyer, $course, 'wallet');

        return [$seller, $buyer, $course, CoursePurchase::sole()];
    }

    private function refundByOwner(User $seller, User $buyer, Course $course): TestResponse
    {
        return $this->actingAs($seller, 'api')->postJson("/api/courses/{$course->id}/purchase/refund", ['user_id' => $buyer->id, 'reason' => 'ซื้อผิด']);
    }

    private function assertIncomeReversed(User $seller, User $buyer, CoursePurchase $purchase): void
    {
        $rows = $this->ledger($seller);
        $this->assertSame(['course_income', 'refund'], $rows->pluck('transaction_type')->all());
        $this->assertSame('failed', $rows[0]->status);
        $this->assertStringContainsString('Refunded', $rows[0]->description);
        $this->assertRow($rows[1], 'refund', '200.00', '230.00', '30.00', 'course_income_reversal');
        $this->assertSame($rows[0]->id, $rows[1]->metadata['reversal_of']);
        $this->assertSame($purchase->seller_income_transaction_id, $rows[0]->id);
        $this->assertWallet($seller, '30.00');
        $this->assertWallet($buyer, '500.00');
        $this->assertSame('refunded', $purchase->fresh()->status);
    }

    public function test_owner_refund_writes_one_reversal_row_for_the_seller(): void
    {
        [$seller, $buyer, $course, $purchase] = $this->soldCourse();

        $this->refundByOwner($seller, $buyer, $course)->assertOk();
        $this->refundByOwner($seller, $buyer, $course)->assertNotFound();

        $this->assertIncomeReversed($seller, $buyer, $purchase);
    }

    public function test_failed_clone_writes_one_reversal_row_for_the_seller(): void
    {
        [$seller, $buyer, , $purchase] = $this->soldCourse();
        $purchase->update(['status' => 'pending_clone']);

        (new CloneCourseJob($purchase->id))->failed(new \Exception('disk full'));
        (new CloneCourseJob($purchase->id))->failed(new \Exception('disk full'));

        $this->assertIncomeReversed($seller, $buyer, $purchase);
    }

    public function test_reversing_the_same_income_twice_takes_the_money_once(): void
    {
        [$seller, , , $purchase] = $this->soldCourse();
        app(WalletService::class)->deposit($seller->fresh(), 1000, 'test');
        $income = WalletTransaction::findOrFail($purchase->seller_income_transaction_id);

        $this->assertNotNull(app(WalletService::class)->reverseCourseIncome($income, 'test'));
        $this->assertNull(app(WalletService::class)->reverseCourseIncome($income, 'test'));

        $this->assertCount(2, $this->ledger($seller));
        $this->assertWallet($seller, '1030.00');
    }

    public function test_refund_is_refused_when_the_seller_already_spent_the_income(): void
    {
        [$seller, $buyer, $course] = $this->soldCourse();
        app(WalletService::class)->deductForPurchase($seller->fresh(), '230', 'test_spend');

        $this->refundByOwner($seller, $buyer, $course)
            ->assertStatus(400)
            ->assertJsonPath('message', 'คืนเงินล้มเหลว: ยอดเงินของผู้ขายไม่พอให้ดึงรายได้คืน');

        $this->assertWallet($seller, '0.00');
        $this->assertWallet($buyer, '300.00');
        $this->assertSame('completed', CoursePurchase::sole()->status);
    }

    public function test_refund_changes_nothing_when_the_ledger_row_fails(): void
    {
        [$seller, $buyer, $course, $purchase] = $this->soldCourse();
        $this->failLedgerWrites();

        $this->refundByOwner($seller, $buyer, $course)->assertStatus(400);

        $this->assertWallet($seller, '230.00');
        $this->assertWallet($buyer, '300.00');
        $this->assertNotSame('refunded', $purchase->fresh()->status);
    }

    // ---- กันจุดใหม่ ----

    /**
     * increment/decrement ตรง ๆ ข้ามแถวประวัติได้ง่าย จุดใหม่ต้องใช้ WalletService
     * สองไฟล์ที่ยกเว้นเขียนแถวประวัติเองคู่กันอยู่แล้ว
     */
    public function test_no_new_code_changes_the_wallet_without_wallet_service(): void
    {
        $found = collect(File::allFiles(app_path()))
            ->filter(fn ($file) => preg_match('/(increment|decrement)\(\s*[\'"]wallet[\'"]/', $file->getContents()))
            ->map(fn ($file) => $file->getFilename())
            ->sort()->values()->all();

        $this->assertSame(['CourseEnrollmentPaymentService.php', 'CoursePurchaseService.php'], $found);
    }
}
