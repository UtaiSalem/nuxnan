<?php

namespace App\Http\Resources\Learn\Course\members;

use App\Http\Resources\PublicUserResource;
use App\Http\Resources\UserResource;
use App\Services\Feed\CourseMemberPrivacy;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CourseMemberResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $canSeePrivate = CourseMemberPrivacy::for($request, (int) $this->course_id)->canSeePrivate($this->user_id);

        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'course_id' => $this->course_id,
            'user' => $canSeePrivate ? new UserResource($this->user)
                : ($this->relationLoaded('user') && $this->user ? new PublicUserResource($this->user) : null),
            'member_name' => $this->member_name,
            'member_email' => $canSeePrivate ? $this->member_email : null,
            'group' => $this->group,
            'access_expiry_date' => $this->access_expiry_date,
            'completion_date' => $this->completion_date,
            'enrollment_date' => $this->enrollment_date,
            'grade_progress' => $this->getCalculatedGrade() ?? $this->grade_progress,
            'group_id' => $this->group_id,
            'achieved_score' => (float) ($this->achieved_score ?? 0),
            'bonus_points' => (float) ($this->bonus_points ?? 0),
            'external_score_points' => (float) ($this->external_score_points ?? 0),
            'total_earned_score' => (float) $this->getTotalAchievedScore(),
            'total_max_score' => (float) ($this->course->total_score ?? 0),
            'score_percentage' => (float) $this->getPercentageScore(),
            'notes_comments' => $this->notes_comments,
            'order_number' => $this->order_number,
            'member_code' => $this->member_code,

            // Grading Fields
            'draft_total_score' => (float) $this->draft_percentage,
            'draft_grade' => $this->draft_grade,
            'draft_grade_point' => (float) $this->draft_grade_point,
            'final_total_score' => (float) $this->final_percentage,
            'final_grade' => $this->final_grade,
            'final_grade_point' => (float) $this->final_grade_point,
            'grade_accepted_at' => $this->grade_accepted_at,
            'completion_status' => $this->completion_status,
            'completed_at' => $this->completed_at,

            // Effective identity fields (fallback to resolved data if not set on member)
            'effective_member_name' => $this->member_name ?? ($this->identity_data['member_name'] ?? $this->user->name),
            'effective_member_code' => $this->member_code ?? ($this->identity_data['member_code'] ?? null),
            'effective_order_number' => $this->order_number ?? ($this->identity_data['order_number'] ?? null),
            'identity_source' => $this->identity_data['source'] ?? 'unknown',

            'role' => $this->role,
            'status' => $this->status,
            'course_member_status' => $this->course_member_status,
            'group_member_status' => $this->group_member_status,
            'last_accessed_tab' => $this->last_accessed_tab ?? 0,
            'last_viewed_group_id' => $this->last_viewed_group_id ?? 0,
            'last_accessed_at' => $this->last_accessed_at,
            'updated_at' => $this->updated_at,
            'created_at' => $this->created_at,
            'grade_name' => $this->getGradeName(),

            // Eligibility fields — populated by controller batch-compute (no N+1)
            'can_take_exam' => $canSeePrivate ? ($this->eligibility_data['can_take_exam'] ?? null) : null,
            'eligibility_status' => $canSeePrivate ? ($this->eligibility_data['eligibility_status'] ?? null) : null,
            'absence_percent' => $canSeePrivate ? ($this->eligibility_data['attendance_stats']['absence_rate'] ?? null) : null,
            'eligibility_unlocked_at' => $canSeePrivate ? ($this->eligibility_unlocked_at ?? null) : null,
            'unlock_options' => $canSeePrivate && ($this->eligibility_data['can_take_exam'] ?? null) === false
                                            ? ($this->eligibility_data['unlock_options'] ?? null)
                                            : null,
        ];
    }
}
