<?php

namespace App\Services\Campaign;

use App\Enums\CampaignPaymentStatus;
use App\Enums\CampaignReviewStatus;
use App\Enums\CourseLifecycleState;
use App\Models\Advert;
use App\Models\Course;

final class GuestCampaignEligibility
{
    public static function courseAcceptsAds(?Course $course): bool
    {
        return $course !== null
            && ! in_array($course->lifecycleState(), [CourseLifecycleState::Draft, CourseLifecycleState::Finalized, CourseLifecycleState::Archived], true)
            && ($course->academy === null || $course->academy->archived_at === null);
    }

    public static function resubmitBlockedReason(Advert $a, ?Course $course): ?string
    {
        return match (true) {
            $a->review_status !== CampaignReviewStatus::REJECTED => 'not_rejected',
            ! in_array($a->payment_status, [CampaignPaymentStatus::PENDING_SLIP, CampaignPaymentStatus::PAID], true) => 'payment_unavailable',
            ! self::courseAcceptsAds($course) => 'course_unavailable',
            $a->payment_status === CampaignPaymentStatus::PAID && $a->remaining_views <= 0 => 'no_remaining_views',
            default => null,
        };
    }
}
