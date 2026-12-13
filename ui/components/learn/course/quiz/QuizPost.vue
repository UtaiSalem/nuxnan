<template>
  <!-- Teacher / Admin View -->
  <article
    v-if="isAdmin"
    class="group relative bg-white dark:bg-gray-800 rounded-3xl shadow-xl hover:shadow-2xl hover:shadow-indigo-500/20 transition-all duration-300 overflow-hidden mb-8 border border-gray-100 dark:border-gray-700 isolate"
  >
    <!-- Background Decoration (Glassmorphism blobs) -->
    <div class="absolute -top-24 -right-24 w-64 h-64 bg-purple-500/10 rounded-full blur-3xl group-hover:bg-purple-500/20 transition-all duration-500"></div>
    <div class="absolute -bottom-24 -left-24 w-64 h-64 bg-blue-500/10 rounded-full blur-3xl group-hover:bg-blue-500/20 transition-all duration-500"></div>

    <!-- Header Section -->
    <div class="relative h-48 overflow-hidden">
      <!-- Gradient Background -->
      <div class="absolute inset-0 bg-gradient-to-br from-indigo-600 via-purple-600 to-blue-600 transition-transform duration-700 group-hover:scale-105"></div>
      
      <!-- Pattern Overlay -->
      <div class="absolute inset-0 opacity-10 bg-[url('https://www.transparenttextures.com/patterns/cubes.png')]"></div>
      
      <!-- Content Overlay -->
      <div class="absolute inset-0 flex items-center justify-center">
        <div class="relative z-10 p-6 text-center transform transition-transform duration-500 group-hover:-translate-y-2">
            <div class="w-16 h-16 mx-auto bg-white/20 backdrop-blur-md rounded-2xl flex items-center justify-center mb-3 shadow-inner ring-1 ring-white/30">
                <Icon icon="healthicons:i-exam-qualification-outline" class="w-9 h-9 text-white drop-shadow-md" />
            </div>
            <h3 class="text-white font-bold text-lg opacity-90 tracking-wide uppercase">ข้อสอบ</h3>
        </div>
      </div>

      <!-- Badges row: one flex row so a long status badge can never cover the left chips -->
      <div class="absolute top-4 inset-x-4 z-20 flex items-start justify-between gap-2">
      <!-- Badges Group -->
      <div class="flex min-w-0 flex-wrap gap-2">
        <span
          class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-bold bg-black/30 backdrop-blur-md text-white ring-1 ring-white/20 shadow-sm"
        >
          <Icon icon="fluent:number-symbol-24-filled" class="w-3.5 h-3.5" />
          ชุดที่ {{ quizIndex }}
        </span>
        <span
          v-if="timeLimit"
          class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-bold bg-blue-500/20 backdrop-blur-md text-blue-50 ring-1 ring-blue-400/30 shadow-sm"
        >
          <Icon icon="fluent:timer-24-filled" class="w-3.5 h-3.5" />
          แนะนำ {{ timeLimit }} นาที
        </span>
      </div>

      <!-- Status Badge (Top Right) -->
      <div class="flex-shrink-0">
        <span
          :class="status.color"
          class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-bold shadow-lg backdrop-blur-md ring-1 ring-white/20 whitespace-nowrap"
        >
          <Icon :icon="status.icon" class="w-3.5 h-3.5" />
          {{ status.text }}
        </span>
      </div>
      </div>
    
      <!-- Admin Actions (Floating) -->
      <div
        class="absolute bottom-4 right-4 z-20 flex gap-2 opacity-0 group-hover:opacity-100 transition-opacity duration-300 translate-y-2 group-hover:translate-y-0"
      >
        <button
          type="button"
          @click.stop="handleDuplicate"
          class="min-h-[44px] sm:min-h-0 min-w-[44px] sm:min-w-0 inline-flex items-center justify-center p-2.5 bg-white text-gray-700 rounded-xl hover:bg-purple-50 hover:text-purple-600 transition-colors shadow-lg"
          title="คัดลอก"
        >
          <Icon icon="fluent:copy-24-filled" class="w-5 h-5" />
        </button>
        <button
          type="button"
          @click.stop="handleEdit"
          class="min-h-[44px] sm:min-h-0 min-w-[44px] sm:min-w-0 inline-flex items-center justify-center p-2.5 bg-white text-gray-700 rounded-xl hover:bg-gray-50 hover:text-blue-600 transition-colors shadow-lg"
          title="แก้ไข"
        >
          <Icon icon="fluent:edit-24-filled" class="w-5 h-5" />
        </button>
        <button
          type="button"
          @click.stop="handleDelete"
          class="min-h-[44px] sm:min-h-0 min-w-[44px] sm:min-w-0 inline-flex items-center justify-center p-2.5 bg-white text-gray-700 rounded-xl hover:bg-red-50 hover:text-red-600 transition-colors shadow-lg"
          title="ลบ"
        >
          <Icon icon="fluent:delete-24-filled" class="w-5 h-5" />
        </button>
      </div>
    </div>

    <!-- Body Content -->
    <div class="p-6 md:p-8 relative z-10">
      <div class="flex justify-between items-start mb-6">
          <div class="flex-1 pr-4">
              <h2 class="text-2xl md:text-3xl font-extrabold text-gray-800 dark:text-white leading-tight mb-2 group-hover:text-indigo-600 dark:group-hover:text-indigo-400 transition-colors">
                {{ quiz.title || quiz.name }}
              </h2>
              <p v-if="quiz.description" class="text-gray-500 dark:text-gray-400 text-sm line-clamp-2 leading-relaxed">
                  {{ quiz.description }}
              </p>
          </div>
          <!-- Score Bubble -->
          <div class="flex flex-col items-center justify-center w-16 h-16 rounded-2xl bg-amber-50 dark:bg-amber-900/10 border border-amber-100 dark:border-amber-700/30 text-amber-600 dark:text-amber-500 shadow-sm flex-shrink-0">
             <span class="text-xl font-black">{{ totalScore }}</span>
             <span class="text-[10px] font-bold uppercase tracking-wide">คะแนน</span>
          </div>
      </div>

      <!-- Stats Grid -->
      <div class="grid grid-cols-2 gap-4 mb-6">
          <div class="flex items-center gap-3 p-3 rounded-xl bg-gray-50 dark:bg-gray-700/30 border border-gray-100 dark:border-gray-700">
             <div class="w-10 h-10 rounded-lg bg-white dark:bg-gray-800 flex items-center justify-center text-indigo-500 shadow-sm">
                <Icon icon="fluent:document-text-24-filled" class="w-5 h-5" />
             </div>
             <div>
                <p class="text-xs text-gray-400 font-medium uppercase">จำนวนข้อ</p>
                <p class="font-bold text-gray-700 dark:text-gray-200">{{ questionsCount }} ข้อ</p>
             </div>
          </div>
          <div class="flex items-center gap-3 p-3 rounded-xl bg-gray-50 dark:bg-gray-700/30 border border-gray-100 dark:border-gray-700">
             <div class="w-10 h-10 rounded-lg bg-white dark:bg-gray-800 flex items-center justify-center text-emerald-500 shadow-sm">
                <Icon icon="fluent:target-arrow-24-filled" class="w-5 h-5" />
             </div>
             <div>
                <p class="text-xs text-gray-400 font-medium uppercase">เกณฑ์ผ่าน</p>
                <p class="font-bold text-gray-700 dark:text-gray-200">{{ passingScore }}%</p>
             </div>
          </div>
      </div>

      <!-- Dates (Conditional) -->
      <div v-if="quiz.start_date || quiz.end_date" class="flex flex-wrap gap-y-2 gap-x-6 text-sm text-gray-500 dark:text-gray-400 mb-6 px-1">
          <div v-if="quiz.start_date" class="flex items-center gap-1.5">
             <Icon icon="fluent:calendar-ltr-24-regular" class="w-4 h-4 text-gray-400" />
             <span>เปิดให้ทำ: {{ formatDate(quiz.start_date) }}</span>
          </div>
          <div v-if="quiz.end_date" class="flex items-center gap-1.5">
             <Icon icon="fluent:calendar-end-24-regular" class="w-4 h-4 text-gray-400" />
             <span>กำหนดส่ง: {{ formatDate(quiz.end_date) }}</span>
          </div>
      </div>

      <!-- Divider -->
      <div class="h-px w-full bg-gradient-to-r from-transparent via-gray-200 dark:via-gray-700 to-transparent mb-6"></div>

      <!-- Action Buttons -->
      <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
          <button
             type="button"
             @click="handleView"
             class="min-h-[44px] sm:flex-1 py-3 px-4 rounded-xl font-bold text-gray-600 dark:text-gray-300 bg-gray-100 dark:bg-gray-800 hover:bg-gray-200 dark:hover:bg-gray-700 transition-colors flex items-center justify-center gap-2"
          >
              <Icon icon="fluent:eye-24-filled" class="w-5 h-5 flex-shrink-0" />
              รายละเอียด
          </button>

          <button
              v-if="questionsCount > 0"
              type="button"
              @click="handleStart"
              class="min-h-[44px] sm:flex-[2] py-3 px-6 rounded-xl font-bold text-white shadow-lg hover:shadow-indigo-500/30 transform hover:-translate-y-0.5 transition-all flex items-center justify-center gap-2 relative overflow-hidden group/btn bg-gray-900 dark:bg-gray-700"
          >
              <div class="absolute inset-0 bg-white/20 translate-y-full group-hover/btn:translate-y-0 transition-transform duration-300"></div>
              <Icon :icon="startIcon" class="w-6 h-6 flex-shrink-0" />
              <span>{{ startLabel }}</span>
          </button>
      </div>

    </div>
  </article>

  <!-- Student View -->
  <article
    v-else
    class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 p-3 sm:p-5 mb-4 sm:mb-6 space-y-2.5 sm:space-y-3"
  >
    <!-- 1. Header Row: Title + Status Badge -->
    <div class="flex items-start justify-between gap-2">
      <button
        type="button"
        @click="handleView"
        class="min-w-0 flex-1 min-h-[44px] flex items-start py-1.5 text-left group rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
      >
        <h2 class="text-base sm:text-lg font-bold text-gray-900 dark:text-white group-hover:text-indigo-600 dark:group-hover:text-indigo-400 transition-colors line-clamp-2 min-w-0 flex-1 break-words">
          {{ quiz.title || quiz.name }}
        </h2>
      </button>

      <div class="flex-shrink-0 whitespace-nowrap pt-2">
        <MyLearningStatusBadge
          v-if="headerBadge"
          :kind="headerBadge.kind"
          :text="headerBadge.text"
          class="text-xs sm:text-sm font-semibold"
        />
        <span
          v-else
          :class="studentState.color"
          class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-semibold whitespace-nowrap"
        >
          <Icon :icon="studentState.icon" class="w-3.5 h-3.5 flex-shrink-0" aria-hidden="true" />
          <span>{{ studentState.short || studentState.text }}</span>
        </span>
      </div>
    </div>

    <!-- 2. Metadata Row -->
    <div class="text-xs sm:text-sm text-gray-500 dark:text-gray-400 flex flex-wrap gap-x-2 gap-y-0.5">
      <span class="min-w-0 break-words">{{ metaLine }}</span>
    </div>

    <!-- 3. Date Row -->
    <div
      v-if="dateLine"
      class="flex items-start gap-1.5 text-xs sm:text-sm"
      :class="dateLine.isOverdue ? 'font-medium text-orange-600 dark:text-orange-400' : 'text-gray-500 dark:text-gray-400'"
    >
      <Icon :icon="dateLine.icon" class="w-4 h-4 flex-shrink-0 mt-0.5" aria-hidden="true" />
      <span class="min-w-0 flex-1 break-words">{{ dateLine.text }}</span>
    </div>

    <!-- 4. Result / In-progress Row -->
    <div
      v-if="isSubmittedEffective || isInProgressEffective"
      class="flex flex-wrap items-center gap-x-2 gap-y-1 rounded-xl px-3 py-2 text-xs sm:text-sm"
      :class="isInProgressEffective
        ? 'bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800/60 text-amber-900 dark:text-amber-200'
        : 'bg-gray-50 dark:bg-gray-700/40 border border-gray-200/80 dark:border-gray-700 text-gray-700 dark:text-gray-200'"
    >
      <template v-if="learning && learningBadge">
        <MyLearningStatusBadge v-bind="learningBadge" class="font-semibold" />
      </template>
      <template v-else-if="isSubmittedEffective">
        <span class="min-w-0 break-words font-semibold">
          {{ formatScore(attemptScore) }}/{{ formatScore(totalScore) }} คะแนน ·
          <span :class="isPassed ? 'text-green-600 dark:text-green-400' : 'text-gray-600 dark:text-gray-400'">
            {{ isPassed ? 'ผ่าน' : 'ไม่ผ่าน' }}
          </span>
        </span>
      </template>
      <template v-else>
        <span class="inline-flex items-start gap-1 min-w-0 text-amber-700 dark:text-amber-300 font-semibold">
          <Icon icon="fluent:clock-24-regular" class="w-4 h-4 flex-shrink-0 mt-px" aria-hidden="true" />
          <span class="min-w-0 break-words">
            ทำค้าง · บันทึกแล้ว {{ attemptedQuestionsCount }}/{{ questionsCount }} ข้อ
          </span>
        </span>
      </template>

      <span
        v-if="isInProgressEffective"
        class="min-w-0 break-words text-amber-800/90 dark:text-amber-300/90"
      >
        · กำลังทำ/แก้คำตอบ ยังไม่ได้ส่ง
      </span>
    </div>

    <!-- 5. Single Status-Driven CTA -->
    <div class="pt-0.5">
      <div
        v-if="studentCta.kind === 'disabled'"
        aria-disabled="true"
        class="w-full min-h-[44px] rounded-xl px-4 py-2.5 text-sm sm:text-base font-semibold bg-gray-100 dark:bg-gray-700/60 text-gray-500 dark:text-gray-400 flex items-center justify-center gap-2 cursor-not-allowed select-none"
      >
        <Icon
          v-if="studentCta.icon"
          :icon="studentCta.icon"
          class="w-5 h-5 flex-shrink-0"
          :class="studentCta.spin ? 'animate-spin' : ''"
          aria-hidden="true"
        />
        <span class="min-w-0 break-words text-center">{{ studentCta.label }}</span>
      </div>

      <button
        v-else
        type="button"
        @click="handleStudentCta"
        class="w-full min-h-[44px] rounded-xl px-4 py-2.5 text-sm sm:text-base font-semibold flex items-center justify-center gap-2 transition-colors"
        :class="studentCtaButtonClass"
      >
        <Icon :icon="studentCta.icon" class="w-5 h-5 flex-shrink-0" aria-hidden="true" />
        <span class="min-w-0 break-words text-center">{{ studentCta.label }}</span>
      </button>
    </div>
  </article>
