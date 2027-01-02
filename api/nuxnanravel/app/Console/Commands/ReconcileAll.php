<?php

namespace App\Console\Commands;

use App\Models\AcademyDonate;
use App\Models\AcademyPointAccount;
use App\Models\AcademyPointTransaction;
use App\Models\AcademyPointWithdrawalRequest;
use App\Models\CampaignDeliveryEvent;
use App\Models\CourseDonate;
use App\Models\CoursePointAccount;
use App\Models\CoursePointCampaign;
use App\Models\CoursePointTransaction;
use App\Models\CoursePointWithdrawalRequest;
use App\Models\RiskEvent;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;

class ReconcileAll extends Command
{
    protected $signature = 'reconcile:all {--emit-risk : create RiskEvent on mismatch} {--user= : limit to one user id} {--course= : limit to one course id} {--academy= : limit to one academy id}';

    protected $description = 'Reconcile user wallets, course and academy point ledgers, and ad revenue splits';

    public function handle(): int
    {
        $checks = [
            'user_wallet' => $this->userWallets(),
            'course_balance' => $this->courseBalances(),
            'course_reserved' => $this->reserved('course'),
            'academy_reserved' => $this->reserved('academy'),
            'academy_balance' => $this->academyBalances(),
            'ad_revenue_gross' => $this->adRevenueGross(),
        ];
        $rows = [];
        $totalMismatches = 0;
        foreach ($checks as $name => $result) {
            $totalMismatches += count($result['mismatches']);
            $rows[] = [$name, $result['scanned'], count($result['mismatches']), implode(', ', array_slice(array_column($result['mismatches'], 'id'), 0, 5)) ?: '-'];
            if ($this->option('emit-risk')) {
                foreach ($result['mismatches'] as $mismatch) {
                    $this->emitRisk($name, $mismatch['subject'], $mismatch['stored'], $mismatch['expected'], $mismatch['diff']);
                }
            }
        }
        $this->table(['check', 'scanned', 'mismatches', 'first IDs'], $rows);

        return $totalMismatches ? self::FAILURE : self::SUCCESS;
    }

    private function userWallets(): array
    {
        $query = User::query()->select('id', 'wallet');
        if ($this->option('user')) {
            $query->whereKey($this->option('user'));
        }
        $mismatches = [];
        $query->each(function (User $user) use (&$mismatches) {
            $totals = WalletTransaction::where('user_id', $user->id)
                ->selectRaw('COALESCE(SUM(balance_after), 0) as sum_after, COALESCE(SUM(balance_before), 0) as sum_before')
                ->first();
            $expected = (float) $totals->sum_after - (float) $totals->sum_before;
            $stored = (float) $user->wallet;
            $diff = round($stored - $expected, 2);
            if (abs($diff) > 0.01) {
                $mismatches[] = ['id' => $user->id, 'subject' => $user, 'stored' => $stored, 'expected' => $expected, 'diff' => $diff];
            }
        });

        return ['scanned' => $query->count(), 'mismatches' => $mismatches];
    }

    private function courseBalances(): array
    {
        $query = CoursePointAccount::query();
        if ($this->option('course')) {
            $query->where('course_id', $this->option('course'));
        }
        $mismatches = [];
        $scanned = $query->count();
        $query->each(function (CoursePointAccount $account) use (&$mismatches) {
            $totals = CoursePointTransaction::where('course_point_account_id', $account->id)
                ->selectRaw('COALESCE(SUM(balance_after), 0) as sum_after, COALESCE(SUM(balance_before), 0) as sum_before')
                ->first();
            $expected = (float) $totals->sum_after - (float) $totals->sum_before;
            $stored = (float) $account->balance;
            $diff = round($stored - $expected, 2);
            if (abs($diff) > 0.01) {
                $mismatches[] = ['id' => $account->course_id, 'subject' => $account, 'stored' => $stored, 'expected' => $expected, 'diff' => $diff];
            }
        });

        return ['scanned' => $scanned, 'mismatches' => $mismatches];
    }

