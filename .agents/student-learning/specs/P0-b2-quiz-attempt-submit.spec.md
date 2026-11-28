# สเปค P0-b2 — หน้าทำข้อสอบรายวิชา: นับเฉพาะข้อที่บันทึก · แผ่นยืนยันก่อนส่ง · รู้คะแนนทันทีหลังส่ง

> แผนแม่: `C:\wamp64\www\nuxnan\.agents\plans\student-learning-ux.md` (F10 F12 F13 F15 · D3 D4.1 · ข้อ 5.6 · ข้อ 6 แถว P0-b)
> ฐานโค้ด: `main` @ `4352d37e` · `attempt.vue` ยาว 336 บรรทัด — เลขบรรทัด ณ 2026-11-28
> **ต้องทำหลัง P0-b1** (ใช้ `savePendingFirstAnswers()` · getter `savedQuestionsCount` / `pendingFirstAnswerIds` / `pendingEditIds`)
> รับ `is_open` / `QUIZ_NOT_OPEN` จาก P0-i ถ้ามี — ถ้ายังไม่มี โค้ดส่วนนั้นแค่ไม่ทำงาน ไม่พัง
> ต้นแบบดีไซน์: HopeUI Pro Tailwind **ไม่มีหน้า modal/bottom sheet** (ตรวจ `page-catalog.md` + grep แล้ว 2026-11-28)
> → ใช้แบบ dialog ที่มีในเรพ (`AcademyAdminNav` drawer ของ SA-4: `Teleport to="body"` · `role="dialog"` · `aria-modal`) ตาม markup ข้อ 2 ด้านล่าง
> **ไม่อยู่ใน shard นี้:** แผงเลขข้อ 1–30 (= P1-h) · ปุ่ม "กลับไปภาพรวม" (= P1-b) · ค่าทำหลังกำหนด (= P2-a) · กติกาค่าแก้คำตอบ (= D6)

## ข้อห้ามประจำ
- ห้าม `git commit` · `git push` · `php artisan migrate` · `npm run build` · แตะ `.env` · ห้ามแตะ `api/`
- ห้ามแตะไฟล์นอกรายการ · template ของ `attempt.vue` ต้องมี root element เดียว (`<div class="container ...">` เดิม)
- `<Icon` ต้อง `import { Icon } from '@iconify/vue'` · เรียก API ผ่าน `const api = useApi()` เดิม · error ของ useApi อยู่ที่ `err.data`
- import component ด้วย path เต็ม (ชื่อสั้นของ component ในโฟลเดอร์ย่อยจะหายเงียบ)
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
- แผ่นยืนยันต้อง `z-[60]` ขึ้นไป (header ของ layout `z-50` · แถบล่างมือถือ `z-40`)

## บริบท (วิเคราะห์จบแล้ว — ห้ามออกแบบใหม่)
- หัวหน้าสอบนับ "ตอบแล้ว X/Y" จาก `answeredQuestionsCount` ที่**รวมข้อที่เลือกค้าง** → นักเรียนคิดว่าตอบครบ (ฐาน dev: ส่งทั้งที่มีข้อว่าง 198/2,164 ครั้ง · ไม่ตอบสักข้อ 12 ครั้ง)
- `finishAttempt()` (บรรทัด 197–238) ส่งทันทีไม่ถาม · ขึ้น "ระบบบันทึกเวลาเรียบร้อยแล้ว" แล้วเด้งไป `/courses/...` (route เก่า) — **ไม่บอกคะแนน**
- ปุ่มจบสอบบนมือถือเป็นไอคอนสี่เหลี่ยมแดงอย่างเดียว (`hidden sm:inline` บรรทัด 291)
- ตัวจับเวลานับขึ้น (บรรทัด 126) แต่ไม่บอกว่าเวลาเป็นแค่คำแนะนำ (D3 = ไม่บังคับ · `quiz.time_limit` = นาที อาจเป็น null)
- สอบแก้ (บรรทัด 78–95): ถามว่า "ต้องการเริ่มทำใหม่หรือไม่? [เริ่มใหม่]" แต่ระบบ**เปิดกระดาษเดิม** (แถวผลเดิม · คำตอบเดิมอยู่ครบ)
- `PUT .../results/{id}` ที่ `finalize: true` คืน `quizResult` ที่คิดคะแนนแล้ว: `score` · `percentage` · `status` (3 = ผ่าน · 4 = ไม่ผ่าน — `QuizConstants`) · `attempted_questions`
- คะแนนเต็มของชุด: ใช้ **ผลรวม `points` ของคำถาม** (`course_quizzes.total_score` เป็น counter ที่อาจเพี้ยน) · แสดงคะแนนด้วย `formatScore` จาก `~/utils/scoreFormat` (รองรับ .5)
- `CourseScoreService` นับคะแนนข้อที่บันทึกแล้วแม้ยังไม่กดส่ง — **ห้ามเขียนว่า "ถ้าไม่ส่งจะไม่ได้คะแนน"**

