<?php

namespace Tests\Feature\Feed;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * โพสต์ที่ยังไม่เผยแพร่ต้องไม่หลุดผ่าน `Post::scopeVisibleTo()`
 *
 * สโคปนี้เดิมเช็กแค่ privacy_settings จึงปล่อยฉบับร่าง (`is_published` เท็จ)
 * และโพสต์ตั้งเวลาที่ยังไม่ถึงกำหนดให้คนอื่นเห็น ส่วนเจ้าของต้องยังเห็นร่างของตัวเอง
 */
class PostUnpublishedVisibilityTest extends TestCase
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
            'content' => 'unpublished fixture',
            'privacy_settings' => '3',
            'is_published' => 1,
        ]);
    }

    public function test_scope_hides_other_peoples_drafts_and_pending_scheduled_posts(): void
    {
        $published = $this->makePost();
        $draft = $this->makePost(['is_published' => 0]);
        $pending = $this->makePost(['is_published' => 0, 'is_scheduled' => 1, 'scheduled_at' => now()->addDay()]);
        $due = $this->makePost(['is_published' => 1, 'is_scheduled' => 1, 'scheduled_at' => now()->subDay()]);
        // แถวที่ข้อมูลขัดกัน: เผยแพร่แล้วแต่คิวตั้งเวลายังอยู่ในอนาคต — ต้องถือว่ายังไม่ถึงกำหนด
        $inconsistent = $this->makePost(['is_published' => 1, 'is_scheduled' => 1, 'scheduled_at' => now()->addDay()]);

        foreach ([$this->friend, $this->stranger, null] as $viewer) {
            $visible = Post::visibleTo($viewer)->pluck('id')->all();
            $this->assertEqualsCanonicalizing([$published, $due], $visible);
            $this->assertNotContains($draft, $visible);
            $this->assertNotContains($pending, $visible);
            $this->assertNotContains($inconsistent, $visible);
        }
    }

    public function test_scope_hides_unpublished_friends_only_posts_from_friends(): void
    {
        $published = $this->makePost(['privacy_settings' => '2']);
        $draft = $this->makePost(['privacy_settings' => '2', 'is_published' => 0]);

        $visible = Post::visibleTo($this->friend)->pluck('id')->all();

        $this->assertSame([$published], $visible);
        $this->assertNotContains($draft, $visible);
    }

    public function test_scope_still_shows_the_authors_own_drafts_and_scheduled_posts(): void
    {
        $published = $this->makePost();
        $draft = $this->makePost(['is_published' => 0, 'privacy_settings' => '1']);
        $pending = $this->makePost(['is_published' => 0, 'is_scheduled' => 1, 'scheduled_at' => now()->addDay()]);

        $this->assertEqualsCanonicalizing(
            [$published, $draft, $pending],
            Post::visibleTo($this->owner)->pluck('id')->all()
        );
    }

    public function test_profile_photos_tab_hides_images_of_unpublished_posts_from_other_people(): void
    {
        $publishedImage = $this->image($this->makePost());
        $draftImage = $this->image($this->makePost(['is_published' => 0]));
        $pendingImage = $this->image($this->makePost(['is_published' => 0, 'is_scheduled' => 1, 'scheduled_at' => now()->addDay()]));

        $ids = $this->actingAs($this->stranger, 'api')
            ->getJson('/api/users/'.$this->owner->id.'/photos')
            ->assertOk()
            ->json('data.*.id');

        $this->assertSame([$publishedImage], $ids);
        $this->assertNotContains($draftImage, $ids);
        $this->assertNotContains($pendingImage, $ids);

        // แท็บรูปภาพกรอง published() เพิ่มเอง เจ้าของจึงไม่เห็นร่างของตัวเองที่นี่ (คงเดิม)
        $ownIds = $this->actingAs($this->owner, 'api')
            ->getJson('/api/users/'.$this->owner->id.'/photos')
            ->assertOk()
            ->json('data.*.id');

        $this->assertSame([$publishedImage], $ownIds);
    }

    public function test_single_post_endpoint_refuses_unpublished_posts_for_other_people(): void
    {
        $draft = $this->makePost(['is_published' => 0]);
        $pending = $this->makePost(['is_published' => 0, 'is_scheduled' => 1, 'scheduled_at' => now()->addDay()]);
        $published = $this->makePost();

        foreach ([$draft, $pending] as $hidden) {
            $this->actingAs($this->stranger, 'api')->getJson('/api/posts/'.$hidden)->assertForbidden();
            $this->actingAs($this->friend, 'api')->getJson('/api/posts/'.$hidden)->assertForbidden();
            $this->actingAs($this->owner, 'api')->getJson('/api/posts/'.$hidden)->assertOk();
        }

        $this->actingAs($this->stranger, 'api')->getJson('/api/posts/'.$published)->assertOk();
    }

    public function test_tagged_posts_endpoint_hides_unpublished_posts(): void
    {
        $published = $this->makePost();
        $draft = $this->makePost(['is_published' => 0]);
        $privateOfSomeoneElse = $this->makePost(['privacy_settings' => '1']);
        foreach ([$published, $draft, $privateOfSomeoneElse] as $post) {
            $this->insert('post_tagged_users', [
                'post_id' => $post, 'user_id' => $this->stranger->id,
                'tagged_by' => $this->owner->id, 'is_approved' => 1,
            ]);
        }

        $ids = $this->actingAs($this->stranger, 'api')
            ->getJson('/api/posts-tagged')
            ->assertOk()
            ->json('posts.*.id');

        $this->assertSame([$published], $ids);
    }

    private function image(int $postId): int
    {
        return $this->insert('post_images', ['post_id' => $postId, 'filename' => fake()->uuid().'.jpg']);
    }
}