</template>

<script setup lang="ts">
import { isLateFeeDue } from '~/composables/useQuizLateFee'
import { Icon } from '@iconify/vue'
import { computed } from 'vue'
import MyLearningStatusBadge from '~/components/learn/course/progress/MyLearningStatusBadge.vue'
import {
  quizBadge,
  dueText,
  overdueText,
  formatThaiDateTime,
  formatScore,
  type MyLearning,
  type MyLearningQuiz,
  type MyLearningStatusKind,
} from '~/composables/useMyLearning'

interface Props {
  quiz: any
  isAdmin?: boolean
  courseId: string | number
  quizIndex?: number
  learning?: MyLearningQuiz | null
  eligibility?: MyLearning['exam_eligibility'] | null
  memberStatus?: 'none' | 'pending' | 'approved'
  learningLoading?: boolean
}

const props = withDefaults(defineProps<Props>(), {
  isAdmin: false,
  quizIndex: 1,
  learning: null,
  eligibility: null,
  memberStatus: 'approved',
  learningLoading: false,
})

const emit = defineEmits<{
  edit: [quiz: any]
  delete: [quiz: any]
  start: [quiz: any]
  view: [quiz: any]
  duplicate: [quiz: any]
}>()

// Computed Status (Admin only)
const status = computed(() => {
  const isActive = props.quiz.is_active || props.quiz.status === 1
  return isActive
    ? {
        text: 'เผยแพร่แล้ว',
        color: 'bg-emerald-500/90 text-white shadow-emerald-500/30',
        icon: 'fluent:checkmark-circle-24-filled',
      }
    : {
        text: 'ฉบับร่าง',
        color: 'bg-gray-500/90 text-white',
        icon: 'fluent:draft-24-regular',
      }
})

