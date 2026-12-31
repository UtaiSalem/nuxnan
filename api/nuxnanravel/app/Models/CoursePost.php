<?php

namespace App\Models;

use App\Services\Feed\FeedAudience;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Support\Facades\DB;

class CoursePost extends Model
{
    use HasFactory;

    public function scopeVisibleTo($query, User $viewer, ?FeedAudience $audience = null)
    {
        $audience ??= FeedAudience::for($viewer);

        return $query->where(function ($q) use ($audience) {
            $q->where('course_posts.user_id', $audience->viewerId)
                ->orWhere(function ($courses) use ($audience) {
                    $courses->whereIn('course_posts.course_id', $audience->courseIds)
                        ->where(fn ($groups) => $groups->whereNull('course_posts.group_id')
                            ->orWhereIn('course_posts.group_id', $audience->groupIds)
                            ->orWhereIn('course_posts.course_id', $audience->adminCourseIds));
                });
        });
    }

    /**
     * กติกาเดียวกับ scopeVisibleTo() แต่หาวิชาและกลุ่มของผู้ชมด้วย subquery จึงไม่ต้องยิงคิวรีเพิ่ม
     * ใช้นับโพสต์ในลิสต์ผู้ใช้ (Activity::scopeCountedOnCards) เท่านั้น
     * แก้กติกาที่ใดต้องแก้อีกที่ให้ตรงกัน — ProfileCoursePostsTest เทียบผลของทั้งสองให้
     */
    public function scopeCountableBy($query, int $viewerId)
    {
        $memberships = fn (string $column) => DB::table('course_members')->select($column)->where('user_id', $viewerId);

        return $query->where(function ($q) use ($viewerId, $memberships) {
            $q->where('course_posts.user_id', $viewerId)
                // ผู้ดูแลวิชาเห็นทุกกลุ่ม: เจ้าของ ผู้สอน และผู้ดูแลร่วม
                ->orWhereIn('course_posts.course_id', DB::table('courses')->select('id')
                    ->where(fn ($courses) => $courses->where('user_id', $viewerId)->orWhere('instructor_id', $viewerId)))
                ->orWhereIn('course_posts.course_id', $memberships('course_id')->where('role', 4)->where('status', 1))
                ->orWhere(fn ($member) => $member
                    ->whereIn('course_posts.course_id', $memberships('course_id')->where('course_member_status', 1))
                    ->where(fn ($groups) => $groups->whereNull('course_posts.group_id')
                        ->orWhereIn('course_posts.group_id', $memberships('group_id')->whereNotNull('group_id'))
                        ->orWhereIn('course_posts.group_id', DB::table('course_group_members')->select('group_id')
                            ->where('user_id', $viewerId)->where('request_status', 'approved'))));
        });
    }

    protected $fillable = [
        'user_id',
        'academy_id',
        'course_id',
        'group_id',
        'content',
        'status',
        'likes',
        'dislikes',
        'comments',
        'shares',
        'views',
        'hashtags',
        'privacy_settings',
        'location',
        'tags',
        'sentiment',
        'engagement_rate',
        'post_type',
        'source_platform',
        'interacted_at',
        'meta',
        'poll_id',
    ];

    protected $casts = [
        'hashtags' => 'array',
        'tags' => 'array',
        'meta' => 'array',
    ];

    protected $appends = [
        'post_url',
    ];

    public function poll(): BelongsTo
    {
        return $this->belongsTo(Poll::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function academy(): BelongsTo
    {
        return $this->belongsTo(Academy::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function courseGroup()
    {
        return $this->belongsTo(CourseGroup::class);
    }

    public function post_images()
    {
        return $this->hasMany(CoursePostImage::class);
    }

    public function post_comments()
    {
        return $this->hasMany(CoursePostComment::class);
    }

    public function getComments()
    {
        if ($this->relationLoaded('post_comments')) {
            return $this->post_comments->sortByDesc('id')->take(3)->values();
        }

        // ดึง 3 ล่าสุด พร้อม eager-load relation ของคอมเมนต์ในตัว (1 คิวรีต่อโพสต์ ไม่ N+1 รายคอมเมนต์)
        $authId = auth()->id();

        return $this->post_comments()->orderByDesc('id')->limit(3)
            ->with([
                // CoursePostCommentResource ใช้ PublicUserResource — ไม่ต้องนับการ์ด
                'user',
                'postCommentImages',
                'comment_likes' => fn ($q) => $q->where('user_id', $authId),
                'comment_dislikes' => fn ($q) => $q->where('user_id', $authId),
            ])
            ->get();
    }

    public function post_likes()
    {
        return $this->hasMany(CoursePostLike::class);
    }

    public function likedPost(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'course_post_likes', 'course_post_id', 'user_id');
    }

    public function dislikedPost(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'course_post_dislikes', 'course_post_id', 'user_id');
    }

    public function post_dislikes()
    {
        return $this->hasMany(CoursePostDislike::class);
    }

    public function activity(): MorphOne
    {
        return $this->morphOne(Activity::class, 'activityable');
    }

    public function getPostUrlAttribute(): string
    {
        // return route('course.posts.show', $this->course_id, $this->id);
        return '/courses/'.$this->course_id.'/posts/'.$this->id;
    }
}
