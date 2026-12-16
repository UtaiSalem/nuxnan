<?php

namespace Tests\Feature;

use App\Models\Academy;
use App\Models\AcademyDonate;
use App\Models\AcademyPointAccount;
use App\Models\Advert;
use App\Models\CampaignDeliveryEvent;
use App\Models\Course;
use App\Models\CourseDonate;
use App\Models\CoursePointAccount;
use App\Models\CoursePointWithdrawalRequest;
use App\Models\RiskEvent;
use App\Models\User;
use App\Services\FraudDetectionService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinanceRiskScanTest extends TestCase
{
    use RefreshDatabase;

    public function test_short_donation_windows_run_outside_nightly_reconciliation(): void
    {
        $this->travelTo(today()->setTime(14, 23));
        $this->assertTrue(app(Schedule::class)->dueEvents(app())->contains(
            fn ($event) => str_contains($event->command ?? '', 'risk:scan --donations-only')
        ));
    }

    public function test_academy_clusters_are_detected_once_without_counting_guests(): void
    {
        $owner = User::factory()->create();
        $academy = Academy::factory()->create(['user_id' => $owner->id]);
        foreach ([$owner->id, null] as $donor) {
            for ($i = 0; $i < 5; $i++) {
                AcademyDonate::create(['academy_id' => $academy->id, 'donor_id' => $donor, 'donation_type' => 'cash', 'cash_amount' => 10, 'status' => 'pending']);
            }
        }
        $service = app(FraudDetectionService::class);
        $this->assertSame(1, $service->scanDonationVelocity());
        $this->assertSame(1, $service->scanSelfDonationCluster());
        $this->assertSame(0, $service->scanDonationVelocity());
        $this->assertSame(0, $service->scanSelfDonationCluster());
        $this->assertDatabaseHas('risk_events', ['subject_type' => AcademyDonate::class, 'rule_name' => 'self_donation_cluster']);
    }

    public function test_policy_uses_historical_gross_and_flags_missing_or_unbalanced_splits(): void
    {
        config(['campaign.gross_reward_per_view_per_second' => 30]);
        $ad = Advert::factory()->create();
        $viewer = User::factory()->create();
        foreach ([60, 59, null] as $student) {
            $meta = ['reward_gross_pp' => 100];
            if ($student !== null) {
                $meta['reward_splits'] = ['student' => $student, 'course' => 25, 'academy' => 10, 'platform' => 5];
            }
            $event = CampaignDeliveryEvent::create(['advert_id' => $ad->id, 'user_id' => $viewer->id, 'event_type' => 'rewarded_view', 'status' => 'completed', 'required_duration' => 5, 'completed_at' => now(), 'metadata' => $meta]);
            $ids[] = $event->id;
        }
        $service = app(FraudDetectionService::class);
        $service->scanAdRevenuePolicy();
        $this->assertSame([$ids[1], $ids[2]], RiskEvent::where('rule_name', 'ad_revenue_policy')->orderBy('subject_id')->pluck('subject_id')->all());
        $this->assertSame(0, $service->scanAdRevenuePolicy());
    }

    public function test_reservations_include_open_withdrawals_and_donation_pools_even_when_stored_zero(): void
    {
        $course = Course::factory()->create();
        $account = CoursePointAccount::create(['course_id' => $course->id, 'balance' => 0, 'reserved_balance' => 150]);
        CourseDonate::create(['course_id' => $course->id, 'donor_id' => $course->user_id, 'donation_type' => 'point', 'points_amount' => 100, 'remaining_points' => 100, 'status' => 'completed']);
        CoursePointWithdrawalRequest::create(['course_point_account_id' => $account->id, 'course_id' => $course->id, 'requested_by' => $course->user_id, 'amount' => 50, 'status' => 'approved']);
        $academy = Academy::factory()->create();
        $school = AcademyPointAccount::create(['academy_id' => $academy->id, 'balance' => 0, 'reserved_balance' => 0]);
        AcademyDonate::create(['academy_id' => $academy->id, 'donor_id' => $academy->user_id, 'donation_type' => 'point', 'points_amount' => 100, 'remaining_points' => 100, 'status' => 'completed']);
        $this->artisan('reconcile:all --emit-risk')->assertFailed();
        $this->assertDatabaseMissing('risk_events', ['rule_name' => 'reconcile_course_reserved', 'subject_id' => $account->id]);
        $this->assertDatabaseHas('risk_events', ['rule_name' => 'reconcile_academy_reserved', 'subject_id' => $school->id]);
    }
}
