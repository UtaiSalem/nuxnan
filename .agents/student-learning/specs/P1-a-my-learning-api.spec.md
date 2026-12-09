# สเปค P1-a — backend: `GET /api/courses/{course}/my-learning`

> แผนแม่: `C:\wamp64\www\nuxnan\.agents\plans\student-learning-ux.md` (ข้อ 5.1 · 5.7 · ข้อ 6 แถว P1-a) — แผนฉบับล่าสุดอยู่ใน PR #76 (branch `docs/learning-timeline-plan`)
> ฐานโค้ด: `main` @ `07988202` (2026-12-09) · เลขบรรทัดเป็นค่าประมาณ ถ้าเลื่อนให้หาจากโค้ดที่ยกมา
> **ไม่อยู่ใน shard นี้:** หน้าเว็บทั้งหมด (P1-b…) · คะแนนรายบท / `lessons[].earned/max/state/url` / `assignments[]` สำหรับแถบลำดับขั้น (= P1-j) · ค่าทำหลังกำหนด `late_fee` (= P2-a) · เวลาอ่านที่เหลือ `seconds_left` (ยังไม่มีข้อมูลรองรับ — ไม่ต้องส่ง)

## ข้อห้ามประจำ
- ห้าม `git commit` · `git push` · `php artisan migrate` (ทุกรูปแบบ) · `npm run build` · แตะ `.env` · แตะ `ui/`
- ห้ามแตะไฟล์นอกรายการ · ห้ามแก้เทสต์เดิม (เพิ่มไฟล์เทสต์ใหม่เท่านั้น)
- **ห้ามแก้ `CourseScoreService.php` · `AttendanceEligibilityService.php` · `ContentVisibilityService.php` · `CourseMemberController.php`** — เรียกใช้อย่างเดียว
- ไม่มี migration ใน shard นี้
- รัน `./vendor/bin/pint` เฉพาะไฟล์ที่สร้าง/แก้ · รายงานกลับ: `git diff --stat` + `git status --short` + ผลรันเกณฑ์แบบดิบ

## บริบท (วิเคราะห์จบแล้ว — ห้ามออกแบบใหม่)
- นักเรียนสับสนว่า "ต้องทำอะไรต่อ" · endpoint นี้เป็นแหล่งข้อมูลเดียวของหน้า "ภาพรวม" และวิดเจ็ตต่าง ๆ ในเฟส 1 — **หน้าเว็บจะไม่บวกคะแนนเอง**
- คะแนนจริงที่ใช้คิดเกรด = `CourseScoreService::calculateGradeData($member)` / `computeBreakdown($member)` (`app/Services/CourseScoreService.php`) — ต้องใช้ตัวนี้ตัวเดียว
- endpoint เดิม `CourseMemberController@show` (`GET /api/courses/{course}/members/{member}/progress`) มีตรรกะสถานะที่ใช้ซ้ำได้ (ยกมาไว้ข้างล่าง) แต่ **ห้ามแก้ไฟล์นั้น** — คัดลอกเฉพาะแนวคิดมาไว้ใน service ใหม่
- กติกาที่ห้ามเปลี่ยน (เคาะแล้ว):
  - **D4 กำหนดส่งไม่บังคับ** — ไม่มีสถานะ `closed` · `overdue` ใช้เรียงและเตือนเท่านั้น · เลยกำหนดแล้วยังทำได้
  - **D4.1 ข้อสอบล็อกจนถึงวันเปิด** — ใช้ `ContentVisibilityService::isQuizOpen($quiz)` (ไม่ตั้ง `start_date` = เปิดทันที)
  - **D1 คำศัพท์** — ข้อความภาษาไทยที่ส่งออกใช้คำ: "แบบทดสอบท้ายบท" (คำถามของบท) · "ข้อสอบรายวิชา" (`course_quizzes`) · "งาน" · "อ่าน" · "เลยกำหนดส่ง · ยังทำได้" · ห้ามคำว่า "หมดเขต"
  - **ต้องอ่านบทเรียนก่อนทำแบบฝึก** — ตัวกันจริงคือ `Lesson::canUserDoExercises()` (`Lesson.php` ≈ 170–182): ล็อกเฉพาะบทที่ `require_completion_before_exercises = true` และยังอ่านไม่จบ · ใช้ทั้งท้ายบทและงานของบท
  - **ตอบคำถาม/ทำข้อสอบได้เฉพาะสมาชิกที่อนุมัติแล้ว** — `Course::canAnswerQuestions($user)` = admin หรือ `course_member_status = 1` (`Course.php` ≈ 443–460 · ใช้ใน `CourseQuizResultController@store` ≈ บรรทัด 41) · **อ่านบทเรียนได้ทุกคน**
