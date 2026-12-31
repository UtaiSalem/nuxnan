<?php

namespace Tests\Feature\Feed;

use App\Models\Post;
use App\Models\Share;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ด่านตรวจสิทธิ์การเห็นโพสต์ของ PostShareController
 *
 * - `POST /api/posts/{post}/share` (`PostShareController::share`)
 * - `GET /api/posts/{post}/shares` (`PostShareController::shares`)
 * - `DELETE /api/posts/{post}/unshare` (`PostShareController::unshare`) — ล็อกไว้ว่าไม่ใส่ด่าน
 */
class PostShareEndpointVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private User $author;

    private User $friend;

    private User $stranger;

    protected function setUp(): void
    {
        parent::setUp();

        $this->author = User::factory()->create(['pp' => 100]);
        $this->friend = User::factory()->create(['pp' => 100]);
        $this->stranger = User::factory()->create(['pp' => 100]);

        $this->author->befriend($this->friend);
        $this->friend->acceptFriendRequest($this->author);
    }

    private function insert(string $table, array $attributes): int
    {
        return DB::table($table)->insertGetId($attributes + ['created_at' => now(), 'updated_at' => now()]);
    }

    private function makePost(array $attributes = []): int
    {
        return $this->insert('posts', $attributes + [
            'user_id' => $this->author->id,
            'content' => 'post fixture',
            'privacy_settings' => '3',
            'is_published' => 1,
            'shares' => 0,
        ]);
    }

    private function makeShare(User $sharer, int $postId, string $privacy = 'public'): int
    {
        return $this->insert('shares', [
            'user_id' => $sharer->id,
            'shareable_type' => Post::class,
            'shareable_id' => $postId,
            'privacy' => $privacy,
        ]);
    }

    // ---- share (POST /api/posts/{id}/share) ---------------------------------

    public function test_share_rejects_a_private_post_of_someone_else_with_404(): void
    {
        $privatePostId = $this->makePost(['privacy_settings' => '1']);

        $this->actingAs($this->stranger, 'api')
            ->postJson('/api/posts/'.$privatePostId.'/share')
            ->assertNotFound()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'ไม่พบโพสต์');
    }

    public function test_share_does_not_charge_points_or_create_a_share_when_rejected(): void
    {
        $privatePostId = $this->makePost(['privacy_settings' => '1', 'shares' => 2]);

        $ppBefore = (int) DB::table('users')->where('id', $this->stranger->id)->value('pp');
        $sharesTableBefore = DB::table('shares')->count();
        $postSharesBefore = (int) DB::table('posts')->where('id', $privatePostId)->value('shares');

        $this->actingAs($this->stranger, 'api')
            ->postJson('/api/posts/'.$privatePostId.'/share')
            ->assertNotFound();

        $ppAfter = (int) DB::table('users')->where('id', $this->stranger->id)->value('pp');
        $sharesTableAfter = DB::table('shares')->count();
        $postSharesAfter = (int) DB::table('posts')->where('id', $privatePostId)->value('shares');

        $this->assertSame($ppBefore, $ppAfter);
        $this->assertSame($sharesTableBefore, $sharesTableAfter);
        $this->assertSame($postSharesBefore, $postSharesAfter);
    }

    public function test_share_rejects_an_unpublished_public_post(): void
    {
        $draftPostId = $this->makePost(['privacy_settings' => '3', 'is_published' => 0]);

        $this->actingAs($this->stranger, 'api')
            ->postJson('/api/posts/'.$draftPostId.'/share')
            ->assertNotFound()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'ไม่พบโพสต์');
    }

    public function test_share_still_lets_a_friend_share_a_friends_only_post(): void
    {
        $friendsPostId = $this->makePost(['privacy_settings' => '2']);

        $this->actingAs($this->friend, 'api')
            ->postJson('/api/posts/'.$friendsPostId.'/share')
            ->assertSuccessful()
            ->assertJsonPath('success', true);

        $this->assertSame(
            1,
            DB::table('shares')
                ->where('user_id', $this->friend->id)
                ->where('shareable_type', Post::class)
                ->where('shareable_id', $friendsPostId)
                ->count()
        );
    }

    // ---- shares (GET /api/posts/{id}/shares) --------------------------------

    public function test_shares_listing_rejects_a_private_post_of_someone_else(): void
    {
        $privatePostId = $this->makePost(['privacy_settings' => '1']);
        $this->makeShare($this->friend, $privatePostId);

        $this->actingAs($this->stranger, 'api')
            ->getJson('/api/posts/'.$privatePostId.'/shares')
            ->assertNotFound()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'ไม่พบโพสต์');
    }

    public function test_shares_listing_still_works_for_a_friend_on_a_friends_only_post(): void
    {
        $friendsPostId = $this->makePost(['privacy_settings' => '2']);
        $shareId = $this->makeShare($this->friend, $friendsPostId);

        $ids = $this->actingAs($this->friend, 'api')
            ->getJson('/api/posts/'.$friendsPostId.'/shares')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->json('shares.*.id');

        $this->assertSame([$shareId], $ids);
    }

    public function test_shares_listing_returns_404_for_a_missing_post(): void
    {
        $this->actingAs($this->friend, 'api')
            ->getJson('/api/posts/99999999/shares')
            ->assertNotFound()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'ไม่พบโพสต์');
    }

    // ---- unshare (DELETE /api/posts/{id}/unshare) ---------------------------

    public function test_unshare_still_works_after_the_post_became_private(): void
    {
        $postId = $this->makePost(['privacy_settings' => '3', 'shares' => 1]);
        $shareId = $this->makeShare($this->friend, $postId);
        $activityId = $this->insert('activities', [
            'user_id' => $this->friend->id,
            'activityable_type' => Share::class,
            'activityable_id' => $shareId,
            'activity_type' => 'share_post',
        ]);

        DB::table('posts')->where('id', $postId)->update(['privacy_settings' => '1']);

        $this->actingAs($this->friend, 'api')
            ->deleteJson('/api/posts/'.$postId.'/unshare')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame(0, DB::table('shares')->where('id', $shareId)->count());
        $this->assertSame(0, DB::table('activities')->where('id', $activityId)->count());
        $this->assertSame(0, (int) DB::table('posts')->where('id', $postId)->value('shares'));
    }
}
