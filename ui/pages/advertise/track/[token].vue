<script setup lang="ts">
import { Icon } from '@iconify/vue'
import GuestImagePicker from '~/components/campaign/guest/GuestImagePicker.vue'
import GuestSlipFields from '~/components/campaign/guest/GuestSlipFields.vue'
import GuestTransferAccountCard from '~/components/campaign/guest/GuestTransferAccountCard.vue'
import {
  isGuestApiError,
  useGuestCampaigns,
  type GuestCampaign,
  type GuestCampaignState,
  type GuestResubmitBlockedReason,
} from '~/composables/useGuestCampaigns'

definePageMeta({ layout: false })

useHead({
  title: 'ติดตามโฆษณา',
  meta: [
    { name: 'robots', content: 'noindex, nofollow' },
    { name: 'referrer', content: 'no-referrer' },
  ],
})

const route = useRoute()
const guestCampaigns = useGuestCampaigns()

type PageStatus = 'loading' | 'not_found' | 'rate_limit' | 'error' | 'loaded'

const pageStatus = ref<PageStatus>('loading')
const errorMessage = ref('')
const campaign = ref<GuestCampaign | null>(null)
const isRefreshing = ref(false)
const refreshError = ref('')

// Resubmit state
const isResubmitting = ref(false)
const resubmitSuccessMessage = ref('')
const resubmitBannerMessage = ref('')
const resubmitErrors = ref<Record<string, string[]>>({})

const editTitle = ref('')
const editDescription = ref('')
const editMediaLink = ref('')
const editMediaFile = ref<File | null>(null)

const origTitle = ref('')
const origDescription = ref('')
const origMediaLink = ref('')

const slip = ref<File | null>(null)
const transferDate = ref('')
const transferTime = ref('')
const transferRef = ref('')

const tokenParam = computed(() => {
  const raw = route.params.token
  return String(Array.isArray(raw) ? raw[0] : raw || '').trim()
})

function safeExternalUrl(url: string | null | undefined): string | null {
  if (!url) return null
  const trimmed = url.trim()
  if (!trimmed) return null
  try {
    const parsed = new URL(trimmed)
    if (parsed.protocol === 'http:' || parsed.protocol === 'https:') {
      return parsed.href
    }
    return null
  } catch {
    return null
  }
}

function getLocalToday(): string {
  const now = new Date()
  const year = now.getFullYear()
  const month = String(now.getMonth() + 1).padStart(2, '0')
  const day = String(now.getDate()).padStart(2, '0')
  return `${year}-${month}-${day}`
}

function formatThaiDateTime(iso: string | null | undefined): string {
  if (!iso) return '-'
  const date = new Date(iso)
  if (Number.isNaN(date.getTime())) return iso
  try {
    return new Intl.DateTimeFormat('th-TH', {
      dateStyle: 'medium',
      timeStyle: 'short',
    }).format(date)
  } catch {
    return iso
  }
}

function formatBaht(val: number | string | null | undefined): string {
  const num = Number(val ?? 0)
  if (!Number.isFinite(num)) return '0.00'
  return num.toLocaleString('th-TH', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  })
}

const STATE_BADGE_MAP: Record<
  GuestCampaignState,
  { label: string; badgeClass: string; icon: string }
> = {
  pending_review: {
    label: 'รอตรวจสอบ',
    badgeClass:
      'bg-amber-100 text-amber-800 border-amber-200 dark:bg-amber-950/50 dark:text-amber-300 dark:border-amber-500/40',
    icon: 'heroicons:clock',
  },
  rejected: {
    label: 'ไม่ผ่านการตรวจ',
    badgeClass:
      'bg-rose-100 text-rose-800 border-rose-200 dark:bg-rose-950/50 dark:text-rose-300 dark:border-rose-500/40',
    icon: 'heroicons:exclamation-circle',
  },
  scheduled: {
    label: 'รอเริ่มแสดง',
    badgeClass:
      'bg-sky-100 text-sky-800 border-sky-200 dark:bg-sky-950/50 dark:text-sky-300 dark:border-sky-500/40',
    icon: 'heroicons:clock',
  },
  live: {
    label: 'กำลังแสดง',
    badgeClass:
      'bg-emerald-100 text-emerald-800 border-emerald-200 dark:bg-emerald-950/50 dark:text-emerald-300 dark:border-emerald-500/40',
    icon: 'heroicons:check-circle',
  },
  completed: {
    label: 'สิ้นสุดการแสดงแล้ว',
    badgeClass:
      'bg-slate-200 text-slate-800 border-slate-300 dark:bg-slate-800 dark:text-slate-200 dark:border-slate-600',
    icon: 'heroicons:check-circle',
  },
}

const stateBadge = computed(() => {
  const st = campaign.value?.state ?? 'pending_review'
  return STATE_BADGE_MAP[st] || STATE_BADGE_MAP.pending_review
})

const safeMediaLink = computed(() => safeExternalUrl(campaign.value?.media_link))

