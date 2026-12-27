<?php

namespace Tests\Feature\Gamification;

use App\Jobs\ProcessUsageEvent;
use App\Models\Course;
use App\Models\CourseMember;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\User;
use App\Models\UserUsageEvent;
use App\Services\LessonCompletionService;
use App\Services\UsageEventService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class UsageEventDispatchTest extends TestCase
{
    use RefreshDatabase;

    public function test_repeat_fire_of_same_event_queues_only_one_job(): void
    {
        Queue::fake();

        $user = User::factory()->create();

        UsageEventService::fire($user, 'quiz_pass', 'quiz', 123);
        UsageEventService::fire($user, 'quiz_pass', 'quiz', 123);
        UsageEventService::fire($user, 'quiz_pass', 'quiz', 123);

        Queue::assertPushed(ProcessUsageEvent::class, 1);

        $this->assertSame(
            1,
            UserUsageEvent::where('user_id', $user->id)
                ->where('event_type', 'quiz_pass')
                ->where('source_id', 123)
                ->count()
        );
    }

    public function test_login_fired_twice_in_one_day_queues_only_one_job(): void
    {
        Queue::fake();

        $user = User::factory()->create();

        UsageEventService::fire($user, 'login');
        UsageEventService::fire($user, 'login');

        Queue::assertPushed(ProcessUsageEvent::class, 1);

        $this->assertSame(
            1,
            UserUsageEvent::where('user_id', $user->id)
                ->where('event_type', 'login')
                ->count()
        );
    }

    public function test_always_strategy_queues_one_job_per_event(): void
    {
        Queue::fake();

        $user = User::factory()->create();

        UsageEventService::fire($user, 'post_create');
        UsageEventService::fire($user, 'post_create');

        Queue::assertPushed(ProcessUsageEvent::class, 2);

        $this->assertSame(
            2,
            UserUsageEvent::where('user_id', $user->id)
                ->where('event_type', 'post_create')
                ->count()
        );
    }

    public function test_completing_an_already_completed_lesson_queues_no_new_job(): void
    {
        Queue::fake();

        $teacher = User::factory()->create();
        $student = User::factory()->create();

        $course = Course::factory()->create(['user_id' => $teacher->id]);

        CourseMember::create([
            'course_id' => $course->id,
            'user_id' => $student->id,
            'role' => 'student',
            'status' => 'active',
        ]);

        $lesson = Lesson::create([
            'course_id' => $course->id,
            'user_id' => $teacher->id,
            'title' => 'Test Lesson 1',
            'publication_status' => Lesson::STATUS_PUBLISHED,
            'access_type' => Lesson::ACCESS_FREE,
        ]);

        $service = app(LessonCompletionService::class);

        $firstResult = $service->completeLessonForUser($lesson, $student);
        $secondResult = $service->completeLessonForUser($lesson, $student);

        $this->assertFalse($firstResult['was_already_completed']);
        $this->assertTrue($secondResult['was_already_completed']);
        Queue::assertPushed(ProcessUsageEvent::class, 1);

        // Verify a pre-existing completed lesson does not fire a new event/job either
        $alreadyCompletedLesson = Lesson::create([
            'course_id' => $course->id,
            'user_id' => $teacher->id,
            'title' => 'Test Lesson 2',
            'publication_status' => Lesson::STATUS_PUBLISHED,
            'access_type' => Lesson::ACCESS_FREE,
        ]);

        LessonProgress::create([
            'user_id' => $student->id,
            'lesson_id' => $alreadyCompletedLesson->id,
            'status' => LessonProgress::STATUS_COMPLETED,
            'completed_at' => now(),
        ]);

        $thirdResult = $service->completeLessonForUser($alreadyCompletedLesson, $student);

        $this->assertTrue($thirdResult['was_already_completed']);
        Queue::assertPushed(ProcessUsageEvent::class, 1);
        $this->assertDatabaseMissing('user_usage_events', [
            'user_id' => $student->id,
            'event_type' => 'lesson_complete',
            'source_id' => $alreadyCompletedLesson->id,
        ]);
    }
}
