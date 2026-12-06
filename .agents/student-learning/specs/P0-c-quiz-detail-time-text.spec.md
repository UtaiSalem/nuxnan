# สเปค P0-c — หน้ารายละเอียดข้อสอบ + ฟอร์มครู: เวลาเป็น "เวลาแนะนำ" · "เปิดให้ทำ" · "กำหนดส่ง" ตามที่ระบบทำจริง

> แผนแม่: `C:\wamp64\www\nuxnan\.agents\plans\student-learning-ux.md` (F15 F16 F17 F24 · D3 D4 D4.1 · ข้อ 5.6 · ข้อ 6 แถว P0-c)
> ฐานโค้ด: `main` @ `4352d37e` · เลขบรรทัด ณ 2026-11-28 — ถ้าเลื่อนให้หาจากข้อความที่ยกมา
> **รันหลัง P0-i, P0-b1, P0-b2** — ข้อความในกล่องกติกาอ้างปุ่ม "บันทึกคำตอบ" (P0-b1) · การบันทึกข้อที่เลือกค้างตอนส่ง (P0-b2) · การล็อกวันเปิด (P0-i)
> **ไม่อยู่ใน shard นี้:** กล่อง "ก่อนเริ่ม" แบบเต็ม + สถานะ มส บนหน้านี้ (= P1-h) · ตารางผลของครู · ค่าทำหลังกำหนด (= P2-a)

## ข้อห้ามประจำ
- ห้าม `git commit` · `git push` · `php artisan migrate` · `npm run build` · แตะ `.env` · ห้ามแตะ `api/`
- ห้ามแตะไฟล์นอกรายการ · template ต้องมี root element เดียว · `<Icon` ต้อง `import { Icon } from '@iconify/vue'` (มีอยู่แล้วทั้ง 3 ไฟล์)
- ห้ามแตะส่วนของครูใน `index.vue` (`v-else` ฝั่ง `isCourseAdmin` · ตารางผล · ปุ่มคัดลอก/แก้ไข/ลบ) และตรรกะบันทึกของฟอร์ม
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
กติกาที่เจ้าของเคาะ (2026-11-28):
- **D3** เวลาเป็น "เวลาแนะนำ" — ไม่ตัดเวลา ไม่ส่งให้อัตโนมัติ ไม่หักคะแนน (หน้าสอบนับขึ้นอยู่แล้ว)
- **D4** วันสิ้นสุด = "กำหนดส่ง" — เลยแล้วยังเริ่ม/ทำต่อ/สอบแก้ได้
- **D4.1** ก่อนวันเปิดนักเรียนเริ่มทำไม่ได้ (backend = P0-i · `quiz.is_open`)

สิ่งที่หน้าจอพูดผิดอยู่ตอนนี้:
- `index.vue:423` "เมื่อกดปุ่มเริ่มทำ เวลาจะนับถอยหลังทันที" — ไม่จริง
- `index.vue:245` ป้าย "เผยแพร่แล้ว/ฉบับร่าง" โชว์ให้นักเรียน · `index.vue:249` "20 นาที" เหมือนเวลาจำกัด
- `index.vue:288,297` "เริ่มทำได้ตั้งแต่" / "สิ้นสุดเมื่อ" · ปุ่ม `index.vue:420` "ทำแบบทดสอบอีกครั้ง" (จริง ๆ คือเปิดกระดาษเดิม = "สอบแก้")
- ฟอร์มครู: `create.vue:399` "เวลาในการทำข้อสอบ (นาที)" · `:435` "เริ่มทำได้ตั้งแต่" · `:448` "สิ้นสุดเมื่อ"
  · `edit.vue:614` "เวลา (นาที)" · `:633` "เริ่ม" · `:637` "สิ้นสุด" · ข้อความผิดพลาด `edit.vue:143,145,616,639`

