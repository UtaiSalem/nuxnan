<script setup lang="ts">
import { Icon } from '@iconify/vue'
import type { GuestTransferAccount } from '~/composables/useGuestCampaigns'

const props = withDefaults(defineProps<{
  account: GuestTransferAccount
  amount?: number | string | null
  note?: string | null
}>(), {
  amount: null,
  note: null,
})

const copied = ref(false)
let copyTimer: ReturnType<typeof setTimeout> | null = null

const formattedAmount = computed(() => {
  if (props.amount === null || props.amount === undefined || props.amount === '') {
    return null
  }
  const num = Number(props.amount)
  if (!Number.isFinite(num)) return null
  return num.toLocaleString('th-TH', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  })
})

function fallbackCopy(text: string): boolean {
  const textarea = document.createElement('textarea')
  textarea.value = text
  textarea.setAttribute('readonly', '')
  textarea.style.position = 'fixed'
  textarea.style.left = '-9999px'
  textarea.style.top = '0'
  document.body.appendChild(textarea)
  textarea.focus()
  textarea.select()
  let ok = false
  try {
    ok = document.execCommand('copy')
  } catch {
    ok = false
  } finally {
    document.body.removeChild(textarea)
  }
  return ok
}

async function copyAccountNumber() {
  const text = props.account.account_number
  if (!text) return

  let ok = false
  if (typeof navigator !== 'undefined' && navigator.clipboard?.writeText) {
    try {
      await navigator.clipboard.writeText(text)
      ok = true
    } catch {
      ok = fallbackCopy(text)
    }
  } else {
    ok = fallbackCopy(text)
  }

  if (ok) {
    copied.value = true
    if (copyTimer) clearTimeout(copyTimer)
    copyTimer = setTimeout(() => {
      copied.value = false
    }, 2500)
  }
}

onBeforeUnmount(() => {
  if (copyTimer) clearTimeout(copyTimer)
})
</script>

<template>
  <div class="rounded-xl border border-vikinger-purple/25 bg-vikinger-purple/5 p-4 sm:p-5 dark:border-vikinger-purple/35 dark:bg-vikinger-purple/10">
    <div class="flex items-start gap-3">
      <div class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-full bg-vikinger-purple text-white shadow-sm">
        <Icon icon="heroicons:building-library" class="h-5 w-5" />
      </div>
      <div class="min-w-0 flex-1 break-words">
        <p class="text-xs font-semibold uppercase tracking-wide text-vikinger-purple dark:text-indigo-300">
          บัญชีสำหรับโอนเงิน
        </p>
        <p class="mt-0.5 text-base font-bold text-gray-900 dark:text-white">
          {{ account.bank_name }}
        </p>
      </div>
    </div>

    <div class="mt-4 space-y-3 rounded-lg bg-white p-3.5 shadow-sm dark:bg-vikinger-dark-100">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="min-w-0 flex-1 break-words">
          <p class="text-xs text-gray-500 dark:text-gray-400">เลขที่บัญชี</p>
          <p class="mt-0.5 font-mono text-lg font-bold tracking-wider text-gray-900 dark:text-white">
            {{ account.account_number }}
          </p>
        </div>

        <button
          type="button"
          class="inline-flex min-h-[44px] flex-shrink-0 items-center justify-center gap-1.5 whitespace-nowrap rounded-lg px-3.5 py-2 text-sm font-semibold transition"
          :class="
            copied
              ? 'bg-emerald-600 text-white'
              : 'bg-vikinger-purple text-white hover:bg-vikinger-purple/90'
          "
          @click="copyAccountNumber"
        >
          <Icon
            :icon="copied ? 'heroicons:clipboard-document-check' : 'heroicons:clipboard-document'"
            class="h-4 w-4 flex-shrink-0"
          />
          <span>{{ copied ? 'คัดลอกแล้ว' : 'คัดลอกเลขบัญชี' }}</span>
        </button>
      </div>

      <div class="border-t border-gray-100 pt-2.5 dark:border-vikinger-dark-50/30">
        <p class="text-xs text-gray-500 dark:text-gray-400">ชื่อบัญชี</p>
        <p class="mt-0.5 break-words text-sm font-semibold text-gray-900 dark:text-gray-100">
          {{ account.account_name }}
        </p>
      </div>

      <div
        v-if="formattedAmount !== null"
        class="flex items-center justify-between gap-3 border-t border-gray-100 pt-2.5 dark:border-vikinger-dark-50/30"
      >
        <span class="min-w-0 flex-1 break-words text-sm font-medium text-gray-600 dark:text-gray-300">
          ยอดที่ต้องโอน
        </span>
        <span class="flex-shrink-0 whitespace-nowrap text-lg font-bold text-vikinger-purple dark:text-indigo-300">
          ฿{{ formattedAmount }}
        </span>
      </div>
    </div>

    <div
      v-if="note"
      class="mt-3 flex items-start gap-2 rounded-lg bg-amber-50 px-3.5 py-2.5 text-sm text-amber-800 dark:bg-amber-950/40 dark:text-amber-200"
    >
      <Icon icon="heroicons:information-circle" class="mt-0.5 h-5 w-5 flex-shrink-0 text-amber-600 dark:text-amber-400" />
      <p class="min-w-0 flex-1 break-words">{{ note }}</p>
    </div>
  </div>
</template>
