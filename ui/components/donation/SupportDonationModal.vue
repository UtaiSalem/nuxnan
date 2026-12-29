<script setup lang="ts">
import Dialog from 'primevue/dialog'
import { useAcademyDonations } from '~/composables/useAcademyDonations'
import { useCourseDonations } from '~/composables/useCourseDonations'
import { DONATION_PP_PER_BAHT } from '~/constants/economy'
import { useAuthStore } from '~/stores/auth'

interface PendingWalletDonation {
  key: string
  payload: {
    amount: string
    purpose?: string
    anonymous: boolean
    donor_display_name?: string
  }
}

const props = defineProps<{
  visible: boolean
  scope: 'academy' | 'course'
  targetId: number
  targetName: string
  balance?: number
  initialType?: 'point' | 'cash' | 'wallet'
}>()

const emit = defineEmits<{
  'update:visible': [boolean]
  donated: [unknown]
}>()

const academyApi = useAcademyDonations()
const courseApi = useCourseDonations()
const auth = useAuthStore()

const step = ref(1)
const dialogRootRef = ref<HTMLElement | null>(null)

watch(step, async () => {
  await nextTick()
  dialogRootRef.value?.closest('.p-dialog-content')?.scrollTo({ top: 0 })
})
const type = ref<'point' | 'cash' | 'wallet'>('point')
const points = ref(props.scope === 'academy' ? 300 : 100)
const cash = ref<number | null>(null)
const walletAmount = ref<number | null>(null)
const purpose = ref('')
const anonymous = ref(false)
const displayName = ref('')
const paymentMethod = ref('bank_transfer')
const reference = ref('')
const slip = ref<File | null>(null)
const slipPreviewUrl = ref<string | null>(null)
const isDragging = ref(false)

const loading = ref(false)
const error = ref('')
const result = ref<any>(null)
const fieldErrors = ref<Record<string, string[]>>({})
const walletBalanceAfter = ref<number | null>(null)
const pendingWallet = ref<PendingWalletDonation | null>(null)
const isPendingRecovery = ref(false)
const restoredPending = ref(false)

// The /api/me UserResource exposes the spendable balance as `points` (mapped
// from the users.pp column); keep `pp` as a fallback for any runtime-written value.
const userBalance = computed(() => props.balance ?? auth.user?.points ?? auth.user?.pp ?? 0)
const canUseWallet = computed(() => props.scope === 'course' && auth.isAuthenticated)
const walletBalance = computed(() => Number(auth.user?.wallet) || 0)
const walletPoints = computed(() => Math.round((walletAmount.value || 0) * DONATION_PP_PER_BAHT))
const isWalletInsufficient = computed(() => (walletAmount.value !== null && walletAmount.value > walletBalance.value) || walletBalance.value < 1)

function formatBaht(value: number): string {
  return value.toLocaleString('th-TH', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  })
}

function generateIdempotencyKey(): string {
  if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
    return crypto.randomUUID()
  }
  return `${Date.now()}-${Math.random().toString(36).slice(2)}-${Math.random().toString(36).slice(2)}`
}

function pendingStorageKey(): string | null {
  const userId = auth.user?.id
  if (!userId) return null
  return `wallet-donation:${userId}:${props.targetId}`
}

function readPending(): PendingWalletDonation | null {
  if (!import.meta.client) return null
  const storageKey = pendingStorageKey()
  if (!storageKey) return null
  try {
    const raw = sessionStorage.getItem(storageKey)
    if (!raw) return null
    const parsed = JSON.parse(raw)
    if (parsed && typeof parsed.key === 'string' && parsed.payload && typeof parsed.payload.amount === 'string') {
      return parsed as PendingWalletDonation
    }
    return null
  } catch {
    return null
  }
}

function savePending(entry: PendingWalletDonation) {
  pendingWallet.value = entry
  if (!import.meta.client) return
  const storageKey = pendingStorageKey()
  if (!storageKey) return
  try {
    sessionStorage.setItem(storageKey, JSON.stringify(entry))
  } catch {
    // ignore storage errors
  }
}

function clearPending() {
  pendingWallet.value = null
  isPendingRecovery.value = false
  restoredPending.value = false
  if (!import.meta.client) return
  const storageKey = pendingStorageKey()
  if (!storageKey) return
  try {
    sessionStorage.removeItem(storageKey)
  } catch {
    // ignore storage errors
  }
}

function restorePendingIfAny(): boolean {
  if (!canUseWallet.value) return false
  const existing = readPending()
  if (!existing) return false
  pendingWallet.value = existing
  isPendingRecovery.value = true
  restoredPending.value = true
  type.value = 'wallet'
  const parsedAmount = Number(existing.payload.amount)
  walletAmount.value = Number.isFinite(parsedAmount) ? parsedAmount : null
  purpose.value = existing.payload.purpose ?? ''
  anonymous.value = Boolean(existing.payload.anonymous)
  displayName.value = existing.payload.donor_display_name ?? ''
  step.value = 4
  return true
}

function handleVisibleChange(val: boolean) {
  if (loading.value && !val) return
  emit('update:visible', val)
}

function cancelPendingAndReset() {
  if (loading.value) return
  clearPending()
  reset()
}

const pointPresets = computed(() => props.scope === 'academy' ? [300, 500, 1000, 2500, 5000] : [50, 100, 300, 500, 1000, 2500])
const cashPresets = [50, 100, 300, 500, 1000, 2000]
const messagePresets = [
  'ขอเป็นกำลังใจให้โรงเรียนและคณะครูครับ 💖',
  'สนับสนุนการเรียนรู้และพัฒนาหลักสูตรใหม่ 🚀',
  'ร่วมสร้างโอกาสทางการศึกษาให้กับผู้เรียนทุกคน 🌟',
]

const stepsList = [
  { id: 1, title: 'เลือกวิธี', icon: '⚡' },
  { id: 2, title: 'ระบุจำนวน', icon: '💰' },
  { id: 3, title: 'ข้อความ', icon: '✍️' },
  { id: 4, title: 'ยืนยัน', icon: '🛡️' },
]

function reset() {
  step.value = 1
  const nextType = props.initialType ?? 'point'
  type.value = nextType === 'wallet' && !canUseWallet.value ? 'cash' : nextType
  points.value = props.scope === 'academy' ? 300 : 100
  cash.value = null
  walletAmount.value = null
  purpose.value = ''
  anonymous.value = false
  displayName.value = auth.user?.name || ''
  paymentMethod.value = 'bank_transfer'
  reference.value = ''
  slip.value = null
  if (slipPreviewUrl.value) {
    URL.revokeObjectURL(slipPreviewUrl.value)
    slipPreviewUrl.value = null
  }
  loading.value = false
  error.value = ''
  result.value = null
  fieldErrors.value = {}
  walletBalanceAfter.value = null
  pendingWallet.value = null
  isPendingRecovery.value = false
  restoredPending.value = false
}

