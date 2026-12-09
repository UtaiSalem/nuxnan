<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, toRef, watch } from 'vue'
import { Icon } from '@iconify/vue'
import MyProgressDetails from '@/components/learn/course/MyProgressDetails.vue'
import MyLearningStatusBadge from '@/components/learn/course/progress/MyLearningStatusBadge.vue'
import {
  useMyLearning,
  formatScore,
  formatThaiDate,
  formatThaiDateTime,
  daysUntil,
  daysOverdue,
  type MyLearningAssignment,
  type MyLearningLesson,
  type MyLearningNextStepType,
  type MyLearningQuiz,
  type MyLearningScorePair,
} from '@/composables/useMyLearning'

type StatusKind = 'done' | 'actionable' | 'pending' | 'locked' | 'overdue'
interface Badge { kind: StatusKind; text: string }

const props = withDefaults(defineProps<{
  courseId?: number
  memberId?: number | null
  isCourseAdmin?: boolean
  courseMemberOfAuth?: Record<string, any> | null
}>(), {
  courseId: undefined,
  memberId: null,
  isCourseAdmin: false,
  courseMemberOfAuth: null,
})

const { data, loading, errorCode, refresh } = useMyLearning(
  toRef(props, 'courseId'),
  toRef(props, 'memberId'),
)

/** Viewing own data (teachers viewing a student pass memberId). */
const isOwnView = computed(() => !props.memberId)
const isInitialLoading = computed(() => !data.value && !errorCode.value)

// ---------- 2.2 next step ----------
const NEXT_STEP_BUTTON: Partial<Record<MyLearningNextStepType, string>> = {
  course_quiz_continue: 'ทำข้อสอบต่อ',
  overdue: 'ไปทำเลย',
  due_soon: 'ไปทำเลย',
  lesson_read: 'อ่านบทเรียน',
  lesson_quiz: 'ทำแบบทดสอบท้ายบท',
  lesson_assignment: 'ไปทำงาน',
  course_assignment: 'ไปทำงาน',
  course_quiz: 'เริ่มทำข้อสอบ',
}

const NEXT_STEP_ICON: Record<MyLearningNextStepType, { icon: string; color: string }> = {
  course_quiz_continue: { icon: 'fluent:clock-24-regular', color: 'text-amber-600 dark:text-amber-400' },
  overdue: { icon: 'fluent:warning-24-regular', color: 'text-orange-600 dark:text-orange-400' },
  due_soon: { icon: 'fluent:hourglass-24-regular', color: 'text-primary-600 dark:text-primary-400' },
  lesson_read: { icon: 'fluent:book-open-24-regular', color: 'text-primary-600 dark:text-primary-400' },
  lesson_quiz: { icon: 'fluent:clipboard-task-24-regular', color: 'text-primary-600 dark:text-primary-400' },
  lesson_assignment: { icon: 'fluent:document-edit-24-regular', color: 'text-primary-600 dark:text-primary-400' },
  course_assignment: { icon: 'fluent:document-edit-24-regular', color: 'text-primary-600 dark:text-primary-400' },
  course_quiz: { icon: 'fluent:clipboard-checkmark-24-regular', color: 'text-primary-600 dark:text-primary-400' },
  exam_locked: { icon: 'fluent:lock-closed-24-regular', color: 'text-gray-400 dark:text-gray-500' },
  waiting_open: { icon: 'fluent:lock-closed-24-regular', color: 'text-gray-400 dark:text-gray-500' },
  awaiting_approval: { icon: 'fluent:person-clock-24-regular', color: 'text-gray-400 dark:text-gray-500' },
  done: { icon: 'fluent:trophy-24-filled', color: 'text-green-600 dark:text-green-400' },
}

const nextStep = computed(() => data.value?.next_step ?? null)
const nextStepIcon = computed(() => NEXT_STEP_ICON[nextStep.value?.type ?? 'done'] ?? NEXT_STEP_ICON.done)
const nextStepButton = computed(() => {
  const step = nextStep.value
  if (!step || !step.url) return null
  return NEXT_STEP_BUTTON[step.type] ?? null
})
const isMutedStep = computed(() => ['waiting_open', 'awaiting_approval'].includes(nextStep.value?.type ?? ''))

