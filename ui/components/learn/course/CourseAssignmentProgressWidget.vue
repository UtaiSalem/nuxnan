<script setup lang="ts">
import { computed } from 'vue'
import { Icon } from '@iconify/vue'
import {
  STATUS_STYLE,
  assignmentBadge,
  type MyLearningAssignment,
} from '~/composables/useMyLearning'

interface Props {
  items: Array<{ assignment: MyLearningAssignment; lessonTitle: string | null }>
  canAnswer: boolean
  isLoading?: boolean
  error?: string | null
}

const props = defineProps<Props>()

const rows = computed(() =>
  props.items.map((item) => {
    const badge = assignmentBadge(item.assignment, item.lessonTitle !== null, props.canAnswer)
    const style = STATUS_STYLE[badge.kind]
    const subtitle = item.lessonTitle ? `${item.lessonTitle} · ${badge.text}` : badge.text
    return {
      assignment: item.assignment,
      style,
      subtitle,
    }
  }),
)

const submittedAssignments = computed(() =>
  props.items.filter(i => i.assignment.state !== 'not_submitted').length,
)
const totalAssignments = computed(() => props.items.length)
const progressPercentage = computed(() =>
  totalAssignments.value > 0 ? Math.round((submittedAssignments.value / totalAssignments.value) * 100) : 0,
)
</script>

<template>
  <div class="rounded-2xl border border-gray-100 bg-white shadow-xl dark:border-vikinger-dark-100 dark:bg-vikinger-dark-200 overflow-hidden">
    <!-- Header -->
    <div class="px-4 py-3.5 sm:px-5 sm:py-4 border-b border-gray-100 dark:border-vikinger-dark-100 flex items-center justify-between gap-2 bg-gray-50/50 dark:bg-vikinger-dark-100/30">
      <h3 class="min-w-0 flex-1 font-bold text-xs text-gray-600 dark:text-gray-300 flex items-center gap-2">
        <Icon icon="fluent:assignment-24-filled" class="w-4 h-4 flex-shrink-0 text-purple-500" />
        <span class="min-w-0 flex-1 break-words">งาน</span>
      </h3>
      <div v-if="totalAssignments > 0" class="flex-shrink-0 whitespace-nowrap flex items-center gap-1.5">
        <span class="text-xs font-bold text-gray-500 dark:text-gray-400">{{ submittedAssignments }}/{{ totalAssignments }}</span>
        <div class="w-10 h-1.5 rounded-full bg-gray-100 dark:bg-vikinger-dark-100 overflow-hidden">
          <div
            class="h-full bg-purple-500 transition-all duration-1000"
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

      <div v-else-if="items.length === 0" class="py-6 text-center">
        <Icon icon="fluent:document-question-mark-24-regular" class="w-10 h-10 text-gray-300 dark:text-gray-600 mx-auto mb-2" />
        <p class="text-xs font-medium text-gray-500 dark:text-gray-400 break-words">ยังไม่มีงานในรายวิชานี้</p>
      </div>

      <div v-else class="space-y-2 max-h-[300px] overflow-y-auto custom-scrollbar pr-1">
        <NuxtLink
          v-for="row in rows"
          :key="row.assignment.id"
          :to="row.assignment.url"
          class="flex items-start gap-2.5 min-h-[44px] p-2.5 rounded-xl bg-gray-50 dark:bg-vikinger-dark-100/50 border border-transparent hover:border-purple-200 dark:hover:border-purple-900/30 transition-all group"
        >
          <Icon
            :icon="row.style.icon"
            class="w-5 h-5 flex-shrink-0 mt-0.5 transition-transform group-hover:scale-110"
            :class="row.style.color"
          />
          <div class="min-w-0 flex-1">
            <h4 class="text-xs font-bold text-gray-800 dark:text-gray-200 line-clamp-2 break-words leading-snug">
              {{ row.assignment.title }}
            </h4>
            <p class="mt-0.5 text-[11px] font-medium break-words" :class="row.style.color">
              {{ row.subtitle }}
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
