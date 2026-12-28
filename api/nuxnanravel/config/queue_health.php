<?php

return [
    // งานรอเกินจำนวนนี้ (รวมทุกคิวที่นับ) = ผิดปกติ
    'max_pending' => (int) env('QUEUE_HEALTH_MAX_PENDING', 500),
    // งานที่ถึงเวลาทำแล้วแต่ยังไม่มีใครหยิบนานเกินกี่นาที = worker น่าจะตาย
    'max_wait_minutes' => (int) env('QUEUE_HEALTH_MAX_WAIT_MINUTES', 15),
    // งานล้มในชั่วโมงที่ผ่านมาเกินจำนวนนี้ = ผิดปกติ
    'max_failed_last_hour' => (int) env('QUEUE_HEALTH_MAX_FAILED_LAST_HOUR', 10),
    // คิวที่ไม่นับ (backlog = ที่พักงานเก่าบน dev)
    'ignored_queues' => array_values(array_filter(array_map('trim', explode(',', env('QUEUE_HEALTH_IGNORED_QUEUES', 'backlog'))))),
];
