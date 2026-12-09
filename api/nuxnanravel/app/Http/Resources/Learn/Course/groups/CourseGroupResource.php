<?php

namespace App\Http\Resources\Learn\Course\groups;

use App\Services\Feed\CourseMemberPrivacy;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class CourseGroupResource extends JsonResource
{
    /**
     * Generate avatar URL for a user
     */
    private function getAvatarUrl($user): string
    {
        if (! $user) {
            return 'https://ui-avatars.com/api/?name=User&color=7F9CF5&background=EBF4FF';
        }

        if ($user->profile_photo_path) {
            // Check if it's already a full URL (e.g., Google profile photo)
            if (filter_var($user->profile_photo_path, FILTER_VALIDATE_URL)) {
                return $user->profile_photo_path;
            }

            // Local storage path - prepend backend URL
            return url(Storage::url($user->profile_photo_path));
        }

        // Fallback to UI Avatars
        return 'https://ui-avatars.com/api/?name='.urlencode($user->name ?? 'User').'&color=7F9CF5&background=EBF4FF';
    }

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        // Use 'members' relationship which points to CourseMember model
        $groupMembers = $this->members;
        $privacy = CourseMemberPrivacy::for($request, (int) $this->course_id);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'image_url' => $this->image_url,
            'privacy' => $this->privacy,
            'color' => $this->color ?? '#3B82F6',
            'max_members' => $this->max_members,
            'auto_accept_member' => $this->auto_accept_member,
            'sort_order' => $this->sort_order,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'members_count' => $groupMembers->count(),
            'members' => $privacy->canEnter ? $groupMembers->map(function ($member) use ($privacy) {
                $user = $member->user;
                $avatarUrl = $this->getAvatarUrl($user);
                $canSeePrivate = $privacy->canSeePrivate($member->user_id);

                return [
                    'id' => $member->id,  // course_member_id
                    'course_id' => $member->course_id,
                    'group_id' => $member->group_id,
                    'user_id' => $member->user_id,
                    'member_name' => $member->member_name,
                    'member_code' => $member->member_code,
                    'order_number' => $member->order_number,
                    'achieved_score' => $member->achieved_score ?? 0,
                    'bonus_points' => $member->bonus_points ?? 0,
                    'role' => $member->role,
                    'status' => $member->status,
                    'course_member_status' => $member->course_member_status,
                    // สถานะสิทธิ์สอบที่คำนวณสด — แปะมาจาก CourseGroupController::attachLiveEligibility()
                    'eligibility_status' => $canSeePrivate ? $member->live_eligibility_status : null,
                    'absence_percent' => $canSeePrivate ? $member->live_absence_percent : null,
                    'user' => $user ? [
                        'id' => $user->id,
                        'name' => $user->name,
                        'avatar' => $avatarUrl,
                        ...($canSeePrivate ? ['email' => $user->email] : []),
                    ] : null,
                    'avatar' => $avatarUrl,
                    'name' => $member->member_name ?? $user?->name ?? 'Unknown User',
                    'group' => [
                        'id' => $this->id,
                        'name' => $this->name,
                    ],
                ];
            }) : [],
            'groupMemberOfAuth' => $groupMembers->where('user_id', auth()->id())->first(),
        ];
    }
}
