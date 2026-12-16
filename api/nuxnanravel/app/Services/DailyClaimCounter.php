<?php

namespace App\Services;

use DateTimeInterface;
use Illuminate\Support\Facades\DB;

final class DailyClaimCounter
{
    // Count the source tables directly. Older schemas and test snapshots may
    // have a two-tier view or a materialized copy with no current claims.
    public static function since(int $userId, DateTimeInterface $start): int
    {
        $public = DB::table('donate_recipients')->select('user_id')
            ->where('user_id', $userId)->where('created_at', '>=', $start);
        foreach (['course_donate_claims', 'academy_donate_claims'] as $table) {
            $public->unionAll(DB::table($table)->select('claimer_id')
                ->where('claimer_id', $userId)->where('claimed_at', '>=', $start));
        }

        return DB::query()->fromSub($public, 'claims')->count();
    }
}
