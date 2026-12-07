<?php

namespace Tests\Feature;

use App\Http\Resources\Learn\Course\posts\CoursePostResource;
use App\Models\Course;
use App\Models\CourseMember;
use App\Models\CoursePost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CoursePostCommentsPaginationTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    private CoursePost $post;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->course = Course::factory()->create();
        CourseMember::create([
            'course_id' => $this->course->id,
            'user_id' => $this->user->id,
            'role' => 1,
            'course_member_status' => 1,
            'status' => 1,
        ]);
        $this->post = CoursePost::create([
            'course_id' => $this->course->id,
            'user_id' => $this->user->id,
            'content' => 'Comments pagination',
        ]);
        $this->actingAs($this->user, 'api');
    }

    private function seedComments(int $count): array
    {
        $ids = [];
        // Equal timestamps exercise the deterministic ID tie-break in page mode.
        $timestamp = now()->startOfSecond();
        for ($i = 0; $i < $count; $i++) {
            $comment = $this->post->post_comments()->create([
                'user_id' => $this->user->id,
                'content' => "Comment {$i}",
            ]);
            $comment->forceFill(['created_at' => $timestamp])->save();
            $ids[] = $comment->id;
        }
        $this->post->update(['comments' => $count]);

        return array_reverse($ids);
    }

    private function commentsUrl(): string
    {
        return "/api/courses/{$this->course->id}/posts/{$this->post->id}/comments";
    }

    public function test_inline_comments_and_cursor_pages_cover_all_comments_without_gaps(): void
    {
        $ids = $this->seedComments(15);
        // withCount must take precedence over even a stale stored count.
        $this->post->update(['comments' => 99]);
        $feed = $this->getJson("/api/courses/{$this->course->id}/posts")
            ->assertOk()->assertJsonPath('data.0.comments_count', 15)
            ->assertJsonCount(3, 'data.0.post_comments');
        $inline = array_column($feed->json('data.0.post_comments'), 'id');
        $this->assertSame(array_slice($ids, 0, 3), $inline);

        $first = $this->getJson($this->commentsUrl().'?before_id='.$inline[2].'&page=9')
            ->assertOk()->assertJsonCount(10, 'comments')
            ->assertJsonPath('pagination.current_page', 1)
            ->assertJsonPath('pagination.has_more', true);
        $firstIds = array_column($first->json('comments'), 'id');
        $this->assertSame(array_slice($ids, 3, 10), $firstIds);

        $last = $this->getJson($this->commentsUrl().'?before_id='.end($firstIds))
            ->assertOk()->assertJsonCount(2, 'comments')
            ->assertJsonPath('pagination.has_more', false);
        $lastIds = array_column($last->json('comments'), 'id');
        $this->assertSame(array_slice($ids, 13), $lastIds);
        $this->assertSame($ids, array_merge($inline, $firstIds, $lastIds));
    }

    public function test_page_mode_preserves_the_first_and_second_pages(): void
    {
        $ids = $this->seedComments(25);
        foreach ([1, 2] as $page) {
            $response = $this->getJson($this->commentsUrl().'?page='.$page)
                ->assertOk()->assertJsonCount(10, 'comments')
                ->assertJsonPath('pagination.current_page', $page)
                ->assertJsonPath('pagination.total', 25);
            $this->assertSame(array_slice($ids, ($page - 1) * 10, 10), array_column($response->json('comments'), 'id'));
        }
    }

    public function test_invalid_cursor_and_page_size_return_validation_errors(): void
    {
        $this->getJson($this->commentsUrl().'?before_id=abc')
            ->assertUnprocessable()->assertJsonValidationErrors('before_id');
        $this->getJson($this->commentsUrl().'?per_page=500')
            ->assertUnprocessable()->assertJsonValidationErrors('per_page');
    }

    public function test_get_comments_orders_by_id_in_loaded_and_query_branches(): void
    {
        $ids = $this->seedComments(5);
        $this->post->post_comments()->where('id', $ids[4])->update(['created_at' => now()->addDay()]);
        $this->assertSame(array_slice($ids, 0, 3), $this->post->getComments()->pluck('id')->all());
        $this->post->load('post_comments');
        $this->assertSame(array_slice($ids, 0, 3), $this->post->getComments()->pluck('id')->all());

        // Without withCount, the resource uses the stored count, never the preview size.
        $data = (new CoursePostResource($this->post))->resolve();
        $this->assertSame(5, $data['comments_count']);
    }
}
