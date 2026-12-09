<script setup lang="ts">
import { computed } from 'vue'
import { Icon } from '@iconify/vue'
import MyLearningStatusBadge from '~/components/learn/course/progress/MyLearningStatusBadge.vue'
import {
  lessonStatus,
  lessonReadBadge,
  lessonQuizBadge,
  assignmentBadge,
  STATUS_STYLE,
  type MyLearningLesson,
  type MyLearningStatusKind,
} from '~/composables/useMyLearning'

const props = withDefaults(defineProps<{
  lesson: any
  index: number
  courseId: number | string
  learning?: MyLearningLesson | null
  canAnswer?: boolean
}>(), {
  learning: null,
  canAnswer: true,
})

const STATUS_CIRCLE_BG: Record<MyLearningStatusKind, string> = {
  done: 'bg-green-50 dark:bg-green-900/30',
  actionable: 'bg-primary-50 dark:bg-primary-900/30',
  pending: 'bg-amber-50 dark:bg-amber-900/30',
  locked: 'bg-gray-100 dark:bg-gray-700',
  overdue: 'bg-orange-50 dark:bg-orange-900/30',
}

const rowUrl = computed(() => {
  return props.learning?.url ?? `/Learn/Courses/${props.courseId}/lessons/${props.lesson.id}`
})

const lessonOrder = computed(() => {
  return props.learning?.order ?? props.lesson?.display_order ?? props.index + 1
})

const status = computed<MyLearningStatusKind | null>(() => {
  return props.learning ? lessonStatus(props.learning) : null
})

const statusStyle = computed(() => {
  return status.value ? STATUS_STYLE[status.value] : null
})

const statusCircleClass = computed(() => {
  return status.value ? STATUS_CIRCLE_BG[status.value] : 'bg-gray-100 dark:bg-gray-700'
})

const readBadge = computed(() => {
  return props.learning ? lessonReadBadge(props.learning) : null
})

const quizBadgeItem = computed(() => {
  if (!props.learning || props.learning.quiz.total <= 0) return null
  return lessonQuizBadge(props.learning)
})

const assignmentBadges = computed(() => {
  if (!props.learning?.assignments?.length) return []
  return props.learning.assignments.map((item) => ({
    id: item.id,
    title: item.title,
    badge: assignmentBadge(item, true, props.canAnswer),
  }))
})

const topicsCount = computed(() => Number(props.lesson?.topics_count ?? 0))
const questionsCount = computed(() => Number(props.lesson?.questions_count ?? 0))
const minRead = computed(() => Number(props.lesson?.min_read ?? 0))

const hasMetaLine = computed(() => {
  if (props.learning) return true
  return topicsCount.value > 0
    || questionsCount.value > 0
    || minRead.value > 0
    || Boolean(props.lesson?.is_locked)
})

const actionLabel = computed(() => {
  if (status.value === 'done') return 'ทบทวน'
  if (status.value === 'pending') return 'ทำต่อ'
  return 'อ่าน'
})

const actionClass = computed(() => {
  if (status.value === 'done') {
    return 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-200'
  }
  return 'bg-primary-50 text-primary-700 dark:bg-primary-900/30 dark:text-primary-300'
})
</script>

<template>
  <NuxtLink
    :to="rowUrl"
    class="group flex items-start gap-3 min-h-[44px] p-3 sm:p-4 bg-white dark:bg-gray-800 hover:bg-gray-50 dark:hover:bg-gray-700/50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary-500 dark:focus-visible:ring-primary-400 transition-colors"
  >
    <div
      class="w-9 h-9 rounded-full flex-shrink-0 flex items-center justify-center border border-gray-200/70 dark:border-gray-700/70"
      :class="statusCircleClass"
      aria-hidden="true"
    >
      <Icon
        v-if="statusStyle"
        :icon="statusStyle.icon"
        class="w-5 h-5"
        :class="statusStyle.color"
      />
      <span
        v-else
        class="text-xs sm:text-sm font-semibold text-gray-700 dark:text-gray-200"
      >
        {{ lessonOrder }}
      </span>
    </div>

    <div class="min-w-0 flex-1 break-words">
      <p class="min-w-0 text-sm sm:text-base font-semibold text-gray-900 dark:text-white group-hover:text-primary-700 dark:group-hover:text-primary-300 break-words line-clamp-2 transition-colors">
        <span class="mr-1.5 text-xs font-medium text-gray-500 dark:text-gray-400 whitespace-nowrap">
          บทที่ {{ lessonOrder }}
        </span>
        <span>{{ lesson.title }}</span>
      </p>

      <div
        v-if="hasMetaLine"
        class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs"
      >
        <template v-if="learning">
          <MyLearningStatusBadge
            v-if="readBadge"
            v-bind="readBadge"
          />
          <MyLearningStatusBadge
            v-if="quizBadgeItem"
            v-bind="quizBadgeItem"
          />
          <span
            v-for="item in assignmentBadges"
            :key="`la-${item.id}`"
            class="inline-flex items-start gap-1 min-w-0 max-w-full"
            :class="STATUS_STYLE[item.badge.kind].color"
          >
            <Icon
              :icon="STATUS_STYLE[item.badge.kind].icon"
              class="w-4 h-4 flex-shrink-0 mt-px"
              aria-hidden="true"
            />
            <span class="min-w-0 flex flex-wrap items-baseline gap-x-1">
              <span class="min-w-0 max-w-full line-clamp-1 break-words">งาน {{ item.title }}</span>
              <span class="min-w-0 break-words">· {{ item.badge.text }}</span>
            </span>
          </span>
        </template>

        <template v-else>
          <span
            v-if="topicsCount > 0"
            class="inline-flex items-center gap-1 text-gray-500 dark:text-gray-400"
          >
            <Icon
              icon="fluent:book-open-24-regular"
              class="w-4 h-4 flex-shrink-0 text-gray-400 dark:text-gray-500"
              aria-hidden="true"
            />
            <span>{{ topicsCount }} หัวข้อ</span>
          </span>
          <span
            v-if="questionsCount > 0"
            class="inline-flex items-center gap-1 text-gray-500 dark:text-gray-400"
          >
            <Icon
              icon="fluent:clipboard-task-24-regular"
              class="w-4 h-4 flex-shrink-0 text-gray-400 dark:text-gray-500"
              aria-hidden="true"
            />
            <span>แบบทดสอบท้ายบท {{ questionsCount }} ข้อ</span>
          </span>
          <span
            v-if="minRead > 0"
            class="inline-flex items-center gap-1 text-gray-500 dark:text-gray-400"
          >
            <Icon
              icon="fluent:clock-24-regular"
              class="w-4 h-4 flex-shrink-0 text-gray-400 dark:text-gray-500"
              aria-hidden="true"
            />
            <span>อ่านราว {{ minRead }} นาที</span>
          </span>
        </template>

        <span
          v-if="lesson.is_locked"
          class="inline-flex items-center gap-1 min-w-0 text-gray-500 dark:text-gray-400"
        >
          <Icon
            icon="fluent:lock-closed-24-regular"
            class="w-4 h-4 flex-shrink-0 text-gray-400 dark:text-gray-500"
            aria-hidden="true"
          />
          <span class="min-w-0 break-words">{{ lesson.price_label || 'ล็อกอยู่' }}</span>
        </span>
      </div>
    </div>

    <span
      class="flex-shrink-0 whitespace-nowrap self-center px-3 py-1.5 rounded-lg text-xs font-bold transition-colors"
      :class="actionClass"
    >
      {{ actionLabel }}
    </span>
  </NuxtLink>
</template>
