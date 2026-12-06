# สเปค P0-h — backend: วันที่ข้อสอบเลื่อนเร็วขึ้น 7 ชม. ทุกครั้งที่ครูกดบันทึกหน้าแก้ไข

> แผนแม่: `C:\wamp64\www\nuxnan\.agents\plans\student-learning-ux.md` (F25 · ข้อ 6 แถว P0-h)
> ฐานโค้ด: `main` @ `4352d37e` · เลขบรรทัด ณ 2026-11-28 — ถ้าเลื่อนให้หาจากโค้ดที่ยกมา
> **ต้องเสร็จก่อน P0-i และ P2-a** (ทั้งสองตัดสินจากวันที่ข้อสอบ)

## ข้อห้ามประจำ
- ห้าม `git commit` · `git push` · `php artisan migrate` (ทุกรูปแบบ) · `npm run build` · แตะ `.env`
- ห้ามแตะไฟล์นอกรายการ · ห้ามแก้เทสต์เดิม (เพิ่มไฟล์เทสต์ใหม่เท่านั้น)
- รัน `./vendor/bin/pint` เฉพาะไฟล์ที่แก้
- รายงานกลับ: `git diff --stat` + ผลรันเกณฑ์แบบดิบ

## บริบท (วิเคราะห์จบแล้ว — ห้ามออกแบบใหม่)
- หน้าเว็บส่งวันที่เป็น ISO แบบ UTC เสมอ (`form.start_date.toISOString()` → `"2026-07-05T02:28:00.000Z"`)
- `CourseQuizController@store` (บรรทัด 95–96) แปลงเป็นเวลาไทยก่อนบันทึก
- `CourseQuizController@update` (บรรทัด 287–288) **ไม่แปลง** → Eloquent บันทึกเวลา UTC ลงคอลัมน์ DATETIME ที่ไม่มีโซน → อ่านกลับเป็นเวลาไทยจึงเร็วไป 7 ชม.
- หน้าแก้ไข (`ui/pages/Learn/Courses/[id]/quizzes/[quizId]/edit.vue:113-114,188-189`) อ่านสตริงเดิมกลับเป็นเวลาเครื่อง แล้วส่งไปใหม่ทุกครั้งที่กดบันทึกแม้ครูไม่ได้แตะช่องวันที่ → บันทึกซ้ำ = เลื่อนซ้ำ
- `CourseQuizResource` ส่ง `start_date`/`end_date` เป็นสตริงดิบ (โมเดลไม่ cast) — ไม่ต้องแก้
- `CourseAssignmentController` แปลงครบทั้ง store/update แล้ว (บรรทัด 141, 210) — เป็นต้นแบบ
- ข้อมูลเก่าที่เพี้ยนไปแล้ว **ไม่ต้องแก้** (แยกไม่ออกว่าชุดไหนโดนกี่ครั้ง ครูแก้วันเองได้)

## ไฟล์ที่แก้ได้
1. `C:\wamp64\www\nuxnan\api\nuxnanravel\app\Http\Controllers\Api\Learn\Course\quizzes\CourseQuizController.php` — **เฉพาะ 2 บรรทัดใน `update()`**
2. สร้างใหม่: `C:\wamp64\www\nuxnan\api\nuxnanravel\tests\Feature\QuizDateTimezoneTest.php`

## การแก้

### 1) `update()` บรรทัด 287–288
ปัจจุบัน:
```php
        $validated['start_date'] = $validated['start_date'] ? Carbon::parse($validated['start_date']) : null;
        $validated['end_date'] = $validated['end_date'] ? Carbon::parse($validated['end_date']) : null;
```
ต้องเป็น (เหมือนบรรทัด 95–96 ของ `store()` ทุกตัวอักษร):
```php
        $validated['start_date'] = $validated['start_date'] ? Carbon::parse($validated['start_date'])->setTimezone('Asia/Bangkok') : null;
        $validated['end_date'] = $validated['end_date'] ? Carbon::parse($validated['end_date'])->setTimezone('Asia/Bangkok') : null;
```
diff ของไฟล์นี้ต้องเป็น **+2 −2 เท่านั้น** ถ้ามีบรรทัด `-` อื่น = ไม่ผ่าน

### 2) เทสต์ใหม่ `QuizDateTimezoneTest`
- `use RefreshDatabase;` · ตั้งข้อมูลแบบ `tests/Feature/ExamRetakePhase2Test.php` บรรทัด 29–40
  (`$teacher = User::factory()->create()` · `Course::factory()->create(['user_id' => $teacher->id])` · `CourseQuiz::factory()->create(['course_id' => $course->id])`)
- payload พื้นฐานของ PUT `/api/courses/{course}/quizzes/{quiz}` (ดู validate บรรทัด 272–282):
  `title` · `time_limit` 20 · `passing_score` 50 · `is_active` true · `shuffle_questions` false · `start_date` · `end_date`
- เคส 1 `test_update_stores_bangkok_wall_time` — ส่ง `start_date = '2026-07-05T02:28:00.000Z'`, `end_date = '2026-07-06T09:00:00.000Z'`
  → 200 · `$quiz->fresh()->getRawOriginal('start_date') === '2026-07-05 09:28:00'` · `end_date === '2026-07-06 16:00:00'`
- เคส 2 `test_saving_twice_does_not_shift_dates` — PUT ครั้งแรก แล้ว PUT ครั้งที่ 2 ด้วยค่าที่**จำลองหน้าแก้ไข**: อ่านสตริงที่เก็บไว้เป็นเวลาไทย แล้วแปลงเป็น ISO UTC
  (`Carbon::parse($raw, 'Asia/Bangkok')->utc()->format('Y-m-d\TH:i:s.v\Z')`) → ค่าในฐานหลังครั้งที่ 2 เท่ากับหลังครั้งที่ 1
  (ส่งสตริง ISO เดิมซ้ำเฉย ๆ จับบั๊กไม่ได้ — ตรวจแล้ว 2026-11-28 ว่าเคสแบบนั้นผ่านแม้ไม่มีการแก้)
- เคส 3 `test_store_and_update_agree` — POST `/api/courses/{course}/quizzes` ด้วยวันที่ ISO ชุดเดียวกัน (field บังคับดู validate บรรทัด 79–89)
  แล้ว PUT ด้วยค่าเดิม → `start_date`/`end_date` ในฐานไม่เปลี่ยน
- ทุกเคส `actingAs($teacher, 'api')`

## เกณฑ์ผ่าน (Claude รันเอง)
```bash
cd C:/wamp64/www/nuxnan/api/nuxnanravel
git diff --stat -- app/Http/Controllers/Api/Learn/Course/quizzes/CourseQuizController.php   # 2 insertions(+), 2 deletions(-)
grep -c "setTimezone('Asia/Bangkok')" app/Http/Controllers/Api/Learn/Course/quizzes/CourseQuizController.php   # = 4
./vendor/bin/pint --test app/Http/Controllers/Api/Learn/Course/quizzes/CourseQuizController.php tests/Feature/QuizDateTimezoneTest.php
php artisan test:db:rebuild --force --no-interaction      # รัน background · ห้าม pipe ผ่าน tail
php artisan test -c phpunit.mysql.xml --filter=QuizDateTimezoneTest   # 3/3
php artisan test -c phpunit.mysql.xml --filter=QuizDuplicationTest    # เทสต์เดิมที่ใกล้กันยังผ่าน
```
