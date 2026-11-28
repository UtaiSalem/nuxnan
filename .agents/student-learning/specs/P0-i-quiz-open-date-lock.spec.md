# สเปค P0-i — backend: ล็อกข้อสอบรายวิชาจนถึงวันเปิด (D4.1)

> แผนแม่: `C:\wamp64\www\nuxnan\.agents\plans\student-learning-ux.md` (D4.1 · F24 · F29 · ข้อ 6 แถว P0-i)
> ฐานโค้ด: `main` @ `4352d37e` · เลขบรรทัด ณ 2026-11-28 — ถ้าเลื่อนให้หาจากโค้ดที่ยกมา
> **ต้องทำหลัง P0-h** (ถ้าวันที่ยังเพี้ยน 7 ชม. คำถามจะหลุดก่อนเวลา)
> **ไม่อยู่ใน shard นี้:** หน้าเว็บทุกไฟล์ (การ์ด = P0-a · หน้ารายละเอียด = P0-c · หน้าสอบ = P0-b2) · วันสิ้นสุด/กำหนดส่ง (D4: ไม่บังคับ — ห้ามเพิ่มการเช็ค `end_date` ใด ๆ)

## ข้อห้ามประจำ
- ห้าม `git commit` · `git push` · `php artisan migrate` (ทุกรูปแบบ) · `npm run build` · แตะ `.env`
- ห้ามแตะไฟล์นอกรายการ · ห้ามแก้เทสต์เดิม (เพิ่มไฟล์เทสต์ใหม่เท่านั้น)
- ห้ามแก้ `AttendanceEligibilityService` และตรรกะสิทธิ์สอบ (มส) เดิม
- รัน `./vendor/bin/pint` เฉพาะไฟล์ที่แก้ · รายงานกลับ: `git diff --stat` + ผลรันเกณฑ์แบบดิบ

## บริบท (วิเคราะห์จบแล้ว — ห้ามออกแบบใหม่)
กติกาที่เจ้าของเคาะ (D4.1): **ก่อน `start_date` นักเรียนเห็นการ์ดและเวลาเปิด แต่เริ่มทำ ดูคำถาม และตอบไม่ได้ · ผู้ดูแลรายวิชาทำได้เสมอ · ไม่ตั้งวันเปิด = เปิดทันที**

สภาพปัจจุบัน:
- `ContentVisibilityService::canStudentViewQuiz()` เช็คแค่ `is_active` · ไม่มีที่ไหนดู `start_date`
- `course_quizzes.start_date` เป็นสตริง DATETIME เวลาไทย (โมเดลไม่ cast) · `Carbon::parse()` ใช้โซนแอป Asia/Bangkok อยู่แล้ว
- **คำถาม+ตัวเลือกส่งมากับ `CourseQuizController@show`** และมีทางตัดคำถามอยู่แล้วสำหรับคนไม่มีสิทธิ์สอบ (บล็อก `// If student is not eligible and hasn't unlocked it, do not return questions in the resource` ≈ บรรทัด 181–193) → ใช้ทางเดียวกัน
- จุดที่นักเรียนเขียนข้อมูลได้: `CourseQuizResultController@store` (เริ่มทำ) · `@update` (heartbeat/ส่ง) · `UserAnswerQuestionController@store/@update` — สองตัวหลังผ่าน `guardQuizAnswer()` ก่อนเสมอ และ `updateCourseQuizResult()` ใช้ `firstOrCreate` สร้างแถวผลได้เอง จึงต้องกันที่ `guardQuizAnswer()` ด้วย
- `CourseQuizQuestionController` มีแต่ store/update/destroy ของครู — ไม่ต้องแตะ
- รูปแบบ error ที่ใช้ในเรพ: `LessonQuestionController.php:39-45` (`success` + `code` + `message`)

## ไฟล์ที่แก้ได้
1. `C:\wamp64\www\nuxnan\api\nuxnanravel\app\Services\ContentVisibilityService.php`
2. `C:\wamp64\www\nuxnan\api\nuxnanravel\app\Http\Controllers\Api\Learn\Course\quizzes\CourseQuizController.php` — เฉพาะ `show()`
3. `C:\wamp64\www\nuxnan\api\nuxnanravel\app\Http\Controllers\Api\Learn\Course\quizzes\CourseQuizResultController.php` — เฉพาะ `store()` และ `update()`
4. `C:\wamp64\www\nuxnan\api\nuxnanravel\app\Http\Controllers\Api\Learn\Course\questions\UserAnswerQuestionController.php` — เฉพาะ `guardQuizAnswer()`
5. `C:\wamp64\www\nuxnan\api\nuxnanravel\app\Http\Resources\Learn\Course\quizzes\CourseQuizResource.php`
6. สร้างใหม่: `C:\wamp64\www\nuxnan\api\nuxnanravel\tests\Feature\QuizOpenDateLockTest.php`