watch(() => props.visible, value => {
  if (!value) return
  reset()
  if (canUseWallet.value) {
    const hadUser = Boolean(auth.user?.id)
    restorePendingIfAny()
    if (import.meta.client) {
      auth.fetchUser()
        .then(() => {
          if (!pendingWallet.value && !displayName.value && auth.user?.name) {
            displayName.value = auth.user.name
          }
          if (!hadUser && props.visible && !pendingWallet.value && step.value === 1) {
            restorePendingIfAny()
          }
        })
        .catch(() => {})
    }
  }
}, { immediate: true })

onUnmounted(() => {
  if (slipPreviewUrl.value) {
    URL.revokeObjectURL(slipPreviewUrl.value)
  }
})

function setSlipFile(file: File) {
  if (file.size > 5 * 1024 * 1024) {
    error.value = 'ไฟล์สลิปต้องมีขนาดไม่เกิน 5MB'
    return
  }
  slip.value = file
  error.value = ''
  if (file.type.startsWith('image/')) {
    if (slipPreviewUrl.value) URL.revokeObjectURL(slipPreviewUrl.value)
    slipPreviewUrl.value = URL.createObjectURL(file)
  } else {
    slipPreviewUrl.value = null
  }
}

function chooseFile(event: Event) {
  const file = (event.target as HTMLInputElement).files?.[0]
  if (file) setSlipFile(file)
}

function handleDrop(event: DragEvent) {
  isDragging.value = false
  const file = event.dataTransfer?.files?.[0]
  if (file) setSlipFile(file)
}

function removeSlip() {
  slip.value = null
  if (slipPreviewUrl.value) {
    URL.revokeObjectURL(slipPreviewUrl.value)
    slipPreviewUrl.value = null
  }
}

function validateStep2(): boolean {
  error.value = ''
  if (type.value === 'point') {
    if (!points.value || points.value < 1) {
      error.value = 'กรุณาระบุจำนวนแต้มที่ถูกต้อง'
      return false
    }
    if (points.value > userBalance.value) {
      error.value = `แต้มสะสมของคุณไม่พอ (คงเหลือ ${userBalance.value.toLocaleString()} แต้ม)`
      return false
    }
  } else if (type.value === 'wallet') {
    const amt = walletAmount.value
    if (amt === null || amt === undefined || Number.isNaN(amt) || amt < 1) {
      error.value = 'กรุณาระบุจำนวนเงินอย่างน้อย 1 บาท'
      return false
    }
    if (amt > 1_000_000) {
      error.value = 'จำนวนเงินต้องไม่เกิน 1,000,000 บาท'
      return false
    }
    if (Math.abs(Math.round(amt * 100) - amt * 100) > 1e-6) {
      error.value = 'กรุณาระบุทศนิยมไม่เกิน 2 ตำแหน่ง'
      return false
    }
    if (amt > walletBalance.value) {
      error.value = 'ยอดเงินใน Wallet ไม่เพียงพอ'
      return false
    }
  } else {
    if (!cash.value || cash.value < 1) {
      error.value = 'กรุณาระบุจำนวนเงินอย่างน้อย 1 บาท'
      return false
    }
    if (!slip.value) {
      error.value = 'กรุณาแนบไฟล์สลิปการโอนเงินเพื่อดำเนินการต่อ'
      return false
    }
  }
  return true
}

function goNextStep() {
  if (step.value === 2 && !validateStep2()) return
  if (step.value < 4) {
    step.value++
  }
}

function goPrevStep() {
  if (loading.value || isPendingRecovery.value) return
  if (step.value > 1 && step.value < 5) {
    error.value = ''
    step.value--
  }
}

