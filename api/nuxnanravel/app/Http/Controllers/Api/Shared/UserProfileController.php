<?php

namespace App\Http\Controllers\Api\Shared;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateUserProfileRequest;
use App\Http\Resources\Play\ActivityResource;
use App\Http\Resources\PublicUserResource;
use App\Http\Resources\UserProfileResource;
use App\Models\Academy;
use App\Models\Activity;
use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\CourseMember;
use App\Models\CoursePost;
use App\Models\LevelDefinition;
use App\Models\Post;
use App\Models\PostImage;
use App\Models\User;
use App\Services\Profile\ProfileAccess;
use App\Support\ProfileUserResolver;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;

class UserProfileController extends Controller
{
    /**
     * Safely parse a date value, returning now() if parsing fails
     */
    private function safeParseDate($date): string
    {
        if (! $date) {
            return now()->format('Y-m-d H:i:s');
        }

        try {
            if ($date instanceof Carbon) {
                return $date->format('Y-m-d H:i:s');
            }

            return Carbon::parse($date)->format('Y-m-d H:i:s');
        } catch (\Exception $e) {
            // If date parsing fails, return current time
            return now()->format('Y-m-d H:i:s');
        }
    }

    private function findUserByProfileIdentifier(string $identifier): ?User
    {
        return ProfileUserResolver::resolve($identifier);
    }

    /**
     * Display a listing of the resource.
     */
    public function index(User $user)
    {
        // privacy ของโพสต์ที่ผู้ชมเห็นได้ (ความเป็นเพื่อนจากตาราง friendships)
        $privacySettings = ProfileAccess::for(auth()->user(), $user)->postPrivacyLevels();

        // ใช้ Eloquent ORM เพื่อดึงโพสต์จากตาราง "กิจกรรม" โดยกำหนดเงื่อนไขตามที่ระบุ
        $activities = Activity::whereHasMorph('activityable', // ชื่อของ relation ในโมเดล Activity
            [Post::class], // ระบุโมเดลที่เป็นไปได้ใน relation
            function ($query) use ($user, $privacySettings) {
                $query->whereIn('privacy_settings', $privacySettings)
                    ->where(function ($query) use ($user) {
                        $query->where('user_id', $user->id); // โพสต์จากผู้ใช้ที่เป็นเจ้าของโปรไฟล์
                    });
            }
        )
            ->latest()
            ->paginate();

        return response()->json([
            'user' => new PublicUserResource($user),
            'activities' => ActivityResource::collection($activities),
        ]);
    }

    public function checkUsernameExists($name)
    {
        $user = User::where('name', $name)->first();
        if ($user) {
            return response()->json([
                'exists' => true,
                'message' => 'name already exists',
            ]);
        } else {
            return response()->json([
                'exists' => false,
                'message' => 'name is available',
            ]);
        }
    }

    public function checkEmailExists($email)
    {
        $user = User::where('email', $email)->first();
        if ($user) {
            return response()->json([
                'exists' => true,
            ]);
        } else {
            return response()->json([
                'exists' => false,
            ]);
        }
    }

    /**
     * Get current user's profile (authenticated user)
     */
    public function me()
    {
        $user = Auth::user();
        $profile = $user->profile;

        if (! $profile) {
            // Create profile if doesn't exist
            $profile = $user->profile()->create([
                'join_date' => $this->safeParseDate($user->created_at),
            ]);
        }

        return response()->json([
            'success' => true,
            'data' => new UserProfileResource($profile),
        ]);
    }

