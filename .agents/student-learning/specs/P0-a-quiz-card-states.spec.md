# สเปค P0-a — การ์ดข้อสอบรายวิชา (`QuizPost.vue`): ปุ่มเดียวตามสถานะ · เลิกโชว์ "ยังไม่เปิด" ผิดที่

> แผนแม่: `C:\wamp64\www\nuxnan\.agents\plans\student-learning-ux.md` (F13 F15 F16 F17 · ข้อ 5.6 · ข้อ 6 แถว P0-a)
> ฐานโค้ด: `main` @ `4352d37e` · ไฟล์ยาว 312 บรรทัด — เลขบรรทัด ณ 2026-11-28
> ใช้ `quiz.is_open` จาก P0-i ถ้ามี · ถ้ายังไม่มีให้คิดจาก `start_date` เอง (ข้อ 1) → รันก่อนหรือหลัง P0-i ก็ได้
> **ไม่อยู่ใน shard นี้:** ทำการ์ดให้เตี้ยลง/ตัดหัวไล่สี 192px (= P1-h) · สถานะสิทธิ์สอบ มส บนการ์ด (= P1-h) · ค่าทำหลังกำหนด (= P2-a)

## ข้อห้ามประจำ
- ห้าม `git commit` · `git push` · `php artisan migrate` · `npm run build` · แตะ `.env` · ห้ามแตะ `api/`
- ห้ามแตะไฟล์นอกรายการ · template ต้องมี root element เดียว (`<article>` เดิม)
- `<Icon` ต้อง `import { Icon } from '@iconify/vue'` (มีอยู่แล้ว ห้ามลบ)
- ห้ามเปลี่ยน props / emits ของ component (หน้าแม่ `quizzes/index.vue` ใช้ `@start` → ไปหน้า attempt อยู่แล้ว)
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
ปัญหาปัจจุบัน:
- ป้ายขวาบน "เผยแพร่แล้ว/ฉบับร่าง" (บรรทัด 44–53) โชว์ให้**นักเรียน**ด้วย — เป็นข้อมูลของครู
- ปุ่ม "เริ่มทำแบบทดสอบ" (บรรทัด 193–202) โชว์เสมอ **และ**กล่อง "ยังไม่เปิด" (204–207) ก็โชว์พร้อมกันเมื่อ `!isAvailable`
  · `isAvailable` (261–266) เป็น false ทั้งก่อนวันเปิด **และหลังวันสิ้นสุด** → ข้อสอบที่เลยกำหนดขึ้น "ยังไม่เปิด" ทั้งที่ยังทำได้
- ปุ่ม "ทำแบบทดสอบอีกครั้ง" ทั้งที่ระบบเปิดกระดาษเดิมให้แก้ (เจ้าของเรียกว่า "สอบแก้")
- ทำค้าง (มีแถวผลแต่ยังไม่ส่ง) ไม่มีอะไรบอก
- ป้ายเวลา "20 นาที" ทำให้เข้าใจว่ามีจำกัดเวลา — เจ้าของเคาะแล้วว่าเป็น**เวลาแนะนำ** ไม่บังคับ (D3)

กติกาที่ต้องสะท้อน (เจ้าของเคาะ 2026-11-28):
- ก่อนวันเปิด = ยังทำไม่ได้ (D4.1) · **เลยกำหนดส่งแล้วยังทำได้เสมอ** (D4) · เวลาเป็นเวลาแนะนำ (D3)
- `quiz.current_result` = แถวผลของนักเรียนคนนี้ (มีเมื่อเคยกดเริ่ม) · `completed_at` มีค่า = ส่งแล้ว · `attempted_questions` = จำนวนข้อที่บันทึกแล้ว

## ไฟล์ที่แก้ได้
1. `C:\wamp64\www\nuxnan\ui\components\learn\course\quiz\QuizPost.vue` — ไฟล์เดียว

## การแก้

