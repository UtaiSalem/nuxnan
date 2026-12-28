<?php

namespace App\Console\Commands;

use App\Services\QueueHealthService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class QueueHealthCheckCommand extends Command
{
    protected $signature = 'queue:health-check';

    protected $description = 'ตรวจสุขภาพคิว แล้วเขียน log เตือนเมื่อผิดปกติ (ไม่เกินชั่วโมงละครั้ง)';

    public function handle(QueueHealthService $service): int
    {
        $report = $service->check();

        if ($report['healthy']) {
            $this->info('คิวปกติ');

            return self::SUCCESS;
        }

        foreach ($report['problems'] as $problem) {
            $this->warn($problem);
        }

        if (Cache::add('queue-health:alerted', true, now()->addHour())) {
            Log::critical('Queue health: ผิดปกติ', $report);
        }

        return self::SUCCESS;
    }
}
