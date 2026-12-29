<?php

namespace Tests\Feature\Wallet;

use App\Enums\CampaignPaymentStatus;
use App\Enums\CampaignReviewStatus;
use App\Enums\CampaignScopeType;
use App\Enums\CampaignType;
use App\Models\Advert;
use App\Models\PlearndAdmin;
use App\Models\PointsTransaction;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\PointsService;
use App\Services\UserStatsRecalculationService;
use App\Services\WalletService;
use App\Support\TransactionReversal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * แต้มที่ใช้ดูโฆษณาและค่ารีเซ็ตรหัสผ่านต้องมีแถว points_transactions คู่กับยอดที่เปลี่ยนเสมอ
 */
class PointsLedgerCoverageTest extends TestCase
{
    use RefreshDatabase;

    /** สมาชิกที่ยอดตั้งต้นมีแถวประวัติรองรับทั้งแต้มและเงิน */
    private function member(int $points, float $wallet = 0, array $attributes = []): User
    {
        $user = User::factory()->create(array_merge([
            'pp' => 0, 'wallet' => 0, 'email_verified_at' => now(), 'suggester_code' => '99999999',
        ], $attributes));
        if ($points > 0) {
            app(PointsService::class)->adminAdjust($user, $points, 'add', 'ยอดตั้งต้น', ['seed' => true]);
        }
        if ($wallet > 0) {
            app(WalletService::class)->deposit($user, $wallet, 'test');
        }

        return $user->refresh();
    }

    /** @return Collection<int, PointsTransaction> */
    private function ledger(User $user): Collection
    {
        return PointsTransaction::where('user_id', $user->id)->orderBy('id')->get()
            ->reject(fn (PointsTransaction $row) => isset($row->metadata['seed']))->values();
    }

    private function assertRow(PointsTransaction $row, string $type, int $amount, int $before, int $after, string $source): void
    {
        $this->assertSame(
            [$type, (float) $amount, (float) $before, (float) $after, 'completed', $source],
            [$row->transaction_type, (float) $row->amount, (float) $row->balance_before, (float) $row->balance_after, $row->status, $row->source_type],
        );
        $this->assertNotEmpty($row->description);
    }

    /** ยอดคงเหลือและตัวนับสะสมต้องคำนวณกลับจากแถวประวัติได้เท่ากันพอดี */
    private function assertPoints(User $user, int $expected): void
    {
        $user = $user->fresh();
        $ledger = app(UserStatsRecalculationService::class)->calculateExpectedPoints($user);

        $this->assertSame($expected, (int) $user->pp);
        $this->assertSame(
            ['pp' => (float) $expected, 'earned' => (float) $user->total_points_earned, 'spent' => (float) $user->total_points_spent, 'unmapped_conversions' => 0],
            $ledger,
        );
    }

    private function failPointsRow(string $type): void
    {
        PointsTransaction::creating(function (PointsTransaction $row) use ($type) {
            if ($row->transaction_type === $type) {
                throw new \RuntimeException('points ledger write failed');
            }
        });
    }

    public static function restrictedPoints(): array
    {
        return [
            'suspended' => [['points_suspended' => true]],
            'fraud frozen' => [['points_frozen_at' => '2026-12-01 00:00:00']],
        ];
    }

    // ---- ดูโฆษณา (duration 10 วินาที = 200 แต้ม) ----

    public static function viewRoutes(): array
    {
        return ['campaign' => ['/api/campaigns/%d/view'], 'legacy advert' => ['/api/advertises/%d/view']];
    }

    private function advert(array $attributes = []): Advert
    {
        $owner = $this->member(0, attributes: ['personal_code' => '99999999']);

        return Advert::create(array_merge([
            'user_id' => $owner->id,
            'campaign_type' => CampaignType::ADVERTISEMENT,
            'scope_type' => CampaignScopeType::PUBLIC,
            'title' => 'โฆษณาทดสอบ',
            'amounts' => 100,
            'budget_amount' => 100,
            'duration' => 10,
            'total_views' => 100,
            'remaining_views' => 100,
            'slip' => '',
            'media_image' => '',
            'status' => 1,
            'exchange_points' => 0,
            'transfer_date' => '2026-12-29',
            'transfer_time' => '12:00:00',
            'payment_status' => CampaignPaymentStatus::PAID,
            'review_status' => CampaignReviewStatus::APPROVED,
        ], $attributes));
    }

