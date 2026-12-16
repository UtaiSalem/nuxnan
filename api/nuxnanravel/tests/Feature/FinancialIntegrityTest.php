<?php

namespace Tests\Feature;

use App\Exceptions\AccountEconomyRestrictedException;
use App\Models\Academy;
use App\Models\AcademyPointAccount;
use App\Models\Course;
use App\Models\CoursePointAccount;
use App\Models\PlearndAdmin;
use App\Models\Role;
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

    public static function restrictions(): iterable
    {
        foreach (['wallet_frozen_at', 'wallet_suspended', 'points_frozen_at', 'points_suspended'] as $field) {
            yield $field.' to wallet' => [$field, 'to_wallet'];
            yield $field.' to points' => [$field, 'to_points'];
            if (str_starts_with($field, 'wallet')) {
                yield $field.' withdraw' => [$field, 'withdraw'];
            }
        }
    }

    #[DataProvider('restrictions')]
    public function test_restriction_applied_after_loading_user_blocks_movement(string $field, string $action): void
    {
        $user = User::factory()->create(['pp' => 2400, 'wallet' => 500, 'locked_balance' => 0]);
        $user->fresh()->forceFill([$field => str_ends_with($field, '_at') ? now() : true])->save();

        try {
            match ($action) {
                'to_wallet' => app(PointsService::class)->convertPointsToWallet($user, 1200),
                'to_points' => app(WalletService::class)->convertWalletToPoints($user, 1),
                'withdraw' => app(WalletService::class)->withdraw($user, '100', 'bank_transfer', ['bank_name' => 'kbank', 'account_number' => '1234567890', 'account_name' => 'Test Owner']),
            };
            $this->fail('Restriction was ignored');
        } catch (AccountEconomyRestrictedException) {
            $user->refresh();
            $this->assertSame(2400, $user->pp);
            $this->assertEquals(500, $user->wallet);
            $this->assertEquals(0, $user->locked_balance);
            $this->assertDatabaseMissing('wallet_transactions', ['user_id' => $user->id]);
            $this->assertDatabaseMissing('points_transactions', ['user_id' => $user->id]);
        }
    }

    public function test_adjustment_returns_post_transaction_balance(): void
    {
        Role::firstOrCreate(['name' => 'SUPER_ADMIN']);
        $admin = $this->admin();
        $admin->assignRole('SUPER_ADMIN');
        $user = User::factory()->create(['pp' => 500]);
        $this->actingAs($admin->fresh(), 'api')->postJson("/api/nuxnan-admin/points/users/{$user->id}/adjust", [
            'action_type' => 'add', 'amount' => 100, 'reason' => 'Correction',
        ])->assertOk()->assertJsonPath('data.new_balance', 600);
        $this->assertSame(600, $user->fresh()->pp);
    }

    public function test_transfer_returns_post_transaction_balance(): void
    {
        config(['economy.p2p_transfers_enabled' => true]);
        $user = User::factory()->create(['pp' => 500]);
        $recipient = User::factory()->create(['pp' => 0]);
        $this->actingAs($user, 'api')->postJson('/api/points/transfer', [
            'recipient_id' => $recipient->id, 'amount' => 100,
        ])->assertOk()->assertJsonPath('data.new_balance', 400);
        $this->assertSame(400, $user->fresh()->pp);
        $this->assertSame(100, $recipient->fresh()->pp);
    }
}
