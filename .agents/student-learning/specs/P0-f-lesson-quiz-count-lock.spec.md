# สเปค P0-f — บอกจำนวนข้อของแบบทดสอบท้ายบทตั้งแต่ยังล็อก · ไม่โชว์กล่องล็อกถ้าบทไม่มีคำถาม

> แผนแม่: `C:\wamp64\www\nuxnan\.agents\plans\student-learning-ux.md` (F7 · ข้อ 5.4 · ข้อ 6 แถว P0-f)
> ฐานโค้ด: `main` @ `4352d37e` · เลขบรรทัด ณ 2026-11-28 — ถ้าเลื่อนให้หาจากโค้ดที่ยกมา
> **ไม่อยู่ใน shard นี้:** แถบขั้นตอน/ปุ่มท้ายเนื้อหา/เลือกแท็บเอง (= P1-f) · ชื่อแท็บใหม่ (= P1-i) · `assignments_count` (ยังไม่ต้องใช้ — แท็บงานนับจาก `lesson.assignments` ได้อยู่แล้ว)

## ข้อห้ามประจำ
- ห้าม `git commit` · `git push` · `php artisan migrate` (ทุกรูปแบบ) · `npm run build` · แตะ `.env`
- ห้ามแตะไฟล์นอกรายการ · ห้ามแก้เทสต์เดิม · template ต้องมี root element เดียว
- `<Icon` ต้อง `import { Icon } from '@iconify/vue'` (ไฟล์นี้ import อยู่แล้ว ห้ามลบ)
- รายงานกลับ: `git diff --stat` + ผลรันเกณฑ์แบบดิบ

