<?php

namespace Tests\Feature;

use App\Http\Resources\Learn\Course\info\CourseResource;
use App\Models\Course;
use App\Models\User;
use App\Support\CourseDateInput;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class CourseUpdateDatesTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();
        $owner = User::factory()->create();
        $this->actingAs($owner, 'api');
        $this->course = Course::factory()->create([
            'user_id' => $owner->id, 'instructor_id' => $owner->id,
            'start_date' => '2026-07-18 00:00:00', 'end_date' => '2026-10-10 23:59:59', 'saleable' => true,
        ]);
    }

    private function updateDates(array $payload)
    {
        return $this->putJson("/api/courses/{$this->course->id}", $payload);
    }

    public function test_name_update_preserves_dates_and_saleable(): void
    {
        $this->updateDates(['name' => 'Updated'])->assertOk();
        $this->assertDatabaseHas('courses', [
            'id' => $this->course->id, 'start_date' => '2026-07-18 00:00:00',
            'end_date' => '2026-10-10 23:59:59', 'saleable' => 1,
        ]);
    }

    public function test_date_only_boundaries_and_resource_offset(): void
    {
        $this->updateDates(['start_date' => '2026-07-18', 'end_date' => '2026-10-10'])->assertOk();
        $this->assertDatabaseHas('courses', [
            'id' => $this->course->id, 'start_date' => '2026-07-18 00:00:00', 'end_date' => '2026-10-10 23:59:59',
        ]);
        $data = (new CourseResource($this->course->fresh()))->resolve();
        $this->assertSame('2026-10-10T23:59:59+07:00', $data['end_date']);
    }

    public function test_empty_variants_clear_dates(): void
    {
        foreach (['', 'null', null, 'undefined'] as $value) {
            $this->course->update(['start_date' => '2026-07-18', 'end_date' => '2026-10-10']);
            $this->updateDates(['start_date' => $value, 'end_date' => $value])->assertOk();
            $this->assertNull($this->course->fresh()->start_date);
            $this->assertNull($this->course->fresh()->end_date);
        }
    }

    public function test_reversed_merged_dates_do_not_change_database(): void
    {
        foreach ([
            ['start_date' => '2026-10-11', 'end_date' => '2026-10-10'],
            ['end_date' => '2026-07-17'], ['start_date' => '2026-10-11'],
        ] as $payload) {
            $this->updateDates($payload)->assertStatus(422)->assertJsonPath('success', false)
                ->assertJsonPath('message', 'วันสิ้นสุดต้องไม่ก่อนวันเริ่มต้น')
                ->assertJsonPath('msg', 'วันสิ้นสุดต้องไม่ก่อนวันเริ่มต้น')->assertJsonValidationErrors('end_date');
            $this->assertDatabaseHas('courses', [
                'id' => $this->course->id, 'start_date' => '2026-07-18 00:00:00', 'end_date' => '2026-10-10 23:59:59',
            ]);
        }
    }

    public function test_invalid_dates_return_422(): void
    {
        $this->updateDates(['end_date' => 'not-a-date'])->assertStatus(422)->assertJsonValidationErrors('end_date');
    }

    public function test_iso_time_is_preserved_in_bangkok(): void
    {
        $this->updateDates(['end_date' => '2026-10-10T10:00:00Z'])->assertOk();
        $this->assertDatabaseHas('courses', ['id' => $this->course->id, 'end_date' => '2026-10-10 17:00:00']);
    }

    public function test_false_boolean_and_string_are_false(): void
    {
        foreach ([false, 'false'] as $value) {
            $this->course->update(['saleable' => true]);
            $this->updateDates(['saleable' => $value])->assertOk();
            $this->assertEquals(0, $this->course->fresh()->saleable);
        }
    }

    public function test_create_normalizer_defaults_missing_dates_to_null(): void
    {
        $this->assertSame(['start_date' => null, 'end_date' => null], CourseDateInput::normalize(new Request));
    }

    public function test_store_without_end_date_keeps_it_null(): void
    {
        config(['features.create_course_threshold' => 0]);
        $response = $this->postJson('/api/courses', [
            'name' => 'Course without an end', 'code' => 'DATE-TEST',
            'start_date' => '2026-07-18', 'status' => 'draft', 'saleable' => false,
        ])->assertOk();
        $this->assertDatabaseHas('courses', [
            'id' => $response->json('newCourse.id'), 'end_date' => null,
            'start_date' => '2026-07-18 00:00:00',
        ]);
    }
}