const viewsTotal = computed(() => Math.max(0, Number(campaign.value?.total_views ?? 0)))
const viewsRemaining = computed(() => Math.max(0, Number(campaign.value?.remaining_views ?? 0)))
const viewsUsed = computed(() => {
  if (viewsTotal.value <= 0) return 0
  return Math.min(viewsTotal.value, Math.max(0, viewsTotal.value - viewsRemaining.value))
})
const viewsProgressPercent = computed(() => {
  if (viewsTotal.value <= 0) return 0
  return Math.min(100, Math.max(0, Math.round((viewsUsed.value / viewsTotal.value) * 100)))
})

const resubmitBlockedText = computed(() => {
  const reason: GuestResubmitBlockedReason =
    campaign.value?.resubmit_blocked_reason ?? null
  switch (reason) {
    case 'not_rejected':
      return 'รายการนี้ไม่ได้อยู่ในสถานะไม่ผ่านการตรวจ จึงไม่สามารถส่งใหม่ได้'
    case 'payment_unavailable':
      return 'สถานะการชำระเงินของรายการนี้ต้องให้ผู้ดูแลระบบตรวจสอบก่อน จึงยังส่งใหม่ไม่ได้'
    case 'course_unavailable':
      return 'รายวิชานี้ปิดรับโฆษณาแล้ว จึงไม่สามารถส่งใหม่ได้'
    case 'no_remaining_views':
      return 'รายการนี้ไม่มีจำนวนวิวคงเหลือแล้ว จึงไม่สามารถส่งใหม่ได้'
    default:
      return 'ไม่สามารถแก้ไขและส่งโฆษณานี้ใหม่ได้ในขณะนี้'
  }
})

function syncDraftFromCampaign(c: GuestCampaign) {
  const t = c.title ?? ''
  const d = c.description ?? ''
  const l = c.media_link ?? ''
  origTitle.value = t
  origDescription.value = d
  origMediaLink.value = l

  editTitle.value = t
  editDescription.value = d
  editMediaLink.value = l
  editMediaFile.value = null

  slip.value = null
  transferDate.value = ''
  transferTime.value = ''
  transferRef.value = ''
  resubmitErrors.value = {}
}

function getResubmitFieldError(key: string): string {
  return resubmitErrors.value[key]?.[0] || ''
}

function clearResubmitFieldError(key: string) {
  if (resubmitErrors.value[key]) {
    const next = { ...resubmitErrors.value }
    delete next[key]
    resubmitErrors.value = next
  }
}

async function fetchTracking(isManualRefresh = false) {
  const token = tokenParam.value
  if (!token) {
    pageStatus.value = 'not_found'
    return
  }

  refreshError.value = ''
  if (isManualRefresh) {
    isRefreshing.value = true
  } else {
    pageStatus.value = 'loading'
    errorMessage.value = ''
  }

  try {
    const res = await guestCampaigns.track(token)
    campaign.value = res.campaign
    if (!isManualRefresh) {
      syncDraftFromCampaign(res.campaign)
    } else if (res.campaign.state !== 'rejected') {
      syncDraftFromCampaign(res.campaign)
    }
    pageStatus.value = 'loaded'
  } catch (err) {
    if (isManualRefresh && campaign.value) {
      refreshError.value = isGuestApiError(err)
        ? err.message
        : 'ไม่สามารถรีเฟรชข้อมูลได้ กรุณาลองใหม่อีกครั้ง'
    } else if (isGuestApiError(err)) {
      if (err.kind === 'not_found') {
        pageStatus.value = 'not_found'
      } else if (err.kind === 'rate_limit') {
        errorMessage.value = err.message
        pageStatus.value = 'rate_limit'
      } else {
        errorMessage.value = err.message
        pageStatus.value = 'error'
      }
    } else {
      errorMessage.value = 'ไม่สามารถโหลดสถานะโฆษณาได้ กรุณาลองใหม่อีกครั้ง'
      pageStatus.value = 'error'
    }
  } finally {
    isRefreshing.value = false
  }
}

async function scrollToField(fieldName: string) {
  await nextTick()
  const el = document.querySelector(`[data-field="${fieldName}"]`)
  if (el instanceof HTMLElement) {
    el.scrollIntoView({ behavior: 'smooth', block: 'center' })
    const focusable = el.querySelector<HTMLElement>('input, textarea, button, select')
    focusable?.focus({ preventScroll: true })
  }
}