## ไฟล์ที่แก้ได้
1. `C:\wamp64\www\nuxnan\ui\pages\Learn\Courses\[id]\quizzes\[quizId]\index.vue` — script ส่วนนักเรียน + template ส่วนหัว/วันที่/พื้นที่ปุ่มของนักเรียนเท่านั้น
2. `C:\wamp64\www\nuxnan\ui\pages\Learn\Courses\[id]\quizzes\create.vue` — เฉพาะป้าย/คำอธิบายของ 3 ช่อง
3. `C:\wamp64\www\nuxnan\ui\pages\Learn\Courses\[id]\quizzes\[quizId]\edit.vue` — เฉพาะป้าย/คำอธิบาย/ข้อความผิดพลาดของ 3 ช่อง

## การแก้

### 1) `index.vue` — script (เพิ่มต่อจาก `getStatusBadge` ≈ บรรทัด 185)
```ts
// D4.1 — ค่าจาก backend (P0-i: quiz.is_open) ก่อน ไม่มีค่อยคิดจาก start_date
const notOpen = computed(() => {
  const q = quiz.value
  if (!q) return false
  if (q.is_open !== undefined && q.is_open !== null) return q.is_open === false
  return !!q.start_date && new Date(q.start_date) > new Date()
})
const isSubmitted = computed(() => !!quiz.value?.current_result?.completed_at)
const inProgress = computed(() => !!quiz.value?.current_result && !quiz.value.current_result.completed_at)
const isOverdue = computed(() => !!quiz.value?.end_date && new Date(quiz.value.end_date) < new Date())
const startLabel = computed(() => {
  if (notOpen.value) return `เปิดให้ทำ ${formatDate(quiz.value?.start_date)}`
  if (inProgress.value) return 'ทำต่อ'
  if (isSubmitted.value) return 'สอบแก้'
  return 'เริ่มทำ'
})
```
- `startQuiz()` บรรทัดแรกเพิ่ม `if (notOpen.value) return`

### 2) `index.vue` — template
- **ป้ายสถานะ** (บรรทัด 244–246): ใส่ `v-if="isCourseAdmin"` ที่ `<span>`
- **ป้ายเวลา** (บรรทัด 249): `{{ quiz.time_limit }} นาที` → `แนะนำ {{ quiz.time_limit }} นาที`
- **วันที่** (บรรทัด 281–302):
  - div ข้อความทั้งสองฝั่ง (ที่ครอบ `<p class="text-gray-500">`) ใส่ `class="min-w-0 flex-1 break-words"` · กล่องไอคอนใส่ `flex-shrink-0`
  - "เริ่มทำได้ตั้งแต่" → **"เปิดให้ทำ"** · ค่า: `quiz.start_date ? formatDate(quiz.start_date) : 'ทำได้ทันที'`
  - "สิ้นสุดเมื่อ" → **"กำหนดส่ง"** · ค่า: `quiz.end_date ? formatDate(quiz.end_date) : 'ไม่มีกำหนด'`
  - ใต้ค่ากำหนดส่ง เมื่อ `!isCourseAdmin && isOverdue && !isSubmitted`:
    `<p class="mt-0.5 text-xs font-medium text-orange-600 dark:text-orange-400">เลยกำหนดแล้ว · ยังทำได้</p>`
