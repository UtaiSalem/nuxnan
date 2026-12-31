<?php

namespace App\Models;

use App\Http\Resources\UserResource;
use App\Services\Feed\FeedAudience;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Notifications\Notifiable;

class Post extends Model
{
    use HasFactory;
    use Notifiable;
    // use HasUlids;

    /**
     * Boot the model and register event listeners
     */
    protected static function booted(): void
    {
        // Sync privacy_settings to activities when updated
        static::updated(function (Post $post) {
            if ($post->isDirty('privacy_settings')) {
                Activity::where('activityable_type', Post::class)
                    ->where('activityable_id', $post->id)
                    ->update(['privacy_settings' => $post->privacy_settings]);
            }
        });

        // Set privacy_settings on activity when created
        static::created(function (Post $post) {
            // Activity is created separately, but we ensure sync if needed
            if ($post->activity) {
                $post->activity->update(['privacy_settings' => $post->privacy_settings]);
            }
        });
    }

    protected $fillable = [
        'user_id',
        'content',
        'status',
        'meta',
        'post_type', // added
        'price', // added for Marketplace

        // Privacy (ตัดหายก่อนหน้านี้ = ต้นเหตุ 500 ตอน insert activities)
        'privacy_settings',

        // Content metadata
        'hashtags',
        'location',

        // Feeling / activity
        'feeling',
        'feeling_icon',
        'activity_type',
        'activity_text',

        // Background / theme (โพสต์แบบข้อความมีพื้นหลัง)
        'background_color',
        'background_gradient',
        'background_image',
        'text_color',
        'font_size',

        // Scheduling
        'scheduled_at',
        'is_scheduled',
        'is_published',

        // Options
        'is_pinned',
        'comments_disabled',

        // Edit tracking
        'is_edited',
        'edited_at',

        // Poll reference
        'poll_id',
    ];

    // protected $guarded = [];

    protected $appends = ['post_url'];

