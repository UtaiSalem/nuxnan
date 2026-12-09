# P2-a2 — ค่าทำหลังกำหนด (หน้าเว็บ) · ร่าง — ยังไม่ผ่าน Codex review

ต่อจาก P2-a1 (backend commit `715412ef` + เทสต์ `ac` บน branch `feat/student-learning-p2a`) · **ต้อง merge พร้อม P2-a1**
API ที่มีแล้ว: `late_fee = {amount, due_at, status: none|paid|not_applicable|not_due|exempt|due, reason: enrolled_after_due|points_frozen|insufficient_points|null}`
อยู่ที่ `GET show` (ระดับบน) · `my-learning quizzes[].late_fee` · `POST results` ตอบ 201 พร้อม `late_fee` หรือ 409 `LATE_FEE_CONFIRM_REQUIRED` (+`late_fee`) · ส่งยืนยันด้วย body `accept_late_fee: <จำนวนแต้มที่เห็น>`
ฟิลด์ครู: `late_pp_fine` (int 0–10000) ใน store/update · `CourseQuizResource.late_pp_fine`

## ไฟล์ (ใต้ `ui/`)
1. `composables/useQuizLateFee.ts` (ใหม่) — type `QuizLateFee` · `lateFeeExemptText(fee)` (enrolled_after_due → "คุณสมัครหลังกำหนดส่ง จึงได้รับยกเว้นค่าทำหลังกำหนด" · insufficient_points → "แต้มไม่พอ ระบบยกเว้นค่าทำหลังกำหนดให้" · points_frozen → "แต้มของคุณถูกระงับ ระบบยกเว้นค่าทำหลังกำหนดให้") · `confirmLateFee(amount)` (swal ยืนยัน แบบเดียวกับค่าแก้คำตอบ) · `attemptUrl(courseId, quizId, accepted?)` → `…/attempt?accept_late_fee=N`
2. `composables/useMyLearning.ts` — เพิ่ม `late_fee: QuizLateFee` ใน `MyLearningQuiz` เท่านั้น
3. `components/learn/course/quiz/QuizPost.vue` — ปุ่มนักเรียน action start ที่ยังไม่เคยเริ่ม + `learning.late_fee.status === 'due'` → label "เริ่มทำ · ค่าทำหลังกำหนด N แต้ม"
4. `pages/Learn/Courses/[id]/quizzes/index.vue` — `handleStart`: ถ้า `due` → `confirmLateFee` → ไป `attemptUrl(..., amount)` · ยกเลิก = ไม่ไป
5. `pages/Learn/Courses/[id]/quizzes/[quizId]/index.vue` — เก็บ `res.late_fee` ใน useAsyncData (แบบ eligibility) · ปุ่มเริ่ม label เพิ่ม " · ค่าทำหลังกำหนด N แต้ม" เมื่อ `due` · `startQuiz` ยืนยันก่อน · กล่อง "ก่อนเริ่ม" แถวเลยกำหนด: due → "ค่าทำหลังกำหนด N แต้ม หักครั้งเดียวตอนเริ่มทำครั้งแรก" · not_due + amount>0 → "ถ้าเริ่มทำครั้งแรกหลังกำหนดส่ง มีค่าทำหลังกำหนด N แต้ม" · exempt → `lateFeeExemptText` · paid → "จ่ายค่าทำหลังกำหนดแล้ว"
6. `pages/Learn/Courses/[id]/quizzes/[quizId]/attempt.vue` — กิ่ง "Start new attempt": ส่ง `accept_late_fee` จาก `route.query` (เฉพาะสตริงตัวเลขล้วน) · จับ 409 `LATE_FEE_CONFIRM_REQUIRED` (`err.data`) → ยืนยันด้วย `err.data.late_fee.amount` → POST ใหม่ครั้งเดียว · ไม่ยืนยัน → `router.replace` กลับหน้ารายละเอียด (`isLeavingConfirmed = true`) · สำเร็จ: `paid` → toast "หักค่าทำหลังกำหนด N แต้มแล้ว" · `exempt` → toast info `lateFeeExemptText` · แล้ว `router.replace({ query: {} })` ลบ query
7–9. `quizzes/create.vue` · `components/learn/course/quiz/QuizCreateModal.vue` (ปุ่ม "เพิ่มข้อสอบ" ในหน้ารายการใช้ตัวนี้) · `quizzes/[quizId]/edit.vue` — ช่อง "ค่าทำหลังกำหนด (แต้ม)" number min 0 max 10000 ค่าเริ่ม 0 วางต่อจาก "เกณฑ์ผ่าน" · คำอธิบาย "หักครั้งเดียวตอนนักเรียนเริ่มทำครั้งแรกหลังกำหนดส่ง · 0 = ไม่มีค่า · คนสมัครหลังกำหนดและคนแต้มไม่พอได้รับยกเว้น · แต้มถูกหักทิ้ง ไม่เข้ากระเป๋าใคร" · ใส่ใน payload · edit: populate + `isDirty` + validate จำนวนเต็ม 0–10000

## กติกา UI (mobile-first บังคับ) — ใช้บล็อกเดียวกับ P1-m spec ทุกข้อ · ห้ามสีแดงกับสถานะการเรียน · คำต้องห้ามเดิม · API ผ่าน `useApi` (error ที่ `err.data`)
## ยังต้องทำก่อนส่ง: Codex review สเปคนี้ → แก้ → Codex เขียน → Claude ตรวจ diff + จอจริง (ตั้ง fee ให้ข้อสอบ dev 1 ชุดที่เลยกำหนด ทดสอบ user 2 แล้วคืนค่า 0 + คืนแต้ม)
