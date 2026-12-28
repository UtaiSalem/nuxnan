<script setup lang="ts">
import GuestImagePicker from '~/components/campaign/guest/GuestImagePicker.vue'

type ErrorMap = Record<string, string | string[] | undefined>

const props = withDefaults(defineProps<{
  slip: File | null
  transferDate: string
  transferTime: string
  transferRef: string
  errors?: ErrorMap
  disabled?: boolean
}>(), {
  errors: () => ({}),
  disabled: false,
})

const emit = defineEmits<{
  'update:slip': [File | null]
  'update:transferDate': [string]
  'update:transferTime': [string]
  'update:transferRef': [string]
}>()

const todayLocal = computed(() => {
  const now = new Date()
  const year = now.getFullYear()
  const month = String(now.getMonth() + 1).padStart(2, '0')
  const day = String(now.getDate()).padStart(2, '0')
  return `${year}-${month}-${day}`
})

function pickError(...keys: string[]): string {
  for (const key of keys) {
    const val = props.errors?.[key]
    if (Array.isArray(val) && val.length > 0 && val[0]) return val[0]
    if (typeof val === 'string' && val.trim()) return val
  }
  return ''
}

const slipError = computed(() => pickError('slip'))
const dateError = computed(() => pickError('transfer_date', 'transferDate'))
const timeError = computed(() => pickError('transfer_time', 'transferTime'))
const refError = computed(() => pickError('guest_transfer_ref', 'transfer_ref', 'transferRef'))
</script>

<template>
  <div class="space-y-4">
    <div data-field="slip">
      <GuestImagePicker
        :model-value="slip"
        kind="slip"
        label="หลักฐานการโอนเงิน (สลิป)"
        :required="true"
        :error="slipError"
        :disabled="disabled"
        @update:model-value="emit('update:slip', $event)"
      />
    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
      <div data-field="transfer_date">
        <label
          for="guest-transfer-date"
          class="mb-2 block text-sm font-semibold text-gray-800 dark:text-gray-200"
        >
          วันที่โอนเงิน <span class="text-rose-500">*</span>
        </label>
        <input
          id="guest-transfer-date"
          type="date"
          :value="transferDate"
          :max="todayLocal"
          :disabled="disabled"
          class="min-h-[44px] w-full rounded-lg border bg-white px-3.5 py-2.5 text-base text-gray-900 outline-none transition focus:border-vikinger-purple focus:ring-2 focus:ring-vikinger-purple/20 disabled:cursor-not-allowed disabled:opacity-60 sm:text-sm dark:bg-vikinger-dark-200 dark:text-white"
          :class="dateError ? 'border-rose-400 dark:border-rose-500' : 'border-gray-300 dark:border-vikinger-dark-50/50'"
          @input="emit('update:transferDate', ($event.target as HTMLInputElement).value)"
        />
        <p v-if="dateError" class="mt-1.5 text-sm font-medium text-rose-600 dark:text-rose-400">
          {{ dateError }}
        </p>
      </div>

      <div data-field="transfer_time">
        <label
          for="guest-transfer-time"
          class="mb-2 block text-sm font-semibold text-gray-800 dark:text-gray-200"
        >
          เวลาที่โอนเงิน <span class="text-rose-500">*</span>
        </label>
        <input
          id="guest-transfer-time"
          type="time"
          :value="transferTime"
          :disabled="disabled"
          class="min-h-[44px] w-full rounded-lg border bg-white px-3.5 py-2.5 text-base text-gray-900 outline-none transition focus:border-vikinger-purple focus:ring-2 focus:ring-vikinger-purple/20 disabled:cursor-not-allowed disabled:opacity-60 sm:text-sm dark:bg-vikinger-dark-200 dark:text-white"
          :class="timeError ? 'border-rose-400 dark:border-rose-500' : 'border-gray-300 dark:border-vikinger-dark-50/50'"
          @input="emit('update:transferTime', ($event.target as HTMLInputElement).value)"
        />
        <p v-if="timeError" class="mt-1.5 text-sm font-medium text-rose-600 dark:text-rose-400">
          {{ timeError }}
        </p>
      </div>
    </div>

    <div data-field="guest_transfer_ref">
      <label
        for="guest-transfer-ref"
        class="mb-2 block text-sm font-semibold text-gray-800 dark:text-gray-200"
      >
        หมายเลขอ้างอิงการโอน (ไม่บังคับ)
      </label>
      <input
        id="guest-transfer-ref"
        type="text"
        maxlength="100"
        :value="transferRef"
        :disabled="disabled"
        placeholder="เช่น เลขที่รายการบนสลิป"
        class="min-h-[44px] w-full rounded-lg border bg-white px-3.5 py-2.5 text-base text-gray-900 placeholder-gray-400 outline-none transition focus:border-vikinger-purple focus:ring-2 focus:ring-vikinger-purple/20 disabled:cursor-not-allowed disabled:opacity-60 sm:text-sm dark:bg-vikinger-dark-200 dark:text-white dark:placeholder-gray-500"
        :class="refError ? 'border-rose-400 dark:border-rose-500' : 'border-gray-300 dark:border-vikinger-dark-50/50'"
        @input="emit('update:transferRef', ($event.target as HTMLInputElement).value)"
      />
      <p v-if="refError" class="mt-1.5 text-sm font-medium text-rose-600 dark:text-rose-400">
        {{ refError }}
      </p>
    </div>
  </div>
</template>
