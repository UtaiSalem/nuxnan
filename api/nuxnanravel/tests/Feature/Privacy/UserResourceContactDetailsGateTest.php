<?php

namespace Tests\Feature\Privacy;

use App\Http\Resources\UserResource;
use App\Models\PlearndAdmin;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserResourceContactDetailsGateTest extends TestCase
{
    use RefreshDatabase;

    private const PRIVATE_KEYS = [
        'email',
        'phone',
        'phone_number',
        'wallet',
        'personal_code',
        'is_plearnd_admin',
        'is_super_admin',
    ];

    private const PUBLIC_KEYS = [
        'id',
        'name',
        'username',
        'points',
        'reference_code',
        'is_email_verified',
    ];

    private User $victim;

    private User $stranger;

    private User $platformAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        User::factory()->create(['id' => 1, 'pp' => 100000]); // บัญชีระบบของโปรเจคนี้

        $this->victim = User::factory()->create([
            'email' => 'gate-probe-victim@example.test',
            'phone_number' => '0899999002',
            'personal_code' => '99000002',
            'name' => 'Gate Probe Victim',
            'pp' => 50000,
            'password' => Hash::make('probe-password-1234'),
            'email_verified_at' => now(),
        ]);

        $this->stranger = User::factory()->create(['email_verified_at' => now()]);
        $this->platformAdmin = User::factory()->create(['email_verified_at' => now()]);
        PlearndAdmin::create(['user_id' => $this->platformAdmin->id]);
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveFor(?User $viewer, User $target): array
    {
        $request = Request::create('/api/probe');
        $request->setUserResolver(fn () => $viewer);

        $relations = array_keys($target->getRelations());
        $fresh = $relations === [] ? $target->fresh() : $target->fresh($relations);

        return (new UserResource($fresh))->resolve($request);
    }

    public function test_owner_sees_own_contact_details(): void
    {
        $data = $this->resolveFor($this->victim, $this->victim);

        foreach (self::PRIVATE_KEYS as $key) {
            $this->assertArrayHasKey($key, $data);
        }

        $this->assertSame($this->victim->email, $data['email']);
    }

    public function test_platform_admin_sees_other_users_contact_details(): void
    {
        $data = $this->resolveFor($this->platformAdmin, $this->victim);

        foreach (self::PRIVATE_KEYS as $key) {
            $this->assertArrayHasKey($key, $data);
        }

        $this->assertSame($this->victim->email, $data['email']);
    }

    public function test_stranger_does_not_see_contact_details(): void
    {
        $data = $this->resolveFor($this->stranger, $this->victim);

        foreach (self::PRIVATE_KEYS as $key) {
            $this->assertArrayNotHasKey($key, $data);
        }

        foreach (self::PUBLIC_KEYS as $key) {
            $this->assertArrayHasKey($key, $data);
        }
    }

    public function test_guest_does_not_see_contact_details(): void
    {
        $data = $this->resolveFor(null, $this->victim);

        foreach (self::PRIVATE_KEYS as $key) {
            $this->assertArrayNotHasKey($key, $data);
        }

        foreach (self::PUBLIC_KEYS as $key) {
            $this->assertArrayHasKey($key, $data);
        }
    }

    public function test_profile_block_hides_address_birthdate_postal_code_and_location_from_others(): void
    {
        UserProfile::create([
            'user_id' => $this->victim->id,
            'address' => '123 Secret Privacy Lane',
            'birthdate' => '1995-04-12',
            'postal_code' => '10110',
            'bio' => 'Public bio for gate probe',
            'location' => 'Bangkok, Thailand',
        ]);

        $strangerView = $this->resolveFor($this->stranger, $this->victim->load('profile'));
        $this->assertIsArray($strangerView['profile']);
        $this->assertNull($strangerView['profile']['address']);
        $this->assertNull($strangerView['profile']['birthdate']);
        $this->assertNull($strangerView['profile']['postal_code']);
        $this->assertNotNull($strangerView['profile']['bio']);
        $this->assertNull($strangerView['profile']['location']);

        $ownerView = $this->resolveFor($this->victim, $this->victim->load('profile'));
        $this->assertIsArray($ownerView['profile']);
        $this->assertNotNull($ownerView['profile']['address']);
        $this->assertNotNull($ownerView['profile']['birthdate']);
        $this->assertNotNull($ownerView['profile']['postal_code']);
        $this->assertNotNull($ownerView['profile']['location']);
    }

    public function test_login_response_still_carries_own_contact_details(): void
    {
        $res = $this->postJson('/api/login', [
            'login' => 'gate-probe-victim@example.test',
            'password' => 'probe-password-1234',
        ])->assertOk();

        $this->assertSame($this->victim->email, $res->json('user.email'));
        $this->assertArrayHasKey('is_plearnd_admin', $res->json('user'));
    }

    public function test_me_endpoint_returns_own_contact_details(): void
    {
        $res = $this->actingAs($this->victim, 'api')
            ->getJson('/api/me')
            ->assertOk();

        $this->assertSame($this->victim->email, $res->json('data.email'));
    }

    public function test_public_welcome_does_not_leak_contact_details(): void
    {
        $res = $this->getJson('/api/welcome')->assertOk();

        $body = $res->getContent();
        $this->assertStringContainsString($this->victim->name, $body);
        $this->assertStringNotContainsString($this->victim->email, $body);
        $this->assertStringNotContainsString($this->victim->phone_number, $body);

        // หมายเหตุ: donateRecipients ใช้ PublicLeaderboardUserResource ซึ่งตั้งใจส่ง personal_code
        // ตามหน้าแรก (ล็อกไว้ใน PublicUserDataLeakTest::test_welcome_recipients_and_ceo_have_no_private_columns)
        // ส่วน ceo ใช้ PublicUserResource ต้องไม่ส่งทั้ง email, phone, wallet และ personal_code
        $this->assertArrayNotHasKey('personal_code', $res->json('ceo'));
        foreach ($res->json('donateRecipients') as $recipient) {
            foreach (['email', 'phone', 'phone_number', 'wallet'] as $key) {
                $this->assertArrayNotHasKey($key, $recipient);
            }
        }
    }
}
