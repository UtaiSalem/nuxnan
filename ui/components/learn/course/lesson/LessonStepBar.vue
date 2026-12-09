<script setup lang="ts">
import { computed } from 'vue'
import { Icon } from '@iconify/vue'

export type LessonStepAction = 'read' | 'mark' | 'quiz' | 'assignment' | 'next' | 'progress' | 'done' | null
export type LessonStepId = 'read' | 'quiz' | 'assignment'

export type LessonStepState = {
  isCreator: boolean
  canAnswer: boolean
  read: {
    done: boolean
    topicsDone: number
    topicsTotal: number
    remainingSeconds: number
    locked: boolean
  }
  quiz: {
    total: number
    answered: number
    locked: boolean
  }
  assignments: {
    total: number
    submitted: number
    revision?: number
  }
  nextAction: LessonStepAction
}

type StepVisualStatus = 'done' | 'current' | 'locked' | 'pending'

interface StepItem {
  id: LessonStepId
  label: string
  ariaLabel: string
  status: StepVisualStatus
  showLock: boolean
}

const props = defineProps<{
  state: LessonStepState
  lessonOrder?: number
}>()

const emit = defineEmits<{
  select: [step: LessonStepId]
}>()

const formatRemainingTime = (seconds: number) => {
  const total = Math.max(0, Math.floor(seconds))
  const m = Math.floor(total / 60)
  const s = total % 60
  return `${m}:${String(s).padStart(2, '0')}`
}

const readLabel = computed(() => {
  const { done, topicsDone, topicsTotal, remainingSeconds } = props.state.read
  if (done) return 'อ่านจบแล้ว'
  if (topicsTotal > 0) return `อ่าน ${topicsDone}/${topicsTotal} หัวข้อ`
  if (remainingSeconds > 0) return `อ่านอีก ${formatRemainingTime(remainingSeconds)}`
  return 'อ่าน'
})

const quizLabel = computed(() => {
  if (!props.state.canAnswer) return 'แบบทดสอบ · เฉพาะสมาชิก'
  if (props.state.quiz.locked) return `แบบทดสอบ ${props.state.quiz.total} ข้อ`
  return `แบบทดสอบ ${props.state.quiz.answered}/${props.state.quiz.total}`
})

const assignmentLabel = computed(() => {
  return `งาน ${props.state.assignments.submitted}/${props.state.assignments.total}`
})

const steps = computed<StepItem[]>(() => {
  const raw: Array<{
    id: LessonStepId
    label: string
    name: string
    done: boolean
    locked: boolean
    muted: boolean
  }> = [
    {
      id: 'read',
      label: readLabel.value,
      name: 'อ่านเนื้อหา',
      done: props.state.read.done,
      locked: false,
      muted: false,
    },
  ]

  if (props.state.quiz.total > 0) {
    const canAnswer = props.state.canAnswer
    raw.push({
      id: 'quiz',
      label: quizLabel.value,
      name: 'แบบทดสอบท้ายบท',
      done: canAnswer && props.state.quiz.answered >= props.state.quiz.total,
      locked: !canAnswer || props.state.quiz.locked,
      muted: !canAnswer,
    })
  }

  if (props.state.assignments.total > 0) {
    const canAnswer = props.state.canAnswer
    raw.push({
      id: 'assignment',
      label: assignmentLabel.value,
      name: 'งาน',
      done: canAnswer && props.state.assignments.submitted >= props.state.assignments.total,
      locked: false,
      muted: !canAnswer,
    })
  }

  const firstActiveIndex = raw.findIndex((item) => !item.done && !item.muted)

  return raw.map((item, idx) => {
    let status: StepVisualStatus
    if (item.muted) {
      status = item.locked ? 'locked' : 'pending'
    } else if (item.done) {
      status = 'done'
    } else if (item.locked) {
      status = 'locked'
    } else if (idx === firstActiveIndex) {
      status = 'current'
    } else {
      status = 'pending'
    }

    return {
      id: item.id,
      label: item.label,
      ariaLabel: `ขั้นที่ ${idx + 1} ${item.name}: ${item.label}`,
      status,
      showLock: item.locked && !item.done,
    }
  })
})

const buttonClass = (status: StepVisualStatus) => {
  switch (status) {
    case 'done':
      return 'text-green-700 dark:text-green-400 hover:bg-green-50 dark:hover:bg-green-900/20 font-medium'
    case 'current':
      return 'bg-primary-50 dark:bg-primary-900/30 text-primary-700 dark:text-primary-300 hover:bg-primary-100/80 dark:hover:bg-primary-900/40 font-bold'
    case 'locked':
      return 'text-gray-500 dark:text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-700/50 font-medium'
    default:
      return 'text-gray-600 dark:text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-700/50 font-medium'
  }
}
</script>

<template>
  <nav
    v-if="steps.length > 1"
    :aria-label="lessonOrder ? `ขั้นตอนการเรียนบทที่ ${lessonOrder}` : 'ขั้นตอนการเรียนบทนี้'"
    class="bg-white/95 dark:bg-gray-800/95 backdrop-blur border border-gray-200 dark:border-gray-700 rounded-xl shadow-sm dark:shadow-none p-1 sm:p-1.5"
  >
    <div class="flex items-stretch gap-0.5 sm:gap-1">
      <template v-for="(step, index) in steps" :key="step.id">
        <button
          type="button"
          :aria-label="step.ariaLabel"
          :aria-current="step.status === 'current' ? 'step' : undefined"
          :title="step.ariaLabel"
          class="flex-1 min-w-0 min-h-[44px] flex items-center justify-center gap-1 sm:gap-1.5 px-1.5 sm:px-3 py-1.5 rounded-lg text-xs sm:text-sm transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 dark:focus-visible:ring-primary-400"
          :class="buttonClass(step.status)"
          @click="emit('select', step.id)"
        >
          <Icon
            v-if="step.status === 'done'"
            icon="fluent:checkmark-circle-24-filled"
            class="w-4 h-4 sm:w-5 sm:h-5 flex-shrink-0 text-green-600 dark:text-green-400"
            aria-hidden="true"
          />
          <Icon
            v-else-if="step.showLock"
            icon="fluent:lock-closed-24-regular"
            class="w-4 h-4 sm:w-5 sm:h-5 flex-shrink-0 text-gray-400 dark:text-gray-500"
            aria-hidden="true"
          />
          <span
            v-else-if="step.status === 'current'"
            class="w-5 h-5 flex-shrink-0 rounded-full inline-flex items-center justify-center text-[11px] font-bold bg-primary-600 dark:bg-primary-500 text-white"
            aria-hidden="true"
          >
            {{ index + 1 }}
          </span>
          <span
            v-else
            class="w-5 h-5 flex-shrink-0 rounded-full inline-flex items-center justify-center text-[11px] font-semibold border border-gray-300 dark:border-gray-600 text-gray-500 dark:text-gray-400"
            aria-hidden="true"
          >
            {{ index + 1 }}
          </span>
          <span class="min-w-0 truncate">{{ step.label }}</span>
        </button>

        <Icon
          v-if="index < steps.length - 1"
          icon="fluent:chevron-right-16-regular"
          class="w-3.5 h-3.5 sm:w-4 sm:h-4 flex-shrink-0 self-center text-gray-300 dark:text-gray-600"
          aria-hidden="true"
        />
      </template>
    </div>
  </nav>
</template>
