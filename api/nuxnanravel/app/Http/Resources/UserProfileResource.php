<?php

namespace App\Http\Resources;

use App\Models\Badge;
use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\CourseMember;
use App\Models\LevelDefinition;
use App\Models\User;
use App\Services\Profile\ProfileAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class UserProfileResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $this->user;

        // Generate avatar URL
        $avatarUrl = $this->getAvatarUrl($user);

        // Generate cover URL
        $coverUrl = $this->getCoverUrl();

        // Calculate profile completion
        $completion = $this->calculateProfileCompletion($user);

        // Level data from actual XP fields (same source as auth/gamification)
        $xpLevel = (int) ($user->xp_level ?? 1);
        $currentXp = (int) ($user->current_xp ?? 0);
        $xpForNextLevel = (int) ($user->xp_for_next_level ?? 0);
        $levelProgress = $xpForNextLevel > 0
            ? min(100, round(($currentXp / $xpForNextLevel) * 100))
            : 0;

        // สิทธิ์ทั้งหมดของผู้ชมตัดสินที่ ProfileAccess (ความเป็นเพื่อนจากตาราง friendships)
        $access = ProfileAccess::for($request->user(), $user, $this->resource);
        $isOwner = $access->isOwner();
        $isFriend = $access->isFriend();
        // D9: ข้อมูลติดต่อส่งให้ได้เฉพาะเจ้าของบัญชีเองหรือผู้ดูแลแพลตฟอร์ม
        // ความเป็นเพื่อนไม่เข้าข่าย และสวิตช์ show_email / show_phone / show_birthdate
        // ของเจ้าของโปรไฟล์ไม่มีผลกับข้อมูลติดต่ออีกต่อไป
        $canSeeContactDetails = $isOwner || ($request->user()?->isPlatformAdmin() ?? false);
        // ข้อมูลหมวด "เกี่ยวกับ" (ชื่อจริง เพศ เว็บไซต์ ความสนใจ ทักษะ โซเชียล) เปิดตาม privacy_settings ของเจ้าของ
        $canSeeAbout = $access->canSeeAbout();
        // นับเป็นจำนวนคน ไม่ใช่จำนวนแถว — ตาราง friendships มีคู่ที่ยอมรับซ้ำ 2 แถวอยู่ (getFriendsCount() นับเกิน)
        $friendsCount = $user->getFriendsQueryBuilder()->count();
        // นับครั้งเดียวแล้วใช้ซ้ำทั้งใน posts_count และ counts.posts
        $postsCount = $user->activities()
            ->whereHasMorph('activityable', ['App\Models\Post', 'App\Models\CoursePost'],
                function ($q) use ($access) {
                    $q->whereIn('privacy_settings', $access->postPrivacyLevels());
                }
            )->count();

        return [
            'id' => $this->id,
            'user_id' => $this->user_id,

            // User basic info
            'username' => $user->username ?? $user->name,
            'display_name' => $user->name,
            'email' => $this->when($canSeeContactDetails, $user->email),
            'phone' => $this->when($canSeeContactDetails, $user->phone_number),
            'personal_code' => $this->when($isOwner, $user->personal_code),
            'reference_code' => $user->reference_code,

            // Profile info
            'first_name' => $this->when($canSeeAbout, $this->first_name),
            'last_name' => $this->when($canSeeAbout, $this->last_name),
            'full_name' => $canSeeAbout
                ? (trim(($this->first_name ?? '').' '.($this->last_name ?? '')) ?: $user->name)
                : $user->name,
            'bio' => $this->bio,
            'birthdate' => $this->when($canSeeContactDetails, $this->birthdate),
            'gender' => $this->when($canSeeAbout, $this->gender),
            'location' => $this->when($canSeeContactDetails, $this->location),
            'website' => $this->when($canSeeAbout, $this->website),
            'interests' => $this->when($canSeeAbout, $this->interests),
            'skills' => $this->when($canSeeAbout, $this->skills),

            // Images
            'avatar' => $avatarUrl,
            'cover_image' => $coverUrl,

            // Social
            'social_media_links' => $canSeeAbout ? $this->socialMediaLinks() : [],

            // Stats
            'followers' => $this->followers ?? 0,
            'following' => $this->following ?? 0,
            'friends' => $friendsCount,
            'friends_count' => $friendsCount,
            'mutual_friends' => $access->mutualFriendsCount(),
            'posts_count' => $postsCount,
            // ยอดผู้เข้าชม — เจ้าของเห็นคนเดียว
            'visits' => $this->when($isOwner, $this->visits ?? 0),
            'visits_count' => $this->when($isOwner, $this->visits ?? 0),

            // Level & Experience (from actual XP system, consistent with auth/sidebar)
            'level' => $xpLevel,
            // ชื่อขั้นจาก level_definitions — ไม่มีคำนิยามก็ยังได้ชื่อกลาง ๆ
            'level_name' => $this->levelName($xpLevel),
            'experience' => $currentXp,
            'experience_to_next_level' => $xpForNextLevel,
            'total_experience' => (int) ($user->xp ?? 0),
            'level_progress' => $levelProgress,

            // Badges Gamification
            'badges_unlocked' => $user->badges()->count(),
            'badges_total' => Badge::count(),
            'badges' => $user->badges->map(function ($badge) {
                return [
                    'id' => $badge->id,
                    'name' => $badge->name,
                    'description' => $badge->description,
                    'icon' => $badge->icon,
                    'xp_reward' => $badge->xp_reward,
                    'earned_at' => $badge->pivot->earned_at,
                ];
            }),

            // Friends Preview
            'friends_preview' => $user->getFriends(6)->map(function ($friend) {
                return [
                    'id' => $friend->id,
                    'name' => $friend->name,
                    'avatar' => $friend->avatar,
                    'reference_code' => $friend->reference_code,
                ];
            }),

            // Points & Wallet — ข้อมูลการเงินส่วนตัว ส่งให้เจ้าของบัญชีเท่านั้น
            'points' => $this->when($isOwner, $user->pp ?? 0),
            'wallet' => $this->when($isOwner, $user->wallet ?? 0),

            // บทบาทจริงจากตาราง roles (ADMIN / INSTRUCTOR / VENDOR / STUDENT / SUPER_ADMIN)
            // ไม่ได้เดาจากพฤติกรรม — `user_roles` มีข้อมูลจริง 2,078 แถว
            'roles' => $user->roles->pluck('name')->values(),

            // ผู้ชมคนนี้เห็นอะไรได้บ้าง — หน้าเว็บใช้ตัดสินว่าจะวาดแท็บไหน
            // ไม่ต้องยิง endpoint แล้วรอ 403 กลับมา
            'visibility' => [
                'about' => $canSeeAbout,
                'friends' => $access->canSeeFriendsList(),
                'learning' => $access->canSeeLearning(),
                'posts' => $access->postPrivacyLevels(),
            ],

            // จำนวนของแต่ละแท็บ — คีย์ที่ผู้ชมไม่มีสิทธิ์เห็นเป็น null ไม่ใช่ 0
            // (0 กับ "ไม่ให้ดู" คนละเรื่อง ถ้าส่ง 0 หน้าเว็บจะโชว์แท็บว่างแทนที่จะซ่อน)
            'counts' => $this->profileCounts($user, $access, $postsCount, $friendsCount),

            // ชั้นเรียนปัจจุบันจากตาราง classrooms จริง — อยู่ใต้ learning_visibility
            'classroom' => $access->canSeeLearning() ? $this->currentClassroom($user) : null,

            // Settings
            'privacy_settings' => $access->privacyLevel(),

            // Permission Flags
            // ความหมายเดิมของคีย์นี้ใน data = เจ้าของหรือเพื่อน (เทสต์เดิมยึดไว้) — หน้าเว็บใช้ can_view_full_profile ระดับบนของ show
            'can_view_full_profile' => $isOwner || $isFriend,
            'can_send_friend_request' => $access->canSendFriendRequest(),
            'is_own_profile' => $isOwner,
            'is_friend' => $isFriend,

            // Profile Completion — บอกได้ว่าช่องไหนกรอกไว้แล้ว จึงส่งให้เจ้าของเท่านั้น
            'profile_completion' => $this->when($isOwner, $completion),

            // Dates
            'join_date' => $this->join_date ?? $user->created_at,
            'last_login' => $this->when($isOwner, $this->last_login),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,

            // Additional user info
            'is_verified' => $user->hasVerifiedEmail(),
            'is_plearnd_admin' => $this->when($canSeeContactDetails, fn () => $user->isPlearndAdmin()),
        ];
    }

    /**
     * model cast social_media_links เป็น array แล้ว — แถวเก่าที่ถูก json_encode ซ้ำจะได้เป็นสตริง ให้ decode อีกชั้น
     *
     * @return array<string, mixed>
     */
    private function socialMediaLinks(): array
    {
        $links = $this->social_media_links;

        if (is_string($links)) {
            $links = json_decode($links, true);
        }

        return is_array($links) ? $links : [];
    }

    /**
     * Get avatar URL
     */
    private function getAvatarUrl($user): string
    {
        if ($user->profile_photo_path) {
            if (filter_var($user->profile_photo_path, FILTER_VALIDATE_URL)) {
                return $user->profile_photo_path;
            }

            // Use the standard accessor logic from User model if path exists
            return $user->avatar;
        }

        // Legacy Support: Check profile picture in UserProfile table
        // We only check this if the main user table is empty, as a migration strategy
        if ($this->profile_picture) {
            if (filter_var($this->profile_picture, FILTER_VALIDATE_URL)) {
                return $this->profile_picture;
            }

            return url(Storage::url($this->profile_picture));
        }

        // Fallback to UI Avatars
        $name = trim(($this->first_name ?? '').' '.($this->last_name ?? '')) ?: $user->name;

        return 'https://ui-avatars.com/api/?name='.urlencode($name).'&color=7F9CF5&background=EBF4FF&size=200';
    }

    /**
     * Get cover image URL
     */
    private function getCoverUrl(): ?string
    {
        $coverPath = $this->cover_image ?? $this->cover_image_url;

        if ($coverPath) {
            if (filter_var($coverPath, FILTER_VALIDATE_URL)) {
                return $coverPath;
            }

            return url(Storage::url($coverPath));
        }

        return null;
    }

    /**
     * Calculate profile completion percentage
     */
    private function calculateProfileCompletion($user): array
    {
        $fields = [
            'avatar' => ['weight' => 15, 'completed' => ! empty($user->profile_photo_path) || ! empty($this->profile_picture)],
            'cover' => ['weight' => 10, 'completed' => ! empty($this->cover_image) || ! empty($this->cover_image_url)],
            'first_name' => ['weight' => 10, 'completed' => ! empty($this->first_name)],
            'last_name' => ['weight' => 10, 'completed' => ! empty($this->last_name)],
            'bio' => ['weight' => 15, 'completed' => ! empty($this->bio)],
            'birthdate' => ['weight' => 5, 'completed' => ! empty($this->birthdate)],
            'gender' => ['weight' => 5, 'completed' => ! empty($this->gender)],
            'location' => ['weight' => 10, 'completed' => ! empty($this->location)],
            'website' => ['weight' => 5, 'completed' => ! empty($this->website)],
            'interests' => ['weight' => 10, 'completed' => ! empty($this->interests)],
            'social_media' => ['weight' => 5, 'completed' => ! empty($this->social_media_links)],
        ];

        $totalWeight = 0;
        $completedWeight = 0;
        $missingFields = [];

        foreach ($fields as $field => $data) {
            $totalWeight += $data['weight'];
            if ($data['completed']) {
                $completedWeight += $data['weight'];
            } else {
                $missingFields[] = [
                    'field' => $field,
                    'weight' => $data['weight'],
                    'label' => $this->getFieldLabel($field),
                ];
            }
        }

        $percentage = $totalWeight > 0 ? round(($completedWeight / $totalWeight) * 100) : 0;

        return [
            'percentage' => $percentage,
            'completed_weight' => $completedWeight,
            'total_weight' => $totalWeight,
            'missing_fields' => $missingFields,
            'is_complete' => $percentage >= 100,
        ];
    }

    /**
     * Get human readable field label
     */
    private function getFieldLabel(string $field): string
    {
        $labels = [
            'avatar' => 'อัพโหลดรูปโปรไฟล์',
            'cover' => 'อัพโหลดรูปปก',
            'first_name' => 'เพิ่มชื่อจริง',
            'last_name' => 'เพิ่มนามสกุล',
            'bio' => 'เพิ่มประวัติย่อ',
            'birthdate' => 'เพิ่มวันเกิด',
            'gender' => 'ระบุเพศ',
            'location' => 'เพิ่มที่อยู่',
            'website' => 'เพิ่มเว็บไซต์',
            'interests' => 'เพิ่มความสนใจ',
            'social_media' => 'เชื่อมต่อโซเชียลมีเดีย',
        ];

        return $labels[$field] ?? $field;
    }

    /**
     * ชื่อขั้นของเลเวล จาก `level_definitions` (มีถึงเลเวล 50)
     */
    private function levelName(int $level): string
    {
        $definition = LevelDefinition::where('level', max(1, $level))->first();

        return $definition?->name_th ?: ($definition?->name ?: "เลเวล {$level}");
    }

    /**
     * จำนวนของแต่ละแท็บ
     *
     * คีย์ที่ผู้ชมไม่มีสิทธิ์เห็นเป็น **null** ไม่ใช่ 0 — ถ้าส่ง 0 หน้าเว็บแยกไม่ออกว่า
     * "ไม่มีข้อมูล" กับ "ไม่ให้ดู" แล้วจะวาดแท็บว่างแทนที่จะซ่อนแท็บ
     *
     * นิยามของแต่ละตัวต้องตรงกับ endpoint ของแท็บนั้นเป๊ะ ๆ ไม่งั้นเลขบนแท็บ
     * จะไม่ตรงกับจำนวนรายการข้างใน:
     *   learning     = course_members role 1 + status 1 (เหมือน shard 2.1)
     *   certificates = course_certificates ที่ issued (เหมือน shard 2.2)
     *   teaching     = คอร์สเผยแพร่ที่เป็นเจ้าของ **หรือ** เป็นครูร่วม (เหมือน shard 2.3)
     *   achievements = ความสำเร็จเกมพิมพ์ที่ได้แล้ว (เหมือน shard 2.4)
     *
     * @return array<string, int|null>
     */
    private function profileCounts(User $user, ProfileAccess $access, int $postsCount, int $friendsCount): array
    {
        $canSeeLearning = $access->canSeeLearning();

        $coTaughtCourseIds = CourseMember::query()
            ->where('user_id', $user->id)
            ->whereIn('role', [3, 4])
            ->where('status', 1)
            ->pluck('course_id');

        return [
            'posts' => $postsCount,
            'friends' => $access->canSeeFriendsList() ? $friendsCount : null,
            'learning' => $canSeeLearning
                ? CourseMember::where('user_id', $user->id)->where('role', 1)->where('status', 1)->count()
                : null,
            'certificates' => $canSeeLearning
                ? CourseCertificate::where('student_id', $user->id)->issued()->count()
                : null,
            'teaching' => Course::query()
                ->where('status', 1)
                ->where(function ($query) use ($user, $coTaughtCourseIds) {
                    $query->where('user_id', $user->id);

                    if ($coTaughtCourseIds->isNotEmpty()) {
                        $query->orWhereIn('id', $coTaughtCourseIds);
                    }
                })
                ->count(),
            'achievements' => DB::table('typing_user_achievements')->where('user_id', $user->id)->count(),
        ];
    }

    /**
     * ชั้นเรียนปัจจุบัน — จากตาราง `classrooms` จริง
     *
     * แทนที่ `grade` ตัวเก่าที่ **แต่งขึ้นจากแต้ม**: ของเดิมถ้าไม่มีระเบียนนักเรียน
     * จะเอาเลเวลเกมมาแปลงเป็น ม.1–ม.6 (เลเวล 50+ = ม.6) ซึ่งไม่ใช่ข้อมูลจริงสักนิด
     *
     * ทางเดิน: users → students.user_id → classroom_students.student_id → classrooms
     * (`classroom_students.student_id` ชี้ `students.id` **ไม่ใช่** `users.id`)
     *
     * เอาเฉพาะแถว `status = active` ในปีการศึกษาที่ `is_current` — แถวของปีเก่า
     * เป็นประวัติ (promoted / graduated / transferred / removed / superseded)
     *
     * @return array<string, mixed>|null
     */
    private function currentClassroom(User $user): ?array
    {
        $studentIds = DB::table('students')->where('user_id', $user->id)->pluck('id');

        if ($studentIds->isEmpty()) {
            return null;
        }

        $row = DB::table('classroom_students')
            ->join('classrooms', 'classrooms.id', '=', 'classroom_students.classroom_id')
            ->join('academic_years', 'academic_years.id', '=', 'classroom_students.academic_year_id')
            ->leftJoin('academies', 'academies.id', '=', 'classrooms.academy_id')
            ->whereIn('classroom_students.student_id', $studentIds)
            ->where('classroom_students.status', 'active')
            ->where('academic_years.is_current', 1)
            ->orderByDesc('classroom_students.id')
            ->first([
                'classrooms.id',
                'classrooms.name',
                'classrooms.grade_level',
                'classrooms.section',
                'classrooms.academic_year',
                'academies.id as academy_id',
                'academies.name as academy_name',
            ]);

        if (! $row) {
            return null;
        }

        return [
            'id' => $row->id,
            'name' => $row->name,
            'grade_level' => $row->grade_level,
            'section' => $row->section,
            'academic_year' => $row->academic_year,
            'academy' => $row->academy_id ? [
                'id' => $row->academy_id,
                'name' => $row->academy_name,
            ] : null,
        ];
    }
}
