<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseQuiz;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * P0-h: the UI always sends ISO UTC strings. Both store() and update() must
 * convert to Bangkok wall time before persisting, otherwise each save of the
 * edit page shifts the dates 7 hours earlier.
 */
class QuizDateTimezoneTest extends TestCase
{
    use RefreshDatabase;

    private const START_ISO = '2026-07-05T02:28:00.000Z';

    private const END_ISO = '2026-07-06T09:00:00.000Z';

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Timezone Quiz',
            'time_limit' => 20,
            'passing_score' => 50,
            'is_active' => true,
            'shuffle_questions' => false,
            'start_date' => self::START_ISO,
            'end_date' => self::END_ISO,
        ], $overrides);
    }

    public function test_update_stores_bangkok_wall_time()
    {
        $teacher = User::factory()->create();
        $course = Course::factory()->create(['user_id' => $teacher->id]);
        $quiz = CourseQuiz::factory()->create(['course_id' => $course->id]);

        $this->actingAs($teacher, 'api')
            ->putJson("/api/courses/{$course->id}/quizzes/{$quiz->id}", $this->payload())
            ->assertStatus(200);

        $fresh = $quiz->fresh();
        $this->assertSame('2026-07-05 09:28:00', $fresh->getRawOriginal('start_date'));
        $this->assertSame('2026-07-06 16:00:00', $fresh->getRawOriginal('end_date'));
    }

    public function test_saving_twice_does_not_shift_dates()
    {
        $teacher = User::factory()->create();
        $course = Course::factory()->create(['user_id' => $teacher->id]);
        $quiz = CourseQuiz::factory()->create(['course_id' => $course->id]);

        $url = "/api/courses/{$course->id}/quizzes/{$quiz->id}";

        $this->actingAs($teacher, 'api')->putJson($url, $this->payload())->assertStatus(200);
        $first = $quiz->fresh();
        $firstStart = $first->getRawOriginal('start_date');
        $firstEnd = $first->getRawOriginal('end_date');

        // The edit page reads the stored string back as local (Bangkok) time and
        // re-sends it as toISOString() on every save, even when the teacher did
        // not touch the dates. Simulate that round trip.
        $roundTrip = fn (string $raw): string => Carbon::parse($raw, 'Asia/Bangkok')->utc()->format('Y-m-d\TH:i:s.v\Z');

        $this->actingAs($teacher, 'api')->putJson($url, $this->payload([
            'start_date' => $roundTrip($firstStart),
            'end_date' => $roundTrip($firstEnd),
        ]))->assertStatus(200);
        $second = $quiz->fresh();

        $this->assertSame($firstStart, $second->getRawOriginal('start_date'));
        $this->assertSame($firstEnd, $second->getRawOriginal('end_date'));
    }

    public function test_store_and_update_agree()
    {
        $teacher = User::factory()->create();
        $course = Course::factory()->create(['user_id' => $teacher->id]);

        $response = $this->actingAs($teacher, 'api')
            ->postJson("/api/courses/{$course->id}/quizzes", $this->payload())
            ->assertStatus(201);

        $quiz = CourseQuiz::findOrFail($response->json('quiz.id'));
        $storedStart = $quiz->getRawOriginal('start_date');
        $storedEnd = $quiz->getRawOriginal('end_date');

        $this->actingAs($teacher, 'api')
            ->putJson("/api/courses/{$course->id}/quizzes/{$quiz->id}", $this->payload())
            ->assertStatus(200);

        $fresh = $quiz->fresh();
        $this->assertSame($storedStart, $fresh->getRawOriginal('start_date'));
        $this->assertSame($storedEnd, $fresh->getRawOriginal('end_date'));
    }
}