- **ทำได้จริงหรือไม่ (actionable)** ต้องตรงกับตัวกันใน `CourseQuizResultController@store` ≈ บรรทัด 41–67 ทุกข้อ: อนุมัติแล้ว → `is_active` → `isQuizOpen` → สิทธิ์สอบ (`can_take_exam || eligibility_status === 'unlocked'`) — next_step **ห้ามชี้ไปของที่กดแล้วโดน 403**
- ข้อเท็จจริงจากฐาน dev (2026-12-09): งานทั้ง 30 ชิ้นผูกกับรายวิชา (`assignmentable_type = App\Models\Course`) · งานระดับบท 0 ชิ้น (แต่โค้ดต้องรองรับ) · บทมีคำถามท้ายบท 22/67 · `course_members.status` มีทั้ง 0 และ 1 (endpoint เดิมไม่เช็ค — endpoint นี้ก็ไม่เช็ค)

## ไฟล์ที่สร้าง/แก้ได้
1. สร้างใหม่ `app/Services/MyLearningService.php` — ตรรกะทั้งหมด (คืน array)
2. สร้างใหม่ `app/Http/Controllers/Api/Learn/Course/members/MyLearningController.php` — สิทธิ์ + เรียก service + `response()->json()`
3. แก้ `routes/learn/course.php` — เพิ่ม **1 บรรทัด** ในกลุ่ม `Route::middleware(['auth:api', 'verified'])->prefix('/courses/{course}')` (≈ บรรทัด 287):
   `Route::get('/my-learning', [MyLearningController::class, 'show'])->name('course.my-learning');` + `use` ที่หัวไฟล์
4. สร้างใหม่ `tests/Feature/MyLearningApiTest.php`