async function handleResubmit() {
  const current = campaign.value
  const token = tokenParam.value
  if (!current || !current.can_resubmit || isResubmitting.value || !token) return

  resubmitSuccessMessage.value = ''
  resubmitBannerMessage.value = ''
  const errs: Record<string, string[]> = {}

  const nextTitle = editTitle.value.trim()
  const nextDesc = editDescription.value.trim()
  const nextLink = editMediaLink.value.trim()

  const titleChanged = nextTitle !== origTitle.value
  const descChanged = nextDesc !== origDescription.value
  const linkChanged = nextLink !== origMediaLink.value
  const imageChanged = editMediaFile.value !== null

  if (!nextTitle) {
    errs.title = ['กรุณากรอกชื่อโฆษณา']
  } else if (nextTitle.length > 255) {
    errs.title = ['ชื่อโฆษณาต้องไม่เกิน 255 ตัวอักษร']
  }

  if (nextDesc.length > 5000) {
    errs.description = ['รายละเอียดต้องไม่เกิน 5,000 ตัวอักษร']
  }

  if (nextLink) {
    if (nextLink.length > 255) {
      errs.media_link = ['ลิงก์ปลายทางต้องไม่เกิน 255 ตัวอักษร']
    } else if (!safeExternalUrl(nextLink)) {
      errs.media_link = ['ลิงก์ต้องขึ้นต้นด้วย http:// หรือ https:// และเป็น URL ที่ถูกต้อง']
    }
  }

  if (current.requires_slip) {
    if (!slip.value) {
      errs.slip = ['กรุณาแนบหลักฐานการโอนเงิน (สลิป)']
    }
    if (!transferDate.value) {
      errs.transfer_date = ['กรุณาเลือกวันที่โอนเงิน']
    } else if (transferDate.value > getLocalToday()) {
      errs.transfer_date = ['วันที่โอนเงินต้องไม่เกินวันปัจจุบัน']
    }
    if (!transferTime.value) {
      errs.transfer_time = ['กรุณาระบุเวลาที่โอนเงิน']
    }
    if (transferRef.value.trim().length > 100) {
      errs.guest_transfer_ref = ['หมายเลขอ้างอิงต้องไม่เกิน 100 ตัวอักษร']
    }
  } else {
    const hasContentChanges = titleChanged || descChanged || linkChanged || imageChanged
    if (!hasContentChanges) {
      resubmitBannerMessage.value = 'กรุณาแก้ไขข้อมูลโฆษณาอย่างน้อย 1 รายการก่อนส่งใหม่'
      return
    }
  }

  resubmitErrors.value = errs
  const firstErrKey = Object.keys(errs)[0]
  if (firstErrKey) {
    await scrollToField(firstErrKey)
    return
  }

  const fd = new FormData()
  if (titleChanged) fd.append('title', nextTitle)
  if (descChanged) fd.append('description', nextDesc)
  if (linkChanged) fd.append('media_link', nextLink)
  if (imageChanged && editMediaFile.value) fd.append('media_image', editMediaFile.value)

  if (current.requires_slip) {
    if (slip.value) fd.append('slip', slip.value)
    fd.append('transfer_date', transferDate.value)
    fd.append('transfer_time', transferTime.value)
    const trimmedRef = transferRef.value.trim()
    if (trimmedRef) fd.append('guest_transfer_ref', trimmedRef)
  }

  isResubmitting.value = true
  try {
    const res = await guestCampaigns.resubmit(token, fd)
    campaign.value = res.campaign
    syncDraftFromCampaign(res.campaign)
    resubmitSuccessMessage.value = 'ส่งโฆษณาใหม่เรียบร้อยแล้ว ขณะนี้อยู่ระหว่างรอตรวจสอบ'
    await nextTick()
    window.scrollTo({ top: 0, behavior: 'smooth' })
  } catch (err) {
    if (isGuestApiError(err)) {
      if (err.kind === 'uncertain' || Boolean(err.reason)) {
        try {
          const fresh = await guestCampaigns.track(token)
          if (fresh.campaign.state !== 'rejected') {
            campaign.value = fresh.campaign
            syncDraftFromCampaign(fresh.campaign)
            resubmitSuccessMessage.value = 'ระบบได้รับการส่งใหม่แล้ว'
            await nextTick()
            window.scrollTo({ top: 0, behavior: 'smooth' })
            return
          }
          // Still rejected: update campaign metadata while keeping user's draft inputs intact
          campaign.value = fresh.campaign
        } catch {
          // Keep user's inputs intact even if follow-up status check fails
        }
        resubmitBannerMessage.value =
          err.kind === 'uncertain'
            ? 'ยังยืนยันผลการส่งใหม่ไม่ได้ ข้อมูลที่คุณกรอกยังคงอยู่ สามารถตรวจสอบแล้วกดส่งอีกครั้งได้'
            : err.message
        return
      }

      if (err.kind === 'validation') {
        const knownFields = new Set([
          'title',
          'description',
          'media_link',
          'media_image',
          'slip',
          'transfer_date',
          'transfer_time',
          'guest_transfer_ref',
        ])
        const mapped: Record<string, string[]> = {}
        const unmappedMessages: string[] = []
        let firstKnownKey: string | null = null

        for (const [key, msgs] of Object.entries(err.errors)) {
          if (knownFields.has(key)) {
            mapped[key] = msgs
            if (!firstKnownKey) firstKnownKey = key
          } else {
            unmappedMessages.push(...msgs)
          }
        }

        resubmitErrors.value = mapped

        if (unmappedMessages.length > 0) {
          resubmitBannerMessage.value = unmappedMessages.join(' ')
        } else if (!firstKnownKey) {
          resubmitBannerMessage.value = err.message
        }

        if (firstKnownKey) {
          await scrollToField(firstKnownKey)
        }
        return
      }

      resubmitBannerMessage.value = err.message
    } else {
      resubmitBannerMessage.value =
        'ยังยืนยันผลการส่งใหม่ไม่ได้ ข้อมูลที่คุณกรอกยังคงอยู่ สามารถลองส่งอีกครั้งได้'
    }
  } finally {
    isResubmitting.value = false
  }
}

