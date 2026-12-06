<?php

namespace App\Models;

use App\Services\Feed\FeedAudience;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Share extends Model
{
    use HasFactory;

    public function scopeInNewsfeedOf($query, User $viewer, ?FeedAudience $audience = null)
    {
        $audience ??= FeedAudience::for($viewer);

        return $query->where(function ($q) use ($audience) {
            $q->where('shares.user_id', $audience->viewerId)
                ->orWhere(fn ($friends) => $friends->whereIn('shares.privacy', ['friends', 'public'])->whereIn('shares.user_id', $audience->friendIds))
                ->orWhere(fn ($members) => $members->where('shares.privacy', 'public')->whereIn('shares.user_id', $audience->coMemberIdsQuery()));
        })->whereHasMorph('shareable', [Post::class, CoursePost::class], function ($q, $type) use ($viewer, $audience) {
            $q->visibleTo($viewer, $audience);

            if ($audience->blockedIds !== []) {
                $q->whereNotIn($q->qualifyColumn('user_id'), $audience->blockedIds);
            }

            if ($type === Post::class) {
                $q->where(fn ($w) => $w->where('posts.is_published', 1)->orWhere('posts.user_id', $audience->viewerId));
            }
        });
    }

    protected $guarded = [];

    protected $appends = ['share_url'];

    /**
     * Get the user that created the share
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the shared item (Post, CoursePost, etc.)
     */
    public function shareable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Get the activity for this share
     */
    public function activity(): MorphOne
    {
        return $this->morphOne(Activity::class, 'activityable');
    }

    /**
     * Users who liked this share
     */
    public function likedShare(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'share_likes', 'share_id', 'user_id')->withTimestamps();
    }

    /**
     * Users who disliked this share
     */
    public function dislikedShare(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'share_dislikes', 'share_id', 'user_id')->withTimestamps();
    }

    /**
     * Comments on this share
     */
    public function shareComments(): HasMany
    {
        return $this->hasMany(ShareComment::class);
    }

    /**
     * Get 3 latest comments for pre-loading
     */
    public function getComments()
    {
        // ใช้ relation ที่ feed preload มาแล้ว (limit 3/โพสต์) เลี่ยง query ซ้ำต่อโพสต์
        if ($this->relationLoaded('shareComments')) {
            return $this->shareComments->sortByDesc('created_at')->take(3)->values();
        }

        return $this->shareComments()->latest()->limit(3)->get();
    }

    /**
     * Get the share URL
     */
    public function getShareUrlAttribute(): string
    {
        return route('shares.show', $this->id);
    }

    /**
     * Check if authenticated user liked this share
     */
    public function isLikedByAuth(): bool
    {
        if (! auth()->check()) {
            return false;
        }

        return $this->likedShare()->where('user_id', auth()->id())->exists();
    }

    /**
     * Check if authenticated user disliked this share
     */
    public function isDislikedByAuth(): bool
    {
        if (! auth()->check()) {
            return false;
        }

        return $this->dislikedShare()->where('user_id', auth()->id())->exists();
    }

    /**
     * Increment likes count
     */
    public function incrementLikes(): void
    {
        $this->increment('likes');
    }

    /**
     * Decrement likes count
     */
    public function decrementLikes(): void
    {
        $this->decrement('likes');
    }

    /**
     * Increment dislikes count
     */
    public function incrementDislikes(): void
    {
        $this->increment('dislikes');
    }

    /**
     * Decrement dislikes count
     */
    public function decrementDislikes(): void
    {
        $this->decrement('dislikes');
    }

    /**
     * Increment comments count
     */
    public function incrementComments(): void
    {
        $this->increment('comments');
    }

    /**
     * Decrement comments count
     */
    public function decrementComments(): void
    {
        $this->decrement('comments');
    }

    /**
     * Increment views count
     */
    public function incrementViews(): void
    {
        $this->increment('views');
    }
}