### 1) script — แทน `isAvailable` ด้วยสถานะที่ชัด
- ลบ `isAvailable` (บรรทัด 260–266) แล้วเพิ่ม:
```ts
const now = () => new Date()

// D4.1 — ใช้ค่าจาก backend (P0-i) ก่อน ถ้าไม่มีค่อยคิดจาก start_date
const notOpen = computed(() => {
  if (props.quiz.is_open !== undefined && props.quiz.is_open !== null) return props.quiz.is_open === false
  return !!props.quiz.start_date && new Date(props.quiz.start_date) > now()
})
const inProgress = computed(() => !!props.quiz.current_result && !props.quiz.current_result.completed_at)
// D4 — เลยกำหนดส่งแล้วยังทำได้ ใช้แค่บอกสถานะ
const isOverdue = computed(() => !!props.quiz.end_date && new Date(props.quiz.end_date) < now())
const overdueDays = computed(() => {
  if (!isOverdue.value) return 0
  return Math.floor((now().getTime() - new Date(props.quiz.end_date).getTime()) / 86_400_000)
})
const overdueText = computed(() => overdueDays.value >= 1
  ? `เลยกำหนดส่ง ${overdueDays.value} วัน · ยังทำได้`
  : 'เลยกำหนดส่งแล้ว · ยังทำได้')

// ป้ายสถานะของนักเรียน (ลำดับความสำคัญจากบนลงล่าง)
const studentState = computed(() => {
  if (notOpen.value) return { text: 'ยังไม่ถึงวันเปิด', color: 'bg-gray-600/90 text-white', icon: 'fluent:lock-closed-24-filled' }
  if (inProgress.value) return { text: 'ทำค้าง', color: 'bg-amber-500/90 text-white', icon: 'fluent:hourglass-half-24-filled' }
  if (hasAttempted.value) return { text: 'ส่งแล้ว', color: 'bg-emerald-500/90 text-white', icon: 'fluent:checkmark-circle-24-filled' }
  if (isOverdue.value) return { text: overdueText.value, color: 'bg-orange-500/90 text-white', icon: 'fluent:clock-alarm-24-filled' }
  return { text: 'ทำได้', color: 'bg-indigo-500/90 text-white', icon: 'fluent:play-circle-24-filled' }
})

const startLabel = computed(() => {
  if (props.isAdmin) return 'ทดสอบ (Admin)'
  if (inProgress.value) return 'ทำต่อ'
  if (hasAttempted.value) return 'สอบแก้'
  return 'เริ่มทำ'
})
const startIcon = computed(() => {
  if (inProgress.value) return 'fluent:play-24-filled'
  if (hasAttempted.value) return 'fluent:arrow-rotate-clockwise-24-filled'
  return 'fluent:play-circle-24-filled'
})
```
(`hasAttempted` เดิมบรรทัด 281–283 ใช้ต่อได้ แต่ต้องประกาศก่อน `studentState` — ย้ายตำแหน่งได้ ห้ามเปลี่ยนตรรกะ)

### 2) template — ป้ายขวาบน (บรรทัด 44–53)
- `<span>` เดิมที่โชว์ `status` ใส่ `v-if="isAdmin"`
- เพิ่ม `<span v-else>` ตำแหน่งเดียวกัน ใช้ `studentState` (class ชุดเดียวกับของเดิม แต่สีจาก `studentState.color`) · ข้อความ `whitespace-nowrap`

### 3) ป้ายเวลา (บรรทัด 40)
`{{ timeLimit }} นาที` → `แนะนำ {{ timeLimit }} นาที`

### 4) แถววันที่ (บรรทัด 128–137)
- "เริ่ม:" → "เปิดให้ทำ:" · "สิ้นสุด:" → "กำหนดส่ง:"
- ต่อท้ายใน `<div>` เดียวกัน: แถวใหม่เมื่อ `!isAdmin && isOverdue && !hasAttempted`
  `<div class="w-full flex items-center gap-1.5 font-medium text-orange-600 dark:text-orange-400">` + ไอคอน `fluent:clock-alarm-24-regular` `w-4 h-4 flex-shrink-0` + `<span class="min-w-0 break-words">{{ overdueText }}</span>`