/** Card holding the oldest overdue item (for the backlog "ดูรายการ" link). */
const backlogAnchor = computed<string | null>(() => {
  const d = data.value
  if (!d) return null
  const items: Array<{ due: number; anchor: string }> = []
  const toTime = (iso: string | null) => (iso ? new Date(iso).getTime() : Number.MAX_SAFE_INTEGER)
  d.quizzes.filter(q => q.overdue).forEach(q => items.push({ due: toTime(q.due_at), anchor: 'my-learning-quizzes' }))
  d.assignments.filter(a => a.overdue).forEach(a => items.push({ due: toTime(a.due_at), anchor: 'my-learning-assignments' }))
  d.lessons.forEach(l => l.assignments.filter(a => a.overdue)
    .forEach(a => items.push({ due: toTime(a.due_at), anchor: 'my-learning-lessons' })))
  items.sort((a, b) => a.due - b.due)
  return items[0]?.anchor ?? null
})

function scrollToId(id: string) {
  if (import.meta.server) return
  document.getElementById(id)?.scrollIntoView({ behavior: 'smooth', block: 'start' })
}

// ---------- 2.3 summary ----------
const progressPercent = computed(() => {
  const p = data.value?.progress
  if (!p || p.total <= 0) return 0
  return Math.min(100, Math.max(0, (p.done / p.total) * 100))
})

// ---------- shared due-date labels ----------
function overdueText(iso: string): string {
  const d = daysOverdue(iso)
  return d <= 0 ? 'เลยกำหนดส่งวันนี้ · ยังทำได้' : `เลยกำหนดส่ง ${d} วัน · ยังทำได้`
}

function dueText(iso: string): string {
  const n = daysUntil(iso)
  return n <= 1 ? 'กำหนดส่งวันนี้' : `กำหนดส่ง ${formatThaiDate(iso)} (อีก ${n} วัน)`
}

// ---------- 2.4 lessons ----------
function lessonStatus(lesson: MyLearningLesson): StatusKind {
  const quizDone = lesson.quiz.total === 0 || lesson.quiz.answered === lesson.quiz.total
  const assignmentsDone = lesson.assignments.every(a => a.state !== 'not_submitted')
  if (lesson.read.done && quizDone && assignmentsDone) return 'done'
  const started = lesson.read.done
    || lesson.read.topics_done > 0
    || lesson.quiz.answered > 0
    || lesson.assignments.some(a => a.state !== 'not_submitted')
  return started ? 'pending' : 'actionable'
}

const LESSON_STATUS_LABEL: Record<StatusKind, string> = {
  done: 'ครบแล้ว',
  pending: 'เริ่มแล้วบางส่วน',
  actionable: 'ยังไม่เริ่ม',
  locked: 'ยังทำไม่ได้',
  overdue: 'เลยกำหนดส่ง',
}

function lessonReadBadge(lesson: MyLearningLesson): Badge {
  if (lesson.read.done) return { kind: 'done', text: 'อ่านจบแล้ว' }
  if (lesson.read.topics_total > 0) {
    return {
      kind: lesson.read.topics_done > 0 ? 'pending' : 'actionable',
      text: `อ่านแล้ว ${lesson.read.topics_done}/${lesson.read.topics_total} หัวข้อ`,
    }
  }
  return { kind: 'actionable', text: 'ยังไม่ได้อ่าน' }
}

function lessonQuizBadge(lesson: MyLearningLesson): Badge {
  const q = lesson.quiz
  const base = `แบบทดสอบท้ายบท ${q.answered}/${q.total}`
  if (q.answered >= q.total) return { kind: 'done', text: base }
  if (q.locked) {
    const reason = q.lock_reason === 'read_first' ? 'อ่านให้จบก่อน' : 'รออนุมัติ'
    return { kind: 'locked', text: `${base} · ${reason}` }
  }
  return { kind: q.answered > 0 ? 'pending' : 'actionable', text: base }
}

// ---------- 2.5 quizzes / assignments ----------
function quizLockText(q: MyLearningQuiz): string {
  if (q.lock_reason === 'not_open_yet') {
    return q.opens_at ? `เปิดให้ทำ ${formatThaiDateTime(q.opens_at)}` : 'ยังไม่เปิดให้ทำ'
  }
  if (q.lock_reason === 'not_eligible') return 'ยังไม่มีสิทธิ์สอบ'
  return 'รออนุมัติ'
}

