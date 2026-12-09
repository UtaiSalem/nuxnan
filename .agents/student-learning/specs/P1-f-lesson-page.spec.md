# P1-f — หน้าบทเรียน: แถบขั้นตอน · ปุ่มท้ายเนื้อหา · เลือกแท็บเอง

แผน: `.agents/plans/student-learning-ux.md` ข้อ 5.4 (F6 F7 F8) · ก่อนหน้า: P1-e (#81)
หน้า: `/Learn/Courses/{id}/lessons/{lessonId}` = `pages/Learn/Courses/[id]/lessons/[lessonId].vue` → `LessonPost.vue` → `LessonInteractionTabs.vue` → `LessonQuizSection.vue`

## เป้าหมาย
นักเรียนเปิดบทเรียนแล้วรู้ทันทีว่าบทนี้มีกี่ขั้น ตอนนี้อยู่ขั้นไหน และปุ่มใหญ่ปุ่มเดียวพาไปขั้นถัดไป · **มุมครู (isAdmin / isCreator) ต้องเหมือนเดิมทุกอย่าง** ยกเว้นลำดับแท็บกับชื่อแท็บ (ข้อ 3)

## กติกา UI บังคับ (mobile-first — ห้ามละเมิด)
- class ที่ไม่มี prefix = สไตล์มือถือ แล้วค่อยเพิ่ม sm: md: lg: · ห้ามเขียน desktop-first เช่น `flex-row md:flex-col`
- ห้ามใช้ `hidden` ซ่อนข้อมูลสำคัญบนมือถือ — จัดวางใหม่ (ซ้อนบรรทัด) แทน
- ปุ่ม/ขั้นที่กดได้ สูง ≥ 44px (`min-h-[44px]`)
- แถว flex: ฝั่งห้ามบีบ `flex-shrink-0 whitespace-nowrap` · ฝั่งข้อความ `min-w-0 flex-1 break-words`
- padding/font ไล่เล็กไปใหญ่ `p-3 sm:p-4`, `text-sm sm:text-base` · ทั้งหน้าห้ามเลื่อนแนวนอนที่ 375px
- `<script setup lang="ts">` · API ผ่าน `useApi` เท่านั้น ห้าม `$fetch`
- ไอคอน `import { Icon } from '@iconify/vue'` → `<Icon icon="..." />` · component ใหม่ import ตรงด้วย path
- dark mode ครบ (`dark:` ≥ 10 บรรทัดใน `LessonStepBar.vue`) · ห้ามสีแดง/ชมพูกับสถานะการเรียน
- คำต้องห้ามในข้อความที่ผู้ใช้เห็น: "ภาระงาน" · "แบบฝึกหัด" · "เสร็จสิ้น" · "หมดเขต" · คำที่ใช้: งาน / แบบทดสอบท้ายบท

## ไฟล์ที่สร้าง/แก้ได้ (ใต้ `C:\wamp64\www\nuxnan\ui\`)
1. สร้าง `components/learn/course/lesson/LessonStepBar.vue`
2. แก้ `components/learn/course/lesson/LessonInteractionTabs.vue`
3. แก้ `components/learn/course/lesson/LessonPost.vue`
4. แก้ `components/learn/course/lesson/LessonQuizSection.vue` — **เฉพาะ** เพิ่ม emit `progress` (ข้อ 4)
5. แก้ `pages/Learn/Courses/[id]/lessons/[lessonId].vue` — เฉพาะวางแถบขั้นตอน (ข้อ 1)

ห้ามแตะ api/ · ห้ามแตะไฟล์อื่น

## สถานะของบท (คำนวณใน `LessonInteractionTabs.vue` แล้วส่งออก)
ให้ `LessonInteractionTabs` คำนวณ `stepState` (computed) แล้ว `emit('step-state', stepState)` ด้วย `watch(stepState, ..., { immediate: true, deep: true })`:
```ts
type LessonStepState = {
  isCreator: boolean
  canAnswer: boolean            // lesson.can_answer_questions !== false
  read: { done: boolean; topicsDone: number; topicsTotal: number; remainingSeconds: number; locked: boolean }
  quiz: { total: number; answered: number; locked: boolean }      // total = questionCount
  assignments: { total: number; submitted: number }
  nextAction: 'read' | 'mark' | 'quiz' | 'assignment' | 'next' | 'progress' | 'done' | null
}
```
- `read.done` = `isCompleted` · `read.locked` = `markCompleteLocked` · `topicsDone/Total` จาก `topicSummary` · `remainingSeconds` จาก `readTime.remaining_seconds`
- `quiz.total` = `questionCount` เดิม · `quiz.locked` = `quizLockedWithQuestions` · `quiz.answered` = ref `quizAnswered` เริ่มจากจำนวน `lesson.questions` ที่มี `user_answer` แล้วอัปเดตจาก emit `progress` ของ `LessonQuizSection`
- `assignments.total` = `assignmentCount` = **งานที่เปิดให้เห็นแล้ว** (API กรองงานที่ `start_date` ยังไม่ถึงออก — ห้ามแก้ API) · `submitted` = จำนวน `lesson.assignments` ที่ `answers?.length > 0` (API ส่งเฉพาะคำตอบของผู้ใช้คนนี้)
- `nextAction` (นักเรียนเท่านั้น; creator = `null`):
  1. ยังไม่ `isCompleted` และ `markCompleteLocked` → `'read'`
  2. ยังไม่ `isCompleted` → `'mark'`
  3. `canAnswer` และ `quiz.total > 0` และ `quiz.answered < quiz.total` → `'quiz'`
  4. `canAnswer` และ `assignments.submitted < assignments.total` → `'assignment'`
  5. `!canAnswer` (คนนอก/สมาชิกรออนุมัติ): `nextLesson` เป็น object → `'next'` · นอกนั้น → `'done'` (ห้ามพาไปหน้าภาพรวม — คนนอกเปิดไม่ได้)
  6. `nextLesson` เป็น object → `'next'` · เป็น `null` (บทสุดท้าย) → `'progress'` · `undefined` (ยังไม่รู้) → `'progress'` แต่ต้องเรียก `ensureCourseLessonsLoaded()` ตอน mount เมื่อไม่ใช่ creator (ไม่ใช่แค่ตอนเปิดแท็บแบบทดสอบ) เพื่อให้รู้บทถัดไป

## 1. แถบขั้นตอน `LessonStepBar.vue` (ใหม่, presentational)
- props: `state: LessonStepState` · `lessonOrder?: number` · emit: `select: ['read' | 'quiz' | 'assignment']`
- ขั้น: ① อ่าน (มีเสมอ) · ② แบบทดสอบท้ายบท (เฉพาะ `quiz.total > 0`) · ③ งาน (เฉพาะ `assignments.total > 0`) — ถ้ามีแค่ขั้นเดียว **ไม่ต้อง render** (`v-if` ทั้งแถบ)
- ข้อความแต่ละขั้น (สั้น บรรทัดเดียวต่อขั้นบนมือถือ):
  - อ่าน: done → "อ่านจบแล้ว" · `topicsTotal > 0` → "อ่าน {topicsDone}/{topicsTotal} หัวข้อ" · `remainingSeconds > 0` → "อ่านอีก {m:ss}" · นอกนั้น "อ่าน"
  - แบบทดสอบท้ายบท: `!canAnswer` → "เฉพาะสมาชิก" · `locked` → ไอคอนกุญแจ + "{total} ข้อ" · นอกนั้น "{answered}/{total} ข้อ"
  - งาน: "ส่งแล้ว {submitted}/{total}"
- สถานะขั้น: done (เขียว `fluent:checkmark-circle-24-filled`) · ขั้นปัจจุบัน = ขั้นแรกที่ยังไม่ done (สี primary, ตัวหนา) · ล็อก (เทา `fluent:lock-closed-24-regular`) · รออยู่ (เทา วงกลมเลขขั้น)
  - quiz done = `answered >= total` · assignment done = `submitted >= total` · ถ้า `!canAnswer` ขั้น ② ③ เป็นสีเทาเสมอ
- เลย์เอาต์: การ์ดบาง `bg-white/95 dark:bg-gray-800/95 backdrop-blur border border-gray-200 dark:border-gray-700 rounded-xl` · ขั้นเรียงแนวนอน `flex items-stretch` แต่ละขั้น `flex-1 min-w-0` เป็น `<button type="button" class="min-h-[44px] ...">` · ข้อความ `text-xs sm:text-sm` ใช้ `truncate` ได้ (แถบนี้เป็นสรุป รายละเอียดอยู่ในหน้า) · มีลูกศร/เส้นคั่นเล็กระหว่างขั้น (`flex-shrink-0`)
- กดขั้น → `emit('select', id)`

### วางในหน้า `[lessonId].vue`
- render เฉพาะเมื่อ `!isCourseAdmin` และมี `stepState` และ `!stepState.isCreator` · วาง **เหนือ** `<LessonPost>` ภายใน `max-w-4xl` เดียวกัน · `class="sticky z-20 mb-3"` + `:style="{ top: stickyTop + 'px' }"` (ห้ามวางใน `<article>` เพราะ `overflow-hidden` ทำให้ sticky ไม่ทำงาน)
- **ระยะ sticky:** header ของแอป fixed สูง 64px และใต้มันมีแถบแท็บรายวิชา `#tabs-slot` (`layouts/main.vue`) ที่ `sticky top-16 z-30` อยู่แล้ว → แถบขั้นตอนต้องอยู่ใต้ทั้งสอง:
  - `stickyTop = 64 + (document.getElementById('tabs-slot')?.offsetHeight ?? 0)` วัดด้วย `ResizeObserver` บน `#tabs-slot` (ตั้งใน `onMounted`, `disconnect` ใน `onBeforeUnmount`; ฝั่ง server ใช้ค่าเริ่ม 64)
  - วัดความสูงแถบขั้นตอนเองด้วย (ref + ResizeObserver) แล้วตั้ง CSS variable `--lesson-sticky-offset` = `stickyTop + ความสูงแถบขั้นตอน + 8` px บน `document.documentElement` · ลบ property นี้ตอน unmount
  - ทุก element ที่เป็นเป้าหมายการเลื่อน (ส่วนหัวข้อ/เนื้อหาใน `LessonPost`, แถบแท็บใน `LessonInteractionTabs`) ใช้ `class="scroll-mt-[var(--lesson-sticky-offset,8rem)]"` แทน `scroll-mt-32`
- รับ `@step-state="(s) => stepState = s"` จาก `LessonPost` · `@select="(id) => lessonPostRef?.openStep(id)"`
- ใส่ `ref="lessonPostRef"` ให้ `<LessonPost>` · props/handler เดิมของ `LessonPost` ห้ามเปลี่ยน
- เมื่อ `lessonId` เปลี่ยน (ไปบทถัดไป) ให้ล้าง `stepState = null`

### `LessonPost.vue`
- re-emit: `@step-state="$emit('step-state', $event)"` จาก `LessonInteractionTabs` (เพิ่มใน defineEmits)
- `defineExpose({ openStep })` — `openStep('read')` = เลื่อนไปหัวข้อ/เนื้อหา (`scrollIntoView` ไปที่ส่วน Topics ถ้ามี ไม่งั้นไปส่วนเนื้อหา, `block: 'start'`) · `openStep('quiz' | 'assignment')` = `interactionTabsRef.value?.openTab(id)`
- เป้าหมายการเลื่อนใช้ `scroll-mt-[var(--lesson-sticky-offset,8rem)]` (ดูหัวข้อระยะ sticky)

## 2. ปุ่มท้ายเนื้อหา (ปุ่ม "ทำเครื่องหมายว่าอ่านแล้ว" เดิมใน `LessonInteractionTabs.vue`)
**creator: เหมือนเดิมทุกอย่าง** · นักเรียน: ปุ่มเดียวเต็มกว้างตาม `nextAction`
| nextAction | ข้อความ | สี | กดแล้ว |
|---|---|---|---|
| `read` | ข้อความล็อกเดิม (`markCompleteLockLabel`) + กุญแจ · ข้อความอธิบายใต้ปุ่มเดิม | เทา disabled | — |
| `mark` | "ทำเครื่องหมายว่าอ่านแล้ว" (เดิม) | น้ำเงิน (เดิม) | `toggleProgress()` |
| `quiz` | "อ่านจบแล้ว ✓ ไปทำแบบทดสอบท้ายบท ({quiz.total - quiz.answered} ข้อ)" ถ้ายังไม่ตอบเลยใช้ "({total} ข้อ)" | น้ำเงิน | `openTab('quiz')` |
| `assignment` | "ไปส่งงาน ({total - submitted} ชิ้น)" | น้ำเงิน | `openTab('assignment')` |
| `next` | "ไปบทที่ {ลำดับถัดไป}: {nextLesson.title}" (ชื่อ `truncate` ได้) | เขียว | `router.push` หน้าบทถัดไป (ใช้ `goToNextLesson()` เดิม) |
| `progress` | "ทำครบทุกขั้นที่เปิดอยู่แล้ว · ดูภาพรวมการเรียน" (ห้ามใช้คำว่า "เรียนครบ" เพราะอาจมีงานที่ยังไม่เปิด) | เขียว | `goToMyProgress()` |
| `done` | "✓ อ่านจบแล้ว" | เขียว ไม่ต้องกดได้ (`disabled`, ไม่ใช่สีเทา) | — |
- ลำดับถัดไป = `props.lesson.display_order + 1` ถ้ามี ไม่งั้นไม่ใส่เลข ("ไปบทถัดไป: {title}")
- เมื่ออ่านจบแล้ว นักเรียนไม่มีปุ่ม "ยกเลิกอ่านแล้ว" อีก (ตั้งใจ)
- `openTab(tab)` (ใหม่, expose ด้วย) = `selectTab(tab)` + `nextTick` → `scrollIntoView({ behavior: 'smooth', block: 'start' })` ไปที่แถบแท็บ (ใส่ `ref` + `scroll-mt-[var(--lesson-sticky-offset,8rem)]` ที่ div แถบแท็บ)
- `defineExpose({ syncProgress: fetchProgress, openTab })` (คง `syncProgress` เดิม)

## 3. กล่องท้ายบท — ลำดับ ชื่อ แท็บเริ่มต้น (F6)
- ลำดับแท็บใหม่ (ทุกคน): `quiz` · `assignment` · `reaction`
- ชื่อแท็บ: `quiz` = "แบบทดสอบท้ายบท" · `assignment` = "งาน" · `reaction` = "ความคิดเห็น" (id ห้ามเปลี่ยน)
- ชื่อแท็บต้องตัดบรรทัดได้บนมือถือ: span ชื่อเปลี่ยนจาก `whitespace-nowrap` เป็น `min-w-0 text-center leading-tight break-words sm:whitespace-nowrap` · ปุ่มแท็บคง `min-h-[44px]` · ต้องไม่ล้นเมื่อมีครบ 3 แท็บที่ 375px (มุมครู)
- นักเรียน: ซ่อนแท็บ `quiz` ถ้า `questionCount === 0` · ซ่อนแท็บ `assignment` ถ้า `assignmentCount === 0` (creator เห็นครบ 3 แท็บเสมอ เพื่อเพิ่มคำถาม/งาน)
- แท็บเริ่มต้น: creator = `'reaction'` (เดิม) · นักเรียน **เลือกให้อัตโนมัติจนกว่าผู้ใช้จะกดแท็บเอง** (flag `userPickedTab`; ตั้งเป็น true ใน `selectTab` ที่มาจากการคลิกเท่านั้น, รีเซ็ตเมื่อ `lesson.id` เปลี่ยน) · ระหว่างที่ยังไม่ได้กด ให้ `watch` ค่าที่ใช้ตัดสิน (`isCompleted`, `quiz.total`, `quiz.answered`, `assignments`) แล้วเลือกใหม่ทุกครั้งที่เปลี่ยน — เพราะ `isCompleted` จริงมาจาก `fetchProgress()` แบบ async และคำถามโหลดเพิ่มหลังปลดล็อก · ตอน mount ยังไม่เลือกจนกว่า `fetchProgress()` ครั้งแรกจะจบ (สำเร็จหรือพลาด) · `openTab()` ที่เรียกจากปุ่ม/แถบขั้นตอนนับเป็นการเลือกของผู้ใช้ · กฎ:
  - `quiz.total > 0` และ `quiz.answered < quiz.total` → `'quiz'` (ถ้ายังล็อกก็จะเห็นกล่องบอกเหตุผล = ถูกต้อง)
  - ไม่งั้น `assignments.submitted < assignments.total` → `'assignment'`
  - ไม่งั้น `'reaction'`
  - ถ้าแท็บเริ่มต้นเป็น `'quiz'` ให้เรียก `ensureCourseLessonsLoaded()` ด้วย (พฤติกรรมเดิมของ `selectTab`)
- `@close="activeTab = 'reaction'"` เดิมของ modal งานคงไว้

## 4. `LessonQuizSection.vue` — emit ความคืบหน้า
- เพิ่ม emit `progress: [payload: { answered: number; total: number }]`
- `watch([answeredCount, totalQuestions], ([a, t]) => emit('progress', { answered: a, total: t }), { immediate: true })`
- ห้ามแก้อย่างอื่นในไฟล์นี้
- `LessonInteractionTabs` รับ `@progress="(p) => quizAnswered = p.answered"`

## 5. เอาออกจากมุมนักเรียน (`LessonPost.vue`)
- "มุมครู" ใน `LessonPost` = `isTeacherView = computed(() => props.isAdmin || authStore.user?.id === props.lesson.creater?.id)` (เงื่อนไขเดียวกับ `isCreator` ใน Tabs; ผู้สร้างบทที่ไม่ใช่ course admin ต้องเห็นแบบครู) · ทุกข้อด้านล่างใช้ `!isTeacherView`
- ภาพปกไล่สี `h-32 sm:h-40` (กล่อง "Cover with gradient") → **ไม่ render** สำหรับนักเรียน · แถบป้ายที่เคยลอยบนปก (absolute) ต้องกลายเป็นแถวปกติ `flex flex-wrap gap-1.5 px-4 pt-4 sm:px-6 sm:pt-6` (ไม่ absolute) สำหรับนักเรียน · ครูเหมือนเดิม
- ป้าย "{min_read} นาที" บนปก → ไม่ render สำหรับนักเรียน (เวลาอ่านเหลือที่ Quick Stats ที่เดียว)
- ป้าย "ฟรี" — ไม่มีในโค้ดปัจจุบันแล้ว ไม่ต้องทำ
- `questions_count` API ส่งเสมออยู่แล้ว (F7 ข้อแรกเสร็จแล้ว) · กล่องล็อกโชว์เฉพาะเมื่อมีคำถาม (`quizLockedWithQuestions`) อยู่แล้ว — ห้ามถอย

## ห้าม
- ห้ามเปลี่ยน logic การนับเวลาอ่าน / auto-complete / `canMarkComplete` / การโหลดคำถามหลังปลดล็อก (`watch(quizLocked, ...)`)
- ห้ามเปลี่ยนพฤติกรรมมุมครู นอกจากลำดับ+ชื่อแท็บ
- ห้าม commit / push / `npm run build`

## เกณฑ์ผ่าน (รันจาก `C:\wamp64\www\nuxnan\ui`)
```bash
B=components/learn/course/lesson/LessonStepBar.vue; T=components/learn/course/lesson/LessonInteractionTabs.vue; Q=components/learn/course/lesson/LessonQuizSection.vue; P=components/learn/course/lesson/LessonPost.vue; G="pages/Learn/Courses/[id]/lessons/[lessonId].vue"
grep -c 'dark:' $B                                                   # ≥ 10
grep -n "'step-state'\|openTab\|nextAction" $T | head                 # มี
grep -n "label: 'แบบฝึกหัด'\|label: 'รีแอคชั่น'" $T                   # ว่าง
grep -n "ภาระงาน\|แบบฝึกหัด\|เสร็จสิ้น\|หมดเขต" $B                     # ว่าง
grep -n "tabs-slot\|--lesson-sticky-offset" "$G"                      # มี
grep -n "scroll-mt-32" $T $P                                           # ว่าง
grep -n "userPickedTab" $T | head -3                                   # มี
grep -n "openStep\|step-state" $P "$G"                                 # มีทั้งสองไฟล์
git diff $Q | grep '^[-+]' | grep -v '^[-+][-+]' | wc -l               # ≤ 8 (แก้แค่ emit+watch)
grep -c '\$fetch' $B $T $P "$G"                                        # 0 ทุกไฟล์ (ไฟล์เดิมที่มีอยู่ก่อนให้รายงาน)
node -e "const {parse}=require('@vue/compiler-sfc');for(const f of process.argv.slice(1)){const r=parse(require('fs').readFileSync(f,'utf8'));if(r.errors.length){console.log(f,r.errors);process.exit(1)}}console.log('sfc ok')" $B $T $Q $P "$G"
```
