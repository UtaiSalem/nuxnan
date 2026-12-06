<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, watch } from 'vue'
import { Icon } from '@iconify/vue'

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

const isComplete = computed(() =>
  props.unanswered.length === 0 && props.pendingFirst.length === 0 && props.pendingEdit.length === 0,
)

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
  if (e.key === 'Escape' && props.open && !props.submitting) {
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
    <div
      v-if="open"
      class="fixed inset-0 z-[60] flex items-end justify-center sm:items-center sm:p-4"
      role="dialog"
      aria-modal="true"
      aria-labelledby="quiz-submit-title"
    >
      <div class="absolute inset-0 bg-black/50 dark:bg-black/70" @click="!submitting && emit('close')" />
      <div class="relative flex max-h-[85vh] w-full flex-col overflow-hidden rounded-t-2xl bg-white shadow-xl dark:bg-gray-800 sm:max-w-md sm:rounded-2xl">
        <div class="flex-shrink-0 px-4 pt-4 sm:px-6 sm:pt-6">
          <h2 id="quiz-submit-title" class="text-lg font-bold text-gray-900 dark:text-white sm:text-xl">
            ส่งข้อสอบ?
          </h2>
          <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">
            บันทึกแล้ว {{ saved }} จาก {{ total }} ข้อ
          </p>
        </div>

        <div class="min-h-0 flex-1 space-y-3 overflow-y-auto px-4 pt-4 sm:px-6">
          <!-- ก) ครบทุกข้อ -->
          <div
            v-if="isComplete"
            class="flex items-start gap-2.5 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-900 dark:border-emerald-800 dark:bg-emerald-900/20 dark:text-emerald-200"
          >
            <Icon icon="fluent:checkmark-circle-24-filled" class="mt-0.5 h-5 w-5 flex-shrink-0 text-emerald-600 dark:text-emerald-400" />
            <p class="min-w-0 flex-1 break-words font-medium">
              ตอบครบทุกข้อแล้ว
            </p>
          </div>

          <!-- ข) pendingFirst -->
          <div
            v-if="pendingFirst.length > 0"
            class="flex items-start gap-2.5 rounded-xl border border-blue-200 bg-blue-50 p-3 text-sm text-blue-900 dark:border-blue-800 dark:bg-blue-900/20 dark:text-blue-200"
          >
            <Icon icon="fluent:info-24-filled" class="mt-0.5 h-5 w-5 flex-shrink-0 text-blue-600 dark:text-blue-400" />
            <p class="min-w-0 flex-1 break-words">
              ข้อ {{ pendingFirst.join(', ') }} เลือกไว้แต่ยังไม่บันทึก — ระบบจะบันทึกให้ก่อนส่ง (ตอบครั้งแรก ไม่เสียแต้ม)
            </p>
          </div>

          <!-- ค) pendingEdit -->
          <div
            v-if="pendingEdit.length > 0"
            class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-900/20 dark:text-amber-200"
          >
            <div class="flex items-start gap-2.5">
              <Icon icon="fluent:warning-24-filled" class="mt-0.5 h-5 w-5 flex-shrink-0 text-amber-600 dark:text-amber-400" />
              <p class="min-w-0 flex-1 break-words">
                ข้อ {{ pendingEdit.join(', ') }} แก้ค้างไว้ยังไม่บันทึก — ถ้าส่งเลย ระบบใช้คำตอบเดิม · ถ้าจะแก้ ต้องกด "บันทึกคำตอบ" เอง (มีค่าแก้)
              </p>
            </div>
            <div class="mt-2 flex flex-wrap gap-2">
              <button
                v-for="n in pendingEdit"
                :key="`edit-${n}`"
                type="button"
                :disabled="submitting"
                class="min-h-[44px] min-w-[44px] rounded-lg border border-amber-300 bg-white px-3 text-sm font-semibold text-amber-900 hover:bg-amber-100 disabled:opacity-50 dark:border-amber-700 dark:bg-gray-800 dark:text-amber-200 dark:hover:bg-amber-900/40"
                @click="emit('go-to', n)"
              >
                ข้อ {{ n }}
              </button>
            </div>
          </div>

          <!-- ง) unanswered -->
          <div
            v-if="unanswered.length > 0"
            class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-900/20 dark:text-amber-200"
          >
            <div class="flex items-start gap-2.5">
              <Icon icon="fluent:warning-24-filled" class="mt-0.5 h-5 w-5 flex-shrink-0 text-amber-600 dark:text-amber-400" />
              <p class="min-w-0 flex-1 break-words">
                ยังไม่ได้ตอบ {{ unanswered.length }} ข้อ — ข้อที่ไม่ตอบได้ 0 คะแนน
              </p>
            </div>
            <div class="mt-2 flex flex-wrap gap-2">
              <button
                v-for="n in unanswered"
                :key="`unanswered-${n}`"
                type="button"
                :disabled="submitting"
                class="min-h-[44px] min-w-[44px] rounded-lg border border-amber-300 bg-white px-3 text-sm font-semibold text-amber-900 hover:bg-amber-100 disabled:opacity-50 dark:border-amber-700 dark:bg-gray-800 dark:text-amber-200 dark:hover:bg-amber-900/40"
                @click="emit('go-to', n)"
              >
                ข้อ {{ n }}
              </button>
            </div>
          </div>
        </div>

        <div class="flex flex-shrink-0 flex-col-reverse gap-2 border-t border-gray-100 px-4 pt-3 pb-[calc(1rem+env(safe-area-inset-bottom))] dark:border-gray-700 sm:flex-row sm:justify-end sm:px-6 sm:pb-[calc(1.5rem+env(safe-area-inset-bottom))]">
          <button
            type="button"
            :disabled="submitting"
            class="min-h-[44px] rounded-xl border border-gray-300 px-4 font-semibold text-gray-700 hover:bg-gray-50 disabled:opacity-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700"
            @click="emit('close')"
          >
            กลับไปทำต่อ
          </button>
          <button
            type="button"
            :disabled="submitting"
            class="inline-flex min-h-[44px] items-center justify-center gap-2 rounded-xl bg-indigo-600 px-5 font-bold text-white hover:bg-indigo-700 disabled:opacity-60 dark:bg-indigo-500 dark:hover:bg-indigo-600"
            @click="emit('confirm')"
          >
            <Icon v-if="submitting" icon="eos-icons:loading" class="h-5 w-5 animate-spin" />
            <Icon v-else icon="fluent:send-24-filled" class="h-5 w-5" />
            {{ submitting ? 'กำลังส่ง…' : 'ส่งข้อสอบ' }}
          </button>
        </div>
      </div>
    </div>
  </Teleport>
</template>
