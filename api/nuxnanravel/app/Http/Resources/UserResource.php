<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;

class UserResource extends JsonResource
{
    private ?int $friendsCountMemo = null;

    private ?int $postsCountMemo = null;

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $viewer = $request->user();

        // POST /api/login กับ /api/register ไม่ผ่าน middleware auth:api จึงไม่มีใครเรียก
        // shouldUse('api') ให้ → $request->user() จะไปอ่าน guard 'web' (session) แล้วได้ null
        // ทั้งที่เพิ่งออกโทเคนให้เจ้าของบัญชีคนนี้ไปหมาด ๆ จึงต้องถาม guard api ตรง ๆ เป็นทางสำรอง
        if ($viewer === null) {
            try {
                $viewer = auth('api')->user();
            } catch (\Throwable) {
                // โทเคนเสียหรือหมดอายุบนเส้นทางสาธารณะ — ถือว่าไม่มีผู้ชม
                $viewer = null;
            }
        }
        $resourceId = $this->resource instanceof User
            ? (int) $this->resource->id
            : null;

        // D9: ข้อมูลติดต่อส่งให้ได้เฉพาะเจ้าของบัญชีเองหรือผู้ดูแลแพลตฟอร์ม
        // ครูประจำวิชาและผู้ดูแลโรงเรียนไม่เข้าข่าย
        $canSeeContactDetails = $viewer !== null && (
            ($resourceId !== null && (int) $viewer->id === $resourceId)
            || $viewer->isPlatformAdmin()
        );

        // Generate avatar URL - trust the model accessor
        $avatarUrl = $this->profile_photo_url;

