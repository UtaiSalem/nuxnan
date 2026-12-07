<?php

namespace App\Http\Middleware;

use App\Models\Course;
use App\Models\CoursePost;
use App\Models\CoursePostComment;
use App\Models\CoursePostImage;
use App\Models\CoursePostImageComment;
use App\Services\Feed\CourseBoardAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCourseBoardAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated'], 401);
        }

        // Resolve locally: scalar share-controller arguments must remain scalars.
        $resolve = function (string $name, string $model) use ($request) {
            $value = $request->route($name);

            return $value instanceof $model ? $value : $model::find($value);
        };
        $course = $resolve('course', Course::class);
        abort_unless($course, 404);
        $post = $request->route('course_post') !== null ? $resolve('course_post', CoursePost::class) : null;
        if ($request->route('course_post') !== null) {
            abort_unless($post && (int) $post->course_id === (int) $course->id, 404);
        }

        $ownsPost = $post && (int) $post->user_id === (int) $user->id;
        if (! $ownsPost && ! CourseBoardAccess::canEnter($user, $course)) {
            return response()->json([
                'success' => false,
                'code' => 'course_members_only',
                'message' => 'กระดานนี้เฉพาะสมาชิกรายวิชา',
                'can_request_join' => true,
            ], 403);
        }
        if ($post) {
            abort_unless(CourseBoardAccess::canSeePost($user, $post), 404);
        }
        $image = null;
        if ($request->route('image') !== null) {
            $image = $resolve('image', CoursePostImage::class);
            abort_unless($image && $post && (int) $image->course_post_id === (int) $post->id, 404);
        }
        if ($request->route('comment') !== null) {
            $comment = $resolve('comment', $image ? CoursePostImageComment::class : CoursePostComment::class);
            abort_unless($comment && ($image
                ? (int) $comment->course_post_image_id === (int) $image->id
                : $post && (int) $comment->course_post_id === (int) $post->id), 404);
        }
        $request->attributes->set('course_board_admin', CourseBoardAccess::isAdmin($user, $course));

        return $next($request);
    }
}
