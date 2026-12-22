<?php

namespace Tests\Feature\Feed;

use App\Http\Resources\Learn\Academy\AcademyPostResource;
use App\Models\AcademyPost;
use App\Models\EventRegistration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * การ์ดกิจกรรมในฟีดต้องบอกได้ว่า "ผู้ใช้ที่กำลังดูอยู่" ลงทะเบียนแล้วหรือยัง
 *
 * embed_data.requires_register คือค่าของกิจกรรม (ต้องลงทะเบียนไหม) ไม่ใช่ของผู้ใช้
 */
class FeedEventRegistrationStatusTest extends TestCase
{
    use RefreshDatabase;

    private User $viewer;

    private int $academy;

    private int $event;

    protected function setUp(): void
    {
        parent::setUp();
        EventRegistration::forgetUserStatusMap();

        $this->viewer = User::factory()->create();
        $this->academy = DB::table('academies')->insertGetId([
            'user_id' => $this->viewer->id,
            'name' => fake()->uuid(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->event = $this->schoolEvent();
    }

    private function schoolEvent(): int
    {
        return DB::table('school_events')->insertGetId([
            'academy_id' => $this->academy,
            'created_by' => $this->viewer->id,
            'title' => 'กิจกรรมทดสอบ',
            'start_datetime' => now()->addWeek(),
            'requires_registration' => true,
            'status' => 'published',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function eventPost(?int $eventId = null): AcademyPost
    {
        return AcademyPost::create([
            'academy_id' => $this->academy,
            'user_id' => $this->viewer->id,
            'content' => 'กิจกรรมทดสอบ',
            'post_type' => 'event',
            'embed_data' => [
                'event_id' => $eventId ?? $this->event,
                'event_title' => 'กิจกรรมทดสอบ',
                'requires_register' => true,
            ],
        ]);
    }

    private function register(string $status, ?int $eventId = null, ?User $user = null): EventRegistration
    {
        return EventRegistration::create([
            'event_id' => $eventId ?? $this->event,
            'user_id' => ($user ?? $this->viewer)->id,
            'status' => $status,
        ]);
    }

    private function render(AcademyPost $post): array
    {
        EventRegistration::forgetUserStatusMap();

        return (new AcademyPostResource($post))->resolve(request());
    }

    public function test_not_registered_user_sees_is_registered_false(): void
    {
        $this->actingAs($this->viewer, 'api');

        $payload = $this->render($this->eventPost());

        $this->assertSame(
            ['is_registered' => false, 'status' => null],
            $payload['event_registration']
        );
    }

    public function test_pending_registration_counts_as_registered(): void
    {
        $this->register(EventRegistration::STATUS_PENDING);
        $this->actingAs($this->viewer, 'api');

        $payload = $this->render($this->eventPost());

        $this->assertSame(
            ['is_registered' => true, 'status' => 'pending'],
            $payload['event_registration']
        );
    }

    public function test_confirmed_registration_counts_as_registered(): void
    {
        $this->register(EventRegistration::STATUS_CONFIRMED);
        $this->actingAs($this->viewer, 'api');

        $payload = $this->render($this->eventPost());

        $this->assertSame(
            ['is_registered' => true, 'status' => 'confirmed'],
            $payload['event_registration']
        );
    }

    public function test_cancelled_registration_counts_as_not_registered(): void
    {
        $this->register(EventRegistration::STATUS_CANCELLED);
        $this->actingAs($this->viewer, 'api');

        $payload = $this->render($this->eventPost());

        // controller ยอมให้สมัครใหม่ ⇒ ปุ่ม "ลงทะเบียน" ต้องกลับมา
        $this->assertSame(
            ['is_registered' => false, 'status' => 'cancelled'],
            $payload['event_registration']
        );
    }

    public function test_guest_gets_no_event_registration_key(): void
    {
        $this->register(EventRegistration::STATUS_CONFIRMED);

        $payload = $this->render($this->eventPost());

        $this->assertArrayNotHasKey('event_registration', $payload);
    }

    public function test_non_event_post_gets_no_event_registration_key(): void
    {
        $this->actingAs($this->viewer, 'api');

        $post = AcademyPost::create([
            'academy_id' => $this->academy,
            'user_id' => $this->viewer->id,
            'content' => 'โพสต์ธรรมดา',
            'post_type' => 'regular',
        ]);

        $this->assertArrayNotHasKey('event_registration', $this->render($post));
    }

    public function test_other_users_registrations_are_never_exposed(): void
    {
        $other = User::factory()->create();
        $this->register(EventRegistration::STATUS_CONFIRMED, user: $other);
        $this->actingAs($this->viewer, 'api');

        $payload = $this->render($this->eventPost());

        $this->assertSame(
            ['is_registered' => false, 'status' => null],
            $payload['event_registration']
        );
        $this->assertStringNotContainsString((string) $other->id, json_encode($payload['event_registration']));
    }

    public function test_many_event_posts_cost_one_registration_query(): void
    {
        $posts = collect();
        for ($i = 0; $i < 5; $i++) {
            $eventId = $this->schoolEvent();
            $this->register(EventRegistration::STATUS_CONFIRMED, $eventId);
            $posts->push($this->eventPost($eventId));
        }

        $this->actingAs($this->viewer, 'api');
        EventRegistration::forgetUserStatusMap();

        $queries = 0;
        DB::listen(function ($query) use (&$queries) {
            if (str_contains($query->sql, 'event_registrations')) {
                $queries++;
            }
        });

        foreach ($posts as $post) {
            $payload = (new AcademyPostResource($post))->resolve(request());
            $this->assertTrue($payload['event_registration']['is_registered']);
        }

        $this->assertSame(1, $queries, 'ฟีดต้องยิง query event_registrations ครั้งเดียวต่อหน้า ไม่ใช่ต่อโพสต์');
    }
}
