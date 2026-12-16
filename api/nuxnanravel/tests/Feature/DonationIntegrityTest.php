<?php

namespace Tests\Feature;

use App\Models\Academy;
use App\Models\Course;
use App\Models\CourseMember;
use App\Models\Donate;
use App\Models\User;
use App\Services\AcademyDonateService;
use App\Services\CourseClaimService;
use App\Services\CourseDonateService;
use App\Services\DailyClaimCounter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\TestCase;

class DonationIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public static function tiers(): array
    {
        return [['course', Course::class, CourseDonateService::class], ['academy', Academy::class, AcademyDonateService::class]];
    }

    #[DataProvider('tiers')]
    public function test_guest_approval_credits_once(string $tier, string $model, string $service): void
    {
        Storage::fake('local');
        $owner = $model::factory()->create(['user_id' => User::factory(), 'donation_enabled' => true]);
        $admin = User::factory()->create();
        $pending = app($service)->createCashDonation(null, $owner, 10, ['payment_method' => 'bank'], 'guest', UploadedFile::fake()->image('receipt.jpg'));
        $approved = app($service)->approve($pending, $admin, null);
        $this->assertSame('completed', $approved->status);
        $this->assertNull($approved->donor_id);
        try {
            app($service)->approve($pending, $admin, null);
            $this->fail('Duplicate approval succeeded');
        } catch (\DomainException) {
            $this->assertDatabaseCount($tier.'_point_transactions', 1);
            $this->assertDatabaseHas($tier.'_point_transactions', ['user_id' => null, 'amount' => 10 * config('economy.donation_pp_per_baht')]);
        }
    }

    #[DataProvider('tiers')]
    public function test_key_cannot_return_another_donors_receipt(string $tier, string $model, string $service): void
    {
        $target = $model::factory()->create(['user_id' => User::factory(), 'donation_enabled' => true]);
        $donor = User::factory()->create(['pp' => 50]);
        app($service)->createPointDonation($donor, $target, 50, [], 'shared');
        $this->expectException(ConflictHttpException::class);
        app($service)->createCashDonation(null, $target, 50, ['payment_method' => 'bank'], 'shared', null);
    }

    #[DataProvider('tiers')]
    public function test_exact_retry_after_spending_last_points(string $tier, string $model, string $service): void
    {
        $target = $model::factory()->create(['user_id' => User::factory(), 'donation_enabled' => true]);
        $donor = User::factory()->create(['pp' => 50]);
        $first = app($service)->createPointDonation($donor, $target, 50, [], 'retry');
        $again = app($service)->createPointDonation($donor->fresh(), $target, 50, [], 'retry');
        $this->assertSame($first->id, $again->id);
        $this->assertDatabaseCount($tier.'_donates', 1);
    }

    public function test_point_key_cannot_cross_tiers(): void
    {
        $donor = User::factory()->create(['pp' => 500]);
        $course = Course::factory()->create(['user_id' => User::factory(), 'donation_enabled' => true]);
        $academy = Academy::factory()->create(['user_id' => User::factory(), 'donation_enabled' => true]);
        app(CourseDonateService::class)->createPointDonation($donor, $course, 50, [], 'cross-tier');
        $this->expectException(ConflictHttpException::class);
        app(AcademyDonateService::class)->createPointDonation($donor, $academy, 50, [], 'cross-tier');
    }

    public function test_public_claim_counts_course_claims(): void
    {
        config(['economy.claim_cap_total_per_day' => 1]);
        User::factory()->create(['personal_code' => config('economy.platform_personal_code')]);
        $user = User::factory()->create(['pp' => 0]);
        $course = Course::factory()->create(['user_id' => User::factory(), 'donation_enabled' => true]);
        CourseMember::create(['course_id' => $course->id, 'user_id' => $user->id]);
        $gift = app(CourseDonateService::class)->createPointDonation(User::factory()->create(['pp' => 270]), $course, 270, [], null);
        app(CourseClaimService::class)->claimSpecific($user, $course, $gift);
        $public = Donate::factory()->create(['status' => 1, 'remaining_points' => 270]);
        $this->assertSame(1, $public->fresh()->status);
        $this->assertSame(1, DailyClaimCounter::since($user->id, today()));
        $this->actingAs($user, 'api')->getJson("/api/donates/{$public->id}/get-donate")
            ->assertOk()->assertJsonPath('daily_limit_reached', true);
        $this->assertSame(270, $public->fresh()->remaining_points);
    }
}
