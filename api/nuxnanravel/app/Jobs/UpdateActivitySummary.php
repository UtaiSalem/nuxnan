<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\ActivitySummaryService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class UpdateActivitySummary implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * ถ้าเจ้าของ job ถูกลบถาวร (hard delete) ระหว่างรอคิว ให้ลบ job ทิ้ง
     * แทนที่จะล้มเป็น ModelNotFoundException ตอน deserialize แล้ว retry ซ้ำ
     */
    public bool $deleteWhenMissingModels = true;

    /**
     * Create a new job instance.
     */
    public function __construct(public User $user, public string $date)
    {
        //
    }

    /**
     * Execute the job.
     */
    public function handle(ActivitySummaryService $service): void
    {
        // soft delete ไม่ทำให้ deserialize ล้ม เพราะ newQueryForRestoration()
        // ใช้ newQueryWithoutScopes() จึงดึงแถวที่ถูกลบกลับมาได้
        // → ต้องกันตรงนี้ ไม่งั้นจะเขียนสรุปกิจกรรมให้บัญชีที่ถูกลบไปแล้ว
        if ($this->user->trashed()) {
            Log::info('ActivitySummary: skipped a deleted user', [
                'user_id' => $this->user->id,
                'date' => $this->date,
            ]);

            return;
        }

        $service->updateDailySummary($this->user, $this->date);
    }
}
