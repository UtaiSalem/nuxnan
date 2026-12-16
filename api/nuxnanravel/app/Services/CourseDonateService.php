<?php

namespace App\Services;

use App\Models\Course;
use App\Models\CourseDonate;
use App\Models\User;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class CourseDonateService
{
    public function __construct(
        protected PointLedgerService $ledger,
        protected CoursePointAccountService $accounts,
    ) {}

    public function createPointDonation(User $donor, Course $course, int $pointsAmount, array $meta, ?string $key): CourseDonate
    {
        if (! $course->donationEnabled()) {
            throw new DomainException('Donations disabled for this course');
        }
        if ($pointsAmount < 1) {
            throw new DomainException('Donation must be at least 1 point.');
        }

        return DB::transaction(function () use ($donor, $course, $pointsAmount, $meta, $key) {
            $donor = User::whereKey($donor->id)->lockForUpdate()->firstOrFail();
            if ($key !== null && ($old = CourseDonate::where('idempotency_key', $key)->lockForUpdate()->first())) {
                DonationReplay::assertMatches($old, $donor, $course->id, 'point', $pointsAmount, $meta);

                return $old;
            }
            if ($donor->pp < $pointsAmount) {
                throw new DomainException('Insufficient points for this donation.');
            }
            $result = $this->ledger->donatePoints($donor, 'course', $course->id, $pointsAmount, 'course_donation', $key, ['reason' => 'course_donation'] + $meta);

            $donation = CourseDonate::create(['course_id' => $course->id, 'donor_id' => $donor->id, 'donor_display_name' => $meta['donor_display_name'] ?? null, 'donation_type' => CourseDonate::TYPE_POINT, 'points_amount' => $pointsAmount, 'remaining_points' => $pointsAmount, 'status' => CourseDonate::STATUS_COMPLETED, 'purpose' => $meta['purpose'] ?? null, 'anonymous' => $meta['anonymous'] ?? false, 'course_point_transaction_id' => $result['destination_transaction_id'], 'metadata' => $meta, 'idempotency_key' => $key]);
            $this->accounts->reserveForClaims($course->id, $pointsAmount, $donor->id, ['donation_id' => $donation->id]);

            return $donation->fresh();
        });
    }

    public function createCashDonation(?User $donor, Course $course, float $amount, array $meta, ?string $key, ?UploadedFile $slip): CourseDonate
    {
        if (! $course->donationEnabled()) {
            throw new DomainException('Donations disabled for this course');
        }
        if ($amount < 1) {
            throw new DomainException('Cash donation must be at least 1.');
        }

        // $meta comes from the request's validated data, which includes the raw
        // `slip` UploadedFile. Drop it so the JSON `metadata` column can encode.
        $meta = Arr::except($meta, ['slip']);
        if ($slip && $key !== null) {
            $meta['slip_sha256'] = hash_file('sha256', $slip->getRealPath());
        }

        return DB::transaction(function () use ($donor, $course, $amount, $meta, $key, $slip) {
            if ($key !== null && ($old = CourseDonate::where('idempotency_key', $key)->lockForUpdate()->first())) {
                DonationReplay::assertMatches($old, $donor, $course->id, 'cash', $amount, $meta);

                return $old;
            }
            $path = $slip?->store('private/course-donation-slips/'.now()->format('Y/m'));

            return CourseDonate::create(['course_id' => $course->id, 'donor_id' => $donor?->id, 'donor_display_name' => $meta['donor_display_name'] ?? null, 'donation_type' => CourseDonate::TYPE_CASH, 'cash_amount' => $amount, 'currency' => $meta['currency'] ?? 'THB', 'status' => CourseDonate::STATUS_PENDING, 'purpose' => $meta['purpose'] ?? null, 'anonymous' => $meta['anonymous'] ?? false, 'slip_path' => $path, 'payment_method' => $meta['payment_method'], 'payment_reference' => $meta['payment_reference'] ?? null, 'metadata' => $meta, 'idempotency_key' => $key]);
        });
    }

    public function approve(CourseDonate $donation, User $admin, ?string $note): CourseDonate
    {
        if ($donation->donation_type !== CourseDonate::TYPE_CASH || $donation->status !== CourseDonate::STATUS_PENDING) {
            throw new DomainException('Only pending cash donations can be approved.');
        }
        if ($admin->id === $donation->course->user_id) {
            throw new DomainException('Course owners cannot approve donations to their own course.');
        }

        return DB::transaction(function () use ($donation, $admin, $note) {
            $d = CourseDonate::whereKey($donation->id)->lockForUpdate()->firstOrFail();
            if ($d->status !== CourseDonate::STATUS_PENDING) {
                throw new DomainException('Donation is no longer pending.');
            }             $tx = $this->ledger->creditCoursePoints($d->course_id, $d->donor_id, (int) round($d->cash_amount * config('economy.donation_pp_per_baht')), null, ['source' => 'donation_cash', 'note' => $note]);
            $d->update(['status' => CourseDonate::STATUS_COMPLETED, 'course_point_transaction_id' => $tx->id, 'approved_by' => $admin->id, 'reviewed_at' => now(), 'version' => $d->version + 1]);

            return $d->fresh();
        });
    }

    public function reject(CourseDonate $donation, User $admin, string $reason): CourseDonate
    {
        if ($donation->donation_type !== CourseDonate::TYPE_CASH || $donation->status !== CourseDonate::STATUS_PENDING) {
            throw new DomainException('Only pending cash donations can be rejected.');
        }

        return DB::transaction(function () use ($donation, $admin, $reason) {
            $d = CourseDonate::whereKey($donation->id)->lockForUpdate()->firstOrFail();
            if ($d->status !== CourseDonate::STATUS_PENDING) {
                throw new DomainException('Donation is no longer pending.');
            }$d->update(['status' => CourseDonate::STATUS_REJECTED, 'rejection_reason' => $reason, 'approved_by' => $admin->id, 'reviewed_at' => now(), 'version' => $d->version + 1]);

            return $d->fresh();
        });
    }
}
