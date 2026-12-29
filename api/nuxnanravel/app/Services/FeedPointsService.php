<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class FeedPointsService
{
    public function __construct(private PointsService $points) {}

    /**
     * Charge and perform domain writes atomically; failed spends never run work.
     *
     * $allowSuspended is for endpoints that have always accepted suspended accounts.
     */
    public function charge(User $payer, int $amount, string $sourceType, ?int $sourceId, string $description, array $credits, callable $work, bool $allowSuspended = false): array
    {
        return DB::transaction(function () use ($payer, $amount, $sourceType, $sourceId, $description, $credits, $work, $allowSuspended) {
            $recipients = array_map(fn (array $credit) => $credit['user'] ?? $credit[0] ?? null, $credits);
            $locked = $this->lockUsers($payer, ...$recipients)->find($payer->id) ?? User::findOrFail($payer->id);
            if (! $this->points->spend($locked, $amount, $sourceType, $sourceId, $description, allowSuspended: $allowSuspended)) {
                return ['ok' => false, 'current_pp' => (int) $locked->pp];
            }

            $data = $work();

            foreach ($credits as $credit) {
                $recipient = $credit['user'] ?? $credit[0] ?? null;
                $creditAmount = $credit['amount'] ?? $credit[1] ?? 0;
                $creditSource = $credit['sourceType'] ?? $credit[2] ?? 'feed_platform_fee';
                if (! $recipient || $creditAmount <= 0) {
                    continue;
                }

                // Reload even when payer and multiple recipients are the same user.
                $recipient = User::whereKey($recipient->id)->lockForUpdate()->firstOrFail();
                $this->points->earn($recipient, $creditAmount, $creditSource, $sourceId, $credit['description'] ?? $description, allowSuspended: $allowSuspended);
            }

            return array_merge($data, ['ok' => true, 'user_pp' => (int) $locked->fresh()->pp]);
        });
    }

    public function fineIfAffordable(User $user, int $amount, string $sourceType, ?int $sourceId, string $description, bool $allowSuspended = false): int
    {
        return DB::transaction(function () use ($user, $amount, $sourceType, $sourceId, $description, $allowSuspended) {
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($amount <= 0 || $locked->pp < $amount) {
                return 0;
            }

            return $this->points->spend($locked, $amount, $sourceType, $sourceId, $description, allowSuspended: $allowSuspended) ? $amount : 0;
        });
    }

    /**
     * Lock every account a charge touches, always in id order, so two members
     * reacting to each other at the same moment cannot deadlock.
     *
     * @return Collection<int, User>
     */
    public function lockUsers(?User ...$users): Collection
    {
        $ids = collect($users)->filter()->pluck('id')->unique()->values();

        return User::whereKey($ids)->orderBy('id')->lockForUpdate()->get();
    }
}