## ไฟล์ที่แก้ได้
1. `C:\wamp64\www\nuxnan\ui\pages\Learn\Courses\[id]\quizzes\[quizId]\attempt.vue`
2. สร้างใหม่: `C:\wamp64\www\nuxnan\ui\components\learn\course\quiz\QuizSubmitSheet.vue`

## การแก้

### 1) `attempt.vue` — script
- import เพิ่ม: `import QuizSubmitSheet from '@/components/learn/course/quiz/QuizSubmitSheet.vue'` · `import { formatScore } from '~/utils/scoreFormat'`
- `const swal = useSweetAlert()` (ใช้กับข้อความใหม่ · Swal เดิมในไฟล์คงไว้ได้)
- `const viewerRef = ref<any>(null)`
- แทน `answeredCount` (บรรทัด 32–34) ด้วย:
```ts
const savedCount = computed(() => answersStore.savedQuestionsCount(quizId as string))
const pendingCount = computed(() =>
  answersStore.pendingFirstAnswerIds(quizId as string).length + answersStore.pendingEditIds(quizId as string).length)
const fullScore = computed(() => normalizedQuestions.value.reduce((s: number, q: any) => s + (Number(q.points) || 0), 0))

// D3 — เวลาเป็นแค่คำแนะนำ
const suggestedSeconds = computed(() => (Number(quiz.value?.time_limit) || 0) * 60)
const isOverSuggested = computed(() => suggestedSeconds.value > 0 && timeElapsed.value > suggestedSeconds.value)

const formatThaiDateTime = (d?: string | null) => d
  ? new Date(d).toLocaleString('th-TH', { day: 'numeric', month: 'short', year: '2-digit', hour: '2-digit', minute: '2-digit' })
  : ''
```
- **ประตูวันเปิด (P0-i)** ใน `initQuiz` ต่อจาก `const res = await api.get(...)` (บรรทัด 56) **ก่อน** guard `canTakeExam`:
```ts
        if (res.is_open === false) {
          await Swal.fire({
            icon: 'info',
            title: 'ยังไม่ถึงเวลาเปิด',
            text: res.opens_at ? `ข้อสอบนี้เปิดให้ทำ ${formatThaiDateTime(res.opens_at)}` : 'ข้อสอบนี้ยังไม่เปิดให้ทำ',
            confirmButtonText: 'กลับไปหน้ารายละเอียด',
          })
          isLeavingConfirmed.value = true
          router.replace(`/Learn/Courses/${courseId}/quizzes/${quizId}`)
          return
        }
```
  และใน `catch` (บรรทัด 115–117): ถ้า `err?.data?.code === 'QUIZ_NOT_OPEN'` ทำแบบเดียวกัน (ใช้ `err.data.opens_at`) · กรณีอื่นเปลี่ยนเป็น
  `Swal.fire('เกิดข้อผิดพลาด', err?.data?.message || 'โหลดข้อสอบไม่สำเร็จ กรุณาลองใหม่', 'error')`
