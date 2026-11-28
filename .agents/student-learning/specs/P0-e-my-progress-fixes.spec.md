# สเปค P0-e — หน้าผลเรียน (`MyProgressDetails.vue`): คะแนนรวมตัวเดียวกับที่ครูเห็น · ปุ่มยืนยันเกรดใช้ได้ · ปุ่มอุทธรณ์ใช้ได้ · สถานะข้อสอบตรงความจริง

> แผนแม่: `C:\wamp64\www\nuxnan\.agents\plans\student-learning-ux.md` (F18 F19 F22 · ข้อ 5.7 · ข้อ 6 แถว P0-e)
> ฐานโค้ด: `main` @ `4352d37e` · ไฟล์ยาว 1,108 บรรทัด — เลขบรรทัด ณ 2026-11-28
> **รันหลัง P0-g** (ใช้ `quiz.in_progress` และ `completed_at` ที่ถูกต้อง — ถ้ายังไม่มี โค้ดต้องไม่พัง: `quiz.in_progress` เป็น undefined = false)
> **ไม่อยู่ใน shard นี้:** ย้ายฟอร์มข้อมูลส่วนตัวลงล่าง/พับ (= P1-b) · เลิกซ่อนคะแนนตามเลขที่ (= D7 ยังไม่เคาะ — **ห้ามแตะ `canShowScore`**) · หน้า "ภาพรวม" ใหม่ (= P1)

## ข้อห้ามประจำ
- ห้าม `git commit` · `git push` · `php artisan migrate` · `npm run build` · แตะ `.env` · ห้ามแตะ `api/`
- ห้ามแตะไฟล์นอกรายการ · ห้ามแตะส่วนอื่นของไฟล์นอกจาก 5 จุดข้างล่าง · template ต้องมี root element เดียว
- `<Icon` ต้อง `import { Icon } from '@iconify/vue'` · เรียก API ผ่าน `api` (useApi) ที่มีในไฟล์ · error ของ useApi อยู่ที่ `err.data`
- `swal` ในไฟล์นี้คือ `useSweetAlert()` — `swal.confirm(message, title, { confirmText, cancelText, icon })` **คืน `boolean`**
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
1. **คะแนนรวมไม่ตรงกับที่ครูเห็น:** `stats` (บรรทัด 166–191) บวกเองเฉพาะงาน + ข้อสอบรายวิชา (ไม่มีแบบทดสอบท้ายบท · คะแนนที่ครูกรอก · โบนัส) แล้ววงแหวนเกรด (≈ บรรทัด 551) กับวงแหวน "คะแนนรวม" (≈ 566–579) ใช้ตัวเลขนี้
   - API ส่งตัวเลขจริงมาแล้วใน `data.member` (`CourseMemberResource.php:31-36`): `total_earned_score` · `total_max_score` · `score_percentage`
   - ตรวจแล้ว 2026-11-28: ค่าที่เก็บไว้ตรงกับ `CourseScoreService::calculateGradeData()` (คำนวณสด) **ครบทั้ง 822 คน** ของรายวิชา 22–25
2. **ปุ่ม "ยืนยันรับผลการเรียน" ไม่ทำงานเลย:** `acceptGrade` (บรรทัด 430–439) เรียก `swal.confirm` ผิดลำดับอาร์กิวเมนต์ แล้วเช็ค `confirm.isConfirmed` บนค่า boolean → `undefined` → `return` ทุกครั้ง
   (ตอนนี้ยังไม่มีใครอยู่สถานะ `pending_acceptance` · จะเจอตอนประกาศผลปลายภาค) · endpoint `POST /api/courses/{course}/completion/accept-grade` มีอยู่แล้ว
3. **กล่องยืนยันเกรดเขียน "คะแนนรวม" แต่ค่าคือร้อยละ:** `data.member.draft_total_score` = `draft_percentage` (`CourseMemberResource.php:42`)
4. **ปุ่ม "สอบถาม / อุทธรณ์เกรด" ไม่มี `@click`** (≈ บรรทัด 630–636) · endpoint มีแล้ว `POST /api/courses/{course}/appeals`
   validate (`GradeAppealController.php:117-122`): `appeal_type` ∈ `score_error | attendance_error | grading_criteria | special_circumstance | other` (บังคับ) · `reason` ข้อความ 20–2000 ตัวอักษร (บังคับ) · `requested_grade` (ไม่บังคับ)
   · ตอบ 400 พร้อม `message` เมื่อวิชาไม่เปิดรับอุทธรณ์ หรือมีคำร้องค้างอยู่แล้ว
5. **สถานะข้อสอบในรายการ** (บรรทัด 1042–1053) เขียน "ทำแล้ว (1 ครั้ง)" ทั้งที่แค่กดเริ่ม (`attempt_count` เป็น 1 เสมอเพราะแถวผลมีแถวเดียว) · หลัง P0-g API ส่ง `completed` (ส่งแล้ว) · `in_progress` · `completed_at` จริง

## ไฟล์ที่แก้ได้
1. `C:\wamp64\www\nuxnan\ui\components\learn\course\MyProgressDetails.vue` — 5 จุดข้างล่างเท่านั้น