const questionsCount = computed(() => props.quiz.questions_count || props.quiz.questions?.length || 0)
const totalScore = computed(() => props.quiz.total_score || 0)
const timeLimit = computed(() => props.quiz.time_limit || 0)
const passingScore = computed(() => props.quiz.passing_score || 50)

// Legacy / fallback card-derived states (used only when props.learning is absent, or by admin view)
const hasAttempted = computed(() => {
  return props.quiz.current_result && props.quiz.current_result.completed_at
})

const now = () => new Date()

// D4.1 — ใช้ค่าจาก backend (P0-i) ก่อน ถ้าไม่มีค่อยคิดจาก start_date
const notOpen = computed(() => {
  if (props.quiz.is_open !== undefined && props.quiz.is_open !== null) return props.quiz.is_open === false
  return !!props.quiz.start_date && new Date(props.quiz.start_date) > now()
})
const inProgress = computed(() => !!props.quiz.current_result && !props.quiz.current_result.completed_at)
// D4 — เลยกำหนดส่งแล้วยังทำได้ ใช้แค่บอกสถานะ
const isOverdue = computed(() => !!props.quiz.end_date && new Date(props.quiz.end_date) < now())

// ป้ายสถานะ fallback ของนักเรียนเมื่อไม่มีข้อมูล my-learning
const studentState = computed(() => {
  if (notOpen.value) return { text: 'ยังไม่ถึงวันเปิด', color: 'bg-gray-600/90 text-white', icon: 'fluent:lock-closed-24-filled' }
  if (inProgress.value) return { text: 'ทำค้าง', color: 'bg-amber-500/90 text-white', icon: 'fluent:hourglass-half-24-filled' }
  if (hasAttempted.value) return { text: 'ส่งแล้ว', color: 'bg-emerald-500/90 text-white', icon: 'fluent:checkmark-circle-24-filled' }
  if (isOverdue.value) return { text: overdueText(props.quiz.end_date), short: 'เลยกำหนดส่ง', color: 'bg-orange-500/90 text-white', icon: 'fluent:clock-alarm-24-filled' }
  return { text: 'ทำได้', color: 'bg-indigo-500/90 text-white', icon: 'fluent:play-circle-24-filled' }
})

