<?php

namespace App\Services\Feed;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class FeedAudience
{
    /**
     * @param  int[]  $friendIds
     * @param  int[]  $blockedIds
     * @param  int[]  $courseIds
     * @param  int[]  $adminCourseIds
     * @param  int[]  $groupIds
     * @param  int[]  $academyIds
     */
    private function __construct(
        public readonly int $viewerId,
        public readonly array $friendIds,
        public readonly array $blockedIds,
        public readonly array $courseIds,
        public readonly array $adminCourseIds,
        public readonly array $groupIds,
        public readonly array $academyIds,
    ) {}

    public static function for(User $viewer): self
    {
        $viewerId = (int) $viewer->id;
        $friendIds = $viewer->getFriendsQueryBuilder()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $blockedIds = DB::table('friendships')->where('status', 'blocked')
            ->where('sender_type', User::class)->where('recipient_type', User::class)
            ->where(fn ($q) => $q->where('sender_id', $viewerId)->orWhere('recipient_id', $viewerId))
            ->get(['sender_id', 'recipient_id'])
            ->map(fn ($row) => (int) ((int) $row->sender_id === $viewerId ? $row->recipient_id : $row->sender_id))
            ->unique()->values()->all();

        $memberships = DB::table('course_members')->where('user_id', $viewerId)
            ->get(['course_id', 'course_member_status', 'role', 'status', 'group_id']);
        $adminCourseIds = DB::table('courses')
            ->where(fn ($q) => $q->where('user_id', $viewerId)->orWhere('instructor_id', $viewerId))
            ->pluck('id')->merge($memberships->filter(fn ($row) => (int) $row->role === 4 && (int) $row->status === 1)->pluck('course_id'))
            ->map(fn ($id) => (int) $id)->unique()->values()->all();
        $courseIds = $memberships->where('course_member_status', 1)->pluck('course_id')->merge($adminCourseIds)
            ->map(fn ($id) => (int) $id)->unique()->values()->all();
        $groupIds = DB::table('course_group_members')->where('user_id', $viewerId)->where('request_status', 'approved')
            ->pluck('group_id')->merge($memberships->whereNotNull('group_id')->pluck('group_id'))
            ->map(fn ($id) => (int) $id)->unique()->values()->all();
        $academyIds = DB::table('academy_members')->select('academy_id')->where('user_id', $viewerId)->where('status', 2)
            ->union(DB::table('academies')->select('id')->where('user_id', $viewerId))
            ->pluck('academy_id')->map(fn ($id) => (int) $id)->all();

        return new self($viewerId, $friendIds, $blockedIds, $courseIds, $adminCourseIds, $groupIds, $academyIds);
    }

    public function coMemberIdsQuery(): Builder
    {
        return DB::table('academy_members')->select('user_id')->whereIn('academy_id', $this->academyIds)->where('status', 2)
            ->union(DB::table('academies')->select('user_id')->whereIn('id', $this->academyIds))
            ->union(DB::table('course_members')->select('user_id')->whereIn('course_id', $this->courseIds)
                ->where(fn ($q) => $q->where('course_member_status', 1)
                    ->orWhere(fn ($admin) => $admin->where('role', 4)->where('status', 1))))
            ->union(DB::table('courses')->select('user_id')->whereIn('id', $this->courseIds))
            ->union(DB::table('courses')->select('instructor_id as user_id')->whereIn('id', $this->courseIds));
    }
}
