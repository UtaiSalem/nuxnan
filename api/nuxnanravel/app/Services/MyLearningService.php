<?php

namespace App\Services;

use App\Models\Assignment;
use App\Models\Course;
use App\Models\CourseMember;
use App\Models\CourseQuiz;
use App\Models\Lesson;
use App\Models\PointsTransaction;
use App\Models\TopicReadProgress;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class MyLearningService
{
    public function __construct(
        private CourseScoreService $scores,
        private AttendanceEligibilityService $attendance,
        private ContentVisibilityService $visibility,
    ) {}

    public function build(Course $course, CourseMember $member): array
    {
        $member->setRelation('course', $course);
        $canAnswer = $course->canAnswerQuestions($member->user);
        $eligibility = $this->attendance->canTakeExam($member);
        // Grade totals deliberately include content omitted from the visible learning list.
        $grade = $this->scores->calculateGradeData($member);
        $breakdown = $this->scores->computeBreakdown($member);
        $lessonScores = $this->scores->lessonScores($member);
        $base = '/Learn/Courses/'.$course->id;

        $lessonRows = Lesson::where('course_id', $course->id)
            ->where('publication_status', Lesson::STATUS_PUBLISHED)
            ->orderByRaw('`order` IS NULL')->orderBy('order')->orderBy('created_at')->get();
        $lessonIds = $lessonRows->pluck('id');
        $reads = DB::table('lesson_progress')->whereIn('lesson_id', $lessonIds)
            ->where('user_id', $member->user_id)->get()->keyBy('lesson_id');
        $topics = DB::table('topics')->whereIn('lesson_id', $lessonIds)
            ->where('status', 'published')->get(['id', 'lesson_id'])->groupBy('lesson_id');
        $topicReads = DB::table('topic_read_progress')->whereIn('topic_id', $topics->flatten(1)->pluck('id'))
            ->where('user_id', $member->user_id)->where('status', TopicReadProgress::STATUS_COMPLETED)
            ->pluck('topic_id')->all();
        $questions = DB::table('questions')->where('questionable_type', Lesson::class)
            ->whereIn('questionable_id', $lessonIds)->get(['id', 'questionable_id'])->groupBy('questionable_id');
        $answers = DB::table('lesson_answer_questions')->where('user_id', $member->user_id)
            ->whereIn('question_id', $questions->flatten(1)->pluck('id'))->get(['question_id', 'is_correct']);

        $assignmentRows = Assignment::where('status', 1)->where(function ($query) use ($course, $lessonIds) {
            $query->where(function ($query) use ($course) {
                $query->where('assignmentable_type', Course::class)->where('assignmentable_id', $course->id);
            })->orWhere(function ($query) use ($lessonIds) {
                $query->where('assignmentable_type', Lesson::class)->whereIn('assignmentable_id', $lessonIds);
            });
        })->orderBy('id')->get()->filter(fn ($a) => empty($a->target_groups)
            || ($member->group_id && in_array($member->group_id, $a->target_groups)));
        $assignmentAnswers = DB::table('assignment_answers')->whereIn('assignment_id', $assignmentRows->pluck('id'))
            ->where('user_id', $member->user_id)->orderBy('id')->get()->groupBy('assignment_id');
        $assignments = [];
        $lessonAssignments = [];
        foreach ($assignmentRows as $row) {
            $rowAnswers = $assignmentAnswers->get($row->id, collect());
            $gradedAnswers = $rowAnswers->filter(fn ($answer) => $answer->status === 'graded' || $answer->points !== null);
            $state = $rowAnswers->isEmpty() ? 'not_submitted'
                : ($gradedAnswers->isNotEmpty() ? 'graded' : 'submitted');
            $item = [
                'id' => $row->id, 'title' => $row->title, 'url' => $base.'/assignments/'.$row->id,
                'state' => $state, 'score' => $gradedAnswers->isNotEmpty() ? (float) $gradedAnswers->sum('points') : null,
                'max' => $row->points, 'due_at' => $this->date($row->due_date),
                'overdue' => $row->due_date !== null && now()->gt($row->due_date) && $state === 'not_submitted',
            ];
            if ($row->assignmentable_type === Lesson::class) {
                $lessonAssignments[$row->assignmentable_id][] = $item;
            } else {
                $assignments[] = $item;
            }
        }

        $lessons = [];
        foreach ($lessonRows as $index => $row) {
            $readDone = ($reads->get($row->id)?->status) === 'completed';
            $reason = ! $canAnswer ? 'not_approved'
                : ($row->require_completion_before_exercises && ! $readDone ? 'read_first' : null);
            $lessonQuestions = $questions->get($row->id, collect())->pluck('id');
            $lessonAnswers = $answers->whereIn('question_id', $lessonQuestions);
            $lessonTopics = $topics->get($row->id, collect());
            $topicsDone = $lessonTopics->whereIn('id', $topicReads)->count();
            $quizTotal = $lessonQuestions->count();
            $quizAnswered = $lessonAnswers->pluck('question_id')->unique()->count();
            $items = $lessonAssignments[$row->id] ?? [];
            foreach ($items as &$item) {
                $item['locked'] = $reason !== null;
                $item['lock_reason'] = $reason;
            }
            unset($item);
            $hasUnsubmitted = collect($items)->contains(fn ($a) => $a['state'] === 'not_submitted');
            $hasSubmitted = collect($items)->contains(fn ($a) => $a['state'] !== 'not_submitted');
            $lessonDone = $readDone && ($quizTotal === 0 || $quizAnswered === $quizTotal) && ! $hasUnsubmitted;
            $lessonInProgress = $readDone || $topicsDone > 0 || $quizAnswered > 0 || $hasSubmitted;
            $lessonScore = $lessonScores[$row->id] ?? ['earned' => 0.0, 'max' => 0.0];
            $lessons[] = [
                'id' => $row->id, 'order' => $index + 1, 'title' => $row->title, 'url' => $base.'/lessons/'.$row->id,
                'state' => $lessonDone ? 'done' : ($lessonInProgress ? 'in_progress' : 'not_started'),
                'earned' => (float) $lessonScore['earned'],
                'max' => (float) $lessonScore['max'],
                'read' => ['done' => $readDone, 'topics_done' => $topicsDone, 'topics_total' => $lessonTopics->count()],
                'quiz' => ['total' => $quizTotal, 'answered' => $quizAnswered,
                    'correct' => $lessonAnswers->where('is_correct', true)->pluck('question_id')->unique()->count(),
                    'locked' => $reason !== null, 'lock_reason' => $reason],
                'assignments' => $items,
            ];
        }

        $quizRows = CourseQuiz::where('course_id', $course->id)->where('is_active', true)
            ->orderBy('start_date')->orderBy('id')->get();
        $results = DB::table('course_quiz_results')->where('course_id', $course->id)->where('user_id', $member->user_id)
            ->whereIn('quiz_id', $quizRows->pluck('id'))->orderBy('id')->get()->groupBy('quiz_id');
        $maxima = DB::table('questions')->where('questionable_type', CourseQuiz::class)
            ->whereIn('questionable_id', $quizRows->pluck('id'))->groupBy('questionable_id')
            ->selectRaw('questionable_id, SUM(COALESCE(points, 1)) as real_points')->pluck('real_points', 'questionable_id');
        $paidKeys = PointsTransaction::whereIn('idempotency_key',
            $quizRows->map(fn ($q) => QuizLateFeeService::key($q->id, $member->user_id))->all()
        )->pluck('idempotency_key')->flip();
        $fees = app(QuizLateFeeService::class);
        $quizzes = [];
        foreach ($quizRows as $row) {
            $papers = $results->get($row->id, collect());
            $paper = $papers->last();
            $state = ! $paper ? 'not_started' : ($paper->completed_at !== null ? 'submitted' : 'in_progress');
            $reason = ! $canAnswer ? 'not_approved' : (! $this->visibility->isQuizOpen($row) ? 'not_open_yet'
                : (! ($eligibility['can_take_exam'] || $eligibility['eligibility_status'] === 'unlocked') ? 'not_eligible' : null));
            $max = (float) ($maxima[$row->id] ?? $row->total_score ?? 0);
            $percentage = $paper && $max > 0 ? round($paper->score / $max * 100, 2) : 0;
            $quizzes[] = [
                'id' => $row->id, 'title' => $row->title, 'url' => $base.'/quizzes/'.$row->id,
                'state' => $state, 'actionable' => $reason === null, 'lock_reason' => $reason,
                'late_fee' => $fees->assess($row, $member->user, $member, $papers->isNotEmpty(), $paidKeys->has(QuizLateFeeService::key($row->id, $member->user_id))),
                'opens_at' => $this->date($row->start_date), 'due_at' => $this->date($row->end_date),
                'overdue' => $row->end_date !== null && now()->gt(Carbon::parse($row->end_date)) && $state !== 'submitted',
                'suggested_minutes' => $row->time_limit, 'score' => $state === 'submitted' ? $paper->score : null,
                'counted_score' => (float) $papers->sum('score'), 'max' => $max,
                'passed' => $state === 'submitted' ? (! $row->passing_score || $percentage >= $row->passing_score) : null,
            ];
        }

        $allAssignments = collect($assignments)->merge(collect($lessons)->pluck('assignments')->flatten(1));
        $total = count($lessons) + $allAssignments->count() + count($quizzes);
        $done = $allAssignments->where('state', '!=', 'not_submitted')->count() + collect($quizzes)->where('state', 'submitted')->count();
        foreach ($lessons as $lesson) {
            $done += (int) $lesson['read']['done'];
            if ($lesson['quiz']['total'] > 0) {
                $total++;
                $done += (int) ($lesson['quiz']['answered'] === $lesson['quiz']['total']);
            }
        }

        $unlistedEarned = round(
            $grade['total_earned_score']
            - collect($lessons)->sum('earned')
            - collect($quizzes)->sum('counted_score')
            - collect($assignments)->sum(fn ($item) => (float) ($item['score'] ?? 0))
            - $breakdown->externalEarned
            - $breakdown->bonus,
            2
        );
        if ($unlistedEarned == 0.0) {
            $unlistedEarned = 0.0;
        }

        return [
            'success' => true, 'member_id' => $member->id, 'can_answer' => $canAnswer,
            'next_step' => $this->nextStep($lessons, $assignments, $quizzes, $canAnswer),
            'backlog_count' => $allAssignments->where('overdue', true)->count() + collect($quizzes)->where('overdue', true)->count(),
            'progress' => ['done' => $done, 'total' => $total],
            'score' => [
                'earned' => $grade['total_earned_score'], 'max' => $grade['total_score'],
                'percentage' => $grade['score_percentage'], 'grade_name' => $grade['grade_name'],
                'unlisted_earned' => $unlistedEarned,
                'by_source' => [
                    'lesson_quiz' => [$breakdown->lessonQuestionEarned, $breakdown->lessonQuestionMax],
                    'assignment' => [$breakdown->courseAssignmentEarned + $breakdown->lessonAssignmentEarned, $breakdown->courseAssignmentMax + $breakdown->lessonAssignmentMax],
                    'course_quiz' => [$breakdown->courseQuizEarned, $breakdown->courseQuizMax],
                    'external' => [$breakdown->externalEarned, $breakdown->externalMax], 'bonus' => $breakdown->bonus,
                ],
                'missing' => [
                    'quiz_ids' => array_values(array_intersect($breakdown->missingSources['quiz_ids'], array_column($quizzes, 'id'))),
                    'assignment_ids' => array_values(array_unique(array_intersect(array_merge($breakdown->missingSources['course_assignment_ids'], $breakdown->missingSources['lesson_assignment_ids']), $allAssignments->pluck('id')->all()))),
                ],
            ],
            'lessons' => $lessons, 'assignments' => $assignments, 'quizzes' => $quizzes,
            'exam_eligibility' => [
                'status' => $eligibility['eligibility_status'], 'can_take_exam' => $eligibility['can_take_exam'],
                'absence_percent' => $eligibility['attendance_stats']['absence_rate'],
                'unlock_options' => $eligibility['unlock_options'], 'pending_override' => $this->normalizeDates($eligibility['pending_override']),
            ],
        ];
    }

    private function date($value): ?string
    {
        return $value === null ? null : Carbon::parse($value)->setTimezone('Asia/Bangkok')->toIso8601String();
    }

    private function normalizeDates($value)
    {
        if ($value instanceof \DateTimeInterface) {
            return $this->date($value);
        }
        if ($value instanceof Model) {
            $attributes = [];
            foreach (array_keys($value->getAttributes()) as $key) {
                $attributes[$key] = $value->getAttribute($key);
            }
            $value = $attributes;
        }
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                $value[$key] = $this->normalizeDates($item);
            }
        }

        return $value;
    }

    private function step(string $type, array $item, ?string $detail = null): array
    {
        return ['type' => $type, 'title' => $item['title'], 'detail' => $detail, 'url' => $item['url'] ?? null, 'due_at' => $item['due_at'] ?? null];
    }

    private function readStep(array $lesson): array
    {
        $read = $lesson['read'];

        return $this->step('lesson_read', $lesson, $read['topics_total'] > 0 ? "อ่านแล้ว {$read['topics_done']} จาก {$read['topics_total']} หัวข้อ" : null);
    }

    private function nextStep(array $lessons, array $assignments, array $quizzes, bool $canAnswer): array
    {
        foreach ($quizzes as $quiz) {
            if ($quiz['state'] === 'in_progress' && $quiz['actionable']) {
                return $this->step('course_quiz_continue', $quiz, 'ทำค้างอยู่ · กดส่งข้อสอบเมื่อทำเสร็จ');
            }
        }
        $candidates = [];
        if ($canAnswer) {
            foreach ($assignments as $item) {
                if ($item['state'] === 'not_submitted') {
                    $candidates[] = $item;
                }
            }
            foreach ($lessons as $lesson) {
                foreach ($lesson['assignments'] as $item) {
                    if ($item['state'] === 'not_submitted' && (! $item['locked'] || $item['lock_reason'] === 'read_first')) {
                        $item['read_lesson'] = $item['lock_reason'] === 'read_first' ? $lesson : null;
                        $candidates[] = $item;
                    }
                }
            }
            foreach ($quizzes as $quiz) {
                if ($quiz['state'] !== 'submitted' && $quiz['actionable']) {
                    $candidates[] = $quiz;
                }
            }
        }
        $dated = collect($candidates)->filter(fn ($item) => $item['due_at'] !== null)
            ->sortBy(fn ($item) => Carbon::parse($item['due_at'])->timestamp);
        foreach ($dated as $item) {
            $hours = (Carbon::parse($item['due_at'])->timestamp - now()->timestamp) / 3600;
            if ($hours <= 72) {
                if (isset($item['read_lesson'])) {
                    return $this->readStep($item['read_lesson']);
                }
                if ($hours < 0) {
                    $days = (int) floor(-$hours / 24);

                    return $this->step('overdue', $item, $days === 0 ? 'เลยกำหนดส่งวันนี้ · ยังทำได้' : "เลยกำหนดส่ง {$days} วัน · ยังทำได้");
                }
                $days = (int) ceil($hours / 24);

                return $this->step('due_soon', $item, $hours < 24 ? 'กำหนดส่งวันนี้' : "กำหนดส่งอีก {$days} วัน");
            }
        }
        $pendingAnswers = false;
        foreach ($lessons as $lesson) {
            if (! $lesson['read']['done']) {
                return $this->readStep($lesson);
            }
            $quiz = $lesson['quiz'];
            if ($quiz['answered'] < $quiz['total']) {
                $pendingAnswers = true;
                if (! $quiz['locked']) {
                    $remaining = $quiz['total'] - $quiz['answered'];

                    return $this->step('lesson_quiz', $lesson, "เหลืออีก {$remaining} จาก {$quiz['total']} ข้อ");
                }
            }
            foreach ($lesson['assignments'] as $item) {
                if ($item['state'] === 'not_submitted') {
                    $pendingAnswers = true;
                    if (! $item['locked']) {
                        return $this->step('lesson_assignment', $item);
                    }
                }
            }
        }
        foreach ($quizzes as $quiz) {
            if ($quiz['state'] === 'not_started' && $quiz['actionable']) {
                return $this->step('course_quiz', $quiz);
            }
        }
        $pendingAssignments = collect($assignments)->where('state', 'not_submitted')->sortBy([
            fn ($a, $b) => ($a['due_at'] === null) <=> ($b['due_at'] === null),
            fn ($a, $b) => ($a['due_at'] ?? '') <=> ($b['due_at'] ?? ''),
            fn ($a, $b) => $a['id'] <=> $b['id'],
        ]);
        if ($canAnswer && $pendingAssignments->isNotEmpty()) {
            return $this->step('course_assignment', $pendingAssignments->first());
        }
        $pendingQuizzes = collect($quizzes)->where('state', '!=', 'submitted');
        if (! $canAnswer && ($pendingAnswers || $pendingAssignments->isNotEmpty() || $pendingQuizzes->isNotEmpty())) {
            return $this->step('awaiting_approval', ['title' => 'รอผู้สอนอนุมัติการเป็นสมาชิก'], 'อ่านบทเรียนได้ระหว่างรอ');
        }
        if ($quiz = $pendingQuizzes->firstWhere('lock_reason', 'not_eligible')) {
            $quiz['title'] = 'ยังไม่มีสิทธิ์สอบ';

            return $this->step('exam_locked', $quiz, 'ดูวิธีปลดล็อกสิทธิ์สอบ');
        }
        if ($quiz = $pendingQuizzes->where('lock_reason', 'not_open_yet')->sortBy('opens_at')->first()) {
            $quiz['due_at'] = null;

            return $this->step('waiting_open', $quiz, 'เปิดให้ทำ '.Carbon::parse($quiz['opens_at'])->setTimezone('Asia/Bangkok')->locale('th')->translatedFormat('j M H:i'));
        }

        return $this->step('done', ['title' => 'เรียนครบทุกอย่างแล้ว']);
    }
}