## การแก้

### 1) `stats` (บรรทัด 166–191) — ใช้คะแนนจาก backend
ให้ `totalScore` / `maxScore` / `scorePercent` มาจาก `d.member` ก่อน ถ้าไม่มีค่อยใช้ผลบวกเดิม:
```ts
    // คะแนนชุดเดียวกับที่ใช้คิดเกรดและที่ครูเห็น (CourseScoreService) — รวมท้ายบท/คะแนนครูกรอก/โบนัสแล้ว
    const clientTotal = (d.assignments?.reduce((sum, a) => sum + (a.score || 0), 0) || 0) +
                        (d.quizzes?.reduce((sum, q) => sum + (q.score || 0), 0) || 0);
    const clientMax = (d.assignments?.reduce((sum, a) => sum + (a.max_score || 0), 0) || 0) +
                      (d.quizzes?.reduce((sum, q) => sum + (q.max_score || 0), 0) || 0);
    const totalScore = d.member?.total_earned_score ?? clientTotal;
    const maxScore = d.member?.total_max_score || clientMax;
    const scorePercent = d.member?.score_percentage ?? (maxScore > 0 ? (totalScore / maxScore) * 100 : 0);
```
แล้วใน object ที่ return ใช้ `scorePercent` ตัวนี้ (ลบสูตรเดิมบรรทัด 189) · คีย์อื่นคงเดิม
- ป้าย "คะแนนรวม" ของวงแหวน (≈ บรรทัด 566) คงคำเดิม · ใต้ตัวเลข `/ {{ stats.maxScore }}` (≈ 579) เพิ่ม
  `<div class="text-[10px] text-gray-400 dark:text-gray-500">รวมทุกส่วนที่ใช้คิดเกรด</div>`

### 2) `acceptGrade` (บรรทัด 430–439)
```ts
    const ok = await swal.confirm(
        `คุณยอมรับเกรด ${data.value.member.draft_grade} สำหรับรายวิชานี้ใช่หรือไม่? หากยืนยันแล้วจะไม่สามารถแก้ไขได้`,
        'ยืนยันผลการเรียน?',
        { confirmText: 'ยืนยันรับเกรด', cancelText: 'ยกเลิก', icon: 'info' }
    );

    if (!ok) return;
```
ส่วนที่เหลือของฟังก์ชันคงเดิม · catch เปลี่ยนข้อความเป็น `swal.toast(e?.data?.message || 'ยืนยันผลการเรียนไม่สำเร็จ', 'error')`

### 3) กล่องยืนยันเกรด — ตัวเลข (≈ บรรทัด 604–607)
ป้าย `คะแนนรวม` → `คะแนนรวม (ร้อยละ)` · ค่า `{{ data.member.draft_total_score }}` → `{{ data.member.draft_total_score }}%`

### 4) ปุ่ม "สอบถาม / อุทธรณ์เกรด" (≈ บรรทัด 630–636) — ฟอร์มในกล่อง ไม่ใช้โมดัล
**script** (ต่อจาก `acceptGrade`):
```ts
// ── Grade Appeal ──────────────────────────────────────────────────────
const appealTypes = [
    { value: 'score_error', label: 'คะแนนผิดพลาด' },
    { value: 'attendance_error', label: 'เวลาเรียน/การเช็คชื่อผิด' },
    { value: 'grading_criteria', label: 'เกณฑ์การให้คะแนน' },
    { value: 'special_circumstance', label: 'กรณีพิเศษ/เหตุสุดวิสัย' },
    { value: 'other', label: 'อื่น ๆ' },
];
const showAppealForm = ref(false);
const appealType = ref('score_error');
const appealReason = ref('');
const isSubmittingAppeal = ref(false);
const appealSent = ref(false);
const appealReasonOk = computed(() => appealReason.value.trim().length >= 20);

const submitAppeal = async () => {
    if (!appealReasonOk.value || isSubmittingAppeal.value) return;
    isSubmittingAppeal.value = true;
    try {
        await api.post(`/api/courses/${props.courseId}/appeals`, {
            appeal_type: appealType.value,
            reason: appealReason.value.trim(),
        });
        appealSent.value = true;
        showAppealForm.value = false;
        swal.toast('ส่งคำร้องแล้ว รอครูพิจารณา', 'success');
    } catch (e) {
        swal.error(e?.data?.errors?.reason?.[0] || e?.data?.message || 'ส่งคำร้องไม่สำเร็จ');
    } finally {
        isSubmittingAppeal.value = false;
    }
};
```
**template**:
- ปุ่มเดิม: เพิ่ม `type="button"` · `@click="showAppealForm = !showAppealForm"` · `:aria-expanded="showAppealForm"` · `min-h-[44px]` · `v-if="!appealSent"`
- เมื่อ `appealSent`: แทนที่ปุ่มด้วย `<p class="flex-1 rounded-xl border border-white/30 bg-white/10 px-4 py-3 text-center text-sm font-semibold">ส่งคำร้องแล้ว รอครูพิจารณา</p>`
- ฟอร์ม (`v-if="showAppealForm"`) วางต่อจากแถวปุ่ม ภายในกล่องสีฟ้าเดิม:
  `<form class="mt-3 space-y-3 rounded-xl bg-white p-3 text-left text-gray-900 dark:bg-gray-800 dark:text-gray-100 sm:p-4" @submit.prevent="submitAppeal">`
  - `<label>` "เรื่องที่ต้องการสอบถาม" + `<select v-model="appealType">` จาก `appealTypes` · `min-h-[44px] w-full rounded-lg border border-gray-300 px-3 dark:border-gray-600 dark:bg-gray-700`
  - `<label>` "รายละเอียด" + `<textarea v-model="appealReason" rows="4" maxlength="2000">` · class แบบเดียวกัน (`py-2`) · placeholder "อธิบายสิ่งที่คิดว่าผิดพลาด อย่างน้อย 20 ตัวอักษร"
  - ตัวนับ `<p class="text-xs" :class="appealReasonOk ? 'text-gray-500 dark:text-gray-400' : 'text-amber-600 dark:text-amber-400'">{{ appealReason.trim().length }}/20 ตัวอักษรขั้นต่ำ</p>`
  - ปุ่ม `flex flex-col-reverse gap-2 sm:flex-row sm:justify-end`: "ยกเลิก" (`type="button"` ปิดฟอร์ม) · "ส่งคำร้อง" (`type="submit"` · `:disabled="!appealReasonOk || isSubmittingAppeal"` · spinner ตอนส่ง) · ทั้งคู่ `min-h-[44px]`