(ทุก path อยู่ใต้ `C:\wamp64\www\nuxnan\api\nuxnanravel\`)

## สิทธิ์ (controller)
| ผู้เรียก | `member_id` | ผล |
|---|---|---|
| มีแถว `course_members` ในรายวิชานี้ | ไม่ส่ง | ข้อมูลของตัวเอง |
| `$course->isAdmin($user)` | ส่ง | ข้อมูลของสมาชิกคนนั้น — ถ้า member ไม่ได้อยู่รายวิชานี้ → 404 `{"code":"MEMBER_NOT_FOUND"}` |
| ไม่ใช่ admin | ส่ง `member_id` ของคนอื่น | 403 `{"code":"FORBIDDEN"}` (ส่ง `member_id` ของตัวเองได้) |
| ไม่มีแถวสมาชิก และไม่ได้ส่ง `member_id` (คนนอก หรือ admin ที่ไม่มีแถวสมาชิก) | — | 403 `{"code":"NOT_MEMBER","message":"ข้อมูลการเรียนดูได้เฉพาะสมาชิกรายวิชา"}` — หน้าเว็บใช้ code นี้แสดงหน้าแนะนำรายวิชาแทน (D2) |
ทุกคำตอบผิดพลาดมี `success: false` · ใช้ `auth:api` (กลุ่ม route จัดให้แล้ว)

## รูปคำตอบ (200)
```jsonc
{
  "success": true,
  "member_id": 123,
  "can_answer": true,                  // Course::canAnswerQuestions(user ของ member) — false = รออนุมัติ
  "next_step": {                       // null ไม่ได้ — กรณีครบหมดใช้ type "done"
    "type": "course_quiz_continue|overdue|due_soon|lesson_read|lesson_quiz|lesson_assignment|course_quiz|course_assignment|awaiting_approval|exam_locked|waiting_open|done",
    "title": "แบบทดสอบท้ายบท บทที่ 2",
    "detail": "เหลืออีก 4 จาก 10 ข้อ",   // ข้อความไทยสั้น ๆ หรือ null
    "url": "/Learn/Courses/25/lessons/67",
    "due_at": null                       // ISO8601 +07:00 หรือ null
  },
  "backlog_count": 3,                  // จำนวนของ "เลยกำหนดส่งแล้วยังไม่ทำ" ทั้งหมด (งาน + ข้อสอบ)
  "progress": { "done": 7, "total": 12 },
  "score": {
    "earned": 54.5, "max": 120, "percentage": 45.42, "grade_name": "…",
    "by_source": {
      "lesson_quiz":       [28, 30],
      "assignment":        [10, 20],   // งานรายวิชา + งานระดับบท รวมกัน
      "course_quiz":       [18, 60],
      "external":          [0, 10],
      "bonus":             0
    },
    "missing": { "quiz_ids": [84], "assignment_ids": [12, 15] }
  },
  "lessons": [{
    "id": 67, "order": 2, "title": "…", "url": "/Learn/Courses/25/lessons/67",
    "read":  { "done": true, "topics_done": 7, "topics_total": 7 },
    "quiz":  { "total": 10, "answered": 6, "correct": 5, "locked": false },
    "assignments": [{ "id": 12, "title": "…", "state": "not_submitted|submitted|graded", "due_at": null, "overdue": false }]
  }],
  "assignments": [{                    // งานระดับรายวิชา (ไม่ผูกบท)
    "id": 12, "title": "…", "url": "/Learn/Courses/25/assignments/12",
    "state": "not_submitted|submitted|graded", "score": null, "max": 10,
    "due_at": "…", "overdue": true
  }],
  "quizzes": [{
    "id": 84, "title": "…", "url": "/Learn/Courses/25/quizzes/84",
    "state": "not_started|in_progress|submitted",   // สถานะการทำของนักเรียน (แยกจากล็อก)
    "actionable": true,                // กดเริ่ม/ทำต่อ/สอบแก้ได้จริงตอนนี้ไหม
    "lock_reason": null,               // "not_approved" | "not_open_yet" | "not_eligible" | null (null เมื่อ actionable)
    "opens_at": null, "due_at": "…", "overdue": true,
    "suggested_minutes": 20,           // = course_quizzes.time_limit (เวลาแนะนำ ไม่บังคับ) หรือ null
    "score": null,                     // คะแนนของกระดาษล่าสุด เฉพาะเมื่อ submitted
    "counted_score": 0,                // คะแนนที่นับเข้าเกรดจริง = Σ score ทุกแถวของชุดนี้ (เหมือน CourseScoreService) — มีค่าแม้กำลังสอบแก้
    "max": 40, "passed": null
  }],
  "exam_eligibility": {
    "status": "eligible|at_risk|ineligible|unlocked",
    "can_take_exam": true,
    "absence_percent": 12.5,
    "unlock_options": [{ "method": "self", "label": "…" }]   // ส่งต่อจาก canTakeExam() ตรง ๆ
  }
}
```

### นิยามแต่ละช่อง
- **บทเรียน**: ใช้ลำดับเดียวกับ `CourseMemberController::orderedCourseLessons()` (`order IS NULL` ไว้ท้าย → `order` → `created_at`) · **เฉพาะบทที่ `publication_status === Lesson::STATUS_PUBLISHED`** · `order` = ลำดับ 1..N หลังเรียง
  - `read.done` = มีแถว `lesson_progress` ของ user และ `status === 'completed'`
  - `read.topics_*` = นับเฉพาะ topic `status = 'published'` · done = `TopicReadProgress::STATUS_COMPLETED`
  - `quiz.total` = จำนวน `questions` ของบท (`questionable_type = App\Models\Lesson`) · `answered` = จำนวน question_id ที่ user มีแถวใน `lesson_answer_questions` (distinct) · `correct` = ที่ `is_correct = true` (distinct)
  - `quiz.locked` = `! can_answer || (lesson.require_completion_before_exercises && ! read.done)` — ผลเท่ากับ `canUserDoExercises()` แต่คิดจากข้อมูลที่ดึงมาแล้ว ไม่ query ต่อบท · เพิ่ม `quiz.lock_reason`: `"not_approved"` | `"read_first"` | null · งานของบทใช้กติกาเดียวกัน (`assignments[].locked`)
  - `assignments` = งานที่ `assignmentable_type = App\Models\Lesson` ของบทนั้น (ตอนนี้ไม่มีข้อมูล แต่ต้องรองรับ)
- **สถานะงาน** (ทั้งระดับบทและระดับรายวิชา): ไม่มีแถว `assignment_answers` = `not_submitted` · มีแถวและ (`status === 'graded'` หรือ `points !== null`) = `graded` · มีแถวนอกนั้น = `submitted` (รอครูตรวจ) — เงื่อนไข graded **ต้องตรงกับ `CourseScoreService`**
  - กรองงานแบบเดียวกับ `show()` เดิม: `status === 1` (เผยแพร่) และถ้ามี `target_groups` ต้องมี `group_id` ของสมาชิกอยู่ในนั้น
  - `max` = `points` ของงาน · `score` = `points` ของคำตอบ (null ถ้ายังไม่ตรวจ) · `due_at` = `due_date` · `overdue = due_at !== null && now() > due_at && state === 'not_submitted'`
- **ข้อสอบรายวิชา**: เฉพาะ `is_active` (ตาม `canStudentViewQuiz`) · เรียง `start_date` (null ก่อน) → `id`
  - ผลสอบ: แถว `course_quiz_results` ของ user ในชุดนั้น (`course_id` ตรง) — ปกติมีแถวเดียวต่อคนต่อชุด · **กระดาษที่แสดง** = แถว `id` มากสุด (ใช้คิด `state` และ `score`) · **คะแนนที่นับเกรด** `counted_score` = Σ `score` ทุกแถว (ตรงกับ `CourseScoreService` ≈ 116–123 ที่ sum ทุกแถวไม่ดู `completed_at`)
  - `state` (การทำ): กระดาษที่แสดง `completed_at !== null` → `submitted` · `completed_at === null` → `in_progress` (รวมกรณีสอบแก้ที่ล้าง `completed_at` — คะแนนเดิมยังอยู่ใน `counted_score`) · ไม่มีแถว → `not_started`
  - `actionable` + `lock_reason` (เช็คตามลำดับนี้ ตัวแรกที่ไม่ผ่านคือเหตุผล): `! can_answer` → `not_approved` · `! isQuizOpen` → `not_open_yet` · `! (can_take_exam || eligibility_status === 'unlocked')` → `not_eligible` · ผ่านหมด → `actionable: true, lock_reason: null`
    — `state` กับ `actionable` เป็นอิสระต่อกัน: ส่งแล้วแต่วันเปิดถูกเลื่อนไปอนาคต = `submitted` + `actionable: false`
  - `opens_at` = `start_date` · `due_at` = `end_date` · `overdue = due_at !== null && now() > due_at && state !== 'submitted'`
  - `max` = คะแนนเต็มแบบเดียวกับ `CourseScoreService::getCourseStructure()` ข้อ 1 (≈ บรรทัด 26–42): query เดียว `SUM(COALESCE(points, 1))` ของ `questions` ที่ `questionable_type = 'App\Models\CourseQuiz'` group by `questionable_id` → ชุดที่ไม่มีคำถามใช้ `total_score ?? 0` — คัดลอก query นี้มาไว้ใน service ใหม่ (service เดิมไม่ได้เปิดค่ารายชุดออกมา และห้ามแก้) · **ห้ามใช้สูตร fallback `?: 10` ของ `show()` เดิม**
  - ข้อสังเกต: `getCourseStructure()` นับคะแนนเต็มของ**ทุก**ชุดรวม `is_active = false` ด้วย แต่รายการ `quizzes` กรองเฉพาะ active — ดังนั้นผลรวม `quizzes[].max` อาจน้อยกว่า `by_source.course_quiz[1]` ได้ ไม่ต้องแก้ใน shard นี้ แต่**ห้ามเขียนเทสต์ที่บังคับให้สองค่านี้เท่ากัน** · รายงานกลับว่าใน dev มีชุด inactive ที่มีคะแนนกี่ชุด (อ่านอย่างเดียว)
  - `score` = `score` ของผลถ้า `submitted` ไม่งั้น null · `passed` = เหมือน `show()` เดิม (เฉพาะ submitted; ไม่ตั้ง passing_score = true)
- **เวลา**: ทุก datetime ส่งออกเป็น ISO8601 โซน `Asia/Bangkok` (`->setTimezone('Asia/Bangkok')->toIso8601String()`) หรือ null
- **url**: path หน้าเว็บ (ไม่ใช่ API) รูปแบบตามตัวอย่าง: `/Learn/Courses/{courseId}/lessons/{lessonId}` · `/Learn/Courses/{courseId}/quizzes/{quizId}` · `/Learn/Courses/{courseId}/assignments/{assignmentId}` (ตรวจแล้ว: มีหน้า `ui/pages/Learn/Courses/[id]/assignments/[assignmentId].vue`) — งานระดับบทก็ใช้ path นี้
- **score**: เรียก `calculateGradeData($member)` 1 ครั้ง + `computeBreakdown($member)` 1 ครั้ง
  - `earned = total_earned_score` · `max = total_score` · `percentage = score_percentage` · `grade_name`
  - `by_source.lesson_quiz = [lessonQuestionEarned, lessonQuestionMax]` · `assignment = [courseAssignmentEarned + lessonAssignmentEarned, courseAssignmentMax + lessonAssignmentMax]` · `course_quiz = [courseQuizEarned, courseQuizMax]` · `external = [externalEarned, externalMax]` · `bonus = bonus`
  - `missing.quiz_ids` = `missingSources['quiz_ids']` **∩ id ที่อยู่ในรายการ `quizzes`** · `missing.assignment_ids` = (`course_assignment_ids` ∪ `lesson_assignment_ids`) **∩ id ที่อยู่ในรายการงาน** — ห้ามส่ง id ของเนื้อหาที่นักเรียนมองไม่เห็น
  - **ข้อแตกต่างที่ตั้งใจ:** `by_source` และ `earned/max` เป็นตัวเลขเกรดจริง ซึ่ง `CourseScoreService` นับรวมบทที่ยังไม่เผยแพร่ งานนอกกลุ่ม และข้อสอบ inactive ด้วย — **ห้ามปรับให้ตรงกับรายการ** · เทสต์ต้องมีเคส: บทที่ยังไม่เผยแพร่ที่มีคำถาม → ไม่อยู่ใน `lessons` แต่คะแนนเต็มยังอยู่ใน `by_source.lesson_quiz[1]` และ `missing` ไม่มี id ที่ซ่อน
- **progress.total** = Σ บท (1 ต่อบท สำหรับการอ่าน + 1 ถ้าบทมีคำถาม) + จำนวนงานทั้งหมด (บท + รายวิชา หลังกรอง) + จำนวนข้อสอบ (หลังกรอง)
  **progress.done** = บทที่ `read.done` + บทที่มีคำถามและ `answered === total` + งานที่ state ≠ `not_submitted` + ข้อสอบที่ `submitted`
  (ข้อสอบที่ล็อกอยู่ยังนับใน total — next_step แยกกรณี "ทำทุกอย่างที่ทำได้แล้ว แต่ยังมีของล็อก" ด้วย type `waiting_open` / `exam_locked` ไม่ใช่ `done`)
- **exam_eligibility**: เรียก `AttendanceEligibilityService::canTakeExam($member)` 1 ครั้ง (ตรวจแล้ว คืน `['can_take_exam' => bool, 'eligibility_status' => 'eligible|at_risk|ineligible|unlocked', 'attendance_stats' => ['absence_rate' => float, ...], 'reasons' => [], 'unlock_options' => [], 'pending_override' => …]`) แล้ว map: `can_take_exam` ← `can_take_exam` · `status` ← `eligibility_status` · `absence_percent` ← `attendance_stats.absence_rate` · `unlock_options` ← `unlock_options` · `pending_override` ← `pending_override`
  - หมายเหตุ: `canTakeExam()` อาจเขียน audit log/อัปเดตสมาชิกเมื่อ override หมดอายุ — ยอมรับได้ (`CourseMemberController@index` ก็เรียกแบบนี้) ห้ามแก้ service
  - ข้อสอบ `locked` ด้วย `not_eligible` ใช้ค่า `can_take_exam` ตัวนี้ ตัวเดียวกับที่ `CourseQuizResultController@store` ใช้กัน

### วิธีเลือก `next_step` (ลำดับความสำคัญ — ตัวแรกที่เจอชนะ)
**กติกาครอบทุกข้อ:** ข้อ 1–6 เลือกได้เฉพาะของที่ **ทำได้จริงตอนนี้** — ข้อสอบต้อง `actionable` · ท้ายบท/งานของบทต้องไม่ `locked` · ถ้างานของบท/ท้ายบทติด `read_first` ให้คืน `lesson_read` ของบทนั้นแทน (ทุกข้อ ไม่ใช่แค่ข้อ 2) · ถ้า `can_answer = false` ข้าม step ที่ต้องตอบ/ส่งทั้งหมด (อ่านบทยังเลือกได้)

1. ข้อสอบ `in_progress` + `actionable` (ตัวแรกตามลำดับ) → `course_quiz_continue` · title = ชื่อชุด · detail "ทำค้างอยู่ · กดส่งข้อสอบเมื่อทำเสร็จ" · url ข้อสอบ
2. ของ `overdue` ที่ทำได้ (งาน state `not_submitted` หรือข้อสอบ ไม่ submitted; `due_at` เก่าสุดก่อน) → `overdue` · detail: เลยมาแล้ว < 24 ชม. → `"เลยกำหนดส่งวันนี้ · ยังทำได้"` · ไม่งั้น `"เลยกำหนดส่ง N วัน · ยังทำได้"` (N = `floor(ชั่วโมงที่เลย / 24)`)
3. งาน/ข้อสอบที่ทำได้และยังไม่ส่ง ที่ `due_at` อยู่ในอีก ≤ 3 วัน (ใกล้สุดก่อน) → `due_soon` · detail: < 24 ชม. → `"กำหนดส่งวันนี้"` · ไม่งั้น `"กำหนดส่งอีก N วัน"` (N = `ceil(ชั่วโมงที่เหลือ / 24)`)
4. บทแรกที่ยังไม่ครบ ไล่ตามลำดับขั้น: ยังไม่ `read.done` → `lesson_read` (detail "อ่านแล้ว X จาก Y หัวข้อ" ถ้ามี topic) · คำถามยังตอบไม่ครบ → `lesson_quiz` (detail "เหลืออีก X จาก Y ข้อ") · งานของบทยังไม่ส่ง → `lesson_assignment`
5. ข้อสอบ `not_started` + `actionable` ตัวแรก → `course_quiz`
6. **งานระดับรายวิชา** ที่ยังไม่ส่ง (`due_at` ใกล้สุดก่อน · ไม่มี `due_at` ไว้ท้าย · เท่ากันเรียง id) → `course_assignment`
7. ไม่เหลือของที่ทำได้ แต่ยังมีของค้าง:
   - `can_answer = false` และยังมีของที่ต้องตอบ → `awaiting_approval` · title "รอผู้สอนอนุมัติการเป็นสมาชิก" · detail "อ่านบทเรียนได้ระหว่างรอ" · url null
   - มีข้อสอบไม่ submitted ที่ล็อก `not_eligible` → `exam_locked` · title "ยังไม่มีสิทธิ์สอบ" · detail "ดูวิธีปลดล็อกสิทธิ์สอบ" · url ข้อสอบตัวแรกนั้น
   - มีข้อสอบไม่ submitted ที่ล็อก `not_open_yet` → `waiting_open` · title = ชื่อชุดที่เปิดเร็วสุด · detail `"เปิดให้ทำ {d MMM HH:mm}"` (ไทย เวลาไทย) · `due_at` null · url ข้อสอบ
8. นอกนั้น (progress.done === progress.total) → `{ "type": "done", "title": "เรียนครบทุกอย่างแล้ว", "detail": null, "url": null, "due_at": null }`
- `backlog_count` = จำนวนรายการ overdue ทั้งหมด (งาน `not_submitted` + ข้อสอบไม่ submitted) ไม่ว่าจะทำได้ตอนนี้หรือไม่

## ประสิทธิภาพ (บังคับ)
- ห้าม query ใน loop ต่อบท/ต่องาน/ต่อชุด · ดึงทีละตาราง (`whereIn`) แล้ว keyBy แบบ `show()` เดิม
- เทสต์ต้องนับ query: สร้าง fixture ให้ครบก่อน → `DB::flushQueryLog(); DB::enableQueryLog();` **ทันทีก่อนยิง request** → นับ → ทำซ้ำกับรายวิชาใหม่อีกวิชาที่ใหญ่กว่า (สร้าง fixture ก่อน flush เหมือนกัน)
  รายวิชา 5 บท / 3 งาน / 3 ข้อสอบ ต้อง ≤ 45 query · รายวิชา 10 บท / 6 งาน / 6 ข้อสอบ ต้องได้ query **ไม่เกินรายวิชาแรก + 5**

## เทสต์ `tests/Feature/MyLearningApiTest.php` (ต้องผ่านบน MySQL)
ใช้ `RefreshDatabase` หรือ `DatabaseTransactions` ตามแบบเทสต์อื่นในโฟลเดอร์ (ดู `CourseCompletionApiTest.php` เป็นแบบ) · ห้าม TRUNCATE · สร้างข้อมูลเอง ไม่พึ่งข้อมูล dev
1. **คนนอก** (ไม่มีแถวสมาชิก) → 403 `NOT_MEMBER`
2. **นักเรียน** เห็นของตัวเอง 200 · ส่ง `member_id` ของคนอื่น → 403 `FORBIDDEN`
3. **ครู/admin** ส่ง `member_id` → 200 ได้ข้อมูลของคนนั้น (`member_id` ตรง) · member จากรายวิชาอื่น → 404 `MEMBER_NOT_FOUND`
4. **คะแนนตรงกับเกรด**: สร้างคะแนนครบทุกแหล่ง (ท้ายบทถูก 2 ข้อ · งานรายวิชาตรวจแล้ว 1 ชิ้น · ข้อสอบส่งแล้ว 1 ชุด · โบนัส) → `score.earned === calculateGradeData()['total_earned_score']` และ `max` ตรง (assertEqualsWithDelta 0.001) และผลรวม `by_source` (earned ทุกตัว + bonus) = `earned`
5. **สถานะงาน**: ไม่ส่ง / ส่งแล้วยังไม่ตรวจ (`points = null`, status อื่น) / ตรวจแล้ว → `not_submitted` / `submitted` / `graded`
6. **สถานะข้อสอบ**: `start_date` อนาคต → `actionable:false` + `not_open_yet` · มีผล `completed_at = null` → `in_progress` · มีผล completed → `submitted` + score · `end_date` อดีตยังไม่ทำ → `not_started` + `actionable:true` + `overdue: true` (ไม่มี closed) · ขาดเรียนเกิน (`can_take_exam` false) → `not_eligible`
7. **ข้อสอบส่งแล้วแต่วันเปิดอยู่อนาคต** → `submitted` + `actionable:false`
7.1 **สอบแก้**: แถวผลมี `score = 8` แต่ `completed_at = null` → `state: in_progress` · `score: null` · `counted_score: 8` · และ `score.earned` ยังเท่ากับ `calculateGradeData()` (นับ 8)
7.2 **แถวผลซ้ำ 2 แถว** ในชุดเดียว (score 5 และ 3) → `counted_score = 8` · กระดาษที่แสดง = แถว id มากกว่า
8. **ท้ายบทล็อก**: บท `require_completion_before_exercises = true` ที่ยังไม่อ่าน → `quiz.locked = true` + `read_first` · อ่านแล้ว (`LessonProgress` status completed) → false · บทที่ flag = false และยังไม่อ่าน → `locked = false`
8.1 **ยังไม่อนุมัติ** (`course_member_status = 0`): ได้ 200 · `can_answer:false` · ข้อสอบทุกชุด `not_approved` · ท้ายบท `locked` + `not_approved` · next_step = `lesson_read` ถ้ายังมีบทไม่ได้อ่าน ไม่งั้น `awaiting_approval`
9. **บทที่ยังไม่เผยแพร่** ไม่อยู่ใน `lessons` · ข้อสอบ `is_active = false` ไม่อยู่ใน `quizzes` · และเคส "ข้อแตกต่างที่ตั้งใจ" ใน score (ดูนิยาม score)
10. **next_step** ครบทุกกิ่ง: ทำค้าง (1) · overdue เลือกตัวเก่าสุด + ข้อความ "วันนี้" เมื่อเลย < 24 ชม. (2) · due_soon (3) · lesson_read → lesson_quiz (4) · งานของบทที่ล็อก read_first → ได้ lesson_read · course_quiz (5) · course_assignment ที่ไม่มีกำหนดส่ง (6) · waiting_open / exam_locked / awaiting_approval (7) · done (8) · ข้อสอบที่ไม่ actionable ไม่ถูกเลือกในข้อ 1–6
11. **เวลา**: `due_at` ลงท้าย `+07:00`
12. **progress** done/total ตรงตามนิยามในเคสที่ตั้งไว้
13. **จำนวน query** ตามข้อ "ประสิทธิภาพ"
- **เทสต์ที่ให้นักเรียนตอบคำถามบทเรียนต้องสร้าง `LessonProgress` ก่อน** (กติกาต้องอ่านก่อน)

## เกณฑ์ผ่าน (Claude จะรันเองทุกข้อ)
```bash
cd C:/wamp64/www/nuxnan/api/nuxnanravel
./vendor/bin/pint --test app/Services/MyLearningService.php app/Http/Controllers/Api/Learn/Course/members/MyLearningController.php routes/learn/course.php tests/Feature/MyLearningApiTest.php
php artisan test -c phpunit.mysql.xml --filter=MyLearningApiTest        # ต้องเขียว
php artisan test -c phpunit.mysql.xml --filter='CourseCompletion|CourseScore|MemberQuizProgress'   # เดิมต้องไม่แดงเพิ่ม
php artisan route:list --path=my-learning                               # ต้องเห็น 1 route
git status --short    # มีแค่ 4 ไฟล์ข้างบน
grep -n "CourseScoreService\|calculateGradeData" app/Services/MyLearningService.php   # ต้องเจอ
```
ก่อนรันเทสต์ MySQL ครั้งแรก: `php artisan test:db:rebuild --force` (คัดลอกโครงตาราง dev → `nuxnan_testing`)
