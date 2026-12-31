<?php

namespace Tests\Feature\Feed;

use App\Models\CoursePost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ด่านตรวจสิทธิ์การเห็นโพสต์ของ ShareController ทั้ง 2 endpoint
 *
 * - `POST /api/shares` (`ShareController::store`)
 * - `GET /api/shares/{type}/{id}` (`ShareController::shares`)
 */
class ShareEndpointVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private User $author;

    private User $member;

    private User $stranger;

    private int $courseId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->author = User::factory()->create(['pp' => 100]);
        $this->member = User::factory()->create(['pp' => 100]);
        $this->stranger = User::factory()->create(['pp' => 100]);

        $this->courseId = $this->insert('courses', [
            'user_id' => $this->author->id,
            'instructor_id' => $this->author->id,
            'name' => fake()->uuid(),
        ]);

        $this->insert('course_members', [
            'user_id' => $this->member->id,
            'course_id' => $this->courseId,
            'course_member_status' => 1,
            'status' => 0,
            'role' => 1,
        ]);
    }

    private function insert(string $table, array $attributes): int
    {
        return DB::table($table)->insertGetId($attributes + ['created_at' => now(), 'updated_at' => now()]);
    }

    private function makeCoursePost(array $attributes = []): int
    {
        return $this->insert('course_posts', $attributes + [
            'user_id' => $this->author->id,
            'course_id' => $this->courseId,
            'content' => 'course post fixture',
            'privacy_settings' => '3',
            'shares' => 0,
        ]);
    }

    private function makePost(array $attributes = []): int
    {
        return $this->insert('posts', $attributes + [
            'user_id' => $this->author->id,
            'content' => 'post fixture',
            'privacy_settings' => '3',
            'is_published' => 1,
        ]);
    }

    private function makeShare(User $sharer, string $type, int $id, string $privacy = 'public'): int
    {
        return $this->insert('shares', [
            'user_id' => $sharer->id,
            'shareable_type' => $type,
            'shareable_id' => $id,
            'privacy' => $privacy,
        ]);
    }

    // ---- store (POST /api/shares) -------------------------------------------

    public function test_store_rejects_course_post_from_a_non_member_with_404(): void
    {
        $coursePostId = $this->makeCoursePost();

        $this->actingAs($this->stranger, 'api')
            ->postJson('/api/shares', [
                'shareable_type' => 'CoursePost',
                'shareable_id' => $coursePostId,
            ])
            ->assertNotFound()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'ไม่พบโพสต์ที่ต้องการแชร์');
    }

    public function test_store_does_not_charge_points_or_create_a_share_when_rejected(): void
    {
        $coursePostId = $this->makeCoursePost(['shares' => 2]);

        $ppBefore = (int) DB::table('users')->where('id', $this->stranger->id)->value('pp');
        $sharesTableBefore = DB::table('shares')->count();
        $postSharesBefore = (int) DB::table('course_posts')->where('id', $coursePostId)->value('shares');

        $this->actingAs($this->stranger, 'api')
            ->postJson('/api/shares', [
                'shareable_type' => 'CoursePost',
                'shareable_id' => $coursePostId,
            ])
            ->assertNotFound();

        $ppAfter = (int) DB::table('users')->where('id', $this->stranger->id)->value('pp');
        $sharesTableAfter = DB::table('shares')->count();
        $postSharesAfter = (int) DB::table('course_posts')->where('id', $coursePostId)->value('shares');

        $this->assertSame($ppBefore, $ppAfter);
        $this->assertSame($sharesTableBefore, $sharesTableAfter);
        $this->assertSame($postSharesBefore, $postSharesAfter);
    }

    public function test_store_still_lets_an_approved_course_member_share(): void
    {
        $coursePostId = $this->makeCoursePost();

        $this->actingAs($this->member, 'api')
            ->postJson('/api/shares', [
                'shareable_type' => 'CoursePost',
                'shareable_id' => $coursePostId,
            ])
            ->assertSuccessful()
            ->assertJsonPath('success', true);

        $this->assertSame(
            1,
            DB::table('shares')
                ->where('user_id', $this->member->id)
                ->where('shareable_type', CoursePost::class)
                ->where('shareable_id', $coursePostId)
                ->count()
        );
    }

    public function test_store_rejects_a_private_post_of_someone_else(): void
    {
        $privatePostId = $this->makePost(['privacy_settings' => '1']);

        $this->actingAs($this->stranger, 'api')
            ->postJson('/api/shares', [
                'shareable_type' => 'Post',
                'shareable_id' => $privatePostId,
            ])
            ->assertNotFound()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'ไม่พบโพสต์ที่ต้องการแชร์');
    }

    // ---- shares (GET /api/shares/{type}/{id}) -------------------------------

    public function test_shares_listing_hides_course_post_content_from_a_non_member(): void
    {
        $coursePostId = $this->makeCoursePost();
        $this->makeShare($this->member, CoursePost::class, $coursePostId);

        $this->actingAs($this->stranger, 'api')
            ->getJson('/api/shares/course-post/'.$coursePostId)
            ->assertNotFound()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'ไม่พบโพสต์');
    }

    public function test_shares_listing_still_works_for_an_approved_course_member(): void
    {
        $coursePostId = $this->makeCoursePost();
        $shareId = $this->makeShare($this->member, CoursePost::class, $coursePostId);

        $ids = $this->actingAs($this->member, 'api')
            ->getJson('/api/shares/course-post/'.$coursePostId)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->json('shares.*.id');

        $this->assertSame([$shareId], $ids);
    }

    public function test_shares_listing_returns_404_for_a_missing_post(): void
    {
        $this->actingAs($this->member, 'api')
            ->getJson('/api/shares/course-post/99999999')
            ->assertNotFound()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'ไม่พบโพสต์');
    }

    public function test_shares_listing_keeps_rejecting_an_unknown_type_with_400(): void
    {
        $this->actingAs($this->member, 'api')
            ->getJson('/api/shares/not-a-type/1')
            ->assertStatus(400)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'ประเภทโพสต์ไม่ถูกต้อง');
    }
}
