<?php

namespace App\Services\Campaign;

use App\Exceptions\DailyViewLimitException;
use App\Models\Advert;
use App\Models\User;
use App\Services\PointsService;
use App\Services\WalletService;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Str;

class CampaignViewService
{
    public function __construct(private DatabaseManager $db, private WalletService $wallet, private PointsService $points) {}

    public function impression(Advert $campaign, ?User $viewer, ?string $placement = null, ?string $ipHash = null, ?string $userAgent = null, ?string $idempotencyKey = null): void
    {
        $event = [
            'user_id' => $viewer?->id,
            'event_type' => 'impression',
            'ip_hash' => $ipHash,
            'user_agent' => $userAgent,
            'placement' => $placement,
            'idempotency_key' => $idempotencyKey,
        ];

        if ($idempotencyKey && $campaign->deliveryEvents()->where('user_id', $viewer?->id)->where('idempotency_key', $idempotencyKey)->exists()) {
            return;
        }

        $campaign->deliveryEvents()->create($event);
        $campaign->increment('impressions_count');
    }

    public function rewardedView(Advert $campaign, User $viewer, string $idempotencyKey): Advert
    {
        return $this->db->transaction(function () use ($campaign, $viewer, $idempotencyKey) {
            $locked = Advert::whereKey($campaign->id)->lockForUpdate()->first();
            if (! $locked || $locked->scope_type?->value !== 'public' || $locked->review_status?->value !== 'approved' || $locked->remaining_views < 1) {
                throw (new ModelNotFoundException)->setModel(Advert::class, [$campaign->id]);
            }

            if ($locked->advertViewers()->where('user_id', $viewer->id)->where('idempotency_key', $idempotencyKey)->exists()) {
                return $locked;
            }

            $dailyViews = $locked->advertViewers()->where('user_id', $viewer->id)->whereDate('created_at', today())->count();
            if ($dailyViews >= (int) config('campaign.daily_views_per_user', 5)) {
                throw new DailyViewLimitException;
            }

            $locked->decrement('remaining_views');
            $locked->advertViewers()->create(['user_id' => $viewer->id, 'idempotency_key' => $idempotencyKey]);
            $locked->deliveryEvents()->create([
                'user_id' => $viewer->id,
                'event_type' => 'rewarded_view',
                'idempotency_key' => $idempotencyKey,
            ]);

            $pointsRequired = $locked->duration * 20;
            $viewer = User::whereKey($viewer->id)->lockForUpdate()->firstOrFail();
            // spend() คืน null เมื่อแต้มไม่พอ · แคมเปญที่ไม่คิดแต้ม (duration 0) ไม่ต้องมีแถวยอด 0
            if ($pointsRequired > 0 && ! $this->points->spend(
                $viewer,
                $pointsRequired,
                'campaign_view',
                $locked->id,
                'ใช้แต้มดูโฆษณา: '.Str::limit((string) $locked->title, 200),
                allowSuspended: true,
            )) {
                throw new \RuntimeException('แต้มสะสมไม่เพียงพอ');
            }

            // Viewer reward = base per-second rate + a points-derived bonus (config-driven).
            // Round to 2 decimals (the wallet is DECIMAL(15,2)) so the credit is explicit
            // and identical on every engine — otherwise MySQL rounds each increment while
            // SQLite accumulates the raw float, and the two wallets drift apart.
            $pointsPerBaht = (float) config('campaign.points_per_reward_baht', 1200);
            $viewerReward = round($locked->duration * (float) config('campaign.viewer_reward_per_second')
                + ($pointsPerBaht > 0 ? $pointsRequired / $pointsPerBaht : 0), 2);
            if ($viewerReward > 0) {
                $this->wallet->creditReward(
                    $viewer,
                    number_format($viewerReward, 2, '.', ''),
                    'campaign_view_reward',
                    'รางวัลดูโฆษณา: '.Str::limit((string) $locked->title, 200),
                    ['campaign_id' => $locked->id],
                );
            }

            // Reward the referrer who introduced the viewer (falls back to the platform account).
            $this->rewardReferrer($viewer, $locked);

            return $locked->refresh();
        });
    }

    private function rewardReferrer(User $viewer, Advert $campaign): void
    {
        $referrerReward = round($campaign->duration * (float) config('campaign.referrer_reward_per_second'), 2);
        if ($referrerReward <= 0) {
            return;
        }

        $platformCode = config('campaign.platform_account_code', 99999999);
        $referrerCode = $viewer->suggester_code ?: $platformCode;
        $referrer = User::where('personal_code', $referrerCode)->first()
            ?? User::where('personal_code', $platformCode)->first();

        if ($referrer && $referrer->id !== $viewer->id) {
            $this->wallet->creditReward(
                $referrer,
                number_format($referrerReward, 2, '.', ''),
                'campaign_referral_reward',
                'รางวัลผู้แนะนำจากการดูโฆษณา: '.Str::limit((string) $campaign->title, 200),
                ['campaign_id' => $campaign->id],
            );
        }
    }
}
