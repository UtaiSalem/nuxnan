<?php

namespace App\Models;

use App\Services\Feed\FeedAudience;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

class AcademyPost extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $appends = ['academy_post_url'];

    protected $casts = [
        'target_audience' => 'array',
        'embed_data' => 'array',
        'hashtags' => 'array',
        'is_pinned' => 'boolean',
        'scope_id' => 'integer',
    ];

    public function scopeInNewsfeedOf($query, User $viewer, ?FeedAudience $audience = null)
    {
        $audience ??= FeedAudience::for($viewer);

        return $query
            ->whereIn('academy_posts.academy_id', $audience->academyIds)
            ->where('academy_posts.scope_type', 'academy')
            ->where('academy_posts.status', '1')
            ->whereExists(function ($sub) {
                $sub->selectRaw('1')
                    ->from('academies')
                    ->whereColumn('academies.id', 'academy_posts.academy_id')
                    ->whereNull('academies.archived_at');
            })
            ->where(function ($q) use ($audience) {
                $q->whereNull('academy_posts.posted_as_group_id')
                    ->orWhereNotIn('academy_posts.posted_as_group_id', function ($sub) use ($audience) {
                        $sub->select('academy_group_id')
                            ->from('user_muted_groups')
                            ->where('user_id', $audience->viewerId);
                    });
            });
    }

    public function academy()
    {
        return $this->belongsTo(Academy::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function postedAsGroup(): BelongsTo
    {
        return $this->belongsTo(AcademyGroup::class, 'posted_as_group_id');
    }

    public function activity(): MorphOne
    {
        return $this->morphOne(Activity::class, 'activityable');
    }

    public function likedPost(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'academy_post_likes', 'academy_post_id', 'user_id');
    }

    /**
     * The disliked that belong to the Post
     */
    public function dislikedPost(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'academy_post_dislikes', 'academy_post_id', 'user_id');
    }

    public function images()
    {
        return $this->hasMany(AcademyPostImage::class);
    }

    public function getAcademyPostUrlAttribute()
    {
        return route('academy_post.show', ['academy' => $this->academy, 'post' => $this]);
    }

    /**
     * Get all of the comments for the AcademyPost
     */
    public function comments(): HasMany
    {
        return $this->hasMany(AcademyPostComment::class);
    }

    public function getComments()
    {
        if ($this->relationLoaded('comments')) {
            return $this->getRelation('comments')->sortByDesc('created_at')->take(3)->values();
        }

        // return $this->postComments()->latest()->paginate(3);
        return $this->comments()->latest()->limit(3)->get();
    }
}