// Single-source-of-truth student states: prefer my-learning when present, never OR the two sources
const isNotOpenEffective = computed(() =>
  props.learning ? props.learning.lock_reason === 'not_open_yet' : notOpen.value
)
const isInProgressEffective = computed(() =>
  props.learning ? props.learning.state === 'in_progress' : inProgress.value
)
const isSubmittedEffective = computed(() =>
  props.learning ? props.learning.state === 'submitted' : !!hasAttempted.value
)
const isOverdueEffective = computed(() =>
  props.learning ? props.learning.overdue : isOverdue.value
)
const effectiveOpensAt = computed<string | null>(() => props.learning?.opens_at ?? props.quiz.start_date ?? null)
const effectiveDueAt = computed<string | null>(() => props.learning?.due_at ?? props.quiz.end_date ?? null)

const SHORT_STATUS_LABELS: Record<MyLearningStatusKind, string> = {
  done: 'ส่งแล้ว',
  pending: 'ทำค้าง',
  locked: 'ยังทำไม่ได้',
  overdue: 'เลยกำหนด',
  actionable: 'ทำได้',
}

const learningBadge = computed(() => (props.learning ? quizBadge(props.learning) : null))

const headerBadge = computed(() => {
  if (!learningBadge.value) return null
  return {
    kind: learningBadge.value.kind,
    text: SHORT_STATUS_LABELS[learningBadge.value.kind],
  }
})