### 5) รายการข้อสอบรายวิชา (บรรทัด 1042–1066)
- บรรทัดสถานะ (1042–1049):
  - class: `quiz.completed` = `text-green-600 dark:text-green-400` · `quiz.in_progress` = `text-amber-600 dark:text-amber-400` · อื่น ๆ = `text-gray-500 dark:text-gray-400`
  - ข้อความ: `quiz.completed ? 'ส่งแล้ว' : (quiz.in_progress ? 'ทำค้าง' : 'ยังไม่ทำ')` — **ลบ** `(${quiz.attempt_count} ครั้ง)`
  - ป้าย ผ่าน/ไม่ผ่าน คงเงื่อนไข `quiz.completed && ...` เดิม
- บรรทัด "ล่าสุด:" (1050–1052) → `ส่งเมื่อ: {{ new Date(quiz.completed_at).toLocaleDateString('th-TH') }}` (เงื่อนไข `v-if="quiz.completed && quiz.completed_at"`)
- ลิงก์ "ทำแบบทดสอบ" (1062–1066): ข้อความตามสถานะ `quiz.in_progress ? 'ทำต่อ' : (quiz.completed ? 'สอบแก้' : 'เริ่มทำ')`
  · class เพิ่ม `inline-flex min-h-[44px] items-center px-3 sm:min-h-0 sm:py-1` (คงสีเดิม) · เงื่อนไข `v-if="!quiz.passed"` คงเดิม

## เกณฑ์ผ่าน (Claude รันเอง)
```bash
cd C:/wamp64/www/nuxnan/ui
M=components/learn/course/MyProgressDetails.vue
grep -c "confirm.isConfirmed" $M                 # = 0
grep -c "/appeals" $M                            # = 1
grep -c "ทำแล้ว (" $M                            # = 0
grep -c "total_earned_score" $M                  # ≥ 1
grep -c "in_progress" $M                         # ≥ 2
grep -c "canShowScore" $M                        # = 11 (ห้ามเปลี่ยน — ก่อนแก้ = 11)
grep -o "dark:" $M | wc -l                       # ≥ 130 (ก่อนแก้ = 122)
git diff --stat -- $M                            # deletion ≤ 25
compile SFC (@vue/compiler-sfc compileScript inlineTemplate)
```
**Claude เปิดจอจริง (บัญชีนักเรียน) ที่ 375 → 768 → 1280** หน้า `/Learn/Courses/{id}/my-progress`:
- ตัวเลข "คะแนนรวม" ตรงกับ `total_earned_score / total_max_score` ของคนนั้น (เทียบกับหน้าสรุปคะแนนของครูหรือ tinker `calculateGradeData`) · วงแหวนเกรดกับวงแหวนคะแนนไปทางเดียวกัน
- ข้อสอบที่กดเริ่มแต่ยังไม่ส่ง ขึ้น "ทำค้าง" + ปุ่ม "ทำต่อ" · ที่ส่งแล้ว ขึ้น "ส่งแล้ว" + "ส่งเมื่อ …" · ไม่มี "(1 ครั้ง)"
- กล่องยืนยันเกรด/อุทธรณ์: ตอนนี้ไม่มีใครอยู่ `pending_acceptance` (0 คน) → **ตรวจได้แค่จากโค้ด** · ห้ามเปลี่ยนสถานะคนจริงใน dev เพื่อทดสอบ ถ้าจะทดสอบให้ถามเจ้าของก่อน
- ทุกจอไม่มีเลื่อนแนวนอน · console ไม่มี error