async function submit() {
  loading.value = true
  error.value = ''
  fieldErrors.value = {}
  const isRetry = pendingWallet.value !== null
  try {
    let response: any
    if (type.value === 'point') {
      const payload = {
        points_amount: points.value,
        purpose: purpose.value || undefined,
        anonymous: anonymous.value,
        donor_display_name: displayName.value || undefined,
      }
      response = props.scope === 'academy'
        ? await academyApi.sendPointDonation(props.targetId, payload)
        : await courseApi.sendPointDonation(props.targetId, payload)
    } else if (type.value === 'wallet') {
      if (!pendingWallet.value && readPending()) {
        restorePendingIfAny()
        return
      }
      const existing = pendingWallet.value
      if (!existing && (!walletAmount.value || walletAmount.value < 1)) {
        error.value = 'กรุณาระบุจำนวนเงินอย่างน้อย 1 บาท'
        return
      }
      const entry: PendingWalletDonation = existing ?? {
        key: generateIdempotencyKey(),
        payload: {
          amount: Number(walletAmount.value).toFixed(2),
          purpose: purpose.value || undefined,
          anonymous: anonymous.value,
          donor_display_name: displayName.value || undefined,
        },
      }
      savePending(entry)
      response = await courseApi.sendWalletDonation(props.targetId, entry.payload, entry.key)
      clearPending()
      if (response?.wallet_balance !== undefined && response?.wallet_balance !== null) {
        const nextBalance = Number(response.wallet_balance)
        if (Number.isFinite(nextBalance)) {
          auth.setWallet(nextBalance)
          walletBalanceAfter.value = nextBalance
        }
      }
    } else {
      if (!cash.value || cash.value < 1) throw new Error('กรุณาระบุจำนวนเงิน')
      if (!slip.value) throw new Error('กรุณาแนบสลิปการโอนเงิน')
      const form = new FormData()
      form.append('cash_amount', String(cash.value))
      form.append('slip', slip.value)
      form.append('payment_method', paymentMethod.value)
      if (reference.value) form.append('payment_reference', reference.value)
      if (purpose.value) form.append('purpose', purpose.value)
      // Multipart form values are strings; Laravel's `boolean` rule rejects
      // "true"/"false" but accepts "1"/"0".
      form.append('anonymous', anonymous.value ? '1' : '0')
      if (displayName.value) form.append('donor_display_name', displayName.value)
      response = props.scope === 'academy'
        ? await academyApi.sendCashDonation(props.targetId, form)
        : await courseApi.sendCashDonation(props.targetId, form)
    }
    result.value = response?.data || response
    step.value = 5
    emit('donated', result.value)
  } catch (e: any) {
    const status = typeof e?.status === 'number' ? e.status : (typeof e?.statusCode === 'number' ? e.statusCode : undefined)
    if (type.value === 'wallet') {
      const settled = status !== undefined && status >= 400 && status < 500 && status !== 408 && (!isRetry || [403, 404, 409, 422].includes(status))
      if (settled) {
        clearPending()
        if (status === 422) {
          auth.fetchUser().catch(() => {})
          const errors = e?.data?.errors
          const msgs = errors && typeof errors === 'object'
            ? Object.values(errors).flat().filter((m): m is string => typeof m === 'string' && m.length > 0)
            : []
          error.value = msgs.length > 0
            ? msgs.join(' · ')
            : (e?.data?.message || e?.message || 'ไม่สามารถส่งคำขอสนับสนุนได้')
        } else {
          error.value = e?.data?.message || e?.message || 'ไม่สามารถส่งคำขอสนับสนุนได้'
        }
      } else {
        isPendingRecovery.value = true
        error.value = status === 429
          ? 'ส่งคำขอถี่เกินไป กรุณารอสักครู่แล้วกดยืนยันอีกครั้ง ระบบจะไม่หักเงินซ้ำ'
          : 'ยังไม่ทราบผลการชำระเงิน กรุณากดยืนยันอีกครั้ง ระบบจะไม่หักเงินซ้ำ'
      }
    } else if (status === 422) {
      const errors = e?.data?.errors
      if (errors && Object.keys(errors).length > 0) {
        fieldErrors.value = errors
      } else {
        error.value = e?.data?.message || e?.message || 'ไม่สามารถส่งคำขอสนับสนุนได้'
      }
    } else {
      error.value = e?.data?.message || e?.message || 'ไม่สามารถส่งคำขอสนับสนุนได้'
    }
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <Dialog
    :visible="visible"
    modal
    appendTo="body"
    maskClass="support-donation-dialog-mask"
    :autoZIndex="true"
    :baseZIndex="2000"
    :draggable="false"
    :dismissableMask="!loading"
    :closeOnEscape="!loading"
    :showHeader="false"
    :style="{ width: 'min(94vw, 34rem)' }"
    class="support-donation-dialog border-0 shadow-2xl overflow-hidden rounded-3xl"
    @update:visible="handleVisibleChange"
  >
    <div ref="dialogRootRef" class="relative overflow-hidden bg-slate-900 text-slate-100 rounded-3xl selection:bg-indigo-500 selection:text-white">
      <!-- Decorative background glow -->
      <div class="pointer-events-none absolute -right-16 -top-16 h-56 w-56 rounded-full bg-gradient-to-br from-indigo-500/20 via-purple-500/20 to-pink-500/0 blur-3xl" />
      <div class="pointer-events-none absolute -bottom-16 -left-16 h-56 w-56 rounded-full bg-gradient-to-tr from-amber-500/15 via-emerald-500/15 to-transparent blur-3xl" />

      <!-- Top Header Bar -->
      <div class="relative border-b border-slate-800/80 px-6 py-4 bg-slate-900/90 backdrop-blur-md">
        <div class="flex items-center justify-between">
          <div class="flex items-center gap-3 min-w-0 flex-1">
            <button
              v-if="step > 1 && step < 5 && !isPendingRecovery"
              type="button"
              :disabled="loading"
              class="flex h-11 w-11 sm:h-9 sm:w-9 flex-shrink-0 items-center justify-center rounded-xl bg-slate-800/80 text-slate-300 hover:bg-slate-700 hover:text-white disabled:opacity-50 disabled:cursor-not-allowed transition"
              title="ย้อนกลับ"
              @click="goPrevStep"
            >
              <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M15 19l-7-7 7-7" />
              </svg>
            </button>
            <div class="flex items-center gap-2 min-w-0 flex-1">
              <span class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-2xl bg-gradient-to-tr from-amber-500 to-indigo-600 shadow-md shadow-indigo-500/20 text-lg">
                {{ scope === 'academy' ? '🏫' : '📚' }}
              </span>
              <div class="min-w-0 flex-1">
                <span class="text-[11px] font-semibold uppercase tracking-wider text-indigo-400">
                  สนับสนุน{{ scope === 'academy' ? 'โรงเรียน' : 'คอร์สเรียน' }}
                </span>
                <h2 class="text-base font-bold text-white line-clamp-1 max-w-[200px] sm:max-w-[260px]">
                  {{ targetName }}
                </h2>
              </div>
            </div>
          </div>

          <button
            type="button"
            :disabled="loading"
            class="flex h-11 w-11 sm:h-9 sm:w-9 flex-shrink-0 items-center justify-center rounded-xl bg-slate-800/60 text-slate-400 hover:bg-slate-700 hover:text-white disabled:opacity-50 disabled:cursor-not-allowed transition"
            @click="handleVisibleChange(false)"
          >
            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
            </svg>
          </button>
        </div>

        <!-- Step Indicator Bar -->
        <div v-if="step < 5" class="mt-4 flex items-center justify-between gap-1 sm:gap-2 px-1">
          <template v-for="(s, idx) in stepsList" :key="s.id">
            <div
              class="flex flex-1 items-center gap-1.5 rounded-xl px-2 py-1.5 transition-all duration-300"
              :class="[
                step === s.id
                  ? 'bg-gradient-to-r from-indigo-600/30 to-purple-600/30 border border-indigo-500/50 text-white'
                  : step > s.id
                    ? 'text-emerald-400 font-medium'
                    : 'text-slate-500'
              ]"
            >
              <div
                class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs font-bold transition"
                :class="[
                  step === s.id
                    ? 'bg-indigo-500 text-white shadow-sm shadow-indigo-500/50'
                    : step > s.id
                      ? 'bg-emerald-500/20 text-emerald-400 border border-emerald-500/40'
                      : 'bg-slate-800 text-slate-400'
                ]"
              >
                <span v-if="step > s.id">✓</span>
                <span v-else>{{ s.id }}</span>
              </div>
              <span class="text-xs font-semibold hidden sm:inline truncate">{{ s.title }}</span>
            </div>
            <div v-if="idx < stepsList.length - 1" class="h-0.5 w-2 bg-slate-800 shrink-0" />
          </template>
        </div>
      </div>

      <!-- Main Step Contents -->
      <div class="p-6 space-y-6">
        <!-- STEP 1: Choose Type -->
        <div v-if="step === 1" class="space-y-5 animate-fadeIn">
          <div class="text-center sm:text-left space-y-1">
            <h3 class="text-xl font-black text-white tracking-tight">เลือกรูปแบบการสนับสนุน</h3>
            <p class="text-sm text-slate-400">เลือกวิธีส่งมอบกำลังใจและสนับสนุนการเรียนรู้ที่คุณสะดวก</p>
          </div>

          <div class="grid gap-3 sm:grid-cols-2">
            <!-- Points option -->
            <button
              type="button"
              class="group relative flex min-h-[44px] flex-row items-center gap-3 rounded-2xl border p-3 text-left transition-all duration-200 sm:flex-col sm:items-stretch sm:justify-between sm:gap-0 sm:p-4"
              :class="[
                type === 'point'
                  ? 'border-amber-500/80 bg-gradient-to-br from-amber-500/15 via-indigo-900/30 to-slate-900 shadow-lg shadow-amber-500/10 ring-1 ring-amber-500/50'
                  : 'border-slate-800 bg-slate-800/40 hover:border-slate-700 hover:bg-slate-800/80'
              ]"
              @click="type = 'point'"
            >
              <div class="contents sm:flex sm:w-full sm:items-start sm:justify-between">
                <div class="order-1 flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-2xl bg-gradient-to-tr from-amber-500 to-yellow-400 text-xl shadow-md shadow-amber-500/20 group-hover:scale-105 transition-transform sm:order-none sm:h-12 sm:w-12 sm:text-2xl">
                  💎
                </div>
                <span
                  class="order-3 h-5 w-5 flex-shrink-0 rounded-full border flex items-center justify-center transition sm:order-none"
                  :class="type === 'point' ? 'border-amber-400 bg-amber-400 text-slate-950 font-bold text-xs' : 'border-slate-600'"
                >
                  <span v-if="type === 'point'">✓</span>
                </span>
              </div>
              <div class="order-2 min-w-0 flex-1 mt-0 space-y-1 sm:order-none sm:mt-4">
                <div class="flex items-center gap-1.5">
                  <h4 class="font-bold text-white text-base">สนับสนุนด้วยแต้ม</h4>
                  <span class="rounded-full bg-amber-500/20 px-2 py-0.5 text-[10px] font-bold text-amber-300 border border-amber-500/30">ยอดนิยม</span>
                </div>
                <p class="text-xs text-slate-400 leading-relaxed">ใช้แต้มสะสมในระบบ ส่งกำลังใจได้ทันทีโดยไม่ต้องโอนเงิน</p>
                <div class="mt-1.5 sm:mt-3 inline-flex items-center gap-1 text-[11px] font-semibold text-amber-400 bg-amber-500/10 rounded-lg px-2 py-1 border border-amber-500/20">
                  <span>คงเหลือ:</span>
                  <span class="font-bold text-white">{{ userBalance.toLocaleString() }}</span>
                  <span>แต้ม</span>
                </div>
              </div>
            </button>

            <!-- Cash option -->
            <button
              type="button"
              class="group relative flex min-h-[44px] flex-row items-center gap-3 rounded-2xl border p-3 text-left transition-all duration-200 sm:flex-col sm:items-stretch sm:justify-between sm:gap-0 sm:p-4"
              :class="[
                type === 'cash'
                  ? 'border-indigo-500/80 bg-gradient-to-br from-indigo-500/15 via-purple-900/30 to-slate-900 shadow-lg shadow-indigo-500/10 ring-1 ring-indigo-500/50'
                  : 'border-slate-800 bg-slate-800/40 hover:border-slate-700 hover:bg-slate-800/80'
              ]"
              @click="type = 'cash'"
            >
              <div class="contents sm:flex sm:w-full sm:items-start sm:justify-between">
                <div class="order-1 flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-2xl bg-gradient-to-tr from-emerald-500 to-teal-400 text-xl shadow-md shadow-emerald-500/20 group-hover:scale-105 transition-transform sm:order-none sm:h-12 sm:w-12 sm:text-2xl">
                  💵
                </div>
                <span
                  class="order-3 h-5 w-5 flex-shrink-0 rounded-full border flex items-center justify-center transition sm:order-none"
                  :class="type === 'cash' ? 'border-indigo-400 bg-indigo-400 text-slate-950 font-bold text-xs' : 'border-slate-600'"
                >
                  <span v-if="type === 'cash'">✓</span>
                </span>
              </div>
              <div class="order-2 min-w-0 flex-1 mt-0 space-y-1 sm:order-none sm:mt-4">
                <h4 class="font-bold text-white text-base">สนับสนุนด้วยเงินโอน</h4>
                <p class="text-xs text-slate-400 leading-relaxed">โอนผ่านธนาคารหรือพร้อมเพย์ พร้อมแนบสลิปเพื่อยืนยันรายการ</p>
                <div class="mt-1.5 sm:mt-3 inline-flex items-center gap-1 text-[11px] font-semibold text-emerald-400 bg-emerald-500/10 rounded-lg px-2 py-1 border border-emerald-500/20">
                  <span>พร้อมเพย์ / สแกน QR</span>
                </div>
              </div>
            </button>

            <!-- Wallet option -->
            <button
              v-if="canUseWallet"
              type="button"
              class="group relative flex min-h-[44px] flex-row items-center gap-3 rounded-2xl border p-3 text-left transition-all duration-200 sm:col-span-2 sm:flex-col sm:items-stretch sm:justify-between sm:gap-0 sm:p-4"
              :class="[
                type === 'wallet'
                  ? 'border-sky-500/80 bg-gradient-to-br from-sky-500/15 via-cyan-900/30 to-slate-900 shadow-lg shadow-sky-500/10 ring-1 ring-sky-500/50'
                  : 'border-slate-800 bg-slate-800/40 hover:border-slate-700 hover:bg-slate-800/80'
              ]"
              @click="type = 'wallet'"
            >
              <div class="contents sm:flex sm:w-full sm:items-start sm:justify-between">
                <div class="order-1 flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-2xl bg-gradient-to-tr from-sky-500 to-cyan-400 text-xl shadow-md shadow-sky-500/20 group-hover:scale-105 transition-transform sm:order-none sm:h-12 sm:w-12 sm:text-2xl">
                  👛
                </div>
                <span
                  class="order-3 h-5 w-5 flex-shrink-0 rounded-full border flex items-center justify-center transition sm:order-none"
                  :class="type === 'wallet' ? 'border-sky-400 bg-sky-400 text-slate-950 font-bold text-xs' : 'border-slate-600'"
                >
                  <span v-if="type === 'wallet'">✓</span>
                </span>
              </div>
              <div class="order-2 min-w-0 flex-1 mt-0 space-y-1 sm:order-none sm:mt-4">
                <h4 class="font-bold text-white text-base">จ่ายด้วย Wallet</h4>
                <p class="text-xs text-slate-400 leading-relaxed break-words">หักจากกระเป๋าเงินของคุณ เข้ากองทุนรายวิชาทันที ไม่ต้องแนบสลิป</p>
                <div class="mt-1.5 sm:mt-3 inline-flex items-center gap-1 text-[11px] font-semibold text-sky-400 bg-sky-500/10 rounded-lg px-2 py-1 border border-sky-500/20">
                  <span>คงเหลือ:</span>
                  <span class="font-bold text-white whitespace-nowrap">฿{{ formatBaht(walletBalance) }}</span>
                </div>
              </div>
            </button>
          </div>

          <button
            type="button"
            class="mt-2 w-full rounded-2xl bg-gradient-to-r from-indigo-600 via-indigo-500 to-purple-600 p-3.5 font-bold text-white shadow-lg shadow-indigo-600/30 hover:brightness-110 active:scale-[0.99] transition"
            @click="step = 2"
          >
            ถัดไป: ระบุจำนวน
          </button>
        </div>

        <!-- STEP 2: Amount & Details -->
        <div v-else-if="step === 2" class="space-y-5 animate-fadeIn">
          <!-- Point Amount Section -->
          <div v-if="type === 'point'" class="space-y-4">
            <div class="flex items-center justify-between">
              <label class="block text-sm font-bold text-white">ระบุจำนวนแต้มที่ต้องการมอบให้</label>
              <span class="text-xs text-slate-400">คงเหลือ: <strong class="text-amber-400 font-bold">{{ userBalance.toLocaleString() }}</strong> แต้ม</span>
            </div>

            <!-- Main Input Field -->
            <div class="relative">
              <input
                v-model.number="points"
                type="number"
                min="1"
                placeholder="ระบุจำนวนแต้ม"
                class="w-full rounded-2xl border border-slate-700 bg-slate-950/80 px-4 py-3.5 pl-12 text-2xl font-black text-amber-400 placeholder-slate-600 focus:border-amber-500 focus:outline-none focus:ring-2 focus:ring-amber-500/20"
              />
              <span class="absolute left-4 top-1/2 -translate-y-1/2 text-2xl">💎</span>
              <span class="absolute right-4 top-1/2 -translate-y-1/2 text-xs font-bold text-slate-400 uppercase tracking-wider">แต้ม</span>
            </div>
                  <p v-if="scope === 'academy'" class="text-xs font-semibold text-amber-400">บริจาคเท่าไหร่ก็ได้ ระบบจะแบ่งสัดส่วนให้อัตโนมัติ</p>

            <!-- Quick Presets -->
            <div class="space-y-1.5">
              <span class="text-[11px] font-semibold text-slate-400">กดเลือกจำนวนด่วน:</span>
              <div class="flex flex-wrap gap-2">
                <button
                  v-for="p in pointPresets"
                  :key="p"
                  type="button"
                  class="min-h-[44px] sm:min-h-0 rounded-xl border px-3 py-1.5 text-xs font-bold transition"
                  :class="[
                    points === p
                      ? 'border-amber-400 bg-amber-500/20 text-amber-300'
                      : 'border-slate-800 bg-slate-800/60 text-slate-300 hover:border-slate-700 hover:bg-slate-800'
                  ]"
                  @click="points = p"
                >
                  +{{ p.toLocaleString() }}
                </button>
                <button
                  type="button"
                  class="min-h-[44px] sm:min-h-0 rounded-xl border border-amber-500/40 bg-amber-500/10 px-3 py-1.5 text-xs font-bold text-amber-400 hover:bg-amber-500/20 transition"
                  @click="points = userBalance"
                >
                  แต้มทั้งหมด
                </button>
              </div>
            </div>
          </div>

          <!-- Wallet Amount Section -->
          <div v-else-if="type === 'wallet'" class="space-y-4">
            <div class="flex items-center justify-between gap-2">
              <label class="min-w-0 flex-1 break-words text-sm font-bold text-white">ระบุจำนวนเงินจาก Wallet (บาท)</label>
              <span class="flex-shrink-0 whitespace-nowrap text-xs text-slate-400">
                คงเหลือ: <strong class="text-sky-400 font-bold">฿{{ formatBaht(walletBalance) }}</strong>
              </span>
            </div>

            <div class="relative">
              <input
                v-model.number="walletAmount"
                type="number"
                min="1"
                max="1000000"
                step="0.01"
                placeholder="0.00"
                class="w-full rounded-2xl border border-slate-700 bg-slate-950/80 px-4 py-3.5 pl-12 pr-14 text-2xl font-black text-sky-400 placeholder-slate-600 focus:border-sky-500 focus:outline-none focus:ring-2 focus:ring-sky-500/20"
              />
              <span class="absolute left-4 top-1/2 -translate-y-1/2 text-xl font-bold text-sky-400">฿</span>
              <span class="absolute right-4 top-1/2 -translate-y-1/2 text-xs font-bold text-slate-400 uppercase tracking-wider">บาท</span>
            </div>

            <div class="rounded-xl border border-sky-500/20 bg-sky-500/10 px-3 py-2 text-xs text-sky-300 break-words">
              เข้ากองทุน <strong class="font-bold text-white">{{ walletPoints.toLocaleString() }}</strong> แต้ม (1 บาท = {{ DONATION_PP_PER_BAHT.toLocaleString() }} แต้ม)
            </div>

            <!-- Quick Presets for Wallet -->
            <div class="flex flex-wrap gap-2">
              <button
                v-for="c in cashPresets"
                :key="c"
                type="button"
                class="min-h-[44px] sm:min-h-0 rounded-xl border px-3 py-1.5 text-xs font-bold transition"
                :class="[
                  walletAmount === c
                    ? 'border-sky-400 bg-sky-500/20 text-sky-300'
                    : 'border-slate-800 bg-slate-800/60 text-slate-300 hover:border-slate-700 hover:bg-slate-800'
                ]"
                @click="walletAmount = c"
              >
                ฿{{ c.toLocaleString() }}
              </button>
            </div>

            <!-- Insufficient Balance Warning -->
            <div
              v-if="isWalletInsufficient"
              class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between rounded-xl border border-rose-500/30 bg-rose-500/10 p-3 text-xs"
            >
              <span class="min-w-0 flex-1 break-words font-semibold text-rose-400">
                ยอดเงินใน Wallet ไม่เพียงพอ (คงเหลือ ฿{{ formatBaht(walletBalance) }})
              </span>
              <NuxtLink
                to="/earn/wallet"
                class="inline-flex min-h-[44px] sm:min-h-0 flex-shrink-0 items-center justify-center whitespace-nowrap rounded-xl border border-sky-400/40 bg-sky-500/20 px-3 py-2 sm:py-1.5 text-xs font-bold text-sky-300 hover:bg-sky-500/30 hover:text-white transition"
                @click="handleVisibleChange(false)"
              >
                เติมเงิน Wallet
              </NuxtLink>
            </div>
          </div>

          <!-- Cash Amount & Slip Section -->
          <div v-else class="space-y-4">
            <div>
              <label class="block text-sm font-bold text-white mb-2">ระบุจำนวนเงิน (บาท)</label>
              <div class="relative">
                <input
                  v-model.number="cash"
                  type="number"
                  min="1"
                  step="any"
                  placeholder="0.00"
                  class="w-full rounded-2xl border border-slate-700 bg-slate-950/80 px-4 py-3.5 pl-12 text-2xl font-black text-emerald-400 placeholder-slate-600 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/20"
                />
                <span class="absolute left-4 top-1/2 -translate-y-1/2 text-xl font-bold text-emerald-400">฿</span>
                <span class="absolute right-4 top-1/2 -translate-y-1/2 text-xs font-bold text-slate-400 uppercase tracking-wider">บาท</span>
              </div>
            </div>

            <!-- Quick Presets for Cash -->
            <div class="flex flex-wrap gap-2">
              <button
                v-for="c in cashPresets"
                :key="c"
                type="button"
                class="min-h-[44px] sm:min-h-0 rounded-xl border px-3 py-1.5 text-xs font-bold transition"
                :class="[
                  cash === c
                    ? 'border-emerald-400 bg-emerald-500/20 text-emerald-300'
                    : 'border-slate-800 bg-slate-800/60 text-slate-300 hover:border-slate-700 hover:bg-slate-800'
                ]"
                @click="cash = c"
              >
                ฿{{ c.toLocaleString() }}
              </button>
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
              <div>
                <label class="block text-xs font-semibold text-slate-300 mb-1">ช่องทางชำระเงิน</label>
                <select
                  v-model="paymentMethod"
                  class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3 py-2.5 text-xs text-white focus:border-indigo-500 focus:outline-none"
                >
                  <option value="bank_transfer">โอนเงินผ่านธนาคาร</option>
                  <option value="promptpay">พร้อมเพย์ (PromptPay)</option>
                </select>
              </div>
              <div>
                <label class="block text-xs font-semibold text-slate-300 mb-1">หมายเลขอ้างอิง (ถ้ามี)</label>
                <input
                  v-model="reference"
                  placeholder="เช่น เลขอ้างอิงธนาคาร"
                  class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3 py-2.5 text-xs text-white placeholder-slate-600 focus:border-indigo-500 focus:outline-none"
                />
              </div>
            </div>

            <!-- Slip Drag & Drop Area -->
            <div>
              <label class="block text-xs font-semibold text-slate-300 mb-1">
                แนบสลิปการโอนเงิน <span class="text-rose-400">*</span>
              </label>

              <!-- Uploaded Preview -->
              <div v-if="slip" class="relative flex items-center justify-between rounded-2xl border border-emerald-500/40 bg-emerald-500/10 p-3">
                <div class="flex items-center gap-3">
                  <img
                    v-if="slipPreviewUrl"
                    :src="slipPreviewUrl"
                    alt="Slip Preview"
                    class="h-12 w-12 rounded-xl object-cover border border-emerald-500/30"
                  />
                  <div v-else class="flex h-12 w-12 items-center justify-center rounded-xl bg-emerald-500/20 text-emerald-400 font-bold text-xs">
                    📄 PDF
                  </div>
                  <div class="space-y-0.5">
                    <p class="text-xs font-bold text-white line-clamp-1 max-w-[180px] sm:max-w-[220px]">
                      {{ slip.name }}
                    </p>
                    <p class="text-[11px] text-emerald-300">
                      {{ (slip.size / (1024 * 1024)).toFixed(2) }} MB • พร้อมส่ง
                    </p>
                  </div>
                </div>
                <button
                  type="button"
                  class="flex h-8 w-8 items-center justify-center rounded-xl bg-slate-900/80 text-slate-400 hover:bg-rose-500/20 hover:text-rose-400 transition"
                  title="ยกเลิกไฟล์"
                  @click="removeSlip"
                >
                  ✕
                </button>
              </div>

              <!-- Dropzone -->
              <div
                v-else
                class="group relative flex flex-col items-center justify-center rounded-2xl border-2 border-dashed p-5 text-center cursor-pointer transition"
                :class="[
                  isDragging
                    ? 'border-indigo-500 bg-indigo-500/10'
                    : 'border-slate-700 bg-slate-950/40 hover:border-slate-600 hover:bg-slate-950/80'
                ]"
                @dragover.prevent="isDragging = true"
                @dragleave.prevent="isDragging = false"
                @drop.prevent="handleDrop"
              >
                <input
                  type="file"
                  accept="image/*,.pdf,application/pdf"
                  class="absolute inset-0 opacity-0 cursor-pointer w-full h-full"
                  @change="chooseFile"
                />
                <div class="flex h-10 w-10 items-center justify-center rounded-full bg-slate-800 text-slate-300 group-hover:scale-110 transition">
                  📥
                </div>
                <p class="mt-2 text-xs font-bold text-slate-200">ลากไฟล์สลิปมาวางที่นี่ หรือคลิกเพื่อเลือกไฟล์</p>
                <p class="mt-0.5 text-[11px] text-slate-400">รองรับภาพ PNG, JPG, WEBP หรือ PDF (ไม่เกิน 5MB)</p>
              </div>
            </div>
          </div>

          <p v-if="error" class="text-xs font-semibold text-rose-400 bg-rose-500/10 border border-rose-500/20 p-3 rounded-xl">
            ⚠️ {{ error }}
          </p>

          <div class="flex gap-3">
            <button
              type="button"
              class="w-1/3 rounded-2xl border border-slate-700 bg-slate-800 py-3 font-semibold text-slate-300 hover:bg-slate-700 transition"
              @click="step = 1"
            >
              ย้อนกลับ
            </button>
            <button
              type="button"
              class="w-2/3 rounded-2xl bg-gradient-to-r from-indigo-600 via-indigo-500 to-purple-600 py-3 font-bold text-white shadow-lg shadow-indigo-600/30 hover:brightness-110 active:scale-[0.99] transition"
              :disabled="type === 'point' && points < 1"
              @click="goNextStep"
            >
              ถัดไป: ข้อความให้กำลังใจ
            </button>
          </div>
        </div>

        <!-- STEP 3: Message & Donor Profile -->
        <div v-else-if="step === 3" class="space-y-5 animate-fadeIn">
          <div class="space-y-1">
            <h3 class="text-lg font-bold text-white">ข้อความส่งต่อความรู้สึก</h3>
            <p class="text-xs text-slate-400">เขียนข้อความให้กำลังใจ หรือเลือกข้อความสำเร็จรูป</p>
          </div>

          <!-- Presets -->
          <div class="flex flex-wrap gap-1.5">
            <button
              v-for="msg in messagePresets"
              :key="msg"
              type="button"
              class="min-h-[44px] sm:min-h-0 rounded-xl border border-slate-800 bg-slate-800/60 px-3 py-1.5 text-xs font-medium text-slate-300 hover:border-indigo-500/50 hover:bg-slate-800 hover:text-white transition text-left"
              @click="purpose = msg"
            >
              {{ msg }}
            </button>
          </div>

          <textarea
            v-model="purpose"
            maxlength="500"
            rows="3"
            placeholder="เขียนข้อความหรือระบุวัตถุประสงค์การสนับสนุน..."
            class="w-full rounded-2xl border border-slate-700 bg-slate-950 px-4 py-3 text-xs text-white placeholder-slate-600 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20"
          />

          <!-- Identity Settings -->
          <div class="rounded-2xl border border-slate-800 bg-slate-800/40 p-4 space-y-3">
            <div class="flex items-center justify-between">
              <div>
                <h4 class="text-xs font-bold text-white">การแสดงตนของผู้สนับสนุน</h4>
                <p class="text-[11px] text-slate-400">ซ่อนชื่อของคุณบนบอร์ดผู้สนับสนุนสาธารณะ</p>
              </div>
              <label class="relative inline-flex items-center cursor-pointer">
                <input v-model="anonymous" type="checkbox" class="sr-only peer" />
                <div class="w-11 h-6 bg-slate-700 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-indigo-600" />
              </label>
            </div>

            <div v-if="!anonymous" class="space-y-1 pt-1">
              <label class="block text-xs font-semibold text-slate-300">ชื่อที่จะแสดงในบัตรผู้สนับสนุน</label>
              <input
                v-model="displayName"
                placeholder="เช่น ครูวิชัย หรือ พี่เอก"
                class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white placeholder-slate-600 focus:border-indigo-500 focus:outline-none"
              />
            </div>
          </div>

          <!-- Live Card Preview -->
          <div class="rounded-2xl border border-indigo-500/30 bg-gradient-to-r from-indigo-950/40 via-purple-950/20 to-slate-950 p-3.5 space-y-2">
            <span class="text-[10px] font-bold uppercase tracking-wider text-indigo-400">ตัวอย่างบัตรผู้สนับสนุนของคุณ:</span>
            <div class="flex items-center gap-3">
              <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-gradient-to-tr from-amber-500 to-indigo-600 font-bold text-white text-sm shadow">
                {{ anonymous ? '👤' : (displayName ? displayName.charAt(0).toUpperCase() : '👤') }}
              </div>
              <div class="space-y-0.5 min-w-0 flex-1">
                <div class="flex items-center justify-between gap-2">
                  <p class="text-xs font-bold text-white truncate">
                    {{ anonymous ? 'ผู้สนับสนุนไม่ประสงค์ออกนาม' : (displayName || auth.user?.name || 'ผู้สนับสนุน') }}
                  </p>
                  <span
                    class="flex-shrink-0 whitespace-nowrap rounded-full px-2 py-0.5 text-[10px] font-bold text-white"
                    :class="type === 'point' ? 'bg-amber-500' : type === 'wallet' ? 'bg-sky-500' : 'bg-emerald-500'"
                  >
                    {{ type === 'point' ? `+${points.toLocaleString()} แต้ม` : type === 'wallet' ? `+฿${formatBaht(Number(walletAmount || 0))}` : `+฿${Number(cash || 0).toLocaleString()}` }}
                  </span>
                </div>
                <p class="text-[11px] text-slate-400 line-clamp-1 italic">
                  "{{ purpose || 'ร่วมสนับสนุนการเรียนรู้' }}"
                </p>
              </div>
            </div>
          </div>

          <div class="flex gap-3">
            <button
              type="button"
              class="w-1/3 rounded-2xl border border-slate-700 bg-slate-800 py-3 font-semibold text-slate-300 hover:bg-slate-700 transition"
              @click="step = 2"
            >
              ย้อนกลับ
            </button>
            <button
              type="button"
              class="w-2/3 rounded-2xl bg-gradient-to-r from-indigo-600 via-indigo-500 to-purple-600 py-3 font-bold text-white shadow-lg shadow-indigo-600/30 hover:brightness-110 active:scale-[0.99] transition"
              @click="step = 4"
            >
              ถัดไป: ตรวจสอบรายการ
            </button>
          </div>
        </div>

        <!-- STEP 4: Summary & Submit -->
        <div v-else-if="step === 4" class="space-y-5 animate-fadeIn">
          <div class="space-y-1">
            <h3 class="text-lg font-bold text-white">ตรวจสอบความถูกต้อง</h3>
            <p class="text-xs text-slate-400">โปรดตรวจสอบรายละเอียดการสนับสนุนก่อนยืนยันส่งข้อมูล</p>
          </div>

          <!-- Pending Recovery Warning Banner -->
          <div
            v-if="restoredPending && type === 'wallet'"
            class="rounded-2xl border border-amber-500/40 bg-amber-500/15 p-3.5 text-xs font-semibold text-amber-200 leading-relaxed break-words"
          >
            ⚠️ รายการก่อนหน้ายังไม่ทราบผล กดยืนยันเพื่อตรวจสอบ ระบบจะไม่หักเงินซ้ำ
          </div>

          <!-- Receipt Card -->
          <div class="relative rounded-3xl border border-slate-800 bg-slate-950 p-5 space-y-4 overflow-hidden">
            <div class="absolute top-0 left-0 right-0 h-1.5 bg-gradient-to-r from-amber-500 via-indigo-500 to-emerald-500" />

            <div class="flex justify-between items-start gap-2 border-b border-slate-800/80 pb-3">
              <div class="min-w-0 flex-1">
                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">ผู้รับการสนับสนุน</span>
                <p class="text-sm font-bold text-white break-words">{{ targetName }}</p>
              </div>
              <div class="flex-shrink-0 text-right">
                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">ประเภทยอด</span>
                <p
                  class="text-xs font-bold whitespace-nowrap"
                  :class="type === 'point' ? 'text-amber-400' : type === 'wallet' ? 'text-sky-400' : 'text-emerald-400'"
                >
                  {{ type === 'point' ? 'แต้มสะสม' : type === 'wallet' ? 'Wallet (หักทันที)' : 'เงินโอน (บาท)' }}
                </p>
              </div>
            </div>

            <div class="space-y-2 text-xs">
              <div class="flex items-center justify-between gap-2 text-slate-300">
                <span class="min-w-0 flex-1 break-words">จำนวนที่สนับสนุน:</span>
                <strong class="flex-shrink-0 whitespace-nowrap text-sm font-black text-white">
                  {{ type === 'point' ? `${points.toLocaleString()} แต้ม` : type === 'wallet' ? `฿${formatBaht(Number(walletAmount || 0))}` : `฿${Number(cash || 0).toLocaleString()}` }}
                </strong>
              </div>

              <div v-if="type === 'wallet'" class="flex items-center justify-between gap-2 text-slate-300">
                <span class="min-w-0 flex-1 break-words">เข้ากองทุน:</span>
                <span class="flex-shrink-0 whitespace-nowrap font-bold text-sky-400">
                  {{ walletPoints.toLocaleString() }} แต้ม
                </span>
              </div>

              <div v-if="type === 'wallet' && !isPendingRecovery" class="flex items-center justify-between gap-2 text-slate-300">
                <span class="min-w-0 flex-1 break-words">Wallet คงเหลือหลังจ่าย:</span>
                <span class="flex-shrink-0 whitespace-nowrap font-bold text-white">
                  ฿{{ formatBaht(Math.max(0, walletBalance - (Number(walletAmount) || 0))) }}
                </span>
              </div>

              <div class="flex items-center justify-between gap-2 text-slate-300">
                <span class="flex-shrink-0 whitespace-nowrap">การแสดงตัวตน:</span>
                <span class="min-w-0 flex-1 text-right font-medium text-slate-200 break-words">
                  {{ anonymous ? 'ไม่เปิดเผยชื่อ' : (displayName || auth.user?.name || 'ผู้สนับสนุน') }}
                </span>
              </div>

              <div v-if="type === 'cash'" class="flex items-center justify-between gap-2 text-slate-300">
                <span class="flex-shrink-0 whitespace-nowrap">หลักฐานการชำระ:</span>
                <span class="min-w-0 flex-1 text-right font-medium text-emerald-400 break-words">
                  ✓ แนบสลิปแล้ว ({{ slip?.name }})
                </span>
              </div>

              <div class="pt-2 border-t border-slate-900">
                <span class="text-slate-400 block text-[11px] mb-1">ข้อความเพิ่มเติม:</span>
                <div class="rounded-xl bg-slate-900 p-2.5 text-slate-200 italic text-[11px] break-words">
                  "{{ purpose || 'ไม่ได้ระบุวัตถุประสงค์' }}"
                </div>
              </div>
            </div>
          </div>

          <!-- Error Messages -->
          <div v-if="Object.keys(fieldErrors).length > 0 || error" class="space-y-1 bg-rose-500/10 border border-rose-500/20 p-3 rounded-2xl">
            <p v-for="(messages, field) in fieldErrors" :key="field" class="text-xs font-semibold text-rose-400 break-words">
              ⚠️ {{ field }}: {{ messages.join(', ') }}
            </p>
            <p v-if="error" class="text-xs font-semibold text-rose-400 break-words">
              ⚠️ {{ error }}
            </p>
          </div>

          <div class="flex gap-3">
            <button
              v-if="!isPendingRecovery"
              type="button"
              :disabled="loading"
              class="w-1/3 min-h-[44px] rounded-2xl border border-slate-700 bg-slate-800 py-3.5 font-semibold text-slate-300 hover:bg-slate-700 disabled:opacity-50 transition"
              @click="step = 3"
            >
              แก้ไข
            </button>
            <button
              type="button"
              :disabled="loading"
              class="flex min-h-[44px] items-center justify-center gap-2 rounded-2xl bg-gradient-to-r from-emerald-500 via-teal-600 to-indigo-600 py-3.5 px-4 font-bold text-white shadow-lg shadow-emerald-500/25 hover:brightness-110 active:scale-[0.99] disabled:opacity-50 transition"
              :class="isPendingRecovery ? 'w-full' : 'w-2/3'"
              @click="submit"
            >
              <svg v-if="loading" class="animate-spin h-5 w-5 text-white flex-shrink-0" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z" />
              </svg>
              <span class="whitespace-nowrap">
                {{ loading ? 'กำลังส่งคำขอ...' : (type === 'wallet' ? `ยืนยันจ่าย ฿${formatBaht(Number(walletAmount || 0))}` : '✨ ยืนยันการสนับสนุน') }}
              </span>
            </button>
          </div>

          <div v-if="isPendingRecovery" class="space-y-1.5 text-center">
            <button
              type="button"
              :disabled="loading"
              class="w-full min-h-[44px] rounded-2xl border border-slate-700 bg-slate-800/80 py-3 px-4 text-xs font-semibold text-slate-300 hover:bg-slate-700 hover:text-white disabled:opacity-50 transition"
              @click="cancelPendingAndReset"
            >
              ยกเลิกแล้วเริ่มใหม่
            </button>
            <p class="text-[11px] text-slate-400">
              ตรวจประวัติ Wallet ก่อนเริ่มรายการใหม่
            </p>
          </div>
        </div>

        <!-- STEP 5: Success State -->
        <div v-else-if="step === 5" class="py-4 text-center space-y-5 animate-scaleUp">
          <div class="relative mx-auto flex h-20 w-20 items-center justify-center rounded-full bg-gradient-to-tr from-emerald-500 to-teal-400 shadow-xl shadow-emerald-500/30">
            <span class="text-4xl text-white">✓</span>
            <div class="absolute -inset-2 rounded-full border-2 border-emerald-500/30 animate-ping opacity-75" />
          </div>

          <div class="space-y-1">
            <h3 class="text-2xl font-black text-white">ขอบคุณสำหรับการสนับสนุน! 🎉</h3>
            <p class="text-sm text-slate-300">
              คำขอสนับสนุนให้ <strong class="text-white">{{ targetName }}</strong> ถูกส่งเรียบร้อยแล้ว
            </p>
          </div>

          <div class="mx-auto max-w-xs rounded-2xl bg-slate-950 border border-slate-800 p-4 text-xs space-y-2 text-slate-400">
            <div class="flex items-center justify-between gap-2">
              <span class="min-w-0 flex-1 text-left break-words">หมายเลขรายการ:</span>
              <strong class="flex-shrink-0 whitespace-nowrap text-white">#{{ result?.id || result?.donation?.id || 'SUCCESS' }}</strong>
            </div>
            <div class="flex items-center justify-between gap-2">
              <span class="flex-shrink-0 whitespace-nowrap">สถานะ:</span>
              <span class="min-w-0 flex-1 text-right font-bold text-emerald-400 break-words">
                {{ type === 'point' ? 'อนุมัติสำเร็จทันที' : type === 'wallet' ? 'ชำระแล้ว เข้ากองทุนทันที' : 'รอเจ้าหน้าที่ตรวจสอบสลิป' }}
              </span>
            </div>
            <div v-if="type === 'wallet'" class="flex items-center justify-between gap-2 border-t border-slate-800/80 pt-2">
              <span class="min-w-0 flex-1 text-left break-words">Wallet คงเหลือ:</span>
              <strong class="flex-shrink-0 whitespace-nowrap text-sky-400">
                ฿{{ formatBaht(walletBalanceAfter ?? walletBalance) }}
              </strong>
            </div>
          </div>

          <button
            type="button"
            class="w-full min-h-[44px] rounded-2xl bg-gradient-to-r from-indigo-600 to-purple-600 py-3.5 font-bold text-white shadow-lg shadow-indigo-600/30 hover:brightness-110 transition"
            @click="handleVisibleChange(false)"
          >
            เสร็จสิ้น
          </button>
        </div>
      </div>
    </div>
  </Dialog>
</template>

<style>
.support-donation-dialog-mask {
  background: rgba(15, 23, 42, 0.75) !important;
  backdrop-filter: blur(12px) saturate(130%);
  -webkit-backdrop-filter: blur(12px) saturate(130%);
}

/* The card paints its own dark surface — drop the theme's dialog panel
   (white bg, 1px border, 12px radius) so no white corners show around it. */
.support-donation-dialog.p-dialog {
  background: transparent !important;
  border: 0 !important;
  border-radius: 1.5rem !important;
}

.support-donation-dialog .p-dialog-content {
  padding: 0 !important;
  background: transparent !important;
  border-radius: 1.5rem !important;
}

@keyframes fadeIn {
  from {
    opacity: 0;
    transform: translateY(6px);
  }
  to {
    opacity: 1;
    transform: translateY(0);
  }
}

@keyframes scaleUp {
  from {
    opacity: 0;
    transform: scale(0.95);
  }
  to {
    opacity: 1;
    transform: scale(1);
  }
}

.animate-fadeIn {
  animation: fadeIn 0.25s ease-out forwards;
}

.animate-scaleUp {
  animation: scaleUp 0.3s ease-out forwards;
}
</style>