const metaLine = computed(() => {
  const parts = [
    `ชุดที่ ${props.quizIndex}`,
    `${questionsCount.value} ข้อ`,
    `${formatScore(totalScore.value)} คะแนน`,
  ]
  if (timeLimit.value > 0) {
    parts.push(`แนะนำ ${timeLimit.value} นาที`)
  }
  parts.push(`ผ่าน ${passingScore.value}%`)
  return parts.join(' · ')
})

const dateLine = computed(() => {
  if (isNotOpenEffective.value) {
    return {
      text: effectiveOpensAt.value ? `เปิดให้ทำ ${formatThaiDateTime(effectiveOpensAt.value)}` : 'ยังไม่เปิดให้ทำ',
      isOverdue: false,
      icon: 'fluent:calendar-ltr-24-regular',
    }
  }
  if (isSubmittedEffective.value) return null
  if (!effectiveDueAt.value) return null
  if (isOverdueEffective.value) {
    return {
      text: overdueText(effectiveDueAt.value),
      isOverdue: true,
      icon: 'fluent:clock-alarm-24-regular',
    }
  }
  return {
    text: dueText(effectiveDueAt.value),
    isOverdue: false,
    icon: 'fluent:calendar-ltr-24-regular',
  }
})

const ineligibleReason = computed(() => {
  if (props.eligibility?.status !== 'ineligible') return ''
  const pct = props.eligibility.absence_percent
  if (pct === null || pct === undefined || pct === '' || !Number.isFinite(Number(pct))) return ''
  return ` (ขาดเรียน ${formatScore(pct)}%)`
})

