# P1-l — แถบบทเรียน (ข้ามบท) ในหน้าบทเรียน

แผน: `.agents/plans/student-learning-ux.md` ข้อ 5.1.1 (ตาราง "แสดง 3 ที่" แถวหน้าบทเรียน + "ใครเห็น") + แถว P1-l (อยู่ใน PR #76 — branch `docs/learning-timeline-plan`)
ต่อจาก P1-k (merge แล้ว #89 = `aef70d22`): ใช้ `CourseStepTrack.vue` + `lessonSteps` / `lessonSummary` ที่มีอยู่แล้ว **ไม่สร้าง component ใหม่ ไม่แก้ helper**
P1-m (แถบในหน้าข้อสอบ) **ไม่อยู่ใน shard นี้**

## ขอบเขต
หน้าบทเรียน `pages/Learn/Courses/[id]/lessons/[lessonId].vue` เพิ่มแถบบทเรียนทั้งรายวิชา (วงละบท) **เหนือ** แถบขั้นตอนภายในบท (`LessonStepBar` ของ P1-f) · วงของบทที่เปิดอยู่มีวงแหวนเส้นประและเลื่อนมากลางกล่องเอง

- **ใครเห็น:** สมาชิกรายวิชา (มีแถว `courseMemberOfAuth`) ที่ไม่ใช่ครู (`!isCourseAdmin`) เท่านั้น · คนนอกที่อ่านบทเรียนฟรีและครู → ไม่มีแถบ ไม่ยิง API
- **ไม่บล็อกเนื้อหา:** ตัวแถบเริ่มขอ `my-learning` หลังบทเรียนโหลดเสร็จ (`lesson` มีค่าแล้ว) — หมายเหตุ: `CoursePageShell.vue:62-68` (วิดเจ็ตข้างจอ) ขอ key เดียวกันอยู่แล้วตั้งแต่ตอนเปิดรายวิชา ถ้าคำขอนั้นจบก่อนบทเรียนโหลดเสร็จ แถบจะยิงซ้ำอีก 1 ครั้ง **ยอมรับได้** (ได้ข้อมูลสดกว่า และวิดเจ็ตอัปเดตตามเพราะแชร์สถานะกัน) ไม่ต้องประสานการโหลด · ระหว่างรอโชว์โครงเทา · error → ไม่โชว์อะไรเลย (หน้าบทเรียนต้องใช้งานได้ตามปกติ)
- **อัปเดตเองหลังทำขั้นในบท:** เมื่อสถานะในบทเปลี่ยน (อ่านหัวข้อ/อ่านจบ/ตอบท้ายบท/ส่งงาน/**ส่งงานซ้ำ**) ให้ `refresh()` my-learning เพื่อให้วงของบทนี้เปลี่ยนเป็น ✓ โดยไม่ต้องรีเฟรชหน้า

## กติกา UI บังคับ (mobile-first — ห้ามละเมิด)
- class ที่ไม่มี prefix = สไตล์มือถือ แล้วค่อยเพิ่ม sm: md: lg: · ห้ามเขียน desktop-first
- ห้ามใช้ `hidden` ซ่อนข้อมูลสำคัญบนมือถือ
- ปุ่ม/ลิงก์ ≥ 44px (`min-h-[44px]` / `w-11 h-11`)
- แถว flex: ฝั่งห้ามบีบ `flex-shrink-0 whitespace-nowrap` · ฝั่งข้อความ `min-w-0 flex-1 break-words`
- padding/font ไล่เล็กไปใหญ่ `p-3 sm:p-6`, `text-xs sm:text-sm` · **ทั้งหน้าห้ามเลื่อนแนวนอนที่ 375px** (แถบเลื่อนเฉพาะในกล่องของมันเอง — `CourseStepTrack` ทำไว้แล้ว)
- `<script setup lang="ts">` · API ผ่าน `useMyLearning` เท่านั้น ห้าม `$fetch` · component import ตรงด้วย path เต็ม
- dark mode ทุก element ที่มีสี (`dark:`) · **ห้ามสีแดง/ชมพู/rose กับสถานะการเรียน**
- คำต้องห้าม: "ภาระงาน" · "แบบฝึกหัด" · "เสร็จสิ้น" · "หมดเขต" · "ปิดแล้ว"

## ไฟล์ที่แก้ได้ (ใต้ `C:\wamp64\www\nuxnan\ui\`)
1. `pages/Learn/Courses/[id]/lessons/[lessonId].vue` — งานหลัก (A, B)
2. `components/learn/course/lesson/LessonStepBar.vue` — **เพิ่ม 1 บรรทัดใน type เท่านั้น** (A0)
3. `components/learn/course/lesson/LessonInteractionTabs.vue` — **เพิ่มตัวนับส่งงาน** (A0) ห้ามแก้อย่างอื่น

ห้ามแตะ `CourseStepTrack.vue` · `useMyLearning.ts` · `LessonPost.vue` · `api/` · ไฟล์อื่นทั้งหมด
(ข้อความ "แบบฝึกหัดและคำถาม" ใน `handleDelete` เป็นของครู มีอยู่เดิม — **ห้ามแก้** ไม่อยู่ใน shard นี้)

---

## A0. ตัวนับส่งงาน (ปิดช่อง "ส่งงานซ้ำแล้วแถบไม่อัปเดต")

ส่งงานซ้ำ = แทนคำตอบเดิม (`LessonInteractionTabs.vue` ~บรรทัด 231-238) → `assignments.submitted` ไม่เปลี่ยน แต่ backend ล้างคะแนนเดิม (`AssignmentAnswerController.php:145-156`) — ต้องมีสัญญาณแยก
1. `LessonStepBar.vue` — ใน `LessonStepState['assignments']` เพิ่ม `revision?: number` (optional · ห้ามแก้ส่วนอื่นของไฟล์ · `LessonStepBar` เองไม่ต้องใช้ค่านี้)
2. `LessonInteractionTabs.vue`
   - ประกาศ `const assignmentSubmitSeq = ref(0)` (ใกล้ ๆ computed `submittedAssignmentCount`)
   - ในฟังก์ชันส่งคำตอบงาน ภายใน `if (response.success) {` ที่อยู่ถัดจาก `api.post(`/api/assignments/${assignmentId}/answers`...)` เพิ่ม `assignmentSubmitSeq.value++` (บรรทัดแรกของบล็อก)
   - ใน computed `stepState` → `assignments: { total: ..., submitted: ..., revision: assignmentSubmitSeq.value }`
   - ห้ามแก้ logic/ข้อความอื่นในไฟล์

## A. script (`[lessonId].vue`)

1. import เพิ่ม (path เต็ม):
   ```ts
   import CourseStepTrack from '~/components/learn/course/progress/CourseStepTrack.vue'
   import { useMyLearning, lessonSteps, lessonSummary } from '~/composables/useMyLearning'
   ```
   และเพิ่ม `computed`/`watch`/`onBeforeUnmount` ที่ import อยู่แล้วตามต้องใช้ (ห้าม import ซ้ำ)
2. สมาชิก: ใช้ store ตัวเดิมที่หน้านี้ใช้อยู่ — `const courseMemberOfAuth = computed(() => courseStore.courseMemberOfAuth)` (**ไม่ใช้ inject** — หน้านี้อ่านทุกอย่างจาก `courseStore` และ `ensureCourseLoaded()` เติม store ให้แล้ว)
3. ตัวเปิดการโหลด (undefined = ไม่ยิง · `useMyLearning` ข้ามการยิงเมื่อ courseId ไม่มีค่า และยิงเองเมื่อค่าเปลี่ยนเป็นตัวเลข):
   ```ts
   const trackCourseId = computed<number | undefined>(() => {
     if (!lesson.value || isCourseAdmin.value || !courseMemberOfAuth.value) return undefined
     const id = Number(courseId.value)
     return Number.isFinite(id) && id > 0 ? id : undefined
   })
   const { data: myLearning, loading: trackLoading, error: trackError, refresh: refreshTrack } =
     useMyLearning(trackCourseId, ref(null))
   ```
   (`lesson` ถูกประกาศก่อนบรรทัดนี้ — วางโค้ดนี้หลังส่วน `// Lesson state`)
4. computed:
   - `lessonTrack = computed(() => lessonSteps(myLearning.value?.lessons ?? []))`
   - `lessonTrackSummary = computed(() => myLearning.value ? lessonSummary(myLearning.value.lessons) : null)`
   - `activeTrackUrl = computed(() => myLearning.value?.lessons.find(l => String(l.id) === String(lessonId.value))?.url ?? null)`
     — **เทียบด้วย id ห้ามเทียบ url กับ `route.path`** (ตัวพิมพ์เล็ก/ใหญ่ของ `/Learn/Courses` ไม่ตรงกัน) · บทที่ไม่อยู่ในรายการ (เช่นฉบับร่าง) → null = ไม่มีวงเน้น
   - `showTrack = computed(() => !!trackCourseId.value && !trackError.value)`
   - `showTrackSkeleton = computed(() => showTrack.value && !myLearning.value && trackLoading.value)`
5. refresh หลังทำขั้นในบท — ดูการเปลี่ยนของ `stepState` (มาจาก `@step-state` ของ `LessonPost`):
   ```ts
   const stepSignature = computed(() => {
     const s = stepState.value
     if (!s) return null
     return `${lessonId.value}|${s.read.done}|${s.read.topicsDone}|${s.quiz.answered}|${s.assignments.submitted}|${s.assignments.revision ?? 0}`
   })
   let trackRefreshTimer: ReturnType<typeof setTimeout> | null = null
   watch(stepSignature, (next, prev) => {
     // null = ยังไม่รู้สถานะ / เพิ่งเปลี่ยนบท · เปลี่ยนบท (prefix lessonId ต่างกัน) ไม่ต้อง refresh
     if (!next || !prev || !trackCourseId.value) return
     if (next.split('|')[0] !== prev.split('|')[0]) return
     if (trackRefreshTimer) clearTimeout(trackRefreshTimer)
     trackRefreshTimer = setTimeout(() => { trackRefreshTimer = null; refreshTrack() }, 1200)
   })
   ```
   และใน `onBeforeUnmount` เดิม เพิ่ม `if (trackRefreshTimer) clearTimeout(trackRefreshTimer)`
   (หน่วง 1.2 วินาทีเพราะตอบท้ายบททีละข้อ — ไม่ยิงทุกข้อ)
6. ห้ามแก้ logic เดิมอื่นในไฟล์ (fetch · handler · sticky offset · watch เดิม)

## B. template

ใน `<div v-else-if="lesson" class="max-w-4xl mx-auto px-4">` วาง**ก่อน** `<div v-if="!isCourseAdmin && stepState ...">` (แถบขั้นตอนเดิม):

```html
<!-- แถบบทเรียนทั้งรายวิชา (P1-l) — เฉพาะสมาชิกที่ไม่ใช่ครู -->
<div
  v-if="showTrackSkeleton"
  class="mb-3 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-3 sm:p-6 animate-pulse"
  aria-hidden="true"
>
  <div class="h-4 w-20 rounded bg-gray-200 dark:bg-gray-700" />
  <div class="mt-4 flex gap-6 overflow-hidden">
    <div v-for="n in 4" :key="n" class="flex-shrink-0 flex flex-col items-center gap-2">
      <div class="w-11 h-11 rounded-full bg-gray-200 dark:bg-gray-700" />
      <div class="h-3 w-14 rounded bg-gray-200 dark:bg-gray-700" />
    </div>
  </div>
</div>
<CourseStepTrack
  v-else-if="showTrack && myLearning"
  class="mb-3"
  title="บทเรียน"
  :steps="lessonTrack"
  :summary="lessonTrackSummary"
  :active-url="activeTrackUrl"
  empty-text="ยังไม่มีบทเรียน"
/>
```
- **ไม่ sticky** (แถบนี้เลื่อนหายไปตามหน้า — มีแค่ `LessonStepBar` ที่ติดหัวจอเหมือนเดิม)
- ตรวจว่า `CourseStepTrack` รับ `class` ผ่าน attr fallthrough ได้ (root เป็น `<section>` ตัวเดียว) — ถ้าไม่ได้ ให้ห่อด้วย `<div class="mb-3">` แทน
- ไม่ต้องใส่ `section-id` / `focus-url` / `focus-tick`

## ห้าม
- ห้ามยิง `my-learning` ให้คนนอก/ครูตามข้อมูลใน `courseStore` (`trackCourseId` ต้องเป็น undefined) · กรณีสมาชิกที่เพิ่งถูกเอาออกแต่ store ยังจำไว้ (cache 5 นาที) → API ตอบ 403 `NOT_MEMBER` แล้ว `trackError` ซ่อนแถบ — ยอมรับได้
- ห้ามคำนวณสถานะ/คะแนนบทเอง — ใช้ `lessonSteps` / `lessonSummary` เท่านั้น
- ห้ามทำให้เนื้อหาบทเรียนรอ `my-learning` (ห้าม `await refreshTrack()` ใน `onMounted` / ห้ามผูก `isLoading` กับ `trackLoading`)
- ห้าม `scrollIntoView` · ห้ามเพิ่ม package · ห้ามแตะไฟล์อื่น

## เกณฑ์ผ่าน (รันจาก `C:\wamp64\www\nuxnan\ui`)
1. `git diff --stat` มี 3 ไฟล์ตาม "ไฟล์ที่แก้ได้" เท่านั้น · `[lessonId].vue` deletion ≤ 3 (แก้บรรทัด import เดิม/`onBeforeUnmount` ได้เท่านั้น) · `LessonStepBar.vue` = +1/-0 · `LessonInteractionTabs.vue` deletion ≤ 1 (บรรทัด `assignments:` ใน stepState)
2. `grep -n "CourseStepTrack from '~/components/learn/course/progress/CourseStepTrack.vue'" "pages/Learn/Courses/[id]/lessons/[lessonId].vue"` เจอ
3. `grep -n "useMyLearning(trackCourseId" "pages/Learn/Courses/[id]/lessons/[lessonId].vue"` เจอ
4. `grep -n "\$fetch\|scrollIntoView\|red-\|rose-\|pink-" ` ในบรรทัดที่**เพิ่ม**ของ diff ไม่เจอ (`git diff -U0 | grep '^+'`) — บล็อก error เดิมที่ใช้ `red-` ไม่นับ
5. `git diff -U0 | grep '^+' | grep -c "dark:"` ≥ 4
6. SFC parse ผ่าน (`@vue/compiler-sfc`) · `npx vue-tsc --noEmit` ไม่มี error ใหม่ในไฟล์นี้
7. **ห้ามรัน `npm run build`**

(Claude ตรวจจอจริงเอง: นักเรียน 375 / 1280 / dark — แถบอยู่เหนือแถบขั้นตอน · วงบทนี้มีวงแหวนและอยู่กลางกล่อง · ทั้งหน้าไม่เลื่อนแนวนอน · แตะวงบทอื่นแล้ววงเน้นย้ายตาม · อ่านหัวข้อ/ตอบท้ายบท/ส่งงาน/ส่งงานซ้ำ แล้ว Network มีคำขอ `/my-learning` ใหม่ 1 ครั้งหลังหยุดกด ~1.2 วินาที และวงของบทเปลี่ยนเป็นสถานะที่ `lessonSteps` กำหนด (งานส่งแล้ว = "ส่งแล้ว · รอตรวจ" ไม่ใช่ ✓) · บัญชีครูและคนนอกไม่เห็นแถบ และตัวแถบไม่ยิง `/my-learning`)

---

## หมายเหตุหลังตรวจจอ (2026-12-10 · Claude แก้เองใน `[lessonId].vue`)
สเปคข้อ A5 เดิม (refresh ทุกครั้งที่ signature เปลี่ยน) ทำให้เปิดบทแล้วยิง `/my-learning` เกิน 1 ครั้งเสมอ —
หลัง mount `LessonInteractionTabs.fetchProgress()` ตั้ง `read.done` false→true และสรุปหัวข้อย่อยโหลดตามมาทีหลัง ซึ่งไม่ใช่การกระทำของนักเรียน
แก้เป็น: signature เปลี่ยน **และ** สถานะในบทไม่ตรงกับ `my-learning` ของบทนี้ (`trackIsBehind`: read.done · topicsDone เฉพาะเมื่อ topicsTotal > 0 · quiz.answered · จำนวนงานที่ส่ง) หรือ `revision` เปลี่ยน (ส่งงานซ้ำ) → ค่อย refresh
ผลบนจอ (user 2 · รายวิชา 22 บท 47): เปิดบท = 2 คำขอ (วิดเจ็ตข้างจอ + แถบ) · เพิ่มข้อที่ตอบ (ฝั่งหน้าเว็บ) = +1 คำขอหลัง ~1.2 วิ · คืนค่าให้ตรง server = ไม่ยิง · revision +1 = ยิง
