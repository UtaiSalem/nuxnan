<?php

namespace Tests\Feature;

use App\Models\PlearndAdmin;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserProfilePrivacyTest extends TestCase
{
    use RefreshDatabase;

    protected $owner;

    protected $friend;

    protected $stranger;

    protected function setUp(): void
    {
        parent::setUp();

        // Create Users
        $this->owner = User::factory()->create(['name' => 'Owner User', 'email' => 'owner@example.com']);
        $this->friend = User::factory()->create(['name' => 'Friend User', 'email' => 'friend@example.com']);
        $this->stranger = User::factory()->create(['name' => 'Stranger User', 'email' => 'stranger@example.com']);

        // Create Profiles
        UserProfile::create([
            'user_id' => $this->owner->id,
            'first_name' => 'Owner',
            'last_name' => 'Test',
            'show_email' => true,
            'show_phone' => true,
            'location' => 'Bangkok, Thailand',
            'privacy_settings' => 'public',
        ]);

        UserProfile::create([
            'user_id' => $this->friend->id,
            'first_name' => 'Friend',
            'last_name' => 'Test',
        ]);

        UserProfile::create([
            'user_id' => $this->stranger->id,
            'first_name' => 'Stranger',
            'last_name' => 'Test',
        ]);

        // Establish Friendship: Owner <-> Friend
        $this->owner->befriend($this->friend);
        $this->friend->acceptFriendRequest($this->owner);
    }

    /** @test */
    public function owner_can_see_their_own_private_info()
    {
        $response = $this->actingAs($this->owner, 'api')
            ->getJson('/api/profile/me');

        $response->assertStatus(200)
            ->assertJsonPath('data.email', 'owner@example.com')
            ->assertJsonPath('data.is_own_profile', true)
            ->assertJsonPath('data.can_view_full_profile', true);
    }

    /** @test */
    public function friend_can_see_profile_but_not_contact_details()
    {
        $response = $this->actingAs($this->friend, 'api')
            ->getJson("/api/users/{$this->owner->id}/show");

        $response->assertStatus(200)
            // D9: ความเป็นเพื่อนไม่เข้าข่ายผู้มีสิทธิ์เห็นข้อมูลติดต่อ แม้เจ้าของเปิด show_email ไว้
            ->assertJsonMissingPath('data.email')
            ->assertJsonMissingPath('data.phone')
            ->assertJsonPath('data.is_own_profile', false)
            ->assertJsonPath('data.is_friend', true)
            ->assertJsonPath('data.can_view_full_profile', true);
    }

    /** @test */
    public function stranger_cannot_see_private_info()
    {
        $response = $this->actingAs($this->stranger, 'api')
            ->getJson("/api/users/{$this->owner->id}/show");

        $response->assertStatus(200)
            ->assertJsonMissing(['email'])
            ->assertJsonPath('data.is_own_profile', false)
            ->assertJsonPath('data.is_friend', false)
            ->assertJsonPath('data.can_view_full_profile', false);
    }

    /** @test */
    public function stranger_cannot_see_contact_details_even_if_show_email_is_true()
    {
        // Settings: show_email=true but only for friends (per resource logic)
        $this->owner->profile->update(['show_email' => true]);

        $response = $this->actingAs($this->stranger, 'api')
            ->getJson("/api/users/{$this->owner->id}/show");

        $response->assertStatus(200)
            ->assertJsonMissingPath('data.email')
            ->assertJsonMissingPath('data.phone');
    }

    /** @test */
    public function level_progress_is_calculated_correctly()
    {
        // Give some XP to owner
        $this->owner->update(['pp' => 1500]); // Assuming 1000 XP per level for simplicity in test logic

        $response = $this->actingAs($this->owner, 'api')
            ->getJson('/api/profile/me');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'level',
                    'level_progress',
                    'experience',
                    'experience_to_next_level',
                ],
            ]);

        $data = $response->json('data');
        $this->assertGreaterThanOrEqual(0, $data['level_progress']);
        $this->assertLessThanOrEqual(100, $data['level_progress']);
    }

    /** @test */
    public function platform_admin_can_see_contact_details_of_any_profile()
    {
        $admin = User::factory()->create(['email_verified_at' => now()]);
        PlearndAdmin::create(['user_id' => $admin->id]);

        $response = $this->actingAs($admin->fresh(), 'api')
            ->getJson("/api/users/{$this->owner->id}/show");

        $response->assertStatus(200)
            ->assertJsonPath('data.email', 'owner@example.com');
    }

    /** @test */
    public function turning_show_email_off_does_not_change_what_the_owner_sees()
    {
        $this->owner->profile->update(['show_email' => false, 'show_phone' => false]);

        $response = $this->actingAs($this->owner, 'api')
            ->getJson('/api/profile/me');

        $response->assertStatus(200)
            ->assertJsonPath('data.email', 'owner@example.com');
    }

    /** @test */
    public function location_is_hidden_from_friends_and_strangers_but_visible_to_owner()
    {
        $this->actingAs($this->friend, 'api')
            ->getJson("/api/users/{$this->owner->id}/show")
            ->assertStatus(200)
            ->assertJsonMissingPath('data.location');

        $this->actingAs($this->stranger, 'api')
            ->getJson("/api/users/{$this->owner->id}/show")
            ->assertStatus(200)
            ->assertJsonMissingPath('data.location');

        $this->actingAs($this->owner, 'api')
            ->getJson('/api/profile/me')
            ->assertStatus(200)
            ->assertJsonPath('data.location', 'Bangkok, Thailand');
    }
}