## การแก้

### 1) `ContentVisibilityService` — เพิ่ม 2 เมธอด (ห้ามแก้เมธอดเดิม)
เพิ่ม `use Carbon\Carbon;` และ `use Illuminate\Http\JsonResponse;` แล้วเพิ่มต่อท้ายคลาส:
```php
    /**
     * ข้อสอบเปิดให้ทำแล้วหรือยัง (D4.1) — ไม่ตั้งวันเปิด = เปิดทันที
     * ผู้ดูแลรายวิชาข้ามได้เสมอ: ให้ผู้เรียกเช็ค isAdmin เอง
     */
    public function isQuizOpen(CourseQuiz $quiz): bool
    {
        if (! $quiz->start_date) {
            return true;
        }

        return now()->greaterThanOrEqualTo(Carbon::parse($quiz->start_date));
    }

    /** คำตอบ 403 รูปแบบเดียวกันทุก endpoint เมื่อยังไม่ถึงวันเปิด */
    public function quizNotOpenResponse(CourseQuiz $quiz): JsonResponse
    {
        return response()->json([
            'success' => false,
            'status' => false,
            'code' => 'QUIZ_NOT_OPEN',
            'message' => 'ข้อสอบนี้ยังไม่ถึงเวลาเปิดให้ทำ',
            'opens_at' => $quiz->start_date,
        ], 403);
    }
```

### 2) `CourseQuizController@show`
- หลังบล็อก eligibility (หลัง `$canTakeExam = ...` ≈ บรรทัด 159–161) เพิ่ม:
  ```php
        // D4.1: ก่อนวันเปิด นักเรียนเห็นข้อมูลชุด แต่ไม่ได้คำถาม
        $isOpen = $this->visibility->isQuizOpen($quiz);
  ```
- บล็อกตัดคำถาม (≈ 181–193) เปลี่ยนเงื่อนไขจาก `if (! $canTakeExam && ! $isCourseAdmin)` เป็น
  `if (! $isCourseAdmin && (! $canTakeExam || ! $isOpen))` และข้อความเหตุผลเป็น:
  ```php
            $questionsHiddenReason = ! $isOpen
                ? 'ข้อสอบนี้ยังไม่ถึงเวลาเปิดให้ทำ'
                : (! empty($eligibilityInfo['reasons'])
                    ? implode(', ', $eligibilityInfo['reasons'])
                    : 'คุณยังไม่มีสิทธิ์ทำข้อสอบนี้');
  ```
  (ส่วน `$quizArray = $quizResource->toArray(request()); unset($quizArray['questions']); $quizResource = $quizArray;` คงเดิม)
- ใน `response()->json([...])` ท้ายเมธอด เพิ่มสองคีย์ต่อจาก `'canTakeExam' => $canTakeExam,`:
  ```php
            'is_open' => $isOpen,
            'opens_at' => $quiz->start_date,
  ```
- **ห้ามเปลี่ยนความหมายของ `canTakeExam`** (ยังเป็นเรื่องสิทธิ์สอบอย่างเดียว — หน้าสอบใช้ค่านี้โชว์ "ไม่มีสิทธิ์เข้าสอบ")
- ผู้ดูแลรายวิชาได้ `is_open` ด้วย แต่ไม่ถูกตัดคำถาม

### 3) `CourseQuizResultController`
- `store()` — ในบล็อก `if (! $isCourseAdmin) {` ต่อจาก `$this->visibility->assertVisibleOrFail($quiz, $user, 403);` (≈ บรรทัด 51) **ก่อน**เช็คสิทธิ์สอบ:
  ```php
            if (! $this->visibility->isQuizOpen($quiz)) {
                return $this->visibility->quizNotOpenResponse($quiz);
            }
  ```
- `update()` — ต่อจาก `$this->visibility->assertVisibleOrFail($quiz, $user, 403);` (≈ บรรทัด 121) ใส่บล็อกเดียวกัน (อยู่ใน `if (! $isCourseAdmin)` เดิม)

### 4) `UserAnswerQuestionController::guardQuizAnswer()`
ต่อจากบล็อก `NOT_COURSE_MEMBER` (≈ บรรทัด 268–274) ก่อน `return null;`:
```php
        if (! $course->isAdmin(auth()->user()) && ! $this->visibility->isQuizOpen($quiz)) {
            return $this->visibility->quizNotOpenResponse($quiz);
        }
```

### 5) `CourseQuizResource`
- เพิ่ม `use App\Services\ContentVisibilityService;`
- ใน `$data` ต่อจาก `'end_date' => $this->end_date,` เพิ่ม:
  `'is_open' => app(ContentVisibilityService::class)->isQuizOpen($this->resource),`
  (ให้การ์ดในหน้ารวมใช้เวลาเซิร์ฟเวอร์ ไม่ต้องพึ่งนาฬิกาเครื่องนักเรียน)