- **พื้นที่ปุ่มของนักเรียน** (ใน `v-if="!isCourseAdmin"` บรรทัด 306–425) — ส่วน ExamEligibilityPanel / รอบแก้ตัว / ผลการทดสอบ **คงเดิม** แก้เฉพาะ:
  - ใต้หัว "ผลการทดสอบของคุณ" (บรรทัด 372) เพิ่ม `<p class="-mt-2 mb-2 text-center text-xs text-gray-500 dark:text-gray-400">ส่งเมื่อ {{ formatDate(quiz.current_result.completed_at) }}</p>`
  - ก่อนปุ่มเริ่ม (บรรทัด 415) เพิ่มกล่องทำค้าง `v-if="inProgress"`:
    `<div class="mx-auto mb-4 flex max-w-md items-start gap-2 rounded-xl border border-amber-200 bg-amber-50 p-3 text-left text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-900/20 dark:text-amber-300">`
    + ไอคอน `fluent:hourglass-half-24-regular` `h-5 w-5 flex-shrink-0` + `<p class="min-w-0 flex-1 break-words">ทำค้างอยู่ · บันทึกคำตอบแล้ว {{ quiz.current_result.attempted_questions || 0 }} จาก {{ quiz.questions_count ?? 0 }} ข้อ</p>`
  - ปุ่มเริ่ม (บรรทัด 415–421): `:disabled="notOpen"` · ข้อความ `{{ startLabel }}` · ไอคอน: notOpen = `fluent:lock-closed-24-filled` · สอบแก้ = `fluent:arrow-rotate-clockwise-24-filled` · อื่น ๆ = เดิม
    · class: `inline-flex min-h-[44px] w-full items-center justify-center gap-3 rounded-xl px-6 py-3 text-base font-bold sm:w-auto sm:px-8 sm:py-4 sm:text-lg`
    + `:class="notOpen ? 'cursor-not-allowed bg-gray-200 text-gray-500 dark:bg-gray-700 dark:text-gray-400' : 'bg-gradient-to-r from-purple-600 to-indigo-600 text-white transition-all duration-300 hover:scale-105 hover:shadow-lg'"`
  - ข้อความ "เมื่อกดปุ่มเริ่มทำ เวลาจะนับถอยหลังทันที" (บรรทัด 422–424) **ลบทิ้ง** แทนด้วย:
    - เมื่อ `!isSubmitted`: `<ul class="mx-auto mt-4 max-w-md space-y-2 text-left text-sm text-gray-600 dark:text-gray-300">` แต่ละข้อเป็น `<li class="flex items-start gap-2">` + ไอคอน `fluent:checkmark-circle-16-regular` `mt-0.5 h-4 w-4 flex-shrink-0 text-indigo-500` + `<span class="min-w-0 flex-1 break-words">`:
      1. (เมื่อมี `quiz.time_limit`) `เวลาแนะนำ {{ quiz.time_limit }} นาที — ใช้เกินได้ ไม่หักคะแนน ระบบไม่ส่งให้เอง`
      2. `เลือกคำตอบแล้วกด "บันทึกคำตอบ" ทีละข้อ · ข้อที่เลือกค้างไว้ ระบบบันทึกให้ตอนกด "ส่งข้อสอบ"`
      3. `ตอบครั้งแรกฟรี · แก้คำตอบที่บันทึกแล้วมีค่าแก้ตามที่ครูตั้ง`
      4. `กด "ส่งข้อสอบ" เมื่อทำเสร็จ แล้วรู้คะแนนทันที`
      5. (เมื่อ `isOverdue`) `เลยกำหนดส่งแล้วก็ยังทำได้`
    - เมื่อ `isSubmitted`: `<p class="mx-auto mt-4 max-w-md break-words text-sm text-gray-600 dark:text-gray-300">"สอบแก้" คือเปิดกระดาษคำตอบเดิม — ข้อที่ตอบแล้วยังอยู่ แก้ได้ทีละข้อ (มีค่าแก้ตามที่ครูตั้ง) · ข้อที่ยังว่างตอบได้ฟรี · คะแนนคิดใหม่ทันทีที่บันทึก</p>`

### 3) `create.vue`
- บรรทัด 399 ป้าย → `เวลาแนะนำ (นาที)` (คง `*`) · ใต้ input (หลังบรรทัด ~407) เพิ่ม
  `<p class="mt-1 text-xs text-gray-500 dark:text-gray-400">ใช้บอกนักเรียนให้กะเวลา · ระบบไม่ตัดเวลา ไม่ส่งให้อัตโนมัติ และไม่หักคะแนน</p>`
