<?php

namespace App\Services\Feed;

use App\Models\Course;
use Illuminate\Http\Request;

final class CourseMemberPrivacy
{
    private function __construct(
        public readonly ?int $viewerId,
        public readonly bool $isAdmin,
        public readonly bool $canEnter,
    ) {}

    public static function for(Request $request, int $courseId): self
    {
        $viewer = $request->user();
        $viewerId = $viewer ? (int) $viewer->id : null;
        $key = "cmp:{$viewerId}:{$courseId}";

        if ($request->attributes->has($key)) {
            return $request->attributes->get($key);
        }

        $isAdmin = false;
        $canEnter = false;
        if ($viewer && ($course = Course::find($courseId))) {
            $isAdmin = CourseBoardAccess::isAdmin($viewer, $course);
            $canEnter = $isAdmin || $course->isApprovedMember($viewer);
        }

        $privacy = new self($viewerId, $isAdmin, $canEnter);
        $request->attributes->set($key, $privacy);

        return $privacy;
    }

    public function canSeePrivate(?int $memberUserId): bool
    {
        return $this->isAdmin || ($this->viewerId !== null && $memberUserId === $this->viewerId);
    }
}
