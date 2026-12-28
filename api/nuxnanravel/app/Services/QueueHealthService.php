<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class QueueHealthService
{
    public function check(): array
    {
        $now = now();
        $nowTimestamp = $now->getTimestamp();

        $maxPending = (int) config('queue_health.max_pending', 500);
        $maxWaitMinutes = (int) config('queue_health.max_wait_minutes', 15);
        $maxFailedLastHour = (int) config('queue_health.max_failed_last_hour', 10);
        $ignored = array_values(array_filter((array) config('queue_health.ignored_queues', [])));

        $byQueueQuery = DB::table('jobs')
            ->select('queue', DB::raw('COUNT(*) as pending'))
            ->groupBy('queue')
            ->orderByDesc('pending');

        if ($ignored !== []) {
            $byQueueQuery->whereNotIn('queue', $ignored);
        }

        $byQueue = $byQueueQuery->get()
            ->map(fn ($row): array => [
                'queue' => (string) $row->queue,
                'pending' => (int) $row->pending,
            ])
            ->values()
            ->all();

        $pending = array_sum(array_column($byQueue, 'pending'));

        $oldestQuery = DB::table('jobs')
            ->whereNull('reserved_at')
            ->where('available_at', '<=', $nowTimestamp);

        if ($ignored !== []) {
            $oldestQuery->whereNotIn('queue', $ignored);
        }

        $minAvailableAt = $oldestQuery->min('available_at');
        $oldestWaitMinutes = $minAvailableAt !== null
            ? (int) floor(max(0, $nowTimestamp - (int) $minAvailableAt) / 60)
            : null;

        $failedQuery = DB::table('failed_jobs')
            ->where('failed_at', '>=', $now->copy()->subHour());

        if ($ignored !== []) {
            $failedQuery->whereNotIn('queue', $ignored);
        }

        $failedLastHour = (int) $failedQuery->count();

        $problems = [];

        if ($pending > $maxPending) {
            $problems[] = "งานค้างในคิว {$pending} งาน (เกิน {$maxPending})";
        }

        if ($oldestWaitMinutes !== null && $oldestWaitMinutes > $maxWaitMinutes) {
            $problems[] = "มีงานรอ worker มา {$oldestWaitMinutes} นาทีแล้ว — worker อาจไม่ได้รัน";
        }

        if ($failedLastHour > $maxFailedLastHour) {
            $problems[] = "งานล้ม {$failedLastHour} งานในชั่วโมงที่ผ่านมา";
        }

        return [
            'healthy' => $problems === [],
            'checked_at' => $now->toIso8601String(),
            'pending' => $pending,
            'oldest_wait_minutes' => $oldestWaitMinutes,
            'failed_last_hour' => $failedLastHour,
            'by_queue' => $byQueue,
            'problems' => $problems,
        ];
    }
}
