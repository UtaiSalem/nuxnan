# สเปค P0-g — backend: "ทำข้อสอบแล้ว" ต้องหมายถึง "ส่งแล้ว" ไม่ใช่ "เคยกดเริ่ม"

> แผนแม่: `C:\wamp64\www\nuxnan\.agents\plans\student-learning-ux.md` (F19 · ข้อ 5.7 · ข้อ 6 แถว P0-g)
> ฐานโค้ด: `main` @ `4352d37e` · เลขบรรทัด ณ 2026-11-28 — ถ้าเลื่อนให้หาจากโค้ดที่ยกมา
> **ไม่อยู่ใน shard นี้:** หน้าเว็บ (`MyProgressDetails.vue` แสดง `in_progress` = P0-e) · สูตรความคืบหน้ารวมแบบใหม่ (= P1-a)

## ข้อห้ามประจำ
- ห้าม `git commit` · `git push` · `php artisan migrate` (ทุกรูปแบบ) · `npm run build` · แตะ `.env`
- ห้ามแตะไฟล์นอกรายการ · ห้ามแก้เทสต์เดิม (เพิ่มไฟล์เทสต์ใหม่เท่านั้น)
- รัน `./vendor/bin/pint` เฉพาะไฟล์ที่แก้ · รายงานกลับ: `git diff --stat` + ผลรันเกณฑ์แบบดิบ

## บริบท (วิเคราะห์จบแล้ว — ห้ามออกแบบใหม่)
- ข้อสอบรายวิชามี **แถวผลเดียวต่อคนต่อชุด** (`course_quiz_results`) · กดเริ่ม = สร้างแถว (`completed_at = null`) · กด "ส่ง" = ตั้ง `completed_at`
  · สอบแก้ = ล้าง `completed_at` แถวเดิม (`CourseQuizResultController@store` บรรทัด 73–90)
- API ความคืบหน้าตอนนี้ถือว่า **มีแถว = ทำแล้ว** และส่ง `created_at` (เวลาเริ่ม) เป็น `completed_at` — นักเรียนที่เพิ่งกดเริ่มจึงขึ้น "ทำแล้ว/ไม่ผ่าน"
- `course_quiz_results.completed_at` cast เป็น `datetime` อยู่แล้ว (`CourseQuizResult.php:36-37`)
- คะแนน (`score`) **ยังนับเหมือนเดิม** แม้ยังไม่ส่ง — `CourseScoreService` นับทุกแถว (F28) · shard นี้ไม่แตะคะแนน

โค้ดเดียวกันซ้ำ 2 ที่ ต้องแก้ทั้งคู่ให้ผลเหมือนกัน:
- `show()` — map ใน `$quizzes = $courseQuizzes->filter(...)->map(...)` ≈ บรรทัด 322–356 (route `GET /api/courses/{course}/members/{member}/progress`)
- `memberProgress()` — map เดียวกัน ≈ บรรทัด 1030–1051 (route `GET /api/courses/{course}/members/{member}/admin/progress`)

## ไฟล์ที่แก้ได้
1. `C:\wamp64\www\nuxnan\api\nuxnanravel\app\Http\Controllers\Api\Learn\Course\members\CourseMemberController.php` — เฉพาะ 2 map ข้างบน
2. สร้างใหม่: `C:\wamp64\www\nuxnan\api\nuxnanravel\tests\Feature\MemberQuizProgressSemanticsTest.php`

## การแก้ (ทั้ง 2 map)
หลังคำนวณ `$result` และ `$percentage` แล้ว ให้คิดสถานะแบบนี้ (แทน `$passed` เดิม):
```php
            $completed = $result !== null && $result->completed_at !== null;
            $inProgress = $result !== null && $result->completed_at === null;
            $passed = $completed
                ? ($quiz->passing_score ? round($percentage, 2) >= $quiz->passing_score : true)
                : null;
```
แล้วคีย์ใน array ที่คืน:
| คีย์ | ค่าใหม่ |
|---|---|
| `completed` | `$completed` |
| `in_progress` | `$inProgress` **(คีย์ใหม่)** |
| `completed_at` | `$completed ? $result->completed_at : null` (เลิกใช้ `created_at`) |
| `passed` | `$passed` (ยังไม่ส่ง = `null`) |
| `progress_percentage` | `$completed ? ($passed ? 100 : 50) : ($inProgress ? 50 : 0)` |
| `status_label` | `$completed ? ($passed ? 'ผ่าน' : 'ไม่ผ่าน') : ($inProgress ? 'ทำค้าง' : 'ยังไม่ทำ')` |
| `score` · `max_score` · `attempt_count` · `id` · `title` | คงเดิม |