        $visitsCount = $this->visitsCount();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'display_name' => $this->name,
            'username' => $this->username ?? $this->name,
            'email' => $this->when($canSeeContactDetails, fn () => $this->email),
            'phone' => $this->when($canSeeContactDetails, fn () => $this->phone_number),
            'phone_number' => $this->when($canSeeContactDetails, fn () => $this->phone_number),
            'avatar' => $avatarUrl,
            'profile_photo_url' => $this->profile_photo_url,
            'profile_photo_path' => $this->profile_photo_path,
            // User::$casts มี 'pp' => 'decimal:2' ซึ่งคืนเป็น string "1132298.00"
            // frontend รับเป็น prop ชนิด number จึงต้องแปลงที่จุดเดียวตรงนี้
            'points' => (float) $this->pp,
            'wallet' => $this->when($canSeeContactDetails, fn () => $this->wallet),
            'xp' => (int) ($this->xp ?? 0),
            // `level` กับ `xp_level` ควรเป็นกระจกของกันและกัน — `PointsService::updateUserLevel()`
            // เขียนพร้อมกัน — แต่ `level` เคยถูกสูตรเก่า (คิดจาก pp) เขียนไว้คนเดียวจนเพี้ยน
            // (เช่น เลเวล 61 ทั้งที่ `level_definitions` มีถึง 50) migration
            // 2026_12_28_000000_repair_users_level_out_of_sync_with_xp_level ซ่อมข้อมูลแล้ว
            // แต่ยังอ่าน `xp_level` ก่อนไว้ กันไม่ให้ค่าที่ดริฟต์หลุดออก API อีก · คีย์ยังอยู่ครบ
            'xp_level' => (int) ($this->xp_level ?? $this->level ?? 1),
            'level' => (int) ($this->xp_level ?? $this->level ?? 1),
            'current_xp' => (int) ($this->current_xp ?? 0),
            'xp_for_next_level' => (int) ($this->xp_for_next_level ?? 0),
            'level_progress' => $this->levelProgress(),
            'posts_count' => $this->postsCount($request),
            'friends_count' => $this->friendsCount(),
            'followers_count' => $this->countValue('followers'),
            'following_count' => $this->countValue('following'),
            'visits_count' => $visitsCount,
            'posts' => $this->postsCount($request),
            'friends' => $this->friendsCount(),
            'visits' => $visitsCount,
            'personal_code' => $this->when($canSeeContactDetails, fn () => $this->personal_code),
            'reference_code' => $this->reference_code,
            'is_plearnd_admin' => $this->when($canSeeContactDetails, fn () => $this->isPlearndAdmin()),
            'is_super_admin' => $this->when($canSeeContactDetails, fn () => $this->isSuperAdmin()),
            'is_email_verified' => $this->hasVerifiedEmail(),
            'created_at' => $this->created_at,
            'profile' => $this->whenLoaded('profile', function () use ($canSeeContactDetails) {
                if (! $this->profile) {
                    return null;
                }

                return [
                    'first_name' => $this->profile->first_name,
                    'last_name' => $this->profile->last_name,
                    'bio' => $this->profile->bio,
                    'birthdate' => $canSeeContactDetails ? $this->profile->birthdate : null,
                    'gender' => $this->profile->gender,
                    'location' => $canSeeContactDetails ? $this->profile->location : null,
                    'website' => $this->profile->website,
                    'address' => $canSeeContactDetails ? $this->profile->address : null,
                    'city' => $this->profile->city,
                    'country' => $this->profile->country,
                    'postal_code' => $canSeeContactDetails ? $this->profile->postal_code : null,
                    'job_title' => $this->profile->job_title,
                    'company' => $this->profile->company,
                    'industry' => $this->profile->industry,
                    'skills' => $this->profile->skills,
                    'experience_years' => $this->profile->experience_years,
                    'privacy_settings' => $canSeeContactDetails ? $this->profile->privacy_settings : null,
                    'notification_settings' => $canSeeContactDetails ? $this->profile->notification_settings : null,
                    'social_media_links' => $this->profile->social_media_links,
                    'show_email' => $canSeeContactDetails ? $this->profile->show_email : null,
                    'show_phone' => $canSeeContactDetails ? $this->profile->show_phone : null,
                    'show_birthdate' => $canSeeContactDetails ? $this->profile->show_birthdate : null,
                    'show_location' => $canSeeContactDetails ? $this->profile->show_location : null,
                    'allow_friend_requests' => $canSeeContactDetails ? $this->profile->allow_friend_requests : null,
                    'allow_messages' => $canSeeContactDetails ? $this->profile->allow_messages : null,
                    'show_online_status' => $canSeeContactDetails ? $this->profile->show_online_status : null,
                ];
            }),
            'roles' => $this->whenLoaded('roles', function () {
                return $this->roles->pluck('name');
            }),
        ];
    }

    private function levelProgress(): int
    {
        $currentXp = (int) ($this->current_xp ?? 0);
        $xpForNextLevel = (int) ($this->xp_for_next_level ?? 0);

        if ($xpForNextLevel <= 0) {
            return 100;
        }

        return (int) min(100, max(0, round(($currentXp / $xpForNextLevel) * 100)));
    }

    private function countValue(string $relation): int
    {
        $countAttribute = "{$relation}_count";

        if (isset($this->{$countAttribute})) {
            return (int) $this->{$countAttribute};
        }

        if (! method_exists($this->resource, $relation)) {
            return 0;
        }

        try {
            return (int) $this->{$relation}()->count();
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * โพสต์ = กิจกรรมที่ activityable เป็น Post หรือ CoursePost ตามนิยามเดียวกับ UserProfileResource
     * ไม่ใช่แถวในตาราง posts อย่างเดียว (คนที่โพสต์เฉพาะในคอร์สจะได้ 0 ทั้งที่โปรไฟล์โชว์เลขจริง)
     * เจ้าตัวเห็นครบ [1,2,3] คนอื่นเห็นเฉพาะสาธารณะ [3] — เหตุผลเรื่อง N+1 อยู่ใน User::scopeWithCardCounts()
     */
    private function postsCount(?Request $request = null): int
    {
        if (isset($this->posts_count)) {
            return (int) $this->posts_count;
        }

        if ($this->postsCountMemo !== null) {
            return $this->postsCountMemo;
        }

        try {
            $viewerId = $request?->user()?->id ?? Auth::id();
            $levels = ($viewerId !== null && (int) $viewerId === (int) $this->resource->id) ? [1, 2, 3] : [3];

            return $this->postsCountMemo = (int) $this->resource->activities()
                ->whereHasMorph('activityable', ['App\Models\Post', 'App\Models\CoursePost'],
                    function ($q) use ($levels) {
                        $q->whereIn('privacy_settings', $levels);
                    }
                )->count();
        } catch (\Throwable) {
            return $this->postsCountMemo = 0;
        }
    }

    private function visitsCount(): ?int
    {
        try {
            $visits = $this->resource->profile?->visits;

            return $visits === null ? null : (int) $visits;
        } catch (\Throwable) {
            return null;
        }
    }

    private function friendsCount(): int
    {
        if (isset($this->friends_count)) {
            return (int) $this->friends_count;
        }

        if ($this->friendsCountMemo !== null) {
            return $this->friendsCountMemo;
        }

        try {
            return $this->friendsCountMemo = (int) $this->resource->getFriendsQueryBuilder()->count();
        } catch (\Throwable) {
            return $this->friendsCountMemo = 0;
        }
    }
}
