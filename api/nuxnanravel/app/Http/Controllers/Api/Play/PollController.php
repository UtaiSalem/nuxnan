<?php

namespace App\Http\Controllers\Api\Play;

use App\Enums\ActivityType;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdatePollRequest;
use App\Http\Resources\Play\ActivityResource;
use App\Http\Resources\Play\PollResource;
use App\Models\Activity;
use App\Models\CoursePost;
use App\Models\Poll;
use App\Models\Post;
use App\Models\User;
use App\Rules\PollPrizeCoversVoters;
use App\Services\CoursePostService;
use App\Services\PointsService;
use App\Services\PostService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PollController extends Controller
{
    public function __construct(private PointsService $points) {}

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
     * Creates a standalone Poll with its own Activity.
     */
    public function store(Request $request)
    {
        $request->validate([
            'question' => 'required|string|min:5|max:500',
            'options' => 'required|array|min:2|max:6',
            'options.*' => 'required|string|max:100',
            'duration' => 'required|integer|min:1|max:720',
            'points_pool' => ['integer', 'min:0', new PollPrizeCoversVoters('max_votes')],
            'max_votes' => 'integer|min:1',
            'privacy_settings' => 'integer|in:1,2,3',
        ]);

        $user = auth()->user();
        $pollPointsPool = (int) $request->input('points_pool', 0);
        $totalPointsNeeded = 180 + $pollPointsPool;

        $insufficient = fn () => response()->json([
            'success' => false,
            'message' => "คุณมีแต้มสะสมไม่พอ (ต้องการ {$totalPointsNeeded} แต้ม)",
        ], 403);
        if ($user->pp < $totalPointsNeeded) {
            return $insufficient();
        }

        try {
            DB::beginTransaction();

            // ล็อกบัญชีแล้วเช็กยอดล่าสุดอีกครั้ง แต้มจึงพอหักแน่นอนตอนท้าย
            if (User::whereKey($user->id)->lockForUpdate()->firstOrFail()->pp < $totalPointsNeeded) {
                DB::rollBack();

                return $insufficient();
            }

            $maxVotes = (int) $request->input('max_votes', Poll::DEFAULT_MAX_VOTES);
            $pointsPerVote = $pollPointsPool > 0 ? floor($pollPointsPool / $maxVotes) : 0;
            $duration = (int) $request->input('duration', 24);

            $poll = Poll::create([
                'user_id' => $user->id,
                'title' => $request->input('question'),
                'description' => $request->input('description'),
                'start_date' => now(),
                'end_date' => now()->addHours($duration),
                'is_active' => true,
                'is_public' => $request->input('privacy_settings', 3) == 3,
                'max_votes' => $maxVotes,
                'points_pool' => $pollPointsPool,
                'points_per_vote' => $pointsPerVote,
                'points_distributed' => 0,
            ]);

            $options = $request->input('options', []);
            foreach ($options as $index => $optionText) {
                if (trim($optionText)) {
                    $poll->options()->create([
                        'text' => trim($optionText),
                        'position' => $index,
                    ]);
                }
            }

            $activity = new Activity;
            $activity->user_id = $user->id;
            $activity->activity_type = ActivityType::CREATE_POLL->value;
            $activity->activityable()->associate($poll);
            $activity->save();

            $this->points->spend($user, 180, 'poll_create', $poll->id, 'สร้างโพล', allowSuspended: true);
            if ($pollPointsPool > 0) {
                $this->points->spend($user, $pollPointsPool, 'poll_points_pool', $poll->id, 'แต้มรางวัลสำหรับผู้โหวตโพล', allowSuspended: true);
            }

            DB::commit();

            $poll->load(['user', 'options']);

            // Refresh the activity from database to ensure activityable_type is set correctly
            // Then eager load with nested relationships for Poll
            $activity = Activity::with([
                'user',
                'activityable.user',
                'activityable.options',
            ])->find($activity->id);

            return response()->json([
                'success' => true,
                'message' => 'สร้างโพลสำเร็จ!',
                'poll' => new PollResource($poll),
                'activity' => new ActivityResource($activity),
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'ไม่สามารถสร้างโพลได้: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Display the specified resource.
     */
    public function show(Poll $poll)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Poll $poll)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdatePollRequest $request, Poll $poll)
    {
        //
    }

    /**
     * เจ้าของปิดโพลก่อนเวลา แต้มรางวัลที่แจกไม่หมดไม่คืน เหมือนโพลที่หมดเวลาเอง
     */
    public function close(Poll $poll)
    {
        if ($poll->user_id !== auth()->id()) {
            return response()->json([
                'success' => false,
                'message' => 'เฉพาะเจ้าของโพลเท่านั้นที่ปิดโพลได้',
            ], 403);
        }

        // เงื่อนไขอยู่ในคำสั่งเดียวกับการเขียน โพลที่จบไปแล้วจึงไม่ถูกเลื่อนเวลาปิด
        Poll::whereKey($poll->id)->where('end_date', '>', now())->update(['end_date' => now()]);

        return response()->json([
            'success' => true,
            'message' => 'ปิดโพลสำเร็จ!',
            'poll' => new PollResource($poll->fresh()),
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Poll $poll, PostService $posts, CoursePostService $coursePosts)
    {
        // Check if user owns this poll
        if ($poll->user_id !== auth()->id()) {
            return response()->json([
                'success' => false,
                'message' => 'You are not authorized to delete this poll.',
            ], 403);
        }

        try {
            DB::beginTransaction();

            // ล็อกโพลก่อนลบแถวลูก ลำดับเดียวกับการโหวต ไม่งั้นลบพร้อมกับคนโหวตแล้ว deadlock
            Poll::whereKey($poll->id)->lockForUpdate()->first();

            // Delete poll votes
            $poll->votes()->delete();

            // Delete poll options
            $poll->options()->delete();

            // Delete poll likes
            $poll->likes()->delete();

            // Delete poll dislikes
            $poll->dislikes()->delete();

            // Delete poll comments
            $poll->comments()->delete();

            // Delete activities associated with this poll
            $poll->activities()->delete();

            // Delete the poll itself
            $poll->delete();

            // ฟีดแสดงโพสต์แบบโพลเป็นการ์ดโพลใบเดียว ถ้าไม่ลบโพสต์ด้วย โพสต์ที่ไม่มีโพลจะกลับมาเมื่อโหลดใหม่
            // ทำท้ายสุดเพราะลบไฟล์รูปด้วย ไฟล์กู้คืนพร้อม transaction ไม่ได้
            $carriesPoll = ['poll_id' => $poll->id, 'user_id' => $poll->user_id];
            foreach (Post::where($carriesPoll)->get() as $post) {
                $posts->deletePost($post);
            }
            foreach (CoursePost::where($carriesPoll)->get() as $post) {
                $coursePosts->deletePost($post);
            }

            // โพสต์ของคนอื่นที่อ้างโพลนี้ไม่ใช่ของเจ้าของโพล จึงแค่ถอดโพลออก
            Post::where('poll_id', $poll->id)->update(['poll_id' => null]);
            CoursePost::where('poll_id', $poll->id)->update(['poll_id' => null]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Poll deleted successfully.',
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Failed to delete poll: '.$e->getMessage(),
            ], 500);
        }
    }
}
