<?php

namespace App\Http\Resources\Campaign;

use App\Enums\CampaignPaymentStatus;
use App\Enums\CampaignReviewStatus;
use App\Services\Campaign\GuestCampaignEligibility;
use App\Services\Campaign\GuestTransferAccount;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GuestCampaignTrackResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $course = $this->resource->getRelation('course');
        $reason = GuestCampaignEligibility::resubmitBlockedReason($this->resource, $course);
        $state = match (true) {
            $this->review_status === CampaignReviewStatus::REJECTED => 'rejected',
            $this->review_status === CampaignReviewStatus::PENDING => 'pending_review',
            $this->payment_status !== CampaignPaymentStatus::PAID => 'pending_review',
            $this->remaining_views <= 0 || $this->active_until?->isPast() => 'completed',
            $this->active_from?->isFuture() => 'scheduled',
            default => 'live',
        };

        return [
            'title' => $this->title,
            'description' => $this->description,
            'media_link' => $this->media_link,
            'media_image' => $this->media_image,
            'course' => $course ? ['id' => $course->id, 'title' => $course->name] : null,
            'budget_amount' => $this->budget_amount,
            'duration' => $this->duration,
            'total_views' => $this->total_views,
            'remaining_views' => $this->remaining_views,
            'impressions_count' => $this->impressions_count,
            'review_status' => $this->review_status?->value,
            'payment_status' => $this->payment_status?->value,
            'state' => $state,
            'rejection_reason' => $state === 'rejected' ? $this->rejection_reason : null,
            'can_resubmit' => $reason === null,
            'resubmit_blocked_reason' => $reason,
            'requires_slip' => $this->payment_status === CampaignPaymentStatus::PENDING_SLIP,
            'transfer_account' => $reason === null && $this->payment_status === CampaignPaymentStatus::PENDING_SLIP
                ? GuestTransferAccount::get() : null,
            'created_at' => $this->created_at,
            'reviewed_at' => $this->reviewed_at,
            'resubmitted_at' => $this->resubmitted_at,
        ];
    }
}
