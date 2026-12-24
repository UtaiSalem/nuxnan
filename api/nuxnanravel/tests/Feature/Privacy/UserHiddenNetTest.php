<?php

namespace Tests\Feature\Privacy;

use App\Models\PlearndAdmin;
use App\Models\Role;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Support\ContactVisibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class UserHiddenNetTest extends TestCase
{
    use RefreshDatabase;

    private User $victim;

    private User $plearndAdmin;

    private User $nonPlatformAdmin;

    private User $regularUser;

    private WalletTransaction $pendingWithdrawal;

    protected function setUp(): void
    {
        parent::setUp();

        $adminRole = Role::firstOrCreate(['name' => 'ADMIN']);

        $this->victim = User::factory()->create([
            'email' => 'hidden-net-victim@example.test',
            'phone_number' => '0898765432',
            'personal_code' => '98765432',
            'wallet' => 1234.50,
            'pp' => 2500,
            'email_verified_at' => now(),
        ]);

        // plearnd admin (ผ่าน middleware admin ด้วย role ADMIN แต่ไม่ใช่ SUPER_ADMIN)
        $this->plearndAdmin = User::factory()->create([
            'email' => 'hidden-net-plearnd-admin@example.test',
            'email_verified_at' => now(),
        ]);
        $this->plearndAdmin->roles()->syncWithoutDetaching([$adminRole->id]);
        PlearndAdmin::create(['user_id' => $this->plearndAdmin->id]);

        // บัญชี ADMIN ที่ไม่ใช่ plearnd admin และไม่ใช่ super admin
        $this->nonPlatformAdmin = User::factory()->create([
            'email' => 'hidden-net-plain-admin@example.test',
            'email_verified_at' => now(),
        ]);
        $this->nonPlatformAdmin->roles()->syncWithoutDetaching([$adminRole->id]);

        $this->regularUser = User::factory()->create([
            'email' => 'hidden-net-regular@example.test',
            'email_verified_at' => now(),
        ]);

        $this->pendingWithdrawal = WalletTransaction::create([
            'user_id' => $this->victim->id,
            'transaction_type' => 'withdraw',
            'amount' => 500.00,
            'balance_before' => 1734.50,
            'balance_after' => 1234.50,
            'currency' => 'THB',
            'description' => 'Pending withdrawal for hidden-net probe',
            'status' => 'pending',
        ]);
    }

    public function test_user_to_array_omits_hidden_contact_and_wallet_fields(): void
    {
        $array = $this->victim->fresh()->toArray();

        foreach (['email', 'phone_number', 'personal_code', 'wallet'] as $hiddenKey) {
            $this->assertArrayNotHasKey($hiddenKey, $array);
        }
    }

    public function test_user_to_array_keeps_public_fields(): void
    {
        $array = $this->victim->fresh()->toArray();

        foreach (['pp', 'reference_code', 'username'] as $publicKey) {
            $this->assertArrayHasKey($publicKey, $array);
        }
    }

    public function test_user_email_property_remains_readable_directly(): void
    {
        $fresh = $this->victim->fresh();

        $this->assertSame('hidden-net-victim@example.test', $fresh->email);
        $this->assertSame('0898765432', $fresh->phone_number);
        $this->assertSame('98765432', $fresh->personal_code);
        $this->assertSame('1234.50', (string) $fresh->wallet);
    }

    public function test_me_endpoint_still_returns_owners_own_contact_and_wallet_details(): void
    {
        $response = $this->actingAs($this->victim, 'api')
            ->getJson('/api/me')
            ->assertOk();

        $data = $response->json('data');
        $this->assertIsArray($data);
        $this->assertSame($this->victim->email, $data['email']);
        $this->assertSame($this->victim->phone_number, $data['phone_number']);
        $this->assertArrayHasKey('wallet', $data);
        $this->assertEquals(1234.50, (float) $data['wallet']);
    }

    public function test_pending_withdrawals_reveals_user_email_and_wallet_to_plearnd_admin(): void
    {
        $this->assertTrue($this->plearndAdmin->isPlearndAdmin());
        $this->assertFalse($this->plearndAdmin->isSuperAdmin());

        $response = $this->actingAs($this->plearndAdmin, 'api')
            ->getJson('/api/admin/wallet/withdrawals/pending')
            ->assertOk();

        $withdrawals = $response->json('data.withdrawals');
        $this->assertIsArray($withdrawals);

        $row = collect($withdrawals)->firstWhere('id', $this->pendingWithdrawal->id);
        $this->assertIsArray($row);
        $this->assertIsArray($row['user'] ?? null);
        $this->assertArrayHasKey('email', $row['user']);
        $this->assertArrayHasKey('wallet', $row['user']);
        $this->assertSame($this->victim->email, $row['user']['email']);
        $this->assertEquals(1234.50, (float) $row['user']['wallet']);
    }

    public function test_pending_withdrawals_hides_user_email_and_wallet_from_non_platform_admin(): void
    {
        $this->assertFalse($this->nonPlatformAdmin->isPlatformAdmin());

        $response = $this->actingAs($this->nonPlatformAdmin, 'api')
            ->getJson('/api/admin/wallet/withdrawals/pending')
            ->assertOk();

        $withdrawals = $response->json('data.withdrawals');
        $this->assertIsArray($withdrawals);

        $row = collect($withdrawals)->firstWhere('id', $this->pendingWithdrawal->id);
        $this->assertIsArray($row);
        $this->assertIsArray($row['user'] ?? null);

        foreach (['email', 'phone_number', 'personal_code', 'wallet'] as $hiddenKey) {
            $this->assertArrayNotHasKey($hiddenKey, $row['user']);
        }

        $body = $response->getContent();
        $this->assertStringNotContainsString($this->victim->email, $body);
        $this->assertStringNotContainsString($this->victim->phone_number, $body);
        $this->assertStringNotContainsString($this->victim->personal_code, $body);
    }

    public function test_pending_withdrawals_returns_403_for_regular_user(): void
    {
        $this->actingAs($this->regularUser, 'api')
            ->getJson('/api/admin/wallet/withdrawals/pending')
            ->assertForbidden();
    }

    public function test_viewer_is_platform_admin_returns_false_outside_authenticated_request(): void
    {
        $this->app->instance('request', Request::create('/api/public-probe', 'GET'));

        $this->assertFalse(ContactVisibility::viewerIsPlatformAdmin());
    }
}
