<script setup lang="ts">
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import { Icon } from '@iconify/vue'

const api = useApi()
const report = ref<any>(null)
let timer: ReturnType<typeof setInterval> | null = null

const checkedAtText = computed(() => {
  if (!report.value?.checked_at) {
    return ''
  }
  const date = new Date(report.value.checked_at)
  return Number.isNaN(date.getTime()) ? '' : date.toLocaleTimeString('th-TH')
})

const load = async () => {
  try {
    const res: any = await api.get('/api/admin/queue-health')
    report.value = res?.data ?? null
  } catch {
    report.value = null
  }
}

onMounted(() => {
  load()
  timer = setInterval(load, 60_000)
})

onBeforeUnmount(() => {
  if (timer) {
    clearInterval(timer)
    timer = null
  }
})
</script>

<template>
  <div
    v-if="report && report.healthy === false"
    role="alert"
    class="mx-3 mb-4 rounded-lg border border-red-200 bg-red-50 p-3 text-red-800 sm:mx-0 sm:p-4 dark:border-red-800 dark:bg-red-900/20 dark:text-red-300"
  >
    <div class="flex items-start gap-2">
      <Icon
        icon="fluent:warning-24-filled"
        class="mt-0.5 h-5 w-5 flex-shrink-0"
      />
      <div class="min-w-0 flex-1 break-words text-sm sm:text-base">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <p class="font-semibold">คิวงานผิดปกติ</p>
          <button
            type="button"
            class="min-h-[44px] flex-shrink-0 whitespace-nowrap rounded-md border border-red-300 bg-white/80 px-3 text-sm font-medium text-red-800 transition-colors hover:bg-red-100 sm:min-h-0 sm:py-1.5 dark:border-red-700 dark:bg-red-950/40 dark:text-red-200 dark:hover:bg-red-900/40"
            @click="load"
          >
            ตรวจอีกครั้ง
          </button>
        </div>
        <ul class="mt-1 list-disc space-y-1 pl-5">
          <li v-for="(problem, idx) in report.problems" :key="idx">
            {{ problem }}
          </li>
        </ul>
        <p v-if="checkedAtText" class="mt-2 text-xs opacity-80">
          ตรวจเมื่อ {{ checkedAtText }}
        </p>
      </div>
    </div>
  </div>
</template>
