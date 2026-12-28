<?php

namespace Tests\Feature;

use App\Models\Academy;
use App\Models\AcademyPointAccount;
use App\Models\AcademyPointTransaction;
use App\Models\Advert;
use App\Models\CampaignDeliveryEvent;
use App\Models\Course;
use App\Models\CoursePointAccount;
use App\Models\CoursePointTransaction;
use App\Models\RevenueSharePolicy;
use App\Models\User;
use App\Services\Campaign\AdDeliveryService;
use App\Services\Campaign\RewardDistributionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\SeedsDefaultRevenueSharePolicy;
use Tests\TestCase;

class RewardDistributionTest extends TestCase
{
    use RefreshDatabase;
    use SeedsDefaultRevenueSharePolicy;

    protected function setUp(): void
    {
        parent::setUp();
        config(['campaign.gross_reward_per_view_per_second' => 1]);
        $this->seedDefaultRevenueSharePolicy();
    }

    private function completeDelivery(?int $courseId = null, ?int $academyId = null, int $budget = 1000, int $duration = 10, float $visibility = 1.0): array
    {
        $advertiser = User::factory()->create();
        $viewer = User::factory()->create(['pp' => 1000]);
        $advert = Advert::factory()->create([
            'course_id' => $courseId,
            'academy_id' => $academyId,
            'scope_type' => $courseId ? 'course' : ($academyId ? 'academy' : 'public'),
            'payment_status' => 'paid',
            'user_id' => $advertiser->id,
            'advertiser_id' => $advertiser->id,
            'budget_amount' => $budget,
            'duration' => $duration,
        ]);
        $service = app(AdDeliveryService::class);
        $r = $service->startSession($advert, $viewer, (string) Str::uuid(), null, null, null);
        $d = CampaignDeliveryEvent::find($r['deliveryId']);
        $d->update([
            'started_at' => now()->subSeconds($duration + 1),
            'last_heartbeat_at' => now(),
            'page_visibility_ratio' => $visibility,
        ]);
        $result = $service->complete($d->fresh(), $r['token']);

        return ['viewer' => $viewer, 'advert' => $advert, 'delivery' => $d->fresh(), 'result' => $result];
    }

    public function test_distribute_credits_student_course_and_platform_per_policy(): void
    {
        $course = Course::factory()->create();
        $data = $this->completeDelivery($course->id, budget: 1000, duration: 10);

        $this->assertTrue($data['result']['valid']);
        $splits = $data['result']['reward']['splits'];
        $this->assertSame(6, $splits['student']);   // 60% of 10
        $this->assertSame(2, $splits['course']);    // 25% of 10
        $this->assertSame(0, $splits['academy']);  // no academy target; folded into platform
        $this->assertSame(2, $splits['platform']);  // 5% + academy share
        $this->assertSame(6, (int) $data['viewer']->fresh()->pp - 1000);
        $account = CoursePointAccount::where('course_id', $course->id)->first();
        $this->assertSame(2, (int) $account->balance);
        $this->assertSame(2, (int) $account->platform_earned);
        $this->assertSame(1, CoursePointTransaction::where('type', 'ad_revenue')->count());
    }

    private function completeGuestDelivery(Advert $advert): array
    {
        $this->assertNull($advert->user_id);
        $this->assertNull($advert->advertiser_id);
        $viewer = User::factory()->create(['pp' => 1000]);
        $service = app(AdDeliveryService::class);
        $session = $service->startSession($advert, $viewer, (string) Str::uuid(), null, null, null);
        $delivery = CampaignDeliveryEvent::findOrFail($session['deliveryId']);
        $delivery->update([
            'started_at' => now()->subSeconds($advert->duration + 1),
            'last_heartbeat_at' => now(),
            'page_visibility_ratio' => 1.0,
        ]);
        $result = $service->complete($delivery->fresh(), $session['token']);

        return ['viewer' => $viewer, 'delivery' => $delivery->fresh(), 'result' => $result];
    }

