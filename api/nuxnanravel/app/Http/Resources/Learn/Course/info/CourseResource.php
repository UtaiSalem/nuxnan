<?php

namespace App\Http\Resources\Learn\Course\info;

use App\Http\Resources\Learn\Academy\AcademyResource;
use App\Http\Resources\Learn\Course\assignments\AssignmentResource;
use App\Http\Resources\PublicUserResource;
use App\Models\CourseInvitation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CourseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user' => $this->user ? new PublicUserResource($this->user) : null,
            'academy' => $this->academy ? new AcademyResource($this->academy) : null,
            'name' => $this->name,
            'slug' => $this->slug,
            'code' => $this->code,
            'semester' => $this->semester,
            'academic_year' => $this->academic_year,
            'description' => $this->description,
            'logo' => $this->logo_url,
            'cover' => $this->cover_url,
            'header' => $this->cover_header,
            'subheader' => $this->cover_subheader,
            'duration' => $this->duration,
            'start_date' => $this->start_date,
            'end_date' => $this->end_date?->copy()->setTimezone(config('app.timezone'))->toIso8601String(),
            'tuition_fees' => $this->tuition_fees,
            'price' => $this->price,
            'discount' => $this->discount,
            'points' => $this->points,
            'credit_units' => $this->credit_units,
            'hours_per_week' => $this->hours_per_week,
            'semester' => $this->semester,
            'academic_year' => $this->academic_year,
            'hours' => $this->duration ?? $this->hours_per_week ?? 0,
            'category' => $this->category,
            'instructor' => $this->instructor,
            'capacity' => $this->capacity,
            'enrolled_students' => $this->course_members_count ?? $this->enrolled_students,
            'lessons' => $this->whenLoaded('courseLessons', function () {
                return $this->courseLessons->map(fn ($l) => [
                    'id' => $l->id,
                    'title' => $l->title,
                    'order' => $l->order,
                    'status' => $l->status,
                    'min_read' => $l->min_read,
                    'topics_count' => $l->topics_count ?? 0,
                    'topics' => $l->relationLoaded('topics')
                        ? $l->topics->map(fn ($t) => [
                            'id' => $t->id,
                            'title' => $t->title,
                        ])->all()
                        : [],
                    'progress' => $l->relationLoaded('progress') ? $l->progress : [],
                ])->all();
            }, $this->course_lessons_count ?? $this->lessons),
            'assignments' => $this->whenLoaded('courseAssignments', function () {
                return AssignmentResource::collection($this->courseAssignments);
            }),
            'assignments_count' => $this->course_assignments_count ?? $this->assignments,
            'quizzes' => $this->quizzes,
            'quizzes_count' => $this->course_quizzes_count ?? $this->quizzes,
            'groups' => $this->groups,
            'class_schedule' => $this->class_schedule,
            'prerequisites' => $this->prerequisites,
            'course_materials' => $this->course_materials,
            'status' => $this->status,
            'location' => $this->location,
            'is_favorited' => $this->when(isset($this->favorites), function () {
                return $this->favorites->isNotEmpty();
            }, fn () => $this->is_favorited),
            'accreditation' => $this->accreditation,
            'accreditation_body' => $this->accreditation_body,
            'level' => $this->level,
            'education_level' => $this->education_level,
            'education_year' => $this->education_year,
            'rating' => $this->rating,
            'syllabus' => $this->syllabus,
            'certificate' => $this->certificate,
            'isMember' => $this->when(isset($this->courseMembers), function () {
                return $this->courseMembers->where('user_id', auth()->guard('api')->id())->where('status', 1)->isNotEmpty();
            }, fn () => $this->isMember(auth()->guard('api')->user())),
            'member_status' => $this->when(isset($this->courseMembers), function () {
                $member = $this->courseMembers->where('user_id', auth()->guard('api')->id())->first();

                return $member?->course_member_status;
            }, fn () => $this->member_status($this->id)), // Course member status
            'lessons_count' => $this->course_lessons_count ?? $this->lessons,
            'course_lessons_count' => $this->course_lessons_count ?? $this->lessons,
            'isCourseAdmin' => (function () {
                $viewer = auth()->guard('api')->user();
                if (! $viewer) {
                    return false;
                }
                if (isset($this->courseMembers)) {
                    if ($this->user_id === $viewer->id || $viewer->isSuperAdmin()) {
                        return true;
                    }

                    return $this->courseMembers
                        ->where('user_id', $viewer->id)
                        ->where('role', 4)
                        ->where('status', 1)
                        ->isNotEmpty();
                }

                return $this->isAdmin($viewer);
            })(),
            'total_score' => $this->total_score,
            'setting' => $this->courseSettings,
            'auth_role' => $this->when(auth()->guard('api')->check(), function () {
                if ($this->user_id == auth()->guard('api')->id()) {
                    return 4;
                }
                $member = $this->courseMembers->where('user_id', auth()->guard('api')->id())->first();

                return $member?->role;
            }),
            'auth_progress' => $this->when(auth()->guard('api')->check(), function () {
                $member = $this->courseMembers->where('user_id', auth()->guard('api')->id())->first();
                // Reuse the course already in hand so getPercentageScore() (which reads
                // $member->course->total_score) doesn't lazy-load courses per row.
                $member?->setRelation('course', $this->resource);

                return $member?->getPercentageScore() ?? 0;
            }),
            'saleable' => $this->saleable,
            'is_for_marketplace' => $this->is_for_marketplace,
            'price_points' => $this->price_points,
            'price_type' => $this->price_type,
            'max_absence_percent' => $this->max_absence_percent,
            'min_sessions_for_eligibility_check' => $this->min_sessions_for_eligibility_check,
            'allow_unlock_by_appeal' => $this->allow_unlock_by_appeal,
            'allow_unlock_by_points' => $this->allow_unlock_by_points,
            'unlock_points_cost' => $this->unlock_points_cost,
            'allow_unlock_by_reading' => $this->allow_unlock_by_reading,
            'unlock_reading_minutes' => $this->unlock_reading_minutes,
            'allow_self_unlock' => $this->allow_self_unlock,
            'is_enrollment_open' => $this->lifecycleState()->isEnrollmentOpen(),
            'lifecycle_state' => $this->lifecycleState()->value,
            'finalization_status' => $this->finalization_status,
            'finalized_at' => $this->finalized_at,
            'total_sales' => $this->total_sales,
            'is_owned' => $this->when(auth()->guard('api')->check(), function () {
                $viewer = auth()->guard('api')->user();
                if ($this->user_id === $viewer->id) {
                    return false;
                }
                if ($this->relationLoaded('clonedCourses')) {
                    return $this->clonedCourses
                        ->where('user_id', $viewer->id)
                        ->isNotEmpty();
                }

                return $viewer->courses()
                    ->where('source_course_id', $this->id)
                    ->exists();
            }),
            'enrollment_status' => $this->when(auth()->guard('api')->check(), function () {
                $member = $this->courseMembers
                    ->where('user_id', auth()->guard('api')->id())
                    ->first();

                return $member
                    ? [
                        'is_member' => true,
                        'status' => match ((int) $member->course_member_status) {
                            1 => 'active',
                            0 => 'pending',
                            default => 'unknown',
                        },
                        'enrolled_at' => $member->enrollment_date,
                    ]
                    : ['is_member' => false, 'status' => null, 'enrolled_at' => null];
            }),
            'pending_invitation' => $this->when(auth()->guard('api')->check(), function () {
                $viewerId = auth()->guard('api')->id();
                if ($this->relationLoaded('courseInvitations')) {
                    return $this->courseInvitations
                        ->where('invitee_id', $viewerId)
                        ->where('status', 'pending')
                        ->first();
                }

                return CourseInvitation::where('course_id', $this->id)
                    ->where('invitee_id', $viewerId)
                    ->where('status', 'pending')
                    ->first();
            }),
        ];
    }
}
