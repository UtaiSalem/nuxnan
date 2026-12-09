# P2-a1 — ค่าทำหลังกำหนด (backend)

แผน: `.agents/plans/student-learning-ux.md` ข้อ 5.6 "ค่าทำหลังกำหนด" + แถว P2-a ในข้อ 6 + D4.2 ในข้อ 7 (เจ้าของเคาะ 2026-11-28)
P0-h (วันที่ไม่เลื่อน 7 ชม.) merge แล้ว · P2-a2 (หน้าเว็บ) ทำต่อหลัง shard นี้ — **shard นี้ไม่แตะ `ui/`**

> **ส่งพร้อมกันเท่านั้น (Codex review #1):** หน้า `attempt.vue` ปัจจุบันเริ่มทำด้วย body ว่าง และไม่รู้จัก 409 ใหม่ — P2-a1 กับ P2-a2 อยู่ใน branch/PR เดียวกัน (`feat/student-learning-p2a`) และ **merge/deploy พร้อมกัน** ห้าม merge P2-a1 เดี่ยว
> ค่าเริ่ม `late_pp_fine = 0` ทุกชุด → ก่อนครูตั้งค่า ไม่มีนักเรียนคนไหนเจอ 409

> **ข้อจำกัดที่ยอมรับ (Codex review #2):** "มีแถวผลอยู่แล้ว = เคยเริ่ม" ถือทุกแถว รวมแถวที่ระบบ/ครูสร้างแทนนักเรียน (`RemediationService:253` ให้สิทธิ์สอบแก้ตัว — ฟีเจอร์ปิดอยู่ · `CourseMemberGradeProgressController::processGrades` upsert) → นักเรียนที่มีแถวแบบนี้ได้ยกเว้น · เป็นการกระทำของครู/ระบบ ไม่ใช่ช่องที่นักเรียนเปิดเอง
> (`processGrades` ไม่มีการตรวจสิทธิ์ — แยกเป็นงานความปลอดภัยต่างหาก ไม่อยู่ใน shard นี้)

## กติกา (เจ้าของเคาะแล้ว — ห้ามเปลี่ยน)
1. ครูตั้งเป็นรายชุด `course_quizzes.late_pp_fine` ค่าเริ่ม 0 = ไม่มีค่า · หักเป็น**แต้ม (pp)** เท่านั้น ไม่แตะคะแนนที่นับเกรด
2. หักครั้งเดียว ตอนเริ่มทำ**ครั้งแรก**หลังกำหนดส่ง (`now() > end_date`) · เริ่มก่อนกำหนดแล้วส่งหลังกำหนด = ไม่หัก · สอบแก้ (มีแถวผลอยู่แล้ว) = ไม่หัก
3. ยกเว้นคนที่สมัครเข้ารายวิชาหลังกำหนดส่งของชุดนั้น (`course_members.enrollment_date > end_date`)
4. แต้มไม่พอ หรือแต้มถูกระงับ (`User::pointsFrozen()`) → **ยังเริ่มทำได้ ไม่หัก** และบอกเหตุผล (ห้ามบล็อกแบบค่าแก้คำตอบ)
5. ถามยืนยันก่อนหักทุกครั้ง · หักผ่าน `PointsService::spend` source `quiz_late_fee` + idempotency key `quiz_late_fee:{quiz_id}:{user_id}` · แต้มถูกหักทิ้ง ไม่เข้ากระเป๋าใคร
6. แอดมินรายวิชา (`$course->isAdmin($user)`) ไม่เคยโดนหัก

## ไฟล์ที่แก้/สร้างได้ (ใต้ `api/nuxnanravel/`)
1. `database/migrations/2026_12_10_000000_add_late_pp_fine_to_course_quizzes.php` (ใหม่)
2. `app/Services/QuizLateFeeService.php` (ใหม่)
3. `app/Http/Controllers/Api/Learn/Course/quizzes/CourseQuizController.php` — `store` · `update` · `show` เท่านั้น
4. `app/Http/Controllers/Api/Learn/Course/quizzes/CourseQuizResultController.php` — `store` เท่านั้น
5. `app/Http/Controllers/Api/Learn/Course/questions/UserAnswerQuestionController.php` — `guardQuizAnswer` เท่านั้น
6. `app/Http/Resources/Learn/Course/quizzes/CourseQuizResource.php` — เพิ่ม 1 key
7. `app/Services/MyLearningService.php` — เพิ่ม `late_fee` ใน `quizzes[]`
8. `app/Services/CourseCloneService.php` — เพิ่ม `'late_pp_fine'` ใน allowlist ของ `cloneQuiz` เท่านั้น
9. `tests/Feature/QuizLateFeeTest.php` (ใหม่)

ห้ามแตะ `PointsService.php` · `ui/` · route · ไฟล์อื่น · ห้ามแก้ logic เดิมนอกจุดที่ระบุ (`duplicateQuiz` ใช้ `replicate()` พาค่าไปเองอยู่แล้ว — แค่เขียนเทสต์ยืนยัน ห้ามแก้)

---

## 1. Migration
```php
public function up(): void
{
    if (! Schema::hasColumn('course_quizzes', 'late_pp_fine')) {
        Schema::table('course_quizzes', function (Blueprint $table) {
            $table->unsignedInteger('late_pp_fine')->default(0)->after('passing_score');
        });
    }
}
public function down(): void
{
    if (Schema::hasColumn('course_quizzes', 'late_pp_fine')) {
        Schema::table('course_quizzes', fn (Blueprint $table) => $table->dropColumn('late_pp_fine'));
    }
}
```
**ห้ามรัน migrate บน dev DB** (`nuxnan_nuxnan_db`) — Claude รันเองด้วย `migrate --path` หลังตรวจ · เทสต์รันบน `nuxnan_testing` ผ่าน `phpunit.mysql.xml` ได้ (ต้อง `php artisan test:db:rebuild --force` ก่อน ถ้าคอลัมน์ยังไม่มีใน testing DB ตัว RefreshDatabase จะ migrate ให้เอง — ดูผลจริง)

## 2. `QuizLateFeeService`
```php
namespace App\Services;

final class QuizLateFeeService
{
    public const SOURCE = 'quiz_late_fee';

    public static function key(int $quizId, int $userId): string
    {
        return "quiz_late_fee:{$quizId}:{$userId}";
    }

    /**
     * สถานะค่าทำหลังกำหนดของนักเรียนคนหนึ่งกับข้อสอบชุดหนึ่ง (ไม่เขียนอะไรลง DB)
     *
     * @param  bool|null  $paid  null = query เอง · ส่ง bool มาเมื่อโหลดล่วงหน้าแล้ว (กัน N+1 ใน my-learning)
     * @return array{amount:int, due_at:?string, status:string, reason:?string}
     */
    public function assess(CourseQuiz $quiz, User $user, ?CourseMember $member, bool $hasResult, ?bool $paid = null): array
}
```
ลำดับตัดสิน (ข้อแรกที่ตรงชนะ):
| # | เงื่อนไข | status | reason |
|---|---|---|---|
| 1 | `late_pp_fine <= 0` หรือ `end_date` ว่าง | `none` | null |
| 2 | มี `PointsTransaction` ที่ `idempotency_key = key(...)` แล้ว | `paid` | null |
| 3 | `$hasResult` (เคยเริ่มแล้ว — ทำค้าง/ส่งแล้ว/สอบแก้) | `not_applicable` | null |
| 4 | `now() <= Carbon::parse(end_date)` | `not_due` | null |
| 5 | `$member && $member->enrollment_date && Carbon::parse($member->enrollment_date)->gt(Carbon::parse(end_date))` | `exempt` | `enrolled_after_due` |
| 6 | `$user->pointsFrozen()` | `exempt` | `points_frozen` |
| 7 | `(float) $user->pp < amount` | `exempt` | `insufficient_points` |
| 8 | อื่น ๆ | `due` | null |

- `amount` = `(int) $quiz->late_pp_fine` (คืนค่าจริงทุก status แม้ `none` ก็คืน 0) · `due_at` = `Carbon::parse(end_date)->toIso8601String()` (มี `+07:00` แบบเดียวกับ `MyLearningService` `due_at`) หรือ null
- ขอบเขตเวลา: `now() == end_date` **ยังไม่เลย** (ใช้ `gt`) · `enrollment_date == end_date` **ไม่ได้ยกเว้น** (ใช้ `gt`)
- เวลาเทียบด้วย `now()` + `Carbon::parse()` (app timezone = Asia/Bangkok · end_date เก็บเป็นเวลาไทย) — แบบเดียวกับ `MyLearningService` `overdue`

```php
    /**
     * หักค่าทำหลังกำหนด — เรียกเฉพาะใน DB::transaction ที่ lock แถว user แล้ว และ assess() ได้ 'due'
     * @return array  ผล assess ฉบับสุดท้าย: 'paid' (หักแล้ว) หรือ 'exempt' + reason ถ้าหักไม่ได้
     */
    public function charge(CourseQuiz $quiz, User $lockedUser, array $assessment): array
```
- `spend($lockedUser, $amount, self::SOURCE, $quiz->id, "ค่าทำข้อสอบหลังกำหนดส่ง (quiz #{$quiz->id})", ['quiz_id' => $quiz->id, 'course_id' => $quiz->course_id, 'due_at' => $assessment['due_at']], self::key($quiz->id, $lockedUser->id))`
- จับ**เฉพาะ** `AccountEconomyRestrictedException` → คืน `status=exempt, reason=points_frozen` · `spend` คืน null → `status=exempt, reason=insufficient_points` · ได้ transaction → `status=paid`
  (ทั้ง 2 กรณีเกิดก่อน `spend` เขียนอะไรลง DB: เช็ค frozen ก่อนเปิด transaction · เช็คยอดก่อน `update`)
- exception อื่น (DB ล้ม ฯลฯ) **ปล่อยให้โยนออกไป** → transaction ของ `store` rollback ทั้งก้อน = ไม่หัก ไม่สร้างแถวผล ได้ 500 แล้วนักเรียนลองใหม่ได้ (Codex review #6 — ห้ามกลืน exception ที่ไม่รู้จัก)

## 3. `CourseQuizResultController@store` (นักเรียน · ยังไม่มีแถวผล)
ตอนนี้: หลัง `canWorkOnQuiz` ถ้า `$quizResult` มี → reset แถวเดิม (สอบแก้) · ไม่มี → `CourseQuizResult::create`
แก้**เฉพาะกิ่ง "ไม่มีแถวผล" ของนักเรียน** (แอดมินและกิ่งสอบแก้คงเดิมทุกตัวอักษร):
```php
return DB::transaction(function () use ($course, $quiz, $user, $member, $request) {
    // lock แถว user → คำขอเริ่มทำพร้อมกัน 2 ครั้งเรียงคิวกัน (ตารางผลไม่มี unique index)
    $lockedUser = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
    $existing = $course->courseQuizResults()->where('quiz_id', $quiz->id)->where('user_id', $user->id)->first();
    if ($existing) {
        // อีกคำขอสร้างไปแล้วระหว่างรอ lock → คืนแถวนั้น (ไม่หัก ไม่ reset)
        return response()->json(['status' => true, 'quizResult' => $existing, 'late_fee' => null], 201);
    }

    // ค่าที่ใช้ตัดสินต้องอ่านใหม่หลังได้ lock (ครูอาจแก้ค่า/เลื่อนกำหนดส่งระหว่างรอ — Codex review #4)
    $freshQuiz = CourseQuiz::whereKey($quiz->id)->firstOrFail();
    $freshMember = $course->courseMembers()->where('user_id', $user->id)->first();

    $fees = app(QuizLateFeeService::class);
    $lateFee = $fees->assess($freshQuiz, $lockedUser, $freshMember, false);

    if ($lateFee['status'] === 'due') {
        if ($this->acceptedLateFee($request) !== $lateFee['amount']) {
            return response()->json([
                'success' => false, 'status' => false,
                'code' => 'LATE_FEE_CONFIRM_REQUIRED',
                'message' => "ข้อสอบชุดนี้เลยกำหนดส่งแล้ว การเริ่มทำครั้งแรกมีค่าทำหลังกำหนด {$lateFee['amount']} แต้ม",
                'late_fee' => $lateFee,
            ], 409);
        }
        $lateFee = $fees->charge($freshQuiz, $lockedUser, $lateFee);
    }

    $quizResult = CourseQuizResult::create([...ฟิลด์เดิมทุกตัว...]);

    return response()->json(['status' => true, 'quizResult' => $quizResult, 'late_fee' => $lateFee], 201);
});
```
- `accept_late_fee` = **จำนวนแต้มที่นักเรียนเห็นและกดยืนยัน** ต้องเท่ากับค่าปัจจุบันเป๊ะ (ครูแก้ค่าระหว่างนั้น → 409 ให้ยืนยันใหม่)
- private helper ใน controller (Codex review #5 — ห้าม `(int)` ตรง ๆ เพราะ `"10abc"`, `10.9`, `true` จะกลายเป็นตัวเลข):
  ```php
  /** จำนวนแต้มที่นักเรียนยืนยัน · ค่าที่ไม่ใช่จำนวนเต็มบวกเป๊ะ → null (= ยังไม่ยืนยัน) */
  private function acceptedLateFee(Request $request): ?int
  {
      $v = $request->input('accept_late_fee');
      if (is_int($v)) return $v >= 0 ? $v : null;
      if (is_string($v) && $v !== '' && ctype_digit($v)) return (int) $v;
      return null;   // null · bool · float · array · สตริงผิดรูป
  }
  ```
- `$member` = ตัวแปรที่มีอยู่แล้วในเมธอด (อาจเป็น null — ส่ง null ได้)
- import `DB`, `User`, `QuizLateFeeService` ตามต้องใช้

## 4. `UserAnswerQuestionController::guardQuizAnswer` (ทางตอบคำถามที่สร้างแถวผลเองด้วย `firstOrCreate` — F34)
ในบล็อก `if (! $course->isAdmin(auth()->user())) { ... }` ที่มี `$member` / `$result` / `canWorkOnQuiz` อยู่แล้ว — ต่อท้าย**หลัง**เช็ค `$decision`:
```php
// ข้อสอบที่มีค่าทำหลังกำหนดและเลยกำหนดแล้ว: แถวผลแรกต้องเกิดที่ store (ที่ lock + ยืนยัน) เท่านั้น
if (! $result && (int) $quiz->late_pp_fine > 0 && $quiz->end_date && now()->gt(Carbon::parse($quiz->end_date))) {
    return response()->json([
        'success' => false, 'status' => false,
        'code' => 'QUIZ_START_REQUIRED',
        'message' => 'กรุณากดเริ่มทำจากหน้าข้อสอบก่อน',
    ], 409);
}
```
- (Codex review #3) **ไม่ assess ที่นี่** — ทุกคนที่ยังไม่มีแถวผลของชุดที่มีค่าและเลยกำหนด (รวมคนที่ได้ยกเว้น) ต้องไปผ่าน `store` ซึ่ง lock แถว user + ตัดสินในที่เดียว → ทางตอบสร้างแถวผลแรกแข่งกับ `store` ไม่ได้
- หน้าเว็บปัจจุบันเรียก `store` ก่อนตอบเสมอ (`attempt.vue` `initQuiz`) → ทางนี้ไม่กระทบผู้ใช้ปกติ
- ช่องที่เหลือ (ยอมรับ): ตอบข้อแรกก่อนกำหนดไม่กี่มิลลิวินาทีแล้วแถวเกิดหลังกำหนด = ไม่หัก
- ห้ามแก้ `updateCourseQuizResult` / `update` / ส่วนอื่น · import `Carbon` ถ้ายังไม่มี

## 5. `CourseQuizController`
- `store` + `update` validate เพิ่ม `'late_pp_fine' => 'nullable|integer|min:0|max:10000'`
  - `store`: `$validated['late_pp_fine'] = (int) ($validated['late_pp_fine'] ?? 0);`
  - `update`: ตั้งค่าเฉพาะเมื่อ `$request->has('late_pp_fine')` → `(int) ($validated['late_pp_fine'] ?? 0)` · ไม่ส่งมา = คงค่าเดิม (`unset` ออกจาก `$validated` ถ้าไม่มี)
- `show`: เพิ่ม key `'late_fee'` ใน JSON ระดับบนสุด (ข้าง `is_open`)
  - แอดมิน หรือไม่มีแถว `$member` → `null`
  - นักเรียน → `app(QuizLateFeeService::class)->assess($quiz, $user, $member, (bool) $quizResult)` — ใช้ `$member` / `$quizResult` ที่ query ไว้แล้วในเมธอด (ระวัง: `$quizResult` ถูกประกาศในบล็อก `if ($member)` — ถ้าไม่มี member ให้เป็น null)

## 6. `CourseQuizResource`
เพิ่ม `'late_pp_fine' => (int) ($this->late_pp_fine ?? 0),` ต่อจาก `'passing_score'` (ฟอร์มแก้ไขของครูอ่านค่านี้ · นักเรียนเห็นได้ ไม่ใช่ข้อมูลลับ)

## 7. `MyLearningService` — `quizzes[]` เพิ่ม `late_fee`
- ก่อน loop: โหลด key ที่จ่ายแล้วครั้งเดียว
  ```php
  $paidKeys = PointsTransaction::whereIn('idempotency_key',
      $quizRows->map(fn ($q) => QuizLateFeeService::key($q->id, $member->user_id))->all()
  )->pluck('idempotency_key')->flip();
  ```
- ในแต่ละชุด: `'late_fee' => $fees->assess($row, $member->user, $member, $papers->isNotEmpty(), $paidKeys->has(QuizLateFeeService::key($row->id, $member->user_id)))`
- ห้ามเพิ่ม query ต่อชุด (เทสต์ N+1 ของ P1-a/P1-j ต้องยังผ่าน)

## 8. `CourseCloneService::cloneQuiz`
เพิ่ม `'late_pp_fine'` ใน `$allowlist` (ตัวอื่นในลิสต์ที่ไม่มีในตารางเป็นของเดิม ห้ามแตะ)

---

## 9. เทสต์ `tests/Feature/QuizLateFeeTest.php` (RefreshDatabase · ต้องผ่านบน **MySQL** `-c phpunit.mysql.xml`)
ตั้งค่าแบบ `QuizOpenDateLockTest` (teacher + student `course_member_status = 1`) · ข้อสอบ `is_active = 1` · `start_date` อดีต · ตั้ง `pp` ให้ user ตรง ๆ
- 🔴 (Codex review #7) **ตรึงเวลา** (`$this->travelTo(Carbon::parse('2026-12-01 12:00:00'))`) และตั้ง `enrollment_date` ของนักเรียน**ก่อนกำหนดส่งเสมอ** (เช่น `2026-11-01`) — ค่าเริ่มของคอลัมน์คือเวลาปัจจุบัน ถ้าไม่ตั้ง นักเรียนทุกคนจะ "สมัครหลังกำหนด" แล้วได้ยกเว้นหมด เทสต์จะเขียวแบบหลอก · เปลี่ยน `enrollment_date` เฉพาะเทสต์ข้อยกเว้น
- กำหนด `end_date` สัมพันธ์กับเวลาที่ตรึง (`2026-11-30 12:00:00` = เลยแล้ว · `2026-12-02` = ยังไม่ถึง)
route: เริ่ม = `POST /api/courses/{course}/quizzes/{quiz}/results` · ส่ง = `PUT .../results/{result}` `{finalize: true}` · ตอบ = `POST /api/quizs/{quiz}/questions/{question}/answers` · show = `GET /api/courses/{course}/quizzes/{quiz}` · my-learning = `GET /api/courses/{course}/my-learning` (ดู prefix จริงใน `routes/learn/course.php` / เทสต์เดิม)

ต้องมีอย่างน้อย:
1. ก่อนกำหนด fee 10: เริ่ม → 201 · pp ไม่เปลี่ยน · ไม่มี PointsTransaction `quiz_late_fee` · show ก่อนเริ่ม `late_fee.status = not_due`
2. หลังกำหนด fee 10 pp 50: เริ่มไม่ส่ง `accept_late_fee` → 409 `LATE_FEE_CONFIRM_REQUIRED` · `late_fee.amount = 10` · **ไม่มีแถวผล** · pp 50
3. ต่อจากข้อ 2 ส่ง `accept_late_fee: 10` → 201 · pp 40 · มี PointsTransaction 1 แถว (`source_type = quiz_late_fee`, `idempotency_key = quiz_late_fee:{q}:{u}`, amount 10) · response `late_fee.status = paid`
4. `accept_late_fee: 5` (ไม่ตรง) → 409 · pp ไม่เปลี่ยน
5. เริ่มซ้ำ (มีแถวผลแล้ว ทำค้าง) → 201 · ไม่หักเพิ่ม · ส่งแล้วสอบแก้ (`store` อีกครั้ง) → ไม่หักเพิ่ม · รวมยังมี transaction 1 แถว
6. จ่ายแล้ว → ลบแถวผลทิ้ง → show `late_fee.status = paid` → เริ่มใหม่ไม่ส่ง accept → 201 · ไม่หักซ้ำ
7. สมัครหลังกำหนด (`enrollment_date = end_date + 1 วัน`): เริ่มไม่ส่ง accept → 201 · pp ไม่เปลี่ยน · `late_fee.reason = enrolled_after_due`
8. pp 5 < fee 10: เริ่มไม่ส่ง accept → 201 · pp 5 · `reason = insufficient_points`
9. `points_suspended = 1`: เริ่ม → 201 · pp ไม่เปลี่ยน · `reason = points_frozen`
10. เริ่มก่อนกำหนด → `travel` ไปหลังกำหนด → ส่ง (finalize) → ไม่หัก · ไม่มี transaction
11. ทางตอบคำถาม หลังกำหนด ยังไม่มีแถวผล fee 10 → 409 `QUIZ_START_REQUIRED` ทั้งคน pp 50 และคนได้ยกเว้น (pp 5) · ไม่มีแถวผล · ไม่มีคำตอบ · pp ไม่เปลี่ยน · ชุดเดียวกัน**ก่อนกำหนด** หรือ fee 0 → ตอบได้ 2xx (พฤติกรรมเดิม) · มีแถวผลแล้ว (เริ่มผ่าน store) → ตอบได้
12. ครู (แอดมินรายวิชา) หลังกำหนด fee 10 → เริ่มได้ไม่ต้อง accept · ไม่หัก · show `late_fee = null`
13. my-learning: `quizzes[i].late_fee.status` ถูกต้องอย่างน้อย 2 กรณี (`due` / `paid`)
14. สร้าง/แก้ข้อสอบ: `late_pp_fine = -1` → 422 · `store` ไม่ส่งค่า → 0 · `update` ไม่ส่งค่า → คงค่าเดิม · `update` ส่ง 15 → 15
15. `duplicateQuiz` และ `CourseCloneService` พา `late_pp_fine` ไปด้วย
16. `accept_late_fee` ผิดรูป: `"10abc"` · `10.5` · `true` · `[10]` → 409 ทุกตัว ไม่มีแถวผล ไม่หัก · `"10"` (สตริงตัวเลข) → ผ่าน
17. ขอบเขตเวลา: `now == end_date` → เริ่มได้ไม่ต้องยืนยัน ไม่หัก (`not_due`) · `enrollment_date == end_date` → ไม่ยกเว้น (`due`)
18. ครูแก้ค่า: นักเรียนเห็น 10 → ครูแก้เป็น 20 → ส่ง `accept_late_fee: 10` → 409 `late_fee.amount = 20` · ครูแก้เป็น 0 → เริ่มได้ไม่หัก
19. my-learning ไม่มี N+1: นับ query (`DB::enableQueryLog`) ของ my-learning ที่มีข้อสอบ**มีค่าและเลยกำหนด** 1 ชุด vs 3 ชุด → ส่วนต่างต้อง**ไม่มากกว่า**ส่วนต่างของกรณี fee 0 (1 vs 3 ชุด)
- คำขอพร้อมกันหลาย connection **ไม่เขียนเทสต์** (ยอมรับ) — Claude ตรวจลำดับ lock ในโค้ดเอง: lock user → อ่านแถวผล/ข้อสอบ/สมาชิกใหม่ → assess → หัก → สร้างแถว อยู่ใน transaction เดียว

## เกณฑ์ผ่าน (รันจาก `api/nuxnanravel`)
1. `git diff --stat` + `git status` = เฉพาะ 9 ไฟล์ข้างบน
2. `./vendor/bin/pint --test` บนไฟล์ที่แก้ ผ่าน
3. `php artisan test -c phpunit.mysql.xml --filter=QuizLateFeeTest` เขียวทั้งหมด
4. เทสต์เดิมที่เกี่ยวข้องยังเขียวบน MySQL: `--filter='QuizOpenDateLockTest|QuizSubmitDuringGradingTest|QuizDuplicationTest|QuizDateTimezoneTest|MyLearning|ExamRetake|CourseClone'`
5. **ห้ามรัน migrate บน dev DB · ห้าม commit · ห้ามแตะ `ui/`**
