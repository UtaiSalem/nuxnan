# P2-a2 — ค่าทำหลังกำหนด (หน้าเว็บ) · rev 2 (แก้ตาม Codex review 9 ข้อ)

**ฐาน:** backend P2-a1 อยู่บน `main` แล้ว (`715412ef` `92f352c7`) · migration รันบน dev แล้ว · ทุกข้อสอบค่า 0
**กติกาเจ้าของ (แผน §5.6, D4.2):** ค่าเป็นแต้มรายข้อสอบ ค่าเริ่ม 0 · หักครั้งเดียวตอนเริ่มทำครั้งแรกหลังกำหนด · ทำต่อ/สอบแก้ไม่เสีย ·
สมัครหลังกำหนด / แต้มไม่พอ / แต้มถูกระงับ = ยกเว้นและ**ยังเริ่มทำได้** (ห้ามใส่ด่านเช็คแต้มฝั่งหน้าเว็บ) · **ต้องยืนยันก่อนหัก** · ปุ่มการ์ด "เริ่มทำ · ค่าทำหลังกำหนด N แต้ม" · กล่องก่อนเริ่มบอกค่าหรือเหตุที่ยกเว้น

## สัญญา API (ห้ามแก้ backend)
- `late_fee: { amount:int, due_at:string|null, status:'none'|'paid'|'not_applicable'|'not_due'|'exempt'|'due', reason:'enrolled_after_due'|'points_frozen'|'insufficient_points'|null } | null`
  - `GET /api/courses/{c}/quizzes/{q}` → `res.late_fee` (ระดับบน · **null** สำหรับครู/คนที่ไม่ใช่สมาชิก)
  - `my-learning` → `quizzes[].late_fee` (ไม่ null)
  - `POST /api/courses/{c}/quizzes/{q}/results` body `{ accept_late_fee?: number }`
    - 201 `{ quizResult, late_fee }` — `late_fee` อาจ **null/ไม่มี** (เปิดกระดาษเดิม · มีคนเริ่มพร้อมกัน)
    - 409 `{ code:'LATE_FEE_CONFIRM_REQUIRED', message, late_fee }` — เมื่อ status=due และ `accept_late_fee` ไม่ตรงกับ `late_fee.amount` **พอดี**
- `POST/PUT /api/quizs/{q}/questions/{id}/answers` → 409 `{ code:'QUIZ_START_REQUIRED' }` เมื่อยังไม่มีแถวผลสอบ + ข้อสอบมีค่า + เลยกำหนด (**รวมคนที่ได้รับยกเว้นด้วย**)
- error ของ `useApi` อยู่ที่ `err.data` (ไม่ใช่ `err.response`)
- ฟิลด์ครู: `late_pp_fine` int 0–10000 ใน store/update · `CourseQuizResource.late_pp_fine` · **search endpoint ไม่ส่งฟิลด์นี้**

## หลักออกแบบ (แก้ข้อ 1, 2, 5 ของ Codex)
1. **ผู้ยืนยันมีที่เดียว = `attempt.vue`** ยืนยันด้วยจำนวนจาก **409 ของ POST เท่านั้น** (ค่าสดจากเซิร์ฟเวอร์) → การ์ด/หน้ารายละเอียด**แค่แสดง**ค่าบนปุ่มและกล่องข้อมูล แล้ว `navigateTo('/…/attempt')` **ไม่มี query**
   ⇒ ไม่มีกล่องยืนยันซ้อนสองครั้ง · ไม่มีจำนวนค้างจากข้อมูลเก่า · URL ใด ๆ ไม่นับเป็นการยินยอม
2. **ห้ามอ่าน `route.query.accept_late_fee`** หรือ query อื่นเป็นการยินยอม (grep ต้องไม่เจอ)
3. ไม่แสดงกระดาษ/ไม่เริ่มจับเวลาจนกว่าได้ `quizResult` จริง
4. การยินยอมผูกกับจำนวนเดียว — ถ้า POST ที่ยืนยันแล้วตอบ 409 อีก (ครูเปลี่ยนค่าระหว่างนั้น) ให้**ยืนยันใหม่ด้วยจำนวนใหม่** ห้ามใช้จำนวนเก่า · วนได้สูงสุด 3 รอบ เกินนั้น → แจ้ง "ค่าทำหลังกำหนดเปลี่ยนบ่อยเกินไป กรุณาลองใหม่" แล้วกลับหน้ารายละเอียด
5. กันกดซ้ำ: ระหว่างยืนยัน/POST มี flag `isStarting` เดียว