    private function watch(string $route, Advert $advert, User $viewer, string $key = 'view-1'): TestResponse
    {
        return $this->actingAs($viewer, 'api')->postJson(sprintf($route, $advert->id), ['idempotency_key' => $key]);
    }

    #[DataProvider('viewRoutes')]
    public function test_ad_view_writes_one_spend_row(string $route): void
    {
        $viewer = $this->member(1000);
        $advert = $this->advert();

        $this->watch($route, $advert, $viewer)->assertOk();

        $row = $this->ledger($viewer)->sole();
        $this->assertRow($row, 'spend', 200, 1000, 800, 'campaign_view');
        $this->assertSame($advert->id, (int) $row->source_id);
        $this->assertStringContainsString('โฆษณาทดสอบ', $row->description);
        $this->assertPoints($viewer, 800);
        $this->assertSame(200, $viewer->fresh()->total_points_spent);
        $this->assertSame(200, (int) $viewer->dailyPointLimits()->sole()->points_spent);
        $this->assertCount(0, $this->ledger($advert->user), 'เจ้าของโฆษณาไม่ได้แต้มจากการดู');
    }

    #[DataProvider('viewRoutes')]
    public function test_ad_view_can_use_the_last_point(string $route): void
    {
        $viewer = $this->member(200);

        $this->watch($route, $this->advert(), $viewer)->assertOk();

        $this->assertPoints($viewer, 0);
    }

    public function test_ad_view_with_insufficient_points_changes_nothing(): void
    {
        $viewer = $this->member(199);
        $advert = $this->advert();

        $this->watch('/api/campaigns/%d/view', $advert, $viewer)->assertStatus(500);
        $this->watch('/api/advertises/%d/view', $advert, $viewer)
            ->assertStatus(402)
            ->assertJsonPath('message', 'แต้มสะสม (PP) ไม่เพียงพอสำหรับการรับชมโฆษณานี้ ต้องการ 200 PP');

        $this->assertCount(0, $this->ledger($viewer));
        $this->assertPoints($viewer, 199);
        $this->assertEquals(0, $viewer->fresh()->wallet);
        $this->assertSame(100, $advert->fresh()->remaining_views);
        $this->assertDatabaseCount('advert_viewers', 0);
    }

    #[DataProvider('viewRoutes')]
    public function test_ad_view_checks_the_current_balance_not_a_stale_one(string $route): void
    {
        $viewer = $this->member(1000);
        $advert = $this->advert();
        $stale = User::find($viewer->id);
        app(PointsService::class)->spend($viewer, 900, 'test_spend', metadata: ['seed' => true]);

        $this->watch($route, $advert, $stale)->assertStatus(500);

        $this->assertCount(0, $this->ledger($viewer));
        $this->assertPoints($viewer, 100);
        $this->assertEquals(0, $viewer->fresh()->wallet);
        $this->assertDatabaseCount('advert_viewers', 0);
    }

    #[DataProvider('viewRoutes')]
    public function test_ad_view_rolls_back_when_the_points_row_fails(string $route): void
    {
        $viewer = $this->member(1000);
        $advert = $this->advert();
        $this->failPointsRow('spend');

        $this->watch($route, $advert, $viewer)->assertStatus(500);

        $this->assertCount(0, $this->ledger($viewer));
        $this->assertPoints($viewer, 1000);
        $this->assertSame(0, $viewer->fresh()->total_points_spent);
        $this->assertEquals(0, $viewer->fresh()->wallet);
        $this->assertDatabaseCount('wallet_transactions', 0);
        $this->assertDatabaseCount('advert_viewers', 0);
    }

    public function test_replaying_a_campaign_view_spends_points_once(): void
    {
        $viewer = $this->member(1000);
        $advert = $this->advert();

        $this->watch('/api/campaigns/%d/view', $advert, $viewer)->assertOk();
        $this->watch('/api/campaigns/%d/view', $advert, $viewer)->assertOk();
        $this->assertCount(1, $this->ledger($viewer));

        $this->watch('/api/campaigns/%d/view', $advert, $viewer, 'view-2')->assertOk();
        $this->assertCount(2, $this->ledger($viewer));
        $this->assertPoints($viewer, 600);
    }