onMounted(() => {
  fetchTracking(false)
})
</script>

<template>
  <div class="min-h-screen w-full overflow-x-hidden bg-vikinger-light px-3 py-5 text-gray-800 sm:px-6 sm:py-8 dark:bg-vikinger-dark dark:text-gray-100">
    <div class="mx-auto w-full max-w-3xl">
      <!-- Top Header -->
      <header class="mb-5 flex flex-wrap items-center justify-between gap-3 sm:mb-6">
        <div class="flex min-w-0 flex-1 items-center gap-3">
          <div class="flex h-11 w-11 flex-shrink-0 items-center justify-center rounded-xl bg-vikinger-purple text-white shadow-sm">
            <Icon icon="mdi:bullhorn" class="h-6 w-6" />
          </div>
          <div class="min-w-0 flex-1 break-words">
            <p class="text-xs font-semibold uppercase tracking-wider text-vikinger-purple dark:text-indigo-300">
              Nuxnan Advertise
            </p>
            <h1 class="text-lg font-bold text-gray-900 sm:text-xl dark:text-white">
              ติดตามโฆษณา
            </h1>
          </div>
        </div>

        <button
          v-if="pageStatus === 'loaded'"
          type="button"
          :disabled="isRefreshing"
          class="inline-flex min-h-[44px] flex-shrink-0 items-center justify-center gap-1.5 whitespace-nowrap rounded-lg border border-gray-200 bg-white px-4 py-2 text-sm font-semibold text-gray-700 shadow-sm transition hover:border-vikinger-purple hover:text-vikinger-purple disabled:cursor-not-allowed disabled:opacity-60 dark:border-vikinger-dark-50/40 dark:bg-vikinger-dark-100 dark:text-gray-200"
          @click="fetchTracking(true)"
        >
          <Icon
            :icon="isRefreshing ? 'svg-spinners:ring-resize' : 'heroicons:arrow-path'"
            class="h-4 w-4 flex-shrink-0"
          />
          <span>{{ isRefreshing ? 'กำลังรีเฟรช...' : 'รีเฟรช' }}</span>
        </button>
      </header>

      <!-- Loading -->
      <div
        v-if="pageStatus === 'loading'"
        class="rounded-xl border border-gray-100 bg-white p-8 text-center shadow-sm dark:border-vikinger-dark-50/30 dark:bg-vikinger-dark-100"
      >
        <Icon icon="svg-spinners:ring-resize" class="mx-auto h-10 w-10 text-vikinger-purple" />
        <p class="mt-3 text-sm font-medium text-gray-600 dark:text-gray-300">
          กำลังโหลดสถานะโฆษณา...
        </p>
      </div>

      <!-- Not Found -->
      <div
        v-else-if="pageStatus === 'not_found'"
        class="rounded-xl border border-gray-100 bg-white p-6 text-center shadow-sm sm:p-10 dark:border-vikinger-dark-50/30 dark:bg-vikinger-dark-100"
      >
        <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-gray-100 text-gray-500 dark:bg-vikinger-dark-200 dark:text-gray-400">
          <Icon icon="heroicons:exclamation-circle" class="h-8 w-8" />
        </div>
        <h2 class="mt-4 text-xl font-bold text-gray-900 dark:text-white">
          ไม่พบรายการโฆษณานี้
        </h2>
        <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">
          ลิงก์ติดตามอาจไม่ถูกต้องหรือรายการนี้ไม่มีอยู่ในระบบ กรุณาตรวจสอบลิงก์อีกครั้ง
        </p>
      </div>

      <!-- Rate Limit -->
      <div
        v-else-if="pageStatus === 'rate_limit'"
        class="rounded-xl border border-amber-200 bg-white p-6 text-center shadow-sm sm:p-10 dark:border-amber-500/30 dark:bg-vikinger-dark-100"
      >
        <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-amber-100 text-amber-600 dark:bg-amber-950/50 dark:text-amber-400">
          <Icon icon="heroicons:clock" class="h-8 w-8" />
        </div>
        <h2 class="mt-4 text-lg font-bold text-gray-900 dark:text-white">
          ตรวจสอบข้อมูลถี่เกินไป
        </h2>
        <p class="mt-2 break-words text-sm text-gray-600 dark:text-gray-300">
          {{ errorMessage }}
        </p>
        <button
          type="button"
          class="mt-6 inline-flex min-h-[44px] items-center justify-center gap-2 rounded-lg bg-vikinger-purple px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-vikinger-purple/90"
          @click="fetchTracking(false)"
        >
          <Icon icon="heroicons:arrow-path" class="h-4 w-4" />
          <span>ลองใหม่</span>
        </button>
      </div>

      <!-- Generic Error -->
      <div
        v-else-if="pageStatus === 'error'"
        class="rounded-xl border border-rose-200 bg-white p-6 text-center shadow-sm sm:p-10 dark:border-rose-500/30 dark:bg-vikinger-dark-100"
      >
        <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-rose-100 text-rose-600 dark:bg-rose-950/50 dark:text-rose-400">
          <Icon icon="heroicons:exclamation-triangle" class="h-8 w-8" />
        </div>
        <h2 class="mt-4 text-lg font-bold text-gray-900 dark:text-white">
          โหลดข้อมูลไม่สำเร็จ
        </h2>
        <p class="mt-2 break-words text-sm text-gray-600 dark:text-gray-300">
          {{ errorMessage }}
        </p>
        <button
          type="button"
          class="mt-6 inline-flex min-h-[44px] items-center justify-center gap-2 rounded-lg bg-vikinger-purple px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-vikinger-purple/90"
          @click="fetchTracking(false)"
        >
          <Icon icon="heroicons:arrow-path" class="h-4 w-4" />
          <span>ลองใหม่</span>
        </button>
      </div>

      <!-- Loaded Campaign -->
      <div v-else-if="pageStatus === 'loaded' && campaign" class="space-y-5">
        <!-- Refresh Error -->
        <div
          v-if="refreshError"
          class="flex items-start gap-2.5 rounded-xl border border-rose-200 bg-rose-50 p-3.5 text-sm text-rose-800 dark:border-rose-500/30 dark:bg-rose-950/40 dark:text-rose-200"
        >
          <Icon icon="heroicons:exclamation-circle" class="mt-0.5 h-5 w-5 flex-shrink-0" />
          <p class="min-w-0 flex-1 break-words">{{ refreshError }}</p>
        </div>

        <!-- Resubmit Success Banner -->
        <div
          v-if="resubmitSuccessMessage"
          class="flex items-start gap-2.5 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900 dark:border-emerald-500/30 dark:bg-emerald-950/40 dark:text-emerald-100"
        >
          <Icon icon="heroicons:check-circle" class="mt-0.5 h-5 w-5 flex-shrink-0 text-emerald-600 dark:text-emerald-400" />
          <p class="min-w-0 flex-1 break-words font-semibold">{{ resubmitSuccessMessage }}</p>
        </div>

        <!-- Main Status & Overview Card -->
        <section class="overflow-hidden rounded-xl border border-gray-100 bg-white shadow-sm dark:border-vikinger-dark-50/30 dark:bg-vikinger-dark-100">
          <!-- Status Header -->
          <div class="border-b border-gray-100 p-4 sm:p-6 dark:border-vikinger-dark-50/30">
            <div class="flex flex-wrap items-start justify-between gap-3">
              <div class="min-w-0 flex-1 break-words">
                <p v-if="campaign.course" class="flex items-center gap-1.5 text-xs font-semibold text-vikinger-purple dark:text-indigo-300">
                  <Icon icon="heroicons:academic-cap" class="h-4 w-4 flex-shrink-0" />
                  <span class="min-w-0 flex-1 break-words">{{ campaign.course.title }}</span>
                </p>
                <h2 class="mt-1 text-xl font-bold text-gray-900 sm:text-2xl dark:text-white">
                  {{ campaign.title }}
                </h2>
              </div>

              <span
                class="inline-flex flex-shrink-0 items-center gap-1.5 whitespace-nowrap rounded-full border px-3.5 py-1.5 text-sm font-bold"
                :class="stateBadge.badgeClass"
              >
                <Icon :icon="stateBadge.icon" class="h-4 w-4 flex-shrink-0" />
                <span>{{ stateBadge.label }}</span>
              </span>
            </div>

            <!-- Rejection Reason (plain text, whitespace-pre-line) -->
            <div
              v-if="campaign.rejection_reason"
              class="mt-4 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-900 dark:border-rose-500/40 dark:bg-rose-950/40 dark:text-rose-100"
            >
              <div class="flex items-center gap-2 font-bold text-rose-700 dark:text-rose-300">
                <Icon icon="heroicons:exclamation-triangle" class="h-5 w-5 flex-shrink-0" />
                <span>เหตุผลที่ไม่ผ่านการตรวจ</span>
              </div>
              <p class="mt-2 whitespace-pre-line break-words leading-relaxed">
                {{ campaign.rejection_reason }}
              </p>
            </div>
          </div>

          <!-- Content & Media -->
          <div class="space-y-5 p-4 sm:p-6">
            <div
              v-if="campaign.media_image"
              class="overflow-hidden rounded-xl border border-gray-200 bg-gray-100 p-2 dark:border-vikinger-dark-50/40 dark:bg-vikinger-dark-200"
            >
              <img
                :src="campaign.media_image"
                :alt="campaign.title"
                class="mx-auto max-h-80 w-full rounded-lg object-contain"
              />
            </div>

            <div v-if="campaign.description" class="space-y-1">
              <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                รายละเอียดโฆษณา
              </h3>
              <p class="whitespace-pre-line break-words text-sm leading-relaxed text-gray-700 dark:text-gray-200">
                {{ campaign.description }}
              </p>
            </div>

            <div v-if="safeMediaLink" class="space-y-1">
              <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                ลิงก์ปลายทาง
              </h3>
              <a
                :href="safeMediaLink"
                target="_blank"
                rel="noopener noreferrer"
                class="inline-flex min-h-[44px] max-w-full items-center gap-1.5 break-all text-sm font-medium text-vikinger-purple underline underline-offset-2 hover:text-vikinger-purple/80 dark:text-indigo-300"
              >
                <Icon icon="heroicons:arrow-top-right-on-square" class="h-4 w-4 flex-shrink-0" />
                <span class="min-w-0 flex-1 break-all">{{ safeMediaLink }}</span>
              </a>
            </div>

            <!-- Stats Grid -->
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
              <div class="rounded-xl border border-gray-200 bg-gray-50 p-3.5 dark:border-vikinger-dark-50/40 dark:bg-vikinger-dark-200">
                <p class="text-xs font-medium text-gray-500 dark:text-gray-400">ยอดเงินแพ็กเกจ</p>
                <p class="mt-1 text-lg font-bold text-vikinger-purple dark:text-indigo-300">
                  ฿{{ formatBaht(campaign.budget_amount) }}
                </p>
                <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                  {{ campaign.duration }} วินาที/วิว
                </p>
              </div>

              <div class="rounded-xl border border-gray-200 bg-gray-50 p-3.5 dark:border-vikinger-dark-50/40 dark:bg-vikinger-dark-200">
                <p class="text-xs font-medium text-gray-500 dark:text-gray-400">วิวที่ใช้ไป / ทั้งหมด</p>
                <p class="mt-1 text-lg font-bold text-gray-900 dark:text-white">
                  {{ viewsUsed.toLocaleString('th-TH') }} / {{ viewsTotal.toLocaleString('th-TH') }}
                </p>
                <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                  คงเหลือ {{ viewsRemaining.toLocaleString('th-TH') }} วิว
                </p>
              </div>

              <div class="rounded-xl border border-gray-200 bg-gray-50 p-3.5 dark:border-vikinger-dark-50/40 dark:bg-vikinger-dark-200">
                <p class="text-xs font-medium text-gray-500 dark:text-gray-400">การมองเห็น</p>
                <p class="mt-1 flex items-center gap-1.5 text-lg font-bold text-gray-900 dark:text-white">
                  <Icon icon="heroicons:eye" class="h-5 w-5 flex-shrink-0 text-vikinger-purple dark:text-indigo-300" />
                  <span>{{ Number(campaign.impressions_count ?? 0).toLocaleString('th-TH') }}</span>
                </p>
                <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">ครั้งที่แสดงผล</p>
              </div>
            </div>

            <!-- Views Progress Bar -->
            <div class="rounded-xl border border-gray-200 bg-gray-50 p-4 dark:border-vikinger-dark-50/40 dark:bg-vikinger-dark-200">
              <div class="flex items-center justify-between gap-2 text-sm">
                <span class="min-w-0 flex-1 break-words font-medium text-gray-700 dark:text-gray-200">
                  ความคืบหน้าจำนวนวิว
                </span>
                <span class="flex-shrink-0 whitespace-nowrap font-bold text-vikinger-purple dark:text-indigo-300">
                  {{ viewsProgressPercent }}%
                </span>
              </div>
              <div class="mt-2 h-2.5 w-full overflow-hidden rounded-full bg-gray-200 dark:bg-vikinger-dark-300">
                <div
                  class="h-full rounded-full bg-vikinger-purple transition-all duration-300"
                  :style="{ width: `${viewsProgressPercent}%` }"
                />
              </div>
            </div>

            <!-- Timeline Dates -->
            <dl class="grid grid-cols-1 gap-2.5 border-t border-gray-100 pt-4 text-sm sm:grid-cols-3 dark:border-vikinger-dark-50/30">
              <div>
                <dt class="text-xs text-gray-500 dark:text-gray-400">วันที่ส่งคำขอ</dt>
                <dd class="mt-0.5 font-medium text-gray-900 dark:text-gray-100">
                  {{ formatThaiDateTime(campaign.created_at) }}
                </dd>
              </div>
              <div v-if="campaign.reviewed_at">
                <dt class="text-xs text-gray-500 dark:text-gray-400">วันที่ตรวจสอบล่าสุด</dt>
                <dd class="mt-0.5 font-medium text-gray-900 dark:text-gray-100">
                  {{ formatThaiDateTime(campaign.reviewed_at) }}
                </dd>
              </div>
              <div v-if="campaign.resubmitted_at">
                <dt class="text-xs text-gray-500 dark:text-gray-400">วันที่ส่งใหม่ล่าสุด</dt>
                <dd class="mt-0.5 font-medium text-gray-900 dark:text-gray-100">
                  {{ formatThaiDateTime(campaign.resubmitted_at) }}
                </dd>
              </div>
            </dl>
          </div>
        </section>

        <!-- Rejected & Cannot Resubmit -->
        <section
          v-if="campaign.state === 'rejected' && !campaign.can_resubmit"
          class="rounded-xl border border-amber-200 bg-white p-5 shadow-sm dark:border-amber-500/30 dark:bg-vikinger-dark-100"
        >
          <div class="flex items-start gap-3">
            <div class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-full bg-amber-100 text-amber-600 dark:bg-amber-950/50 dark:text-amber-400">
              <Icon icon="heroicons:information-circle" class="h-6 w-6" />
            </div>
            <div class="min-w-0 flex-1 break-words">
              <h3 class="text-base font-bold text-gray-900 dark:text-white">
                ไม่สามารถส่งโฆษณาใหม่ได้
              </h3>
              <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">
                {{ resubmitBlockedText }}
              </p>
            </div>
          </div>
        </section>

        <!-- Resubmit Form (when can_resubmit === true) -->
        <section
          v-if="campaign.can_resubmit"
          class="rounded-xl border border-vikinger-purple/25 bg-white shadow-sm dark:border-vikinger-purple/35 dark:bg-vikinger-dark-100"
        >
          <div class="border-b border-gray-100 p-4 sm:p-6 dark:border-vikinger-dark-50/30">
            <div class="flex items-center gap-3">
              <div class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-full bg-vikinger-purple text-white">
                <Icon icon="heroicons:pencil-square" class="h-5 w-5" />
              </div>
              <div class="min-w-0 flex-1 break-words">
                <h3 class="text-lg font-bold text-gray-900 dark:text-white">
                  แก้ไขและส่งโฆษณาใหม่
                </h3>
                <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                  ปรับปรุงข้อมูลตามคำแนะนำของผู้ตรวจสอบแล้วกดส่งใหม่ได้เลย แพ็กเกจและยอดเงินยังคงเดิม
                </p>
              </div>
            </div>
          </div>

          <form class="space-y-5 p-4 sm:p-6" novalidate @submit.prevent="handleResubmit">
            <!-- Read-only Package Summary -->
            <div class="rounded-xl border border-gray-200 bg-gray-50 p-3.5 text-sm dark:border-vikinger-dark-50/40 dark:bg-vikinger-dark-200">
              <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                แพ็กเกจเดิม (อ่านอย่างเดียว)
              </p>
              <div class="mt-2 flex flex-wrap items-center justify-between gap-2">
                <span class="min-w-0 flex-1 break-words font-medium text-gray-800 dark:text-gray-200">
                  {{ viewsTotal.toLocaleString('th-TH') }} วิว · {{ campaign.duration }} วินาที/วิว
                </span>
                <span class="flex-shrink-0 whitespace-nowrap font-bold text-vikinger-purple dark:text-indigo-300">
                  ฿{{ formatBaht(campaign.budget_amount) }}
                </span>
              </div>
            </div>

            <!-- Resubmit Banner Error -->
            <div
              v-if="resubmitBannerMessage"
              class="flex items-start gap-2.5 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-900 dark:border-rose-500/40 dark:bg-rose-950/40 dark:text-rose-100"
            >
              <Icon icon="heroicons:exclamation-circle" class="mt-0.5 h-5 w-5 flex-shrink-0 text-rose-600 dark:text-rose-400" />
              <p class="min-w-0 flex-1 break-words font-medium">{{ resubmitBannerMessage }}</p>
            </div>

            <!-- Editable Ad Fields -->
            <div data-field="title">
              <label for="resubmit-title" class="mb-2 block text-sm font-semibold text-gray-800 dark:text-gray-200">
                ชื่อโฆษณา <span class="text-rose-500">*</span>
              </label>
              <input
                id="resubmit-title"
                v-model="editTitle"
                type="text"
                maxlength="255"
                :disabled="isResubmitting"
                class="min-h-[44px] w-full rounded-lg border bg-white px-3.5 py-2.5 text-base text-gray-900 outline-none transition focus:border-vikinger-purple focus:ring-2 focus:ring-vikinger-purple/20 disabled:cursor-not-allowed disabled:opacity-60 sm:text-sm dark:bg-vikinger-dark-200 dark:text-white"
                :class="getResubmitFieldError('title') ? 'border-rose-400 dark:border-rose-500' : 'border-gray-300 dark:border-vikinger-dark-50/50'"
                @input="clearResubmitFieldError('title')"
              />
              <p v-if="getResubmitFieldError('title')" class="mt-1.5 text-sm font-medium text-rose-600 dark:text-rose-400">
                {{ getResubmitFieldError('title') }}
              </p>
            </div>

            <div data-field="description">
              <label for="resubmit-description" class="mb-2 block text-sm font-semibold text-gray-800 dark:text-gray-200">
                รายละเอียดเพิ่มเติม
              </label>
              <textarea
                id="resubmit-description"
                v-model="editDescription"
                rows="3"
                maxlength="5000"
                :disabled="isResubmitting"
                class="min-h-[88px] w-full rounded-lg border bg-white px-3.5 py-2.5 text-base text-gray-900 outline-none transition focus:border-vikinger-purple focus:ring-2 focus:ring-vikinger-purple/20 disabled:cursor-not-allowed disabled:opacity-60 sm:text-sm dark:bg-vikinger-dark-200 dark:text-white"
                :class="getResubmitFieldError('description') ? 'border-rose-400 dark:border-rose-500' : 'border-gray-300 dark:border-vikinger-dark-50/50'"
                @input="clearResubmitFieldError('description')"
              />
              <p v-if="getResubmitFieldError('description')" class="mt-1.5 text-sm font-medium text-rose-600 dark:text-rose-400">
                {{ getResubmitFieldError('description') }}
              </p>
            </div>

            <div data-field="media_link">
              <label for="resubmit-link" class="mb-2 block text-sm font-semibold text-gray-800 dark:text-gray-200">
                ลิงก์ปลายทาง
              </label>
              <input
                id="resubmit-link"
                v-model="editMediaLink"
                type="url"
                maxlength="255"
                placeholder="https://example.com"
                :disabled="isResubmitting"
                class="min-h-[44px] w-full rounded-lg border bg-white px-3.5 py-2.5 text-base text-gray-900 placeholder-gray-400 outline-none transition focus:border-vikinger-purple focus:ring-2 focus:ring-vikinger-purple/20 disabled:cursor-not-allowed disabled:opacity-60 sm:text-sm dark:bg-vikinger-dark-200 dark:text-white dark:placeholder-gray-500"
                :class="getResubmitFieldError('media_link') ? 'border-rose-400 dark:border-rose-500' : 'border-gray-300 dark:border-vikinger-dark-50/50'"
                @input="clearResubmitFieldError('media_link')"
              />
              <p v-if="getResubmitFieldError('media_link')" class="mt-1.5 text-sm font-medium text-rose-600 dark:text-rose-400">
                {{ getResubmitFieldError('media_link') }}
              </p>
            </div>

            <div data-field="media_image">
              <GuestImagePicker
                v-model="editMediaFile"
                kind="media"
                label="รูปภาพโฆษณา (เลือกใหม่เมื่อต้องการเปลี่ยน)"
                :existing-url="campaign.media_image"
                :error="getResubmitFieldError('media_image')"
                :disabled="isResubmitting"
                @update:model-value="clearResubmitFieldError('media_image')"
              />
            </div>

            <!-- Slip section ONLY when requires_slip === true -->
            <template v-if="campaign.requires_slip">
              <div class="space-y-4 border-t border-gray-100 pt-5 dark:border-vikinger-dark-50/30">
                <h4 class="text-base font-bold text-gray-900 dark:text-white">
                  แนบหลักฐานการโอนเงินใหม่
                </h4>

                <GuestTransferAccountCard
                  v-if="campaign.transfer_account"
                  :account="campaign.transfer_account"
                  :amount="campaign.budget_amount"
                  note="ถ้าโอนเงินแล้วไม่ต้องโอนซ้ำ แนบหลักฐานที่ชัดเจนได้เลย"
                />

                <GuestSlipFields
                  v-model:slip="slip"
                  v-model:transfer-date="transferDate"
                  v-model:transfer-time="transferTime"
                  v-model:transfer-ref="transferRef"
                  :errors="resubmitErrors"
                  :disabled="isResubmitting"
                  @update:slip="clearResubmitFieldError('slip')"
                  @update:transfer-date="clearResubmitFieldError('transfer_date')"
                  @update:transfer-time="clearResubmitFieldError('transfer_time')"
                  @update:transfer-ref="clearResubmitFieldError('guest_transfer_ref')"
                />
              </div>
            </template>

            <div class="flex justify-end border-t border-gray-100 pt-5 dark:border-vikinger-dark-50/30">
              <button
                type="submit"
                :disabled="isResubmitting"
                class="inline-flex min-h-[44px] w-full items-center justify-center gap-2 rounded-lg bg-vikinger-purple px-6 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-vikinger-purple/90 disabled:cursor-not-allowed disabled:opacity-60 sm:w-auto"
              >
                <Icon v-if="isResubmitting" icon="svg-spinners:ring-resize" class="h-4 w-4 flex-shrink-0" />
                <Icon v-else icon="heroicons:check" class="h-4 w-4 flex-shrink-0" />
                <span>{{ isResubmitting ? 'กำลังส่งข้อมูลใหม่...' : 'ส่งโฆษณาใหม่' }}</span>
              </button>
            </div>
          </form>
        </section>
      </div>
    </div>
  </div>
</template>
