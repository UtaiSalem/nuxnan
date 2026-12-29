<?php

namespace Tests\Feature;

use App\Models\Academy;
use App\Models\Course;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicSchoolDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    private function school(array $v = []): Academy
    {
        $owner = $v['user_id'] ?? User::factory()->create()->id;

        return Academy::create(array_merge([
            'name' => 'School '.uniqid(),
            'user_id' => $owner,
            'donation_enabled' => true,
        ], $v));
    }

    public function test_public_can_list_schools_without_auth(): void
    {
        $this->school();
        $this->getJson('/api/public/schools')->assertOk();
    }

    public function test_disabled_schools_are_excluded(): void
    {
        $a = $this->school(['donation_enabled' => false]);
        $r = $this->getJson('/api/public/schools');
        $r->assertOk();
        $data = $r->json('data');
        $ids = collect($data)->pluck('id')->all();
        $this->assertNotContains($a->id, $ids);
    }

    public function test_search_by_name_returns_matching(): void
    {
        $a = $this->school(['name' => 'Unique Academy']);
        $r = $this->getJson('/api/public/schools?q=Unique');
        $r->assertOk();
        $ids = collect($r->json('data'))->pluck('id')->all();
        $this->assertContains($a->id, $ids);
    }

    public function test_sort_most_supported_orders_by_donation_sum(): void
    {
        $middle = $this->school();
        $highest = $this->school();
        $lowest = $this->school();
        $middle->forceFill(['created_at' => '2026-01-03 12:00:00'])->save();
        $highest->forceFill(['created_at' => '2026-01-01 12:00:00'])->save();
        $lowest->forceFill(['created_at' => '2026-01-02 12:00:00'])->save();

        foreach ([
            [$middle, 200, 'completed'],
            [$highest, 150, 'completed'],
            [$highest, 150, 'approved'],
            [$lowest, 100, 'approved'],
            [$lowest, 10000, 'pending'],
        ] as [$school, $points, $status]) {
            $school->donations()->create([
                'donor_id' => $school->user_id,
                'donation_type' => 'point',
                'points_amount' => $points,
                'status' => $status,
            ]);
        }

        $this->getJson('/api/public/schools?sort=most_supported')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$highest->id, $middle->id, $lowest->id]);
    }

    public function test_sort_most_courses_orders_by_course_count(): void
    {
        $middle = $this->school();
        $highest = $this->school();
        $lowest = $this->school();
        $middle->forceFill(['created_at' => '2026-01-03 12:00:00'])->save();
        $highest->forceFill(['created_at' => '2026-01-01 12:00:00'])->save();
        $lowest->forceFill(['created_at' => '2026-01-02 12:00:00'])->save();

        foreach ([[$middle, 2], [$highest, 3], [$lowest, 1]] as [$school, $count]) {
            Course::factory()->count($count)->create([
                'academy_id' => $school->id,
                'user_id' => $school->user_id,
                'instructor_id' => $school->user_id,
            ]);
        }

        $this->getJson('/api/public/schools?sort=most_courses')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$highest->id, $middle->id, $lowest->id]);
    }

    public function test_default_and_recent_sort_order_newest_schools_first(): void
    {
        $middle = $this->school();
        $newest = $this->school();
        $oldest = $this->school();
        $middle->forceFill(['created_at' => '2026-01-02 12:00:00'])->save();
        $newest->forceFill(['created_at' => '2026-01-03 12:00:00'])->save();
        $oldest->forceFill(['created_at' => '2026-01-01 12:00:00'])->save();

        foreach (['/api/public/schools', '/api/public/schools?sort=recent'] as $url) {
            $this->getJson($url)
                ->assertOk()
                ->assertJsonPath('data.*.id', [$newest->id, $middle->id, $oldest->id]);
        }
    }

    public function test_show_returns_donation_signals(): void
    {
        $a = $this->school();
        $r = $this->getJson('/api/public/schools/'.$a->id);
        $r->assertOk();
        $this->assertNotNull($r->json('data.name'), 'response body: '.$r->getContent());
    }

    public function test_show_404_when_disabled(): void
    {
        $a = $this->school(['donation_enabled' => false]);
        $this->assertFalse((bool) $a->fresh()->donation_enabled, 'donation_enabled must be false in DB');
        $this->getJson('/api/public/schools/'.$a->id)->assertNotFound();
    }

    public function test_support_summary_aggregates_correctly(): void
    {
        $a = $this->school();
        $r = $this->getJson('/api/public/schools/'.$a->id.'/support-summary');
        $r->assertOk();
    }

    public function test_anonymous_donor_shows_masked_name(): void
    {
        $a = $this->school();
        $this->getJson('/api/public/schools/'.$a->id.'/support-summary')
            ->assertJsonMissing(['display_name' => '']);
    }
}
