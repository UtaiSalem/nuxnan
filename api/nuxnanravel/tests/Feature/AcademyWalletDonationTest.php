<?php

namespace Tests\Feature;

use App\Models\Academy;
use App\Models\AcademyDonate;
use App\Models\AcademyMember;
use App\Models\AcademyPointAccount;
use App\Models\AcademyPointTransaction;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\AcademyDonateService;
use App\Services\AcademyPointAccountService;
use App\Services\AcademyPointWithdrawalService;
use App\Services\PointsService;
use App\Services\WalletReconciliationService;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Mockery;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class AcademyWalletDonationTest extends TestCase
{
    use RefreshDatabase;

    private User $donor;

    private Academy $academy;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        config(['economy.donation_pp_per_baht' => 1080]);
        $this->donor = User::factory()->create(['wallet' => 500, 'pp' => 200000, 'email_verified_at' => now()]);
        $this->academy = Academy::factory()->create(['donation_enabled' => true]);
        $this->token = JWTAuth::fromUser($this->donor);
    }

    private function donate(array $payload = ['amount' => '100.00'], ?string $key = 'wallet-key'): TestResponse
    {
        $headers = ['Authorization' => 'Bearer '.$this->token];
        if ($key !== null) {
            $headers['Idempotency-Key'] = $key;
        }

        return $this->postJson('/api/academies/'.$this->academy->id.'/donations/wallet', $payload, $headers);
    }

    private function assertNoMoneyMoved(): void
    {
        $this->assertEquals(500, $this->donor->fresh()->wallet);
        $this->assertDatabaseCount('academy_donates', 0);
        $this->assertDatabaseCount('wallet_transactions', 0);
        $this->assertDatabaseCount('academy_point_transactions', 0);
        $this->assertDatabaseCount('academy_point_accounts', 0);
    }

    public function test_success_credits_and_reserves_points_with_reconcilable_wallet_ledger(): void
    {
        $meta = ['purpose' => 'Books', 'anonymous' => false, 'donor_display_name' => 'Supporter'];
        $response = $this->donate(['amount' => '100.00'] + $meta)->assertCreated()->assertJsonPath('wallet_balance', 400);
        $donation = AcademyDonate::findOrFail($response->json('data.id'));
        $this->assertDatabaseHas('academy_donates', [
            'id' => $donation->id, 'donor_id' => $this->donor->id, 'academy_id' => $this->academy->id,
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
        $this->assertDatabaseHas('academy_point_accounts', ['academy_id' => $this->academy->id, 'balance' => 108000, 'reserved_balance' => 108000]);
        $tx = AcademyPointTransaction::findOrFail($donation->academy_point_transaction_id);
        $this->assertSame('donation_cash_credit', $tx->type);
        $this->assertEquals(108000, $tx->amount);
        $this->assertNull($tx->idempotency_key);
        $this->assertSame(['source' => 'donation_wallet', 'wallet_transaction_id' => $walletTx->id], $tx->metadata);
        WalletTransaction::create(['user_id' => $this->donor->id, 'transaction_type' => 'deposit', 'amount' => 500, 'balance_before' => 0, 'balance_after' => 500, 'currency' => 'THB', 'status' => 'completed']);
        $this->assertTrue(app(WalletReconciliationService::class)->reconcileUser($this->donor->fresh())['balanced']);
    }

    public function test_fractional_baht_converts_exactly(): void
    {
        $this->donate(['amount' => '10.55'])->assertCreated()->assertJsonPath('data.points_amount', 11394);
        $this->assertEquals('489.45', $this->donor->fresh()->wallet);
    }

    public function test_insufficient_wallet_is_rejected_without_writes(): void
    {
        $this->donate(['amount' => '501'])->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->assertNoMoneyMoved();
    }

    public function test_identical_replay_deducts_once(): void
    {
        $first = $this->donate()->assertCreated()->json('data.id');
        $this->donate()->assertCreated()->assertJsonPath('data.id', $first);
        $this->assertDatabaseCount('academy_donates', 1);
        $this->assertDatabaseCount('wallet_transactions', 1);
        $this->assertSame(1, AcademyPointTransaction::where('type', 'donation_cash_credit')->count());
        $this->assertSame(1, AcademyPointTransaction::where('type', 'donation_reserve')->count());
        $this->assertEquals(400, $this->donor->fresh()->wallet);
    }

    public function test_changed_amount_conflicts(): void
    {
        $this->donate()->assertCreated();
        $this->donate(['amount' => '101'])->assertConflict();
        $this->assertEquals(400, $this->donor->fresh()->wallet);
        $this->assertDatabaseCount('wallet_transactions', 1);
    }

    public function test_another_donor_cannot_reuse_key(): void
    {
        $this->donate()->assertCreated();
        $other = User::factory()->create(['wallet' => 500, 'email_verified_at' => now()]);
        $this->actingAs($other, 'api');
        $this->donate()->assertConflict();
        $this->assertEquals(500, $other->fresh()->wallet);
        $this->assertDatabaseCount('wallet_transactions', 1);
    }

    public function test_wallet_key_cannot_be_reused_on_points_endpoint(): void
    {
        $this->donate()->assertCreated();
        $this->postJson('/api/academies/'.$this->academy->id.'/donations/points', ['points_amount' => 108000], ['Authorization' => 'Bearer '.$this->token, 'Idempotency-Key' => 'wallet-key'])->assertConflict();
        $this->assertEquals(200000, $this->donor->fresh()->pp);
        $this->assertDatabaseCount('academy_donates', 1);
    }

    public function test_points_key_cannot_be_reused_on_wallet_endpoint(): void
    {
        $this->postJson('/api/academies/'.$this->academy->id.'/donations/points', ['points_amount' => 100], ['Authorization' => 'Bearer '.$this->token, 'Idempotency-Key' => 'wallet-key'])->assertCreated();
        $this->donate()->assertConflict();
        $this->assertEquals(500, $this->donor->fresh()->wallet);
        $this->assertDatabaseCount('wallet_transactions', 0);
        $this->assertDatabaseCount('academy_donates', 1);
    }

    public function test_service_replays_after_disabled_donations_and_rate_change(): void
    {
        $id = $this->donate()->assertCreated()->json('data.id');
        $this->academy->update(['donation_enabled' => false]);
        config(['economy.donation_pp_per_baht' => 999]);
        $old = app(AcademyDonateService::class)->createWalletDonation($this->donor, $this->academy->fresh(), '100', ['amount' => '100', 'idempotency_key' => 'wallet-key'], 'wallet-key');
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
        $this->academy->update(['donation_enabled' => false]);
        $this->donate()->assertForbidden()->assertJsonPath('message', 'โรงเรียนนี้ยังไม่เปิดรับการสนับสนุน หรือคุณไม่มีสิทธิ์');
        $this->assertNoMoneyMoved();
    }

    public function test_guest_is_unauthorized(): void
    {
        $this->postJson('/api/academies/'.$this->academy->id.'/donations/wallet', ['amount' => 100], ['Idempotency-Key' => 'guest'])->assertUnauthorized();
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
        return [['0'], ['-1'], ['1.234'], ['abc'], ['1000001']];
    }

    public function test_reservation_failure_rolls_back_all_writes(): void
    {
        $mock = Mockery::mock(AcademyPointAccountService::class, [app(PointsService::class)])->makePartial();
        $mock->shouldReceive('reserveForClaims')->once()->andThrow(new DomainException('reserve failed'));
        $this->app->instance(AcademyPointAccountService::class, $mock);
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
        $mock = Mockery::mock(AcademyPointAccountService::class, [app(PointsService::class)])->makePartial();
        $mock->shouldReceive('creditFromCashDonation')->once()->ordered()->andThrow(
            new UniqueConstraintViolationException('sqlite', 'insert into academy_point_accounts', [], new \PDOException('duplicate academy account'))
        );
        $mock->shouldReceive('creditFromCashDonation')->once()->ordered()->passthru();
        $this->app->instance(AcademyPointAccountService::class, $mock);

        $this->donate()->assertCreated()->assertJsonPath('wallet_balance', 400);

        $this->assertDatabaseCount('academy_donates', 1);
        $this->assertDatabaseCount('wallet_transactions', 1);
        $this->assertEquals(400, $this->donor->fresh()->wallet);
        $walletTx = WalletTransaction::sole();
        $this->assertEquals(500, $walletTx->balance_before);
        $this->assertEquals(400, $walletTx->balance_after);
        $this->assertEquals(100, $walletTx->amount);
        $this->assertDatabaseHas('academy_point_accounts', ['academy_id' => $this->academy->id, 'balance' => 108000, 'reserved_balance' => 108000]);
    }

    public function test_approved_member_can_claim_wallet_funded_points(): void
    {
        $id = $this->donate()->assertCreated()->json('data.id');
        $claimer = User::factory()->create(['pp' => 0, 'email_verified_at' => now()]);
        User::factory()->create(['personal_code' => config('economy.platform_personal_code', '99999999'), 'pp' => 0]);
        AcademyMember::create(['academy_id' => $this->academy->id, 'user_id' => $claimer->id, 'status' => 2]);
        $this->actingAs($claimer, 'api');
        $this->postJson('/api/academies/'.$this->academy->id.'/donations/'.$id.'/claim', [], ['Authorization' => 'Bearer '.JWTAuth::fromUser($claimer)])->assertOk()->assertJsonPath('wallet.delta', 210);
        $this->assertEquals(210, $claimer->fresh()->pp);
        $this->assertEquals(108000 - 270, AcademyDonate::findOrFail($id)->remaining_points);
    }

    public function test_owner_cannot_withdraw_reserved_donation(): void
    {
        $this->donate()->assertCreated();
        $account = AcademyPointAccount::where('academy_id', $this->academy->id)->sole();
        $this->assertEquals(0, $account->available_balance);
        $this->expectException(DomainException::class);
        app(AcademyPointWithdrawalService::class)->request($this->academy->user, $this->academy, 24000, null, null);
    }

    public function test_wallet_donation_does_not_touch_course_tables_or_purchase_metadata(): void
    {
        $this->donate()->assertCreated();
        $this->assertDatabaseCount('course_donates', 0);
        $this->assertDatabaseCount('course_point_transactions', 0);
        $this->assertDatabaseCount('course_point_accounts', 0);
        $walletTx = WalletTransaction::sole();
        $this->assertSame($this->academy->id, $walletTx->metadata['donated_academy_id']);
        $this->assertArrayNotHasKey('course_id', $walletTx->metadata);
        $this->assertArrayNotHasKey('academy_id', $walletTx->metadata);
        $this->assertArrayNotHasKey('wallet_transaction_id', AcademyDonate::sole()->metadata);
    }

    public function test_owner_can_donate_to_own_academy(): void
    {
        $this->academy->update(['user_id' => $this->donor->id]);
        $this->donate()->assertCreated()->assertJsonPath('wallet_balance', 400);
    }

    #[DataProvider('unapprovedMembers')]
    public function test_outsider_and_unapproved_members_cannot_claim(?int $status): void
    {
        $id = $this->donate()->assertCreated()->json('data.id');
        $claimer = User::factory()->create(['pp' => 0, 'email_verified_at' => now()]);
        if ($status !== null) {
            AcademyMember::create(['academy_id' => $this->academy->id, 'user_id' => $claimer->id, 'status' => $status]);
        }
        $this->actingAs($claimer, 'api');
        $this->postJson('/api/academies/'.$this->academy->id.'/donations/'.$id.'/claim', [], ['Authorization' => 'Bearer '.JWTAuth::fromUser($claimer)])->assertForbidden();
        $this->assertEquals(0, $claimer->fresh()->pp);
        $this->assertEquals(108000, AcademyDonate::findOrFail($id)->remaining_points);
    }

    public static function unapprovedMembers(): array
    {
        return [[null], [1], [3], [4], [5]];
    }

    public function test_mysql_concurrent_wallet_and_point_donations_remain_atomic(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('Requires real MySQL row and gap locks.');
        }
        $this->assertStringContainsString('testing', DB::getDatabaseName());
        $pointDonor = User::factory()->create(['pp' => 200000, 'wallet' => 500, 'email_verified_at' => now()]);
        $userIds = [$this->donor->id, $pointDonor->id, $this->academy->user_id];
        $academyId = $this->academy->id;
        $workers = [];
        $peers = [];
        $server = stream_socket_server('tcp://127.0.0.1:0', $socketError, $socketMessage);
        $this->assertNotFalse($server, $socketMessage);
        $barrierAddress = stream_socket_get_name($server, false);
        $script = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$input = json_decode(getenv('ACADEMY_WALLET_TEST_INPUT'), true, 512, JSON_THROW_ON_ERROR);
config($input['config']);
Illuminate\Support\Facades\DB::purge();
if (!str_contains(Illuminate\Support\Facades\DB::getDatabaseName(), 'testing')) {
    throw new RuntimeException('Refusing non-test database');
}
$barrier = false;
Illuminate\Support\Facades\DB::listen(function ($query) use (&$barrier, $input) {
    if (!$barrier && str_contains($query->sql, 'users') && str_contains(strtolower($query->sql), 'for update')) {
        $barrier = true;
        $peer = stream_socket_client('tcp://'.$input['barrier'], $error, $message, 15);
        if (!$peer) {
            throw new RuntimeException('Cannot connect to test barrier: '.$message);
        }
        stream_set_timeout($peer, 15);
        fwrite($peer, "READY\n");
        if (trim(fgets($peer)) !== 'GO') {
            throw new RuntimeException('Missing concurrency release');
        }
        fclose($peer);
    }
});
$request = Illuminate\Http\Request::create($input['url'], 'POST', [], [], [], [
    'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
    'HTTP_AUTHORIZATION' => 'Bearer '.$input['token'], 'HTTP_IDEMPOTENCY_KEY' => $input['key'],
], json_encode($input['payload']));
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$response = $kernel->handle($request);
echo json_encode(['status' => $response->getStatusCode(), 'body' => json_decode($response->getContent(), true)], JSON_THROW_ON_ERROR)."\n";
$kernel->terminate($request, $response);
PHP;
        try {
            // Child connections must see fixtures; only this test commits its own fixtures.
            DB::commit();
            foreach (['wallet' => $this->donor, 'points' => $pointDonor] as $kind => $donor) {
                $payload = json_encode([
                    'barrier' => $barrierAddress,
                    'config' => [
                        'database.default' => 'mysql',
                        'database.connections.mysql' => config('database.connections.mysql'),
                        'economy.donation_pp_per_baht' => 1080,
                        'jwt.secret' => config('jwt.secret'),
                        'cache.default' => 'array', 'session.driver' => 'array',
                        'logging.default' => 'stderr', 'app.debug' => true,
                        'broadcasting.default' => 'null', 'queue.default' => 'sync',
                    ],
                    'url' => '/api/academies/'.$academyId.'/donations/'.$kind,
                    'token' => JWTAuth::fromUser($donor),
                    'key' => 'concurrent-'.$kind,
                    'payload' => $kind === 'wallet' ? ['amount' => '100.00'] : ['points_amount' => 1080],
                ], JSON_THROW_ON_ERROR);
                $workers[$kind] = new Process([PHP_BINARY, '-d', 'xdebug.mode=off', '-r', $script], base_path(), ['APP_ENV' => 'testing', 'ACADEMY_WALLET_TEST_INPUT' => $payload], null, 45);
                $workers[$kind]->start();
            }
            foreach ($workers as $worker) {
                $peer = stream_socket_accept($server, 15);
                $this->assertNotFalse($peer, 'Worker did not reach donor lock: '.$worker->getErrorOutput().$worker->getOutput());
                $peers[] = $peer;
                stream_set_timeout($peer, 15);
                $this->assertSame("READY\n", fgets($peer));
            }
            foreach ($peers as $peer) {
                fwrite($peer, "GO\n");
            }
            $successes = [];
            foreach ($workers as $kind => $worker) {
                $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
                $lines = explode("\n", trim($worker->getOutput()));
                $result = json_decode(end($lines), true, 512, JSON_THROW_ON_ERROR);
                $successes[$kind] = $result['status'] === 201;
                if (! $successes[$kind]) {
                    $this->assertSame(500, $result['status']);
                    $this->assertStringContainsString('Deadlock', $result['body']['message'] ?? '');
                }
            }
            $donations = AcademyDonate::where('academy_id', $academyId)->get();
            $this->assertCount(array_sum($successes), $donations);
            foreach ($successes as $kind => $success) {
                $this->assertSame($success ? 1 : 0, $donations->where('idempotency_key', 'concurrent-'.$kind)->count());
            }
            $this->assertEquals($successes['wallet'] ? 400 : 500, $this->donor->fresh()->wallet);
            $this->assertEquals($successes['points'] ? 198920 : 200000, $pointDonor->fresh()->pp);
            $this->assertEquals(200000, $this->donor->fresh()->pp);
            $this->assertEquals(500, $pointDonor->fresh()->wallet);
            $this->assertSame($successes['wallet'] ? 1 : 0, WalletTransaction::where('user_id', $this->donor->id)->count());
            $this->assertSame($successes['points'] ? 1 : 0, DB::table('points_transactions')->where('user_id', $pointDonor->id)->count());
            $account = AcademyPointAccount::where('academy_id', $academyId)->first();
            $this->assertEquals($donations->sum('points_amount'), $account?->balance ?? 0);
            $this->assertEquals($donations->sum('remaining_points'), $account?->reserved_balance ?? 0);
            $transactions = AcademyPointTransaction::where('academy_id', $academyId)->get();
            $this->assertCount(2 * $donations->count(), $transactions);
            foreach ($donations as $donation) {
                $credit = $transactions->find($donation->academy_point_transaction_id);
                $this->assertNotNull($credit);
                $this->assertEquals($donation->points_amount, $credit->amount);
                $this->assertSame($donation->payment_method === 'wallet' ? 'donation_cash_credit' : 'donation_point_credit', $credit->type);
                $reserve = $transactions->where('type', 'donation_reserve')->first(fn ($tx) => ($tx->metadata['donation_id'] ?? null) === $donation->id);
                $this->assertNotNull($reserve);
                $this->assertEquals($donation->points_amount, $reserve->amount);
            }
        } finally {
            foreach ($peers as $peer) {
                fclose($peer);
            }
            fclose($server);
            foreach ($workers as $worker) {
                $worker->stop();
            }
            // Remove only fixtures created by this test, even on assertion failure.
            DB::table('academy_donates')->where('academy_id', $academyId)->delete();
            DB::table('academy_point_transactions')->where('academy_id', $academyId)->delete();
            DB::table('academy_point_accounts')->where('academy_id', $academyId)->delete();
            DB::table('academies')->where('id', $academyId)->delete();
            DB::table('wallet_transactions')->whereIn('user_id', $userIds)->delete();
            DB::table('points_transactions')->whereIn('user_id', $userIds)->delete();
            DB::table('users')->whereIn('id', $userIds)->delete();
            DB::beginTransaction();
        }
    }
}