## ไฟล์ที่แก้ได้ (ใต้ `ui/`) — นอกนี้ห้ามแตะ · ห้ามแตะ `api/`
1. `composables/useQuizLateFee.ts` **(ใหม่)**
   - `export type QuizLateFeeStatus` / `QuizLateFeeReason` / `QuizLateFee` ตามสัญญาข้างบน
   - `lateFeeExemptText(fee)` → `enrolled_after_due`: "คุณสมัครเข้าวิชาหลังกำหนดส่ง จึงได้รับยกเว้นค่าทำหลังกำหนด" · `insufficient_points`: "แต้มของคุณไม่พอ ระบบยกเว้นค่าทำหลังกำหนดให้" · `points_frozen`: "แต้มของคุณถูกระงับอยู่ ระบบยกเว้นค่าทำหลังกำหนดให้"
   - `lateFeeNote(fee | null | undefined): string | null` — ข้อความกล่องก่อนเริ่ม (ตารางสถานะด้านล่าง) · null/none → `null`
   - `isLateFeeDue(fee)` → `fee?.status === 'due' && fee.amount > 0`
   - `confirmLateFee(amount): Promise<boolean>` ผ่าน `useSweetAlert().confirm` — หัวข้อ "ค่าทำหลังกำหนด" · ข้อความ "เริ่มทำข้อสอบนี้หลังกำหนดส่ง มีค่าทำหลังกำหนด {N} แต้ม หักครั้งเดียวตอนนี้ · ทำต่อและสอบแก้ภายหลังไม่เสียเพิ่ม" · ปุ่ม "ยืนยัน เริ่มทำ" / "ยกเลิก"
2. `composables/useMyLearning.ts` — **เพิ่มบรรทัดเดียว** `late_fee: QuizLateFee` ใน interface `MyLearningQuiz` (+ import type จากข้อ 1) · ห้ามแก้อย่างอื่น
3. `components/learn/course/quiz/QuizPost.vue` (มุมนักเรียน) — ใน `studentCta` กิ่งสุดท้าย ("เริ่มทำ") ถ้า `isLateFeeDue(props.learning?.late_fee)` → label `เริ่มทำ · ค่าทำหลังกำหนด ${amount} แต้ม` · กิ่ง "ทำต่อ"/"ดูผล"/มุมครู ห้ามแตะ · ปุ่มเดิมมี `min-w-0 break-words` อยู่แล้ว ห้ามใส่ `whitespace-nowrap` ให้ข้อความนี้
4. `pages/Learn/Courses/[id]/quizzes/index.vue` — **ไม่ต้องแก้** (handleStart ไป `/attempt` ไม่มี query อยู่แล้ว) · ถ้าแก้ = ผิดสเปค
5. `pages/Learn/Courses/[id]/quizzes/[quizId]/index.vue`
   - `const lateFee = ref<QuizLateFee | null>(null)` · ใน useAsyncData ตั้ง `lateFee.value = res.late_fee ?? null` (แบบเดียวกับ `eligibility`)
   - `startLabel`: ลำดับเดิมคงไว้ (เปิดให้ทำ… → ทำต่อ → สอบแก้) · กิ่ง 'เริ่มทำ' ถ้า `isLateFeeDue(lateFee.value)` → `เริ่มทำ · ค่าทำหลังกำหนด ${amount} แต้ม`
   - ปุ่มเริ่มเดิม (`inline-flex … gap-3` + ไอคอน) — ห่อ `{{ startLabel }}` ด้วย `<span class="min-w-0 break-words">`
   - `startQuiz` **ไม่เพิ่มกล่องยืนยัน** (ผู้ยืนยันคือ attempt.vue)
   - กล่อง "ก่อนเริ่ม" (`<ul v-if="!isSubmitted">`): เพิ่ม `<li v-if="lateFeeText">` **แยกต่างหาก ไม่อยู่ใต้ `isOverdue`** (`lateFeeText = computed(() => lateFeeNote(lateFee.value))`) · แถวเดิม "เลยกำหนดส่งแล้วก็ยังทำได้" คงไว้ · ไอคอน `fluent:coin-multiple-24-regular` `text-amber-600 dark:text-amber-400` โครงเดียวกับ `<li>` อื่น
