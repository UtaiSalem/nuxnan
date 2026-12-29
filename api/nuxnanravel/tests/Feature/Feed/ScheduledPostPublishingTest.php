<?php

namespace Tests\Feature\Feed;

use App\Http\Resources\UserResource;
use App\Models\Activity;
use App\Models\Post;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * โพสต์ตั้งเวลาต้องโผล่ตอนถึงเวลา ไม่ใช่ตั้งแต่วินาทีที่กดตั้ง
 *
 * ของเดิม: หน้าโปรไฟล์ไม่ได้เช็ก is_published เลย คนอื่นจึงเห็นโพสต์ตั้งเวลาทันที
 * และไม่มีใครเรียก PostService::publishScheduledPost() เลย โพสต์จึงค้าง is_published = 0 ตลอดไป
 * ⇒ ฟีดไม่เคยแสดงมันเลยแม้ถึงเวลาแล้ว แต่โปรไฟล์แสดงตั้งแต่ยังไม่ถึงเวลา
 */
class ScheduledPostPublishingTest extends TestCase
{
    use RefreshDatabase;

    private User $author;

    private User $friend;

    private User $stranger;

    /** @var array<string, int> ชื่อโพสต์ => id ของกิจกรรม */
    private array $posts = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->author = User::factory()->create();
        $this->friend = User::factory()->create();
        $this->stranger = User::factory()->create();
        $this->author->befriend($this->friend);
        $this->friend->acceptFriendRequest($this->author);
    }

    /** โพสต์ครบสามสถานะของเจ้าของโปรไฟล์ */
    private function seedPosts(): void
    {
        $this->posts = [
            'published' => $this->publish(),
            'scheduled' => $this->publish(['is_published' => false, 'is_scheduled' => true, 'scheduled_at' => now()->addHours(2)]),
            'draft' => $this->publish(['is_published' => false]),
        ];
    }

    private function publish(array $attributes = []): int
    {
        $post = Post::create($attributes + [
            'user_id' => $this->author->id,
            'content' => 'ข้อความ',
            'privacy_settings' => 3,
            'is_published' => true,
        ]);

        return $post->activity()->create(['user_id' => $this->author->id, 'activity_type' => 'create_post'])->id;
    }

    private function profileUrl(string $tab): string
    {
        return "/api/users/{$this->author->id}/{$tab}";
    }

    /** @return array<int, string> ชื่อโพสต์ที่ผู้ชมคนนี้เปิดเห็นบนโปรไฟล์ */
    private function listedFor(User $viewer): array
    {
        $response = $this->actingAs($viewer->fresh(), 'api')->getJson($this->profileUrl('activities'))->assertOk();

        return array_map(fn ($id) => array_search($id, $this->posts, true), array_column($response->json('activities'), 'id'));
    }

    public function test_a_scheduled_post_stays_off_other_peoples_profile_until_it_is_due(): void
    {
        $this->seedPosts();

        $this->assertEqualsCanonicalizing(['published', 'scheduled', 'draft'], $this->listedFor($this->author), 'เจ้าของยังต้องเห็นของตัวเองทุกสถานะ');
        foreach ([$this->friend, $this->stranger] as $viewer) {
            $this->assertSame(['published'], $this->listedFor($viewer));
        }
    }

    /** ตัวเลขทุกจุดต้องไม่ขัดกับรายการ ไม่งั้นโปรไฟล์ขึ้น 3 โพสต์แต่เปิดได้ใบเดียว */
    public function test_every_post_count_matches_the_list_while_a_post_waits_for_its_time(): void
    {
        $this->seedPosts();

        foreach ([[$this->author, 3], [$this->friend, 1], [$this->stranger, 1]] as [$viewer, $visible]) {
            $this->actingAs($viewer->fresh(), 'api')->getJson($this->profileUrl('show'))->assertOk()
                ->assertJsonPath('data.posts_count', $visible)
                ->assertJsonPath('data.counts.posts', $visible);
            $this->getJson($this->profileUrl('stats'))->assertOk()->assertJsonPath('data.posts', $visible);

            foreach ([$this->author->fresh(), User::withCardCounts()->findOrFail($this->author->id)] as $user) {
                $card = (new UserResource($user))->resolve(request());
                $this->assertSame([$visible, $visible], [$card['posts_count'], $card['posts']]);
            }
        }
    }

    public function test_the_command_publishes_only_the_posts_whose_time_has_come(): void
    {
        $this->seedPosts();
        $this->travelTo(now()->addHours(3));
        $this->posts['later'] = $this->publish(['is_published' => false, 'is_scheduled' => true, 'scheduled_at' => now()->addDay()]);

        $this->artisan('posts:publish-scheduled')->assertSuccessful();

        $state = fn (string $name) => Activity::findOrFail($this->posts[$name])
            ->activityable()->first()->only(['is_published', 'is_scheduled']);
        $this->assertSame(['is_published' => true, 'is_scheduled' => false], $state('scheduled'), 'ถึงเวลาแล้วต้องเผยแพร่');
        $this->assertSame(['is_published' => false, 'is_scheduled' => false], $state('draft'), 'ฉบับร่างที่ไม่ได้ตั้งเวลาต้องไม่ถูกแตะ');
        $this->assertSame(['is_published' => false, 'is_scheduled' => true], $state('later'), 'ยังไม่ถึงเวลาต้องรอต่อ');
    }

    public function test_a_post_published_on_time_reaches_everyone(): void
    {
        $this->seedPosts();
        $this->travelTo(now()->addHours(3));

        $this->artisan('posts:publish-scheduled')->assertSuccessful();

        $this->assertEqualsCanonicalizing(['published', 'scheduled'], $this->listedFor($this->stranger));
        $this->assertContains($this->posts['scheduled'], Activity::forNewsfeed($this->friend->fresh())->pluck('activities.id')->all(), 'ฟีดข่าวของเพื่อนต้องเห็นด้วย');
    }

    /** ไทม์ไลน์เรียงตามเวลาของกิจกรรม ถ้าไม่ขยับ โพสต์ที่ตั้งเวลาไว้นานจะไปโผล่ใต้โพสต์เก่าจนไม่มีใครเห็น */
    public function test_publishing_moves_the_post_to_the_moment_it_went_live(): void
    {
        $this->seedPosts();
        $this->travelTo(now()->addHours(3));

        $this->artisan('posts:publish-scheduled')->assertSuccessful();

        $this->assertSame(now()->toDateTimeString(), Activity::findOrFail($this->posts['scheduled'])->created_at->toDateTimeString());
        $this->assertSame(['scheduled', 'published'], $this->listedFor($this->stranger), 'โพสต์ที่เพิ่งเผยแพร่ต้องอยู่บนสุด');
    }

    /** คำสั่งที่ไม่มีใครเรียกคือต้นเหตุเดิม: ต้องมีคิวรันจริง ไม่ใช่แค่มีไฟล์คำสั่ง */
    public function test_the_scheduler_runs_the_command(): void
    {
        $commands = collect(app(Schedule::class)->events())->map(fn ($event) => $event->command);

        $this->assertTrue($commands->contains(fn ($command) => str_contains((string) $command, 'posts:publish-scheduled')));
    }
}