    protected $casts = [
        'hashtags' => 'array',
        'tags' => 'array',
        'meta' => 'array',
        'link_preview' => 'array',
        'scheduled_at' => 'datetime',
        'edited_at' => 'datetime',
        'live_location_expires_at' => 'datetime',
        'is_scheduled' => 'boolean',
        'is_published' => 'boolean',
        'is_pinned' => 'boolean',
        'comments_disabled' => 'boolean',
        'is_edited' => 'boolean',
        'is_live_location' => 'boolean',
        'privacy_settings' => 'integer',
        'poll_id' => 'integer',
    ];

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class);
        // return new UserResource($this->user);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // public function activities(): MorphMany
    // {
    //     return $this->morphMany(Activity::class, 'activityable');
    // }
    // morphOne relationship
    public function activity(): MorphOne
    {
        return $this->morphOne(Activity::class, 'activityable');
    }

    public function likedPost(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'liked_posts', 'post_id', 'user_id');
    }

    /**
     * The disliked that belong to the Post
     */
    public function dislikedPost(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'disliked_posts', 'post_id', 'user_id');
    }

    public function postImages(): HasMany
    {
        return $this->hasMany(PostImage::class);
    }

    /**
     * Get shares of this post
     */
    public function postShares(): MorphMany
    {
        return $this->morphMany(Share::class, 'shareable');
    }

    public function getPostUrlAttribute(): string
    {
        return route('posts.show', $this->id);
    }

    /**
     * Get all of the comments for the Post (excluding replies)
     */
    public function postComments(): HasMany
    {
        return $this->hasMany(PostComment::class)->whereNull('parent_post_comment_id');
    }

    /**
     * Get all comments including replies
     */
    public function allPostComments(): HasMany
    {
        return $this->hasMany(PostComment::class);
    }

    /**
     * Get the location for the post.
     */
    public function postLocation(): HasOne
    {
        return $this->hasOne(PostLocation::class);
    }

    /**
     * Get all mentions in this post.
     */
    public function postMentions(): HasMany
    {
        return $this->hasMany(PostMention::class);
    }

    /**
     * Get all tagged users in this post.
     */
    public function postTaggedUsers(): HasMany
    {
        return $this->hasMany(PostTaggedUser::class);
    }

    /**
     * Get mentioned users through mentions.
     */
    public function mentionedUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'post_mentions', 'post_id', 'user_id')
            ->withTimestamps();
    }

    /**
     * Get tagged users through tags.
     */
    public function taggedUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'post_tagged_users', 'post_id', 'user_id')
            ->withPivot('is_approved', 'is_notified')
            ->withTimestamps();
    }

    /**
     * Get the link preview for the post.
     */
    public function postLinkPreview(): HasOne
    {
        return $this->hasOne(PostLinkPreview::class);
    }

    /**
     * Get the poll associated with the post.
     */
    public function poll(): BelongsTo
    {
        return $this->belongsTo(Poll::class);
    }

    /**
     * โพสต์ที่เผยแพร่แล้วจริง ณ เวลานี้ — นิยามเดียวที่ทุกที่ต้องใช้ร่วมกัน (คู่กับ isPublishedNow())
     *
     * ตั้งเวลาไว้แล้วยังไม่ถึงกำหนด = ยังไม่เผยแพร่ แม้ is_published จะเป็นจริงก็ตาม
     * is_scheduled ว่าง (NULL) นับเป็น "ไม่ได้ตั้งเวลา" — MySQL เป็น NOT NULL แต่แถวที่ insert ตรงอาจว่างได้
     */
    public function scopePublished($query)
    {
        return $query->where('posts.is_published', true)
            ->where(function ($q) {
                $q->where('posts.is_scheduled', false)
                    ->orWhereNull('posts.is_scheduled')
                    ->orWhere('posts.scheduled_at', '<=', now());
            });
    }

    /**
     * Scope for scheduled posts.
     */
    public function scopeScheduled($query)
    {
        return $query->where('is_scheduled', true)
            ->where('scheduled_at', '>', now());
    }

    /**
     * Scope for pinned posts.
     */
    public function scopePinned($query)
    {
        return $query->where('is_pinned', true);
    }

    /**
     * Scope posts by privacy level.
     * 1 = Only Me, 2 = Friends, 3 = Public
     */
    public function scopeByPrivacy($query, int $privacyLevel)
    {
        return $query->where('privacy_settings', '>=', $privacyLevel);
    }

    /**
     * Scope posts visible to a specific user.
     *
     * โพสต์ของ **คนอื่น** ต้องเผยแพร่แล้วเท่านั้น — ฉบับร่าง (`is_published` เท็จ)
     * กับโพสต์ตั้งเวลาที่ยังไม่ถึงกำหนด ห้ามหลุดออกนอกเด็ดขาด (เงื่อนไขเดียวกับ `scopePublished()`)
     * ส่วน **เจ้าของโพสต์** ยังเห็นของตัวเองทุกสถานะตามเดิม (หน้าโปรไฟล์/รูปภาพของตัวเองจึงไม่พัง)
     */
    public function scopeVisibleTo($query, ?User $viewer, ?FeedAudience $audience = null)
    {
        $friendIds = $viewer ? ($audience?->friendIds ?? $viewer->getFriendsQueryBuilder()->pluck('id')->all()) : [];

        return $query->where(function ($q) use ($viewer, $friendIds) {
            $q->where(function ($others) use ($friendIds) {
                $others->where(function ($reach) use ($friendIds) {
                    $reach->where('posts.privacy_settings', '3')
                        ->orWhere(fn ($friends) => $friends->where('posts.privacy_settings', '2')->whereIn('posts.user_id', $friendIds));
                })->published();
            });

            if ($viewer !== null) {
                $q->orWhere('posts.user_id', $viewer->id);
            }
        });
    }

    /**
     * โพสต์นี้เผยแพร่แล้วจริง ณ เวลานี้หรือยัง — เกณฑ์เดียวกับ `scopePublished()` / `scopeVisibleTo()`
     * ใช้ตอนเช็กโพสต์รายตัว (เช่น `GET /api/posts/{post}`) ที่ไม่ได้มาจาก query
     */
    public function isPublishedNow(): bool
    {
        if (! $this->is_published) {
            return false;
        }

        return ! $this->is_scheduled || $this->scheduled_at === null || $this->scheduled_at->lessThanOrEqualTo(now());
    }

    public function scopeInNewsfeedOf($query, User $viewer, ?FeedAudience $audience = null)
    {
        $audience ??= FeedAudience::for($viewer);

        return $query->where(function ($q) use ($audience) {
            $q->where('posts.user_id', $audience->viewerId)
                ->orWhere(function ($others) use ($audience) {
                    $others->where('posts.is_published', 1)
                        ->where(function ($authors) use ($audience) {
                            $authors->where(fn ($friends) => $friends->whereIn('posts.user_id', $audience->friendIds)->whereIn('posts.privacy_settings', ['2', '3']))
                                ->orWhere(fn ($members) => $members->where('posts.privacy_settings', '3')->whereIn('posts.user_id', $audience->coMemberIdsQuery()));
                        });
                });
        });
    }

    /**
     * Check if comments are allowed on this post.
     */
    public function canComment(): bool
    {
        return ! $this->comments_disabled;
    }

    /**
     * Check if the post has a location.
     */
    public function hasLocation(): bool
    {
        return $this->postLocation()->exists();
    }

    /**
     * Check if the post has a feeling/activity.
     */
    public function hasFeeling(): bool
    {
        return ! empty($this->feeling) || ! empty($this->activity_type);
    }

    /**
     * Check if the post has a custom background.
     */
    public function hasBackground(): bool
    {
        return ! empty($this->background_color) ||
               ! empty($this->background_gradient) ||
               ! empty($this->background_image);
    }

    /**
     * Check if the post has media (images).
     */
    public function hasMedia(): bool
    {
        return $this->postImages()->exists();
    }

    /**
     * Get formatted feeling/activity text.
     */
    public function getFeelingTextAttribute(): ?string
    {
        if ($this->feeling && $this->activity_type) {
            return "is {$this->activity_type} {$this->activity_text} — feeling {$this->feeling}";
        } elseif ($this->feeling) {
            return "is feeling {$this->feeling}";
        } elseif ($this->activity_type) {
            return "is {$this->activity_type} {$this->activity_text}";
        }

        return null;
    }

    public function getComments()
    {
        // ถ้า postComments ถูก eager-load มาแล้ว ใช้ของที่โหลด (เลี่ยง N+1 ในฟีด) — ไม่งั้น query 3 ล่าสุด
        if ($this->relationLoaded('postComments')) {
            return $this->postComments->sortByDesc('created_at')->take(3)->values();
        }

        // ดึงแค่ 3 ล่าสุด แต่ eager-load relation ของ 3 คอมเมนต์นั้นในตัว (1 คิวรีต่อโพสต์ ไม่ N+1 รายคอมเมนต์)
        $authId = auth()->id();

        return $this->postComments()->latest()->limit(3)
            ->with([
                // PostCommentResource ใช้ PublicUserResource — ไม่ต้องนับการ์ด (ดู ActivityController::feedUserCounts)
                'user',
                'postCommentImages',
                'likedPostComment' => fn ($q) => $q->where('user_id', $authId),
                'dislikedPostComment' => fn ($q) => $q->where('user_id', $authId),
            ])
            ->get();
    }

    public function likedByAuth(): bool
    {
        $like = $this->likedPost()->contains('user_id', auth()->user()->id)->first();

        return $like ? true : false;
    }
}