function quizBadge(q: MyLearningQuiz): Badge {
  if (q.state === 'submitted') {
    const parts = [`${formatScore(q.score)}/${formatScore(q.max)}`]
    if (q.passed === true) parts.push('ผ่าน')
    if (q.passed === false) parts.push('ไม่ผ่าน')
    if (formatScore(q.counted_score) !== formatScore(q.score)) parts.push(`คะแนนที่นับเกรด ${formatScore(q.counted_score)}`)
    return { kind: 'done', text: parts.join(' · ') }
  }
  if (q.state === 'in_progress') {
    const parts = ['ทำค้าง']
    if (Number(q.counted_score) > 0) parts.push(`สอบแก้อยู่ คะแนนที่นับตอนนี้ ${formatScore(q.counted_score)}`)
    if (!q.actionable) parts.push(quizLockText(q))
    return { kind: 'pending', text: parts.join(' · ') }
  }
  if (!q.actionable) return { kind: 'locked', text: quizLockText(q) }
  if (q.overdue && q.due_at) return { kind: 'overdue', text: overdueText(q.due_at) }
  if (q.due_at) return { kind: 'actionable', text: dueText(q.due_at) }
  return { kind: 'actionable', text: 'ทำได้' }
}

function assignmentBadge(a: MyLearningAssignment, isLessonLevel: boolean): Badge {
  if (a.state === 'graded') return { kind: 'done', text: `${formatScore(a.score)}/${formatScore(a.max)}` }
  if (a.state === 'submitted') return { kind: 'pending', text: 'ส่งแล้ว · รอตรวจ' }
  if (isLessonLevel && a.locked) {
    return { kind: 'locked', text: a.lock_reason === 'read_first' ? 'อ่านบทให้จบก่อน' : 'รออนุมัติ' }
  }
  if (!isLessonLevel && data.value?.can_answer === false) return { kind: 'locked', text: 'รออนุมัติ' }
  if (a.overdue && a.due_at) return { kind: 'overdue', text: overdueText(a.due_at) }
  if (a.due_at) return { kind: 'actionable', text: dueText(a.due_at) }
  return { kind: 'actionable', text: 'ยังไม่ส่ง' }
}

function lessonAssignmentBadge(item: MyLearningAssignment): Badge {
  const badge = assignmentBadge(item, true)
  return { kind: badge.kind, text: `งาน ${item.title} · ${badge.text}` }
}

const eligibility = computed(() => data.value?.exam_eligibility ?? null)
const showIneligible = computed(() => eligibility.value?.status === 'ineligible' && !eligibility.value?.can_take_exam)
const showAtRisk = computed(() => eligibility.value?.status === 'at_risk')

// ---------- 2.6 score by source ----------
const SOURCE_LABELS: Array<{ key: 'lesson_quiz' | 'assignment' | 'course_quiz' | 'external'; label: string }> = [
  { key: 'lesson_quiz', label: 'แบบทดสอบท้ายบท' },
  { key: 'assignment', label: 'งาน' },
  { key: 'course_quiz', label: 'ข้อสอบรายวิชา' },
  { key: 'external', label: 'คะแนนที่ครูกรอก' },
]

const sourceRows = computed(() => {
  const bySource = data.value?.score.by_source
  if (!bySource) return []
  return SOURCE_LABELS
    .map(({ key, label }) => {
      const pair = (bySource[key] ?? [0, 0]) as MyLearningScorePair
      return { key, label, earned: pair[0], max: pair[1] }
    })
    .filter(row => Number(row.max) !== 0)
})

const bonusValue = computed(() => Number(data.value?.score.by_source.bonus ?? 0))
const bonusText = computed(() => {
  const b = bonusValue.value
  return `${b > 0 ? '+' : '−'}${formatScore(Math.abs(b))}`
})

const missingParts = computed<string[]>(() => {
  const d = data.value
  if (!d) return []
  const parts: string[] = []
  const assignmentCount = d.score.missing.assignment_ids.length
  if (assignmentCount > 0) parts.push(`งาน ${assignmentCount} ชิ้น`)
  d.score.missing.quiz_ids.forEach((id) => {
    const quiz = d.quizzes.find(q => q.id === id)
    if (quiz) parts.push(quiz.title)
  })
  return parts
})