### 6) เทสต์ใหม่ `QuizOpenDateLockTest` (`use RefreshDatabase;`)
ตั้งข้อมูล:
- teacher = เจ้าของรายวิชา · student = `CourseMember::create(['course_id' => ..., 'user_id' => ..., 'course_member_status' => 1, 'role' => 1])` แบบ `LessonQuizReadGateTest.php:44-56`
  (**ห้ามใส่ `'role' => 'student'`** — `course_members.role` เป็น `tinyint` จะพังบน MySQL · `eligibility_status` ค่าเริ่มต้นเป็น `'eligible'` อยู่แล้ว)
- quiz: `CourseQuiz::factory()->create(['course_id' => ..., 'is_active' => 1, 'start_date' => now()->addDays(2)->format('Y-m-d H:i:s')])`
- คำถาม 1 ข้อ + ตัวเลือก 2 ตัว (1 ถูก) แบบ `QuizDuplicationTest.php:36-50` (`questionable_type = 'App\Models\CourseQuiz'`)
- ถ้าเริ่มทำแล้วได้ 403 ที่ **ไม่ใช่** `QUIZ_NOT_OPEN` ให้ตั้งข้อมูลนักเรียนให้มีสิทธิ์สอบ (เช่น `eligibility_status => 'eligible'`) — ห้ามแก้ service สิทธิ์สอบ

เคส:
1. นักเรียน `GET /api/courses/{course}/quizzes/{quiz}` ก่อนวันเปิด → 200 · `is_open === false` · `opens_at` = ค่า `start_date` · ไม่มีคีย์ `quiz.questions` · `questions_hidden_reason === 'ข้อสอบนี้ยังไม่ถึงเวลาเปิดให้ทำ'`
2. นักเรียน `POST /api/courses/{course}/quizzes/{quiz}/results` → 403 · `code === 'QUIZ_NOT_OPEN'` · `CourseQuizResult::count() === 0`
3. นักเรียน `POST /api/quizs/{quiz}/questions/{question}/answers` (`answer_id` = ตัวเลือกถูก) → 403 `QUIZ_NOT_OPEN` · `UserAnswerQuestion::count() === 0` · `CourseQuizResult::count() === 0`
4. ครู `GET` show → มี `quiz.questions` 1 ข้อ · `is_open === false` · ครู `POST .../results` → 201
5. `$this->travelTo(Carbon::parse($quiz->start_date)->addMinute())` → นักเรียน `POST .../results` → 201 · show มีคำถาม · `is_open === true`
6. ข้อสอบที่ `start_date = null` → นักเรียนเริ่มทำได้ (201)
7. นักเรียน `GET /api/courses/{course}/quizzes` (หน้ารวม) ก่อนวันเปิด → `quizzes.0.is_open === false` และ**ไม่มี** `quizzes.0.questions`
   (`CourseQuizController@index` คืน `['quizzes' => CourseQuizResource::collection(...)]` · คำถามส่งเฉพาะ route `*.show`)

## เกณฑ์ผ่าน (Claude รันเอง)
```bash
cd C:/wamp64/www/nuxnan/api/nuxnanravel
git diff --stat                                                         # 5 ไฟล์ในรายการ + เทสต์ใหม่ · deletion น้อยมาก (เฉพาะบรรทัดเงื่อนไข/ข้อความที่เปลี่ยน)
grep -c "QUIZ_NOT_OPEN" app/Services/ContentVisibilityService.php      # = 1
grep -c "isQuizOpen" app/Http/Controllers/Api/Learn/Course/quizzes/CourseQuizResultController.php   # = 2
grep -c "isQuizOpen" app/Http/Controllers/Api/Learn/Course/questions/UserAnswerQuestionController.php  # = 1
grep -c "isQuizOpen" app/Http/Controllers/Api/Learn/Course/quizzes/CourseQuizController.php        # = 1
grep -c "end_date" app/Services/ContentVisibilityService.php            # = 0 (ห้ามบังคับวันสิ้นสุด)
./vendor/bin/pint --test <ไฟล์ที่แก้ทั้งหมด>
php artisan test:db:rebuild --force --no-interaction
php artisan test -c phpunit.mysql.xml --filter=QuizOpenDateLockTest     # 7/7
php artisan test -c phpunit.mysql.xml --filter="ExamRetakePhase2Test|QuizDuplicationTest|CourseScoreServiceTest|QuizDateTimezoneTest"
```
ตรวจข้อมูลจริง: `course_quizzes` ที่ `is_active = 1` และ `start_date > now()` ต้องเป็น 0 ชุด (ณ 2026-11-28 = 0) → ล็อกนี้ไม่กระทบใครทันที
