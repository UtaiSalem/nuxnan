<?php

namespace Tests\Feature\Earn;

use App\Http\Resources\Earn\DonateResource;
use App\Models\Donate;
use App\Models\PlearndAdmin;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DonateResourcePrivacyTest extends TestCase
{
    use RefreshDatabase;

    private User $donor;

    private User $stranger;

    private User $admin;

    private User $superAdmin;

    private Donate $donation;

    private Donate $anonymous;

    private const PRIVATE_DONATION_KEYS = ['transaction_id', 'donor_address', 'payment_method', 'notes', 'review_note', 'approved_by'];

    protected function setUp(): void
    {
        parent::setUp();
        User::factory()->create(['id' => 1]);
        $this->donor = User::factory()->create(['email_verified_at' => now(), 'phone_number' => '0812345678', 'wallet' => 125]);
        $this->stranger = User::factory()->create(['email_verified_at' => now()]);
        $this->admin = User::factory()->create(['email_verified_at' => now()]);
        PlearndAdmin::create(['user_id' => $this->admin->id]);
        $this->superAdmin = User::factory()->create(['email_verified_at' => now()]);
        Role::firstOrCreate(['name' => 'SUPER_ADMIN'], ['display_name' => 'Super Admin', 'status' => 1]);
        $this->superAdmin->assignRole('SUPER_ADMIN');
        $this->donation = $this->makeDonation($this->donor);
        $this->anonymous = $this->makeDonation(null);
    }

    private function makeDonation(?User $donor): Donate
    {
        return Donate::create([
            'donor_id' => $donor?->id, 'user_id' => $donor?->id, 'donor_name' => $donor?->name ?? 'Anonymous',
            'amounts' => 100, 'slip' => 'fixture.jpg', 'transfer_date' => now()->toDateString(),
            'transfer_time' => '12:00:00', 'status' => 1, 'remaining_points' => 10000,
            'payment_method' => 'slip', 'transaction_id' => 'TX-PRIVATE', 'notes' => 'Private note',
            'review_note' => 'Private review', 'approved_by' => $this->admin->id,
        ]);
    }

    private function assertPublicUser(?array $user): void
    {
        $this->assertNotNull($user);
        $this->assertIsArray($user);
        $this->assertArrayHasKey('id', $user);
        foreach (['email', 'phone', 'phone_number', 'wallet'] as $key) {
            $this->assertArrayNotHasKey($key, $user);
        }
    }

    private function assertPublicDonation(array $donation): void
    {
        foreach (self::PRIVATE_DONATION_KEYS as $key) {
            $this->assertArrayNotHasKey($key, $donation);
        }
    }

    public function test_signed_in_stranger_widget_and_listing_only_expose_public_donors(): void
    {
        $this->actingAs($this->stranger, 'api');
        foreach ([['/api/donates/widget', 'donates'], ['/api/donates', 'donates.data']] as [$url, $path]) {
            $rows = $this->getJson($url)->assertOk()->json($path);
            $this->assertNotEmpty($rows);
            $identified = 0;
            foreach ($rows as $row) {
                $this->assertPublicDonation($row);
                if ($row['id'] === $this->donation->id) {
                    $identified++;
                    $this->assertPublicUser($row['donor']);
                    $this->assertSame($this->donor->id, $row['donor']['id']);
                }
            }
            $this->assertSame(1, $identified);
        }
    }

    public function test_donor_history_retains_private_fields(): void
    {
        $rows = $this->actingAs($this->donor, 'api')->getJson('/api/donates/history')->assertOk()->json('donates');
        $this->assertNotEmpty($rows);
        $this->assertCount(1, $rows);
        $this->assertNotNull($rows[0]['donor']);
        $this->assertSame($this->donor->email, $rows[0]['donor']['email']);
        $this->assertSame('TX-PRIVATE', $rows[0]['transaction_id']);
        foreach (self::PRIVATE_DONATION_KEYS as $key) {
            $this->assertArrayHasKey($key, $rows[0]);
        }
    }

    public function test_verified_plearnd_admin_and_super_admin_keep_full_donation_data(): void
    {
        $this->assertTrue($this->admin->isPlearndAdmin());
        $this->assertTrue($this->superAdmin->isSuperAdmin());
        foreach ([$this->admin, $this->superAdmin] as $viewer) {
            $data = $this->actingAs($viewer->fresh(), 'api')
                ->getJson('/api/plearnd-admin/supports/donates/'.$this->donation->id)->assertOk()->json('donate');
            $this->assertNotNull($data['donor']);
            $this->assertSame($this->donor->email, $data['donor']['email']);
            $this->assertSame('TX-PRIVATE', $data['transaction_id']);
            foreach (self::PRIVATE_DONATION_KEYS as $key) {
                $this->assertArrayHasKey($key, $data);
            }
        }
    }

    public function test_anonymous_donations_have_null_donors_for_every_viewer(): void
    {
        $guestRows = $this->getJson('/api/donates/available')->assertOk()->json('donates.data');
        $this->assertNotEmpty($guestRows);
        $anonymous = collect($guestRows)->firstWhere('id', $this->anonymous->id);
        $this->assertNotNull($anonymous);
        $this->assertNull($anonymous['donor']);
        foreach ([$this->stranger, $this->donor, $this->admin, $this->superAdmin] as $viewer) {
            $rows = $this->actingAs($viewer->fresh(), 'api')->getJson('/api/donates/widget')->assertOk()->json('donates');
            $this->assertNotEmpty($rows);
            $anonymous = collect($rows)->firstWhere('id', $this->anonymous->id);
            $this->assertNotNull($anonymous);
            $this->assertNull($anonymous['donor']);
        }
    }

    public function test_newsfeed_strangers_and_donations_have_public_shapes(): void
    {
        $response = $this->actingAs($this->stranger, 'api')->getJson('/api/newsfeed')->assertOk();
        $people = $response->json('peopleMayKnow');
        $this->assertNotEmpty($people);
        foreach ($people as $person) {
            $this->assertPublicUser($person);
        }
        $donations = $response->json('donates');
        $this->assertNotEmpty($donations);
        $identified = 0;
        foreach ($donations as $donation) {
            $this->assertPublicDonation($donation);
            if ($donation['id'] === $this->donation->id) {
                $identified++;
                $this->assertPublicUser($donation['donor']);
            }
        }
        $this->assertSame(1, $identified);
    }

    public function test_guest_donor_lookup_only_returns_public_identity(): void
    {
        $donor = $this->getJson('/api/supports/donates/donor/'.$this->donor->personal_code)->assertOk()->json('donor');
        $this->assertPublicUser($donor);
        $this->assertSame($this->donor->id, $donor['id']);
        foreach (['name', 'username', 'avatar', 'profile_photo_url', 'personal_code'] as $key) {
            $this->assertArrayHasKey($key, $donor);
        }
    }

    public function test_private_admin_flag_is_cached_per_request_and_viewer(): void
    {
        $request = Request::create('/');
        $viewer = $this->stranger->fresh();
        $request->setUserResolver(fn () => $viewer);
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            foreach ([$this->donation, $this->anonymous, $this->donation] as $donation) {
                (new DonateResource($donation))->toArray($request);
            }
            $queries = collect(DB::getQueryLog())->filter(fn ($query) => str_contains($query['query'], 'plearnd_admins'));
            $this->assertCount(1, $queries);
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $request->setUserResolver(fn () => $this->admin);
        $data = (new DonateResource($this->donation))->resolve($request);
        $this->assertSame('TX-PRIVATE', $data['transaction_id']);
    }
}