type StudentCta =
  | {
      kind: 'disabled'
      label: string
      icon?: string
      spin?: boolean
    }
  | {
      kind: 'button'
      label: string
      icon: string
      variant: 'primary' | 'outline' | 'muted'
      action: 'start' | 'view'
    }

const studentCta = computed<StudentCta>(() => {
  if (props.memberStatus === 'none') {
    return {
      kind: 'disabled',
      label: 'สมัครเข้ารายวิชาก่อนจึงจะทำได้',
      icon: 'fluent:lock-closed-24-regular',
    }
  }
  if (props.memberStatus === 'pending' || props.learning?.lock_reason === 'not_approved') {
    return {
      kind: 'disabled',
      label: 'รออนุมัติเข้ารายวิชา',
      icon: 'fluent:clock-24-regular',
    }
  }
  if (isNotOpenEffective.value) {
    return {
      kind: 'disabled',
      label: effectiveOpensAt.value ? `เปิดให้ทำ ${formatThaiDateTime(effectiveOpensAt.value)}` : 'ยังไม่เปิดให้ทำ',
      icon: 'fluent:lock-closed-24-filled',
    }
  }
  const isNotEligible = props.learning
    ? props.learning.lock_reason === 'not_eligible'
    : (props.eligibility?.can_take_exam === false && props.eligibility.status !== 'unlocked')
  if (isNotEligible) {
    return {
      kind: 'button',
      label: `ยังไม่มีสิทธิ์สอบ${ineligibleReason.value} · ดูวิธีปลด`,
      icon: 'fluent:lock-closed-24-regular',
      variant: 'muted',
      action: 'view',
    }
  }
  if (props.learningLoading && !props.learning) {
    return {
      kind: 'disabled',
      label: 'กำลังโหลด…',
      icon: 'eos-icons:loading',
      spin: true,
    }
  }
  if (isInProgressEffective.value) {
    return {
      kind: 'button',
      label: 'ทำต่อ',
      icon: 'fluent:play-24-filled',
      variant: 'primary',
      action: 'start',
    }
  }
  if (isSubmittedEffective.value) {
    return {
      kind: 'button',
      label: 'ดูผล',
      icon: 'fluent:document-checkmark-24-regular',
      variant: 'outline',
      action: 'view',
    }
  }
  return {
    kind: 'button',
    label: isLateFeeDue(props.learning?.late_fee)
      ? `เริ่มทำ · ค่าทำหลังกำหนด ${props.learning!.late_fee.amount} แต้ม`
      : 'เริ่มทำ',
    icon: 'fluent:play-circle-24-filled',
    variant: 'primary',
    action: 'start',
  }
})