- บรรทัด 435 ป้าย → `เปิดให้ทำ` · ใต้ VueDatePicker เพิ่ม `<p ...>ก่อนเวลานี้นักเรียนเห็นข้อสอบแต่ยังเริ่มทำไม่ได้ · เว้นว่าง = ทำได้ทันทีที่เผยแพร่</p>`
- บรรทัด 448 ป้าย → `กำหนดส่ง` · ใต้ VueDatePicker เพิ่ม `<p ...>เลยกำหนดแล้วนักเรียนยังทำได้ (สำหรับคนที่เข้าเรียนทีหลังและสอบแก้) · ใช้เรียงงานค้างและเตือนนักเรียน</p>`
  (class ของ `<p>` สองอันหลังเหมือนอันแรก)

### 4) `edit.vue`
- บรรทัด 614 ป้าย `เวลา (นาที)` → `เวลาแนะนำ (นาที)` · หลังบรรทัด 616 เพิ่ม `<p>` คำอธิบายเดียวกับ create
- บรรทัด 633 `เริ่ม` → `เปิดให้ทำ` + คำอธิบายเดียวกับ create · บรรทัด 637 `สิ้นสุด` → `กำหนดส่ง` + คำอธิบาย (ต่อจาก `<p>` error บรรทัด 639)
- ข้อความผิดพลาด: บรรทัด 143 และ 616 `เวลาต้องมากกว่า 0 นาที` → `เวลาแนะนำต้องมากกว่า 0 นาที` ·
  บรรทัด 145 และ 639 `วันสิ้นสุดต้องอยู่หลังวันเริ่มต้น` → `กำหนดส่งต้องอยู่หลังวันเปิดให้ทำ`

## เกณฑ์ผ่าน (Claude รันเอง)
```bash
cd C:/wamp64/www/nuxnan/ui
I="pages/Learn/Courses/[id]/quizzes/[quizId]/index.vue"; C="pages/Learn/Courses/[id]/quizzes/create.vue"; E="pages/Learn/Courses/[id]/quizzes/[quizId]/edit.vue"
grep -c "นับถอยหลัง" "$I"                         # = 0
grep -c "ทำแบบทดสอบอีกครั้ง\|เริ่มทำได้ตั้งแต่\|สิ้นสุดเมื่อ" "$I" "$C"   # = 0 ทั้งสองไฟล์
grep -c "เวลาแนะนำ" "$I" "$C" "$E"                # ≥ 1 ทุกไฟล์
grep -c "กำหนดส่ง" "$I" "$C" "$E"                 # ≥ 1 ทุกไฟล์
grep -c "วันสิ้นสุด\|วันเริ่มต้น" "$E"              # = 0
grep -o "dark:" "$I" | wc -l                       # ≥ 89 (ก่อนแก้ = 89)
git diff --stat                                    # 3 ไฟล์ · deletion ของ create/edit ≤ 8 ต่อไฟล์
compile SFC ทั้ง 3 ไฟล์ (@vue/compiler-sfc compileScript inlineTemplate)
```
**Claude เปิดจอจริงที่ 375 → 768 → 1280:**
บัญชีนักเรียน: ข้อสอบที่เลยกำหนด → ป้าย "แนะนำ N นาที" · "กำหนดส่ง …" + "เลยกำหนดแล้ว · ยังทำได้" · ปุ่ม "เริ่มทำ"/"ทำต่อ"/"สอบแก้" ตามสถานะ · กล่องกติกา 4–5 ข้อ ไม่มีคำว่านับถอยหลัง · ไม่มีป้าย "เผยแพร่แล้ว" ·
บัญชีครู: ป้าย "เผยแพร่แล้ว" ยังอยู่ · ฟอร์มสร้าง/แก้ไขมีป้ายใหม่ + คำอธิบาย 3 ช่อง · บันทึกฟอร์มยังทำงาน (ไม่ต้องกดบันทึกข้อสอบจริงบน dev ถ้าไม่จำเป็น) ·
ทุกจอ: ไม่มีเลื่อนแนวนอน · console ไม่มี error