- **ล้างสถานะค้างของ store ก่อนแสดงคำถาม:** ใน `initQuiz` ก่อนบรรทัด `quiz.value = res.quiz` (บรรทัด 73) ใส่ `answersStore.clearQuizAnswers(quizId as string)`
  (Pinia อยู่ข้ามหน้า — ตัวเลือกที่เคยเลือกค้างในรอบก่อนจะโผล่เป็น "ยังไม่บันทึก" ปลอม · `QuestionsListViewer` เติมข้อที่บันทึกแล้วกลับจาก `q.user_answer` ตอน mount อยู่แล้ว)
- **route เก่า** `/courses/${courseId}/quizzes/${quizId}` (บรรทัด 69, 93, 231) → `/Learn/Courses/${courseId}/quizzes/${quizId}` ทุกที่
- **ข้อความสอบแก้** (บรรทัด 79–86) เปลี่ยนเป็น:
```ts
                const retry = await Swal.fire({
                    title: 'สอบแก้',
                    html: 'ระบบจะเปิดกระดาษคำตอบเดิมของคุณ<br>• ข้อที่ตอบแล้วยังอยู่ แก้ได้ทีละข้อ (มีค่าแก้ตามที่ครูตั้ง)<br>• ข้อที่ยังว่างตอบได้ฟรี<br>• คะแนนคิดใหม่ทันทีที่บันทึก',
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonText: 'เปิดกระดาษคำตอบ',
                    cancelButtonText: 'ยกเลิก',
                })
```
- **แผ่นยืนยัน** — เพิ่ม:
```ts
const showSubmitSheet = ref(false)
const sheet = ref<{ unanswered: number[]; pendingFirst: number[]; pendingEdit: number[] }>({ unanswered: [], pendingFirst: [], pendingEdit: [] })
const submitResult = ref<any>(null)
const unansweredAtSubmit = ref(0)

const questionNumberOf = (qid: number | string) =>
  normalizedQuestions.value.findIndex((q: any) => String(q.id) === String(qid)) + 1

const openSubmitSheet = () => {
  if (isSubmitting.value || submitResult.value) return
  const qz = quizId as string
  const toNumbers = (ids: string[]) => ids.map(questionNumberOf).filter((n) => n > 0).sort((a, b) => a - b)
  sheet.value = {
    unanswered: normalizedQuestions.value
      .filter((q: any) => !answersStore.isQuestionAnswered(qz, q.id) && !answersStore.getTemporaryAnswer(qz, q.id))
      .map((q: any) => questionNumberOf(q.id)),
    pendingFirst: toNumbers(answersStore.pendingFirstAnswerIds(qz)),
    pendingEdit: toNumbers(answersStore.pendingEditIds(qz)),
  }
  showSubmitSheet.value = true
}

const goToQuestion = (n: number) => {
  showSubmitSheet.value = false
  const q = normalizedQuestions.value[n - 1]
  if (!q) return
  nextTick(() => document.getElementById(`quiz-q-${q.id}`)?.scrollIntoView({ behavior: 'smooth', block: 'start' }))
}

const stopClocks = () => {
  if (timerInterval.value) { clearInterval(timerInterval.value); timerInterval.value = null }
  if (durationInterval.value) { clearInterval(durationInterval.value); durationInterval.value = null }
}
const resumeClocks = () => {
  startTimer()
  if (!durationInterval.value) durationInterval.value = setInterval(updateDuration, 10000)
}
```
- **แทน `finishAttempt()` ทั้งก้อน** (บรรทัด 197–238) ด้วย `submitAttempt()`:
```ts
const submitAttempt = async () => {
  if (isSubmitting.value) return
  isSubmitting.value = true
  try {
    // 1) ข้อที่เลือกค้างและยังไม่เคยบันทึก = ตอบครั้งแรก (ฟรี) → บันทึกให้ก่อนส่ง · ข้อที่กำลังแก้ไม่แตะ
    const r = await viewerRef.value?.savePendingFirstAnswers?.()
    if (r?.failed?.length) {
      isSubmitting.value = false
      openSubmitSheet()
      swal.error(`บันทึกข้อ ${r.failed.map(questionNumberOf).join(', ')} ไม่สำเร็จ — กรุณากด "บันทึกคำตอบ" ที่ข้อนั้นแล้วส่งใหม่`)
      return
    }
    unansweredAtSubmit.value = normalizedQuestions.value.length - answersStore.savedQuestionsCount(quizId as string)

    // 2) หยุดเวลาแล้วส่ง
    stopClocks()
    if (!quizResult.value?.id) throw new Error('Result ID not found')
    const res: any = await api.put(`/api/courses/${courseId}/quizzes/${quizId}/results/${quizResult.value.id}`, {
      finalize: true,
      duration: timeElapsed.value,
    })
    submitResult.value = res?.quizResult ?? { score: null, percentage: null, status: null }
    showSubmitSheet.value = false
    isLeavingConfirmed.value = true
    window.scrollTo({ top: 0, behavior: 'smooth' })
  } catch (err: any) {
    console.error(err)
    swal.error(err?.data?.message || 'ส่งข้อสอบไม่สำเร็จ กรุณาลองใหม่')
    isSubmitting.value = false
    resumeClocks()
  }
}
```
  (`isSubmitting` คงเป็น `true` หลังส่งสำเร็จ — heartbeat จะไม่ยิงซ้ำ)

