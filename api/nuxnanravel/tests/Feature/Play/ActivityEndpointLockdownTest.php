<?php

namespace Tests\Feature\Play;

use App\Models\Activity;
use App\Models\Donate;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ActivityEndpointLockdownTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $viewer;

    private Post $post;

    private Activity $activity;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create();
        $this->viewer = User::factory()->create();
        $this->post = Post::create([
            'user_id' => $this->owner->id,
            'content' => 'Public post for activity endpoint lockdown',
            'privacy_settings' => '3',
        ]);
        $this->activity = Activity::create([
            'user_id' => $this->owner->id,
            'activityable_type' => Post::class,
            'activityable_id' => $this->post->id,
            'activity_type' => 'post',
            'privacy_settings' => 3,
        ]);
    }

    public function test_another_user_cannot_delete_a_post_through_activities(): void
    {
        $res = $this->actingAs($this->viewer, 'api')->deleteJson("/api/activities/{$this->activity->id}");

        $this->assertTrue(in_array($res->status(), [404, 405]), "Removed DELETE endpoint returned {$res->status()}");
        $this->assertDatabaseHas('activities', ['id' => $this->activity->id]);
        $this->assertDatabaseHas('posts', ['id' => $this->post->id]);
    }

    public function test_owner_cannot_delete_a_donation_ledger_row_through_activities(): void
    {
        $donateId = DB::table('donates')->insertGetId([
            'user_id' => $this->owner->id,
            'amounts' => 100,
            'slip' => 'activity-lockdown-test.jpg',
            'transfer_date' => now()->toDateString(),
        ]);
        $activity = Activity::create([
            'user_id' => $this->owner->id,
            'activityable_type' => Donate::class,
            'activityable_id' => $donateId,
            'activity_type' => 'donate',
        ]);

        $res = $this->actingAs($this->owner, 'api')->deleteJson("/api/activities/{$activity->id}");

        $this->assertTrue(in_array($res->status(), [404, 405]), "Removed donation DELETE endpoint returned {$res->status()}");
        $this->assertDatabaseHas('activities', ['id' => $activity->id]);
        $this->assertDatabaseHas('donates', ['id' => $donateId, 'deleted_at' => null]);
    }

    public function test_authenticated_activity_index_is_removed(): void
    {
        $res = $this->actingAs($this->viewer, 'api')->getJson('/api/activities');

        $this->assertTrue(in_array($res->status(), [404, 405]), "Removed GET index endpoint returned {$res->status()}");
    }

    public function test_authenticated_activity_show_is_removed(): void
    {
        $res = $this->actingAs($this->viewer, 'api')->getJson("/api/activities/{$this->activity->id}");

        $this->assertTrue(in_array($res->status(), [404, 405]), "Removed GET show endpoint returned {$res->status()}");
    }

    public function test_newsfeed_activities_still_contains_the_public_post_activity(): void
    {
        DB::table('friendships')->insert([
            'sender_type' => User::class, 'sender_id' => $this->viewer->id,
            'recipient_type' => User::class, 'recipient_id' => $this->owner->id,
            'status' => 'accepted', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($this->viewer, 'api')->getJson('/api/newsfeed/activities')
            ->assertOk()
            ->assertJsonFragment(['id' => $this->activity->id, 'action_to_id' => $this->post->id]);
    }
}
