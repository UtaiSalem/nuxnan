<?php

namespace App\Http\Controllers\Api\Learn\Course\posts;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CoursePost;
use App\Models\CoursePostImage;
use App\Services\ReactionPointsService;
use Illuminate\Http\Request;

class CoursePostImageController extends Controller
{
    /** หน้านี้บังคับให้มีมากกว่า 24 แต้มทุกปุ่ม */
    private const MINIMUM_BALANCE = 25;

    public function __construct(private ReactionPointsService $reactionPoints) {}

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        //
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(CoursePostImage $coursePostImage)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(CoursePostImage $coursePostImage)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, CoursePostImage $coursePostImage)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(CoursePostImage $coursePostImage)
    {
        //
    }

    // toggle like image
    public function toggleLike(Course $course, CoursePost $course_post, CoursePostImage $image)
    {
        $userId = auth()->id();

        try {
            $result = $this->reactionPoints->toggle(
                'like', auth()->user(), $course_post->user, 'course_post_image', $image->id,
                isReacted: fn () => $image->postImageLikes()->where('user_id', $userId)->exists(),
                apply: function (bool $undo) use ($image, $userId) {
                    $image->postImageLikes()->toggle($userId);
                    $undo ? $image->decrement('likes') : $image->increment('likes');
                },
                minimumBalance: self::MINIMUM_BALANCE,
            );

            if (! $result['ok']) {
                return response()->json([
                    'success' => false,
                    'message' => 'You do not have enough points to like this post. / คุณไม่มีพ้อยท์เพียงพอในการกดถูกใจโพสต์นี้ กรุณาสะสมแต้มเพิ่มเติม',
                ]);
            }

            return response()->json([
                'success' => true,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error: '.$e->getMessage(),
            ], 404);
        }
    }

    // toggle dislike image
    public function toggleDislike(Course $course, CoursePost $course_post, CoursePostImage $image)
    {
        $userId = auth()->id();

        try {
            $result = $this->reactionPoints->toggle(
                'dislike', auth()->user(), $course_post->user, 'course_post_image', $image->id,
                isReacted: fn () => $image->postImageDislikes()->where('user_id', $userId)->exists(),
                apply: function (bool $undo) use ($image, $userId) {
                    $image->postImageDislikes()->toggle($userId);
                    $undo ? $image->decrement('dislikes') : $image->increment('dislikes');
                },
                minimumBalance: self::MINIMUM_BALANCE,
            );

            if (! $result['ok']) {
                return response()->json([
                    'success' => false,
                    'message' => 'You do not have enough points to dislike this post. / คุณไม่มีพ้อยท์เพียงพอในการกดไม่ถูกใจโพสต์นี้ กรุณาสะสมแต้มเพิ่มเติม',
                ]);
            }

            return response()->json([
                'success' => true,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error: '.$e->getMessage(),
            ], 404);
        }
    }
}
