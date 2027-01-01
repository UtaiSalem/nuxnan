<?php

namespace App\Http\Controllers\Api\Play;

use App\Http\Controllers\Controller;
use App\Http\Resources\Play\ActivityResource;
use App\Models\AcademyPost;
use App\Models\Activity;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ActivityController extends Controller
{
    /**
     * closure สำหรับ eager-load ผู้ใช้ในฟีด — ตอนนี้ไม่ต้องนับอะไรเพิ่ม
     *
     * ฟีดทั้งเส้น (action_by, author ของโพสต์, user ของคอมเมนต์) serialize ด้วย PublicUserResource
     * ซึ่งส่งออกแค่ id/name/avatar/level — ไม่มี posts_count, friends_count, followers_count,
     * following_count สักตัว การเรียก withCardCounts() จึงเป็นการคำนวณ correlated subquery 4 ตัว
     * ต่อผู้ใช้ 1 คนแล้วทิ้งทั้งหมด บน production คิดเป็น ~1 วินาที/ผู้ใช้ ทำให้ฟีด 15 รายการ
     * ใช้เวลา 44 วินาที เกิน timeout 30 วิ ของ useApi (วัดจริง 2026-12-31)
     *
     * ถ้าวันหลังฟีดเปลี่ยนไปใช้ UserResource (ซึ่งอ่านตัวเลขพวกนี้) ต้องเอา withCardCounts() กลับมา
     * พร้อมแก้ต้นเหตุของ subquery ก่อน ไม่งั้นช้าเหมือนเดิม
     */
    protected function feedUserCounts(): \Closure
    {
        return fn ($q) => $q;
    }

    /**
     * eager-load ความสัมพันธ์ของ activityable แบบ batch ต่อชนิด (เลี่ยง N+1 ในฟีด)
     *
     * comment 3 ล่าสุด/โพสต์ preload ตรงนี้เลย: Laravel 11+ รองรับ per-parent limit บน eager load
     * (window function บน MySQL) → getComments() ในโมเดลจะใช้ relation ที่โหลดแล้ว = 0 คิวรี/โพสต์
     * (เดิมเชื่อว่า batch limit รวมทั้งชุดจึงต้องวน .load รายโพสต์ — ไม่จริงบน L11+ แล้ว จึงตัด loop ทิ้ง)
     */
    protected function loadActivityableForFeed($activities): void
    {
        $authId = Auth::id();
        $userCounts = $this->feedUserCounts();

        $activities->getCollection()->loadMorph('activityable', [
            'App\Models\Post' => [
                'user' => $userCounts,
                'postImages',
                'poll.options', 'poll.user', 'poll.comments.user',
                'likedPost' => fn ($q) => $q->where('user_id', $authId),
                'dislikedPost' => fn ($q) => $q->where('user_id', $authId),
                'postComments' => fn ($q) => $q->latest()->limit(3)->with([
                    'user' => $userCounts,
                    'postCommentImages',
                    'likedPostComment' => fn ($q2) => $q2->where('user_id', $authId),
                    'dislikedPostComment' => fn ($q2) => $q2->where('user_id', $authId),
                ]),
            ],
            'App\Models\CoursePost' => [
                'user' => $userCounts,
                'post_images',
                'poll.options', 'poll.user', 'poll.comments.user',
                'course:id,name,code,slug', 'academy:id,name',
                'likedPost' => fn ($q) => $q->where('user_id', $authId),
                'dislikedPost' => fn ($q) => $q->where('user_id', $authId),
                'post_comments' => fn ($q) => $q->latest()->limit(3)->with([
                    'user' => $userCounts,
                    'postCommentImages',
                    'comment_likes' => fn ($q2) => $q2->where('user_id', $authId),
                    'comment_dislikes' => fn ($q2) => $q2->where('user_id', $authId),
                ]),
            ],
            'App\Models\DonateRecipient' => ['reciever', 'donation'],
            'App\Models\Share' => [
                'user' => $userCounts,
                'shareable.user',
                'shareComments' => fn ($q) => $q->latest()->limit(3)->with('user'),
            ],
            'App\Models\AcademyPost' => [
                'user' => $userCounts,
                'academy:id,name,logo',
                'postedAsGroup',
                'images',
                'likedPost' => fn ($q) => $q->where('user_id', $authId),
                'dislikedPost' => fn ($q) => $q->where('user_id', $authId),
                'comments' => fn ($q) => $q->latest()->limit(3)->with([
                    'user' => $userCounts,
                ]),
            ],
        ]);

        $academyPosts = $activities->getCollection()
            ->pluck('activityable')
            ->filter(fn ($model) => $model instanceof AcademyPost);

        if ($academyPosts->isNotEmpty()) {
            EloquentCollection::make($academyPosts->all())->loadCount('comments');
        }
    }

    /**
     * Get newsfeed activities visible to the viewer through friendship and membership.
     * Exclude blocked actors and unsupported activity types.
     */
    public function newsfeed(Request $request)
    {
        $perPage = min(max((int) $request->input('per_page', 15), 1), 50);

        $activities = Activity::forNewsfeed($request->user())
            ->with(['activityable', 'user' => $this->feedUserCounts()])
            ->latest()
            ->orderByDesc('activities.id')
            ->paginate($perPage);

        $this->loadActivityableForFeed($activities);

        return response()->json([
            'success' => true,
            'activities' => ActivityResource::collection($activities),
        ], 200);
    }
}
