<script setup lang="ts">
import { computed } from 'vue'
import { Icon } from '@iconify/vue'
import {
  STATUS_STYLE,
  quizBadge,
  type MyLearningQuiz,
} from '~/composables/useMyLearning'

interface Props {
  quizzes: MyLearningQuiz[]
  isLoading?: boolean
  error?: string | null
}

const props = defineProps<Props>()

const rows = computed(() =>
  props.quizzes.map((quiz) => {
    const badge = quizBadge(quiz)
    const style = STATUS_STYLE[badge.kind]
    return {
      quiz,
      badge,
      style,
    }
  }),
)

const submittedQuizzes = computed(() =>
  props.quizzes.filter(q => q.state === 'submitted').length,
)
const totalQuizzes = computed(() => props.quizzes.length)
const progressPercentage = computed(() =>
  totalQuizzes.value > 0 ? Math.round((submittedQuizzes.value / totalQuizzes.value) * 100) : 0,
)
</script>

<template>
  <div class="rounded-2xl border border-gray-100 bg-white shadow-xl dark:border-vikinger-dark-100 dark:bg-vikinger-dark-200 overflow-hidden">
    <!-- Header -->
    <div class="px-4 py-3.5 sm:px-5 sm:py-4 border-b border-gray-100 dark:border-vikinger-dark-100 flex items-center justify-between gap-2 bg-gray-50/50 dark:bg-vikinger-dark-100/30">
      <h3 class="min-w-0 flex-1 font-bold text-xs text-gray-600 dark:text-gray-300 flex items-center gap-2">
        <Icon icon="fluent:quiz-new-24-filled" class="w-4 h-4 flex-shrink-0 text-amber-500" />
        <span class="min-w-0 flex-1 break-words">ข้อสอบรายวิชา</span>
      </h3>
      <div v-if="totalQuizzes > 0" class="flex-shrink-0 whitespace-nowrap flex items-center gap-1.5">
        <span class="text-xs font-bold text-gray-500 dark:text-gray-400">{{ submittedQuizzes }}/{{ totalQuizzes }}</span>
        <div class="w-10 h-1.5 rounded-full bg-gray-100 dark:bg-vikinger-dark-100 overflow-hidden">
          <div
            class="h-full bg-amber-500 transition-all duration-1000"
            :style="{ width: `${progressPercentage}%` }"
          />
        </div>
      </div>
    </div>

    <!-- Content -->
    <div class="p-3 sm:p-4">
      <div v-if="isLoading" class="space-y-2.5">
        <div v-for="i in 3" :key="i" class="h-11 bg-gray-100 dark:bg-vikinger-dark-100/50 rounded-xl animate-pulse" />
      </div>

      <div v-else-if="error" class="py-4 text-center">
        <Icon icon="fluent:error-circle-24-regular" class="w-8 h-8 text-orange-500 dark:text-orange-400 mx-auto mb-2" />
        <p class="text-xs font-bold text-gray-500 dark:text-gray-400 break-words">{{ error }}</p>
      </div>

      <div v-else-if="quizzes.length === 0" class="py-6 text-center">
        <Icon icon="fluent:quiz-new-24-regular" class="w-10 h-10 text-gray-300 dark:text-gray-600 mx-auto mb-2" />
        <p class="text-xs font-medium text-gray-500 dark:text-gray-400 break-words">ยังไม่มีข้อสอบรายวิชา</p>
      </div>

      <div v-else class="space-y-2 max-h-[300px] overflow-y-auto custom-scrollbar pr-1">
        <NuxtLink
          v-for="row in rows"
          :key="row.quiz.id"
          :to="row.quiz.url"
          class="flex items-start gap-2.5 min-h-[44px] p-2.5 rounded-xl bg-gray-50 dark:bg-vikinger-dark-100/50 border border-transparent hover:border-amber-200 dark:hover:border-amber-900/30 transition-all group"
        >
          <Icon
            :icon="row.style.icon"
            class="w-5 h-5 flex-shrink-0 mt-0.5 transition-transform group-hover:scale-110"
            :class="row.style.color"
          />
          <div class="min-w-0 flex-1">
            <h4 class="text-xs font-bold text-gray-800 dark:text-gray-200 line-clamp-2 break-words leading-snug">
              {{ row.quiz.title }}
            </h4>
            <p class="mt-0.5 text-[11px] font-medium break-words" :class="row.style.color">
              {{ row.badge.text }}
            </p>
          </div>
        </NuxtLink>
      </div>
    </div>
  </div>
</template>

<style scoped>
.custom-scrollbar::-webkit-scrollbar {
  width: 3px;
}
.custom-scrollbar::-webkit-scrollbar-track {
  background: transparent;
}
.custom-scrollbar::-webkit-scrollbar-thumb {
  background: #e2e8f0;
  border-radius: 10px;
}
.dark .custom-scrollbar::-webkit-scrollbar-thumb {
  background: #334155;
}
</style>
