# P1-g — แบบทดสอบท้ายบท: แถบกติกา · "ตรวจคำตอบ" · ค่าแก้โชว์ก่อนตอบ · การ์ดคะแนน · การ์ดจบ

แผน: `.agents/plans/student-learning-ux.md` ข้อ 5.5 · ก่อนหน้า: P1-f (#83)
ไฟล์หลัก: `ui/components/learn/course/lesson/LessonQuizSection.vue` (มุมนักเรียน) · `LessonQuizCompletionCard.vue`

## ข้อเท็จจริงที่ตรวจแล้ว (ห้ามเปลี่ยน logic)
- ตอบถูกได้ `question.points` เต็ม แม้จะตอบผิดมาก่อน (`LessonAnswerQuestionController.php:114-116`) → "ทำให้ถูกครบทุกข้อ = ได้คะแนนเต็ม" เป็นจริง
- คะแนนท้ายบทนับในคะแนนรายวิชา (`MyLearningService` ส่วน `lesson_quiz`)
- ตอบครั้งแรกฟรี · ส่งคำตอบใหม่ที่ต่างจากเดิมหัก `pp_fine` ทุกครั้ง (`submitAnswer`: `isChange`) · ดูเฉลยหัก `pp_fine` (ตามเดิม)
- P1-f วางแถบขั้นตอนติดหัวจอ และตั้ง CSS var `--lesson-sticky-offset` (= header + แถบแท็บรายวิชา + แถบขั้นตอน + 8px) บนหน้าบทเรียนเดี่ยว · หน้าอื่นไม่มี var นี้

## กติกา UI บังคับ (mobile-first — ห้ามละเมิด)
- class ที่ไม่มี prefix = สไตล์มือถือ แล้วค่อยเพิ่ม sm: md: lg: · ห้ามเขียน desktop-first
- ห้ามใช้ `hidden` ซ่อนข้อมูลสำคัญบนมือถือ
- ปุ่ม ≥ 44px (`min-h-[44px]`) บนมือถือ
- แถว flex: ฝั่งห้ามบีบ `flex-shrink-0 whitespace-nowrap` · ฝั่งข้อความ `min-w-0 flex-1 break-words`
- padding/font ไล่เล็กไปใหญ่ · ทั้งหน้าห้ามเลื่อนแนวนอนที่ 375px
- `<script setup lang="ts">` · API ผ่าน `useApi` เท่านั้น · ไอคอน `<Icon icon>` จาก `@iconify/vue`
- dark mode ครบในทุกส่วนที่เพิ่ม · ห้ามสีแดง/ชมพูกับสถานะการเรียน (ตอบผิด = โทนส้ม/อำพัน)
- คำต้องห้ามในข้อความที่ผู้ใช้เห็น: "ภาระงาน" · "แบบฝึกหัด" · "เสร็จสิ้น" · "หมดเขต" · ใช้ "งาน" / "แบบทดสอบท้ายบท"

## ไฟล์ที่แก้ได้ (ใต้ `C:\wamp64\www\nuxnan\ui\`)
1. `components/learn/course/lesson/LessonQuizSection.vue` — เฉพาะมุมนักเรียน (`!isCreator`) ยกเว้นข้อ 1 ที่แก้ตำแหน่ง sticky
2. `components/learn/course/lesson/LessonQuizCompletionCard.vue`

ห้ามแตะไฟล์อื่น · ห้ามแตะ api/ · ห้ามเปลี่ยน `submitAnswer` / `revealAnswer` นอกจากที่ระบุ · ห้ามแตะ emit `progress` ที่ P1-f เพิ่มไว้

## 1. ตำแหน่ง sticky ไม่ชนแถบขั้นตอน (บั๊กจาก P1-f)
- แถบความคืบหน้า "ข้อ x/y" ตอนนี้ `sticky top-[152px] sm:top-40` → ไปทับแถบขั้นตอนของ P1-f (ที่ติดอยู่ที่ 152px บนมือถือ)
- เปลี่ยนเป็น `sticky z-10` + `top-[var(--lesson-sticky-offset,152px)]` (ใช้ arbitrary value ของ Tailwind; ถ้าหน้าไม่มี var จะได้ 152px เหมือนเดิม) · ต้องให้ z ต่ำกว่าแถบขั้นตอน (z-20)
- การ์ดคำถาม `scroll-mt-40` → `scroll-mt-[calc(var(--lesson-sticky-offset,10rem)+4.5rem)]` (เผื่อความสูงแถบความคืบหน้า ~72px) เพื่อให้ `scrollToFirstIncorrect` ไม่เลื่อนไปซ่อนใต้แถบ

## 2. แถบกติกา (บนสุดของส่วนแบบทดสอบ, นักเรียนที่ `canAnswer` และมีคำถาม)
- วางเหนือแถบความคืบหน้า "ข้อ x/y" ไม่ sticky
- ข้อความ: ไอคอน `fluent:info-24-regular` + "รู้ผลทันที · ผิดลองใหม่ได้ · **ทำให้ถูกครบทุกข้อ = ได้คะแนนเต็มของบทนี้**"
- ถ้ามีข้อไหน `questionFee(q) > 0` ต่อท้ายอีกบรรทัด (ตัวเล็ก) "บางข้อมีค่าแก้คำตอบเป็นแต้ม — ดูที่ปุ่มของแต่ละข้อ"
- กล่อง `rounded-xl border border-sky-200 dark:border-sky-800 bg-sky-50 dark:bg-sky-900/20 text-sky-900 dark:text-sky-200 px-3 py-2 sm:px-4 text-xs sm:text-sm` · ข้อความ `min-w-0 flex-1 break-words`

## 3. ปุ่ม "ส่งคำตอบ" → "ตรวจคำตอบ" + ค่าแก้โชว์ก่อนตอบ
- ข้อความปุ่ม: "ตรวจคำตอบ" (ระหว่างส่ง: "กำลังตรวจ...") · ไอคอน `fluent:checkmark-24-filled` แทน `send`
- ข้อความเฉลยที่อ้างถึงปุ่ม (`เลือกคำตอบด้วยตัวเองแล้วกด "ส่งคำตอบ"`) → `กด "ตรวจคำตอบ"`
- ค่าแก้ (เฉพาะข้อที่ `questionFee(q) > 0` และยังไม่ถูก):
  - ยังไม่เคยตอบ (`!isQuestionAnswered(q)`): ข้อความเล็กใต้/ข้างปุ่ม "ตอบครั้งแรกฟรี · แก้คำตอบครั้งละ {fee} แต้ม" (สีเทา `text-xs text-gray-500 dark:text-gray-400`)
  - เคยตอบแล้ว (ผิด): บนปุ่มเอง "ตรวจคำตอบ · {fee} แต้ม" (ปุ่มเดียว ห้ามแยกปุ่ม) — ตรงกับที่ `submitAnswer` จะถามยืนยันหักแต้ม
  - กล่องยืนยันหักแต้มใน `submitAnswer` คงไว้ตามเดิม
- ผลตอบผิด (`answerResults[id].is_correct === false`): สีกล่องจาก `bg-red-50 text-red-700 dark:bg-red-900/20 dark:text-red-400` → `bg-amber-50 text-amber-800 dark:bg-amber-900/20 dark:text-amber-300` (ถูก = เขียวเดิม)

## 4. การ์ดคะแนน (ระหว่างทำ, `answeredCount > 0 && !allCorrect`)
- หัว "คะแนนที่ได้" → "คะแนนท้ายบทนี้"
- ใต้ตัวเลขเพิ่มบรรทัดเล็ก "นับรวมในคะแนนรายวิชา"
- ตัวเลขใช้ `formatScore` เหมือนส่วนอื่น (คะแนนอาจเป็น .5) — `earnedPoints` / `totalPoints` เดิม
- แถวการ์ดต้องไม่บีบภาษาไทย: ฝั่งคะแนน `min-w-0 flex-1` · ฝั่ง "ตอบแล้ว" `flex-shrink-0 whitespace-nowrap`

## 5. การ์ดจบ `LessonQuizCompletionCard.vue`
- ช่อง "คะแนนที่ได้" → "คะแนนท้ายบทนี้" + บรรทัดเล็ก "นับรวมในคะแนนรายวิชา" (`text-[11px] sm:text-xs text-gray-500 dark:text-gray-400`)
- ขั้น `go-assignments`: "ไปทำแบบฝึกหัด" → "ไปส่งงาน" · คำอธิบาย "บทเรียนนี้มีงาน {n} ชิ้น รอให้คุณส่ง" / "บทเรียนนี้มีงานให้ส่งเพิ่มเติม"
- ขั้น `go-next-lesson`: หัว "ไปบทเรียนถัดไป: {title}" คงเดิม · คำอธิบาย "เลื่อนหน้าจอไปยัง..." → "เปิดหน้าบทเรียนถัดไป" (`goToNextLesson` ของ Tabs เปิดหน้าบทถัดไปอยู่แล้วเมื่อไม่มี anchor — ไม่ต้องแก้ logic)
- `p-6` ทั้งหลาย → `p-4 sm:p-6` · หัว `text-xl` → `text-lg sm:text-xl` (มือถือแน่นเกิน)
- ห้ามแก้ props/emit/ลำดับขั้น

## ห้าม
- ห้ามเปลี่ยนการนับคะแนน / summary จาก server / การฉลอง / การสุ่มตัวเลือกหลังตอบผิด
- ห้ามเปลี่ยนมุมครู (`isCreator`) นอกจากข้อ 1
- ห้าม commit / push / `npm run build`

## เกณฑ์ผ่าน (รันจาก `C:\wamp64\www\nuxnan\ui`)
```bash
Q=components/learn/course/lesson/LessonQuizSection.vue; C=components/learn/course/lesson/LessonQuizCompletionCard.vue
grep -n "top-\[152px\] sm:top-40\|scroll-mt-40" $Q                   # ว่าง
grep -n "lesson-sticky-offset" $Q                                    # ≥ 2
grep -n "'ส่งคำตอบ'\|\"ส่งคำตอบ\"" $Q                                  # ว่าง
grep -c "ตรวจคำตอบ" $Q                                              # ≥ 2
grep -n "ตอบครั้งแรกฟรี" $Q                                          # มี
grep -n "ทำให้ถูกครบทุกข้อ" $Q                                       # มี
grep -n "bg-red-50 text-red-700" $Q                                  # ว่าง
grep -c "นับรวมในคะแนนรายวิชา" $Q $C                                 # ≥ 1 ทั้งสองไฟล์
grep -n "แบบฝึกหัด\|ภาระงาน\|เสร็จสิ้น\|หมดเขต" $C                     # ว่าง
grep -n "แบบฝึกหัด\|ภาระงาน\|เสร็จสิ้น\|หมดเขต" $Q | grep -v "^\s*[0-9]*:\s*//\|<!--"   # ว่าง (ยกเว้นคอมเมนต์)
node -e "const {parse}=require('@vue/compiler-sfc');for(const f of process.argv.slice(1)){const r=parse(require('fs').readFileSync(f,'utf8'));if(r.errors.length){console.log(f,r.errors);process.exit(1)}}console.log('sfc ok')" $Q $C
```