6. `pages/Learn/Courses/[id]/quizzes/[quizId]/attempt.vue`
   - ฟังก์ชันเดียว `startResult(): Promise<any | null>` ใช้กับ **ทั้งสองจุด POST** (กิ่งสอบแก้หลังกด "เปิดกระดาษคำตอบ" และกิ่ง "Start new attempt"):
     ```
     let accept: number | undefined
     for (let round = 0; round < 3; round++) {
       try {
         const res = await api.post(url, accept === undefined ? {} : { accept_late_fee: accept })
         notifyLateFee(res?.late_fee, accept)
         return res.quizResult
       } catch (err) {
         if (err?.data?.code !== 'LATE_FEE_CONFIRM_REQUIRED') throw err   // ให้ catch เดิม (QUIZ_NOT_OPEN ฯลฯ) จัดการ
         const amount = Number(err.data?.late_fee?.amount)
         if (!Number.isInteger(amount) || amount <= 0) throw err
         if (!(await confirmLateFee(amount))) return null                 // ยกเลิก
         accept = amount
       }
     }
     แจ้ง warning "ค่าทำหลังกำหนดเปลี่ยนบ่อยเกินไป กรุณาลองใหม่" แล้ว return null
     ```
   - ผลเป็น `null` → `isLeavingConfirmed.value = true` · `router.replace('/Learn/Courses/{courseId}/quizzes/{quizId}')` · return (**ห้าม** ตั้ง `quizResult` / เริ่ม timer)
   - `notifyLateFee(fee, accept)`: `status==='paid' && accept !== undefined` → `toast('หักค่าทำหลังกำหนด {amount} แต้มแล้ว','success')` · `status==='paid' && accept === undefined` → ไม่แจ้ง · `status==='exempt'` → `toast(lateFeeExemptText(fee),'info')` · null/อื่น ๆ → ไม่แจ้ง
   - **ไม่แสดงกระดาษก่อนมีผลสอบ:** เพิ่ม `&& quizResult` ใน `v-else-if="quiz"` (~บรรทัด 349) หรือย้าย `quiz.value = res.quiz` ไปหลังได้ผลสอบ — เลือกแบบที่กล่องสอบแก้และ ContentLoader ยังทำงาน · ใน catch เดิม ถ้ายังไม่มี `quizResult` → ห้ามแสดงกระดาษ
   - `isStarting` กัน `fetchQuiz`/`startResult` ซ้อน
   - `restartFromStartRequired()` สำหรับข้อ 7: ถ้า `isStarting` → return · เรียก `startResult()` → ได้ผล ตั้ง `quizResult.value` แล้ว toast info "เริ่มทำแล้ว กด บันทึกคำตอบ อีกครั้ง" · null → กลับหน้ารายละเอียด
7. `components/learn/course/questions/QuestionsListViewer.vue` — ใน `catch (e)` ของการบันทึกคำตอบ **ก่อน**กิ่ง 422: ถ้า `e?.data?.code === 'QUIZ_START_REQUIRED'` → `emit('start-required')` ครั้งเดียวต่อรอบ (flag รีเซ็ตเมื่อบันทึกสำเร็จ) · ไม่แสดง Swal error · คืน `false` · **ห้ามล้างคำตอบที่เลือกค้าง** · เพิ่ม `'start-required'` ใน defineEmits · `attempt.vue` ฟัง `@start-required="restartFromStartRequired"`
8. `pages/Learn/Courses/[id]/quizzes/create.vue` · 9. `components/learn/course/quiz/QuizCreateModal.vue` · 10. `pages/Learn/Courses/[id]/quizzes/[quizId]/edit.vue`
   - ช่อง "ค่าทำหลังกำหนด (แต้ม)" วางต่อจาก "เกณฑ์ผ่าน" · `<input id type="number" inputmode="numeric" min="0" max="10000" step="1">` + `<label for>` (id ไม่ซ้ำในหน้า) · `min-h-[44px]` · dark ครบ
   - คำอธิบายใต้ช่อง (`text-xs break-words`): "หักครั้งเดียวตอนนักเรียนเริ่มทำครั้งแรกหลังกำหนดส่ง · 0 = ไม่มีค่า · คนที่สมัครหลังกำหนดหรือแต้มไม่พอได้รับยกเว้น · ทำต่อและสอบแก้ไม่เสียเพิ่ม"
   - default `late_pp_fine: 0` · ช่องว่าง/NaN → 0 ก่อนส่ง · validate **ทั้ง 3 ฟอร์ม** `Number.isInteger(v) && v >= 0 && v <= 10000` ไม่ผ่าน = "ค่าทำหลังกำหนดต้องเป็นจำนวนเต็ม 0–10000" (ตามแบบ validate เดิมของแต่ละไฟล์) · payload ส่ง `late_pp_fine` **และคง `passing_score` เดิม**
   - "นำค่ามาใช้" จากรายการค้นหา (create.vue ~105, modal ~89): ตั้ง `late_pp_fine = 0` (search ไม่ส่งค่า — ห้ามเดา)
   - modal: ตอนปิด/รีเซ็ตฟอร์ม (~229–239) ตั้ง `late_pp_fine = 0`
   - edit: populate `form.late_pp_fine = quiz.value.late_pp_fine ?? 0` · เพิ่มใน `isDirty` · validate ใน errs · payload