### 2) `QuizSubmitSheet.vue` (ใหม่ — `<script setup lang="ts">`)
props / emits:
```ts
const props = defineProps<{
  open: boolean
  total: number
  saved: number
  unanswered: number[]     // เลขข้อ เริ่มที่ 1
  pendingFirst: number[]
  pendingEdit: number[]
  submitting: boolean
}>()
const emit = defineEmits<{ close: []; confirm: []; 'go-to': [n: number] }>()
```
พฤติกรรม: เปิดอยู่ → ล็อกการเลื่อนหน้า (`document.body.style.overflow = 'hidden'`) · ปิด/unmount → คืนค่า ·
`Escape` ปิดได้เมื่อ `!submitting` (ใส่/ถอด listener ใน `onMounted`/`onBeforeUnmount`) · คลิกฉากหลังปิดได้เมื่อ `!submitting`

markup (ปรับข้อความ/สีได้ แต่โครงต้องเป็นแบบนี้):
```html
<Teleport to="body">
  <div v-if="open" class="fixed inset-0 z-[60] flex items-end justify-center sm:items-center sm:p-4"
       role="dialog" aria-modal="true" aria-labelledby="quiz-submit-title">
    <div class="absolute inset-0 bg-black/50" @click="!submitting && emit('close')" />
    <div class="relative max-h-[85vh] w-full overflow-y-auto rounded-t-2xl bg-white p-4 pb-[calc(1rem+env(safe-area-inset-bottom))] shadow-xl dark:bg-gray-800 sm:max-w-md sm:rounded-2xl sm:p-6">
      <h2 id="quiz-submit-title" class="text-lg font-bold text-gray-900 dark:text-white sm:text-xl">ส่งข้อสอบ?</h2>
      <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">บันทึกแล้ว {{ saved }} จาก {{ total }} ข้อ</p>
      <!-- กล่องสถานะ (ลำดับนี้) -->
      <!-- ก) ครบทุกข้อ: เมื่อ unanswered/pendingFirst/pendingEdit ว่างหมด → กล่องเขียว "ตอบครบทุกข้อแล้ว" -->
      <!-- ข) pendingFirst: กล่องฟ้า "ข้อ 3, 8 เลือกไว้แต่ยังไม่บันทึก — ระบบจะบันทึกให้ก่อนส่ง (ตอบครั้งแรก ไม่เสียแต้ม)" -->
      <!-- ค) pendingEdit: กล่องส้ม "ข้อ 4 แก้ค้างไว้ยังไม่บันทึก — ถ้าส่งเลย ระบบใช้คำตอบเดิม · ถ้าจะแก้ ต้องกด "บันทึกคำตอบ" เอง (มีค่าแก้)" + ปุ่มเลขข้อ -->
      <!-- ง) unanswered: กล่องส้ม "ยังไม่ได้ตอบ N ข้อ — ข้อที่ไม่ตอบได้ 0 คะแนน" + ปุ่มเลขข้อ -->
      <!-- ปุ่มเลขข้อ: <div class="mt-2 flex flex-wrap gap-2"> <button type="button" class="min-h-[44px] min-w-[44px] rounded-lg border px-3 text-sm font-semibold ..." @click="emit('go-to', n)">ข้อ {{ n }}</button> -->
      <div class="mt-5 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
        <button type="button" :disabled="submitting" class="min-h-[44px] rounded-xl border border-gray-300 px-4 font-semibold text-gray-700 dark:border-gray-600 dark:text-gray-200 disabled:opacity-50" @click="emit('close')">กลับไปทำต่อ</button>
        <button type="button" :disabled="submitting" class="inline-flex min-h-[44px] items-center justify-center gap-2 rounded-xl bg-indigo-600 px-5 font-bold text-white hover:bg-indigo-700 disabled:opacity-60" @click="emit('confirm')">
          <Icon v-if="submitting" icon="eos-icons:loading" class="h-5 w-5 animate-spin" />
          <Icon v-else icon="fluent:send-24-filled" class="h-5 w-5" />
          {{ submitting ? 'กำลังส่ง…' : 'ส่งข้อสอบ' }}
        </button>
      </div>
    </div>
  </div>
</Teleport>
```
- รายการเลขข้อในข้อความใช้ `n.join(', ')` · กล่องทุกกล่องมีสี dark mode ครบ (`dark:` ≥ 15 จุดในไฟล์)

