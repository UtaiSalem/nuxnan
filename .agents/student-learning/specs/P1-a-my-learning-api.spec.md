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
  - **ต้องอ่านบทเรียนก่อนทำแบบทดสอบท้ายบท** — `lessons[].quiz.locked = true` เมื่อบทยังไม่ `completed`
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
  "next_step": {                       // null ไม่ได้ — กรณีครบหมดใช้ type "done"
    "type": "course_quiz_continue|overdue|due_soon|lesson_read|lesson_quiz|lesson_assignment|course_quiz|done",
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
    "state": "locked|open|in_progress|submitted",
    "lock_reason": null,               // "not_open_yet" | "not_eligible" | null
    "opens_at": null, "due_at": "…", "overdue": true,
    "suggested_minutes": 20,           // = course_quizzes.time_limit (เวลาแนะนำ ไม่บังคับ) หรือ null
    "score": null, "max": 40, "passed": null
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
  - `quiz.total` = จำนวน `questions` ของบท (`questionable_type = App\Models\Lesson`) · `answered` = จำนวน question_id ที่ user มีแถวใน `lesson_answer_questions` (distinct) · `correct` = ที่ `is_correct = true` (distinct) · `locked = ! read.done`
  - `assignments` = งานที่ `assignmentable_type = App\Models\Lesson` ของบทนั้น (ตอนนี้ไม่มีข้อมูล แต่ต้องรองรับ)
- **สถานะงาน** (ทั้งระดับบทและระดับรายวิชา): ไม่มีแถว `assignment_answers` = `not_submitted` · มีแถวและ (`status === 'graded'` หรือ `points !== null`) = `graded` · มีแถวนอกนั้น = `submitted` (รอครูตรวจ) — เงื่อนไข graded **ต้องตรงกับ `CourseScoreService`**
  - กรองงานแบบเดียวกับ `show()` เดิม: `status === 1` (เผยแพร่) และถ้ามี `target_groups` ต้องมี `group_id` ของสมาชิกอยู่ในนั้น
  - `max` = `points` ของงาน · `score` = `points` ของคำตอบ (null ถ้ายังไม่ตรวจ) · `due_at` = `due_date` · `overdue = due_at !== null && now() > due_at && state === 'not_submitted'`
- **ข้อสอบรายวิชา**: เฉพาะ `is_active` (ตาม `canStudentViewQuiz`) · เรียง `start_date` (null ก่อน) → `id`
  - ผลสอบ: แถว `course_quiz_results` ของ user ในชุดนั้น (`course_id` ตรง) — มีแถวเดียวต่อคนต่อชุด ถ้ามีมากกว่า 1 ใช้แถว `id` มากสุด
  - `state`: ไม่ `isQuizOpen` → `locked` + `lock_reason: "not_open_yet"` · เปิดแล้วแต่ `exam_eligibility.can_take_exam === false` → `locked` + `"not_eligible"` · มีผล `completed_at !== null` → `submitted` · มีผล `completed_at === null` → `in_progress` · นอกนั้น `open`
    — ลำดับเช็ค: submitted/in_progress มาก่อน locked (คนที่ส่งแล้วต้องเห็นว่าส่งแล้วเสมอ)
  - `opens_at` = `start_date` · `due_at` = `end_date` · `overdue = due_at !== null && now() > due_at && state ∈ {open, in_progress}`
  - `max` = คะแนนเต็มแบบเดียวกับ `CourseScoreService::getCourseStructure()` ข้อ 1 (≈ บรรทัด 26–42): query เดียว `SUM(COALESCE(points, 1))` ของ `questions` ที่ `questionable_type = 'App\Models\CourseQuiz'` group by `questionable_id` → ชุดที่ไม่มีคำถามใช้ `total_score ?? 0` — คัดลอก query นี้มาไว้ใน service ใหม่ (service เดิมไม่ได้เปิดค่ารายชุดออกมา และห้ามแก้) · **ห้ามใช้สูตร fallback `?: 10` ของ `show()` เดิม**
  - ข้อสังเกต: `getCourseStructure()` นับคะแนนเต็มของ**ทุก**ชุดรวม `is_active = false` ด้วย แต่รายการ `quizzes` กรองเฉพาะ active — ดังนั้นผลรวม `quizzes[].max` อาจน้อยกว่า `by_source.course_quiz[1]` ได้ ไม่ต้องแก้ใน shard นี้ แต่**ห้ามเขียนเทสต์ที่บังคับให้สองค่านี้เท่ากัน** · รายงานกลับว่าใน dev มีชุด inactive ที่มีคะแนนกี่ชุด (อ่านอย่างเดียว)
  - `score` = `score` ของผลถ้า `submitted` ไม่งั้น null · `passed` = เหมือน `show()` เดิม (เฉพาะ submitted; ไม่ตั้ง passing_score = true)
- **เวลา**: ทุก datetime ส่งออกเป็น ISO8601 โซน `Asia/Bangkok` (`->setTimezone('Asia/Bangkok')->toIso8601String()`) หรือ null
- **url**: path หน้าเว็บ (ไม่ใช่ API) รูปแบบตามตัวอย่าง: `/Learn/Courses/{courseId}/lessons/{lessonId}` · `/Learn/Courses/{courseId}/quizzes/{quizId}` · `/Learn/Courses/{courseId}/assignments/{assignmentId}` (ตรวจแล้ว: มีหน้า `ui/pages/Learn/Courses/[id]/assignments/[assignmentId].vue`) — งานระดับบทก็ใช้ path นี้
- **score**: เรียก `calculateGradeData($member)` 1 ครั้ง + `computeBreakdown($member)` 1 ครั้ง
  - `earned = total_earned_score` · `max = total_score` · `percentage = score_percentage` · `grade_name`
  - `by_source.lesson_quiz = [lessonQuestionEarned, lessonQuestionMax]` · `assignment = [courseAssignmentEarned + lessonAssignmentEarned, courseAssignmentMax + lessonAssignmentMax]` · `course_quiz = [courseQuizEarned, courseQuizMax]` · `external = [externalEarned, externalMax]` · `bonus = bonus`
  - `missing.quiz_ids = missingSources['quiz_ids']` · `missing.assignment_ids = course_assignment_ids ∪ lesson_assignment_ids`
- **progress.total** = Σ บท (1 ต่อบท สำหรับการอ่าน + 1 ถ้าบทมีคำถาม) + จำนวนงานทั้งหมด (บท + รายวิชา หลังกรอง) + จำนวนข้อสอบ (หลังกรอง)
  **progress.done** = บทที่ `read.done` + บทที่มีคำถามและ `answered === total` + งานที่ state ≠ `not_submitted` + ข้อสอบที่ `submitted`
- **exam_eligibility**: เรียก `AttendanceEligibilityService::canTakeExam($member)` 1 ครั้ง (ตรวจแล้ว คืน `['can_take_exam' => bool, 'eligibility_status' => 'eligible|at_risk|ineligible|unlocked', 'attendance_stats' => ['absence_rate' => float, ...], 'reasons' => [], 'unlock_options' => [], 'pending_override' => …]`) แล้ว map: `can_take_exam` ← `can_take_exam` · `status` ← `eligibility_status` · `absence_percent` ← `attendance_stats.absence_rate` · `unlock_options` ← `unlock_options` · `pending_override` ← `pending_override`
  - หมายเหตุ: `canTakeExam()` อาจเขียน audit log/อัปเดตสมาชิกเมื่อ override หมดอายุ — ยอมรับได้ (`CourseMemberController@index` ก็เรียกแบบนี้) ห้ามแก้ service
  - ข้อสอบ `locked` ด้วย `not_eligible` ใช้ค่า `can_take_exam` ตัวนี้ ตัวเดียวกับที่ `CourseQuizResultController@store` ใช้กัน

### วิธีเลือก `next_step` (ลำดับความสำคัญ — ตัวแรกที่เจอชนะ)
1. ข้อสอบ `in_progress` (ตัวแรกตามลำดับ) → type `course_quiz_continue` · title = ชื่อชุด · detail "ทำค้างอยู่ · กดส่งข้อสอบเมื่อทำเสร็จ" · url ข้อสอบ
2. ของ `overdue` (งานหรือข้อสอบ, `due_at` เก่าสุดก่อน) → type `overdue` · detail `"เลยกำหนดส่ง N วัน · ยังทำได้"` (N = จำนวนวันเต็ม ≥ 1) — ถ้าเป็นงานระดับบทของบทที่ยังไม่ `read.done` ให้ชี้ไปบทนั้นแทน (type `lesson_read`)
3. งาน/ข้อสอบ state เปิดได้ที่ `due_at` อยู่ในอีก ≤ 3 วัน (ใกล้สุดก่อน) → type `due_soon` · detail `"กำหนดส่งอีก N วัน"` (วันนี้ = "กำหนดส่งวันนี้")
4. บทแรกที่ยังไม่ครบ ไล่ตามลำดับขั้น: ยังไม่ `read.done` → `lesson_read` (detail "อ่านแล้ว X จาก Y หัวข้อ" ถ้ามี topic) · คำถามยังตอบไม่ครบ → `lesson_quiz` (detail "เหลืออีก X จาก Y ข้อ") · งานของบทยังไม่ส่ง → `lesson_assignment`
5. ข้อสอบ `open` ตัวแรกที่ยังไม่ทำ → `course_quiz`
6. นอกนั้น → `{ "type": "done", "title": "เรียนครบทุกอย่างแล้ว", "detail": null, "url": null, "due_at": null }`
- ข้อสอบ `locked` ไม่เป็น next_step ในข้อ 1–5
- `backlog_count` = จำนวนรายการ overdue ทั้งหมด (ข้อ 2)

## ประสิทธิภาพ (บังคับ)
- ห้าม query ใน loop ต่อบท/ต่องาน/ต่อชุด · ดึงทีละตาราง (`whereIn`) แล้ว keyBy แบบ `show()` เดิม
- เทสต์ต้องนับ query: รายวิชา 5 บท / 3 งาน / 3 ข้อสอบ ต้องได้ ≤ 40 query (`DB::enableQueryLog()`) และเพิ่มเป็น 10 บท / 6 งาน / 6 ข้อสอบ แล้ว query **ต้องไม่เพิ่มเกิน 5**

## เทสต์ `tests/Feature/MyLearningApiTest.php` (ต้องผ่านบน MySQL)
ใช้ `RefreshDatabase` หรือ `DatabaseTransactions` ตามแบบเทสต์อื่นในโฟลเดอร์ (ดู `CourseCompletionApiTest.php` เป็นแบบ) · ห้าม TRUNCATE · สร้างข้อมูลเอง ไม่พึ่งข้อมูล dev
1. **คนนอก** (ไม่มีแถวสมาชิก) → 403 `NOT_MEMBER`
2. **นักเรียน** เห็นของตัวเอง 200 · ส่ง `member_id` ของคนอื่น → 403 `FORBIDDEN`
3. **ครู/admin** ส่ง `member_id` → 200 ได้ข้อมูลของคนนั้น (`member_id` ตรง) · member จากรายวิชาอื่น → 404 `MEMBER_NOT_FOUND`
4. **คะแนนตรงกับเกรด**: สร้างคะแนนครบทุกแหล่ง (ท้ายบทถูก 2 ข้อ · งานรายวิชาตรวจแล้ว 1 ชิ้น · ข้อสอบส่งแล้ว 1 ชุด · โบนัส) → `score.earned === calculateGradeData()['total_earned_score']` และ `max` ตรง (assertEqualsWithDelta 0.001) และผลรวม `by_source` (earned ทุกตัว + bonus) = `earned`
5. **สถานะงาน**: ไม่ส่ง / ส่งแล้วยังไม่ตรวจ (`points = null`, status อื่น) / ตรวจแล้ว → `not_submitted` / `submitted` / `graded`
6. **สถานะข้อสอบ**: `start_date` อนาคต → `locked` + `not_open_yet` · มีผล `completed_at = null` → `in_progress` · มีผล completed → `submitted` + score · `end_date` อดีตยังไม่ทำ → `open` + `overdue: true` (ไม่มี closed)
7. **ข้อสอบส่งแล้วแต่วันเปิดอยู่อนาคต** → ยังเป็น `submitted` (ลำดับเช็ค)
8. **ท้ายบทล็อก**: บทที่ยังไม่อ่าน → `quiz.locked = true` · อ่านแล้ว (`LessonProgress` status completed) → false
9. **บทที่ยังไม่เผยแพร่** ไม่อยู่ใน `lessons` · ข้อสอบ `is_active = false` ไม่อยู่ใน `quizzes`
10. **next_step** ครบทุกกิ่ง: ทำค้าง (1) · overdue เลือกตัวเก่าสุด (2) · due_soon (3) · lesson_read → lesson_quiz (4) · course_quiz (5) · done (6) · ข้อสอบ locked ไม่ถูกเลือก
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
