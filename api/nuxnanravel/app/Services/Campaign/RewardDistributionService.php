<?php

namespace App\Services\Campaign;

use App\Models\AcademyPointAccount;
use App\Models\Advert;
use App\Models\CampaignDeliveryEvent;
use App\Models\Course;
use App\Models\CoursePointAccount;
use App\Models\User;
use App\Services\AcademyPointAccountService;
use App\Services\CoursePointAccountService;
use App\Services\PointsService;
use App\Services\RevenueSharePolicyResolver;
use Illuminate\Database\DatabaseManager;

class RewardDistributionService
{
    public function __construct(
        protected RevenueSharePolicyResolver $resolver,
        protected CoursePointAccountService $courseAccounts,
        protected AcademyPointAccountService $academyAccounts,
        protected PointsService $points,
        protected DatabaseManager $db,
        protected CampaignPricingService $pricing,
    ) {}

    public function distribute(CampaignDeliveryEvent $delivery): array
    {
        if ($delivery->status !== CampaignDeliveryEvent::STATUS_COMPLETED || $delivery->fraud_reason !== null) {
            throw new \DomainException('Delivery not eligible for distribution');
        }
        if ($stored = data_get($delivery->metadata, 'reward_distributed_at')) {
            return ['splits' => data_get($delivery->metadata, 'reward_splits'), 'policy_id' => (int) data_get($delivery->metadata, 'policy_id'), 'policy_version' => (int) data_get($delivery->metadata, 'policy_version')];
        }

        return $this->db->transaction(function () use ($delivery) {
            $delivery = CampaignDeliveryEvent::whereKey($delivery->id)->lockForUpdate()->firstOrFail();
            if ($stored = data_get($delivery->metadata, 'reward_distributed_at')) {
                return ['splits' => data_get($delivery->metadata, 'reward_splits'), 'policy_id' => (int) data_get($delivery->metadata, 'policy_id'), 'policy_version' => (int) data_get($delivery->metadata, 'policy_version')];
            }
            $advert = Advert::whereKey($delivery->advert_id)->lockForUpdate()->firstOrFail();
            $gross = (int) $delivery->required_duration * (int) config('campaign.gross_reward_per_view_per_second', 20);
            $cost = $this->pricing->advertisement(1, (int) $delivery->required_duration);
            if ($cost <= 0 || (float) $advert->budget_amount < $cost) {
                abort(409, 'insufficient_campaign_budget');
            }
            $advert->decrement('budget_amount', $cost);
            $courseId = $advert->course_id ? (int) $advert->course_id : null;
            $policy = $this->resolver->resolve((int) $advert->id, $courseId, $advert->academy_id, now());
            $split = $this->resolver->split($gross, $policy);
            $viewer = User::findOrFail($delivery->user_id);
            $credit = $this->points->earn($viewer, $split['student'], 'ad_reward', $delivery->id, 'Ad reward', ['delivery_id' => $delivery->id, 'policy_id' => $split['policy_id'], 'policy_version' => $split['policy_version']]);
            if ($credit->status !== 'completed') {
                abort(409, 'viewer_credit_blocked');
            }
            // โฆษณาของผู้ที่ไม่ใช่สมาชิกไม่มีเจ้าของ — ห้าม cast null เป็น 0 (ชน FK ของ ledger แล้ว rollback ทั้งการจ่าย)
            $sourceUserId = $advert->advertiser_id ?? $advert->user_id;
            $sourceUserId = $sourceUserId === null ? null : (int) $sourceUserId;
            // Course-scoped ads keep the course leg. Academy-scoped ads route the academy leg
            // directly into the AcademyPointAccount. Platform share is tracked on whichever
            // account exists (course or academy) for reporting.
            $courseId = $advert->course_id ? (int) $advert->course_id : null;
            $academyId = $advert->academy_id ? (int) $advert->academy_id : null;
            $targetCourseId = $courseId && Course::whereKey($courseId)->exists() ? $courseId : null;

            // Value conservation: any leg without a beneficiary target folds into the platform
            // residual so the advertiser's full gross is always distributed (never silently lost).
            if ($targetCourseId === null && $split['course'] > 0) {
                $split['platform'] += $split['course'];
                $split['course'] = 0;
            }
            if ($academyId === null && $split['academy'] > 0) {
                $split['platform'] += $split['academy'];
                $split['academy'] = 0;
            }

            if ($targetCourseId !== null && $split['course'] > 0) {
                $this->courseAccounts->creditFromAdRevenue($targetCourseId, $sourceUserId, $split['course'], "ad-{$delivery->id}", ['source' => 'ad_revenue', 'delivery_id' => $delivery->id, 'policy_id' => $split['policy_id'], 'policy_version' => $split['policy_version']]);
            }
            if ($academyId !== null && $split['academy'] > 0) {
                $this->academyAccounts->creditFromAdRevenue($academyId, $sourceUserId, $split['academy'], "ad-{$delivery->id}-academy", ['source' => 'ad_revenue', 'delivery_id' => $delivery->id, 'policy_id' => $split['policy_id'], 'policy_version' => $split['policy_version']]);
            }
            if ($split['platform'] > 0) {
                if ($targetCourseId !== null) {
                    $account = CoursePointAccount::whereKey(
                        CoursePointAccount::firstOrCreate(['course_id' => $targetCourseId], ['balance' => 0, 'total_earned' => 0, 'total_withdrawn' => 0, 'total_distributed' => 0, 'reserved_balance' => 0, 'commission_rate' => 0, 'minimum_withdrawal' => CoursePointAccount::MINIMUM_WITHDRAWAL])->id
                    )->lockForUpdate()->firstOrFail();
                    $account->incrementPlatformEarned($split['platform']);
                } elseif ($academyId !== null) {
                    $academyAccount = AcademyPointAccount::where('academy_id', $academyId)->lockForUpdate()->first()
                        ?? AcademyPointAccount::create(['academy_id' => $academyId]);
                    $academyAccount->incrementPlatformEarned($split['platform']);
                }
            }
            $metadata = $delivery->metadata ?? [];
            $metadata['reward_gross_pp'] = $gross;
            $metadata['view_cost_baht'] = number_format($cost, 2, '.', '');
            $metadata += ['reward_distributed_at' => now()->toISOString(), 'reward_splits' => $split, 'policy_id' => $split['policy_id'], 'policy_version' => $split['policy_version']];
            $delivery->update(['metadata' => $metadata]);

            return ['splits' => $split, 'policy_id' => $split['policy_id'], 'policy_version' => $split['policy_version']];
        });
    }
}
