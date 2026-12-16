<?php

namespace App\Services;

use App\Models\AcademyDonate;
use App\Models\CampaignDeliveryEvent;
use App\Models\CourseDonate;
use App\Models\RiskEvent;
use App\Models\User;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Carbon;

class FraudDetectionService
{
    public function __construct(private readonly DatabaseManager $db) {}

    public function scanDonationVelocity(int $windowMinutes = 60, int $threshold = 5): int
    {
        $since = Carbon::now()->subMinutes($windowMinutes);
        $created = 0;
        $donors = fn (string $table) => $this->db->table($table)
            ->select('donor_id')->whereNotNull('donor_id')->where('created_at', '>=', $since);
        $rows = $this->db->query()->fromSub($donors('course_donates')->unionAll($donors('academy_donates')), 'donations')
            ->select('donor_id')->selectRaw('COUNT(*) as count')->groupBy('donor_id')->havingRaw('COUNT(*) >= ?', [$threshold])->get();
        foreach ($rows as $row) {
            $key = 'donation_velocity:'.$row->donor_id.':'.Carbon::now()->format('Y-m-d-H');
            $event = RiskEvent::firstOrCreate(['deduplication_key' => $key], ['rule_name' => 'donation_velocity', 'subject_type' => User::class, 'subject_id' => $row->donor_id, 'severity' => RiskEvent::SEVERITY_MEDIUM, 'score' => 50, 'evidence' => ['count' => (int) $row->count, 'threshold' => $threshold, 'window_minutes' => $windowMinutes], 'status' => RiskEvent::STATUS_OPEN]);
            $created += $event->wasRecentlyCreated ? 1 : 0;
        }

        return $created;
    }

    public function scanSelfDonationCluster(int $windowMinutes = 7, int $threshold = 3): int
    {
        $since = Carbon::now()->subMinutes($windowMinutes);
        $created = 0;
        foreach (['course' => [CourseDonate::class, 'courses'], 'academy' => [AcademyDonate::class, 'academies']] as $scope => [$model, $owners]) {
            $column = $scope.'_id';
            $rows = $this->db->table((new $model)->getTable().' as d')
                ->join($owners.' as c', 'c.id', '=', 'd.'.$column)
                ->select('d.donor_id', 'd.'.$column)
                ->selectRaw('COUNT(*) as count, MAX(d.id) as subject_id')
                ->whereColumn('d.donor_id', 'c.user_id')->where('d.created_at', '>=', $since)
                ->groupBy('d.donor_id', 'd.'.$column)->havingRaw('COUNT(*) >= ?', [$threshold])->get();
            foreach ($rows as $row) {
                $key = ($scope === 'course' ? 'self_donation:' : 'self_donation:academy:').$row->donor_id.':'.$row->$column;
                $event = RiskEvent::firstOrCreate(['deduplication_key' => $key], [
                    'rule_name' => 'self_donation_cluster', 'subject_type' => $model, 'subject_id' => $row->subject_id,
                    'severity' => RiskEvent::SEVERITY_HIGH, 'score' => 75, 'status' => RiskEvent::STATUS_OPEN,
                    'evidence' => ['count' => (int) $row->count, 'threshold' => $threshold, 'window_minutes' => $windowMinutes, $column => $row->$column],
                ]);
                $created += (int) $event->wasRecentlyCreated;
            }
        }

        return $created;
    }

    public function scanAdFraud(int $windowHours = 24): int
    {
        $created = 0;
        $events = CampaignDeliveryEvent::whereNotNull('fraud_reason')->where('created_at', '>=', Carbon::now()->subHours($windowHours))->get();
        foreach ($events as $delivery) {
            $reason = $delivery->fraud_reason;
            $severity = ['low_visibility' => 'low', 'below_required_duration' => 'medium', 'replayed' => 'high'][$reason] ?? 'medium';
            $event = RiskEvent::firstOrCreate(['deduplication_key' => 'ad_fraud:'.$delivery->id], ['rule_name' => 'ad_fraud', 'subject_type' => CampaignDeliveryEvent::class, 'subject_id' => $delivery->id, 'severity' => $severity, 'score' => ['low' => 25, 'medium' => 50, 'high' => 75][$severity], 'evidence' => ['fraud_reason' => $reason, 'metadata' => $delivery->metadata], 'status' => RiskEvent::STATUS_OPEN]);
            $created += $event->wasRecentlyCreated ? 1 : 0;
        }

        return $created;
    }

    // Use the recorded gross for historical deliveries, falling back to the legacy rate.
    public function scanAdRevenuePolicy(int $windowHours = 24): int
    {
        $perSecond = (int) config('campaign.gross_reward_per_view_per_second', 20);
        $since = Carbon::now()->subHours($windowHours);
        $created = 0;
        $events = CampaignDeliveryEvent::where('status', CampaignDeliveryEvent::STATUS_COMPLETED)
            ->where('event_type', 'rewarded_view')
            ->whereNotNull('required_duration')
            ->where('created_at', '>=', $since)
            ->get();
        foreach ($events as $delivery) {
            $splits = $delivery->metadata['reward_splits'] ?? [];
            $gross = (int) ($delivery->metadata['reward_gross_pp'] ?? ($delivery->required_duration * $perSecond));
            $distributed = (int) ($splits['student'] ?? 0) + (int) ($splits['course'] ?? 0) + (int) ($splits['academy'] ?? 0) + (int) ($splits['platform'] ?? 0);
            if (! $splits || $distributed !== $gross) {
                $key = 'ad_revenue_policy:'.$delivery->id;
                $event = RiskEvent::firstOrCreate(['deduplication_key' => $key], ['rule_name' => 'ad_revenue_policy', 'subject_type' => CampaignDeliveryEvent::class, 'subject_id' => $delivery->id, 'severity' => RiskEvent::SEVERITY_HIGH, 'score' => 85, 'evidence' => ['gross' => $gross, 'distributed' => $distributed, 'splits' => $splits, 'policy_id' => $splits['policy_id'] ?? null, 'policy_version' => $splits['policy_version'] ?? null], 'status' => RiskEvent::STATUS_OPEN]);
                $created += $event->wasRecentlyCreated ? 1 : 0;
            }
        }

        return $created;
    }
}
