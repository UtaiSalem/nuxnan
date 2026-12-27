<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\PostImage;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * เฟส 2 shard 2.5 — แท็บ "รูปภาพ" ตาม D3
 * รูปมาจากโพสต์ · ความเป็นส่วนตัวมาจากโพสต์ ไม่ใช่จากโปรไฟล์
 */
class ProfilePhotosTabTest extends TestCase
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

        // โปรไฟล์ปิดสนิท — แท็บนี้ต้องยังทำงานตาม privacy ของโพสต์ ไม่ใช่ของโปรไฟล์
        UserProfile::create([
            'user_id' => $this->owner->id,
            'privacy_settings' => 'private',
            'learning_visibility' => 'private',
        ]);
        UserProfile::create(['user_id' => $this->friend->id]);
        UserProfile::create(['user_id' => $this->stranger->id]);

        $this->owner->befriend($this->friend);
        $this->friend->acceptFriendRequest($this->owner);
    }

    private function postWithImage(string $privacy, string $filename, array $postAttrs = [], array $imageAttrs = []): PostImage
    {
        $post = Post::create(array_merge([
            'user_id' => $this->owner->id,
            'content' => 'โพสต์ทดสอบ',
            'privacy_settings' => $privacy,
            'is_published' => 1,
        ], $postAttrs));

        return PostImage::create(array_merge([
            'post_id' => $post->id,
            'filename' => $filename,
            'order' => 0,
        ], $imageAttrs));
    }

    private function photos(?User $viewer, string $query = ''): TestResponse
    {
        $url = "/api/users/{$this->owner->id}/photos".$query;

        return $viewer
            ? $this->actingAs($viewer, 'api')->getJson($url)
            : $this->getJson($url);
    }

    private function files(TestResponse $response): array
    {
        $urls = array_column($response->json('data'), 'url');
        sort($urls);

        return array_map(fn ($url) => basename((string) $url), $urls);
    }

    public function test_privacy_comes_from_the_post_not_from_the_profile(): void
    {
        $this->postWithImage('3', 'public.jpg');
        $this->postWithImage('2', 'friends.jpg');
        $this->postWithImage('1', 'onlyme.jpg');

        // โปรไฟล์ตั้ง private ทั้งสองชั้น แต่รูปจากโพสต์สาธารณะต้องยังเห็นได้
        $this->assertSame(['public.jpg'], $this->files($this->photos($this->stranger)->assertStatus(200)));
        $this->assertSame(['friends.jpg', 'public.jpg'], $this->files($this->photos($this->friend)->assertStatus(200)));
        $this->assertSame(
            ['friends.jpg', 'onlyme.jpg', 'public.jpg'],
            $this->files($this->photos($this->owner)->assertStatus(200))
        );
    }

    public function test_a_guest_must_log_in_first(): void
    {
        $this->postWithImage('3', 'public.jpg');

        $this->photos(null)->assertStatus(401);
    }

    public function test_unpublished_posts_do_not_leak_their_images(): void
    {
        $this->postWithImage('3', 'published.jpg');
        $this->postWithImage('3', 'draft.jpg', ['is_published' => 0]);

        // scopeVisibleTo() ไม่ได้เช็ก is_published เอง จึงต้องกรองเพิ่มในคอนโทรลเลอร์
        $this->assertSame(['published.jpg'], $this->files($this->photos($this->stranger)->assertStatus(200)));
        $this->assertSame(['published.jpg'], $this->files($this->photos($this->owner)->assertStatus(200)));
    }

    public function test_a_scheduled_post_stays_hidden_until_its_time(): void
    {
        $this->postWithImage('3', 'later.jpg', [
            'is_scheduled' => true,
            'scheduled_at' => now()->addDay(),
        ]);
        $this->postWithImage('3', 'already.jpg', [
            'is_scheduled' => true,
            'scheduled_at' => now()->subDay(),
        ]);

        $this->assertSame(['already.jpg'], $this->files($this->photos($this->stranger)->assertStatus(200)));
    }

    public function test_images_of_other_peoples_posts_are_not_listed(): void
    {
        $this->postWithImage('3', 'mine.jpg');

        $otherPost = Post::create([
            'user_id' => $this->stranger->id,
            'content' => 'ของคนอื่น',
            'privacy_settings' => '3',
            'is_published' => 1,
        ]);
        PostImage::create(['post_id' => $otherPost->id, 'filename' => 'theirs.jpg', 'order' => 0]);

        $this->assertSame(['mine.jpg'], $this->files($this->photos($this->stranger)->assertStatus(200)));
    }

    public function test_it_keeps_the_response_shape_the_existing_gallery_reads(): void
    {
        $this->postWithImage('3', 'public.jpg', [], ['caption' => 'คำบรรยาย', 'likes' => 5, 'comments' => 2]);

        // PhotosGallery.vue อ่าน response.data กับ response.meta — ห้ามเปลี่ยนรูปแบบ
        $this->photos($this->stranger)
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.0.caption', 'คำบรรยาย')
            ->assertJsonPath('data.0.likes_count', 5)
            ->assertJsonPath('data.0.comments_count', 2)
            ->assertJsonPath('data.0.is_liked', false)
            ->assertJsonStructure([
                'data' => [['id', 'post_id', 'url', 'thumbnail_url', 'caption', 'created_at', 'likes_count', 'comments_count', 'is_liked']],
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
            ]);
    }

    public function test_the_url_points_at_the_post_image_folder(): void
    {
        $this->postWithImage('3', 'abc123.jpg');

        $url = $this->photos($this->stranger)->json('data.0.url');
        $this->assertStringContainsString('storage/images/posts/abc123.jpg', $url);
    }

    public function test_is_liked_reflects_the_viewer_not_the_owner(): void
    {
        $image = $this->postWithImage('3', 'public.jpg');

        DB::table('post_image_likes')->insert([
            'user_id' => $this->friend->id,
            'post_image_id' => $image->id,
        ]);

        $this->photos($this->friend)->assertJsonPath('data.0.is_liked', true);
        $this->photos($this->stranger)->assertJsonPath('data.0.is_liked', false);
        $this->photos($this->owner)->assertJsonPath('data.0.is_liked', false);
    }

    public function test_it_does_not_run_a_query_per_photo(): void
    {
        foreach (range(1, 3) as $i) {
            $this->postWithImage('3', "p{$i}.jpg");
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->photos($this->stranger)->assertStatus(200);
        $forThree = count(DB::getQueryLog());
        DB::disableQueryLog();

        foreach (range(4, 9) as $i) {
            $this->postWithImage('3', "p{$i}.jpg");
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->photos($this->stranger)->assertStatus(200);
        $forNine = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame($forThree, $forNine, 'จำนวน query ต้องไม่โตตามจำนวนรูป');
    }

    public function test_per_page_is_capped(): void
    {
        $this->postWithImage('3', 'public.jpg');

        $this->photos($this->stranger, '?per_page=500')
            ->assertStatus(200)
            ->assertJsonPath('meta.per_page', 50);
    }

    public function test_empty_state_is_an_empty_list_not_an_error(): void
    {
        // ทั้งระบบมี post_images อยู่แถวเดียว แท็บนี้จึงว่างเกือบทุกโปรไฟล์
        $this->photos($this->stranger)
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total', 0);
    }

    public function test_unknown_user_is_404(): void
    {
        $this->actingAs($this->stranger, 'api')
            ->getJson('/api/users/no-such-user-xyz/photos')
            ->assertStatus(404);
    }
}