```
กติกา UI บังคับ (mobile-first — ห้ามละเมิด):
- ออกแบบจากจอ 375px ขึ้นไป: class ที่ไม่มี prefix = สไตล์มือถือ แล้วค่อยเพิ่ม sm: md: lg:
  ห้ามเขียน desktop-first เช่น `flex-row md:flex-col` — ต้องเป็น `flex-col md:flex-row`
- ห้ามใช้ `hidden` ซ่อนข้อมูลสำคัญบนมือถือ ให้จัดวางใหม่แทน (ซ้อนเป็นแถว/ย้ายลงล่าง)
- ปุ่ม/ลิงก์ที่กดได้ต้อง touch target >= 44px บนมือถือ (`min-h-[44px]` หรือ `p-3`) แล้วค่อยลดที่ sm:
- แถว flex: ฝั่งที่ห้ามถูกบีบใส่ `flex-shrink-0 whitespace-nowrap`,
  ฝั่งข้อความใส่ `min-w-0 flex-1 break-words` (ภาษาไทยไม่มีช่องว่าง จะแตกแนวตั้งถ้าโดนบีบ)
- ตาราง/โค้ด/ไดอะแกรมกว้าง ต้องอยู่ในกล่อง `overflow-x-auto` ของตัวเอง — ทั้งหน้าห้ามเลื่อนแนวนอน
- padding/font ไล่เล็กไปใหญ่: `p-3 sm:p-6`, `text-sm sm:text-base`
- `<script setup lang="ts">` เป็นค่าเริ่มต้น · เรียก API ผ่าน `useApi` เท่านั้น ห้าม `$fetch`/`axios` ตรง ๆ
- ห้าม import อะไรจาก `@inertiajs/*` ในโค้ดใหม่
```

## บริบท (วิเคราะห์จบแล้ว — ห้ามออกแบบใหม่)
- ก่อนอ่านบทเรียนครบ `LessonResource` ส่ง `questions: []` (ด่าน `Lesson::canAccessQuizBy` — ห้ามแตะ) → แท็บ "แบบทดสอบ" ไม่มีตัวเลข นักเรียนไม่รู้ว่ามีกี่ข้อ
- `quizLocked` (`LessonInteractionTabs.vue:92`) ไม่ดูว่าบทมีคำถามไหม → **บทที่ไม่มีคำถามก็ขึ้นกล่อง "แบบทดสอบถูกล็อกอยู่"**
- ถ้าบทไม่มีคำถาม `LessonQuizSection` มีข้อความว่าง "ยังไม่มีคำถาม" อยู่แล้ว (`LessonQuizSection.vue:836`)
- การส่ง "จำนวนข้อ" ไม่เปิดเผยเนื้อหาคำถาม จึงส่งให้ทุกคนได้ (รวมคนนอกรายวิชา)
- `watch(quizLocked)` บรรทัด 276 โหลดคำถามเองเมื่อปลดล็อก — ห้ามแตะ

## ไฟล์ที่แก้ได้
1. `C:\wamp64\www\nuxnan\api\nuxnanravel\app\Http\Resources\Learn\Course\lessons\LessonResource.php`
2. `C:\wamp64\www\nuxnan\ui\components\learn\course\lesson\LessonInteractionTabs.vue` — เฉพาะจุดที่ระบุ
3. สร้างใหม่: `C:\wamp64\www\nuxnan\api\nuxnanravel\tests\Feature\LessonQuestionsCountTest.php`

## การแก้

### 1) `LessonResource` — `questions_count` ส่งเสมอ
ใน `$base` (array ก่อนแยกทาง `if ($isLocked)` ≈ บรรทัด 60–73) เพิ่มคีย์:
```php
            // จำนวนข้อของแบบทดสอบท้ายบท — ส่งเสมอแม้ยังไม่ปลดล็อก (ไม่ใช่เนื้อหาคำถาม)
            'questions_count' => $this->questions_count
                ?? ($this->relationLoaded('questions') ? $this->questions->count() : $this->questions()->count()),
```
ห้ามแตะ `questions` / `can_take_quiz` / `can_answer_questions` เดิม

### 2) `LessonInteractionTabs.vue`
**script**
- บรรทัด 406 เปลี่ยน `questionCount` เป็น:
  ```ts
  // ผู้สร้างเห็นคำถามจริงเสมอ (แก้ไข/เพิ่มได้) · นักเรียนที่ยังล็อกใช้จำนวนจาก backend
  const questionCount = computed(() => isCreator.value
    ? (props.lesson.questions?.length || 0)
    : (props.lesson.questions?.length || props.lesson.questions_count || 0))
  ```
- เพิ่มต่อจากบรรทัดนั้น:
  `const quizLockedWithQuestions = computed(() => quizLocked.value && questionCount.value > 0)`
- ใน `tabs` (บรรทัด 412–437) เพิ่มคีย์ `locked` ทุกแท็บ: รีแอคชั่น/แบบฝึกหัด = `false` · แบบทดสอบ = `quizLockedWithQuestions.value`

**template**
- ป้ายตัวเลขบนแท็บ (บรรทัด 854–864): ในป้าย ก่อน `{{ tab.count }}` ใส่
  `<Icon v-if="tab.locked" icon="fluent:lock-closed-12-filled" class="inline-block w-3 h-3 -mt-px mr-0.5" aria-hidden="true" />`
  และใส่ `:aria-label="tab.locked ? `${tab.label} ${tab.count} ข้อ (ล็อกอยู่)` : undefined"` ที่ `<button>` ของแท็บ
- กล่องล็อก (บรรทัด 1308) เปลี่ยน `v-if="quizLocked"` เป็น `v-if="quizLockedWithQuestions"`
  (บทที่ไม่มีคำถาม → ตกไป `LessonQuizSection v-else` ซึ่งแสดง "ยังไม่มีคำถาม" เอง)
- ข้อความในกล่องล็อก บรรทัด 1311 เปลี่ยนเป็น:
  `แบบทดสอบท้ายบทนี้มี {{ questionCount }} ข้อ — อ่านเนื้อหาบทเรียนให้ครบก่อน จึงจะเปิดทำได้`
- ห้ามแตะส่วนอื่นของไฟล์ (ไฟล์ยาว 1,375 บรรทัด — diff ควรอยู่ราว 15 บรรทัด)

### 3) เทสต์ใหม่ `LessonQuestionsCountTest` (`use RefreshDatabase;`)
ก๊อปวิธีตั้งข้อมูลจาก `setUp()` ของ `tests/Feature/LessonQuizReadGateTest.php` (สมาชิก · คนนอก · บทเรียนเผยแพร่ที่มีหัวข้อย่อย · คำถาม 3 ข้อ) — **ห้าม extend หรือแก้ไฟล์เดิม**
endpoint: `GET /api/courses/{course}/lessons/{lesson}` · path JSON ใช้ `lesson.*` แบบเทสต์เดิม (บรรทัด 165–167)
1. สมาชิกที่ยังไม่อ่าน → `lesson.questions === []` · `lesson.questions_count === 3`
2. คนนอกรายวิชา → `lesson.questions === []` · `lesson.questions_count === 3`
3. ครูเจ้าของรายวิชา → `lesson.questions_count === 3` และ `lesson.questions` มี 3 ข้อ
4. บทที่ไม่มีคำถาม → `lesson.questions_count === 0`

## เกณฑ์ผ่าน (Claude รันเอง)
```bash
cd C:/wamp64/www/nuxnan/api/nuxnanravel
./vendor/bin/pint --test app/Http/Resources/Learn/Course/lessons/LessonResource.php tests/Feature/LessonQuestionsCountTest.php
php artisan test:db:rebuild --force --no-interaction
php artisan test -c phpunit.mysql.xml --filter="LessonQuestionsCountTest|LessonQuizReadGateTest|LessonAccessPolicyTest"
cd ../../ui
git diff --stat -- components/learn/course/lesson/LessonInteractionTabs.vue   # deletion ≤ 5
grep -c "quizLockedWithQuestions" components/learn/course/lesson/LessonInteractionTabs.vue   # ≥ 3
grep -o "dark:" components/learn/course/lesson/LessonInteractionTabs.vue | wc -l             # ≥ 64 (ก่อนแก้ = 64)
compile SFC (@vue/compiler-sfc compileScript inlineTemplate) ของ LessonInteractionTabs.vue
```
**Claude เปิดจอจริงที่ 375 → 768 → 1280 ด้วยบัญชีนักเรียน** (เจ้าของสลับบัญชีใน browser pane เอง · super admin ข้ามด่าน ใช้ทดสอบไม่ได้):
บทที่ยังไม่อ่าน: แท็บแบบทดสอบมีรูปกุญแจ + ตัวเลขจำนวนข้อ · กล่องล็อกบอก "มี N ข้อ" ·
บทที่ไม่มีคำถาม: ไม่มีกล่องล็อก ขึ้น "ยังไม่มีคำถาม" · อ่านครบแล้วกุญแจหายเองไม่ต้องรีโหลด · console ไม่มี error
