<?php

namespace Tests\Feature\Feed;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * endpoint เก่า 3 ตัวต้องใช้ด่านกลางของกติกาความเป็นส่วนตัวของโพสต์
 *
 * - `GET /api/posts-pinned` → `Post::visibleTo()`
 * - `GET /api/posts/{post}/getPostActivity` → `canViewPost()` แบบเดียวกับ `show()`
 * - `GET /api/users/{user}/profile` → `ProfileAccess::visiblePosts()`
 */
class LegacyPostEndpointPrivacyTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $friend;

    private User $stranger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create();
        $this->friend = User::factory()->create();
        $this->stranger = User::factory()->create();
        $this->owner->befriend($this->friend);
        $this->friend->acceptFriendRequest($this->owner);
    }

    private function insert(string $table, array $attributes): int
    {
        return DB::table($table)->insertGetId($attributes + ['created_at' => now(), 'updated_at' => now()]);
    }

    private function makePost(array $attributes = []): int
    {
        return $this->insert('posts', $attributes + [
            'user_id' => $this->owner->id,
            'content' => 'legacy endpoint fixture',
            'privacy_settings' => '3',
            'is_published' => 1,
        ]);
    }

    private function makeActivity(int $postId): int
    {
        return $this->insert('activities', [
            'user_id' => $this->owner->id,
            'activityable_type' => Post::class,
            'activityable_id' => $postId,
            'activity_type' => 'post',
        ]);
    }

    private function pinnedIds(User $viewer): array
    {
        return $this->actingAs($viewer, 'api')
            ->getJson('/api/posts-pinned?user_id='.$this->owner->id)
            ->assertOk()
            ->json('posts.*.id');
    }

    // ---- posts-pinned -------------------------------------------------------

    public function test_pinned_posts_show_strangers_only_published_public_posts(): void
    {
        $public = $this->makePost(['is_pinned' => 1]);
        $private = $this->makePost(['is_pinned' => 1, 'privacy_settings' => '1']);
        $friendsOnly = $this->makePost(['is_pinned' => 1, 'privacy_settings' => '2']);

        $ids = $this->pinnedIds($this->stranger);

        $this->assertSame([$public], $ids);
        $this->assertNotContains($private, $ids);
        $this->assertNotContains($friendsOnly, $ids);
    }

    public function test_pinned_posts_show_friends_public_and_friends_only_posts(): void
    {
        $public = $this->makePost(['is_pinned' => 1]);
        $private = $this->makePost(['is_pinned' => 1, 'privacy_settings' => '1']);
        $friendsOnly = $this->makePost(['is_pinned' => 1, 'privacy_settings' => '2']);

        $ids = $this->pinnedIds($this->friend);

        $this->assertEqualsCanonicalizing([$public, $friendsOnly], $ids);
        $this->assertNotContains($private, $ids);
    }

    public function test_pinned_posts_hide_pending_scheduled_posts_from_other_people(): void
    {
        $published = $this->makePost(['is_pinned' => 1]);
        $pending = $this->makePost([
            'is_pinned' => 1, 'is_published' => 1, 'is_scheduled' => 1, 'scheduled_at' => now()->addDay(),
        ]);

        foreach ([$this->friend, $this->stranger] as $viewer) {
            $ids = $this->pinnedIds($viewer);
            $this->assertSame([$published], $ids);
            $this->assertNotContains($pending, $ids);
        }
    }

    public function test_pinned_posts_show_the_owner_every_status_including_drafts(): void
    {
        $public = $this->makePost(['is_pinned' => 1]);
        $private = $this->makePost(['is_pinned' => 1, 'privacy_settings' => '1']);
        $friendsOnly = $this->makePost(['is_pinned' => 1, 'privacy_settings' => '2']);
        $draft = $this->makePost(['is_pinned' => 1, 'is_published' => 0]);
        $pending = $this->makePost([
            'is_pinned' => 1, 'is_published' => 0, 'is_scheduled' => 1, 'scheduled_at' => now()->addDay(),
        ]);
        $notPinned = $this->makePost();

        $ids = $this->pinnedIds($this->owner);

        $this->assertEqualsCanonicalizing([$public, $private, $friendsOnly, $draft, $pending], $ids);
        $this->assertNotContains($notPinned, $ids);
    }

    // ---- getPostActivity ----------------------------------------------------

    public function test_post_activity_forbids_strangers_on_private_posts_without_counting_a_view(): void
    {
        $private = $this->makePost(['privacy_settings' => '1', 'views' => 5]);
        $this->makeActivity($private);

        $before = (int) DB::table('posts')->where('id', $private)->value('views');

        $this->actingAs($this->stranger, 'api')
            ->getJson('/api/posts/'.$private.'/getPostActivity')
            ->assertForbidden()
            ->assertJsonPath('success', false);

        $after = (int) DB::table('posts')->where('id', $private)->value('views');

        $this->assertSame($before, $after);
    }

    public function test_post_activity_returns_the_activity_to_the_owner(): void
    {
        $private = $this->makePost(['privacy_settings' => '1']);
        $activity = $this->makeActivity($private);

        $this->actingAs($this->owner, 'api')
            ->getJson('/api/posts/'.$private.'/getPostActivity')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('activity.id', $activity);
    }

    public function test_post_activity_returns_published_public_posts_to_strangers(): void
    {
        $public = $this->makePost();
        $activity = $this->makeActivity($public);

        $this->actingAs($this->stranger, 'api')
            ->getJson('/api/posts/'.$public.'/getPostActivity')
            ->assertOk()
            ->assertJsonPath('activity.id', $activity);
    }

    public function test_post_activity_returns_404_when_the_post_has_no_activity_row(): void
    {
        $public = $this->makePost();

        $this->actingAs($this->stranger, 'api')
            ->getJson('/api/posts/'.$public.'/getPostActivity')
            ->assertNotFound()
            ->assertJsonPath('success', false);
    }

    // ---- users/{user}/profile -----------------------------------------------

    public function test_profile_hides_unpublished_public_posts_from_strangers(): void
    {
        $published = $this->makeActivity($this->makePost());
        $draft = $this->makeActivity($this->makePost(['is_published' => 0]));
        $pending = $this->makeActivity($this->makePost([
            'is_published' => 0, 'is_scheduled' => 1, 'scheduled_at' => now()->addDay(),
        ]));

        $ids = $this->actingAs($this->stranger, 'api')
            ->getJson('/api/users/'.$this->owner->reference_code.'/profile')
            ->assertOk()
            ->json('activities.*.id');

        $this->assertSame([$published], $ids);
        $this->assertNotContains($draft, $ids);
        $this->assertNotContains($pending, $ids);
    }
}