    /**
     * Get user profile by identifier (supports ID, reference_code, personal_code, or username)
     */
    public function show(string $identifier)
    {
        $authUser = Auth::user();

        $user = $this->findUserByProfileIdentifier($identifier);

        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'User not found',
            ], 404);
        }

        $profile = $user->profile;

        if (! $profile) {
            $profile = $user->profile()->create([
                'join_date' => $this->safeParseDate($user->created_at),
            ]);
        }

        $access = ProfileAccess::for($authUser, $user, $profile);

        // Check friendship status
        $friendshipStatus = $this->getFriendshipStatus($access);

        // Check privacy settings
        $canViewFullProfile = $access->canSeeFullProfile();

        // นับผู้เข้าชม: ผู้ชมแต่ละคนนับวันละครั้ง ไม่นับเจ้าของ (ยอดนี้เจ้าของเห็นคนเดียว)
        if ($authUser && ! $access->isOwner()) {
            $visitKey = sprintf('profile-visit:%d:%d:%s', $authUser->id, $user->id, now()->toDateString());

            if (Cache::add($visitKey, true, now()->endOfDay())) {
                $profile->increment('visits');
            }
        }

        $profileData = new UserProfileResource($profile);

        return response()->json([
            'success' => true,
            'data' => $profileData,
            'friendship_status' => $friendshipStatus,
            'can_view_full_profile' => $canViewFullProfile,
            'is_own_profile' => $access->isOwner(),
        ]);
    }

    /**
     * Update user profile
     */
    public function update(UpdateUserProfileRequest $request)
    {
        $user = Auth::user();
        $profile = $user->profile;

        if (! $profile) {
            $profile = $user->profile()->create([
                'join_date' => $this->safeParseDate($user->created_at),
            ]);
        }

        $validated = $request->validated();

        $profile->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'อัพเดทโปรไฟล์สำเร็จ',
            'data' => new UserProfileResource($profile->fresh()),
        ]);
    }

    /**
     * Update profile avatar
     */
    public function updateAvatar(Request $request)
    {
        try {
            $request->validate([
                'avatar' => ['required', 'image', 'mimes:jpeg,png,jpg,gif,webp', 'max:5120'], // 5MB max
            ]);

            $file = $request->file('avatar');

            // Additional security check: verify MIME type from file content
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mimeType = finfo_file($finfo, $file->getPathname());
            finfo_close($finfo);

            $allowedMimeTypes = ['image/jpeg', 'image/png', 'image/jpg', 'image/gif', 'image/webp'];
            if (! in_array($mimeType, $allowedMimeTypes)) {
                Log::warning('Invalid MIME type for avatar upload', ['user_id' => Auth::id(), 'mime' => $mimeType]);

                return response()->json([
                    'success' => false,
                    'message' => 'Invalid file type. Only images are allowed.',
                ], 422);
            }

            // Check if file is actually an image
            $imageInfo = getimagesize($file->getPathname());
            if (! $imageInfo) {
                Log::warning('Uploaded file is not a valid image', ['user_id' => Auth::id()]);

                return response()->json([
                    'success' => false,
                    'message' => 'Uploaded file is not a valid image.',
                ], 422);
            }

            $user = Auth::user();

            // Delete old avatar if exists
            if ($user->profile_photo_path && ! filter_var($user->profile_photo_path, FILTER_VALIDATE_URL)) {
                Storage::disk('public')->delete($user->profile_photo_path);
            }

            // Resize image to 300x300 max, maintain aspect ratio
            $manager = new ImageManager(new Driver);
            $image = $manager->read($file);
            $image->scaleDown(width: 300, height: 300);

            // Generate filename
            $filename = $user->id.'_'.time().'_'.uniqid().'.jpg';

            // Generate hashed path for sharding (Option 3) -> REMOVED
            // New Standard: public/avatars/{user_id}/{filename}

            // Store path
            $path = "avatars/{$user->id}/{$filename}";

            // Save resized image to storage
            Storage::disk('public')->put($path, (string) $image->toJpeg(quality: 85));

            $user->update([
                'profile_photo_path' => $path,
            ]);

            Log::info('Avatar updated successfully', ['user_id' => $user->id, 'path' => $path]);

            return response()->json([
                'success' => true,
                'message' => 'อัพเดทรูปโปรไฟล์สำเร็จ',
                'avatar' => $user->profile_photo_url,
            ]);
        } catch (\Exception $e) {
            Log::error('Avatar upload failed', [
                'user_id' => Auth::id(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to upload avatar. Please try again.',
            ], 500);
        }
    }

    /**
     * Update cover image
     */
    public function updateCover(Request $request)
    {
        try {
            $request->validate([
                'cover' => ['required', 'image', 'mimes:jpeg,png,jpg,gif,webp', 'max:10240'], // 10MB max
            ]);

            $file = $request->file('cover');

            // Additional security check: verify MIME type from file content
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mimeType = finfo_file($finfo, $file->getPathname());
            finfo_close($finfo);

            $allowedMimeTypes = ['image/jpeg', 'image/png', 'image/jpg', 'image/gif', 'image/webp'];
            if (! in_array($mimeType, $allowedMimeTypes)) {
                Log::warning('Invalid MIME type for cover upload', ['user_id' => Auth::id(), 'mime' => $mimeType]);

                return response()->json([
                    'success' => false,
                    'message' => 'Invalid file type. Only images are allowed.',
                ], 422);
            }

            // Check if file is actually an image
            $imageInfo = getimagesize($file->getPathname());
            if (! $imageInfo) {
                Log::warning('Uploaded file is not a valid image', ['user_id' => Auth::id()]);

                return response()->json([
                    'success' => false,
                    'message' => 'Uploaded file is not a valid image.',
                ], 422);
            }

            $user = Auth::user();
            $profile = $user->profile;

            if (! $profile) {
                $profile = $user->profile()->create([
                    'join_date' => $user->created_at,
                ]);
            }

            // Delete old cover if exists
            $oldCover = $profile->cover_image ?? $profile->cover_image_url;
            if ($oldCover && ! filter_var($oldCover, FILTER_VALIDATE_URL)) {
                Storage::disk('public')->delete($oldCover);
            }

            // Resize image to 1200x400 max, maintain aspect ratio
            $manager = new ImageManager(new Driver);
            $image = $manager->read($file);
            $image->scaleDown(width: 1200, height: 400);

            // Generate filename
            $filename = time().'_'.uniqid().'.jpg';

            // Store path
            $path = 'covers/'.$user->id.'/'.$filename;

            // Save resized image to storage
            Storage::disk('public')->put($path, (string) $image->toJpeg(quality: 85));

            $profile->update([
                'cover_image' => $path,
            ]);

            Log::info('Cover updated successfully', ['user_id' => $user->id, 'path' => $path]);

            return response()->json([
                'success' => true,
                'message' => 'อัพเดทรูปปกสำเร็จ',
                'cover_image' => url(Storage::url($path)),
            ]);
        } catch (\Exception $e) {
            Log::error('Cover upload failed', [
                'user_id' => Auth::id(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to upload cover image. Please try again.',
            ], 500);
        }
    }

    /**
     * Get profile completion status
     */
    public function completion()
    {
        $user = Auth::user();
        $profile = $user->profile;

        if (! $profile) {
            $profile = $user->profile()->create([
                'join_date' => $user->created_at,
            ]);
        }

        $profileResource = new UserProfileResource($profile);
        $data = $profileResource->toArray(request());

        return response()->json([
            'success' => true,
            'data' => $data['profile_completion'],
        ]);
    }

    /**
     * Update privacy settings
     */
    public function updatePrivacy(Request $request)
    {
        $request->validate([
            'privacy_settings' => ['required', 'string', 'in:public,friends,private'],
        ]);

        $user = Auth::user();
        $profile = $user->profile;

        if (! $profile) {
            $profile = $user->profile()->create([
                'join_date' => $user->created_at,
            ]);
        }

        $profile->update([
            'privacy_settings' => $request->privacy_settings,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'อัพเดทการตั้งค่าความเป็นส่วนตัวสำเร็จ',
            'privacy_settings' => $profile->privacy_settings,
        ]);
    }

    /**
     * Get user activities by identifier (supports ID, reference_code, personal_code, or username)
     */
    public function activities(string $identifier)
    {
        $authUser = Auth::user();

        // Handle 'me' identifier - use authenticated user
        if ($identifier === 'me') {
            if (! $authUser) {
                return response()->json([
                    'success' => false,
                    'message' => 'Authentication required',
                ], 401);
            }
            $user = $authUser;
        } else {
            $user = $this->findUserByProfileIdentifier($identifier);
        }

        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'User not found',
            ], 404);
        }

        // privacy ของโพสต์ที่ผู้ชมเห็นได้: เจ้าของ [1,2,3] · เพื่อน [2,3] · คนอื่น/guest [3] (ตาราง friendships)
        $privacySettings = ProfileAccess::for($authUser, $user)->postPrivacyLevels();

        // ใช้ Eloquent ORM เพื่อดึงกิจกรรมจากตาราง activities
        // ตรวจสอบ privacy_settings จากตาราง Posts หรือ CoursePosts แทน
        $activities = Activity::with([
            'user',
            'activityable',
            'activityable.user',
        ])
            ->where('user_id', $user->id)
            ->where(function ($query) use ($privacySettings) {
                $query->whereHasMorph('activityable',
                    ['App\Models\Post', 'App\Models\CoursePost'],
                    function ($q) use ($privacySettings) {
                        $q->whereIn('privacy_settings', $privacySettings);
                    }
                );
                // Removed orWhereNotIn to prevent privacy leak.
                // All activity types should have proper privacy checks if they are to be displayed.
            })
            ->latest()
            ->paginate(10);

        // หน้านี้แสดงโพสต์ของวิชาให้คนนอกวิชาเห็นด้วย ความเห็นใต้โพลจึงส่งเฉพาะโพสต์ที่ผู้ชมเปิดในกระดานวิชาได้
        $boardPolls = $activities->getCollection()->pluck('activityable')->filter(fn ($post) => $post instanceof CoursePost && $post->poll_id);
        $openBoardPolls = $authUser && $boardPolls->isNotEmpty()
            ? CoursePost::whereKey($boardPolls->pluck('id'))->visibleTo($authUser)->pluck('id')
            : collect();

        // Eager load specific relationships based on activityable type
        $activities->getCollection()->each(function ($activity) use ($openBoardPolls) {
            $activityable = $activity->activityable;
            if ($activityable) {
                // Load postImages if the relationship exists
                if (method_exists($activityable, 'postImages')) {
                    $activityable->load('postImages');
                } elseif ($activity->activityable_type === 'App\Models\CoursePost') {
                    // CoursePost uses 'post_images' relation name in some contexts, but let's check standard
                    $activityable->load('post_images');
                }

                // Load postComments if the relationship exists
                if (method_exists($activityable, 'postComments')) {
                    $activityable->load('postComments');
                }

                // Load Polls for Post and CoursePost
                if (in_array($activity->activityable_type, ['App\Models\Post', 'App\Models\CoursePost'])) {
                    $activityable->load(['poll.options', 'poll.user']);

                    if ($activityable instanceof Post || $openBoardPolls->contains($activityable->id)) {
                        $activityable->load('poll.comments.user');
                    }
                }
            }

            // Load specific types
            if ($activity->activityable_type === 'App\Models\DonateRecipient' && $activity->activityable) {
                $activity->activityable->load(['reciever', 'donation']);
            }

            // Load Share comments for Share activities
            if ($activity->activityable_type === 'App\Models\Share' && $activity->activityable) {
                $activity->activityable->load([
                    'shareComments' => function ($query) {
                        $query->with('user')->latest()->limit(3);
                    },
                    'shareable.user', // Load original post and its author
                ]);
            }
        });

        return response()->json([
            'success' => true,
            'user' => new PublicUserResource($user),
            'activities' => ActivityResource::collection($activities),
            'meta' => [
                'current_page' => $activities->currentPage(),
                'last_page' => $activities->lastPage(),
                'per_page' => $activities->perPage(),
                'total' => $activities->total(),
            ],
        ]);
    }

    /**
     * Get user stats by identifier (supports ID, reference_code, personal_code, or username)
     */
    public function stats(?string $identifier = null)
    {
        // If no identifier, use auth user
        if (! $identifier) {
            $user = Auth::user();
        } else {
            $user = $this->findUserByProfileIdentifier($identifier);

            if (! $user) {
                return response()->json([
                    'success' => false,
                    'message' => 'User not found',
                ], 404);
            }
        }

        // โพสต์ = กิจกรรมที่ activityable เป็น Post หรือ CoursePost ตามนิยามเดียวกับ UserProfileResource
        // ของเดิมนับ activities ทุกแถว จึงรวมการบริจาคและยอดเข้าชมการสนับสนุนเป็น "โพสต์" ด้วย
        $levels = (Auth::check() && (int) Auth::id() === (int) $user->id) ? [1, 2, 3] : [3];
        $postsCount = $user->activities()
            ->whereHasMorph('activityable', ['App\Models\Post', 'App\Models\CoursePost'],
                function ($q) use ($levels) {
                    $q->whereIn('privacy_settings', $levels);
                }
            )->count();

        // Get friends count (ตาราง friendships) — นับเป็นจำนวนคน เพราะบางคู่ถูกบันทึกว่ายอมรับซ้ำ 2 แถว
        $friendsCount = $user->getFriendsQueryBuilder()->count();

        $data = [
            'posts' => $postsCount,
            'followers' => $user->profile->followers ?? 0,
            'following' => $user->profile->following ?? 0,
            'friends' => $friendsCount,
        ];

        // แต้มคงเหลือ เงินใน wallet และยอดผู้เข้าชม เป็นข้อมูลส่วนตัว — ส่งให้เจ้าของบัญชีเท่านั้น
        if (Auth::check() && (int) Auth::id() === (int) $user->id) {
            $data['points'] = $user->pp ?? 0;
            $data['wallet'] = $user->wallet ?? 0;
            $data['visits'] = $user->profile->visits ?? 0;
        }

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    /**
     * Get friendship status between auth user and target user (ตาราง friendships)
     */
    /**
     * GET /api/users/{identifier}/learning?status=in_progress|completed|all
     *
     * แท็บ "การเรียน" ของโปรไฟล์ — เฟส 2 shard 2.1
     *
     * D1: เห็นได้ตาม learning_visibility (ค่าเริ่ม friends) และต้องผ่าน privacy รวมด้วย
     * D8: "เรียนจบ" = course_members.completion_status === 'completed' เท่านั้น
     *     **ห้ามใช้ grade_accepted_at** เพราะคนที่ได้ F ก็มีค่านั้น (= กดรับเกรดแล้ว ไม่ใช่เรียนจบ)
     *     วันที่ที่แสดงใช้ completed_at ซึ่งถูกเขียนคู่กันเสมอทั้งเส้นรับเกรดปกติและสอบแก้
     *
     * ไม่ส่งคะแนน/เกรดใด ๆ ออกไป แม้แต่ของเจ้าของ (ผลการเรียนมีหน้าของมันเอง)
     */
    public function learning(Request $request, string $identifier)
    {
        $user = $this->findUserByProfileIdentifier($identifier);

        if (! $user) {
            return response()->json(['success' => false, 'message' => 'User not found'], 404);
        }

        $access = ProfileAccess::for(Auth::user(), $user);

        if (! $access->canSeeLearning()) {
            return response()->json([
                'success' => false,
                'message' => 'เจ้าของโปรไฟล์ไม่ได้เปิดเผยข้อมูลการเรียน',
                'code' => 'LEARNING_HIDDEN',
            ], 403);
        }

        $status = $request->query('status', 'all');
        if (! in_array($status, ['all', 'in_progress', 'completed'], true)) {
            $status = 'all';
        }

        $query = CourseMember::query()
            ->where('user_id', $user->id)
            // role 1 = นักเรียน · คอร์สที่สอนอยู่แท็บ teaching (shard 2.3) ไม่ใช่ที่นี่
            ->where('role', 1)
            // status 1 = active · status 0 คือคำขอเข้าร่วมที่ยังไม่อนุมัติ ยังไม่นับว่าเรียน
            ->where('status', 1)
            ->with(['course:id,name,logo,academy_id,status', 'course.academy:id,name,logo'])
            ->orderByDesc('id');

        if ($status === 'completed') {
            $query->where('completion_status', 'completed');
        } elseif ($status === 'in_progress') {
            $query->where('completion_status', '<>', 'completed');
        }

        $members = $query->paginate(min((int) $request->query('per_page', 12), 50));

        return response()->json([
            'success' => true,
            'status' => $status,
            'learning' => $members->through(fn (CourseMember $member) => [
                'id' => $member->id,
                'completion_status' => $member->completion_status,
                'is_completed' => $member->completion_status === 'completed',
                'completed_at' => $member->completed_at?->toDateString(),
                'course' => $member->course ? [
                    'id' => $member->course->id,
                    'name' => $member->course->name,
                    'logo' => $member->course->logo,
                    'academy' => $member->course->academy ? [
                        'id' => $member->course->academy->id,
                        'name' => $member->course->academy->name,
                        'logo' => $member->course->academy->logo,
                    ] : null,
                ] : null,
            ]),
        ]);
    }

    /**
     * GET /api/users/{identifier}/certificates
     *
     * แท็บ "ใบประกาศ" ของโปรไฟล์ — เฟส 2 shard 2.2
     *
     * D1: ใบประกาศเป็นส่วนหนึ่งของ "การเรียน" จึงใช้ประตูเดียวกับ shard 2.1
     *     (`canSeeLearning()` = ต้องผ่านทั้ง privacy รวม และ learning_visibility)
     *
     * ส่งเฉพาะใบที่ `status = issued` — draft ยังไม่ออก · revoked ถูกเพิกถอน
     * · expired หมดอายุ ไม่ควรโชว์บนโปรไฟล์ว่าเป็นผลงาน
     *
     * ไม่ส่ง `grade` / `score` / `grade_point` ออกไป แม้แต่ของเจ้าของ ตามเกณฑ์เดียว
     * กับ shard 2.1 — ใบประกาศใช้ยืนยัน "ว่าจบ" ไม่ใช่ใช้ประกาศคะแนน
     *
     * ⚠️ `verification_code` ส่งออกไปตามแผน (ข้อ 5.2) เพื่อให้กดไปหน้ายืนยันได้
     *    endpoint ยืนยันเป็น public อยู่แล้ว และตัวมันเองเปิดเผยชื่อ-คอร์ส-เกรด
     *    ใครก็ตามที่เห็นแท็บนี้จึงเห็นเกรดได้ทางอ้อม — เป็นพฤติกรรมเดิมของ
     *    `GET /api/certificates/verify/{code}` ไม่ได้เพิ่มใหม่ใน shard นี้
     */
    public function certificates(Request $request, string $identifier)
    {
        $user = $this->findUserByProfileIdentifier($identifier);

        if (! $user) {
            return response()->json(['success' => false, 'message' => 'User not found'], 404);
        }

        $access = ProfileAccess::for(Auth::user(), $user);

        if (! $access->canSeeLearning()) {
            return response()->json([
                'success' => false,
                'message' => 'เจ้าของโปรไฟล์ไม่ได้เปิดเผยข้อมูลการเรียน',
                'code' => 'LEARNING_HIDDEN',
            ], 403);
        }

        $certificates = CourseCertificate::query()
            ->where('student_id', $user->id)
            ->issued()
            ->with(['course:id,name,cover,academy_id', 'course.academy:id,name'])
            ->orderByDesc('issue_date')
            ->paginate(min((int) $request->query('per_page', 12), 50));

        return response()->json([
            'success' => true,
            'certificates' => $certificates->through(fn (CourseCertificate $certificate) => [
                'id' => $certificate->id,
                'certificate_number' => $certificate->certificate_number,
                'type' => $certificate->type,
                'type_label' => $certificate->type_label,
                'course_title' => $certificate->course_title ?: $certificate->course?->name,
                'completion_date' => $certificate->completion_date?->toDateString(),
                'issue_date' => $certificate->issue_date?->toDateString(),
                'verification_code' => $certificate->verification_code,
                'is_valid' => $certificate->isValid(),
                'course' => $certificate->course ? [
                    'id' => $certificate->course->id,
                    'name' => $certificate->course->name,
                    'cover' => $certificate->course->cover,
                    'academy' => $certificate->course->academy ? [
                        'id' => $certificate->course->academy->id,
                        'name' => $certificate->course->academy->name,
                    ] : null,
                ] : null,
            ]),
        ]);
    }

    /**
     * GET /api/users/{identifier}/teaching
     *
     * แท็บ "การสอน" ของโปรไฟล์ — เฟส 2 shard 2.3
     *
     * **ไม่มีประตูความเป็นส่วนตัว** (แผนข้อ 5.2 = "ทุกคน") ต่างจาก 2.1/2.2 โดยตั้งใจ:
     * คอร์สที่ส่งออกไปเป็น `status = 1` (เผยแพร่แล้ว) ทั้งหมด ซึ่งเปิดสาธารณะ
     * ที่หน้าคอร์สของมันเองอยู่แล้ว การตั้งประตูตรงนี้จึงเป็นแค่พิธีกรรม
     * ไม่ได้ปิดอะไรจริง · ส่วนคอร์สฉบับร่าง/เก็บถาวร ไม่ถูกส่งออกเลย
     *
     * **ใครคือ "ผู้สอน"** — รวมสองทาง ไม่ใช่แค่เจ้าของ:
     *   1. `courses.user_id` (เจ้าของคอร์ส)
     *   2. แถวใน `course_members` ที่ role 3 (teacher/assistant) หรือ 4 (admin)
     *
     * แผนเดิมเขียนไว้แค่ "คอร์สที่เป็นเจ้าของ" แต่บน dev มีครูร่วม 3 แถวที่ไม่ใช่
     * เจ้าของคอร์ส (ผู้ใช้ 288 ช่วยดูแลคอร์ส 19/20/21 ด้วย role 4) ถ้าเอาแต่เจ้าของ
     * คนนั้นจะไม่เห็นคอร์สที่ตัวเองช่วยสอนเลย — จึง union แล้ว dedupe ด้วย id
     *
     * ส่วนอีก 21 แถวที่ role 3 เป็นแถวของเจ้าของคอร์สเอง (ระบบออกให้ตอนสร้างคอร์ส)
     * ซึ่งซ้ำกับทางที่ 1 อยู่แล้ว การ union จึงต้อง distinct ไม่งั้นได้คอร์สซ้ำ
     */
    public function teaching(Request $request, string $identifier)
    {
        $user = $this->findUserByProfileIdentifier($identifier);

        if (! $user) {
            return response()->json(['success' => false, 'message' => 'User not found'], 404);
        }

        $coTaughtCourseIds = CourseMember::query()
            ->where('user_id', $user->id)
            ->whereIn('role', [3, 4])
            ->where('status', 1)
            ->pluck('course_id');

        $courses = Course::query()
            ->where('status', 1)
            ->where(function ($query) use ($user, $coTaughtCourseIds) {
                $query->where('user_id', $user->id);

                if ($coTaughtCourseIds->isNotEmpty()) {
                    $query->orWhereIn('id', $coTaughtCourseIds);
                }
            })
            // นับผู้เรียนด้วย withCount ไม่ใช่วนนับทีละคอร์ส — นับเฉพาะนักเรียนที่อนุมัติแล้ว
            ->withCount(['courseMembers as students_count' => fn ($q) => $q->where('role', 1)->where('status', 1)])
            ->with(['academy:id,name,logo'])
            ->orderByDesc('id')
            ->paginate(min((int) $request->query('per_page', 12), 50));

        return response()->json([
            'success' => true,
            'teaching' => $courses->through(fn (Course $course) => [
                'id' => $course->id,
                'name' => $course->name,
                'logo' => $course->logo,
                'cover' => $course->cover,
                'students_count' => (int) $course->students_count,
                'is_owner' => (int) $course->user_id === (int) $user->id,
                'academy' => $course->academy ? [
                    'id' => $course->academy->id,
                    'name' => $course->academy->name,
                    'logo' => $course->academy->logo,
                ] : null,
            ]),
            'academies' => $this->staffAcademies($user),
            'total_students' => (int) $this->totalStudentsTaught($user, $coTaughtCourseIds),
        ]);
    }

    /**
     * โรงเรียนที่ผู้ใช้เป็นบุคลากร (ครู/ผู้บริหาร)
     *
     * `academy_members.role` เป็น **สตริง** ('teacher' / 'admin' / 'student')
     * ไม่ใช่ตัวเลขเหมือน `course_members.role` — เคยพลาดตรงนี้มาแล้ว
     * และ `status = 2` คือ "อนุมัติแล้ว" (ไม่ใช่ 1)
     *
     * เจ้าของโรงเรียน **ไม่มีแถวใน academy_members** จึงต้อง union เข้ามาต่างหาก
     */
    private function staffAcademies(User $user): array
    {
        $staffAcademyIds = DB::table('academy_members')
            ->where('user_id', $user->id)
            ->whereIn('role', ['teacher', 'admin'])
            ->where('status', 2)
            ->pluck('academy_id');

        return Academy::query()
            ->where(function ($query) use ($user, $staffAcademyIds) {
                $query->where('user_id', $user->id);

                if ($staffAcademyIds->isNotEmpty()) {
                    $query->orWhereIn('id', $staffAcademyIds);
                }
            })
            ->orderByDesc('id')
            ->get(['id', 'name', 'logo'])
            ->map(fn (Academy $academy) => [
                'id' => $academy->id,
                'name' => $academy->name,
                'logo' => $academy->logo,
                'is_owner' => (int) $academy->user_id === (int) $user->id,
            ])
            ->all();
    }

    /**
     * ผู้เรียนรวมทุกคอร์สที่สอน — นับครั้งเดียวด้วย query เดียว
     * ไม่ใช่บวกจากหน้าที่กำลังแสดง เพราะหน้าถัดไปจะได้ยอดคนละตัว
     */
    private function totalStudentsTaught(User $user, $coTaughtCourseIds): int
    {
        return CourseMember::query()
            ->where('role', 1)
            ->where('status', 1)
            ->whereIn('course_id', Course::query()
                ->where('status', 1)
                ->where(function ($query) use ($user, $coTaughtCourseIds) {
                    $query->where('user_id', $user->id);

                    if ($coTaughtCourseIds->isNotEmpty()) {
                        $query->orWhereIn('id', $coTaughtCourseIds);
                    }
                })
                ->select('id'))
            ->count();
    }

    /**
     * GET /api/users/{identifier}/achievements
     *
     * แท็บ "ความสำเร็จ" ของโปรไฟล์ — เฟส 2 shard 2.4
     * แผนข้อ 5.2 = เห็นได้ "ทุกคน" จึงไม่มีประตูความเป็นส่วนตัว เหมือน 2.3
     *
     * 🔴 **ใช้ `xp_level` ไม่ใช่ `level`** — สองคอลัมน์นี้ควรเป็นกระจกของกันและกัน
     * (`PointsService::updateUserLevel()` เขียนพร้อมกัน) แต่บน dev มี 30 แถวที่ไม่ตรง
     * และฝั่งที่ผิดคือ `level`:
     *
     *     user 256: xp = 0 แต่ level = 61 (xp_level = 1)
     *     user 298: xp = 0 แต่ level = 31 (xp_level = 1)
     *     user 127: level = 0 ซึ่งต่ำกว่าเลเวลต่ำสุดที่มีจริง (1)
     *
     * `level_definitions` มีถึงเลเวล 50 เท่านั้น เลเวล 61 จึงไม่มีอยู่จริง
     * ถ้าอ่าน `level` โปรไฟล์จะโชว์ "เลเวล 61" ให้คนที่ยังไม่มี XP สักแต้ม
     * `UserProfileResource` กับ `FriendController` ก็อ่าน `xp_level` อยู่แล้ว
     * (ซ่อมคอลัมน์ `level` ต้องทำเป็น migration ต่างหาก อยู่นอกขอบเขต shard นี้)
     */
    public function achievements(Request $request, string $identifier)
    {
        $user = $this->findUserByProfileIdentifier($identifier);

        if (! $user) {
            return response()->json(['success' => false, 'message' => 'User not found'], 404);
        }

        $payload = [
            'success' => true,
            'level' => $this->levelSummary($user),
            'typing' => $this->typingAchievements($user),
            'streak' => $this->streakSummary($user),
        ];

        // แผนข้อ 5.2: badge แสดง "เฉพาะเมื่อตาราง badges มีข้อมูล" — ตอนนี้ว่างทั้งตาราง
        // ส่งคีย์ออกไปเลยจะทำให้หน้าเว็บต้องเดาว่าควรวาดหัวข้อว่างหรือไม่
        if (DB::table('badges')->exists()) {
            $payload['badges'] = DB::table('user_badges')
                ->join('badges', 'badges.id', '=', 'user_badges.badge_id')
                ->where('user_badges.user_id', $user->id)
                ->get(['badges.id', 'badges.name', 'badges.icon'])
                ->all();
        }

        return response()->json($payload);
    }

    /**
     * เลเวล + แถบ XP
     *
     * ⚠️ ชื่อ `xp_for_next_level` หลอก — มันคือ **ช่วง XP ของเลเวลปัจจุบัน**
     * (`xp_required` ของเลเวลถัดไป ลบของเลเวลนี้) ไม่ใช่ยอดสะสมที่ต้องไปให้ถึง
     * ดู `PointsService::updateUserLevel()` · `current_xp` คือความคืบหน้าในเลเวลนี้
     * ที่เลเวลสูงสุดค่านี้เป็น 0 → ต้องกันหารศูนย์
     */
    private function levelSummary(User $user): array
    {
        $level = max(1, (int) ($user->xp_level ?? 1));
        $definition = LevelDefinition::where('level', $level)->first();
        $span = (int) ($user->xp_for_next_level ?? 0);
        $progress = (int) ($user->current_xp ?? 0);
        $isMaxLevel = $span <= 0;

        return [
            'level' => $level,
            'name' => $definition?->name_th ?: ($definition?->name ?: "เลเวล {$level}"),
            'icon' => $definition?->icon,
            'color' => $definition?->color,
            'xp_total' => (int) ($user->xp ?? 0),
            'current_xp' => $progress,
            'xp_for_next_level' => $span,
            'progress_percent' => $isMaxLevel ? 100 : min(100, (int) round($progress * 100 / $span)),
            'is_max_level' => $isMaxLevel,
        ];
    }

    /**
     * ความสำเร็จเกมพิมพ์ดีด — ชุดเดียวที่มีข้อมูลจริง (คำนิยาม 8 รายการ)
     *
     * ส่งทั้ง 8 รายการเสมอ พร้อม `earned` เพื่อให้หน้าเว็บโชว์ "ยังไม่ได้" แบบจาง ๆ ได้
     * ส่งแค่ที่ได้แล้วจะทำให้คนที่ยังไม่ได้เห็นจอว่างโดยไม่รู้ว่ามีอะไรให้ไล่เก็บ
     *
     * ไม่ส่ง `condition` ออกไป — ในตารางเก็บเป็น JSON ที่ถูก encode ซ้อนสองชั้น
     * และเป็นกติกาภายในของเกม ไม่ใช่ข้อมูลที่โปรไฟล์ต้องเปิดเผย
     */
    private function typingAchievements(User $user): array
    {
        $earnedAt = DB::table('typing_user_achievements')
            ->where('user_id', $user->id)
            ->pluck('earned_at', 'achievement_id');

        return DB::table('typing_achievements')
            ->where('is_active', 1)
            ->orderBy('id')
            ->get(['id', 'key', 'name', 'description', 'icon', 'xp_reward'])
            ->map(fn ($achievement) => [
                'key' => $achievement->key,
                'name' => $achievement->name,
                'description' => $achievement->description,
                'icon' => $achievement->icon,
                'xp_reward' => (int) $achievement->xp_reward,
                'earned' => $earnedAt->has($achievement->id),
                'earned_at' => $earnedAt->get($achievement->id),
            ])
            ->all();
    }

    /**
     * สถิติต่อเนื่อง — แผนข้อ 5.2 ให้แสดง "เฉพาะเมื่อ > 0"
     *
     * ⚠️ บน dev ทั้ง 1,122 แถวใน `point_streaks` มี current_streak = 0 และ
     * longest_streak = 0 ทั้งหมด บล็อกนี้จึงยังไม่เคยขึ้นจริงสักครั้ง
     * (คืน null = หน้าเว็บไม่ต้องวาดหัวข้อ) — ถือว่ายังหลับอยู่ ไม่ใช่ว่าพัง
     *
     * นับ longest ด้วย ไม่ใช่แค่ current: คนที่เคยต่อเนื่อง 30 วันแล้วขาดเมื่อวาน
     * ก็ยังควรได้เครดิตของ 30 วันนั้น
     */
    private function streakSummary(User $user): ?array
    {
        $streak = DB::table('point_streaks')->where('user_id', $user->id)->first();

        if (! $streak) {
            return null;
        }

        $current = (int) $streak->current_streak;
        $longest = (int) $streak->longest_streak;

        if ($current <= 0 && $longest <= 0) {
            return null;
        }

        return [
            'current' => $current,
            'longest' => $longest,
            'last_activity_date' => $streak->last_activity_date,
        ];
    }

    /**
     * GET /api/users/{identifier}/photos
     *
     * แท็บ "รูปภาพ" ของโปรไฟล์ — เฟส 2 shard 2.5 ตาม **D3**
     *
     * D3 เคาะว่าแท็บนี้เอารูป **จากโพสต์** ไม่ใช่จากระบบอัปโหลดรูป/อัลบั้มเดิม
     * เพราะใช้ privacy ของโพสต์ได้ตรง ๆ · `/api/profile/photos` (ระบบเดิม) คงไว้
     * แต่ไม่มีปุ่มอัปโหลดบนโปรไฟล์
     *
     * **ความเป็นส่วนตัวมาจากโพสต์ ไม่ใช่จากโปรไฟล์** จึงไม่เรียก ProfileAccess เลย
     * ใช้ `Post::visibleTo()` ตัวเดียวกับฟีด (1=เฉพาะฉัน · 2=เพื่อน · 3=สาธารณะ)
     * ถ้าเขียนเงื่อนไขเองจะหลุดจากกติกาฟีดที่เคาะไว้ใน D1–D6 ทันทีที่ฝั่งนั้นแก้
     *
     * ✅ ตั้งแต่ 2026-12-28 `scopeVisibleTo()` กันโพสต์ที่ยังไม่เผยแพร่ของ **คนอื่น** ในตัวแล้ว
     * แต่มันยอมให้เจ้าของเห็นร่างของตัวเอง ส่วนแท็บนี้ไม่มีปุ่มอัปโหลด/จัดการร่าง
     * จึงคงกรอง `published()` ไว้สำหรับทุกคนรวมทั้งเจ้าของ — สโคปคือด่านกันข้อมูลรั่ว บรรทัดนี้คือกติกาของแท็บ
     *
     * ⚠️ รูปแบบ response เป็น `{success, data, meta}` ไม่เหมือนแท็บอื่นในเฟสนี้
     * เพราะ endpoint นี้ "แก้ของเดิม" ไม่ใช่ของใหม่ — `components/profile/PhotosGallery.vue`
     * อ่าน `response.data` กับ `response.meta` อยู่แล้ว การเปลี่ยนรูปแบบจะทำให้
     * หน้าที่ใช้งานได้อยู่พังทันที
     *
     * ⚠️ ทั้งระบบมี `post_images` อยู่ **1 แถว** (และตาราง `photos` เดิมมี 2)
     * แท็บนี้จึงว่างเกือบทุกโปรไฟล์ — เป็นสภาพของข้อมูล ไม่ใช่ความผิดพลาด
     */
    public function photos(Request $request, string $identifier)
    {
        $user = $this->findUserByProfileIdentifier($identifier);

        if (! $user) {
            return response()->json(['success' => false, 'message' => 'User not found'], 404);
        }

        $viewer = Auth::user();

        $visiblePostIds = Post::query()
            ->where('user_id', $user->id)
            ->published()
            ->visibleTo($viewer)
            ->select('id');

        $photos = PostImage::query()
            ->whereIn('post_id', $visiblePostIds)
            ->orderByDesc('id')
            ->paginate(min((int) $request->query('per_page', 20), 50));

        // เช็ก "ถูกใจแล้วหรือยัง" ครั้งเดียวสำหรับทั้งหน้า ไม่ใช่ถามทีละรูป
        $likedImageIds = $viewer
            ? DB::table('post_image_likes')
                ->where('user_id', $viewer->id)
                ->whereIn('post_image_id', $photos->getCollection()->pluck('id'))
                ->pluck('post_image_id')
                ->all()
            : [];

        return response()->json([
            'success' => true,
            'data' => $photos->getCollection()->map(fn (PostImage $image) => [
                'id' => $image->id,
                'post_id' => $image->post_id,
                'url' => $image->full_url,
                'thumbnail_url' => null,
                'caption' => $image->caption,
                'created_at' => $image->created_at?->toIso8601String(),
                'likes_count' => (int) $image->likes,
                'comments_count' => (int) $image->comments,
                'is_liked' => in_array($image->id, $likedImageIds, true),
            ])->all(),
            'meta' => [
                'current_page' => $photos->currentPage(),
                'last_page' => $photos->lastPage(),
                'per_page' => $photos->perPage(),
                'total' => $photos->total(),
            ],
        ]);
    }

    private function getFriendshipStatus(ProfileAccess $access): array
    {
        $status = $access->friendshipStatus();

        $labels = [
            'guest' => 'ผู้เยี่ยมชม',
            'self' => 'ตัวเอง',
            'friends' => 'เพื่อน',
            'pending_sent' => 'รอการยืนยัน',
            'pending_received' => 'รอการตอบรับ',
            'none' => 'ไม่ใช่เพื่อน',
        ];

        return ['status' => $status, 'label' => $labels[$status] ?? ''];
    }

    /**
     * Search users for transfer/mention
     */
    public function search(Request $request)
    {
        $query = $request->get('q', '');
        $limit = min((int) $request->get('limit', 10), 50);

        if (strlen($query) < 2) {
            return response()->json([
                'success' => true,
                'data' => [],
                'message' => 'Query too short',
            ]);
        }

        $currentUserId = Auth::id();

        // D9: ค้นด้วยอีเมล/เบอร์โทร และการส่งอีเมล/personal_code กลับไป
        // ทำได้เฉพาะผู้ดูแลแพลตฟอร์ม — คนทั่วไปค้นด้วยชื่อหรือรหัสอ้างอิงเท่านั้น
        // ถ้าปล่อยให้ค้นด้วยอีเมลได้ ใครก็ตามที่ล็อกอินจะเอาอีเมลไปเช็คว่าเป็นของใครได้
        $viewer = $request->user();
        $isPlatformAdmin = $viewer !== null && $viewer->isPlatformAdmin();

        $users = User::where(function ($q) use ($query, $isPlatformAdmin) {
            $q->where('name', 'like', "%{$query}%")
                ->orWhere('username', 'like', "%{$query}%")
                ->orWhere('reference_code', 'like', "%{$query}%")
                ->orWhere('personal_code', 'like', "%{$query}%");

            if ($isPlatformAdmin) {
                $q->orWhere('email', 'like', "%{$query}%")
                    ->orWhere('phone_number', 'like', "%{$query}%");
            }
        })
            ->where('id', '!=', $currentUserId) // Exclude current user
            ->select([
                'id',
                'name',
                'username',
                'email',
                'reference_code',
                'personal_code',
                'profile_photo_path',
            ])
            ->limit($limit)
            ->get()
            ->map(function ($user) use ($isPlatformAdmin) {
                $avatar = $user->profile_photo_url
                    ?: 'https://ui-avatars.com/api/?name='.urlencode($user->name).'&background=random&color=fff';

                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'username' => $user->username,
                    'reference_code' => $user->reference_code,
                    'profile_photo_url' => $avatar,
                    'avatar' => $avatar,
                ] + ($isPlatformAdmin ? [
                    'email' => $user->email,
                    'personal_code' => $user->personal_code,
                ] : []);
            });

        return response()->json([
            'success' => true,
            'data' => $users,
        ]);
    }
}