- ใน `show()` ให้ลบตัวแปร `$statusLabel` เดิมที่ไม่ได้ใช้แล้ว
- ความคืบหน้ารวม (`$completedItems` ≈ บรรทัด 364–369) **คงสูตรเดิม** (`where('passed', true)`) — ผลคือข้อสอบที่ทำค้างไม่ถูกนับว่าเสร็จ ซึ่งถูกต้อง
- ห้ามแตะส่วน `lessonQuizList` (แบบทดสอบท้ายบท) ใน `memberProgress()`

## เทสต์ใหม่ `MemberQuizProgressSemanticsTest` (`use RefreshDatabase;`)
ตั้งข้อมูล: teacher/course/quiz แบบ `ExamRetakePhase2Test.php:29-40` · student เป็นสมาชิกแบบ `LessonQuizReadGateTest.php:52-56`
(`'course_member_status' => 1` · `'role' => 1` · **ห้ามใส่ `'role' => 'student'`** — คอลัมน์เป็น `tinyint` เทสต์จะพังบน MySQL)
· สร้าง `CourseQuizResult::create([... 'score' => 5, 'started_at' => now()->subHours(2), 'completed_at' => null, 'status' => 0])`
แล้วตั้ง `created_at` ให้ต่างจาก `completed_at` ที่จะใช้ (เช่น `now()->subDays(3)`)

1. `test_started_but_not_submitted_is_in_progress` — นักเรียน GET `/api/courses/{course}/members/{member}/progress`
   → ข้อสอบนี้: `completed === false` · `in_progress === true` · `status_label === 'ทำค้าง'` · `completed_at === null` · `passed === null` · `score == 5`
2. `test_submitted_uses_real_completed_at` — ตั้ง `completed_at = now()->subHour()` → `completed === true` · `in_progress === false`
   · `Carbon::parse(json completed_at)->equalTo($result->completed_at)` และ **ไม่เท่า** `created_at` (ห้ามเทียบสตริง)
3. `test_not_started` — ไม่มีแถวผล → `completed === false` · `in_progress === false` · `status_label === 'ยังไม่ทำ'`
4. ~~`test_admin_progress_endpoint_matches`~~ — **ตัดออก (2026-11-28)**: endpoint `.../admin/progress` ตอบ 500 ทุกครั้งตั้งแต่ commit แรก
   เพราะ route `{member}` ไม่ตรงกับพารามิเตอร์ `$course_member` และไม่มีหน้าเว็บไหนเรียก (แผน F35) · map ใน `memberProgress()` ยังแก้ให้ตรงกับ `show()` ตามข้อ "การแก้"

## เกณฑ์ผ่าน (Claude รันเอง)
```bash
cd C:/wamp64/www/nuxnan/api/nuxnanravel
git diff --stat -- app/Http/Controllers/Api/Learn/Course/members/CourseMemberController.php
grep -c "'in_progress' =>" app/Http/Controllers/Api/Learn/Course/members/CourseMemberController.php    # = 2
grep -c "\$result->created_at" app/Http/Controllers/Api/Learn/Course/members/CourseMemberController.php  # = 0
./vendor/bin/pint --test app/Http/Controllers/Api/Learn/Course/members/CourseMemberController.php tests/Feature/MemberQuizProgressSemanticsTest.php
php artisan test:db:rebuild --force --no-interaction
php artisan test -c phpunit.mysql.xml --filter=MemberQuizProgressSemanticsTest   # 3/3 (เคส 4 ตัดออก — ดูข้างบน)
php artisan test -c phpunit.mysql.xml --filter="CourseMemberRemovalTest|CourseScoreServiceTest"
```
