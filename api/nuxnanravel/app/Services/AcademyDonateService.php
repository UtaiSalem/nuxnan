<?php

namespace App\Services;

use App\Exceptions\AccountEconomyRestrictedException;
use App\Models\Academy;
use App\Models\AcademyDonate;
use App\Models\User;
use DomainException;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AcademyDonateService
{
    public function __construct(protected PointLedgerService $ledger, protected AcademyPointAccountService $academyPoints, protected DatabaseManager $database, protected WalletService $wallet) {}

    public function createPointDonation(User $donor, Academy $academy, int $pointsAmount, array $meta, ?string $idempotencyKey): AcademyDonate
    {
        $this->guardEnabled($academy);
        if ($pointsAmount < 1) {
            throw new DomainException('Donation must be at least 1 point.');
        }

        return $this->database->transaction(function () use ($donor, $academy, $pointsAmount, $meta, $idempotencyKey) {
            $donor = User::whereKey($donor->id)->lockForUpdate()->firstOrFail();
            if ($idempotencyKey !== null && ($old = AcademyDonate::where('idempotency_key', $idempotencyKey)->lockForUpdate()->first())) {
                DonationReplay::assertMatches($old, $donor, $academy->id, 'point', $pointsAmount, $meta);

                return $old;
            }
            if ($donor->pp < $pointsAmount) {
                throw new DomainException('Insufficient points for this donation.');
            }
            $result = $this->ledger->donatePoints($donor, 'academy', $academy->id, $pointsAmount, 'academy_donation', $idempotencyKey, $meta);
            $donation = AcademyDonate::create(['academy_id' => $academy->id, 'donor_id' => $donor->id, 'donor_display_name' => $meta['donor_display_name'] ?? null, 'donation_type' => AcademyDonate::TYPE_POINT, 'points_amount' => $pointsAmount, 'remaining_points' => $pointsAmount, 'status' => AcademyDonate::STATUS_COMPLETED, 'purpose' => $meta['purpose'] ?? null, 'anonymous' => $meta['anonymous'] ?? false, 'metadata' => $meta, 'idempotency_key' => $idempotencyKey]);
            $donation->update(['academy_point_transaction_id' => $result['destination_transaction_id']]);
            $this->academyPoints->reserveForClaims($academy->id, $pointsAmount, $donor->id, ['donation_id' => $donation->id]);

            return $donation->fresh();
        }, 3);
    }

    public function createWalletDonation(User $donor, Academy $academy, string $amount, array $meta, string $key): AcademyDonate
    {
        $amount = bcround($amount, 2);
        $meta = Arr::except($meta, ['amount', 'idempotency_key']);

        for ($attempt = 0; $attempt < 2; $attempt++) {
            try {
                return $this->database->transaction(function () use ($donor, $academy, $amount, $meta, $key) {
                    $donor = User::whereKey($donor->id)->lockForUpdate()->firstOrFail();
                    // A locking read of a missing key takes a gap lock and can deadlock other donors.
                    if ($old = AcademyDonate::where('idempotency_key', $key)->first()) {
                        DonationReplay::assertWalletMatches($old, $donor, $academy->id, $amount, $meta);

                        return $old;
                    }
                    if (! $academy->donationEnabled()) {
                        throw ValidationException::withMessages(['amount' => 'โรงเรียนนี้ยังไม่เปิดรับการสนับสนุน']);
                    }
                    if (bccomp($amount, '1', 2) < 0) {
                        throw ValidationException::withMessages(['amount' => 'จำนวนเงินขั้นต่ำ 1 บาท']);
                    }
                    if ($donor->isWalletFrozen() || $donor->walletFrozen()) {
                        throw AccountEconomyRestrictedException::wallet();
                    }
                    $points = (int) bcround(bcmul($amount, (string) config('economy.donation_pp_per_baht'), 4), 0);
                    if ($points < 1) {
                        throw new DomainException('Donation must credit at least 1 point.');
                    }
                    // Use a donation-specific target key to avoid collisions with purchase metadata.
                    $walletTx = $this->wallet->deductForPurchase($donor, $amount, 'academy_donation', 'สนับสนุนโรงเรียน: '.Str::limit($academy->name, 200), ['donated_academy_id' => $academy->id, 'academy_donate_key' => $key]);
                    if ($walletTx === null) {
                        throw ValidationException::withMessages(['amount' => 'ยอดเงินใน Wallet ไม่เพียงพอ']);
                    }
                    $tx = $this->academyPoints->creditFromCashDonation($academy->id, $donor->id, $points, null, ['source' => 'donation_wallet', 'wallet_transaction_id' => $walletTx->id]);
                    $donation = AcademyDonate::create([
                        'academy_id' => $academy->id,
                        'donor_id' => $donor->id,
                        'donor_display_name' => $meta['donor_display_name'] ?? null,
                        'donation_type' => AcademyDonate::TYPE_POINT,
                        'cash_amount' => $amount,
                        'currency' => 'THB',
                        'payment_method' => 'wallet',
                        'points_amount' => $points,
                        'remaining_points' => $points,
                        'status' => AcademyDonate::STATUS_COMPLETED,
                        'purpose' => $meta['purpose'] ?? null,
                        'anonymous' => $meta['anonymous'] ?? false,
                        'academy_point_transaction_id' => $tx->id,
                        'metadata' => $meta,
                        'idempotency_key' => $key,
                    ]);
                    $this->academyPoints->reserveForClaims($academy->id, $points, $donor->id, ['donation_id' => $donation->id]);

                    return $donation->fresh();
                }, 3);
            } catch (UniqueConstraintViolationException $e) {
                $old = AcademyDonate::where('idempotency_key', $key)->first();
                if (! $old) {
                    if ($attempt === 0) {
                        continue;
                    }

                    throw $e;
                }
                DonationReplay::assertWalletMatches($old, $donor, $academy->id, $amount, $meta);

                return $old;
            }
        }
    }

    public function createCashDonation(?User $donor, Academy $academy, float $cash, array $meta, ?string $idempotencyKey, ?UploadedFile $slip): AcademyDonate
    {
        $this->guardEnabled($academy);
        if ($cash < 1) {
            throw new DomainException('Cash donation must be at least 1.');
        }

        // $meta comes from the request's validated data, which includes the raw
        // `slip` UploadedFile. Drop it so the JSON `metadata` column can encode.
        $meta = Arr::except($meta, ['slip']);
        if ($slip && $idempotencyKey !== null) {
            $meta['slip_sha256'] = hash_file('sha256', $slip->getRealPath());
        }

        return $this->database->transaction(function () use ($donor, $academy, $cash, $meta, $idempotencyKey, $slip) {
            if ($idempotencyKey !== null && ($old = AcademyDonate::where('idempotency_key', $idempotencyKey)->lockForUpdate()->first())) {
                DonationReplay::assertMatches($old, $donor, $academy->id, 'cash', $cash, $meta);

                return $old;
            }

            return AcademyDonate::create(['academy_id' => $academy->id, 'donor_id' => $donor?->id, 'donor_display_name' => $meta['donor_display_name'] ?? null, 'donation_type' => AcademyDonate::TYPE_CASH, 'cash_amount' => $cash, 'currency' => $meta['currency'] ?? 'THB', 'status' => AcademyDonate::STATUS_PENDING, 'purpose' => $meta['purpose'] ?? null, 'anonymous' => $meta['anonymous'] ?? false, 'slip_path' => $slip?->store('private/academy-donation-slips/'.now()->format('Y/m')), 'payment_method' => $meta['payment_method'] ?? null, 'payment_reference' => $meta['payment_reference'] ?? null, 'metadata' => $meta, 'idempotency_key' => $idempotencyKey]);
        }, 3);
    }

    public function approve(AcademyDonate $donation, User $admin, ?string $note): AcademyDonate
    {
        if ($donation->donation_type !== 'cash' || $donation->status !== 'pending') {
            throw new DomainException('Only pending cash donations can be approved.');
        } $this->guardOwner($admin, $donation->academy);

        return $this->database->transaction(function () use ($donation, $admin, $note) {
            $d = AcademyDonate::whereKey($donation->id)->lockForUpdate()->firstOrFail();
            if ($d->status !== 'pending') {
                throw new DomainException('Donation is no longer pending.');
            }             $tx = $this->academyPoints->creditFromCashDonation($d->academy_id, $d->donor_id, (int) round($d->cash_amount * config('economy.donation_pp_per_baht')), null, ['note' => $note, 'related_academy_donate_id' => $d->id]);
            $d->update(['status' => 'completed', 'academy_point_transaction_id' => $tx->id, 'approved_by' => $admin->id, 'reviewed_at' => now(), 'version' => $d->version + 1]);

            return $d->fresh();
        });
    }

    public function reject(AcademyDonate $donation, User $admin, string $reason): AcademyDonate
    {
        if ($donation->donation_type !== 'cash' || $donation->status !== 'pending') {
            throw new DomainException('Only pending cash donations can be rejected.');
        }

        return $this->database->transaction(function () use ($donation, $admin, $reason) {
            $d = AcademyDonate::whereKey($donation->id)->lockForUpdate()->firstOrFail();
            if ($d->status !== 'pending') {
                throw new DomainException('Donation is no longer pending.');
            } $d->update(['status' => 'rejected', 'rejection_reason' => $reason, 'approved_by' => $admin->id, 'reviewed_at' => now(), 'version' => $d->version + 1]);

            return $d->fresh();
        });
    }

    protected function guardEnabled(Academy $academy): void
    {
        if (! $academy->donationEnabled()) {
            throw new DomainException('Donations disabled for this academy.');
        }
    }

    protected function guardOwner(User $user, Academy $academy): void
    {
        if ($user->id === $academy->user_id) {
            throw new DomainException('Academy owners cannot approve donations for their own academy.');
        }
    }
}
