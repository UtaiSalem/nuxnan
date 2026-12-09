<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, watch } from 'vue'
import { Icon } from '@iconify/vue'

export interface QuizQuestionNavigatorItem {
  n: number
  status: 'saved' | 'pending' | 'empty'
}

const props = defineProps<{
  open: boolean
  items: Array<{ n: number; status: 'saved' | 'pending' | 'empty' }>
}>()

const emit = defineEmits<{
  close: []
  'go-to': [n: number]
}>()

const counts = computed(() => {
  let saved = 0
  let pending = 0
  let empty = 0
  for (const item of props.items) {
    if (item.status === 'saved') saved++
    else if (item.status === 'pending') pending++
    else empty++
  }
  return { saved, pending, empty }
})

const STATUS_CLASSES: Record<'saved' | 'pending' | 'empty', string> = {
  saved: 'bg-green-50 text-green-700 border border-green-200 hover:bg-green-100 dark:bg-green-900/20 dark:text-green-300 dark:border-green-800 dark:hover:bg-green-900/35',
  pending: 'bg-amber-50 text-amber-800 border-2 border-amber-400 hover:bg-amber-100 dark:bg-amber-900/20 dark:text-amber-300 dark:border-amber-600 dark:hover:bg-amber-900/35',
  empty: 'bg-white text-gray-600 border border-gray-300 hover:bg-gray-50 dark:bg-gray-700 dark:text-gray-300 dark:border-gray-600 dark:hover:bg-gray-600',
}

const STATUS_LABELS: Record<'saved' | 'pending' | 'empty', string> = {
  saved: 'บันทึกแล้ว',
  pending: 'ยังไม่บันทึก',
  empty: 'ยังไม่ตอบ',
}

const handleSelect = (n: number) => {
  emit('go-to', n)
  emit('close')
}

let previousOverflow = ''
const setBodyLock = (locked: boolean) => {
  if (typeof document === 'undefined') return
  if (locked) {
    previousOverflow = document.body.style.overflow
    document.body.style.overflow = 'hidden'
  } else {
    document.body.style.overflow = previousOverflow
  }
}

watch(() => props.open, (isOpen, wasOpen) => {
  if (isOpen && !wasOpen) {
    setBodyLock(true)
  } else if (!isOpen && wasOpen) {
    setBodyLock(false)
  }
})

const onKeydown = (e: KeyboardEvent) => {
  if (e.key === 'Escape' && props.open) {
    emit('close')
  }
}

onMounted(() => {
  if (props.open) setBodyLock(true)
  window.addEventListener('keydown', onKeydown)
})

onBeforeUnmount(() => {
  if (props.open) setBodyLock(false)
  window.removeEventListener('keydown', onKeydown)
})
</script>

<template>
  <Teleport to="body">
    <template v-if="open">
      <div
        class="fixed inset-0 z-[60] bg-black/40 dark:bg-black/60"
        aria-hidden="true"
        @click="emit('close')"
      />
      <div
        role="dialog"
        aria-modal="true"
        aria-labelledby="quiz-navigator-title"
        class="fixed inset-x-0 bottom-0 z-[61] rounded-t-2xl bg-white dark:bg-gray-800 max-h-[70vh] overflow-y-auto p-4 pb-[max(1rem,env(safe-area-inset-bottom))] shadow-xl border-t border-gray-200 dark:border-gray-700 sm:inset-x-auto sm:left-1/2 sm:-translate-x-1/2 sm:bottom-6 sm:w-[28rem] sm:rounded-2xl sm:border"
      >
        <!-- Header -->
        <div class="flex items-start justify-between gap-2 mb-3">
          <div class="min-w-0 flex-1">
            <h2
              id="quiz-navigator-title"
              class="text-base sm:text-lg font-bold text-gray-900 dark:text-white break-words"
            >
              เลือกข้อ
            </h2>
            <p class="mt-0.5 text-xs sm:text-sm text-gray-600 dark:text-gray-300 break-words">
              บันทึกแล้ว {{ counts.saved }} · ยังไม่บันทึก {{ counts.pending }} · ยังไม่ตอบ {{ counts.empty }}
            </p>
          </div>
          <button
            type="button"
            aria-label="ปิดแผงเลือกข้อ"
            class="flex-shrink-0 inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-xl text-gray-500 hover:bg-gray-100 hover:text-gray-700 dark:text-gray-400 dark:hover:bg-gray-700 dark:hover:text-gray-200 transition-colors"
            @click="emit('close')"
          >
            <Icon icon="fluent:dismiss-24-regular" class="w-5 h-5" aria-hidden="true" />
          </button>
        </div>

        <!-- Question Grid -->
        <div class="grid grid-cols-6 sm:grid-cols-8 gap-2">
          <button
            v-for="item in items"
            :key="item.n"
            type="button"
            :aria-label="`ข้อ ${item.n} ${STATUS_LABELS[item.status]}`"
            class="min-h-[44px] rounded-lg font-semibold text-sm flex items-center justify-center transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
            :class="STATUS_CLASSES[item.status]"
            @click="handleSelect(item.n)"
          >
            {{ item.n }}
          </button>
        </div>

        <!-- Legend -->
        <div class="mt-4 pt-3 border-t border-gray-100 dark:border-gray-700 flex flex-wrap items-center gap-x-4 gap-y-1.5 text-xs text-gray-600 dark:text-gray-300">
          <span class="inline-flex items-center gap-1.5 whitespace-nowrap">
            <span class="w-2.5 h-2.5 rounded-full bg-green-500 dark:bg-green-400 flex-shrink-0" aria-hidden="true" />
            <span>บันทึกแล้ว</span>
          </span>
          <span class="inline-flex items-center gap-1.5 whitespace-nowrap">
            <span class="w-2.5 h-2.5 rounded-full bg-amber-400 dark:bg-amber-500 flex-shrink-0" aria-hidden="true" />
            <span>ยังไม่บันทึก</span>
          </span>
          <span class="inline-flex items-center gap-1.5 whitespace-nowrap">
            <span class="w-2.5 h-2.5 rounded-full bg-gray-300 border border-gray-400 dark:bg-gray-600 dark:border-gray-500 flex-shrink-0" aria-hidden="true" />
            <span>ยังไม่ตอบ</span>
          </span>
        </div>
      </div>
    </template>
  </Teleport>
</template>