### 3) `attempt.vue` — template
- **หัวติดจอ** (บรรทัด 251–296):
  - ป้ายนับบนมือถือ (บรรทัด 260–263) และ desktop (268–271): ใช้ `savedCount` · ข้อความ "บันทึกแล้ว {{ savedCount }}/{{ normalizedQuestions.length }}" (desktop: "บันทึกแล้ว **X** / Y ข้อ")
  - ต่อจากป้ายนับทั้งสองแบบ: `v-if="pendingCount > 0"` ป้ายส้ม `whitespace-nowrap rounded-full bg-amber-100 px-2 py-1 text-[10px] font-bold text-amber-800 dark:bg-amber-900/40 dark:text-amber-300 sm:text-xs` = "ยังไม่บันทึก {{ pendingCount }}"
    (มือถือ: ห่อป้ายนับ + ป้ายนี้ใน `<div class="flex flex-shrink-0 items-center gap-1">`)
  - กล่องเวลา (บรรทัด 275–283): เมื่อ `isOverSuggested && !isSubmitting` สีพื้นเป็น `bg-gradient-to-r from-amber-600 to-amber-500 ring-amber-100 dark:ring-amber-900/50` แทนสีฟ้า
  - ปุ่มส่งบนหัว (บรรทัด 286–293): `@click="openSubmitSheet"` · `:disabled="isSubmitting || !!submitResult"` · สี `bg-indigo-600 hover:bg-indigo-700 border-indigo-800` แทนแดง ·
    ข้อความ **โชว์ทุกจอ** `<span class="whitespace-nowrap text-sm sm:text-base">ส่งข้อสอบ</span>` (ลบ `hidden sm:inline`) · ไอคอน `fluent:send-24-filled`
  - แถวใหม่ล่างสุดของหัว (เต็มกว้าง) เมื่อ `suggestedSeconds > 0`:
    `<p class="w-full text-center text-[11px] sm:text-left sm:text-xs" :class="isOverSuggested ? 'font-semibold text-amber-700 dark:text-amber-400' : 'text-gray-500 dark:text-gray-400'">`
    ข้อความ: `isOverSuggested ? 'เกินเวลาแนะนำแล้ว ทำต่อได้ ไม่หักคะแนน' : `เวลาแนะนำ ${quiz.time_limit} นาที · ใช้เกินได้ ไม่หักคะแนน``