const studentCtaButtonClass = computed(() => {
  if (studentCta.value.kind !== 'button') return ''
  if (studentCta.value.variant === 'outline') {
    return 'bg-white hover:bg-indigo-50 text-indigo-600 border border-indigo-600 dark:bg-gray-800 dark:hover:bg-indigo-900/30 dark:text-indigo-400 dark:border-indigo-400'
  }
  if (studentCta.value.variant === 'muted') {
    return 'bg-gray-100 hover:bg-gray-200 text-gray-700 border border-gray-300 dark:bg-gray-700 dark:hover:bg-gray-600 dark:text-gray-200 dark:border-gray-600'
  }
  return 'bg-indigo-600 hover:bg-indigo-700 text-white dark:bg-indigo-500 dark:hover:bg-indigo-600'
})

const handleStudentCta = () => {
  if (studentCta.value.kind !== 'button') return
  if (studentCta.value.action === 'view') {
    handleView()
  } else {
    handleStart()
  }
}

const startLabel = computed(() => {
  if (props.isAdmin) return 'ลองทำ (Admin)'
  if (inProgress.value) return 'ทำต่อ'
  if (hasAttempted.value) return 'สอบแก้'
  return 'เริ่มทำ'
})
const startIcon = computed(() => {
  if (inProgress.value) return 'fluent:play-24-filled'
  if (hasAttempted.value) return 'fluent:arrow-rotate-clockwise-24-filled'
  return 'fluent:play-circle-24-filled'
})

// Format date (Admin view)
const formatDate = (date: string) => {
  if (!date) return '-'
  return new Date(date).toLocaleDateString('th-TH', {
    day: 'numeric',
    month: 'short',
    year: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
  })
}

const attemptScore = computed(() => {
  if (!hasAttempted.value) return null
  return props.quiz.current_result?.score || 0
})

const attemptedQuestionsCount = computed(() => props.quiz.current_result?.attempted_questions || 0)

const isPassed = computed(() => {
  return props.quiz.current_result?.status === 'Pass' || props.quiz.current_result?.status === 'passed' || props.quiz.current_result?.status === 3
})

// Methods
const handleEdit = () => emit('edit', props.quiz)
const handleDelete = () => emit('delete', props.quiz)
const handleStart = () => emit('start', props.quiz)
const handleView = () => emit('view', props.quiz)
const handleDuplicate = () => emit('duplicate', props.quiz)
</script>
