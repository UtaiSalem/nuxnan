<?php

namespace App\Models;

// use Illuminate\Database\Eloquent\Concerns\HasUlids;
use App\Services\Feed\FeedAudience;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Activity extends Model
{
    use HasFactory;
    // use HasUlids;

    public function scopeForNewsfeed($query, User $viewer, ?FeedAudience $audience = null)
    {
        $audience ??= FeedAudience::for($viewer);

        $query->where(function ($q) use ($viewer, $audience) {
            $q->whereHasMorph('activityable', [Post::class], fn ($posts) => $posts->inNewsfeedOf($viewer, $audience))
                ->orWhereHasMorph('activityable', [CoursePost::class], fn ($posts) => $posts->visibleTo($viewer, $audience))
                ->orWhere(function ($donations) use ($audience) {
                    $donations->whereIn('activities.user_id', array_merge([$audience->viewerId], $audience->friendIds))
                        ->whereHasMorph('activityable', [Donate::class], fn ($donates) => $donates->where('donates.status', 1));
                })
                ->orWhereHasMorph('activityable', [Share::class], fn ($shares) => $shares->inNewsfeedOf($viewer, $audience))
                ->orWhereHasMorph('activityable', [AcademyPost::class], fn ($posts) => $posts->inNewsfeedOf($viewer, $audience));
        });

        if ($audience->blockedIds !== []) {
            $query->whereNotIn('activities.user_id', $audience->blockedIds);
        }

        return $query;
    }

    /**
     * โพสต์ที่นับเป็น posts_count บนการ์ดผู้ใช้ — User::scopeWithCardCounts() และ UserResource ใช้ร่วมกัน
     *
     * โพสต์ในกระดานวิชานับเฉพาะที่ผู้ชมเปิดอ่านได้ เหมือนรายการในหน้าโปรไฟล์ (ProfileAccess::visiblePosts)
     * โพสต์ทั่วไป: เจ้าตัวนับครบทุกสถานะ คนอื่นนับเฉพาะสาธารณะ [3] ที่เผยแพร่แล้ว
     * ไม่นับระดับเพื่อน [2] เพราะต้องเช็กความเป็นเพื่อนรายแถว = N+1 (ดู UserResourceQueryCountTest)
     */
    public function scopeCountedOnCards($query, ?int $viewerId)
    {
        return $query->where(function ($q) use ($viewerId) {
            $q->whereHasMorph('activityable', [Post::class], fn ($posts) => $posts->where(fn ($privacy) => $privacy
                ->where(fn ($others) => $others->where('posts.privacy_settings', 3)->published())
                ->when($viewerId !== null, fn ($privacy) => $privacy->orWhere('activities.user_id', $viewerId))));

            if ($viewerId !== null) {
                $q->orWhereHasMorph('activityable', [CoursePost::class], fn ($posts) => $posts->countableBy($viewerId));
            }
        });
    }

    protected $fillable = [
        'user_id',
        'activity_type',
        'activity_details',
        'activityable_id',
        'activityable_type',
        'privacy_settings',
    ];

    protected $casts = [
        'privacy_settings' => 'integer',
    ];

    /**
     * Get the user that owns the Activity
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the parent activityable model (Post, CoursePost, Share, etc.)
     */
    public function activityable(): MorphTo
    {
        return $this->morphTo();
    }
}