- **แถบกติกา** ใหม่ ใต้หัว ก่อนรายการคำถาม (`v-if="!submitResult"`):
  `<div class="mb-4 rounded-xl border border-blue-100 bg-blue-50 p-3 text-xs text-blue-900 dark:border-blue-900/50 dark:bg-blue-900/20 dark:text-blue-200 sm:text-sm">` + `<ul class="space-y-1">` 3 ข้อ:
  `เลือกคำตอบแล้วกด "บันทึกคำตอบ" ทีละข้อ · ข้อที่ยังไม่บันทึกมีกรอบสีส้ม` · `ตอบครั้งแรกฟรี · แก้คำตอบที่บันทึกแล้วมีค่าแก้ตามที่ครูตั้ง` · `ทำเสร็จกด "ส่งข้อสอบ" — ข้อที่เลือกค้างไว้ ระบบบันทึกให้ก่อนส่ง`
- **รายการคำถาม** (บรรทัด 302–326): ห่อด้วย `v-if="!submitResult"` · ใส่ `ref="viewerRef"` ที่ `<QuestionsListViewer>` ·
  ปุ่มล่าง (บรรทัด 314–324): `@click="openSubmitSheet"` · `min-h-[44px]` · สี indigo แบบปุ่มบน · ข้อความ "ส่งข้อสอบ" (แทน "สิ้นสุดการทำข้อสอบ (หยุดเวลา)") · ไอคอน `fluent:send-24-filled`
- **หน้าผลหลังส่ง** ใหม่ `v-if="submitResult"` แทนตำแหน่งรายการคำถาม:
  `<section class="rounded-2xl border border-gray-200 bg-white p-4 text-center shadow-sm dark:border-gray-700 dark:bg-gray-800 sm:p-8" aria-live="polite">`
  - ไอคอน `fluent:checkmark-circle-24-filled` `mx-auto h-12 w-12 text-emerald-500` · หัว "ส่งข้อสอบแล้ว"
  - คะแนน (เมื่อ `submitResult.score !== null`): `<p class="mt-3 text-3xl font-black text-gray-900 dark:text-white sm:text-4xl">{{ formatScore(submitResult.score) }} <span class="text-base font-medium text-gray-500">/ {{ formatScore(fullScore) }} คะแนน</span></p>`
  - `<p>` `{{ Math.round(Number(submitResult.percentage) || 0) }}%` + ป้าย `submitResult.status === 3` ? "ผ่านเกณฑ์" (เขียว) : "ยังไม่ผ่านเกณฑ์" (แดง) + `(เกณฑ์ผ่าน {{ quiz.passing_score }}%)`
  - `<p class="text-sm text-gray-600 dark:text-gray-300">คะแนนนี้นับเข้าคะแนนรายวิชาแล้ว</p>`
  - เมื่อ `unansweredAtSubmit > 0`: `<p class="text-sm text-amber-700 dark:text-amber-400">ไม่ได้ตอบ {{ unansweredAtSubmit }} ข้อ (ข้อนั้นได้ 0 คะแนน)</p>`
  - ปุ่ม 2 ปุ่ม `mt-6 flex flex-col gap-2 sm:flex-row sm:justify-center` · `min-h-[44px]`:
    "ดูรายละเอียดข้อสอบ" → `router.replace(`/Learn/Courses/${courseId}/quizzes/${quizId}`)` · "กลับหน้ารวมข้อสอบ" → `router.replace(`/Learn/Courses/${courseId}/quizzes`)`
