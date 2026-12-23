<?php

namespace Tests\Feature\Course;

use App\Models\Activity;
use App\Models\Course;
use App\Models\CourseGroup;
use App\Models\CourseMember;
use App\Models\CoursePost;
use App\Models\CoursePostImageComment;
use App\Models\Post;
use App\Models\Role;
use App\Models\User;
use App\Services\Feed\CourseBoardAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CourseBoardAccessTest extends TestCase
{
    use RefreshDatabase;

    private Course $k;

    private Course $l;

    private array $u = [];

    private array $g = [];

    private array $p = [];

    protected function setUp(): void
    {
        parent::setUp();
        User::factory()->create(['id' => 1, 'pp' => 100000]);
        foreach (['O', 'I', 'R', 'SA', 'M', 'N', 'P', 'X', 'A', 'inactive', 'pendingGroup'] as $n) {
            $this->u[$n] = User::factory()->create(['pp' => 100000]);
        }
        Role::firstOrCreate(['name' => 'SUPER_ADMIN'], ['display_name' => 'Super Admin', 'status' => 1]);
        $this->u['SA']->assignRole('SUPER_ADMIN');
        $this->k = Course::factory()->create(['user_id' => $this->u['O']->id, 'instructor_id' => $this->u['I']->id]);
        $this->l = Course::factory()->create(['user_id' => $this->u['A']->id]);
        foreach (['G1', 'G2', 'L'] as $n) {
            $this->g[$n] = CourseGroup::factory()->create(['course_id' => $n === 'L' ? $this->l->id : $this->k->id]);
        }
        foreach (['M', 'N', 'P', 'R', 'inactive', 'pendingGroup'] as $n) {
            CourseMember::create(['course_id' => $this->k->id, 'user_id' => $this->u[$n]->id,
                'course_member_status' => in_array($n, ['P', 'R', 'inactive']) ? 0 : 1,
                'role' => in_array($n, ['R', 'inactive']) ? 4 : 1, 'status' => $n === 'inactive' ? 0 : 1,
                'group_id' => $n === 'N' ? $this->g['G1']->id : null]);
        }
        foreach (['M' => 'approved', 'pendingGroup' => 'pending'] as $n => $status) {
            DB::table('course_group_members')->insert(['course_id' => $this->k->id, 'group_id' => $this->g['G1']->id, 'user_id' => $this->u[$n]->id, 'request_status' => $status]);
        }
        foreach (['wide', 'G1', 'G2'] as $n) {
            $this->p[$n] = $this->makePost($this->u['O'], $n === 'wide' ? null : $this->g[$n]->id);
        }
    }

    private function makePost(User $user, ?int $group = null): CoursePost
    {
        $p = CoursePost::create(['course_id' => $this->k->id, 'user_id' => $user->id, 'group_id' => $group,
            'content' => 'Board post', 'post_type' => 'questions', 'privacy_settings' => 3]);
        $p->activity()->create(['user_id' => $user->id, 'activity_type' => 'create_post']);

        return $p;
    }

    private function board(): string
    {
        return "/api/courses/{$this->k->id}/posts";
    }

    private function login(string $n): void
    {
        $this->actingAs($this->u[$n]->fresh(), 'api');
    }

    public function test_membership_denials(): void
    {
        foreach (['X', 'P', 'inactive'] as $n) {
            $this->login($n);
            $url = $this->board().'/'.$this->p['wide']->id;
            foreach ([['GET', $this->board()], ['POST', $this->board()], ['GET', $url], ['POST', $url.'/like'],
                ['POST', $url.'/dislike'], ['POST', $url.'/comments'], ['POST', $url.'/share']] as [$method,$uri]) {
                $before = $this->u[$n]->fresh()->pp;
                $this->json($method, $uri, ['content' => 'Denied'])->assertForbidden()->assertJsonPath('code', 'course_members_only')->assertJsonPath('can_request_join', true);
                $this->assertSame($before, $this->u[$n]->fresh()->pp);
            }
        }
        $this->assertFalse(CourseBoardAccess::isAdmin($this->u['inactive'], $this->k));
    }

    public function test_group_visibility_and_email(): void
    {
        foreach (['M', 'N'] as $n) {
            $this->login($n);
            $r = $this->getJson($this->board())->assertOk();
            $this->assertEqualsCanonicalizing([$this->p['wide']->id, $this->p['G1']->id], array_column($r->json('data'), 'id'));
            $this->assertStringNotContainsString('"email"', $r->getContent());
            $url = $this->board().'/'.$this->p['G2']->id;
            $this->getJson($url)->assertNotFound();
            foreach (['like', 'dislike', 'comments'] as $action) {
                $this->postJson($url.'/'.$action, ['content' => 'Hidden'])->assertNotFound();
            }
        }
        $this->login('pendingGroup');
        $this->getJson($this->board())->assertOk()->assertJsonCount(1, 'data');
        $this->reject(['group_id' => $this->g['G1']->id], 403);
    }

    public function test_admins_are_implicit_members_of_every_group(): void
    {
        foreach (['O', 'I', 'R', 'SA'] as $i => $n) {
            $this->login($n);
            $this->getJson($this->board())->assertOk()->assertJsonCount(3 + $i, 'data');
            $this->postJson($this->board(), ['content' => 'Admin post', 'group_id' => $this->g['G2']->id])->assertCreated();
            $this->postJson($this->board().'/'.$this->p['G2']->id.'/comments', ['content' => 'Admin comment'])->assertOk()->assertJsonPath('success', true);
        }
    }

    private function reject(array $data, int $status): void
    {
        $user = auth('api')->user();
        $before = $user->fresh()->pp;
        $this->postJson($this->board(), ['content' => 'Rejected'] + $data)->assertStatus($status);
        $this->assertSame($before, $user->fresh()->pp);
        $this->assertDatabaseMissing('course_posts', ['user_id' => $user->id, 'content' => 'Rejected']);
    }

    public function test_store_validation_types_points_and_polls(): void
    {
        $this->login('M');
        $this->reject(['group_id' => $this->g['G2']->id], 403);
        $this->reject(['group_id' => $this->g['L']->id], 422);
        $this->reject(['post_type' => 'announcements'], 403);
        $this->reject(['post_type' => 'foo'], 422);
        $this->login('O');
        $this->postJson($this->board(), ['content' => 'Announcement', 'post_type' => 'announcements'])->assertCreated();
        $this->assertDatabaseHas('course_posts', ['content' => 'Announcement', 'post_type' => 'announcements']);
        $this->getJson($this->board().'?type=questions')->assertOk()->assertJsonCount(3, 'data');
        $this->login('M');
        $this->postJson($this->board(), ['content' => 'Poll', 'post_type' => 'announcements', 'poll_question' => 'Choose', 'poll_options' => ['One', 'Two']])->assertCreated();
        $poll = CoursePost::where('content', 'Poll')->firstOrFail();
        $this->assertSame('poll', $poll->post_type);
        $this->patchJson($this->board().'/'.$poll->id, ['content' => 'Still poll', 'post_type' => 'questions'])->assertOk();
        $this->assertSame('poll', $poll->fresh()->post_type);
        $this->patchJson($this->board().'/'.$poll->id, ['content' => 'Invalid', 'post_type' => 'foo'])->assertUnprocessable();
        $own = $this->makePost($this->u['M']);
        $this->patchJson($this->board().'/'.$own->id, ['content' => 'Announcement', 'post_type' => 'announcements'])->assertForbidden();
    }

    public function test_admin_cannot_modify_another_courses_visible_post_through_own_course(): void
    {
        CourseMember::create([
            'course_id' => $this->k->id,
            'user_id' => $this->u['A']->id,
            'course_member_status' => 1,
            'role' => 1,
            'status' => 1,
        ]);
        $this->login('A');
        $post = $this->p['wide'];
        $uri = "/api/courses/{$this->l->id}/posts/{$post->id}";

        $this->patchJson($uri, ['content' => 'Changed through another course'])->assertNotFound();
        $this->assertDatabaseHas('course_posts', ['id' => $post->id, 'content' => $post->content]);

        $this->deleteJson($uri)->assertNotFound();
        $this->assertDatabaseHas('course_posts', ['id' => $post->id]);

        $this->getJson($this->board().'/'.$post->id)->assertOk();
    }

    public function test_cross_course_and_child_mismatch(): void
    {
        $this->login('A');
        $post = $this->p['wide'];
        $uri = "/api/courses/{$this->l->id}/posts/{$post->id}";
        $this->patchJson($uri, ['content' => 'Changed'])->assertNotFound();
        $this->deleteJson($uri)->assertNotFound();
        $this->assertSame('Board post', $post->fresh()->content);
        foreach ([['POST', '/share'], ['DELETE', '/unshare'], ['GET', '/shares']] as [$m,$suffix]) {
            $this->json($m, $uri.$suffix)->assertNotFound();
        }
        $this->login('M');
        $comment = $post->post_comments()->create(['user_id' => $this->u['M']->id, 'content' => 'Comment']);
        $image = $post->post_images()->create(['filename' => 'fixture.png']);
        $other = $this->board().'/'.$this->p['G1']->id;
        $this->patchJson($other.'/comments/'.$comment->id, ['content' => 'Mismatch'])->assertNotFound();
        $this->postJson($other.'/images/'.$image->id.'/like')->assertNotFound();
    }

    public function test_comment_only_and_nested_image_reactions(): void
    {
        foreach (['G1', 'G2'] as $group) {
            $post = $this->p[$group];
            $comment = $post->post_comments()->create(['user_id' => $this->u['O']->id, 'content' => 'Comment']);
            $image = $post->post_images()->create(['filename' => 'fixture.png']);
            $ic = CoursePostImageComment::create(['course_post_image_id' => $image->id, 'user_id' => $this->u['O']->id, 'content' => 'Image comment']);
            foreach (['like', 'dislike'] as $action) {
                foreach (['X', 'M'] as $n) {
                    $this->login($n);
                    foreach (["/api/courses/posts/comments/{$comment->id}/{$action}", "/api/courses/posts/images/comments/{$ic->id}/{$action}"] as $uri) {
                        $r = $this->postJson($uri);
                        if ($n === 'M' && $group === 'G1') {
                            $r->assertOk()->assertJsonPath('success', true);
                        } else {
                            $r->assertNotFound();
                        }
                    }
                }
                $this->login('M');
                $uri = $this->board()."/{$post->id}/images/{$image->id}/comments/{$ic->id}/{$action}";
                if ($group === 'G1') {
                    $this->postJson($uri)->assertOk()->assertJsonPath('success', true);
                } else {
                    $this->postJson($uri)->assertNotFound();
                }
                $otherImage = $post->post_images()->create(['filename' => 'other.png']);
                $wrong = CoursePostImageComment::create(['course_post_image_id' => $otherImage->id, 'user_id' => $this->u['O']->id, 'content' => 'Wrong parent']);
                $this->postJson($this->board()."/{$post->id}/images/{$image->id}/comments/{$wrong->id}/{$action}")->assertNotFound();
            }
        }
    }

    public function test_former_author_keeps_own_post(): void
    {
        $post = $this->makePost($this->u['M']);
        CourseMember::where('user_id', $this->u['M']->id)->delete();
        $this->login('M');
        $uri = $this->board().'/'.$post->id;
        $this->getJson($this->board())->assertForbidden();
        $this->getJson($uri)->assertOk();
        $this->postJson($uri.'/comments', ['content' => 'Own comment'])->assertOk();
        $this->postJson($uri.'/like')->assertOk();
        $this->deleteJson($uri)->assertOk();
    }

    public function test_scalar_share_routes_authorized(): void
    {
        $this->login('M');
        $uri = $this->board().'/'.$this->p['G1']->id;
        $this->postJson($uri.'/share')->assertOk()->assertJsonPath('success', true);
        $this->getJson($uri.'/shares')->assertOk()->assertJsonPath('total', 1);
        $this->deleteJson($uri.'/unshare')->assertOk()->assertJsonPath('success', true);
    }

    public function test_shell_and_more_activities(): void
    {
        foreach (['X', 'M', 'O'] as $n) {
            $this->login($n);
            foreach (['', '/get-more-activities'] as $suffix) {
                $r = $this->getJson("/api/courses/{$this->k->id}/feeds".$suffix)->assertOk();
                $activities = $r->json('activities');
                $this->assertCount(match ($n) {
                    'X' => 0,'M' => 2,'O' => 3
                }, $activities);
                if ($n !== 'X') {
                    $this->assertSame($n === 'O', in_array($this->p['G2']->id, array_column($activities, 'action_to_id')));
                }
                if ($suffix === '') {
                    $r->assertJsonPath('course.id', $this->k->id)->assertJsonPath('isBoardAdmin', $n === 'O');
                    foreach ($r->json('ungroupedMembers') as $member) {
                        // D9 (G1): ungroupedMembers[].user ไม่ส่งคีย์ email ให้ใครเลย (ทั้งเจ้าของคอร์สและแถวของตัวเอง)
                        $this->assertArrayNotHasKey('email', $member['user']);
                    }
                }
            }
        }
    }

    public function test_role_four_pending_admin_is_newsfeed_co_member(): void
    {
        $post = Post::create(['user_id' => $this->u['R']->id, 'content' => 'Admin public post', 'privacy_settings' => 3, 'status' => 1]);
        $a = $post->activity()->create(['user_id' => $this->u['R']->id, 'activity_type' => 'create_post']);
        $this->assertTrue(Activity::forNewsfeed($this->u['M'])->whereKey($a->id)->exists());
    }
}
