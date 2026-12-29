<?php

namespace Tests\Feature\Campaign;

use App\Enums\CampaignPaymentStatus;
use App\Models\Activity;
use App\Models\Advert;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MemberTransferAccountTest extends TestCase
{
    use RefreshDatabase;

    private const ACCOUNT = [
        'bank_name' => 'Test Bank',
        'account_number' => 'test-account',
        'account_name' => 'Test Account',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        config(['campaign.transfer_account' => self::ACCOUNT]);
        Storage::fake('public');
        Storage::fake('local');
    }

    private function member(bool $verified = true): User
    {
        $user = User::factory()->create([
            'email_verified_at' => $verified ? now() : null,
            'wallet' => 500,
        ]);
        $this->actingAs($user, 'api');

        return $user;
    }

    private function payload(string $method = 'slip'): array
    {
        $payload = [
            'campaign_type' => 'advertisement',
            'scope_type' => 'public',
            'title' => 'Member transfer account test',
            'duration' => 10,
            'total_views' => 100,
            'budget_amount' => 100,
            'payment_method' => $method,
            'media_image' => UploadedFile::fake()->image('ad.png'),
        ];

        if ($method === 'slip') {
            $payload += [
                'slip' => UploadedFile::fake()->image('slip.png'),
                'transfer_date' => today()->toDateString(),
                'transfer_time' => '12:00',
            ];
        }

        return $payload;
    }

    public function test_transfer_account_requires_authentication(): void
    {
        $this->getJson('/api/campaigns/transfer-account')->assertUnauthorized();
    }

    public function test_member_can_read_complete_account_without_email_verification(): void
    {
        $this->member(false);
        config(['campaign.transfer_account' => array_map(fn ($value) => ' '.$value.' ', self::ACCOUNT)]);

        $response = $this->getJson('/api/campaigns/transfer-account')
            ->assertOk()->assertExactJson(['success' => true, 'transfer_account' => self::ACCOUNT]);

        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
    }

    public static function incompleteAccounts(): array
    {
        $cases = [];
        foreach (array_keys(self::ACCOUNT) as $field) {
            foreach ([null, '', '   '] as $index => $value) {
                $cases[$field.'-'.$index] = [$field, $value];
            }
        }

        return $cases;
    }

    #[DataProvider('incompleteAccounts')]
    public function test_incomplete_account_returns_null_without_caching(string $field, ?string $value): void
    {
        $this->member();
        config(['campaign.transfer_account.'.$field => $value]);

        $response = $this->getJson('/api/campaigns/transfer-account')
            ->assertOk()->assertExactJson(['success' => true, 'transfer_account' => null]);

        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
    }

    #[DataProvider('incompleteAccounts')]
    public function test_slip_with_incomplete_account_creates_no_rows_or_files(string $field, ?string $value): void
    {
        $user = $this->member();
        config(['campaign.transfer_account.'.$field => $value]);
        $campaignCount = Advert::count();
        $activityCount = Activity::count();

        $this->postJson('/api/campaigns', $this->payload())
            ->assertUnprocessable()->assertJsonValidationErrors('payment_method')
            ->assertJsonPath('errors.payment_method.0', 'ขณะนี้ยังไม่เปิดรับชำระด้วยการโอนเงินธนาคาร กรุณาชำระผ่าน Wallet');

        $this->assertSame($campaignCount, Advert::count());
        $this->assertSame($activityCount, Activity::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertEquals(500, $user->fresh()->wallet);
    }

    public function test_slip_with_complete_account_creates_campaign(): void
    {
        $user = $this->member();

        $response = $this->postJson('/api/campaigns', $this->payload())
            ->assertCreated()->assertJsonPath('success', true);

        $campaign = Advert::findOrFail($response->json('campaign.id'));
        $this->assertSame(CampaignPaymentStatus::PENDING_SLIP, $campaign->payment_status);
        $this->assertEquals($user->id, $campaign->advertiser_id);
        Storage::disk('local')->assertExists('images/adverts/slips/'.$campaign->getRawOriginal('slip'));
        Storage::disk('public')->assertExists('images/adverts/medias/'.$campaign->getRawOriginal('media_image'));
        $this->assertEquals(500, $user->fresh()->wallet);
    }

    public function test_wallet_with_missing_account_still_creates_paid_campaign(): void
    {
        $user = $this->member();
        config(['campaign.transfer_account' => []]);

        $response = $this->postJson('/api/campaigns', $this->payload('wallet'))
            ->assertCreated()->assertJsonPath('success', true);

        $campaign = Advert::findOrFail($response->json('campaign.id'));
        $this->assertSame(CampaignPaymentStatus::PAID, $campaign->payment_status);
        $this->assertEquals(400, $user->fresh()->wallet);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }
}
