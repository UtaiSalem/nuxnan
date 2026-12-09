<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Course;
use App\Models\CourseMember;
use App\Models\CourseQuiz;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\User;
use App\Services\CourseScoreService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MyLearningApiTest extends TestCase
{
    use DatabaseTransactions;

    private User $teacher;

    private User $student;

    private Course $course;

    private CourseMember $member;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-09 12:00:00', 'Asia/Bangkok'));
        $this->teacher = User::factory()->create();
        $this->student = User::factory()->create();
        $this->course = Course::factory()->create(['user_id' => $this->teacher->id]);
        $this->member = CourseMember::create([
            'course_id' => $this->course->id, 'user_id' => $this->student->id,
            'course_member_status' => 1, 'role' => 1, 'status' => 0,
        ]);
        $this->actingAs($this->student, 'api');
    }

    protected function tearDown(): void
    {
        DB::disableQueryLog();
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function payload(): array
    {
        return $this->getJson('/api/courses/'.$this->course->id.'/my-learning')->assertOk()->json();
    }

    private function lesson(array $attributes = []): Lesson
    {
        return Lesson::factory()->create(array_merge([
            'course_id' => $this->course->id, 'user_id' => $this->teacher->id,
            'publication_status' => Lesson::STATUS_PUBLISHED, 'require_completion_before_exercises' => true,
        ], $attributes));
    }

    private function read(Lesson $lesson): void
    {
        LessonProgress::updateOrCreate(['lesson_id' => $lesson->id, 'user_id' => $this->student->id], ['status' => 'completed', 'completed_at' => now()]);
    }

    private function question($parent, ?float $points = 1): int
    {
        return DB::table('questions')->insertGetId([
            'user_id' => $this->teacher->id, 'course_id' => $this->course->id,
            'questionable_type' => $parent::class, 'questionable_id' => $parent->id,
            'text' => 'Question', 'points' => $points,
        ]);
    }

    private function assignment(array $attributes = [], ?Lesson $lesson = null): Assignment
    {
        return Assignment::create(array_merge([
            'assignmentable_type' => $lesson ? Lesson::class : Course::class,
            'assignmentable_id' => $lesson?->id ?? $this->course->id,
            'title' => 'งาน', 'points' => 10, 'status' => 1,
        ], $attributes));
    }

    private function submit(Assignment $assignment, ?float $points = null, string $status = 'submitted'): void
    {
        DB::table('assignment_answers')->insert([
            'assignment_id' => $assignment->id, 'user_id' => $this->student->id,
            'points' => $points, 'status' => $status,
        ]);
    }

    private function quiz(array $attributes = []): CourseQuiz
    {
        return CourseQuiz::create(array_merge([
            'course_id' => $this->course->id, 'user_id' => $this->teacher->id,
            'title' => 'ข้อสอบรายวิชา', 'is_active' => true, 'total_score' => 10,
            'start_date' => null, 'end_date' => null,
        ], $attributes));
    }

    private function quizResult(CourseQuiz $quiz, float $score, bool $completed = true): int
    {
        return DB::table('course_quiz_results')->insertGetId([
            'course_id' => $this->course->id, 'user_id' => $this->student->id,
            'quiz_id' => $quiz->id, 'score' => $score, 'completed_at' => $completed ? now() : null,
        ]);
    }

    public function test_authorization_for_outsiders_students_and_course_admins(): void
    {
        $url = '/api/courses/'.$this->course->id.'/my-learning';
        $other = CourseMember::create(['course_id' => $this->course->id, 'user_id' => User::factory()->create()->id]);
        $this->getJson($url)->assertOk()->assertJsonPath('member_id', $this->member->id)->assertJsonPath('can_answer', true);
        $this->getJson($url.'?member_id='.$this->member->id)->assertOk();
        $this->getJson($url.'?member_id='.$other->id)->assertForbidden()->assertJson(['success' => false, 'code' => 'FORBIDDEN']);
        $this->actingAs(User::factory()->create(), 'api')->getJson($url)->assertForbidden()->assertJson([
            'success' => false, 'code' => 'NOT_MEMBER', 'message' => 'ข้อมูลการเรียนดูได้เฉพาะสมาชิกรายวิชา',
        ]);
        $this->actingAs($this->teacher, 'api')->getJson($url)->assertForbidden()->assertJsonPath('code', 'NOT_MEMBER');
        $this->getJson($url.'?member_id='.$this->member->id)->assertOk()->assertJsonPath('member_id', $this->member->id);
        $foreign = CourseMember::create(['course_id' => Course::factory()->create()->id, 'user_id' => $this->student->id]);
        $this->getJson($url.'?member_id='.$foreign->id)->assertNotFound()->assertJson(['success' => false, 'code' => 'MEMBER_NOT_FOUND']);
        $admin = User::factory()->create();
        CourseMember::create(['course_id' => $this->course->id, 'user_id' => $admin->id, 'role' => 4, 'status' => 1]);
        $this->actingAs($admin, 'api')->getJson($url.'?member_id='.$this->member->id)->assertOk()->assertJsonPath('member_id', $this->member->id);
    }

    public function test_score_matches_grade_with_all_sources_and_hidden_content(): void
    {
        $lesson = $this->lesson();
        $this->read($lesson);
        foreach ([2, 3] as $points) {
            $id = $this->question($lesson, $points);
            DB::table('lesson_answer_questions')->insert(['user_id' => $this->student->id, 'lesson_id' => $lesson->id, 'question_id' => $id, 'is_correct' => true]);
        }
        $this->submit($this->assignment(), 7, 'graded');
        $this->submit($this->assignment([], $lesson), 4, 'graded');
        $quiz = $this->quiz();
        $this->question($quiz, 12);
        $this->quizResult($quiz, 8);
        $this->member->update(['bonus_points' => 2]);
        $external = DB::table('course_external_scores')->insertGetId([
            'course_id' => $this->course->id, 'title' => 'External', 'created_by' => $this->teacher->id, 'max_score' => 5, 'is_active' => true,
        ]);
        DB::table('course_external_score_entries')->insert(['external_score_id' => $external, 'course_member_id' => $this->member->id, 'scored_by' => $this->teacher->id, 'score' => 3]);
        $hidden = $this->lesson(['publication_status' => 'draft']);
        $this->question($hidden, 6);
        $hiddenAssignment = $this->assignment([], $hidden);
        $inactive = $this->quiz(['is_active' => false, 'total_score' => 9]);
        $outsideGroup = $this->assignment(['target_groups' => [98765]]);
        $unpublished = $this->assignment(['status' => 0]);
        $data = $this->payload();
        $grade = app(CourseScoreService::class)->calculateGradeData($this->member->fresh());
        $this->assertEqualsWithDelta($grade['total_earned_score'], $data['score']['earned'], 0.001);
        $this->assertEqualsWithDelta($grade['total_score'], $data['score']['max'], 0.001);
        $source = $data['score']['by_source'];
        $this->assertEqualsWithDelta($data['score']['earned'], $source['lesson_quiz'][0] + $source['assignment'][0] + $source['course_quiz'][0] + $source['external'][0] + $source['bonus'], 0.001);
        $this->assertEquals(11, $source['lesson_quiz'][1]);
        $this->assertEquals(21, $source['course_quiz'][1]);
        $this->assertSame([$lesson->id], array_column($data['lessons'], 'id'));
        $this->assertNotContains($inactive->id, array_column($data['quizzes'], 'id'));
        $this->assertNotContains($inactive->id, $data['score']['missing']['quiz_ids']);
        foreach ([$hiddenAssignment, $outsideGroup, $unpublished] as $item) {
            $this->assertNotContains($item->id, $data['score']['missing']['assignment_ids']);
        }
        $this->assertSame(['done' => 5, 'total' => 5], $data['progress']);
    }

    public function test_assignment_states_and_bangkok_dates(): void
    {
        $this->assignment(['due_date' => now()->subHour()]);
        $this->submit($this->assignment());
        $this->submit($this->assignment(), 0);
        $this->submit($this->assignment(), null, 'graded');
        $data = $this->payload();
        $this->assertSame(['not_submitted', 'submitted', 'graded', 'graded'], array_column($data['assignments'], 'state'));
        $this->assertTrue($data['assignments'][0]['overdue']);
        $this->assertStringEndsWith('+07:00', $data['assignments'][0]['due_at']);
        $this->assertSame('เลยกำหนดส่งวันนี้ · ยังทำได้', $data['next_step']['detail']);
        $this->assertSame(['done' => 3, 'total' => 4], $data['progress']);
    }

    public function test_quiz_states_locks_retake_and_latest_paper_scores(): void
    {
        $future = $this->quiz(['start_date' => now()->addDays(5)]);
        $retake = $this->quiz();
        $this->quizResult($retake, 8, false);
        $duplicate = $this->quiz(['passing_score' => 50]);
        $this->quizResult($duplicate, 5);
        $this->quizResult($duplicate, 3);
        $past = $this->quiz(['end_date' => now()->subDays(2)]);
        $submittedFuture = $this->quiz(['start_date' => now()->addDays(6)]);
        $this->quizResult($submittedFuture, 9);
        $data = $this->payload();
        $rows = collect($data['quizzes'])->keyBy('id');
        $this->assertSame('not_open_yet', $rows[$future->id]['lock_reason']);
        $this->assertFalse($rows[$future->id]['actionable']);
        $this->assertSame('in_progress', $rows[$retake->id]['state']);
        $this->assertNull($rows[$retake->id]['score']);
        $this->assertEquals(8, $rows[$retake->id]['counted_score']);
        $this->assertEquals(8, $rows[$duplicate->id]['counted_score']);
        $this->assertEquals(3, $rows[$duplicate->id]['score']);
        $this->assertFalse($rows[$duplicate->id]['passed']);
        $this->assertSame('submitted', $rows[$submittedFuture->id]['state']);
        $this->assertFalse($rows[$submittedFuture->id]['actionable']);
        $this->assertSame('not_started', $rows[$past->id]['state']);
        $this->assertTrue($rows[$past->id]['actionable']);
        $this->assertTrue($rows[$past->id]['overdue']);
        $this->assertSame('course_quiz_continue', $data['next_step']['type']);
        $this->assertSame($rows[$retake->id]['url'], $data['next_step']['url']);
        $grade = app(CourseScoreService::class)->calculateGradeData($this->member);
        $this->assertEqualsWithDelta($grade['total_earned_score'], $data['score']['earned'], 0.001);
        $this->assertSame(['done' => 2, 'total' => 5], $data['progress']);
    }

    public function test_quiz_maxima_use_questions_coalesce_and_stored_fallback(): void
    {
        $quiz = $this->quiz(['total_score' => 999]);
        $this->question($quiz, 1);
        $this->question($quiz, 2.5);
        $empty = $this->quiz(['total_score' => 0]);
        $fallback = $this->quiz(['total_score' => 7]);
        $rows = collect($this->payload()['quizzes'])->keyBy('id');
        $this->assertEquals(3.5, $rows[$quiz->id]['max']);
        $this->assertEquals(0, $rows[$empty->id]['max']);
        $this->assertEquals(7, $rows[$fallback->id]['max']);
    }

    public function test_lesson_locks_read_progress_topics_and_distinct_answers(): void
    {
        $lesson = $this->lesson();
        $this->question($lesson);
        $unlocked = $this->lesson(['require_completion_before_exercises' => false]);
        $this->question($unlocked);
        $rows = $this->payload()['lessons'];
        $this->assertTrue($rows[0]['quiz']['locked']);
        $this->assertSame('read_first', $rows[0]['quiz']['lock_reason']);
        $this->assertFalse($rows[1]['quiz']['locked']);
        $this->read($lesson);
        $topic = DB::table('topics')->insertGetId(['user_id' => $this->teacher->id, 'course_id' => $this->course->id, 'lesson_id' => $lesson->id, 'title' => 'Topic', 'status' => 'published']);
        DB::table('topics')->insert(['user_id' => $this->teacher->id, 'course_id' => $this->course->id, 'lesson_id' => $lesson->id, 'title' => 'Hidden', 'status' => 'draft']);
        DB::table('topic_read_progress')->insert(['user_id' => $this->student->id, 'course_id' => $this->course->id, 'lesson_id' => $lesson->id, 'topic_id' => $topic, 'status' => 'completed']);
        $question = $this->question($lesson);
        $this->read($unlocked);
        foreach ([$lesson, $unlocked] as $answerLesson) {
            DB::table('lesson_answer_questions')->insert(['user_id' => $this->student->id, 'lesson_id' => $answerLesson->id, 'question_id' => $question, 'is_correct' => true]);
        }
        $data = $this->payload();
        $this->assertFalse($data['lessons'][0]['quiz']['locked']);
        $this->assertSame(['done' => true, 'topics_done' => 1, 'topics_total' => 1], $data['lessons'][0]['read']);
        $this->assertSame(1, $data['lessons'][0]['quiz']['answered']);
        $this->assertSame(1, $data['lessons'][0]['quiz']['correct']);
        $this->assertSame('lesson_quiz', $data['next_step']['type']);
        $this->assertSame('เหลืออีก 1 จาก 2 ข้อ', $data['next_step']['detail']);
    }

    public function test_pending_approval_allows_reading_and_blocks_answers(): void
    {
        $this->member->update(['course_member_status' => 0]);
        $lesson = $this->lesson();
        $this->question($lesson);
        $this->assignment(['due_date' => now()->subDays(3)], $lesson);
        $this->quiz(['end_date' => now()->subDays(2)]);
        $data = $this->payload();
        $this->assertFalse($data['can_answer']);
        $this->assertSame('not_approved', $data['lessons'][0]['quiz']['lock_reason']);
        $this->assertTrue($data['lessons'][0]['assignments'][0]['locked']);
        $this->assertSame('not_approved', $data['quizzes'][0]['lock_reason']);
        $this->assertSame('lesson_read', $data['next_step']['type']);
        $this->assertSame(2, $data['backlog_count']);
        $this->read($lesson);
        $this->assertSame('awaiting_approval', $this->payload()['next_step']['type']);
    }

    public function test_next_step_selects_oldest_overdue_and_due_soon(): void
    {
        $this->assignment(['due_date' => now()->subHour()]);
        $oldest = $this->assignment(['due_date' => now()->subHours(49)]);
        $quiz = $this->quiz(['end_date' => now()->subDays(1)]);
        $data = $this->payload();
        $this->assertSame('overdue', $data['next_step']['type']);
        $this->assertStringEndsWith('/assignments/'.$oldest->id, $data['next_step']['url']);
        $this->assertSame('เลยกำหนดส่ง 2 วัน · ยังทำได้', $data['next_step']['detail']);
        $this->assertSame(3, $data['backlog_count']);
        foreach (Assignment::where('assignmentable_id', $this->course->id)->get() as $assignment) {
            $this->submit($assignment);
        }
        $quiz->update(['end_date' => now()->addHours(25)]);
        $data = $this->payload();
        $this->assertSame('due_soon', $data['next_step']['type']);
        $this->assertSame('กำหนดส่งอีก 2 วัน', $data['next_step']['detail']);
        $quiz->update(['end_date' => now()->addHour()]);
        $this->assertSame('กำหนดส่งวันนี้', $this->payload()['next_step']['detail']);
    }

    public function test_lesson_assignment_read_first_redirects_even_when_due_soon(): void
    {
        $lesson = $this->lesson();
        $assignment = $this->assignment(['due_date' => now()->subHour()], $lesson);
        $this->assertSame('lesson_read', $this->payload()['next_step']['type']);
        $assignment->update(['due_date' => now()->addHour()]);
        $this->assertSame('lesson_read', $this->payload()['next_step']['type']);
        $assignment->update(['due_date' => null]);
        $this->read($lesson);
        $data = $this->payload();
        $this->assertSame('lesson_assignment', $data['next_step']['type']);
        $this->assertFalse($data['lessons'][0]['assignments'][0]['locked']);
    }

    public function test_next_step_read_then_quiz_then_course_quiz_assignment_and_done(): void
    {
        $lesson = $this->lesson();
        $question = $this->question($lesson);
        $quiz = $this->quiz();
        $assignment = $this->assignment();
        $this->assertSame('lesson_read', $this->payload()['next_step']['type']);
        $this->read($lesson);
        $this->assertSame('lesson_quiz', $this->payload()['next_step']['type']);
        DB::table('lesson_answer_questions')->insert(['user_id' => $this->student->id, 'lesson_id' => $lesson->id, 'question_id' => $question, 'is_correct' => true]);
        $this->assertSame('course_quiz', $this->payload()['next_step']['type']);
        $this->quizResult($quiz, 10);
        $this->assertSame('course_assignment', $this->payload()['next_step']['type']);
        $this->submit($assignment);
        $data = $this->payload();
        $this->assertSame(['type' => 'done', 'title' => 'เรียนครบทุกอย่างแล้ว', 'detail' => null, 'url' => null, 'due_at' => null], $data['next_step']);
        $this->assertSame(['done' => 4, 'total' => 4], $data['progress']);
    }

    public function test_waiting_open_uses_earliest_opening_and_skips_locked_in_progress(): void
    {
        $later = $this->quiz(['start_date' => now()->addDays(8), 'end_date' => now()->subDay()]);
        $this->quizResult($later, 4, false);
        $early = $this->quiz(['start_date' => now()->addDays(5)]);
        $data = $this->payload();
        $this->assertSame('waiting_open', $data['next_step']['type']);
        $this->assertStringEndsWith('/quizzes/'.$early->id, $data['next_step']['url']);
        $this->assertSame('เปิดให้ทำ 14 ธ.ค. 12:00', $data['next_step']['detail']);
        $this->assertNull($data['next_step']['due_at']);
        $this->assertSame(['done' => 0, 'total' => 2], $data['progress']);
        $this->assertSame(1, $data['backlog_count']);
    }

    public function test_absence_locks_exam_and_uses_real_eligibility_service(): void
    {
        $group = DB::table('course_groups')->insertGetId(['course_id' => $this->course->id, 'name' => 'Group']);
        $this->member->update(['group_id' => $group]);
        for ($i = 0; $i < 3; $i++) {
            DB::table('course_attendances')->insert(['course_id' => $this->course->id, 'group_id' => $group, 'instructor_id' => $this->teacher->id, 'date' => now()->subDays($i + 1)->toDateString()]);
        }
        $this->quiz();
        $data = $this->payload();
        $this->assertFalse($data['exam_eligibility']['can_take_exam']);
        $this->assertEquals(100, $data['exam_eligibility']['absence_percent']);
        $this->assertSame('not_eligible', $data['quizzes'][0]['lock_reason']);
        $this->assertSame('exam_locked', $data['next_step']['type']);
    }

    public function test_query_count_is_bounded_and_does_not_grow_per_item(): void
    {
        $counts = [];
        foreach ([[5, 3], [10, 6]] as [$lessonCount, $itemCount]) {
            $this->course = Course::factory()->create(['user_id' => $this->teacher->id]);
            $this->member = CourseMember::create(['course_id' => $this->course->id, 'user_id' => $this->student->id, 'role' => 1, 'course_member_status' => 1]);
            for ($i = 0; $i < $lessonCount; $i++) {
                $lesson = $this->lesson();
                $this->read($lesson);
                $this->question($lesson);
            }
            for ($i = 0; $i < $itemCount; $i++) {
                $this->assignment([], $i === 0 ? $lesson : null);
                $this->question($this->quiz());
            }
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson('/api/courses/'.$this->course->id.'/my-learning')->assertOk();
            $counts[] = count(DB::getQueryLog());
            DB::disableQueryLog();
        }
        $this->assertLessThanOrEqual(45, $counts[0], 'Small course query count: '.$counts[0]);
        $this->assertLessThanOrEqual($counts[0] + 5, $counts[1], 'Large course query count: '.$counts[1]);
    }
}