    public function test_guest_course_ad_credits_viewer_and_both_ledgers_with_null_source(): void
    {
        $academy = Academy::factory()->create();
        $course = Course::factory()->create(['academy_id' => $academy->id]);
        $advert = Advert::factory()->create([
            'user_id' => null, 'advertiser_id' => null, 'beneficiary_id' => null,
            'guest_name' => 'Guest advertiser', 'scope_type' => 'course',
            'course_id' => $course->id, 'academy_id' => $academy->id,
            'payment_status' => 'paid', 'budget_amount' => 1000, 'duration' => 10,
        ]);
        $data = $this->completeGuestDelivery($advert);

        $this->assertTrue($data['result']['valid']);
        $this->assertSame(6, (int) $data['viewer']->fresh()->pp - 1000);
        $courseLedger = CoursePointTransaction::where('idempotency_key', 'ad-'.$data['delivery']->id)->sole();
        $academyLedger = AcademyPointTransaction::where('idempotency_key', 'ad-'.$data['delivery']->id.'-academy')->sole();
        $this->assertEquals($course->id, $courseLedger->course_id);
        $this->assertEquals($academy->id, $academyLedger->academy_id);
        $this->assertSame(2, (int) $courseLedger->amount);
        $this->assertSame(1, (int) $academyLedger->amount);
        foreach ([$courseLedger, $academyLedger] as $ledger) {
            $this->assertSame('ad_revenue', $ledger->type);
            $this->assertNull($ledger->user_id);
            $this->assertNull($ledger->created_by);
            $this->assertEquals($data['delivery']->id, $ledger->metadata['delivery_id']);
        }
    }

    public function test_guest_academy_ad_credits_academy_ledger_with_null_source(): void
    {
        $academy = Academy::factory()->create();
        // Service fixture only: the public guest endpoint accepts course scope exclusively.
        $advert = Advert::factory()->create([
            'user_id' => null, 'advertiser_id' => null, 'beneficiary_id' => null,
            'guest_name' => 'Guest advertiser', 'scope_type' => 'academy',
            'course_id' => null, 'academy_id' => $academy->id,
            'payment_status' => 'paid', 'budget_amount' => 1000, 'duration' => 10,
        ]);
        $data = $this->completeGuestDelivery($advert);

        $this->assertTrue($data['result']['valid']);
        $this->assertSame(6, (int) $data['viewer']->fresh()->pp - 1000);
        $ledger = AcademyPointTransaction::where('idempotency_key', 'ad-'.$data['delivery']->id.'-academy')->sole();
        $this->assertSame('ad_revenue', $ledger->type);
        $this->assertEquals($academy->id, $ledger->academy_id);
        $this->assertEquals($data['delivery']->id, $ledger->metadata['delivery_id']);
        $this->assertSame(1, (int) $ledger->amount);
        $this->assertNull($ledger->user_id);
        $this->assertNull($ledger->created_by);
        $this->assertSame(0, CoursePointTransaction::where('idempotency_key', 'ad-'.$data['delivery']->id)->count());
    }

    public function test_distribute_credits_all_four_legs_and_conserves_value_for_course_ad_with_academy(): void
    {
        // Production course-scoped ads inherit their course's academy_id, so all four
        // legs (student 60 / course 25 / academy 10 / platform 5) are non-zero at once.
        $academy = Academy::factory()->create();
        $course = Course::factory()->create(['academy_id' => $academy->id]);
        $data = $this->completeDelivery($course->id, $academy->id, budget: 1000, duration: 10);

        $this->assertTrue($data['result']['valid']);
        $splits = $data['result']['reward']['splits'];
        $this->assertSame(6, $splits['student']);   // 60% of 10
        $this->assertSame(2, $splits['course']);    // 25% of 10 (floor)
        $this->assertSame(1, $splits['academy']);   // 10% of 10
        $this->assertSame(1, $splits['platform']);  // 5% + remainder

        // Value conservation: every allocated leg is actually credited; nothing minted or lost.
        $gross = $splits['student'] + $splits['course'] + $splits['academy'] + $splits['platform'];
        $this->assertSame(10, $gross);
        $courseAccount = CoursePointAccount::where('course_id', $course->id)->first();
        $academyAccount = AcademyPointAccount::where('academy_id', $academy->id)->first();
        $creditedTotal = ((int) $data['viewer']->fresh()->pp - 1000) // student
            + (int) $courseAccount->balance                          // course leg
            + (int) $academyAccount->balance                         // academy leg
            + (int) $courseAccount->platform_earned;                 // platform (on course account)
        $this->assertSame($gross, $creditedTotal);
        $this->assertSame(6, (int) $data['viewer']->fresh()->pp - 1000);
        $this->assertSame(2, (int) $courseAccount->balance);
        $this->assertSame(1, (int) $academyAccount->balance);
        $this->assertSame(1, (int) $courseAccount->platform_earned);
    }