// ---------- 2.8 details (collapsed) ----------
const detailsOpen = ref(false)
const detailsMounted = ref(false)

function setDetails(open: boolean) {
  if (open) {
    detailsMounted.value = true
    detailsOpen.value = true
    return
  }
  if (detailsOpen.value) {
    detailsOpen.value = false
    // Actions inside the details (grading, accepting results, unlocking) don't emit — reload overview.
    refresh()
  }
}

function toggleDetails() {
  setDetails(!detailsOpen.value)
}

async function openDetailsAndScroll() {
  setDetails(true)
  await nextTick()
  scrollToId('my-learning-details')
}

const shouldAutoOpenDetails = computed(() =>
  props.courseMemberOfAuth?.completion_status === 'pending_acceptance'
  || (props.isCourseAdmin && !!props.memberId),
)

watch(
  [() => props.courseId, () => props.memberId],
  () => {
    detailsOpen.value = false
    detailsMounted.value = false
    if (shouldAutoOpenDetails.value) setDetails(true)
  },
)

watch(shouldAutoOpenDetails, (open) => {
  if (open) setDetails(true)
}, { immediate: true })

function onVisibilityChange() {
  if (document.visibilityState === 'visible') refresh()
}

onMounted(() => {
  document.addEventListener('visibilitychange', onVisibilityChange)
})

onBeforeUnmount(() => {
  document.removeEventListener('visibilitychange', onVisibilityChange)
})
</script>

