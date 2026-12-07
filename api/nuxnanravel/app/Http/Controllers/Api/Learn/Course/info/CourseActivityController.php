<?php

namespace App\Http\Controllers\Api\Learn\Course\info;

use App\Http\Controllers\Controller;
use App\Http\Resources\Learn\Academy\AcademyResource;
use App\Http\Resources\Learn\Course\groups\CourseGroupResource;
use App\Http\Resources\Learn\Course\info\CourseResource;
use App\Http\Resources\Learn\Course\members\CourseMemberResource;
use App\Http\Resources\Play\ActivityResource;
use App\Models\Activity;
use App\Models\Course;
use App\Models\CourseGroup;
use App\Models\CoursePost;
use App\Models\RecentlyViewedCourse;
use App\Services\Feed\CourseBoardAccess;
use App\Services\Feed\CourseMemberPrivacy;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Storage;

class CourseActivityController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('auth:api'),
        ];
    }

    public function index(Course $course)
    {

        try {

            // Record recently viewed
            if (auth()->check()) {
                RecentlyViewedCourse::updateOrInsert(
                    ['user_id' => auth()->id(), 'course_id' => $course->id],
                    ['updated_at' => now()]
                );
            }

            $privacy = CourseMemberPrivacy::for(request(), (int) $course->id);
            $isBoardAdmin = $privacy->isAdmin;
            $isCourseAdmin = $course->isAdmin(auth()->user());
            $cma = $course->courseMembers()->where('user_id', auth()->id())->first();
            $course->loadMissing(['user', 'academy', 'courseSettings', 'courseLessons' => function ($query) {
                $query->select('id', 'course_id', 'title', 'order', 'status', 'min_read')
                    ->withCount('topics')
                    ->with([
                        'topics' => function ($q) {
                            $q->select('id', 'lesson_id', 'title', 'status')
                                ->orderBy('id');
                        },
                        'progress' => function ($q) {
                            $q->where('user_id', auth()->id());
                        },
                    ])
                    ->orderBy('order', 'asc');
            }]);
            $course->loadCount(['courseLessons', 'courseMembers', 'courseAssignments', 'courseQuizzes']);
            $coursesResource = new CourseResource($course);

            // Get course groups with eager loaded members and users
            $courseGroups = CourseGroup::where('course_id', $course->id)
                ->with(['members.user'])
                ->withCount('course_group_members')
                ->get();

            // Get ungrouped members (no group assigned, exclude admins role=4)
            $ungroupedMembers = $course->courseMembers()
                ->whereNull('group_id')
                ->where('role', '!=', 4)
                ->with('user')
                ->orderBy('order_number')
                ->get();

            $activities = Activity::whereHasMorph('activityable', [CoursePost::class], function ($query) use ($course) {
                $query->where('course_id', $course->id);
                $user = auth()->user();
                if (! CourseBoardAccess::canEnter($user, $course)) {
                    $query->whereRaw('1 = 0');
                } elseif (! CourseBoardAccess::isAdmin($user, $course)) {
                    $query->visibleTo($user);
                }
            })->latest()->paginate();

            return response()->json([
                'success' => true,
                'academy' => $course->academy ? new AcademyResource($course->academy) : null,
                'course' => $coursesResource,
                'isCourseAdmin' => $isCourseAdmin,
                'isBoardAdmin' => $isBoardAdmin,
                'courseMemberOfAuth' => $cma ? new CourseMemberResource($cma) : null,
                'courseGroups' => CourseGroupResource::collection($courseGroups),
                'ungroupedMembers' => $privacy->canEnter ? $ungroupedMembers->map(function ($member) use ($privacy) {
                    $user = $member->user;
                    $canSeePrivate = $privacy->canSeePrivate($member->user_id);
                    $avatarUrl = $user
                        ? ($user->profile_photo_path
                            ? (filter_var($user->profile_photo_path, FILTER_VALIDATE_URL)
                                ? $user->profile_photo_path
                                : url(Storage::url($user->profile_photo_path)))
                            : 'https://ui-avatars.com/api/?name='.urlencode($user->name ?? 'User').'&color=7F9CF5&background=EBF4FF')
                        : 'https://ui-avatars.com/api/?name=User&color=7F9CF5&background=EBF4FF';

                    return [
                        'id' => $member->id,
                        'course_id' => $member->course_id,
                        'group_id' => null,
                        'user_id' => $member->user_id,
                        'member_name' => $member->member_name,
                        'member_code' => $member->member_code,
                        'order_number' => $member->order_number,
                        'achieved_score' => $member->achieved_score ?? 0,
                        'bonus_points' => $member->bonus_points ?? 0,
                        'role' => $member->role,
                        'status' => $member->status,
                        'enrollment_date' => $member->enrollment_date,
                        'last_activity_at' => $member->last_accessed_at,
                        'lessons_completed' => $member->lessons_completed ?? 0,
                        'attendance_rate' => $canSeePrivate ? ($member->attendance_rate ?? 0) : null,
                        'user' => $user ? [
                            'id' => $user->id,
                            'name' => $user->name,
                            'avatar' => $avatarUrl,
                            ...($canSeePrivate ? ['email' => $user->email] : []),
                        ] : null,
                        'avatar' => $avatarUrl,
                        'name' => $member->member_name ?? $user?->name ?? 'Unknown User',
                        'group' => null,
                    ];
                }) : [],
                'activities' => ActivityResource::collection($activities),
            ]);
        } catch (\Exception $e) {
            \Log::error('CourseActivityController@index: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'เกิดข้อผิดพลาดในการโหลดข้อมูลรายวิชา',
                'error' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }

    public function getActivities(Course $course)
    {
        $activities = Activity::whereHasMorph('activityable', [CoursePost::class], function ($query) use ($course) {
            $query->where('course_id', $course->id);
            $user = auth()->user();
            if (! CourseBoardAccess::canEnter($user, $course)) {
                $query->whereRaw('1 = 0');
            } elseif (! CourseBoardAccess::isAdmin($user, $course)) {
                $query->visibleTo($user);
            }
        })->latest()->paginate();

        return response()->json([
            'success' => true,
            'activities' => ActivityResource::collection($activities),
        ]);
    }

    public function test_get_data(Course $course)
    {
        return response()->json([
            'success' => true,
            'message' => 'Test route works fine',
            'data' => CourseGroup::where('course_id', $course->id)->get(),
        ]);
    }
}
