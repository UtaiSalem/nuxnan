<?php

namespace App\Services\Social;

use App\Models\Friendship;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

class FriendRequestService
{
    public function send(User $actor, User $other): ?Friendship
    {
        try {
            [$friendship, $unblocked] = DB::transaction(function () use ($actor, $other) {
                $rows = $this->lockPair($actor, $other);

                if ($actor->is($other) || $rows->contains(fn ($row) => ($row->status === 'blocked' && (int) $row->sender_id === (int) $other->id)
                    || ! in_array($row->status, ['blocked', 'denied'], true)
                )) {
                    return [null, false];
                }

                $blocked = $rows->where('status', 'blocked');
                $unblocked = $blocked->isNotEmpty();
                if ($unblocked) {
                    Friendship::whereKey($blocked->modelKeys())->delete();
                }

                $denied = $rows->where('status', 'denied');
                $friendship = $denied->last() ?? new Friendship;
                if ($denied->count() > 1) {
                    Friendship::whereKey($denied->modelKeys())->where('id', '!=', $friendship->id)->delete();
                }

                $now = now();
                $friendship->forceFill([
                    'sender_type' => $actor->getMorphClass(),
                    'sender_id' => $actor->id,
                    'recipient_type' => $other->getMorphClass(),
                    'recipient_id' => $other->id,
                    'status' => 'pending',
                    'action_user_id' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->save();

                return [$friendship, $unblocked];
            }, 3);
        } catch (UniqueConstraintViolationException) {
            return null;
        }

        if ($unblocked) {
            Event::dispatch('acq.friendships.unblocked', [$actor, $other]);
        }
        if ($friendship) {
            Event::dispatch('acq.friendships.sent', [$actor, $other]);
        }

        return $friendship;
    }

    public function accept(User $actor, User $other): bool
    {
        [$changed, $accepted] = DB::transaction(function () use ($actor, $other) {
            $rows = $this->lockPair($actor, $other);
            $incoming = $rows->where('recipient_id', $actor->id)->where('sender_id', $other->id);
            $changed = Friendship::whereKey($incoming->where('status', 'pending')->modelKeys())
                ->update(['status' => 'accepted', 'updated_at' => now()]);

            return [$changed, $changed > 0 || $rows->contains('status', 'accepted')];
        }, 3);

        if ($changed > 0) {
            Event::dispatch('acq.friendships.accepted', [$actor, $other]);
        }

        return $accepted;
    }

    public function deny(User $actor, User $other): bool
    {
        [$changed, $denied] = DB::transaction(function () use ($actor, $other) {
            $rows = $this->lockPair($actor, $other);
            $incoming = $rows->where('recipient_id', $actor->id)->where('sender_id', $other->id);
            $changed = Friendship::whereKey($incoming->where('status', 'pending')->modelKeys())
                ->update(['status' => 'denied', 'updated_at' => now()]);

            return [$changed, $changed > 0 || ($incoming->contains('status', 'denied')
                && ! $rows->contains(fn ($row) => in_array($row->status, ['pending', 'accepted'], true)))];
        }, 3);

        if ($changed > 0) {
            Event::dispatch('acq.friendships.denied', [$actor, $other]);
        }

        return $denied;
    }

    public function remove(User $actor, User $other): int
    {
        $deleted = DB::transaction(function () use ($actor, $other) {
            $rows = $this->lockPair($actor, $other);
            $removable = $rows->reject(fn ($row) => $row->status === 'blocked' && (int) $row->sender_id === (int) $other->id
            );

            return Friendship::whereKey($removable->modelKeys())->delete();
        }, 3);

        if ($deleted > 0) {
            Event::dispatch('acq.friendships.cancelled', [$actor, $other]);
        }

        return $deleted;
    }

    private function lockPair(User $actor, User $other): Collection
    {
        User::withTrashed()->whereKey([$actor->id, $other->id])->orderBy('id')->lockForUpdate()->get(['id']);

        return Friendship::query()->where(function ($query) use ($actor, $other) {
            $query->where([
                'sender_type' => $actor->getMorphClass(),
                'sender_id' => $actor->id,
                'recipient_type' => $other->getMorphClass(),
                'recipient_id' => $other->id,
            ])->orWhere(function ($query) use ($actor, $other) {
                $query->where([
                    'sender_type' => $other->getMorphClass(),
                    'sender_id' => $other->id,
                    'recipient_type' => $actor->getMorphClass(),
                    'recipient_id' => $actor->id,
                ]);
            });
        })->orderBy('id')->lockForUpdate()->get();
    }
}
