<?php

namespace Tests\Concerns;

use App\Models\PointsTransaction;
use App\Models\User;
use App\Services\PointsService;
use App\Services\UserStatsRecalculationService;
use App\Services\WalletService;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/** ตัวช่วยตรวจว่ายอดแต้มทุกครั้งที่เปลี่ยนมีแถว points_transactions คู่กัน */
trait AssertsPointsLedger
{
    /** สมาชิกที่ยอดตั้งต้นมีแถวประวัติรองรับทั้งแต้มและเงิน */
    private function member(int $points, float $wallet = 0, array $attributes = []): User
    {
        $user = User::factory()->create(array_merge([
            'pp' => 0, 'wallet' => 0, 'email_verified_at' => now(), 'suggester_code' => '99999999',
        ], $attributes));
        if ($points > 0) {
            app(PointsService::class)->adminAdjust($user, $points, 'add', 'ยอดตั้งต้น', ['seed' => true]);
        }
        if ($wallet > 0) {
            app(WalletService::class)->deposit($user, $wallet, 'test');
        }

        return $user->refresh();
    }

    /** @return Collection<int, PointsTransaction> */
    private function ledger(User $user): Collection
    {
        return PointsTransaction::where('user_id', $user->id)->orderBy('id')->get()
            ->reject(fn (PointsTransaction $row) => isset($row->metadata['seed']))->values();
    }

    private function assertRow(PointsTransaction $row, string $type, int $amount, int $before, int $after, string $source): void
    {
        $this->assertSame(
            [$type, (float) $amount, (float) $before, (float) $after, 'completed', $source],
            [$row->transaction_type, (float) $row->amount, (float) $row->balance_before, (float) $row->balance_after, $row->status, $row->source_type],
        );
        $this->assertNotEmpty($row->description);
    }

    /** ยอดคงเหลือและตัวนับสะสมต้องคำนวณกลับจากแถวประวัติได้เท่ากันพอดี */
    private function assertPoints(User $user, int $expected): void
    {
        $user = $user->fresh();
        $ledger = app(UserStatsRecalculationService::class)->calculateExpectedPoints($user);

        $this->assertSame($expected, (int) $user->pp);
        $this->assertSame(
            ['pp' => (float) $expected, 'earned' => (float) $user->total_points_earned, 'spent' => (float) $user->total_points_spent, 'unmapped_conversions' => 0],
            $ledger,
        );
    }

    private function failPointsRow(string $type): void
    {
        PointsTransaction::creating(function (PointsTransaction $row) use ($type) {
            if ($row->transaction_type === $type) {
                throw new \RuntimeException('points ledger write failed');
            }
        });
    }

    /**
     * MySQL ตรึงภาพข้อมูลไว้ที่การอ่านครั้งแรกใน transaction ถ้าอ่านอย่างอื่นก่อนล็อกบัญชี
     * การกดซ้ำพร้อมกันจะเห็นสถานะเก่าแล้วตัวนับเพี้ยน
     *
     * @return list<string> คำสั่งอ่านทั้งหมดใน transaction ตามลำดับ
     */
    private function assertAccountsLockedBeforeAnyOtherRead(callable $request): array
    {
        $inside = false;
        $reads = [];
        Event::listen(TransactionBeginning::class, function () use (&$inside) {
            $inside = true;
        });
        DB::listen(function (QueryExecuted $query) use (&$inside, &$reads) {
            if ($inside && str_starts_with($query->sql, 'select')) {
                $reads[] = str_replace('`', '"', $query->sql);
            }
        });

        $request();

        $this->assertMatchesRegularExpression('/^select \* from "users" where "users"\."id" in \(.*order by "id" asc/', $reads[0] ?? '');
        if (DB::getDriverName() === 'mysql') {
            $this->assertStringEndsWith('for update', $reads[0]);
        }

        return $reads;
    }

    public static function restrictedPoints(): array
    {
        return [
            'suspended' => [['points_suspended' => true]],
            'fraud frozen' => [['points_frozen_at' => '2026-12-01 00:00:00']],
        ];
    }
}
