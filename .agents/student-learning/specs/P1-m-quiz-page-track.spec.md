# P1-m — แถบข้อสอบรายวิชาในหน้ารายการข้อสอบ + หน้ารายละเอียดข้อสอบ

แผน: `.agents/plans/student-learning-ux.md` ข้อ 5.1.1 (ตาราง "แสดง 3 ที่" แถวหน้าแบบทดสอบ + "ใครเห็น") + แถว P1-m (อยู่ใน PR #76 — branch `docs/learning-timeline-plan`)
ต่อจาก P1-k (#89 = `aef70d22`) และ P1-l (#92 = `09cccbad`): ใช้ `CourseStepTrack.vue` + `quizSteps` / `quizSummary` ที่มีอยู่แล้ว **ไม่สร้าง component ใหม่ ไม่แก้ helper**

## ขอบเขต
| หน้า | ไฟล์ | วงที่เน้น |
|---|---|---|
| รายการข้อสอบ | `pages/Learn/Courses/[id]/quizzes/index.vue` | ไม่มี (`active-url` = null) |
| รายละเอียดข้อสอบ | `pages/Learn/Courses/[id]/quizzes/[quizId]/index.vue` | ชุดที่เปิดอยู่ (วงแหวนเส้นประ + เลื่อนมากลางกล่องเอง — `CourseStepTrack` ทำไว้แล้ว) |

หน้าทำข้อสอบ (`attempt.vue`) · แก้ไข (`edit.vue`) · สร้าง (`create.vue`) → **ไม่มีแถบ**

- **โครง route (สำคัญ — ตรวจกับ route generator ของ Nuxt แล้ว):** `quizzes/index.vue` · `quizzes/[quizId]/index.vue` · `quizzes/[quizId]/attempt.vue` เป็น**หน้าพี่น้อง**กันใต้ `[id].vue` (ไม่ใช่แม่-ลูก — หน้าแม่ต้องเป็น `quizzes.vue` ซึ่งไม่มี)
  ⇒ `<NuxtPage />` ใน `quizzes/index.vue` ไม่มีลูกให้เรนเดอร์ · `isRoot` เป็นจริงเสมอ · `watch(isRoot)` ไม่เคยทำงาน (โค้ดเดิม ปล่อยไว้ **ห้ามลบ** ไม่อยู่ใน shard นี้)
  ⇒ ทุกครั้งที่เข้าหน้ารายการ/รายละเอียด หน้านั้น mount ใหม่ทั้งหน้า
  หน้ารายการเรียก `useMyLearning(learningCourseId, ref(null))` อยู่แล้ว → **ใช้ตัวเดิม ห้ามเรียกซ้ำ** · หน้ารายละเอียดเรียกของตัวเอง (key เดียวกัน → แชร์สถานะกับ `CoursePageShell` และหน้ารายการ)
- **สลับชุดข้อสอบ A → B ในหน้ารายละเอียด:** key ปกติของ `<NuxtPage>` (`nuxt/dist/pages/runtime/utils.js` `generateRouteKey` → interpolate `:quizId`) ต่างกัน → mount หน้าใหม่ · ค่าคงที่ `quizId` และ key `course-quiz-${quizId}` จึงไม่ค้างของชุดเก่า (ยังต้องตรวจบนจอ)
- **ใครเห็น:** สมาชิกรายวิชา (มีแถว `courseMemberOfAuth`) ที่ไม่ใช่ครู (`!isCourseAdmin`) · ครู/คนนอก → ไม่มีแถบ และหน้ารายละเอียดไม่ยิง API
- **ไม่บล็อกเนื้อหา:** ระหว่างรอโชว์โครงเทา · error → ไม่โชว์อะไรเลย · รายวิชาที่ `my-learning` ไม่มีข้อสอบเลย (`quizzes.length === 0`) → ไม่โชว์แถบ (หน้ารายการมีกล่อง "ยังไม่มีข้อสอบในรายวิชานี้" อยู่แล้ว)
- **ข้อมูลสดหลังส่งข้อสอบ — ไม่ต้องเขียนเพิ่ม:** ส่งข้อสอบใน `attempt.vue` แล้วปุ่มพากลับหน้ารายละเอียด/รายการ (`router.replace`) → หน้านั้น mount ใหม่ → `useMyLearning` ยิงเองตอน mount (`watch(key, …, { immediate: true })`)
  ⇒ **ห้ามใส่เงื่อนไขกันยิงซ้ำ** (เช่น "มี data แล้วไม่ต้องโหลด") — การยิงตอน mount คือสิ่งที่ทำให้วงเปลี่ยนเป็น ✓ หลังส่ง
  ความเสี่ยงที่ยอมรับ (Codex review): `useMyLearning` ข้ามการยิงถ้า key เดียวกันกำลังโหลดอยู่ — ถ้ามีคำขอที่เริ่ม**ก่อน**ส่งข้อสอบแล้วยังค้างตอนกลับมา วงจะได้ข้อมูลเก่า · ตัวเดียวที่ยิงก่อนได้คือ `CoursePageShell` ตอนเปิดรายวิชา (ยิงครั้งเดียว) ซึ่งจบไปนานแล้วก่อนจะส่งข้อสอบได้ → ไม่แก้ใน shard นี้
- **จำนวนคำขอ `/my-learning` (ขึ้นกับจังหวะ — ยอมรับ):** `CoursePageShell` ยิง key เดียวกันตอนเปิดรายวิชา · หน้ารายการ/รายละเอียดยิงตอน mount ถ้าตอนนั้นไม่มีคำขอค้าง
  เปิดลิงก์ตรง = 1–2 คำขอ (shell ยังโหลดอยู่ → หน้าข้าม) · เดินรายการ → รายละเอียด หรือกลับ = +1 ต่อการเข้าหน้า (ได้ข้อมูลสด) — ตรวจบนจอว่า**ไม่เกิน**นี้ (ไม่มี loop)
- **คืนสิทธิ์สอบในหน้ารายละเอียด** (`ExamEligibilityPanel` `@unlocked`) → refresh ทั้งข้อมูลข้อสอบเดิม**และ**แถบ (สถานะล็อกของวงเปลี่ยน)

## กติกา UI บังคับ (mobile-first — ห้ามละเมิด)
- class ที่ไม่มี prefix = สไตล์มือถือ แล้วค่อยเพิ่ม sm: md: lg: · ห้ามเขียน desktop-first
- ห้ามใช้ `hidden` ซ่อนข้อมูลสำคัญบนมือถือ
- ปุ่ม/ลิงก์ ≥ 44px (`min-h-[44px]` / `w-11 h-11`)
- แถว flex: ฝั่งห้ามบีบ `flex-shrink-0 whitespace-nowrap` · ฝั่งข้อความ `min-w-0 flex-1 break-words`
- padding/font ไล่เล็กไปใหญ่ `p-3 sm:p-6`, `text-xs sm:text-sm` · **markup ที่เพิ่มต้องไม่ทำให้หน้าเลื่อนแนวนอนที่ 375px** (แถบเลื่อนเฉพาะในกล่องของมันเอง — `CourseStepTrack` ทำไว้แล้ว)
  ปัญหาเดิมของหน้ารายละเอียด (หัวข้อ/คำอธิบายยาวไม่มี `break-words` · ปุ่ม "กลับไปหน้ารวมข้อสอบ" สูงไม่ถึง 44px) **ไม่อยู่ใน shard นี้ ห้ามแก้** — Claude จดเป็นงานแยกถ้าเห็นบนจอ
- `<script setup lang="ts">` · API ผ่าน `useMyLearning` เท่านั้น ห้าม `$fetch` · component import ตรงด้วย path เต็ม
- dark mode ทุก element ที่มีสี (`dark:`) · **ห้ามสีแดง/ชมพู/rose กับสถานะการเรียน**
- คำต้องห้ามในข้อความที่เพิ่ม: "ภาระงาน" · "แบบฝึกหัด" · "เสร็จสิ้น" · "หมดเขต" · "ปิดแล้ว"

## ไฟล์ที่แก้ได้ (ใต้ `C:\wamp64\www\nuxnan\ui\`)
1. `pages/Learn/Courses/[id]/quizzes/index.vue` — ส่วน A
2. `pages/Learn/Courses/[id]/quizzes/[quizId]/index.vue` — ส่วน B

ห้ามแตะ `CourseStepTrack.vue` · `useMyLearning.ts` · `QuizPost.vue` · `attempt.vue` · `api/` · ไฟล์อื่นทั้งหมด

---

## A. หน้ารายการ (`quizzes/index.vue`)

### A1. script
1. import (path เต็ม) — **แก้บรรทัด import เดิมของ useMyLearning** ให้เป็น:
   ```ts
   import CourseStepTrack from '~/components/learn/course/progress/CourseStepTrack.vue'
   import { useMyLearning, quizSteps, quizSummary, type MyLearningQuiz } from '~/composables/useMyLearning'
   ```
2. ใน destructure ของ `useMyLearning(learningCourseId, ref(null))` ที่มีอยู่ **เพิ่ม 1 บรรทัด** `error: learningError,` (ห้ามเรียก `useMyLearning` เพิ่ม)
3. computed (วางต่อจาก `learningQuizById`):
   ```ts
   // แถบข้อสอบรายวิชา (P1-m) — หน้ารายการไม่มีวงเน้น
   const quizTrack = computed(() => quizSteps(myLearning.value?.quizzes ?? []))
   const quizTrackSummary = computed(() => myLearning.value ? quizSummary(myLearning.value.quizzes) : null)
   const showQuizTrack = computed(() =>
     !!learningCourseId.value && !learningError.value && (myLearning.value?.quizzes.length ?? 0) > 0
   )
   const showQuizTrackSkeleton = computed(() =>
     !!learningCourseId.value && !learningError.value && !myLearning.value && learningLoading.value
   )
   ```
4. ห้ามแก้ logic เดิม (fetchQuizzes · handler · `watch(isRoot)` · `isRoot` · `<NuxtPage />` · `memberStatus` · `learningQuizById`)

### A2. template
ใน `<template v-else>` (ส่วน Content ใต้ `v-if="isRoot"`) วาง**หลัง**กล่องหัวข้อของครู (`<div v-if="isCourseAdmin" ...>` ปิดแล้ว) และ**ก่อน** `<!-- Empty State -->`:

```html
<!-- แถบข้อสอบรายวิชา (P1-m) — เฉพาะสมาชิกที่ไม่ใช่ครู -->
<div
  v-if="showQuizTrackSkeleton"
  class="mb-4 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-3 sm:p-6 animate-pulse"
  aria-hidden="true"
>
  <div class="h-4 w-24 rounded bg-gray-200 dark:bg-gray-700" />
  <div class="mt-4 flex gap-6 overflow-hidden">
    <div v-for="n in 4" :key="n" class="flex-shrink-0 flex flex-col items-center gap-2">
      <div class="w-11 h-11 rounded-full bg-gray-200 dark:bg-gray-700" />
      <div class="h-3 w-14 rounded bg-gray-200 dark:bg-gray-700" />
    </div>
  </div>
</div>
<CourseStepTrack
  v-else-if="showQuizTrack"
  class="mb-4"
  title="ข้อสอบรายวิชา"
  :steps="quizTrack"
  :summary="quizTrackSummary"
  empty-text="ยังไม่มีข้อสอบ"
/>
```
- ไม่ใส่ `active-url` (default null = ไม่มีวงเน้น) · ไม่ sticky · ไม่ต้องใส่ `section-id` / `focus-url` / `focus-tick`

---

## B. หน้ารายละเอียด (`quizzes/[quizId]/index.vue`)

### B1. script
1. import (path เต็ม) ต่อท้ายกลุ่ม import เดิม:
   ```ts
   import CourseStepTrack from '~/components/learn/course/progress/CourseStepTrack.vue'
   import { useMyLearning, quizSteps, quizSummary } from '~/composables/useMyLearning'
   ```
2. วางต่อจากบล็อก `const { data: quiz, refresh, pending } = await useAsyncData(...)` (ต้องอยู่หลังบรรทัดนี้ เพราะใช้ `quiz`):
   ```ts
   // แถบข้อสอบรายวิชา (P1-m) — เฉพาะสมาชิกที่ไม่ใช่ครู · ไม่บล็อกเนื้อหา
   const trackCourseId = computed<number | undefined>(() => {
     if (!quiz.value || isCourseAdmin?.value || !courseMemberOfAuth?.value) return undefined
     const id = Number(courseId)
     return Number.isFinite(id) && id > 0 ? id : undefined
   })
   const { data: myLearning, loading: trackLoading, error: trackError, refresh: refreshTrack } =
     useMyLearning(trackCourseId, ref(null))

   const quizTrack = computed(() => quizSteps(myLearning.value?.quizzes ?? []))
   const quizTrackSummary = computed(() => myLearning.value ? quizSummary(myLearning.value.quizzes) : null)
   // เทียบด้วย id — ห้ามเทียบ url กับ route.path (ตัวพิมพ์ /Learn/Courses ไม่ตรงกับ url จาก backend)
   const activeTrackUrl = computed(() =>
     myLearning.value?.quizzes.find(q => String(q.id) === String(quizId))?.url ?? null
   )
   const showTrack = computed(() =>
     !!trackCourseId.value && !trackError.value && (myLearning.value?.quizzes.length ?? 0) > 0
   )
   const showTrackSkeleton = computed(() =>
     !!trackCourseId.value && !trackError.value && !myLearning.value && trackLoading.value
   )

   const onEligibilityUnlocked = () => {
     refresh()
     if (trackCourseId.value) refreshTrack()
   }
   ```
   - `courseId` / `quizId` ในไฟล์นี้เป็นค่าคงที่จาก `route.params` (ไม่ใช่ ref) — ใช้ตรง ๆ แบบข้างบน **ห้ามแก้ให้เป็น reactive**
   - `ref` / `computed` เป็น auto-import ของ Nuxt (ไฟล์นี้ใช้อยู่แล้วโดยไม่ import) — ห้ามเพิ่ม `import ... from 'vue'`
3. `ExamEligibilityPanel`: เปลี่ยน `@unlocked="refresh"` → `@unlocked="onEligibilityUnlocked"` (บรรทัดเดียว)
4. ห้ามแก้ logic เดิมอื่น (useAsyncData · startQuiz · notOpen/isSubmitted/inProgress · group filter · ฟังก์ชันของครู)

### B2. template
ภายใน `<div v-else-if="quiz">` วาง**หลัง** `<!-- Header / Nav -->` (div ที่มีปุ่ม "กลับไปหน้ารวมข้อสอบ" ปิดแล้ว) และ**ก่อน** `<!-- Main Content -->`:

```html
<!-- แถบข้อสอบรายวิชา (P1-m) — เฉพาะสมาชิกที่ไม่ใช่ครู -->
<div
  v-if="showTrackSkeleton"
  class="mb-4 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-3 sm:p-6 animate-pulse"
  aria-hidden="true"
>
  <div class="h-4 w-24 rounded bg-gray-200 dark:bg-gray-700" />
  <div class="mt-4 flex gap-6 overflow-hidden">
    <div v-for="n in 4" :key="n" class="flex-shrink-0 flex flex-col items-center gap-2">
      <div class="w-11 h-11 rounded-full bg-gray-200 dark:bg-gray-700" />
      <div class="h-3 w-14 rounded bg-gray-200 dark:bg-gray-700" />
    </div>
  </div>
</div>
<CourseStepTrack
  v-else-if="showTrack"
  class="mb-4"
  title="ข้อสอบรายวิชา"
  :steps="quizTrack"
  :summary="quizTrackSummary"
  :active-url="activeTrackUrl"
  empty-text="ยังไม่มีข้อสอบ"
/>
```
- ไม่ sticky · ไม่ต้องใส่ `section-id` / `focus-url` / `focus-tick`
- `CourseStepTrack` root เป็น `<section>` ตัวเดียว → `class="mb-4"` ไหลลงไปได้ (P1-l ใช้แบบนี้แล้ว)

## ห้าม
- ห้ามยิง `my-learning` ให้คนนอก/ครู (`trackCourseId` / `learningCourseId` ต้องเป็น undefined)
- ห้ามคำนวณสถานะ/คะแนนชุดเอง — ใช้ `quizSteps` / `quizSummary` เท่านั้น
- ห้ามทำให้เนื้อหารอ `my-learning` (ห้าม `await refreshTrack()` · ห้ามผูก `pending`/`isLoading` กับ track loading)
- ห้าม `scrollIntoView` · ห้ามเพิ่ม package · ห้ามแตะไฟล์อื่น · ห้ามรัน `npm run build`

## เกณฑ์ผ่าน (รันจาก `C:\wamp64\www\nuxnan\ui`)
1. `git diff --stat` มี 2 ไฟล์ตาม "ไฟล์ที่แก้ได้" เท่านั้น · `quizzes/index.vue` deletion = 1 (บรรทัด import useMyLearning) · `[quizId]/index.vue` deletion = 1 (บรรทัด `@unlocked`)
2. `grep -c "CourseStepTrack from '~/components/learn/course/progress/CourseStepTrack.vue'"` = 1 ในแต่ละไฟล์
3. `grep -c "useMyLearning(" "pages/Learn/Courses/[id]/quizzes/index.vue"` = 1 (ไม่เพิ่มตัวที่สอง) · `grep -n "useMyLearning(trackCourseId" "pages/Learn/Courses/[id]/quizzes/[quizId]/index.vue"` เจอ
4. (Git Bash · pattern ใส่ single quote) `git diff -U0 -- 'pages/Learn/Courses/[id]/quizzes/' | grep '^+[^+]' | grep -nE '\$fetch|scrollIntoView|red-|rose-|pink-|ภาระงาน|แบบฝึกหัด|เสร็จสิ้น|หมดเขต|ปิดแล้ว'` ไม่เจอ
5. `git diff -U0 -- 'pages/Learn/Courses/[id]/quizzes/' | grep '^+[^+]' | grep -c 'dark:'` ≥ 8 (ตามสเปค = 10)
6. SFC parse ผ่านทั้ง 2 ไฟล์ (`@vue/compiler-sfc`) · `npx vue-tsc --noEmit` ไม่มี error ใหม่ใน 2 ไฟล์นี้
7. **ห้ามรัน `npm run build`**

(Claude ตรวจจอจริงเอง — นักเรียน user 2 · 375 / 1280 / dark:
หน้ารายการ: แถบอยู่ใต้หัวข้อ เหนือการ์ดข้อสอบ · ไม่มีวงเน้น · ทั้งหน้าไม่เลื่อนแนวนอน ·
หน้ารายละเอียด: แถบอยู่ใต้ปุ่ม "กลับไปหน้ารวมข้อสอบ" · วงชุดนี้มีวงแหวนและอยู่กลางกล่อง · **แตะวงชุดอื่นแล้วหัวข้อ/รายละเอียดข้อสอบเปลี่ยนเป็นชุดนั้นจริง** (ไฟล์นี้อ่าน `quizId` แบบไม่ reactive — ต้องพิสูจน์ว่า Nuxt mount หน้าใหม่) และวงเน้นย้ายตาม ·
ส่งข้อสอบ → กดกลับหน้ารายละเอียด → Network มี `/my-learning` ใหม่ และวงชุดนั้นเป็น ✓ "ได้ N คะแนน" ·
ข้อสอบที่ยังไม่ถึงวันเปิด = วงเทา 🔒 "เปิด …" ·
บัญชีครูไม่เห็นแถบทั้ง 2 หน้า และหน้ารายละเอียดไม่ยิง `/my-learning`)