### 5) กล่องทำค้าง — ใหม่ ก่อนแถวปุ่ม (ก่อนบรรทัด 183)
`v-if="!isAdmin && inProgress"`:
`<div class="mb-4 flex items-start gap-2 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-900/20 dark:text-amber-300">`
ไอคอน `fluent:hourglass-half-24-regular` `w-5 h-5 flex-shrink-0` + `<p class="min-w-0 flex-1 break-words">ทำค้างอยู่ · บันทึกคำตอบแล้ว {{ quiz.current_result.attempted_questions || 0 }} จาก {{ questionsCount }} ข้อ — กด "ทำต่อ" แล้วกด "ส่งข้อสอบ" เมื่อทำเสร็จ</p>`

### 6) แถวปุ่ม (บรรทัด 184–207)
- แถว: `flex flex-col gap-3 sm:flex-row sm:items-center` (มือถือปุ่มซ้อนกัน เต็มกว้าง)
- ปุ่ม "รายละเอียด": เพิ่ม `min-h-[44px]` · `sm:flex-1`
- ปุ่มหลัก: เงื่อนไข `v-if="isAdmin ? questionsCount > 0 : !notOpen"` · `min-h-[44px] sm:flex-[2]` · ไอคอน `startIcon` · ข้อความ `startLabel` · สีพื้นเดิม (admin เทาเข้ม / สอบแก้ ฟ้า / อื่น ๆ ม่วง)
- กล่องเทา: `v-if="!isAdmin && notOpen"` (แทนเงื่อนไข `!isAvailable` เดิม) · `min-h-[44px] sm:flex-[2]` ·
  ข้อความ `เปิดให้ทำ {{ formatDate(quiz.start_date) }}` · `aria-disabled="true"` · คงไอคอนกุญแจ
- **ห้ามมีกรณีที่ปุ่มหลักกับกล่องเทาโชว์พร้อมกัน**

### 7) การ์ดผล (บรรทัด 143–181) — คงเดิม

## เกณฑ์ผ่าน (Claude รันเอง)
```bash
cd C:/wamp64/www/nuxnan/ui
F=components/learn/course/quiz/QuizPost.vue
grep -c "isAvailable" $F                    # = 0
grep -c "ยังไม่เปิด" $F                      # = 0 ("ยังไม่ถึงวันเปิด" ไม่นับ เพราะไม่มีสตริงนี้อยู่ข้างใน)
grep -c "ทำแบบทดสอบอีกครั้ง\|เริ่มทำแบบทดสอบ" $F   # = 0
grep -c "สอบแก้" $F                          # ≥ 1
grep -c "แนะนำ" $F                           # ≥ 1
grep -c "กำหนดส่ง" $F                        # ≥ 2
grep -o "dark:" $F | wc -l                  # ≥ 39 (ก่อนแก้ = 37)
compile SFC (@vue/compiler-sfc compileScript inlineTemplate)
```
**Claude เปิดจอจริง (บัญชีนักเรียน) ที่ 375 → 768 → 1280** หน้า `/Learn/Courses/{id}/quizzes`:
ข้อสอบที่เลยกำหนด (รายวิชา 22–25 เกือบทุกชุด): ป้ายส้ม "เลยกำหนดส่ง N วัน · ยังทำได้" + ปุ่ม "เริ่มทำ" อย่างเดียว ไม่มี "ยังไม่เปิด" ·
ข้อที่ส่งแล้ว: ป้าย "ส่งแล้ว" + การ์ดผล + ปุ่ม "สอบแก้" · ข้อที่ทำค้าง: กล่องส้มบอกจำนวนที่บันทึก + ปุ่ม "ทำต่อ" ·
นักเรียนไม่เห็นคำว่า "เผยแพร่แล้ว" · บัญชีครูยังเห็น "เผยแพร่แล้ว/ฉบับร่าง" · ไม่มีเลื่อนแนวนอน (`scrollWidth <= innerWidth`) · console ไม่มี error
(สถานะ "ยังไม่ถึงวันเปิด" ทดสอบด้วยข้อสอบที่ครูตั้งวันเปิดล่วงหน้า — ถ้าไม่มี ให้ตรวจจากโค้ด + เทสต์ของ P0-i)
