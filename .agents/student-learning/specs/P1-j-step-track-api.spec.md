# P1-j — แถบลำดับขั้น: ข้อมูลฝั่ง backend (คะแนน/สถานะรายบท ใน my-learning)

แผน: `.agents/plans/student-learning-ux.md` ข้อ 5.1.1 + แถว P1-j (อยู่ใน PR #76 ที่ยังไม่ merge — branch `docs/learning-timeline-plan`) · หน้าจอแถบ = P1-k (ไม่อยู่ใน shard นี้)

## ขอบเขต
- backend อย่างเดียว ใต้ `C:\wamp64\www\nuxnan\api\nuxnanravel\`
- แก้ได้ 3 ไฟล์:
  1. `app/Services/CourseScoreService.php` — เพิ่ม method ใหม่ (ห้ามแก้ method เดิม)
  2. `app/Services/MyLearningService.php`
  3. `tests/Feature/MyLearningApiTest.php` — เพิ่มเทสต์ (ห้ามลบ/แก้เทสต์เดิม ยกเว้นเพิ่ม assertion)
- ห้ามแตะ `ui/`, migration, route, controller, model
- `quizzes[].url` มีอยู่แล้ว · `assignments[]` ระดับรายวิชามีอยู่แล้ว — **ห้ามเปลี่ยนชื่อ state** (`not_submitted|submitted|graded` — frontend ใช้อยู่ · `submitted` = ที่แผนเรียกว่า "รอตรวจ")

## 1. `CourseScoreService::lessonScores(CourseMember $member): array`
คืน `[lesson_id => ['earned' => float, 'max' => float]]` ของ**ทุกบท**ใน `getCourseStructure($courseId)['lessonIds']` (บทที่ไม่มีอะไรเลยได้ `0.0/0.0`) ด้วยกติกาเดียวกับ `computeBreakdown` ทุกอย่าง:
- **คำถามท้ายบท:** จัดกลุ่มด้วย `questions.questionable_id` (บทที่คำถามอยู่**ตอนนี้**) ของคำถาม `questionable_type = App\Models\Lesson` · max = `SUM(COALESCE(points,1))` ต่อบท · earned = คำตอบ `lesson_answer_questions` ของ user นี้ที่ `is_correct = true` join `questions` → `COALESCE(questions.points,1)` · **`unique('question_id')` ก่อนรวม** (คำถามที่ย้ายบทมีคำตอบใต้หลาย lesson ได้) · **ห้ามจัดกลุ่มด้วย `lesson_answer_questions.lesson_id`**
- **งานของบท:** `assignments` ที่ `assignmentable_type = App\Models\Lesson` (ทุก status ทุกกลุ่ม — เหมือน `getCourseStructure`) · max = `SUM(points)` ต่อบท · earned = `assignment_answers` ของ user นี้ที่ `status = 'graded' OR points IS NOT NULL` → `SUM(points)` จัดกลุ่มตาม assignment แล้วตามบท
- query คงที่: **เพิ่มไม่เกิน 4 ครั้งหลังโหลด `getCourseStructure()`** (structure ใช้ cache ในตัว service อยู่แล้ว) · ไม่วนต่อบท
- คุณสมบัติที่ต้องจริงเสมอ: `Σ earned = lessonQuestionEarned + lessonAssignmentEarned` และ `Σ max = lessonQuestionMax + lessonAssignmentMax` ของ `computeBreakdown($member)` (เทียบทศนิยม 0.001)

## 2. `MyLearningService::build()` — สิ่งที่เพิ่ม/แก้
### 2.1 `lessons[]` เพิ่ม 3 คีย์ (คีย์เดิมห้ามเปลี่ยน)
- `earned` (float) · `max` (float) = จาก `lessonScores()[$row->id]` (ไม่มี → 0.0/0.0) · `max = 0` คือ "บทไม่มีคะแนน"
- `state`:
  - `done` = `read.done` **และ** (`quiz.total === 0` หรือ `quiz.answered === quiz.total`) **และ** งานของบทใน `assignments` ของบทนั้นไม่มีตัวไหน `state === 'not_submitted'`
  - `in_progress` = ไม่ done แต่มีอย่างใดอย่างหนึ่ง: `read.done` · `read.topics_done > 0` · `quiz.answered > 0` · งานของบทที่ `state !== 'not_submitted'`
  - `not_started` = นอกนั้น
- `url` มีอยู่แล้ว

### 2.2 คะแนนของงาน (ทั้ง `assignments[]` ระดับรายวิชา และ `lessons[].assignments[]`)
- `score` ปัจจุบันเอาจากคำตอบล่าสุดแถวเดียว → เปลี่ยนเป็น **ผลรวม `points` ของคำตอบทุกแถวของ user นี้ใน assignment นั้นที่ `status = 'graded' OR points IS NOT NULL`** (กติกาเดียวกับ `CourseScoreService`) · ถ้าไม่มีแถวที่เข้าเงื่อนไข → `null`
- `state` คงตรรกะเดิม (`not_submitted` / `submitted` / `graded`) แต่ `graded` = มีอย่างน้อย 1 แถวที่เข้าเงื่อนไขข้างบน · `submitted` = มีคำตอบแต่ไม่มีแถวที่เข้าเงื่อนไข
- ใช้ข้อมูลจาก query `assignment_answers` ที่มีอยู่แล้ว (เปลี่ยนจาก `keyBy` เป็น `groupBy('assignment_id')`) ห้ามเพิ่ม query ต่อแถว

### 2.3 `score.unlisted_earned` (ใหม่)
- = `score.earned − Σ lessons[].earned − Σ quizzes[].counted_score − Σ assignments[].score(ระดับรายวิชา, null=0) − by_source.external[0] − by_source.bonus` ปัดทศนิยม 2 ตำแหน่ง
- คือคะแนนที่**ไม่ได้อยู่ในแถวไหนที่ส่งออกไป** — บทฉบับร่าง · ข้อสอบที่ปิดใช้ · งานระดับรายวิชาที่ซ่อน/นอกกลุ่ม · **ส่วนงานของบทที่ซ่อน/นอกกลุ่มในบทที่เผยแพร่ ถูกนับใน `lessons[].earned` ของบทนั้นแล้ว (ตาม `lessonScores`) จึงไม่อยู่ในส่วนนี้** — frontend ใช้ให้แถบสรุปบวกได้ตรง `score.earned`
- ห้ามคำนวณเกรด/ผลรวมใหม่ในสูตรอื่น — ใช้ `score.earned` ตัวเดิม

## 3. เทสต์ใหม่ใน `MyLearningApiTest.php` (ใช้ helper ที่มี · บทที่ทำท้ายบท/งานต้อง `read()` ก่อนตามกติกา #53)
0. ทุกเทสต์รันบน **MySQL** (`DatabaseTransactions` ไม่สร้างตาราง — sqlite `:memory:` ใช้กับไฟล์นี้ไม่ได้)
1. `test_lesson_scores_sum_to_grade_with_unlisted_remainder` — ใช้ชุดข้อมูลแบบ `test_score_matches_grade_with_all_sources_and_hidden_content` (มีบทร่างที่**มีคำตอบถูก**ด้วย) แล้วยืนยัน: `Σ lessons.earned + Σ quizzes.counted_score + Σ assignments.score + external + bonus + unlisted_earned == score.earned` (delta 0.001) · `unlisted_earned > 0` · และกรณีไม่มีเนื้อหาซ่อน `unlisted_earned == 0` · และกรณีบทเผยแพร่มีงานของบทที่ `status = 0` ตรวจแล้วได้ 7 → `lessons[].earned` รวม 7 นั้น และ `unlisted_earned == 0`
2. `test_moved_question_counts_once_under_current_lesson` — คำถามสร้างในบท A ตอบถูกโดยมีแถวคำตอบ `lesson_id = A` แล้วย้าย `questionable_id` ไปบท B และมีแถวคำตอบซ้ำ `lesson_id = B` → บท B `earned = points` ครั้งเดียว · บท A `earned = 0` `max = 0`
3. `test_lesson_state_and_max_zero` — บทไม่มีคำถาม/งาน อ่านจบ → `state = done`, `max = 0`, `earned = 0` · บทอ่านหัวข้อไปบางส่วน → `in_progress` · บทอ่านจบแต่ท้ายบทยังตอบไม่ครบ → `in_progress` · บทไม่แตะเลย → `not_started` · บทอ่านจบ+ตอบครบ (ผิดบางข้อ) + งานของบทส่งแล้วยังไม่ตรวจ → `done` และ `earned` ไม่รวมงานที่ยังไม่ตรวจ
4. `test_assignment_pending_grade_has_no_score_and_multi_answers_sum` — ส่งแล้วยังไม่ตรวจ → `state = submitted`, `score = null` · ตรวจแล้ว → `graded` · มี 2 แถวที่มี points → `score` = ผลรวม และเท่ากับ `by_source.assignment[0]`
5. `test_lesson_scores_service_matches_breakdown` — เรียก `CourseScoreService::lessonScores()` ตรง ๆ แล้วเทียบผลรวมกับ `computeBreakdown()` (earned และ max) · นับ query: เรียก `getCourseStructure()` ก่อน แล้ว `lessonScores()` ต้องใช้ ≤ 4 query
- เทสต์เดิม `test_query_count_is_bounded_and_does_not_grow_per_item` ต้องยังผ่าน (เพดานเดิม 45 / +5)

## ห้าม
- ห้ามเปลี่ยนรูป JSON เดิม (เพิ่มคีย์ได้อย่างเดียว ยกเว้นค่า `score` ของงานตามข้อ 2.2)
- ห้ามรัน `migrate`, `migrate:fresh`, `test:db:rebuild` · ห้าม commit/push
- รัน `./vendor/bin/pint` เฉพาะ 3 ไฟล์ที่แก้

## เกณฑ์ผ่าน (รันจาก `C:\wamp64\www\nuxnan\api\nuxnanravel`)
```bash
git diff --stat                                                       # 3 ไฟล์เท่านั้น
grep -n "public function lessonScores" app/Services/CourseScoreService.php
grep -n "unlisted_earned\|'state' =>.*done\|lessonScores" app/Services/MyLearningService.php
grep -n "lesson_answer_questions.lesson_id" app/Services/CourseScoreService.php   # ว่าง
php artisan test -c phpunit.mysql.xml --filter=MyLearningApiTest      # ผ่านทั้งหมด (MySQL จริง)
./vendor/bin/pint --test app/Services/CourseScoreService.php app/Services/MyLearningService.php tests/Feature/MyLearningApiTest.php
```
