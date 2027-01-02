<?php

namespace Tests\Feature;

use App\Models\Academy;
use App\Models\AcademyPointTransaction;
use App\Models\Course;
use App\Models\CoursePointAccount;
use App\Models\CoursePointTransaction;
use App\Models\RiskEvent;
use App\Models\User;
use App\Services\AcademyPointAccountService;
use App\Services\CoursePointAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ReconcileAllTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_reports_zero_mismatches_on_clean_data(): void
    {
        User::factory()->create(['wallet' => 0]);
        $course = Course::factory()->create();
        CoursePointAccount::create(['course_id' => $course->id, 'balance' => 0, 'reserved_balance' => 0]);

        $this->assertSame(0, Artisan::call('reconcile:all'));
        $this->assertStringContainsString('0', Artisan::output());
    }

    public function test_command_detects_user_wallet_mismatch(): void
    {
        $user = User::factory()->create(['wallet' => 5.00]);

        $this->assertSame(1, Artisan::call('reconcile:all', ['--emit-risk' => true]));
        $this->assertDatabaseHas('risk_events', ['rule_name' => 'reconcile_user_wallet', 'subject_id' => $user->id]);
    }

    public function test_command_detects_course_balance_mismatch(): void
    {
        $course = Course::factory()->create();
        $account = CoursePointAccount::create(['course_id' => $course->id, 'balance' => 100, 'reserved_balance' => 0]);

        $this->assertSame(1, Artisan::call('reconcile:all', ['--emit-risk' => true]));
        $this->assertDatabaseHas('risk_events', ['rule_name' => 'reconcile_course_balance', 'subject_id' => $account->id]);
    }

    public function test_command_is_idempotent(): void
    {
        User::factory()->create(['wallet' => 5.00]);

        Artisan::call('reconcile:all', ['--emit-risk' => true]);
        Artisan::call('reconcile:all', ['--emit-risk' => true]);

        $this->assertSame(1, RiskEvent::where('rule_name', 'reconcile_user_wallet')->count());
    }

    public function test_command_reconciles_course_and_academy_accounts_with_debit_transactions(): void
    {
        $user = User::factory()->create(['wallet' => 0]);
        $course = Course::factory()->create(['user_id' => $user->id]);
        $academy = Academy::factory()->create(['user_id' => $user->id]);

        $courseAccounts = app(CoursePointAccountService::class);
        $courseAccounts->creditClaimShare($course->id, $user->id, 500);
        $courseAccounts->debit($course->id, $user->id, 120, CoursePointTransaction::TYPE_STUDENT_CLAIM);

        $academyAccounts = app(AcademyPointAccountService::class);
        $academyAccounts->credit($academy->id, $user->id, 400, AcademyPointTransaction::TYPE_DONATION_POINT_CREDIT);
        $academyAccounts->debit($academy->id, $user->id, 150, AcademyPointTransaction::TYPE_STUDENT_CLAIM);

        $this->assertSame(0, Artisan::call('reconcile:all'));
    }
}