    public function test_distribute_credits_academy_when_advert_is_academy_scoped(): void
    {
        $academy = Academy::factory()->create();
        $data = $this->completeDelivery(null, $academy->id, budget: 1000, duration: 10);

        $this->assertTrue($data['result']['valid']);
        $splits = $data['result']['reward']['splits'];
        $this->assertSame(6, $splits['student']);    // 60% of 10
        $this->assertSame(1, $splits['academy']);    // 10% of 10
        $this->assertSame(0, $splits['course']);     // no course target; folded into platform
        $this->assertSame(3, $splits['platform']);   // 5% + course share

        // No course ledger activity for an academy-scoped ad
        $this->assertSame(0, CoursePointTransaction::where('type', 'ad_revenue')->count());

        // Academy receives its share directly
        $academyAccount = AcademyPointAccount::where('academy_id', $academy->id)->first();
        $this->assertNotNull($academyAccount);
        $this->assertSame(1, (int) $academyAccount->balance);
        $this->assertSame(3, (int) $academyAccount->platform_earned);
        $this->assertSame(1, AcademyPointTransaction::where('type', 'ad_revenue')->count());
        $this->assertSame('ad-'.$data['delivery']->id.'-academy', AcademyPointTransaction::where('type', 'ad_revenue')->first()->idempotency_key);
    }

    public function test_distribute_is_idempotent_on_repeated_call(): void
    {
        $course = Course::factory()->create();
        $data = $this->completeDelivery($course->id);
        $delivery = $data['delivery']->fresh();

        $first = app(RewardDistributionService::class)->distribute($delivery);
        $second = app(RewardDistributionService::class)->distribute($delivery->fresh());

        $this->assertSame($first['policy_id'], $second['policy_id']);
        $this->assertSame(1, CoursePointTransaction::where('type', 'ad_revenue')->count());
    }

    public function test_distribute_falls_back_to_no_course_ledger_when_advert_has_no_course(): void
    {
        $data = $this->completeDelivery(null);
        $this->assertTrue($data['result']['valid']);
        // No course_point_transactions row for a null course scope
        $this->assertSame(0, CoursePointTransaction::where('type', 'ad_revenue')->count());
        // Student still credited
        $this->assertGreaterThan(0, (int) $data['viewer']->fresh()->pp - 1000);
    }

    public function test_baht_cost_is_separate_from_pp_reward(): void
    {
        config(['campaign.gross_reward_per_view_per_second' => 20, 'campaign.ad_price_per_view_second' => 0.10]);
        $course = Course::factory()->create();
        $data = $this->completeDelivery($course->id, budget: 50, duration: 5);
        $splits = $data['result']['reward']['splits'];
        $this->assertSame(60, $splits['student']);
        $this->assertSame('49.50', $data['advert']->fresh()->budget_amount);
        $this->assertSame(100, $data['delivery']->metadata['reward_gross_pp']);
        $this->assertSame('0.50', $data['delivery']->metadata['view_cost_baht']);
    }

    public function test_complete_returns_reward_in_response(): void
    {
        $course = Course::factory()->create();
        $data = $this->completeDelivery($course->id, budget: 1000, duration: 10);

        $this->assertTrue($data['result']['valid']);
        $this->assertArrayHasKey('reward', $data['result']);
        $this->assertArrayHasKey('splits', $data['result']['reward']);
        $this->assertSame(6, $data['result']['reward']['splits']['student']);
    }

    public function test_academy_account_is_auto_created_when_platform_share_exists_without_academy_share(): void
    {
        $academy = Academy::factory()->create();
        RevenueSharePolicy::create([
            'scope_type' => RevenueSharePolicy::SCOPE_ACADEMY,
            'scope_id' => $academy->id,
            'student_pct' => 90.00,
            'course_pct' => 0.00,
            'academy_pct' => 0.00,
            'platform_pct' => 10.00,
            'effective_from' => now(),
            'version' => 1,
        ]);

        $data = $this->completeDelivery(null, $academy->id, budget: 1000, duration: 10);

        $this->assertTrue($data['result']['valid']);
        $academyAccount = AcademyPointAccount::where('academy_id', $academy->id)->first();
        $this->assertNotNull($academyAccount);
        $this->assertSame(0, (int) $academyAccount->balance);
        $this->assertGreaterThan(0, (int) $academyAccount->platform_earned);
    }

    public function test_distribute_credits_course_and_academy_when_both_are_set(): void
    {
        $course = Course::factory()->create();
        $academy = Academy::factory()->create();
        $data = $this->completeDelivery($course->id, $academy->id, budget: 1000, duration: 10);

        $this->assertTrue($data['result']['valid']);
        $splits = $data['result']['reward']['splits'];
        $this->assertSame(6, $splits['student']);
        $this->assertSame(2, $splits['course']);
        $this->assertSame(1, $splits['academy']);
        $this->assertSame(1, $splits['platform']);

        $courseAccount = CoursePointAccount::where('course_id', $course->id)->first();
        $this->assertSame(2, (int) $courseAccount->balance);
        $this->assertSame(1, (int) $courseAccount->platform_earned);

        $academyAccount = AcademyPointAccount::where('academy_id', $academy->id)->first();
        $this->assertNotNull($academyAccount);
        $this->assertSame(1, (int) $academyAccount->balance);
    }
}