<template>
  <div class="space-y-3 sm:space-y-4">
    <!-- 2.0 first load: skeleton -->
    <template v-if="isInitialLoading">
      <div
        v-for="n in 3"
        :key="`skeleton-${n}`"
        class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-3 sm:p-6 animate-pulse"
      >
        <div class="h-3 w-24 rounded bg-gray-200 dark:bg-gray-700" />
        <div class="mt-3 h-4 w-3/4 rounded bg-gray-200 dark:bg-gray-700" />
        <div class="mt-2 h-3 w-1/2 rounded bg-gray-200 dark:bg-gray-700" />
        <div class="mt-4 h-11 w-full rounded-lg bg-gray-100 dark:bg-gray-700/60" />
      </div>
    </template>

    <!-- 2.0 special states -->
    <template v-else-if="!data">
      <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4 sm:p-6 text-center">
        <template v-if="errorCode === 'NOT_MEMBER' && isCourseAdmin && !memberId">
          <Icon icon="fluent:people-24-regular" class="mx-auto w-10 h-10 text-gray-400 dark:text-gray-500" />
          <p class="mt-3 text-sm sm:text-base text-gray-700 dark:text-gray-200 break-words">
            เลือกนักเรียนจากหน้าสมาชิกเพื่อดูผลการเรียน
          </p>
          <NuxtLink
            :to="`/Learn/Courses/${courseId}/members`"
            class="mt-4 inline-flex w-full sm:w-auto items-center justify-center gap-2 min-h-[44px] px-4 rounded-lg bg-primary-600 hover:bg-primary-700 text-white text-sm font-medium dark:bg-primary-500 dark:hover:bg-primary-600"
          >
            ไปหน้าสมาชิก
          </NuxtLink>
        </template>

        <template v-else-if="errorCode === 'NOT_MEMBER'">
          <Icon icon="fluent:lock-closed-24-regular" class="mx-auto w-10 h-10 text-gray-400 dark:text-gray-500" />
          <p class="mt-3 text-sm sm:text-base text-gray-700 dark:text-gray-200 break-words">
            ข้อมูลการเรียนดูได้เฉพาะสมาชิกรายวิชา
          </p>
          <NuxtLink
            :to="`/Learn/Courses/${courseId}`"
            class="mt-4 inline-flex w-full sm:w-auto items-center justify-center gap-2 min-h-[44px] px-4 rounded-lg bg-primary-600 hover:bg-primary-700 text-white text-sm font-medium dark:bg-primary-500 dark:hover:bg-primary-600"
          >
            ไปหน้ารายวิชา
          </NuxtLink>
        </template>

        <template v-else>
          <Icon icon="fluent:error-circle-24-regular" class="mx-auto w-10 h-10 text-orange-500 dark:text-orange-400" />
          <p class="mt-3 text-sm sm:text-base text-gray-700 dark:text-gray-200">โหลดข้อมูลไม่สำเร็จ</p>
          <button
            type="button"
            class="mt-4 inline-flex w-full sm:w-auto items-center justify-center gap-2 min-h-[44px] px-4 rounded-lg border border-gray-300 dark:border-gray-600 text-sm font-medium text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700"
            @click="refresh()"
          >
            <Icon icon="fluent:arrow-clockwise-24-regular" class="w-4 h-4 flex-shrink-0" />
            ลองใหม่
          </button>
        </template>
      </div>
    </template>

    <template v-else>
      <!-- background refresh failed: keep old data, offer retry -->
      <div
        v-if="errorCode"
        class="flex items-center gap-2 rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800/60 px-3 py-2 text-xs sm:text-sm text-gray-600 dark:text-gray-300"
      >
        <span class="min-w-0 flex-1 break-words">โหลดข้อมูลล่าสุดไม่สำเร็จ</span>
        <button
          type="button"
          class="flex-shrink-0 whitespace-nowrap min-h-[44px] sm:min-h-0 px-3 sm:py-1 font-medium text-primary-600 dark:text-primary-400"
          @click="refresh()"
        >
          ลองใหม่
        </button>
      </div>

      <!-- 2.1 waiting for approval -->
      <div
        v-if="data.can_answer === false"
        class="flex items-start gap-2 rounded-xl border border-sky-200 dark:border-sky-800 bg-sky-50 dark:bg-sky-900/30 px-3 py-3 sm:px-4 text-sm text-sky-800 dark:text-sky-200"
      >
        <Icon icon="fluent:info-24-regular" class="w-5 h-5 flex-shrink-0 mt-0.5" />
        <span class="min-w-0 flex-1 break-words">รอผู้สอนอนุมัติการเป็นสมาชิก · อ่านบทเรียนได้ระหว่างรอ</span>
      </div>

      <!-- 2.2 next step -->
      <section
        v-if="nextStep"
        class="bg-white dark:bg-gray-800 rounded-xl border p-3 sm:p-6"
        :class="nextStep.type === 'overdue'
          ? 'border-orange-300 dark:border-orange-700'
          : 'border-gray-200 dark:border-gray-700'"
      >
        <div class="flex items-center gap-2">
          <p class="min-w-0 flex-1 text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">
            ขั้นต่อไปของคุณ
          </p>
          <Icon
            v-if="loading"
            icon="fluent:arrow-sync-24-regular"
            class="w-4 h-4 flex-shrink-0 animate-spin text-gray-400 dark:text-gray-500"
            aria-label="กำลังอัปเดต"
          />
        </div>
        <div class="mt-2 flex items-start gap-3">
          <Icon :icon="nextStepIcon.icon" class="w-7 h-7 flex-shrink-0" :class="nextStepIcon.color" />
          <div class="min-w-0 flex-1">
            <p
              class="font-bold text-sm sm:text-base break-words"
              :class="isMutedStep
                ? 'text-gray-500 dark:text-gray-400'
                : nextStep.type === 'done'
                  ? 'text-green-700 dark:text-green-400'
                  : 'text-gray-900 dark:text-white'"
            >
              {{ nextStep.title }}
            </p>
            <p
              v-if="nextStep.detail"
              class="mt-0.5 text-xs sm:text-sm break-words"
              :class="nextStep.type === 'overdue'
                ? 'text-orange-700 dark:text-orange-300'
                : 'text-gray-500 dark:text-gray-400'"
            >
              {{ nextStep.detail }}
            </p>
          </div>
        </div>

        <NuxtLink
          v-if="nextStepButton && nextStep.url"
          :to="nextStep.url"
          class="mt-3 flex w-full min-h-[44px] items-center justify-center gap-2 rounded-lg px-4 text-sm font-semibold text-white"
          :class="nextStep.type === 'overdue'
            ? 'bg-orange-600 hover:bg-orange-700 dark:bg-orange-500 dark:hover:bg-orange-600'
            : 'bg-primary-600 hover:bg-primary-700 dark:bg-primary-500 dark:hover:bg-primary-600'"
        >
          {{ nextStepButton }}
          <Icon icon="fluent:arrow-right-24-regular" class="w-4 h-4 flex-shrink-0" />
        </NuxtLink>
        <button
          v-else-if="nextStep.type === 'exam_locked' && isOwnView"
          type="button"
          class="mt-3 flex w-full min-h-[44px] items-center justify-center gap-2 rounded-lg px-4 text-sm font-semibold text-white bg-primary-600 hover:bg-primary-700 dark:bg-primary-500 dark:hover:bg-primary-600"
          @click="openDetailsAndScroll"
        >
          ดูวิธีปลดล็อกสิทธิ์สอบ
        </button>

        <div
          v-if="data.backlog_count >= 2"
          class="mt-3 flex items-center gap-2 rounded-lg bg-orange-50 dark:bg-orange-900/20 px-3 text-xs sm:text-sm text-orange-800 dark:text-orange-200"
        >
          <span class="min-w-0 flex-1 break-words py-2">เลยกำหนดส่งแล้ว {{ data.backlog_count }} ชิ้น</span>
          <button
            v-if="backlogAnchor"
            type="button"
            class="flex-shrink-0 whitespace-nowrap min-h-[44px] px-2 font-medium underline underline-offset-2 text-orange-700 dark:text-orange-300"
            @click="scrollToId(backlogAnchor)"
          >
            ดูรายการ
          </button>
        </div>
      </section>

      <!-- 2.3 summary -->
      <section class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-3 sm:p-6">
        <div class="flex flex-col gap-4 sm:flex-row sm:gap-6">
          <div class="min-w-0 flex-1">
            <p
              v-if="data.progress.total > 0"
              class="text-sm sm:text-base text-gray-700 dark:text-gray-200 break-words"
            >
              เรียนไปแล้ว
              <span class="font-bold text-gray-900 dark:text-white">{{ data.progress.done }}</span>
              จาก
              <span class="font-bold text-gray-900 dark:text-white">{{ data.progress.total }}</span>
              ขั้น
            </p>
            <p v-else class="text-sm sm:text-base text-gray-500 dark:text-gray-400">ยังไม่มีเนื้อหาให้เรียน</p>
            <div class="mt-2 h-2 rounded-full bg-gray-200 dark:bg-gray-700 overflow-hidden">
              <div
                class="h-2 rounded-full bg-primary-600 dark:bg-primary-400 transition-all"
                :style="{ width: `${progressPercent}%` }"
              />
            </div>
          </div>
          <div class="min-w-0 flex-1">
            <p class="text-sm sm:text-base text-gray-700 dark:text-gray-200 break-words">
              คะแนนสะสม
              <span class="font-bold text-gray-900 dark:text-white">
                {{ formatScore(data.score.earned) }} / {{ formatScore(data.score.max) }}
              </span>
              <span class="ml-1 text-gray-500 dark:text-gray-400">({{ formatScore(data.score.percentage) }}%)</span>
            </p>
            <span
              v-if="data.score.grade_name"
              class="mt-2 inline-flex items-center rounded-full bg-primary-50 dark:bg-primary-900/30 px-2.5 py-0.5 text-xs font-medium text-primary-700 dark:text-primary-300"
            >
              {{ data.score.grade_name }}
            </span>
          </div>
        </div>
      </section>

      <!-- 2.4 lessons -->
      <section
        id="my-learning-lessons"
        class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden scroll-mt-20"
      >
        <h3 class="px-3 py-3 sm:px-6 text-sm sm:text-base font-semibold text-gray-900 dark:text-white border-b border-gray-200 dark:border-gray-700">
          บทเรียน
        </h3>
        <p v-if="data.lessons.length === 0" class="px-3 py-4 sm:px-6 text-sm text-gray-500 dark:text-gray-400">
          ยังไม่มีบทเรียน
        </p>
        <ul v-else class="divide-y divide-gray-100 dark:divide-gray-700">
          <li v-for="lesson in data.lessons" :key="lesson.id">
            <NuxtLink
              :to="lesson.url"
              class="flex flex-col gap-1.5 min-h-[44px] px-3 py-3 sm:px-6 hover:bg-gray-50 dark:hover:bg-gray-700/50 transition-colors"
            >
              <div class="flex items-start gap-2">
                <span class="flex-shrink-0 whitespace-nowrap text-xs sm:text-sm font-medium text-gray-500 dark:text-gray-400 mt-px">
                  บทที่ {{ lesson.order }}
                </span>
                <span class="min-w-0 flex-1 break-words text-sm sm:text-base font-medium text-gray-900 dark:text-white">
                  {{ lesson.title }}
                </span>
                <MyLearningStatusBadge
                  class="flex-shrink-0"
                  :kind="lessonStatus(lesson)"
                  :sr-label="LESSON_STATUS_LABEL[lessonStatus(lesson)]"
                  icon-class="w-5 h-5"
                />
              </div>
              <div class="flex flex-wrap gap-x-3 gap-y-1 text-xs">
                <MyLearningStatusBadge v-bind="lessonReadBadge(lesson)" />
                <MyLearningStatusBadge v-if="lesson.quiz.total > 0" v-bind="lessonQuizBadge(lesson)" />
                <MyLearningStatusBadge
                  v-for="item in lesson.assignments"
                  :key="`la-${item.id}`"
                  v-bind="lessonAssignmentBadge(item)"
                />
              </div>
            </NuxtLink>
          </li>
        </ul>
      </section>

      <!-- 2.5 course quizzes -->
      <section
        v-if="data.quizzes.length > 0"
        id="my-learning-quizzes"
        class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden scroll-mt-20"
      >
        <h3 class="px-3 py-3 sm:px-6 text-sm sm:text-base font-semibold text-gray-900 dark:text-white border-b border-gray-200 dark:border-gray-700">
          ข้อสอบรายวิชา
        </h3>

        <div
          v-if="showIneligible"
          class="mx-3 mt-3 sm:mx-6 flex flex-col gap-2 rounded-lg border border-orange-200 dark:border-orange-800 bg-orange-50 dark:bg-orange-900/20 p-3 sm:flex-row sm:items-center"
        >
          <span class="min-w-0 flex-1 break-words text-sm text-orange-800 dark:text-orange-200">
            ยังไม่มีสิทธิ์สอบ · ขาดเรียน {{ formatScore(data.exam_eligibility.absence_percent) }}%
          </span>
          <button
            v-if="isOwnView"
            type="button"
            class="flex-shrink-0 whitespace-nowrap min-h-[44px] sm:min-h-[36px] px-3 rounded-lg bg-orange-600 hover:bg-orange-700 dark:bg-orange-500 dark:hover:bg-orange-600 text-white text-sm font-medium"
            @click="openDetailsAndScroll"
          >
            ดูวิธีปลดล็อก
          </button>
        </div>
        <div
          v-else-if="showAtRisk"
          class="mx-3 mt-3 sm:mx-6 rounded-lg border border-yellow-200 dark:border-yellow-800 bg-yellow-50 dark:bg-yellow-900/20 p-3 text-sm text-yellow-800 dark:text-yellow-200 break-words"
        >
          ใกล้หมดสิทธิ์สอบ · ขาดเรียน {{ formatScore(data.exam_eligibility.absence_percent) }}%
        </div>

        <ul class="divide-y divide-gray-100 dark:divide-gray-700" :class="{ 'mt-3': showIneligible || showAtRisk }">
          <li v-for="quiz in data.quizzes" :key="quiz.id">
            <NuxtLink
              :to="quiz.url"
              class="flex flex-col gap-1 min-h-[44px] px-3 py-3 sm:px-6 sm:flex-row sm:items-start sm:gap-3 hover:bg-gray-50 dark:hover:bg-gray-700/50 transition-colors"
            >
              <span class="min-w-0 flex-1 break-words text-sm sm:text-base font-medium text-gray-900 dark:text-white">
                {{ quiz.title }}
              </span>
              <span class="flex flex-col gap-0.5 text-xs sm:flex-shrink-0 sm:max-w-[55%] sm:items-end sm:text-right">
                <MyLearningStatusBadge v-bind="quizBadge(quiz)" />
                <span v-if="quiz.suggested_minutes" class="text-gray-400 dark:text-gray-500">
                  แนะนำ {{ quiz.suggested_minutes }} นาที
                </span>
              </span>
            </NuxtLink>
          </li>
        </ul>
      </section>

      <!-- 2.5 course assignments -->
      <section
        v-if="data.assignments.length > 0"
        id="my-learning-assignments"
        class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden scroll-mt-20"
      >
        <h3 class="px-3 py-3 sm:px-6 text-sm sm:text-base font-semibold text-gray-900 dark:text-white border-b border-gray-200 dark:border-gray-700">
          งาน
        </h3>
        <ul class="divide-y divide-gray-100 dark:divide-gray-700">
          <li v-for="item in data.assignments" :key="item.id">
            <NuxtLink
              :to="item.url"
              class="flex flex-col gap-1 min-h-[44px] px-3 py-3 sm:px-6 sm:flex-row sm:items-start sm:gap-3 hover:bg-gray-50 dark:hover:bg-gray-700/50 transition-colors"
            >
              <span class="min-w-0 flex-1 break-words text-sm sm:text-base font-medium text-gray-900 dark:text-white">
                {{ item.title }}
              </span>
              <span class="flex text-xs sm:flex-shrink-0 sm:max-w-[55%] sm:justify-end sm:text-right">
                <MyLearningStatusBadge v-bind="assignmentBadge(item, false)" />
              </span>
            </NuxtLink>
          </li>
        </ul>
      </section>

      <!-- 2.6 score by source -->
      <section class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-3 sm:p-6">
        <h3 class="text-sm sm:text-base font-semibold text-gray-900 dark:text-white">
          คะแนนของฉัน แยกตามที่มา
        </h3>
        <dl class="mt-3 space-y-2 text-sm">
          <div v-for="row in sourceRows" :key="row.key" class="flex items-baseline gap-2">
            <dt class="min-w-0 flex-1 break-words text-gray-600 dark:text-gray-300">{{ row.label }}</dt>
            <dd class="flex-shrink-0 whitespace-nowrap font-medium text-gray-900 dark:text-white">
              {{ formatScore(row.earned) }} / {{ formatScore(row.max) }}
            </dd>
          </div>
          <div v-if="bonusValue !== 0" class="flex items-baseline gap-2">
            <dt class="min-w-0 flex-1 break-words text-gray-600 dark:text-gray-300">โบนัส</dt>
            <dd class="flex-shrink-0 whitespace-nowrap font-medium text-gray-900 dark:text-white">{{ bonusText }}</dd>
          </div>
          <div class="flex items-baseline gap-2 border-t border-gray-200 dark:border-gray-700 pt-2">
            <dt class="min-w-0 flex-1 font-semibold text-gray-900 dark:text-white">รวม</dt>
            <dd class="flex-shrink-0 whitespace-nowrap font-bold text-gray-900 dark:text-white">
              {{ formatScore(data.score.earned) }} / {{ formatScore(data.score.max) }}
            </dd>
          </div>
        </dl>
        <p v-if="missingParts.length > 0" class="mt-3 text-sm text-gray-700 dark:text-gray-200 break-words">
          <span class="font-medium">ยังขาด:</span>
          {{ missingParts.join(' · ') }}
        </p>
        <p class="mt-3 text-xs text-gray-400 dark:text-gray-500">คะแนนชุดเดียวกับที่ผู้สอนใช้คิดเกรด</p>
      </section>

      <!-- 2.8 more details (collapsed) -->
      <section
        id="my-learning-details"
        class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden scroll-mt-20"
      >
        <button
          type="button"
          class="flex w-full min-h-[44px] items-center gap-2 px-3 py-3 sm:px-6 text-left hover:bg-gray-50 dark:hover:bg-gray-700/50"
          :aria-expanded="detailsOpen"
          aria-controls="my-learning-details-body"
          @click="toggleDetails"
        >
          <span class="min-w-0 flex-1 break-words text-sm sm:text-base font-semibold text-gray-900 dark:text-white">
            รายละเอียดเพิ่มเติม · ข้อมูลของฉันในรายวิชา
          </span>
          <Icon
            icon="fluent:chevron-down-24-regular"
            class="w-5 h-5 flex-shrink-0 text-gray-500 dark:text-gray-400 transition-transform"
            :class="{ 'rotate-180': detailsOpen }"
          />
        </button>
        <div
          v-if="detailsMounted && courseId && data.member_id"
          v-show="detailsOpen"
          id="my-learning-details-body"
          class="border-t border-gray-200 dark:border-gray-700 overflow-x-auto p-0 sm:p-3"
        >
          <MyProgressDetails
            :key="`${courseId}:${data.member_id}`"
            :courseId="courseId"
            :memberId="data.member_id"
          />
        </div>
      </section>
    </template>
  </div>
</template>
