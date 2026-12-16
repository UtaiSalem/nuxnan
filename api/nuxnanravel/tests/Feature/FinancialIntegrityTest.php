<?php

namespace Tests\Feature;

use App\Models\Academy;
use App\Models\AcademyPointAccount;
use App\Models\Course;
use App\Models\CoursePointAccount;
use App\Models\PlearndAdmin;
use App\Models\User;
use App\Services\AcademyPointWithdrawalService;
use App\Services\CoursePointWithdrawalService;
use App\Services\PointsService;
use App\Services\WalletService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FinancialIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public static function scopes(): array
    {
        return [
            'course' => [Course::class, CoursePointAccount::class, 'course_id', CoursePointWithdrawalService::class],
            'academy' => [Academy::class, AcademyPointAccount::class, 'academy_id', AcademyPointWithdrawalService::class],
        ];
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        PlearndAdmin::create(['user_id' => $admin->id]);

        return $admin;
    }

    #[DataProvider('scopes')]
    public function test_stale_payout_cannot_consume_another_reservation($model, $accountModel, $key, $service): void
    {
        $owner = User::factory()->create(['pp' => 0]);
        $scope = $model::factory()->create(['user_id' => $owner->id]);
        $account = $accountModel::create([$key => $scope->id, 'balance' => 100000, 'reserved_balance' => 0]);
        $svc = app($service);
        $first = $svc->request($owner, $scope, 25000, null, null);
        $svc->request($owner, $scope, 25000, null, null);
        $approved = $svc->approve($svc->review($first, $this->admin()), $this->admin());
        $stale = $approved->fresh();
        $payer = $this->admin();
        $svc->markPaid($approved, $payer, 'ref', []);
        try {
            $svc->markPaid($stale, $payer, 'ref', []);
            $this->fail('Duplicate payout accepted');
        } catch (DomainException) {
            $this->assertEquals(25000, $account->fresh()->reserved_balance);
            $this->assertEquals(25000, $owner->fresh()->pp);
        }
    }

    #[DataProvider('scopes')]
    public function test_blocked_credit_rolls_back_payout($model, $accountModel, $key, $service): void
    {
        $owner = User::factory()->create(['pp' => 0, 'points_suspended' => true]);
        $scope = $model::factory()->create(['user_id' => $owner->id]);
        $account = $accountModel::create([$key => $scope->id, 'balance' => 100000, 'reserved_balance' => 0]);
        $svc = app($service);
        $request = $svc->request($owner, $scope, 25000, null, null);
        $approved = $svc->approve($svc->review($request, $this->admin()), $this->admin());
        try {
            $svc->markPaid($approved, $this->admin(), 'ref', []);
            $this->fail('Blocked credit marked paid');
        } catch (DomainException) {
            $this->assertEquals(100000, $account->fresh()->balance);
            $this->assertEquals(25000, $account->fresh()->reserved_balance);
            $this->assertSame('approved', $approved->fresh()->status);
        }
    }

    #[DataProvider('scopes')]
    public function test_withdrawal_key_cannot_cross_scopes($model, $accountModel, $key, $service): void
    {
        $owner = User::factory()->create();
        $svc = app($service);
        foreach ([1, 2] as $index) {
            $scope = $model::factory()->create(['user_id' => $owner->id]);
            $accountModel::create([$key => $scope->id, 'balance' => 100000, 'reserved_balance' => 0]);
            if ($index === 2) {
                $this->expectException(DomainException::class);
            }
            $svc->request($owner, $scope, 25000, null, 'same-key');
        }
    }

    public function test_wallet_key_cannot_cross_users(): void
    {
        $service = app(WalletService::class);
        $bank = ['bank_name' => 'kbank', 'account_number' => '1234567890', 'account_name' => 'Test Owner'];
        $owner = User::factory()->create(['wallet' => 5000]);
        $first = $service->withdraw($owner, '100', 'bank_transfer', $bank, null, 'same-key');
        $this->assertSame($first->id, $service->withdraw($owner, '100', 'bank_transfer', $bank, null, 'same-key')->id);
        $this->expectException(DomainException::class);
        $service->withdraw(User::factory()->create(['wallet' => 5000]), '100', 'bank_transfer', $bank, null, 'same-key');
    }

    public function test_conversion_uses_current_balance(): void
    {
        $user = User::factory()->create(['pp' => 1200, 'wallet' => 0]);
        $stale = $user->fresh();
        $service = app(PointsService::class);
        $this->assertTrue($service->convertPointsToWallet($user, 1200)['success']);
        $this->assertFalse($service->convertPointsToWallet($stale, 1200)['success']);
        $this->assertEquals(1, $user->fresh()->wallet);
    }

    public function test_wallet_conversion_route(): void
    {
        $user = User::factory()->create(['pp' => 1200, 'wallet' => 0]);
        $this->actingAs($user, 'api')->postJson('/api/wallet/convert-points', ['points' => 1200])->assertOk();
        $this->assertEquals(1, $user->fresh()->wallet);
    }

    public function test_earn_preserves_newer_balance(): void
    {
        $user = User::factory()->create(['pp' => 100]);
        $user->fresh()->increment('pp', 20);
        app(PointsService::class)->earn($user, 10, 'test');
        $this->assertEquals(130, $user->fresh()->pp);
    }

    public function test_refund_preserves_newer_balance(): void
    {
        $user = User::factory()->create(['pp' => 100]);
        $user->fresh()->increment('pp', 20);
        app(PointsService::class)->refund($user, 10, 'test');
        $this->assertEquals(130, $user->fresh()->pp);
    }

    public function test_adjustment_preserves_newer_balance(): void
    {
        $user = User::factory()->create(['pp' => 100]);
        $user->fresh()->increment('pp', 20);
        app(PointsService::class)->adminAdjust($user, 10, 'deduct');
        $this->assertEquals(110, $user->fresh()->pp);
    }

    public function test_transfer_uses_current_balance(): void
    {
        config(['economy.p2p_transfers_enabled' => true]);
        $sender = User::factory()->create(['pp' => 100]);
        $sender->fresh()->decrement('pp', 90);
        $result = app(PointsService::class)->transfer($sender, User::factory()->create(['pp' => 0]), 100);
        $this->assertFalse($result['success']);
    }

    #[DataProvider('scopes')]
    public function test_payout_stops_after_ownership_changes($model, $accountModel, $key, $service): void
    {
        $owner = User::factory()->create(['pp' => 0]);
        $scope = $model::factory()->create(['user_id' => $owner->id]);
        $accountModel::create([$key => $scope->id, 'balance' => 100000, 'reserved_balance' => 0]);
        $svc = app($service);
        $request = $svc->request($owner, $scope, 25000, null, null);
        $approved = $svc->approve($svc->review($request, $this->admin()), $this->admin());
        $scope->update(['user_id' => User::factory()->create()->id]);
        $this->expectException(DomainException::class);
        $svc->markPaid($approved, $this->admin(), 'ref', []);
    }
}
