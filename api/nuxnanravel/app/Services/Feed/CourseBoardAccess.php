<?php

namespace App\Services\Feed;

use App\Models\Course;
use App\Models\CoursePost;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class CourseBoardAccess
{
    public static function isAdmin(User $u, Course $c): bool
    {
        return $u->can('manage', $c);
    }

    public static function canEnter(User $u, Course $c): bool
    {
        return self::isAdmin($u, $c) || $c->isApprovedMember($u);
    }

    public static function canSeePost(User $u, CoursePost $p): bool
    {
        $course = Course::find($p->course_id);
        if (! $course) {
            return false;
        }

        return self::isAdmin($u, $course)
            || (((int) $p->user_id === (int) $u->id || self::canEnter($u, $course))
                && CoursePost::whereKey($p->id)->visibleTo($u)->exists());
    }

    public static function canPostToGroup(User $u, Course $c, ?int $groupId): bool
    {
        if ($groupId === null) {
            return self::canEnter($u, $c);
        }
        if (self::isAdmin($u, $c)) {
            return true;
        }

        return $c->isApprovedMember($u) && (
            DB::table('course_group_members')->where('user_id', $u->id)->where('group_id', $groupId)->where('request_status', 'approved')->exists()
            || DB::table('course_members')->where('course_id', $c->id)->where('user_id', $u->id)->where('group_id', $groupId)->exists()
        );
    }
}
