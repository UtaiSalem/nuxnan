<script setup lang="ts">
import { computed } from 'vue'
import { Icon } from '@iconify/vue'
import RadialProgress from 'vue3-radial-progress'
import { formatScore, type MyLearning } from '~/composables/useMyLearning'

interface Props {
  data: MyLearning | null
  courseId: string | number
  isLoading?: boolean
  error?: string | null
}

const props = defineProps<Props>()

const done = computed(() => props.data?.progress.done ?? 0)
const total = computed(() => props.data?.progress.total ?? 0)
const percentage = computed(() =>
  total.value > 0 ? Math.min(100, Math.max(0, Math.round((done.value / total.value) * 100))) : 0,
)

const progressColor = computed(() => (percentage.value === 100 ? '#10b981' : '#3b82f6'))
const progressTextColor = computed(() =>
  percentage.value === 100
    ? 'text-emerald-600 dark:text-emerald-400'
    : 'text-blue-600 dark:text-blue-400',
)

const statusBadge = computed(() => {
  const d = props.data
  if (!d || d.progress.total === 0) return null
  if (d.next_step.type === 'done') {
    return {
      label: 'เรียนครบแล้ว',
      classes: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-400',
    }
  }
  if (d.progress.done === 0) {
    return {
      label: 'ยังไม่เริ่ม',
      classes: 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300',
    }
  }
  return {
    label: 'กำลังเรียน',
    classes: 'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-400',
  }
})

const overviewUrl = computed(() => `/Learn/Courses/${props.courseId}/my-progress`)

const nextStep = computed(() => props.data?.next_step ?? null)
const canContinue = computed(() => {
  const step = nextStep.value
  return Boolean(step?.url && step.type !== 'done' && step.type !== 'exam_locked')
})
</script>

<template>
  <div class="rounded-2xl border border-gray-100 bg-white shadow-xl dark:border-vikinger-dark-100 dark:bg-vikinger-dark-200 overflow-hidden">
    <!-- Header -->
    <div class="px-4 py-3.5 sm:px-5 sm:py-4 border-b border-gray-100 dark:border-vikinger-dark-100 flex items-center justify-between gap-2 bg-gray-50/50 dark:bg-vikinger-dark-100/30">
      <h3 class="min-w-0 flex-1 font-bold text-xs text-gray-600 dark:text-gray-300 flex items-center gap-2">
        <Icon icon="fluent:status-24-filled" class="w-4 h-4 flex-shrink-0 text-emerald-500" />
        <span class="min-w-0 flex-1 break-words">ความก้าวหน้าโดยรวม</span>
      </h3>
      <span
        v-if="statusBadge"
        class="flex-shrink-0 whitespace-nowrap px-2 py-0.5 rounded-full text-[11px] font-bold"
        :class="statusBadge.classes"
      >
        {{ statusBadge.label }}
      </span>
    </div>

    <!-- Content -->
    <div class="p-4 sm:p-6 flex flex-col items-center">
      <div
        v-if="isLoading"
        class="w-32 h-32 rounded-full border-4 border-gray-100 dark:border-vikinger-dark-100 border-t-blue-500 animate-spin"
      />

      <div v-else-if="error" class="py-4 text-center">
        <Icon icon="fluent:error-circle-24-regular" class="w-8 h-8 text-orange-500 dark:text-orange-400 mx-auto mb-2" />
        <p class="text-xs font-bold text-gray-500 dark:text-gray-400 break-words">{{ error }}</p>
      </div>

      <template v-else>
        <!-- Radial Progress -->
        <div class="relative transition-transform hover:scale-105 duration-500">
          <RadialProgress
            :completed-steps="percentage"
            :total-steps="100"
            :diameter="140"
            :stroke-width="12"
            :inner-stroke-width="12"
            :start-color="progressColor"
            :stop-color="progressColor"
            inner-stroke-color="#e2e8f0"
            class="dark:inner-stroke-vikinger-dark-100"
          >
            <div class="flex flex-col items-center text-center px-2">
              <span class="text-3xl font-black font-audiowide" :class="progressTextColor">
                {{ percentage }}<span class="text-sm">%</span>
              </span>
              <span class="text-[11px] font-bold text-gray-500 dark:text-gray-400">เรียนไปแล้ว</span>
            </div>
          </RadialProgress>
        </div>

        <!-- Step count and score summary -->
        <div class="mt-4 w-full text-center space-y-1">
          <p v-if="total > 0" class="text-xs sm:text-sm text-gray-700 dark:text-gray-200 break-words">
            เรียนไปแล้ว
            <span class="font-bold text-gray-900 dark:text-white">{{ done }}</span>
            จาก
            <span class="font-bold text-gray-900 dark:text-white">{{ total }}</span>
            ขั้น
          </p>
          <p v-else class="text-xs sm:text-sm text-gray-500 dark:text-gray-400 break-words">
            ยังไม่มีเนื้อหาให้เรียน
          </p>
          <p v-if="data" class="text-xs text-gray-500 dark:text-gray-400 break-words">
            คะแนนสะสม
            <span class="font-bold text-gray-800 dark:text-gray-100">
              {{ formatScore(data.score.earned) }} / {{ formatScore(data.score.max) }}
            </span>
          </p>
        </div>

        <!-- Actions -->
        <div class="mt-5 w-full space-y-2">
          <template v-if="canContinue && nextStep?.url">
            <NuxtLink
              :to="nextStep.url"
              class="flex items-center justify-center gap-2 w-full min-h-[44px] px-4 py-2.5 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 text-white shadow-lg shadow-emerald-500/20 hover:shadow-emerald-500/40 hover:-translate-y-0.5 transition-all font-bold text-xs sm:text-sm"
            >
              <span class="whitespace-nowrap">เรียนต่อจากเดิม</span>
              <Icon icon="fluent:chevron-right-24-filled" class="w-4 h-4 flex-shrink-0" />
            </NuxtLink>
            <p
              v-if="nextStep.title"
              class="text-center text-xs text-gray-500 dark:text-gray-400 line-clamp-2 break-words"
            >
              {{ nextStep.title }}
            </p>
            <NuxtLink
              :to="overviewUrl"
              class="flex items-center justify-center w-full min-h-[44px] text-center text-xs font-bold text-gray-500 dark:text-gray-400 hover:text-vikinger-purple dark:hover:text-vikinger-cyan transition-colors"
            >
              ดูภาพรวมการเรียน
            </NuxtLink>
          </template>
          <NuxtLink
            v-else
            :to="overviewUrl"
            class="flex items-center justify-center gap-2 w-full min-h-[44px] px-4 py-2.5 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 text-white shadow-lg shadow-emerald-500/20 hover:shadow-emerald-500/40 hover:-translate-y-0.5 transition-all font-bold text-xs sm:text-sm"
          >
            <span class="whitespace-nowrap">ดูภาพรวมการเรียน</span>
            <Icon icon="fluent:chevron-right-24-filled" class="w-4 h-4 flex-shrink-0" />
          </NuxtLink>
        </div>
      </template>
    </div>
  </div>
</template>