    private function reserved(string $scope): array
    {
        [$accounts, $donations, $withdrawals] = $scope === 'course'
            ? [CoursePointAccount::class, CourseDonate::class, CoursePointWithdrawalRequest::class]
            : [AcademyPointAccount::class, AcademyDonate::class, AcademyPointWithdrawalRequest::class];
        $table = (new $accounts)->getTable();
        $key = $scope.'_id';
        $query = $accounts::query()->select($table.'.*')
            ->selectSub($donations::whereColumn($key, $table.'.'.$key)
                ->where('donation_type', 'point')->where('status', 'completed')
                ->selectRaw('SUM(remaining_points)'), 'pool_reserve')
            ->selectSub($withdrawals::whereColumn($scope.'_point_account_id', $table.'.id')
                ->whereNotIn('status', $withdrawals::TERMINAL_STATUSES)
                ->selectRaw('SUM(amount)'), 'withdrawal_reserve');
        if ($scope === 'course') {
            $query->selectSub(CoursePointCampaign::whereColumn('course_point_account_id', $table.'.id')
                ->whereIn('status', ['active', 'paused'])->whereNotNull('max_claims')
                ->selectRaw('SUM((max_claims-total_claimed)*points_per_claim)'), 'campaign_reserve');
        }
        if ($this->option($scope)) {
            $query->where($key, $this->option($scope));
        }
        $mismatches = [];
        $scanned = 0;
        $query->each(function ($account) use (&$mismatches, &$scanned, $key) {
            $scanned++;
            $expected = (int) $account->pool_reserve + (int) $account->withdrawal_reserve + (int) ($account->campaign_reserve ?? 0);
            $stored = (int) $account->reserved_balance;
            if ($stored !== $expected) {
                $mismatches[] = ['id' => $account->$key, 'subject' => $account, 'stored' => $stored, 'expected' => $expected, 'diff' => $stored - $expected];
            }
        });

        return ['scanned' => $scanned, 'mismatches' => $mismatches];
    }

    private function academyBalances(): array
    {
        $query = AcademyPointAccount::query();
        if ($this->option('academy')) {
            $query->where('academy_id', $this->option('academy'));
        }
        $mismatches = [];
        $scanned = $query->count();
        $query->each(function (AcademyPointAccount $account) use (&$mismatches) {
            $totals = AcademyPointTransaction::where('academy_point_account_id', $account->id)
                ->selectRaw('COALESCE(SUM(balance_after), 0) as sum_after, COALESCE(SUM(balance_before), 0) as sum_before')
                ->first();
            $expected = (float) $totals->sum_after - (float) $totals->sum_before;
            $stored = (float) $account->balance;
            $diff = round($stored - $expected, 2);
            if (abs($diff) > 0.01) {
                $mismatches[] = ['id' => $account->academy_id, 'subject' => $account, 'stored' => $stored, 'expected' => $expected, 'diff' => $diff];
            }
        });

        return ['scanned' => $scanned, 'mismatches' => $mismatches];
    }

    // Use the recorded gross for historical deliveries, falling back to the legacy rate.
    private function adRevenueGross(): array
    {
        $perSecond = (int) config('campaign.gross_reward_per_view_per_second', 20);
        $query = CampaignDeliveryEvent::where('status', CampaignDeliveryEvent::STATUS_COMPLETED)
            ->where('event_type', 'rewarded_view')
            ->whereNotNull('required_duration');
        $mismatches = [];
        $scanned = 0;
        $query->each(function (CampaignDeliveryEvent $delivery) use (&$mismatches, &$scanned, $perSecond) {
            $scanned++;
            $splits = $delivery->metadata['reward_splits'] ?? [];
            $gross = (int) ($delivery->metadata['reward_gross_pp'] ?? ($delivery->required_duration * $perSecond));
            $distributed = (int) ($splits['student'] ?? 0) + (int) ($splits['course'] ?? 0) + (int) ($splits['academy'] ?? 0) + (int) ($splits['platform'] ?? 0);
            if (! $splits || $distributed !== $gross) {
                $mismatches[] = ['id' => $delivery->id, 'subject' => $delivery, 'stored' => $distributed, 'expected' => $gross, 'diff' => $distributed - $gross];
            }
        });

        return ['scanned' => $scanned, 'mismatches' => $mismatches];
    }

    private function emitRisk(string $check, Model $subject, float $stored, float $expected, float $diff): void
    {
        $key = 'reconcile:'.$check.':'.$subject->getKey().':'.now()->format('Y-m-d');
        RiskEvent::firstOrCreate(['deduplication_key' => $key], ['rule_name' => 'reconcile_'.$check, 'subject_type' => $subject->getMorphClass(), 'subject_id' => $subject->getKey(), 'severity' => 'high', 'score' => 80, 'evidence' => compact('stored', 'expected', 'diff'), 'status' => 'open']);
    }
}
