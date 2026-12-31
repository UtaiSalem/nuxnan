<?php

namespace Tests\Feature\Feed;

use App\Models\User;
use App\Services\LocationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * `GET /api/posts-near-location` → `LocationService::getPostsNearLocation()`
 *
 * ต้องคืนเฉพาะโพสต์สาธารณะที่ "เผยแพร่แล้วจริง ณ เวลานี้" ตามนิยามของ `Post::scopePublished()`
 * — โพสต์ตั้งเวลาที่ยังไม่ถึงกำหนดต้องไม่หลุดออกไป
 */
class PostsNearLocationPrivacyTest extends TestCase
{
    use RefreshDatabase;

    private const LAT = 13.7563;

    private const LNG = 100.5018;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        // scopeNear() ใช้ acos/radians ซึ่ง sqlite ไม่มี — เทสต์นี้มีความหมายเฉพาะบน MySQL จริง
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('ต้องรันบน MySQL: php artisan test -c phpunit.mysql.xml');
        }

        $this->owner = User::factory()->create();
    }

    private function insert(string $table, array $attributes): int
    {
        return DB::table($table)->insertGetId($attributes + ['created_at' => now(), 'updated_at' => now()]);
    }

    private function makeNearbyPost(array $attributes = []): int
    {
        $postId = $this->insert('posts', $attributes + [
            'user_id' => $this->owner->id,
            'content' => 'nearby post fixture',
            'privacy_settings' => '3',
            'is_published' => 1,
        ]);

        $this->insert('post_locations', [
            'post_id' => $postId,
            'name' => 'Bangkok fixture',
            'latitude' => self::LAT,
            'longitude' => self::LNG,
        ]);

        return $postId;
    }

    private function nearbyIds(): array
    {
        $result = app(LocationService::class)->getPostsNearLocation(self::LAT, self::LNG, 10);

        return array_column($result, 'id');
    }

    public function test_nearby_posts_include_published_public_posts(): void
    {
        $public = $this->makeNearbyPost();

        $this->assertContains($public, $this->nearbyIds());
    }

    public function test_nearby_posts_hide_pending_scheduled_posts(): void
    {
        $published = $this->makeNearbyPost();
        $pending = $this->makeNearbyPost([
            'is_published' => 1, 'is_scheduled' => 1, 'scheduled_at' => now()->addDay(),
        ]);

        $ids = $this->nearbyIds();

        $this->assertContains($published, $ids);
        $this->assertNotContains($pending, $ids);
    }

    public function test_nearby_posts_include_due_scheduled_posts(): void
    {
        $due = $this->makeNearbyPost([
            'is_published' => 1, 'is_scheduled' => 1, 'scheduled_at' => now()->subDay(),
        ]);

        $this->assertContains($due, $this->nearbyIds());
    }

    public function test_nearby_posts_hide_drafts_and_non_public_posts(): void
    {
        $published = $this->makeNearbyPost();
        $draft = $this->makeNearbyPost(['is_published' => 0]);
        $private = $this->makeNearbyPost(['privacy_settings' => '1']);
        $friendsOnly = $this->makeNearbyPost(['privacy_settings' => '2']);

        $ids = $this->nearbyIds();

        $this->assertContains($published, $ids);
        $this->assertNotContains($draft, $ids);
        $this->assertNotContains($private, $ids);
        $this->assertNotContains($friendsOnly, $ids);
    }
}
