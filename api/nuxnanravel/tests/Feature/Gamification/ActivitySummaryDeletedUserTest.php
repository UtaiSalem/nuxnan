<?php

namespace Tests\Feature\Gamification;

use App\Jobs\UpdateActivitySummary;
use App\Models\User;
use App\Services\ActivitySummaryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActivitySummaryDeletedUserTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_is_deleted_instead_of_failing_when_the_user_row_is_gone(): void
    {
        // CallQueuedHandler อ่านค่านี้จาก default property ของคลาส
        // ถ้าหายไป job ของผู้ใช้ที่ถูกลบถาวรจะล้มเป็น ModelNotFoundException ซ้ำทุก retry
        $defaults = (new \ReflectionClass(UpdateActivitySummary::class))->getDefaultProperties();

        $this->assertArrayHasKey('deleteWhenMissingModels', $defaults);
        $this->assertTrue($defaults['deleteWhenMissingModels']);
    }

    public function test_summary_is_skipped_for_a_soft_deleted_user(): void
    {
        $user = User::factory()->create();
        $date = now()->toDateString();

        $user->delete();

        // จำลองสิ่งที่ SerializesModels คืนมาจริง: newQueryForRestoration()
        // ใช้ newQueryWithoutScopes() จึงดึงแถวที่ถูก soft delete กลับมาได้
        $restored = User::withTrashed()->findOrFail($user->id);

        (new UpdateActivitySummary($restored, $date))->handle(app(ActivitySummaryService::class));

        $this->assertDatabaseMissing('user_activity_summaries', [
            'user_id' => $user->id,
        ]);
    }

    public function test_summary_is_still_written_for_an_active_user(): void
    {
        $user = User::factory()->create();
        $date = now()->toDateString();

        (new UpdateActivitySummary($user, $date))->handle(app(ActivitySummaryService::class));

        $this->assertDatabaseHas('user_activity_summaries', [
            'user_id' => $user->id,
            'period_type' => 'daily',
        ]);
    }
}