    #[DataProvider('restrictedPoints')]
    public function test_ad_view_keeps_accepting_restricted_points(array $state): void
    {
        $viewer = $this->member(1000);
        $viewer->forceFill($state)->save();
        $advert = $this->advert();

        $this->watch('/api/campaigns/%d/view', $advert, $viewer)->assertOk();
        $this->watch('/api/advertises/%d/view', $advert, $viewer)->assertOk();

        $this->assertCount(2, $this->ledger($viewer));
        $this->assertPoints($viewer, 600);
    }

    #[DataProvider('viewRoutes')]
    public function test_free_ad_view_adds_no_row(string $route): void
    {
        $viewer = $this->member(0);

        $this->watch($route, $this->advert(['duration' => 0]), $viewer)->assertOk();

        $this->assertCount(0, $this->ledger($viewer));
        $this->assertPoints($viewer, 0);
    }

    // ---- แอดมินรีเซ็ตรหัสผ่าน (4,800 แต้ม · 1 บาท = 1,080 แต้ม) ----

    private function resetPassword(User $user): TestResponse
    {
        $admin = User::factory()->create(['email_verified_at' => now()]);
        PlearndAdmin::create(['user_id' => $admin->id]);

        return $this->actingAs($admin, 'api')->postJson("/api/forgot-password/reset/{$user->id}");
    }

    public static function resetCharges(): array
    {
        // แต้ม, wallet, แต้มที่แลกจากเงิน, แต้มคงเหลือ, points_deducted, money_deducted
        return [
            'points only' => [5000, 20, 0, 200, 4800, 0],
            'exactly enough points' => [4800, 0, 0, 0, 4800, 0],
            'points and wallet' => [4000, 20, 1080, 280, 4000, 1],
            'wallet only' => [0, 20, 5400, 600, 0, 5],
            // 4.47 x 1,080 = 4,827.6 ปัดเป็นจำนวนเต็มเหมือนที่คอลัมน์ pp บน MySQL ปัดให้อยู่เดิม
            'less than a whole baht left' => [0, 4.47, 4828, 28, 0, 4.47],
        ];
    }

    #[DataProvider('resetCharges')]
    public function test_password_reset_writes_a_row_for_every_points_change(int $points, float $wallet, int $topUp, int $left, int $pointsDeducted, float $moneyDeducted): void
    {
        $user = $this->member($points, $wallet);

        $this->resetPassword($user)
            ->assertOk()
            ->assertJsonPath('points_deducted', $pointsDeducted)
            ->assertJsonPath('money_deducted', fn ($value) => (float) $value === $moneyDeducted)
            ->assertJsonPath('user_remaining_points', $left);

        $rows = $this->ledger($user);
        $this->assertCount($topUp > 0 ? 2 : 1, $rows);
        if ($topUp > 0) {
            $this->assertRow($rows[0], 'admin_adjust', $topUp, $points, $points + $topUp, 'admin_adjust');
            $this->assertSame('password_reset', $rows[0]->metadata['source']);
            $payment = WalletTransaction::findOrFail($rows[0]->metadata['wallet_transaction_id']);
            $this->assertSame('password_reset', $payment->metadata['reason']);
            $this->assertEquals($moneyDeducted, $payment->amount);
        }
        $this->assertRow($rows->last(), 'spend', 4800, $points + $topUp, $left, 'password_reset');
        $this->assertPoints($user, $left);
        $this->assertSame(4800, $user->fresh()->total_points_spent);
        $this->assertSame($points + $topUp, $user->fresh()->total_points_earned);
    }

    public function test_password_reset_top_up_cannot_be_reversed_back_into_the_wallet(): void
    {
        $user = $this->member(0, 20);

        $this->resetPassword($user)->assertOk();

        foreach ($this->ledger($user) as $row) {
            $this->assertFalse(TransactionReversal::annotatePoints($row)['reversible']);
        }
    }

    public function test_password_reset_with_insufficient_balance_changes_nothing(): void
    {
        $user = $this->member(1000, 3);

        $this->resetPassword($user)->assertStatus(402)->assertJsonPath('user_points', 1000);

        $this->assertSame($user->password, $user->fresh()->password);
        $this->assertCount(0, $this->ledger($user));
        $this->assertPoints($user, 1000);
        $this->assertEquals(3, $user->fresh()->wallet);
    }

