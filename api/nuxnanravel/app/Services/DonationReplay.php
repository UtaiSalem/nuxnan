<?php

namespace App\Services;

use App\Models\AcademyDonate;
use App\Models\CourseDonate;
use App\Models\User;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class DonationReplay
{
    public static function assertWalletMatches(CourseDonate|AcademyDonate $old, User $donor, int $targetId, string $amount, array $metadata): void
    {
        $oldTarget = $old instanceof CourseDonate ? $old->course_id : $old->academy_id;
        $original = $old->metadata ?? [];
        ksort($original);
        ksort($metadata);

        if ($old->donor_id !== $donor->id || (int) $oldTarget !== $targetId
            || $old->donation_type !== 'point' || $old->payment_method !== 'wallet'
            || bccomp((string) $old->cash_amount, $amount, 2) !== 0 || $original !== $metadata) {
            throw new ConflictHttpException('Idempotency key already used for a different donation.');
        }
    }

    public static function assertMatches(CourseDonate|AcademyDonate $old, ?User $donor, int $targetId, string $type, float $amount, array $metadata): void
    {
        $oldTarget = $old instanceof CourseDonate ? $old->course_id : $old->academy_id;
        $oldAmount = $type === 'point' ? $old->points_amount : $old->cash_amount;
        $original = $old->metadata ?? [];
        ksort($original);
        ksort($metadata);

        if ($old->donor_id !== $donor?->id || (int) $oldTarget !== $targetId
            || $old->payment_method === 'wallet' || $old->donation_type !== $type || (float) $oldAmount !== $amount
            || $original !== $metadata || (! $donor && empty($metadata['slip_sha256']))) {
            throw new ConflictHttpException('Idempotency key already used for a different donation.');
        }
    }
}
