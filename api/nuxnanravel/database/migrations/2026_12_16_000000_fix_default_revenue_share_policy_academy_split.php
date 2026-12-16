<?php

use App\Models\CampaignDeliveryEvent;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const MARKER = '[ds2-fix-2026-12-16]';

    private const LEGACY = ['student_pct' => 70.00, 'course_pct' => 20.00, 'academy_pct' => 0.00, 'platform_pct' => 10.00];

    private const CORRECTED = ['student_pct' => 60.00, 'course_pct' => 25.00, 'academy_pct' => 10.00, 'platform_pct' => 5.00];

    private const NOTE = ' | ds2: corrected 70/20/0/10 -> 60/25/10/5 by migration 2026_12_16_000000 '.self::MARKER;

    public function up(): void
    {
        DB::transaction(function () {
            $policy = $this->platform()->where('version', 1)->lockForUpdate()->first();
            if (! $policy || ! $this->matches($policy, self::LEGACY)
                || str_contains((string) $policy->notes, self::MARKER)) {
                return;
            }

            $now = now();
            $notes = mb_substr((string) $policy->notes, 0, 500 - mb_strlen(self::NOTE)).self::NOTE;

            if ($this->usage($policy->id) === 0) {
                $this->platform()->where('id', $policy->id)->update(self::CORRECTED + [
                    'notes' => $notes, 'updated_at' => $now,
                ]);

                return;
            }

            $version = (int) $this->platform()->max('version') + 1;
            $this->platform()->where('id', $policy->id)->update([
                'effective_to' => $now, 'notes' => $notes, 'updated_at' => $now,
            ]);
            DB::table('revenue_share_policies')->insert(self::CORRECTED + [
                'scope_type' => $policy->scope_type, 'scope_id' => $policy->scope_id,
                'version' => $version, 'effective_from' => $now, 'effective_to' => null,
                'created_by' => null, 'notes' => self::NOTE,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        });
    }

    public function down(): void
    {
        DB::transaction(function () {
            $policies = $this->platform()->where('notes', 'like', '%'.self::MARKER.'%')
                ->orderByDesc('version')->lockForUpdate()->get();

            if ($policies->count() === 2) {
                [$replacement, $predecessor] = $policies->all();
                // Historical usage of the predecessor is why this branch exists.
                // Only the unused replacement can be removed; retain the old split.
                if ($replacement->version <= $predecessor->version
                    || ! $this->matches($replacement, self::CORRECTED)
                    || ! $this->matches($predecessor, self::LEGACY)
                    || $replacement->effective_to !== null
                    || $predecessor->effective_to !== $replacement->effective_from
                    || ! str_ends_with((string) $replacement->notes, self::NOTE)
                    || ! str_ends_with((string) $predecessor->notes, self::NOTE)
                    || $this->usage($replacement->id) > 0) {
                    return;
                }

                $this->platform()->where('id', $replacement->id)->delete();
                $this->platform()->where('id', $predecessor->id)->update([
                    'effective_to' => null, 'notes' => $this->originalNotes($predecessor->notes),
                    'updated_at' => now(),
                ]);

                return;
            }

            $policy = $policies->first();
            if ($policies->count() !== 1 || ! $this->matches($policy, self::CORRECTED)
                || (int) $policy->version !== 1
                || ! str_ends_with((string) $policy->notes, self::NOTE)
                || $this->usage($policy->id) > 0) {
                return;
            }

            $this->platform()->where('id', $policy->id)->update(self::LEGACY + [
                'notes' => $this->originalNotes($policy->notes), 'updated_at' => now(),
            ]);
        });
    }

    private function platform(): Builder
    {
        return DB::table('revenue_share_policies')->where('scope_type', 'platform')->whereNull('scope_id');
    }

    private function matches(object $policy, array $percentages): bool
    {
        foreach ($percentages as $column => $value) {
            if (round((float) $policy->{$column}, 2) != $value) {
                return false;
            }
        }

        return true;
    }

    private function usage(int $id): int
    {
        return CampaignDeliveryEvent::where('metadata', 'like', '%"policy_id":'.$id.'%')->count();
    }

    private function originalNotes(string $notes): string
    {
        return mb_substr($notes, 0, mb_strlen($notes) - mb_strlen(self::NOTE));
    }
};
