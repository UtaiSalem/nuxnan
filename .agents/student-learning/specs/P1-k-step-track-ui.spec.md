# P1-k — แถบลำดับขั้น (component) + ใช้ในหน้าภาพรวมการเรียน

แผน: `.agents/plans/student-learning-ux.md` ข้อ 5.1.1 + แถว P1-k (อยู่ใน PR #76 ที่ยังไม่ merge — branch `docs/learning-timeline-plan`)
ข้อมูลมาจาก P1-j (merge แล้ว #88): `GET /api/courses/{id}/my-learning` ส่ง `lessons[].state|earned|max|url` · `quizzes[]` · `assignments[]` (งานระดับรายวิชา) · `score.unlisted_earned`
P1-l (แถบในหน้าบทเรียน) และ P1-m (แถบในหน้าข้อสอบ) **ไม่อยู่ใน shard นี้** — แต่ component และ helper ต้องออกแบบให้ใช้ซ้ำได้

## ขอบเขต
1. สร้าง component แสดงผลล้วน `CourseStepTrack.vue` (รับรายการขั้นที่แปลงแล้ว ไม่รู้จัก API)
2. เพิ่ม type + helper แปลงข้อมูล (`lessonSteps` / `quizSteps` / `assignmentSteps` + ข้อความสรุป) ใน `useMyLearning.ts`
3. หน้าภาพรวม (`MyLearningOverview.vue`): **แทน**รายการยาว 3 กล่อง (บทเรียน · ข้อสอบรายวิชา · งาน) ด้วยแถบ 3 แถบ วางต่อจาก "ขั้นต่อไปของคุณ" + กล่องสรุป

## กติกา UI บังคับ (mobile-first — ห้ามละเมิด)
- class ที่ไม่มี prefix = สไตล์มือถือ แล้วค่อยเพิ่ม sm: md: lg: · ห้ามเขียน desktop-first
- ห้ามใช้ `hidden` ซ่อนข้อมูลสำคัญบนมือถือ
- ปุ่ม/ลิงก์ ≥ 44px (`min-h-[44px]` / `w-11 h-11`)
- แถว flex: ฝั่งห้ามบีบ `flex-shrink-0 whitespace-nowrap` · ฝั่งข้อความ `min-w-0 flex-1 break-words`
- padding/font ไล่เล็กไปใหญ่ `p-3 sm:p-6`, `text-xs sm:text-sm` · **ทั้งหน้าห้ามเลื่อนแนวนอนที่ 375px** — เลื่อนได้เฉพาะในกล่องแถบ (`overflow-x-auto`)
- `<script setup lang="ts">` · API ผ่าน `useMyLearning` เท่านั้น ห้าม `$fetch` · ไอคอน `<Icon icon>` จาก `@iconify/vue` · component ใหม่ import ตรงด้วย path เต็ม
- dark mode ครบทุก element ที่มีสี (`dark:`) · **ห้ามสีแดง/ชมพู/rose กับสถานะการเรียน** (เลยกำหนด = ส้ม)
- คำต้องห้าม: "ภาระงาน" · "แบบฝึกหัด" · "เสร็จสิ้น" · "หมดเขต" · "ปิดแล้ว"
- คำศัพท์กลาง: งาน · ข้อสอบ · แบบทดสอบท้ายบท · อ่านจบแล้ว · เรียนจบแล้ว · กำหนดส่ง · เปิดให้ทำ · "เลยกำหนด · ยังทำได้"
- ต้นแบบ markup: สกิล `hopeui-port` — ดู `hopa/hopeui-pro-html-4.1.0/hopeui-main/hbs+gulp+scss/src/assets/scss/hope-ui-design-system/components/forms/_form-wizard.scss` (วง + เส้นเชื่อม) เอาแค่โครง/ระยะ แล้วเขียน Tailwind mobile-first เอง ห้าม import scss

## ไฟล์ที่สร้าง/แก้ได้ (ใต้ `C:\wamp64\www\nuxnan\ui\`)
1. สร้าง `components/learn/course/progress/CourseStepTrack.vue`
2. แก้ `composables/useMyLearning.ts` — **เพิ่มอย่างเดียว** (type ใหม่ + field ใหม่ + helper ใหม่) ห้ามแก้/ลบ helper เดิม (`quizBadge` `assignmentBadge` `lessonStatus` ฯลฯ ยังมีคนใช้ใน `QuizPost.vue` `lessons.vue` ฯลฯ)
3. แก้ `components/learn/course/progress/MyLearningOverview.vue`

ห้ามแตะ `api/` · หน้าอื่นทุกหน้า · `MyLearningStatusBadge.vue` · `MyProgressDetails.vue`

---

## A. type ใหม่ใน `useMyLearning.ts`

เพิ่ม field (ตรงกับ `MyLearningService.php` หลัง P1-j):
```ts
export type MyLearningLessonState = 'done' | 'in_progress' | 'not_started'
// ใน MyLearningLesson เพิ่ม:
  state: MyLearningLessonState
  earned: MyLearningNumber
  max: MyLearningNumber        // 0 = บทไม่มีคะแนน
// ใน MyLearning['score'] เพิ่ม:
  unlisted_earned: MyLearningNumber
```

```ts
export type StepVisual = 'done' | 'partial' | 'todo' | 'pending_grade' | 'locked' | 'overdue'
export type StepTone = 'success' | 'primary' | 'muted' | 'warning'

export interface StepItem {
  id: number
  label: string        // ข้อความบรรทัดบนใต้วง (สั้น)
  title: string        // ชื่อเต็ม — ใช้ใน aria-label / title attr
  url: string
  visual: StepVisual
  caption: string      // บรรทัดล่างใต้วง
  tone: StepTone       // สีของ caption
}
```

## B. helper แปลงข้อมูล (export จาก `useMyLearning.ts`)

**ห้ามคิดสถานะใหม่เอง** — สถานะบทใช้ `lesson.state` จาก API ตรง ๆ · ตัวเลขคะแนนใช้ค่าจาก API ตรง ๆ (`formatScore`)
ข้อยกเว้นเดียวที่ให้บวก: ผลรวมของแถวในแถบเดียวกันเพื่อทำข้อความสรุป (C) — ใช้ `Number()` ทุกค่าเพราะ decimal มาเป็นสตริงได้

### B1. `lessonSteps(lessons: MyLearningLesson[]): StepItem[]`
- `label` = `บทที่ ${order}` · `title` = `lesson.title` · `url` = `lesson.url`
- `max > 0`:
  - `state === 'done'` → visual `done` · caption `ได้ ${earned} คะแนน` · tone `success`
  - `state === 'in_progress'` → `partial` · `ได้ ${earned} / ${max}` · `primary`
  - `not_started` → `todo` · `${max} คะแนน` · `muted`
- `max == 0` (บทไม่มีคะแนน — **ห้ามโชว์ "ได้ 0 คะแนน"**): visual ตาม state (`done`/`partial`/`todo`) · caption:
  - `read.done` → `อ่านจบแล้ว` (tone `success`)
  - ไม่ใช่ แต่ `read.topics_done > 0` → `อ่านไปบางส่วน` (`primary`)
  - อื่น ๆ → `ยังไม่ได้อ่าน` (`muted`)
- ทับทุกกรณีข้างบน: ถ้า `state !== 'done'` และมีงานของบทที่ `overdue === true` → visual `overdue` · caption `เลยกำหนด · ยังทำได้` · tone `warning`

### B2. `quizSteps(quizzes: MyLearningQuiz[]): StepItem[]`
- `label` = `quiz.title` (ตัดด้วย CSS ใน component) · `title` = `quiz.title` · `url` = `quiz.url`
- ตามลำดับ (ข้อแรกที่ตรงชนะ):
  1. `state === 'submitted'` → `done` · `ได้ ${counted_score} คะแนน` · `success` (ใช้ `counted_score` = คะแนนที่นับเกรด)
  2. `state === 'in_progress'` → `partial` · `ได้ ${counted_score} / ${max}` · `primary`
  3. `lock_reason === 'not_open_yet'` → `locked` · `เปิด ${formatThaiDate(opens_at)}` (ถ้า `opens_at` null → `ยังไม่เปิดให้ทำ`) · `muted`
  4. `lock_reason === 'not_eligible'` → `locked` · `ยังไม่มีสิทธิ์สอบ` · `muted`
  5. `lock_reason === 'not_approved'` → `locked` · `รออนุมัติ` · `muted`
  6. `overdue` → `overdue` · `เลยกำหนด · ยังทำได้` · `warning`
  7. อื่น ๆ → `todo` · `${max} คะแนน` · `muted`

### B3. `assignmentSteps(items: MyLearningAssignment[], canAnswer: boolean): StepItem[]` (งานระดับรายวิชา)
- `label` = `item.title` · `title` = `item.title` · `url` = `item.url`
  1. `state === 'graded'` → `done` · `ได้ ${score} คะแนน` · `success`
  2. `state === 'submitted'` → `pending_grade` · `ส่งแล้ว · รอตรวจ` · `primary` (**ห้ามโชว์คะแนน · ห้ามเป็น "ยังไม่เริ่ม"**)
  3. `!canAnswer` → `locked` · `รออนุมัติ` · `muted`
  4. `overdue` → `overdue` · `เลยกำหนด · ยังทำได้` · `warning`
  5. อื่น ๆ → `todo` · `max != null ? '${max} คะแนน' : 'ยังไม่ส่ง'` · `muted`

### B4. ข้อความสรุป (คืน `{ text: string; score: string | null }` — `score` null = ไม่ต้องโชว์คะแนน)
- `lessonSummary(lessons)` → text `เรียนจบแล้ว X จาก Y บท` (X = นับ `state === 'done'`) · score `ได้ N / M คะแนน` (N=Σearned, M=Σmax) · ถ้า M == 0 → score `null`
- `quizSummary(quizzes)` → `ส่งแล้ว X จาก Y ชุด` (X = `state === 'submitted'`) · `ได้ N / M คะแนน` (N=Σcounted_score, M=Σmax)
- `assignmentSummary(items)` → `ส่งแล้ว X จาก Y ชิ้น` (X = `state !== 'not_submitted'`) + ถ้ามีรอตรวจ Z>0 ต่อท้าย ` · รอตรวจ Z` · score `ได้ N / M คะแนน` (N=Σscore ของ graded, M=Σmax ที่ไม่ null) · M == 0 → `null`
- ตัวเลขทุกตัวผ่าน `formatScore`

## C. `CourseStepTrack.vue`

### C1. props
```ts
defineProps<{
  title: string                 // หัวแถบ เช่น "บทเรียน"
  steps: StepItem[]
  summary: { text: string; score: string | null } | null
  activeUrl?: string | null     // วงที่ url ตรงกัน = วงที่เน้น
  emptyText?: string            // default 'ยังไม่มีรายการ'
  sectionId?: string            // id ของ <section> (ให้ปุ่ม "ดูรายการ" เลื่อนมาได้)
}>()
```
มี `<slot name="notice" />` ระหว่างหัวกับแถบ (ใช้วางกล่องสิทธิ์สอบในแถบข้อสอบ)

### C2. หน้าตา
- `<section :id="sectionId" class="bg-white dark:bg-gray-800 rounded-xl border ... overflow-hidden scroll-mt-20">` · หัว `<h3>` แบบเดียวกับกล่องเดิมในหน้าภาพรวม
- `steps.length === 0` → `<p>` emptyText สีเทา แล้วไม่ต้องมีแถบ/สรุป
- แถบ: กล่อง `overflow-x-auto` ของตัวเอง (`ref="scroller"`) → `<ol class="flex items-start px-3 py-4 sm:px-6 w-max min-w-full">`
- แต่ละขั้น `<li class="relative flex-shrink-0 min-w-[88px] sm:min-w-[104px] flex flex-col items-center text-center px-1">`
  - เส้นเชื่อม: เส้นแนวนอน `h-0.5` อยู่ระดับกลางวง เชื่อมจากวงก่อนหน้าถึงวงนี้ (ไม่มีก่อนวงแรก) · สี `bg-primary-500 dark:bg-primary-400` ถ้าวงก่อนหน้าเป็น `done` ไม่งั้น `bg-gray-200 dark:bg-gray-700`
  - วง = `<NuxtLink :to="step.url">` ขนาด `w-11 h-11` (44px) `rounded-full flex items-center justify-center` + `:aria-label="`${step.title} · ${step.caption}`"` + `:title="step.title"` · มี focus ring
  - สไตล์วงตาม visual (ไอคอน `w-5 h-5`):

    | visual | วง | ไอคอน |
    |---|---|---|
    | done | `bg-primary-600 dark:bg-primary-500 text-white` | `fluent:checkmark-24-filled` |
    | partial | `border-2 border-primary-600 dark:border-primary-400 bg-white dark:bg-gray-800 text-primary-600 dark:text-primary-400` | `fluent:circle-half-fill-24-regular` |
    | pending_grade | เหมือน partial | `fluent:hourglass-half-24-regular` |
    | todo | `bg-gray-100 dark:bg-gray-700 text-gray-400 dark:text-gray-500` | `fluent:document-24-regular` |
    | locked | เหมือน todo | `fluent:lock-closed-24-regular` |
    | overdue | `border-2 border-orange-500 dark:border-orange-400 bg-white dark:bg-gray-800 text-orange-600 dark:text-orange-400` | `fluent:warning-24-regular` |

  - วงที่เน้น (`step.url === activeUrl`): เพิ่มวงแหวนเส้นประรอบนอก เช่น `outline-2 outline-dashed outline-offset-4 outline-primary-500 dark:outline-primary-400` + `aria-current="step"` · ต้องไม่ถูก `overflow` ตัด (เผื่อ padding บน/ล่างของ `<ol>`)
  - ใต้วง: `label` (`mt-2 text-xs sm:text-sm font-medium text-gray-700 dark:text-gray-200 whitespace-nowrap truncate max-w-[120px] sm:max-w-[144px]`) · `caption` (`mt-1 text-xs sm:text-sm whitespace-nowrap`) สีตาม tone:
    - success `text-green-700 dark:text-green-400` (ป้ายเขียว: `rounded-full bg-green-50 dark:bg-green-900/30 px-2`)
    - primary `text-primary-700 dark:text-primary-300`
    - muted `text-gray-500 dark:text-gray-400`
    - warning `text-orange-700 dark:text-orange-300`
- แถบสรุป (ถ้า `summary`): `mx-3 mb-3 sm:mx-6 sm:mb-6 rounded-lg bg-gray-50 dark:bg-gray-700/40 px-3 py-2 flex flex-col gap-0.5 sm:flex-row sm:items-center sm:gap-3 text-sm` · text ฝั่งซ้าย `min-w-0 flex-1 break-words text-gray-700 dark:text-gray-200` · score ฝั่งขวา `font-semibold text-gray-900 dark:text-white sm:whitespace-nowrap`

### C3. เลื่อนวงที่เน้นมากลาง
- `onMounted` และ `watch(() => [props.activeUrl, props.steps.length])` → `nextTick` → หา element `[aria-current="step"]` ใน scroller แล้วเลื่อน **เฉพาะกล่อง scroller** ให้อยู่กลาง:
  `scroller.scrollLeft = el.offsetLeft - (scroller.clientWidth - el.offsetWidth) / 2` (ใช้ offset ของ `<li>` ที่ครอบวง)
- **ห้ามใช้ `scrollIntoView`** (มันเลื่อนทั้งหน้าในแนวตั้งด้วย) · `import.meta.server` → ไม่ทำ

## D. `MyLearningOverview.vue`

1. import `CourseStepTrack` ด้วย path เต็ม + helper ใหม่ทั้งหมด
2. computed:
   - `lessonTrack = computed(() => lessonSteps(data.value?.lessons ?? []))` · `quizTrack` · `assignmentTrack` (`data.value?.can_answer !== false`)
   - summary ทั้ง 3 ตัว
   - `activeUrl = computed(() => data.value?.next_step?.url ?? null)`
3. ลบ **3 กล่องรายการยาวเดิม** (`<!-- 2.4 lessons -->` · `<!-- 2.5 course quizzes -->` · `<!-- 2.5 course assignments -->`) แล้ววางแทน ตรงตำแหน่งเดิม (หลังกล่องสรุป 2.3 — ซึ่งอยู่ต่อจาก "ขั้นต่อไป"):
   ```
   <CourseStepTrack title="บทเรียน" section-id="my-learning-lessons" :steps="lessonTrack" :summary="lessonSum" :active-url="activeUrl" empty-text="ยังไม่มีบทเรียน" />
   <CourseStepTrack v-if="data.quizzes.length > 0" title="ข้อสอบรายวิชา" section-id="my-learning-quizzes" ...>
     <template #notice> ...กล่องสิทธิ์สอบเดิม (showIneligible / showAtRisk) ย้ายมาทั้งก้อน ไม่เปลี่ยนข้อความ/ปุ่ม... </template>
   </CourseStepTrack>
   <CourseStepTrack v-if="data.assignments.length > 0" title="งาน" section-id="my-learning-assignments" ... />
   ```
   (id ทั้ง 3 ต้องคงไว้ — `backlogAnchor` ใช้เลื่อนมาที่กล่อง)
4. ลบ import/โค้ดที่ไม่มีใครใช้แล้วหลังลบกล่อง (`LESSON_STATUS_LABEL`, `lessonAssignmentBadge`, import ที่ไม่ใช้) — **เฉพาะในไฟล์นี้**
5. ส่วนอื่นของไฟล์ (skeleton · error · รออนุมัติ · ขั้นต่อไป · สรุป · คะแนนแยกตามที่มา · รายละเอียดเพิ่มเติม · visibilitychange) **ห้ามแก้**

## ห้าม
- ห้ามคำนวณสถานะบทเองจาก read/quiz/assignments — ใช้ `lesson.state`
- ห้ามใช้ `total_score` หรือคะแนนจากแหล่งอื่นนอก `my-learning`
- ห้ามโชว์ "ได้ 0 คะแนน" ให้บทที่ `max == 0`
- ห้ามแตะไฟล์นอก 3 ไฟล์ข้างบน · ห้ามเพิ่ม package

## เกณฑ์ผ่าน (รันจาก `C:\wamp64\www\nuxnan\ui`)
1. `git diff --stat` มีแค่ 3 ไฟล์ (1 ใหม่ untracked) · `useMyLearning.ts` deletion = 0 (เพิ่มอย่างเดียว ยกเว้นบรรทัดที่ต้องแทรก field ใน interface เดิม)
2. `grep -c "dark:" components/learn/course/progress/CourseStepTrack.vue` ≥ 20
3. `grep -n "import { Icon } from '@iconify/vue'" components/learn/course/progress/CourseStepTrack.vue` เจอ
4. `grep -rn "\$fetch\|scrollIntoView\|red-\|rose-\|pink-" components/learn/course/progress/CourseStepTrack.vue` ไม่เจอ
5. `grep -rn "ภาระงาน\|แบบฝึกหัด\|เสร็จสิ้น\|หมดเขต\|ปิดแล้ว\|ได้ 0 คะแนน" components/learn/course/progress/CourseStepTrack.vue composables/useMyLearning.ts components/learn/course/progress/MyLearningOverview.vue` ไม่เจอ
6. `grep -n "my-learning-lessons\|my-learning-quizzes\|my-learning-assignments" components/learn/course/progress/MyLearningOverview.vue` เจอครบ 3 id
7. SFC parse ผ่านทั้ง 2 ไฟล์ .vue · `npx vue-tsc --noEmit` ไม่มี error ใหม่ในไฟล์ที่แตะ
8. **ห้ามรัน `npm run build`**

(Claude ตรวจจอจริงเอง: 375 / 1280 / dark · ทั้งหน้าไม่เลื่อนแนวนอน · วง next_step อยู่กลางกล่อง · บท max=0 ไม่มี "ได้ 0 คะแนน" · งานรอตรวจขึ้น "ส่งแล้ว · รอตรวจ")
