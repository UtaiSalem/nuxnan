<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseDonate;
use App\Models\CourseMember;
use App\Models\CoursePointAccount;
use App\Models\CoursePointTransaction;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\CourseClaimService;
use App\Services\CourseDonateService;
use App\Services\CoursePointAccountService;
use App\Services\CoursePointWithdrawalService;
use App\Services\PointsService;
use App\Services\WalletReconciliationService;
use App\Services\WalletService;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Mockery;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\TestCase;

class CourseWalletDonationTest extends TestCase
{
    use RefreshDatabase;

    private User $donor;

    private Course $course;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        config(['economy.donation_pp_per_baht' => 1080]);
        $this->donor = User::factory()->create(['wallet' => 500, 'pp' => 200000, 'email_verified_at' => now()]);
        $this->course = Course::factory()->create(['donation_enabled' => true, 'status' => 1]);
        $this->token = JWTAuth::fromUser($this->donor);
    }

    private function donate(array $payload = ['amount' => '100.00'], ?string $key = 'wallet-key'): TestResponse
    {
        $headers = ['Authorization' => 'Bearer '.$this->token];
        if ($key !== null) {
            $headers['Idempotency-Key'] = $key;
        }

        return $this->postJson('/api/courses/'.$this->course->id.'/donations/wallet', $payload, $headers);
    }

    private function assertNoMoneyMoved(): void
    {
        $this->assertEquals(500, $this->donor->fresh()->wallet);
        $this->assertDatabaseCount('course_donates', 0);
        $this->assertDatabaseCount('wallet_transactions', 0);
        $this->assertDatabaseCount('course_point_transactions', 0);
        $this->assertDatabaseCount('course_point_accounts', 0);
    }

    public function test_success_credits_and_reserves_points_with_reconcilable_wallet_ledger(): void
    {
        $meta = ['purpose' => 'Books', 'anonymous' => false, 'donor_display_name' => 'Supporter'];
        $response = $this->donate(['amount' => '100.00'] + $meta)->assertSuccessful()->assertJsonPath('wallet_balance', 400);
        $donation = CourseDonate::findOrFail($response->json('data.id'));
        $this->assertDatabaseHas('course_donates', [
            'id' => $donation->id, 'donor_id' => $this->donor->id, 'course_id' => $this->course->id,
            'cash_amount' => 100, 'currency' => 'THB', 'payment_method' => 'wallet',
            'donation_type' => 'point', 'points_amount' => 108000, 'remaining_points' => 108000,
            'status' => 'completed', 'idempotency_key' => 'wallet-key',
            'purpose' => 'Books', 'anonymous' => false, 'donor_display_name' => 'Supporter',
        ]);
        $this->assertSame($meta, $donation->metadata);
        $this->assertDatabaseCount('wallet_transactions', 1);
        $walletTx = WalletTransaction::sole();
        $this->assertSame('purchase', $walletTx->transaction_type);
        $this->assertEquals(500, $walletTx->balance_before);
        $this->assertEquals(400, $walletTx->balance_after);
        $this->assertEquals(100, $walletTx->amount);
        $this->assertEquals(400, $this->donor->fresh()->wallet);
        $this->assertDatabaseHas('course_point_accounts', ['course_id' => $this->course->id, 'balance' => 108000, 'reserved_balance' => 108000]);
        $tx = CoursePointTransaction::findOrFail($donation->course_point_transaction_id);
        $this->assertSame('donation_cash_credit', $tx->type);
        $this->assertEquals(108000, $tx->amount);
        $this->assertNull($tx->idempotency_key);
        $this->assertSame(['source' => 'donation_wallet', 'wallet_transaction_id' => $walletTx->id], $tx->metadata);
        WalletTransaction::create(['user_id' => $this->donor->id, 'transaction_type' => 'deposit', 'amount' => 500, 'balance_before' => 0, 'balance_after' => 500, 'currency' => 'THB', 'status' => 'completed']);
        $this->assertTrue(app(WalletReconciliationService::class)->reconcileUser($this->donor->fresh())['balanced']);
    }

    public function test_fractional_baht_converts_exactly(): void
    {
        $this->donate(['amount' => '10.55'])->assertSuccessful()->assertJsonPath('data.points_amount', 11394);
        $this->assertEquals('489.45', $this->donor->fresh()->wallet);
    }

    public function test_insufficient_wallet_is_rejected_without_writes(): void
    {
        $this->donate(['amount' => '501'])->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->assertNoMoneyMoved();
    }

    public function test_identical_replay_deducts_once(): void
    {
        $first = $this->donate()->assertSuccessful()->json('data.id');
        $this->donate()->assertSuccessful()->assertJsonPath('data.id', $first);
        $this->assertDatabaseCount('course_donates', 1);
        $this->assertDatabaseCount('wallet_transactions', 1);
        $this->assertSame(1, CoursePointTransaction::where('type', 'donation_cash_credit')->count());
        $this->assertSame(1, CoursePointTransaction::where('type', 'donation_reserve')->count());
        $this->assertEquals(400, $this->donor->fresh()->wallet);
    }

    public function test_changed_amount_conflicts(): void
    {
        $this->donate()->assertSuccessful();
        $this->donate(['amount' => '101'])->assertConflict();
        $this->assertEquals(400, $this->donor->fresh()->wallet);
        $this->assertDatabaseCount('wallet_transactions', 1);
    }

    public function test_another_donor_cannot_reuse_key(): void
    {
        $this->donate()->assertSuccessful();
        $other = User::factory()->create(['wallet' => 500, 'email_verified_at' => now()]);
        $this->expectException(ConflictHttpException::class);
        try {
            app(CourseDonateService::class)->createWalletDonation($other, $this->course, '100', [], 'wallet-key');
        } finally {
            $this->assertEquals(500, $other->fresh()->wallet);
            $this->assertDatabaseCount('wallet_transactions', 1);
        }
    }

    public function test_wallet_key_cannot_be_reused_on_points_endpoint(): void
    {
        $this->donate()->assertSuccessful();
        $this->postJson('/api/courses/'.$this->course->id.'/donations/points', ['points_amount' => 108000], ['Authorization' => 'Bearer '.$this->token, 'Idempotency-Key' => 'wallet-key'])->assertConflict();
        $this->assertEquals(200000, $this->donor->fresh()->pp);
        $this->assertDatabaseCount('course_donates', 1);
    }

    public function test_points_key_cannot_be_reused_on_wallet_endpoint(): void
    {
        $this->postJson('/api/courses/'.$this->course->id.'/donations/points', ['points_amount' => 100], ['Authorization' => 'Bearer '.$this->token, 'Idempotency-Key' => 'wallet-key'])->assertSuccessful();
        $this->donate()->assertConflict();
        $this->assertEquals(500, $this->donor->fresh()->wallet);
        $this->assertDatabaseCount('wallet_transactions', 0);
        $this->assertDatabaseCount('course_donates', 1);
    }

    public function test_service_replays_after_disabled_donations_and_rate_change(): void
    {
        $id = $this->donate()->assertSuccessful()->json('data.id');
        $this->course->update(['donation_enabled' => false]);
        config(['economy.donation_pp_per_baht' => 999]);
        $old = app(CourseDonateService::class)->createWalletDonation($this->donor, $this->course->fresh(), '100', ['amount' => '100', 'idempotency_key' => 'wallet-key'], 'wallet-key');
        $this->assertSame($id, $old->id);
        $this->assertEquals(108000, $old->points_amount);
        $this->assertDatabaseCount('wallet_transactions', 1);
        $this->assertEquals(400, $this->donor->fresh()->wallet);
    }

    public function test_header_is_required_even_when_key_is_in_body(): void
    {
        $this->donate(['amount' => 100, 'idempotency_key' => 'body-key'], null)->assertUnprocessable()->assertJsonValidationErrors('idempotency_key');
        $this->assertNoMoneyMoved();
    }

    #[DataProvider('frozenWallets')]
    public function test_frozen_wallet_is_forbidden(string $field): void
    {
        $this->donor->forceFill([$field => $field === 'wallet_suspended' ? true : now()])->save();
        $this->donate()->assertForbidden();
        $this->assertNoMoneyMoved();
    }

    public static function frozenWallets(): array
    {
        return [['wallet_suspended'], ['wallet_frozen_at']];
    }

    public function test_disabled_donations_are_forbidden_with_thai_message(): void
    {
        $this->course->update(['donation_enabled' => false]);
        $this->donate()->assertForbidden()->assertJsonPath('message', 'รายวิชานี้ยังไม่เปิดรับการสนับสนุน หรือคุณไม่มีสิทธิ์');
        $this->assertNoMoneyMoved();
    }

    public function test_guest_is_unauthorized(): void
    {
        $this->postJson('/api/courses/'.$this->course->id.'/donations/wallet', ['amount' => 100], ['Idempotency-Key' => 'guest'])->assertUnauthorized();
        $this->assertNoMoneyMoved();
    }

    #[DataProvider('invalidAmounts')]
    public function test_invalid_amounts_are_rejected(string $amount): void
    {
        $this->donate(['amount' => $amount])->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->assertNoMoneyMoved();
    }

    public static function invalidAmounts(): array
    {
        return [['0'], ['-5'], ['10.555'], ['1000001']];
    }

    public function test_reservation_failure_rolls_back_all_writes(): void
    {
        $mock = Mockery::mock(CoursePointAccountService::class, [app(PointsService::class)])->makePartial();
        $mock->shouldReceive('reserveForClaims')->once()->andThrow(new DomainException('reserve failed'));
        $this->app->instance(CoursePointAccountService::class, $mock);
        $this->withoutExceptionHandling();
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('reserve failed');
        try {
            $this->donate();
        } finally {
            $this->assertNoMoneyMoved();
        }
    }

    public function test_account_credit_unique_constraint_retries_without_double_deduction(): void
    {
        $mock = Mockery::mock(CoursePointAccountService::class, [app(PointsService::class)])->makePartial();
        $mock->shouldReceive('creditFromDonation')->once()->ordered()->andThrow(
            new UniqueConstraintViolationException('sqlite', 'insert into course_point_accounts', [], new \PDOException('duplicate course account'))
        );
        $mock->shouldReceive('creditFromDonation')->once()->ordered()->passthru();
        $this->app->instance(CoursePointAccountService::class, $mock);

        $this->donate()->assertSuccessful()->assertJsonPath('wallet_balance', 400);

        $this->assertDatabaseCount('course_donates', 1);
        $this->assertDatabaseCount('wallet_transactions', 1);
        $this->assertEquals(400, $this->donor->fresh()->wallet);
        $walletTx = WalletTransaction::sole();
        $this->assertEquals(500, $walletTx->balance_before);
        $this->assertEquals(400, $walletTx->balance_after);
        $this->assertEquals(100, $walletTx->amount);
        $this->assertDatabaseHas('course_point_accounts', ['course_id' => $this->course->id, 'balance' => 108000, 'reserved_balance' => 108000]);
    }

    public function test_approved_member_can_claim_wallet_funded_points(): void
    {
        $id = $this->donate()->assertSuccessful()->json('data.id');
        $claimer = User::factory()->create(['pp' => 0]);
        User::factory()->create(['personal_code' => config('economy.platform_personal_code', '99999999'), 'pp' => 0]);
        CourseMember::create(['course_id' => $this->course->id, 'user_id' => $claimer->id, 'course_member_status' => 1]);
        $claim = app(CourseClaimService::class)->claimSpecific($claimer, $this->course, CourseDonate::findOrFail($id));
        $this->assertEquals(210, $claim->amount_claimer);
        $this->assertEquals(210, $claimer->fresh()->pp);
        $this->assertEquals(108000 - 270, CourseDonate::findOrFail($id)->remaining_points);
    }

    public function test_owner_cannot_withdraw_reserved_donation(): void
    {
        $this->donate()->assertSuccessful();
        $account = CoursePointAccount::where('course_id', $this->course->id)->sole();
        $this->assertEquals(0, $account->available_balance);
        $this->expectException(DomainException::class);
        app(CoursePointWithdrawalService::class)->request($this->course->user, $this->course, 24000, null, null);
    }

    public function test_wallet_donation_does_not_mark_course_as_purchased(): void
    {
        $walletService = app(WalletService::class);
        $this->assertFalse($walletService->hasPurchased($this->donor, $this->course));

        $this->donate()->assertSuccessful();

        $this->assertFalse($walletService->hasPurchased($this->donor, $this->course));
        $walletTx = WalletTransaction::sole();
        $this->assertSame($this->course->id, $walletTx->metadata['donated_course_id'] ?? null);
        $this->assertArrayNotHasKey('course_id', $walletTx->metadata);
    }
}