    public function test_every_password_reset_is_charged_separately(): void
    {
        $user = $this->member(9600);

        $this->resetPassword($user)->assertOk();
        $this->resetPassword($user)->assertOk();
        $this->resetPassword($user)->assertStatus(402);

        $this->assertCount(2, $this->ledger($user));
        $this->assertPoints($user, 0);
    }

    #[DataProvider('restrictedPoints')]
    public function test_password_reset_keeps_accepting_restricted_points(array $state): void
    {
        $user = $this->member(4000, 20);
        $user->forceFill($state)->save();

        $this->resetPassword($user)->assertOk();

        $this->assertCount(2, $this->ledger($user));
        $this->assertPoints($user, 280);
    }

    public static function resetRows(): array
    {
        return ['top-up row' => ['admin_adjust'], 'charge row' => ['spend']];
    }

    #[DataProvider('resetRows')]
    public function test_password_reset_rolls_back_when_a_points_row_fails(string $type): void
    {
        $user = $this->member(4000, 20);
        $this->failPointsRow($type);

        $this->resetPassword($user)->assertStatus(500);

        $this->assertSame($user->password, $user->fresh()->password);
        $this->assertCount(0, $this->ledger($user));
        $this->assertPoints($user, 4000);
        $this->assertEquals(20, $user->fresh()->wallet);
        $this->assertSame(['deposit'], WalletTransaction::where('user_id', $user->id)->pluck('transaction_type')->all());
    }

    // ---- กันจุดใหม่ ----

    /**
     * ไฟล์ที่ยังเปลี่ยน pp ตรง ๆ อยู่ (AdminPointsService เขียนแถวประวัติเองคู่กัน ที่เหลือยังไม่มีแถว)
     * แก้ไฟล์ไหนให้ผ่าน PointsService แล้วลบออกจากรายการนี้ · ห้ามเพิ่ม
     */
    private const DIRECT_POINTS_CHANGES = [
        'Http/Controllers/Api/Learn/Academy/AcademyController.php',
        'Http/Controllers/Api/Learn/Academy/AcademyPostController.php',
        'Http/Controllers/Api/Learn/Academy/AcademyPostReactionController.php',
        'Http/Controllers/Api/Learn/Course/lessons/CourseLessonReactionController.php',
        'Http/Controllers/Api/Learn/Course/lessons/comments/LessonCommentReactionController.php',
        'Http/Controllers/Api/Learn/Course/posts/CoursePostCommentReactionController.php',
        'Http/Controllers/Api/Learn/Course/posts/CoursePostController.php',
        'Http/Controllers/Api/Learn/Course/posts/CoursePostImageCommentReactionController.php',
        'Http/Controllers/Api/Learn/Course/posts/CoursePostImageController.php',
        'Http/Controllers/Api/Learn/Course/posts/CoursePostReactionController.php',
        'Http/Controllers/Api/Play/PollController.php',
        'Http/Controllers/Api/Play/PollReactionController.php',
        'Http/Controllers/Api/Play/PollVoteController.php',
        'Http/Controllers/Api/Play/PostCommentReactionController.php',
        'Http/Controllers/Api/Play/PostImageCommentReactionController.php',
        'Http/Controllers/CoursePostShareController.php',
        'Http/Controllers/PostShareController.php',
        'Http/Controllers/ShareCommentController.php',
        'Http/Controllers/ShareController.php',
        'Http/Controllers/ShareReactionController.php',
        'Services/AdminPointsService.php',
        'Services/PostService.php',
    ];

    public function test_no_new_file_changes_points_without_points_service(): void
    {
        $found = collect(File::allFiles(app_path()))
            ->filter(fn ($file) => preg_match('/(increment|decrement)\(\s*[\'"]pp[\'"]|->pp\s*[+-]?=(?![=>])/', $file->getContents()))
            ->map(fn ($file) => str_replace('\\', '/', $file->getRelativePathname()));

        $this->assertNotEmpty($found);
        $this->assertSame([], $found->diff(self::DIRECT_POINTS_CHANGES)->values()->all());
    }
}
