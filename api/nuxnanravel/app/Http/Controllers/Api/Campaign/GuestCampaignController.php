<?php

namespace App\Http\Controllers\Api\Campaign;

use App\Enums\CampaignPaymentStatus;
use App\Enums\CampaignReviewStatus;
use App\Enums\CampaignScopeType;
use App\Enums\CampaignType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Campaign\StoreGuestCampaignRequest;
use App\Http\Resources\Campaign\CampaignResource;
use App\Models\Advert;
use App\Models\Course;
use App\Services\Campaign\CampaignPricingService;
use App\Services\Campaign\GuestCampaignEligibility;
use App\Services\Campaign\GuestTransferAccount;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;

final class GuestCampaignController extends Controller
{
    public function options(Request $request): JsonResponse
    {
        $id = $request->query('course_id');
        $course = is_string($id) && strlen($id) <= 18 && ctype_digit($id) && (int) $id > 0
            ? Course::with('academy')->find($id) : null;
        if (! GuestCampaignEligibility::courseAcceptsAds($course)) {
            $course = null;
        }
        $account = $course === null ? null : GuestTransferAccount::get();
        $reason = $course === null ? 'course_unavailable' : ($account === null ? 'transfer_account_unavailable' : null);

        return response()->json([
            'success' => true,
            'accepting' => $reason === null,
            'blocked_reason' => $reason,
            'course' => $course === null ? null : ['id' => $course->id, 'title' => $course->name],
            'pricing' => [
                'price_per_view_second' => (float) config('campaign.ad_price_per_view_second', 0.10),
                'durations' => StoreGuestCampaignRequest::DURATIONS,
                'min_views' => StoreGuestCampaignRequest::MIN_VIEWS,
                'max_views' => StoreGuestCampaignRequest::MAX_VIEWS,
            ],
            'transfer_account' => $account,
        ]);
    }

    public function store(StoreGuestCampaignRequest $request, CampaignPricingService $pricing): JsonResponse
    {
        $data = $request->validated();
        $submissionKey = $data['submission_key'] ?? null;
        $token = $submissionKey !== null
            ? hash_hmac('sha256', 'guest-campaign|'.strtolower($submissionKey), (string) config('app.key'))
            : bin2hex(random_bytes(32));
        if ($submissionKey !== null && ($existing = Advert::guestTracked($token)->first())) {
            return $this->storeResponse($existing, true);
        }

        $key = 'guest-campaign-create|'.$request->ip();
        $max = (int) config('campaign.guest.rate_limits.create_per_hour', 3);
        if (RateLimiter::tooManyAttempts($key, $max)) {
            return response()->json([
                'success' => false,
                'message' => 'ส่งโฆษณาได้ไม่เกิน '.$max.' ครั้งต่อชั่วโมง กรุณาลองใหม่ภายหลัง',
                'retry_after' => RateLimiter::availableIn($key),
            ], 429)->header('Retry-After', (string) RateLimiter::availableIn($key));
        }

        $course = Course::findOrFail($data['course_id']);
        $budget = $pricing->advertisement((int) $data['total_views'], (int) $data['duration']);

        $stored = [];
        try {
            $mediaPath = $request->file('media_image')->store('images/adverts/medias', 'public');
            if ($mediaPath === false) {
                throw new \RuntimeException('media store failed');
            }
            $stored[] = ['public', $mediaPath];
            $slipPath = $request->file('slip')->store('images/adverts/slips', 'local');
            if ($slipPath === false) {
                throw new \RuntimeException('slip store failed');
            }
            $stored[] = ['local', $slipPath];

            $campaign = new Advert;
            $campaign->forceFill([
                'user_id' => null, 'advertiser_id' => null, 'beneficiary_id' => null,
                'campaign_type' => CampaignType::ADVERTISEMENT, 'scope_type' => CampaignScopeType::COURSE,
                'course_id' => $course->id, 'academy_id' => $course->academy_id, 'inherit_to_academy' => false,
                'title' => $data['title'], 'description' => $data['description'] ?? null, 'media_link' => $data['media_link'] ?? null,
                'media_image' => basename($mediaPath), 'slip' => basename($slipPath),
                'amounts' => (int) round($budget), 'budget_amount' => $budget, 'exchange_points' => 0,
                'duration' => (int) $data['duration'], 'total_views' => (int) $data['total_views'], 'remaining_views' => (int) $data['total_views'],
                'transfer_date' => $data['transfer_date'], 'transfer_time' => $data['transfer_time'],
                'active_from' => null, 'active_until' => null,
                'payment_status' => CampaignPaymentStatus::PENDING_SLIP, 'review_status' => CampaignReviewStatus::PENDING, 'status' => 0,
                'guest_name' => $data['guest_name'], 'guest_email' => $data['guest_email'] ?? null, 'guest_phone' => $data['guest_phone'] ?? null,
                'guest_transfer_ref' => $data['guest_transfer_ref'] ?? null, 'tracking_token' => $token, 'idempotency_key' => null,
            ]);
            $campaign->save();
        } catch (\Throwable $e) {
            foreach ($stored as [$disk, $path]) {
                Storage::disk($disk)->delete($path);
            }
            if ($e instanceof UniqueConstraintViolationException && $submissionKey !== null) {
                $existing = Advert::guestTracked($token)->first();
                if ($existing !== null) {
                    return $this->storeResponse($existing, true);
                }
            }
            throw $e;
        }

        RateLimiter::hit($key, 3600);

        return $this->storeResponse($campaign, false);
    }

    private function storeResponse(Advert $campaign, bool $replayed): JsonResponse
    {
        $token = $campaign->tracking_token;

        return response()->json([
            'success' => true,
            'replayed' => $replayed,
            'campaign' => new CampaignResource($campaign->refresh()->load(['academy', 'course'])),
            'tracking_token' => $token,
            'tracking_path' => '/advertise/track/'.$token,
        ], $replayed ? 200 : 201)->header('Cache-Control', 'no-store');
    }
}