- **ต่อท้ายใน root div**:
  `<QuizSubmitSheet :open="showSubmitSheet" :total="normalizedQuestions.length" :saved="savedCount" :unanswered="sheet.unanswered" :pending-first="sheet.pendingFirst" :pending-edit="sheet.pendingEdit" :submitting="isSubmitting" @close="showSubmitSheet = false" @confirm="submitAttempt" @go-to="goToQuestion" />`

## เกณฑ์ผ่าน (Claude รันเอง)
```bash
cd C:/wamp64/www/nuxnan/ui
A="pages/Learn/Courses/[id]/quizzes/[quizId]/attempt.vue"; S=components/learn/course/quiz/QuizSubmitSheet.vue
grep -c "finishAttempt\|answeredQuestionsCount\|สิ้นสุดการ\|ระบบบันทึกเวลาเรียบร้อย\|hidden sm:inline" "$A"   # = 0
grep -c "\`/courses/" "$A"                          # = 0 (ไม่เหลือ route เก่า)
grep -c "savePendingFirstAnswers\|openSubmitSheet\|submitAttempt" "$A"   # ≥ 5
grep -c "QUIZ_NOT_OPEN\|is_open" "$A"               # ≥ 2
grep -c "z-\[60\]" "$S"                             # ≥ 1
grep -c "import { Icon } from '@iconify/vue'" "$S"  # = 1
grep -o "dark:" "$S" | wc -l                        # ≥ 15
grep -o "dark:" "$A" | wc -l                        # ≥ 24 (ก่อนแก้ = 18)
compile SFC ทั้ง 2 ไฟล์ (@vue/compiler-sfc compileScript inlineTemplate) · npx vitest run tests/questionAnswers.spec.ts
```
**Claude เปิดจอจริง (บัญชีนักเรียน — เจ้าของสลับบัญชีใน browser pane เอง) ที่ 375 → 768 → 1280** บนข้อสอบรายวิชาชุดที่นักเรียนยังไม่เคยทำ:
1. บันทึก 2 ข้อ · เลือกข้อที่ 3 ค้าง → หัวขึ้น "บันทึกแล้ว 2/N" + "ยังไม่บันทึก 1" · ข้อ 3 มีกรอบส้ม
2. กด "ส่งข้อสอบ" (มือถือเห็นตัวหนังสือ) → แผ่นยืนยันขึ้นจากล่าง ทับแถบล่างของแอป · บอกข้อ 3 จะบันทึกให้ · บอกข้อที่ยังไม่ตอบพร้อมปุ่มเลขข้อ · กดเลขข้อ → แผ่นปิด เลื่อนไปข้อนั้น
3. กดส่งจริง → หน้าผลบอกคะแนน/เปอร์เซ็นต์/ผ่านไม่ผ่าน · ตรวจฐาน: `user_answer_questions` ของคนนี้ชุดนี้มีข้อ 3 · `course_quiz_results.completed_at` มีค่า
4. ปล่อยเวลาเกินเวลาแนะนำ (ใช้ชุดที่ตั้ง 10 นาที หรือรอ) → กล่องเวลาเป็นสีส้ม + "เกินเวลาแนะนำแล้ว ทำต่อได้ ไม่หักคะแนน" · ไม่มีอะไรส่งเอง
5. เปิดหน้าสอบซ้ำบนชุดที่ส่งแล้ว → ข้อความ "สอบแก้" ใหม่ · ทุกจอไม่มีเลื่อนแนวนอน · console ไม่มี error