## ตารางข้อความกล่องก่อนเริ่ม (`lateFeeNote`)
| status | ข้อความ |
|---|---|
| `due` | "ค่าทำหลังกำหนด {N} แต้ม หักครั้งเดียวตอนกดเริ่มทำ (ระบบถามยืนยันก่อน)" |
| `not_due` (amount>0) | "ถ้าเริ่มทำครั้งแรกหลังกำหนดส่ง มีค่าทำหลังกำหนด {N} แต้ม" |
| `exempt` | `lateFeeExemptText(fee)` |
| `paid` | "จ่ายค่าทำหลังกำหนดแล้ว · ทำต่อและสอบแก้ไม่เสียเพิ่ม" |
| `not_applicable` | "เริ่มทำไว้แล้ว จึงไม่มีค่าทำหลังกำหนด" |
| `none` / null | ไม่แสดงแถว |

## กติกา UI บังคับ (mobile-first — ห้ามละเมิด)
- class ไม่มี prefix = มือถือ แล้วค่อย `sm:` `md:` `lg:` · ห้าม desktop-first · ห้าม `hidden` ซ่อนข้อมูลค่า
- ปุ่ม/ช่องกรอก ≥ 44px · ป้ายปุ่มที่ยาวขึ้นต้อง**ตัดบรรทัดได้** (`min-w-0 break-words`) ไอคอน `flex-shrink-0` · ห้ามทำให้หน้าเลื่อนแนวนอนที่ 375px
- `<script setup lang="ts">` · API ผ่าน `useApi` (ที่ใช้อยู่ในไฟล์) อ่าน error ที่ `err.data` · ห้าม `$fetch` · import ด้วย path เต็ม
- กล่องยืนยันผ่าน `useSweetAlert` (รองรับ dark แล้ว) · dark mode ทุก element ที่มีสี · **ห้ามสีแดง/ชมพู/rose** กับค่าหรือสถานะการเรียน (ใช้ amber)
- คำต้องห้ามในข้อความที่เพิ่ม: "ภาระงาน" · "แบบฝึกหัด" · "เสร็จสิ้น" · "หมดเขต" · "ปิดแล้ว" · "ค่าปรับ"
- ห้ามรัน `npm run build` (เจ้าของรันเอง) · ห้าม commit

## เกณฑ์ผ่าน (Claude ตรวจเอง)
- `git diff --stat` มีเฉพาะไฟล์ 1–3, 5–10 · `quizzes/index.vue` ไม่ถูกแก้
- grep `accept_late_fee` ใน `ui/` เจอเฉพาะ `attempt.vue` · attempt.vue ไม่อ่าน `route.query` เพื่อค่า
- `$fetch` ไม่เพิ่ม · คำต้องห้ามในบรรทัดที่เพิ่ม = 0 · `red-|rose-|pink-` ในบรรทัดที่เพิ่ม = 0
- SFC ทุกไฟล์ parse ได้ · `npx vue-tsc --noEmit` ไม่มี error **ใหม่** ในไฟล์ที่แก้
- จอจริง (Claude): ตั้งค่า 10 แต้มให้ข้อสอบ dev ที่เลยกำหนด 1 ชุด → user 2: การ์ด/ปุ่มแสดงค่า · ยกเลิก = กลับหน้ารายละเอียด ไม่หัก ไม่มีแถวผลสอบ · ยืนยัน = หัก 10 ครั้งเดียว + toast · ครูเปลี่ยนค่าระหว่างกล่องเปิด → ถามใหม่ด้วยค่าใหม่ · `/attempt?accept_late_fee=10` ตรง ๆ ยังถาม · ทำต่อ/สอบแก้ไม่ถาม · ครูแก้เฉพาะค่าแล้วบันทึกได้ · modal เปิดใหม่ค่ากลับ 0 · 375 / 768 / 1280 + dark · **จบแล้วคืนค่า 0 คืนแต้ม ลบแถวทดสอบ**
