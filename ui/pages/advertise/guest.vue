<script setup lang="ts">
import { Icon } from '@iconify/vue'
import GuestImagePicker from '~/components/campaign/guest/GuestImagePicker.vue'
import GuestSlipFields from '~/components/campaign/guest/GuestSlipFields.vue'
import GuestTransferAccountCard from '~/components/campaign/guest/GuestTransferAccountCard.vue'
import {
  isGuestApiError,
  useGuestCampaigns,
  type GuestCreateResponse,
  type GuestOptionsResponse,
} from '~/composables/useGuestCampaigns'

definePageMeta({ layout: false })

const route = useRoute()
const guestCampaigns = useGuestCampaigns()

function generateUuidV4(): string {
  if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
    return crypto.randomUUID()
  }
  const bytes = new Uint8Array(16)
  if (typeof crypto !== 'undefined' && typeof crypto.getRandomValues === 'function') {
    crypto.getRandomValues(bytes)
  } else {
    for (let i = 0; i < 16; i += 1) {
      bytes[i] = Math.floor(Math.random() * 256)
    }
  }
  bytes[6] = (bytes[6] & 0x0f) | 0x40
  bytes[8] = (bytes[8] & 0x3f) | 0x80
  const hex = Array.from(bytes, b => b.toString(16).padStart(2, '0'))
  return `${hex.slice(0, 4).join('')}-${hex.slice(4, 6).join('')}-${hex.slice(6, 8).join('')}-${hex.slice(8, 10).join('')}-${hex.slice(10, 16).join('')}`
}

function getLocalToday(): string {
  const now = new Date()
  const year = now.getFullYear()
  const month = String(now.getMonth() + 1).padStart(2, '0')
  const day = String(now.getDate()).padStart(2, '0')
  return `${year}-${month}-${day}`
}

function parseCourseId(raw: unknown): number | null {
  const val = Array.isArray(raw) ? raw[0] : raw
  if (val === null || val === undefined) return null
  const str = String(val).trim()
  if (!/^\d+$/.test(str)) return null
  const num = Number(str)
  return Number.isSafeInteger(num) && num > 0 ? num : null
}

function isValidHttpUrl(raw: string): boolean {
  try {
    const parsed = new URL(raw)
    return parsed.protocol === 'http:' || parsed.protocol === 'https:'
  } catch {
    return false
  }
}

function isValidEmail(raw: string): boolean {
  return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(raw)
}

function isValidPhone(raw: string): boolean {
  if (!/^[0-9+\-\s]+$/.test(raw)) return false
  const digits = raw.replace(/\D/g, '')
  return digits.length >= 9 && digits.length <= 15
}

type PageStatus =
  | 'loading'
  | 'course_unavailable'
  | 'transfer_account_unavailable'
  | 'error'
  | 'form'
  | 'success'

const pageStatus = ref<PageStatus>('loading')
const loadErrorMessage = ref('')
const optionsData = ref<GuestOptionsResponse | null>(null)
const courseId = ref<number | null>(null)

const step = ref<1 | 2>(1)
const isCheckingNext = ref(false)
const isSubmitting = ref(false)
const priceChangedNotice = ref('')
const topBannerErrors = ref<string[]>([])
const topBannerShowNoDoublePay = ref(false)
const uncertainNotice = ref('')
const fieldErrors = ref<Record<string, string[]>>({})

// Step 1 fields
const title = ref('')
const description = ref('')
const mediaLink = ref('')
const mediaImage = ref<File | null>(null)
const duration = ref<number>(5)
const totalViewsInput = ref<string | number>('1000')
const guestName = ref('')
const guestEmail = ref('')
const guestPhone = ref('')

// Step 2 fields
const slip = ref<File | null>(null)
const transferDate = ref('')
const transferTime = ref('')
const guestTransferRef = ref('')
const hpWebsite = ref('')

// Idempotency key: generated once per form session and kept unchanged on retry
const submissionKey = ref(generateUuidV4())

// Success state
const submittedResult = ref<GuestCreateResponse | null>(null)
const originUrl = ref('')
const linkCopied = ref(false)
let linkCopyTimer: ReturnType<typeof setTimeout> | null = null

const STEP1_FIELDS = new Set([
  'title',
  'description',
  'media_link',
  'media_image',
  'duration',
  'total_views',
  'guest_name',
  'guest_email',
  'guest_phone',
])

const STEP2_FIELDS = new Set([
  'slip',
  'transfer_date',
  'transfer_time',
  'guest_transfer_ref',
])

const QUICK_VIEW_PRESETS = [100, 500, 1000, 5000, 10000]

const pricing = computed(() => optionsData.value?.pricing ?? null)

const availableDurations = computed(() => {
  const list = pricing.value?.durations
  return Array.isArray(list) && list.length > 0 ? list : [5, 10, 15, 30]
})

const availableViewPresets = computed(() => {
  const min = pricing.value?.min_views ?? 100
  const max = pricing.value?.max_views ?? 100000
  return QUICK_VIEW_PRESETS.filter(v => v >= min && v <= max)
})

const parsedViews = computed(() => {
  const trimmed = String(totalViewsInput.value ?? '').trim()
  if (!/^\d+$/.test(trimmed)) return NaN
  return Number(trimmed)
})

function computeBudget(views: number, dur: number, pricePerSec: number): number {
  if (!Number.isFinite(views) || views <= 0 || !Number.isFinite(dur) || dur <= 0 || !Number.isFinite(pricePerSec) || pricePerSec < 0) {
    return 0
  }
  return Math.round(views * dur * pricePerSec * 100) / 100
}

const budgetAmount = computed(() => {
  const p = pricing.value?.price_per_view_second ?? 0
  return computeBudget(parsedViews.value, duration.value, p)
})

const formattedBudget = computed(() =>
  budgetAmount.value.toLocaleString('th-TH', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  }),
)

const trackingFullUrl = computed(() => {
  if (!submittedResult.value) return ''
  const path = submittedResult.value.tracking_path || ''
  if (/^https?:\/\//i.test(path)) return path
  const normalizedPath = path.startsWith('/') ? path : `/${path}`
  return `${originUrl.value}${normalizedPath}`
})

useHead(() => ({
  title: optionsData.value?.course?.title
    ? `ลงโฆษณาในรายวิชา ${optionsData.value.course.title}`
    : 'ลงโฆษณาในรายวิชา',
  meta: [{ name: 'robots', content: 'noindex' }],
}))

function getFieldError(key: string): string {
  return fieldErrors.value[key]?.[0] || ''
}

function clearFieldError(key: string) {
  if (fieldErrors.value[key]) {
    const next = { ...fieldErrors.value }
    delete next[key]
    fieldErrors.value = next
  }
}

function syncDefaultsFromOptions(data: GuestOptionsResponse, isInitial: boolean) {
  const durations = data.pricing?.durations || []
  if (durations.length > 0 && (isInitial || !durations.includes(duration.value))) {
    duration.value = durations[0]
  }
  if (isInitial) {
    const minV = data.pricing?.min_views ?? 100
    const maxV = data.pricing?.max_views ?? 100000
    const defaultViews = 1000 >= minV && 1000 <= maxV ? 1000 : minV
    totalViewsInput.value = String(defaultViews)
  }
}

function applyBlockedStatus(data: GuestOptionsResponse): boolean {
  if (!data.accepting) {
    if (data.blocked_reason === 'transfer_account_unavailable') {
      pageStatus.value = 'transfer_account_unavailable'
    } else {
      pageStatus.value = 'course_unavailable'
    }
    return true
  }
  if (!data.transfer_account) {
    pageStatus.value = 'transfer_account_unavailable'
    return true
  }
  if (!data.course) {
    pageStatus.value = 'course_unavailable'
    return true
  }
  return false
}

async function loadInitialOptions() {
  loadErrorMessage.value = ''
  const id = parseCourseId(route.query.course_id)
  courseId.value = id

  if (id === null) {
    pageStatus.value = 'course_unavailable'
    return
  }

  pageStatus.value = 'loading'
  try {
    const res = await guestCampaigns.options(id)
    optionsData.value = res
    if (applyBlockedStatus(res)) return
    syncDefaultsFromOptions(res, true)
    pageStatus.value = 'form'
  } catch (err) {
    if (isGuestApiError(err)) {
      if (err.kind === 'not_found') {
        pageStatus.value = 'course_unavailable'
        return
      }
      loadErrorMessage.value = err.message
    } else {
      loadErrorMessage.value = 'ไม่สามารถโหลดข้อมูลได้ กรุณาลองใหม่อีกครั้ง'
    }
    pageStatus.value = 'error'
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

function validateStep1(): Record<string, string[]> {
  const errs: Record<string, string[]> = {}
  const trimmedTitle = title.value.trim()
  const trimmedDesc = description.value.trim()
  const trimmedLink = mediaLink.value.trim()
  const trimmedName = guestName.value.trim()
  const trimmedEmail = guestEmail.value.trim()
  const trimmedPhone = guestPhone.value.trim()

  if (!trimmedTitle) {
    errs.title = ['กรุณากรอกชื่อโฆษณา']
  } else if (trimmedTitle.length > 255) {
    errs.title = ['ชื่อโฆษณาต้องไม่เกิน 255 ตัวอักษร']
  }

  if (trimmedDesc.length > 5000) {
    errs.description = ['รายละเอียดต้องไม่เกิน 5,000 ตัวอักษร']
  }

  if (trimmedLink) {
    if (trimmedLink.length > 255) {
      errs.media_link = ['ลิงก์ปลายทางต้องไม่เกิน 255 ตัวอักษร']
    } else if (!isValidHttpUrl(trimmedLink)) {
      errs.media_link = ['ลิงก์ต้องขึ้นต้นด้วย http:// หรือ https:// และเป็น URL ที่ถูกต้อง']
    }
  }

  if (!mediaImage.value) {
    errs.media_image = ['กรุณาเลือกรูปโฆษณา']
  }

  if (!availableDurations.value.includes(duration.value)) {
    errs.duration = ['กรุณาเลือกจำนวนวินาทีต่อวิวจากตัวเลือกที่กำหนด']
  }

  const minV = pricing.value?.min_views ?? 1
  const maxV = pricing.value?.max_views ?? 1000000
  const views = parsedViews.value
  if (!Number.isInteger(views)) {
    errs.total_views = ['กรุณากรอกจำนวนวิวเป็นจำนวนเต็ม']
  } else if (views < minV || views > maxV) {
    errs.total_views = [`จำนวนวิวต้องอยู่ระหว่าง ${minV.toLocaleString('th-TH')} ถึง ${maxV.toLocaleString('th-TH')} วิว`]
  }

  if (!trimmedName) {
    errs.guest_name = ['กรุณากรอกชื่อผู้ติดต่อหรือชื่อร้าน']
  } else if (trimmedName.length > 150) {
    errs.guest_name = ['ชื่อผู้ติดต่อหรือชื่อร้านต้องไม่เกิน 150 ตัวอักษร']
  }

  if (!trimmedEmail && !trimmedPhone) {
    errs.guest_email = ['กรุณากรอกอีเมลหรือเบอร์โทรศัพท์อย่างน้อย 1 ช่องทาง']
    errs.guest_phone = ['กรุณากรอกอีเมลหรือเบอร์โทรศัพท์อย่างน้อย 1 ช่องทาง']
  } else {
    if (trimmedEmail && !isValidEmail(trimmedEmail)) {
      errs.guest_email = ['รูปแบบอีเมลไม่ถูกต้อง']
    }
    if (trimmedPhone && !isValidPhone(trimmedPhone)) {
      errs.guest_phone = ['เบอร์โทรศัพท์ใช้ได้เฉพาะตัวเลข 0-9, +, -, ช่องว่าง และต้องมีตัวเลข 9–15 หลัก']
    }
  }

  return errs
}

function validateStep2(): Record<string, string[]> {
  const errs: Record<string, string[]> = {}
  if (!slip.value) {
    errs.slip = ['กรุณาแนบสลิปการโอนเงิน']
  }
  if (!transferDate.value) {
    errs.transfer_date = ['กรุณาเลือกวันที่โอนเงิน']
  } else if (transferDate.value > getLocalToday()) {
    errs.transfer_date = ['วันที่โอนเงินต้องไม่เกินวันปัจจุบัน']
  }
  if (!transferTime.value) {
    errs.transfer_time = ['กรุณาระบุเวลาที่โอนเงิน']
  }
  if (guestTransferRef.value.trim().length > 100) {
    errs.guest_transfer_ref = ['หมายเลขอ้างอิงต้องไม่เกิน 100 ตัวอักษร']
  }
  return errs
}

async function handleNextStep() {
  if (isCheckingNext.value || courseId.value === null) return

  priceChangedNotice.value = ''
  topBannerErrors.value = []
  topBannerShowNoDoublePay.value = false
  uncertainNotice.value = ''

  const errs = validateStep1()
  fieldErrors.value = errs
  const firstKey = Object.keys(errs)[0]
  if (firstKey) {
    await scrollToField(firstKey)
    return
  }

  const prevPricePerSec = pricing.value?.price_per_view_second ?? 0
  const prevBudget = budgetAmount.value

  isCheckingNext.value = true
  try {
    const fresh = await guestCampaigns.options(courseId.value)
    optionsData.value = fresh

    if (applyBlockedStatus(fresh)) return

    const newPricePerSec = fresh.pricing.price_per_view_second
    const durationStillValid = fresh.pricing.durations.includes(duration.value)
    const views = parsedViews.value
    const viewsStillValid =
      Number.isInteger(views) &&
      views >= fresh.pricing.min_views &&
      views <= fresh.pricing.max_views
    const newBudget = computeBudget(views, duration.value, newPricePerSec)

    if (!durationStillValid) {
      syncDefaultsFromOptions(fresh, false)
    }

    if (
      newPricePerSec !== prevPricePerSec ||
      newBudget !== prevBudget ||
      !durationStillValid ||
      !viewsStillValid
    ) {
      priceChangedNotice.value =
        'ราคาหรือเงื่อนไขแพ็กเกจมีการอัปเดต กรุณาตรวจสอบยอดชำระใหม่อีกครั้งก่อนไปขั้นตอนถัดไป'
      step.value = 1
      await nextTick()
      window.scrollTo({ top: 0, behavior: 'smooth' })
      return
    }

    step.value = 2
    await nextTick()
    window.scrollTo({ top: 0, behavior: 'smooth' })
  } catch (err) {
    const msg = isGuestApiError(err)
      ? err.message
      : 'ไม่สามารถตรวจสอบราคาล่าสุดได้ กรุณาลองใหม่อีกครั้ง'
    topBannerErrors.value = [msg]
    topBannerShowNoDoublePay.value = false
  } finally {
    isCheckingNext.value = false
  }
}

function goBackToStep1() {
  if (isSubmitting.value) return
  step.value = 1
  window.scrollTo({ top: 0, behavior: 'smooth' })
}

async function handleSubmit() {
  if (isSubmitting.value || courseId.value === null) return

  topBannerErrors.value = []
  topBannerShowNoDoublePay.value = false
  uncertainNotice.value = ''

  const step1Errs = validateStep1()
  if (Object.keys(step1Errs).length > 0) {
    fieldErrors.value = step1Errs
    step.value = 1
    await scrollToField(Object.keys(step1Errs)[0])
    return
  }

  const step2Errs = validateStep2()
  if (Object.keys(step2Errs).length > 0) {
    fieldErrors.value = step2Errs
    await scrollToField(Object.keys(step2Errs)[0])
    return
  }

  fieldErrors.value = {}
  isSubmitting.value = true

  const fd = new FormData()
  fd.append('course_id', String(courseId.value))
  fd.append('title', title.value.trim())
  const trimmedDesc = description.value.trim()
  if (trimmedDesc) fd.append('description', trimmedDesc)
  const trimmedLink = mediaLink.value.trim()
  if (trimmedLink) fd.append('media_link', trimmedLink)
  if (mediaImage.value) fd.append('media_image', mediaImage.value)
  fd.append('duration', String(duration.value))
  fd.append('total_views', String(parsedViews.value))
  fd.append('budget_amount', budgetAmount.value.toFixed(2))
  if (slip.value) fd.append('slip', slip.value)
  fd.append('transfer_date', transferDate.value)
  fd.append('transfer_time', transferTime.value)
  fd.append('guest_name', guestName.value.trim())
  const trimmedEmail = guestEmail.value.trim()
  if (trimmedEmail) fd.append('guest_email', trimmedEmail)
  const trimmedPhone = guestPhone.value.trim()
  if (trimmedPhone) fd.append('guest_phone', trimmedPhone)
  const trimmedRef = guestTransferRef.value.trim()
  if (trimmedRef) fd.append('guest_transfer_ref', trimmedRef)
  fd.append('submission_key', submissionKey.value)
  if (hpWebsite.value) fd.append('hp_website', hpWebsite.value)

  try {
    const res = await guestCampaigns.create(fd)
    submittedResult.value = res
    pageStatus.value = 'success'
    await nextTick()
    window.scrollTo({ top: 0, behavior: 'smooth' })
  } catch (err) {
    if (isGuestApiError(err)) {
      if (err.kind === 'uncertain') {
        uncertainNotice.value =
          'ยังยืนยันผลไม่ได้ อย่าโอนเงินซ้ำ กดส่งอีกครั้งได้ ระบบจะไม่สร้างรายการซ้ำ'
        await nextTick()
        window.scrollTo({ top: 0, behavior: 'smooth' })
        return
      }

      if (err.kind === 'validation') {
        const mapped: Record<string, string[]> = {}
        const unmappedMessages: string[] = []
        let firstStep1Key: string | null = null
        let firstStep2Key: string | null = null

        for (const [key, msgs] of Object.entries(err.errors)) {
          if (STEP1_FIELDS.has(key)) {
            mapped[key] = msgs
            if (!firstStep1Key) firstStep1Key = key
          } else if (STEP2_FIELDS.has(key)) {
            mapped[key] = msgs
            if (!firstStep2Key) firstStep2Key = key
          } else {
            unmappedMessages.push(...msgs)
          }
        }

        fieldErrors.value = mapped

        if (unmappedMessages.length > 0) {
          topBannerErrors.value = unmappedMessages
          topBannerShowNoDoublePay.value = true
        } else if (Object.keys(mapped).length === 0) {
          topBannerErrors.value = [err.message]
          topBannerShowNoDoublePay.value = true
        }

        if (firstStep1Key) {
          step.value = 1
          await scrollToField(firstStep1Key)
        } else if (firstStep2Key) {
          await scrollToField(firstStep2Key)
        } else {
          await nextTick()
          window.scrollTo({ top: 0, behavior: 'smooth' })
        }
        return
      }

      if (err.kind === 'rate_limit') {
        topBannerErrors.value = [err.message]
        topBannerShowNoDoublePay.value = true
        await nextTick()
        window.scrollTo({ top: 0, behavior: 'smooth' })
        return
      }

      topBannerErrors.value = [err.message]
      topBannerShowNoDoublePay.value = true
      await nextTick()
      window.scrollTo({ top: 0, behavior: 'smooth' })
    } else {
      uncertainNotice.value =
        'ยังยืนยันผลไม่ได้ อย่าโอนเงินซ้ำ กดส่งอีกครั้งได้ ระบบจะไม่สร้างรายการซ้ำ'
      await nextTick()
      window.scrollTo({ top: 0, behavior: 'smooth' })
    }
  } finally {
    isSubmitting.value = false
  }
}

function fallbackCopyText(text: string): boolean {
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

async function copyTrackingLink() {
  const url = trackingFullUrl.value
  if (!url) return
  let ok = false
  if (typeof navigator !== 'undefined' && navigator.clipboard?.writeText) {
    try {
      await navigator.clipboard.writeText(url)
      ok = true
    } catch {
      ok = fallbackCopyText(url)
    }
  } else {
    ok = fallbackCopyText(url)
  }
  if (ok) {
    linkCopied.value = true
    if (linkCopyTimer) clearTimeout(linkCopyTimer)
    linkCopyTimer = setTimeout(() => {
      linkCopied.value = false
    }, 2500)
  }
}

function handleBeforeUnload(event: BeforeUnloadEvent) {
  if (pageStatus.value === 'form' && step.value === 2 && !submittedResult.value) {
    event.preventDefault()
    event.returnValue = ''
  }
}

onMounted(() => {
  originUrl.value = window.location.origin
  window.addEventListener('beforeunload', handleBeforeUnload)
  loadInitialOptions()
})

onBeforeUnmount(() => {
  window.removeEventListener('beforeunload', handleBeforeUnload)
  if (linkCopyTimer) clearTimeout(linkCopyTimer)
})
</script>

<template>
  <div class="min-h-screen w-full overflow-x-hidden bg-vikinger-light px-3 py-5 text-gray-800 sm:px-6 sm:py-8 dark:bg-vikinger-dark dark:text-gray-100">
    <div class="mx-auto w-full max-w-3xl">
      <!-- Brand Header -->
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
              ลงโฆษณาในรายวิชา
            </h1>
          </div>
        </div>
        <NuxtLink
          to="/courses"
          class="inline-flex min-h-[44px] flex-shrink-0 items-center justify-center gap-1.5 whitespace-nowrap rounded-lg border border-gray-200 bg-white px-3.5 py-2 text-sm font-medium text-gray-700 shadow-sm transition hover:border-vikinger-purple hover:text-vikinger-purple dark:border-vikinger-dark-50/40 dark:bg-vikinger-dark-100 dark:text-gray-200"
        >
          <Icon icon="heroicons:arrow-left" class="h-4 w-4 flex-shrink-0" />
          <span>หน้ารายวิชา</span>
        </NuxtLink>
      </header>

      <!-- Loading State -->
      <div
        v-if="pageStatus === 'loading'"
        class="rounded-xl border border-gray-100 bg-white p-8 text-center shadow-sm dark:border-vikinger-dark-50/30 dark:bg-vikinger-dark-100"
      >
        <Icon icon="svg-spinners:ring-resize" class="mx-auto h-10 w-10 text-vikinger-purple" />
        <p class="mt-3 text-sm font-medium text-gray-600 dark:text-gray-300">
          กำลังโหลดข้อมูลแพ็กเกจโฆษณา...
        </p>
      </div>

      <!-- Blocked: Course Unavailable -->
      <div
        v-else-if="pageStatus === 'course_unavailable'"
        class="rounded-xl border border-gray-100 bg-white p-6 text-center shadow-sm sm:p-10 dark:border-vikinger-dark-50/30 dark:bg-vikinger-dark-100"
      >
        <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-gray-100 text-gray-500 dark:bg-vikinger-dark-200 dark:text-gray-400">
          <Icon icon="heroicons:exclamation-circle" class="h-8 w-8" />
        </div>
        <h2 class="mt-4 text-xl font-bold text-gray-900 dark:text-white">
          รายวิชานี้ไม่เปิดรับโฆษณา
        </h2>
        <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">
          ไม่พบรายวิชาที่ระบุ หรือรายวิชานี้ยังไม่เปิดรับการลงโฆษณาในขณะนี้
        </p>
        <NuxtLink
          to="/courses"
          class="mt-6 inline-flex min-h-[44px] items-center justify-center gap-2 rounded-lg bg-vikinger-purple px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-vikinger-purple/90"
        >
          <Icon icon="heroicons:arrow-left" class="h-4 w-4" />
          <span>กลับไปดูรายวิชาอื่น</span>
        </NuxtLink>
      </div>

      <!-- Blocked: Transfer Account Unavailable -->
      <div
        v-else-if="pageStatus === 'transfer_account_unavailable'"
        class="rounded-xl border border-gray-100 bg-white p-6 text-center shadow-sm sm:p-10 dark:border-vikinger-dark-50/30 dark:bg-vikinger-dark-100"
      >
        <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-amber-100 text-amber-600 dark:bg-amber-950/50 dark:text-amber-400">
          <Icon icon="heroicons:clock" class="h-8 w-8" />
        </div>
        <h2 class="mt-4 text-xl font-bold text-gray-900 dark:text-white">
          ยังไม่เปิดรับโฆษณาจากบุคคลทั่วไป
        </h2>
        <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">
          ช่องทางรับชำระเงินสำหรับผู้ลงโฆษณาบุคคลทั่วไปยังไม่พร้อมใช้งานในขณะนี้
        </p>
        <NuxtLink
          to="/courses"
          class="mt-6 inline-flex min-h-[44px] items-center justify-center gap-2 rounded-lg bg-vikinger-purple px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-vikinger-purple/90"
        >
          <Icon icon="heroicons:arrow-left" class="h-4 w-4" />
          <span>กลับไปหน้ารายวิชา</span>
        </NuxtLink>
      </div>

      <!-- Load Error -->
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
          {{ loadErrorMessage }}
        </p>
        <button
          type="button"
          class="mt-6 inline-flex min-h-[44px] items-center justify-center gap-2 rounded-lg bg-vikinger-purple px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-vikinger-purple/90"
          @click="loadInitialOptions"
        >
          <Icon icon="heroicons:arrow-path" class="h-4 w-4" />
          <span>ลองใหม่</span>
        </button>
      </div>

      <!-- Success State -->
      <div
        v-else-if="pageStatus === 'success' && submittedResult"
        class="rounded-xl border border-gray-100 bg-white p-5 shadow-sm sm:p-8 dark:border-vikinger-dark-50/30 dark:bg-vikinger-dark-100"
      >
        <div class="text-center">
          <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-emerald-100 text-emerald-600 dark:bg-emerald-950/50 dark:text-emerald-400">
            <Icon icon="heroicons:check-circle" class="h-10 w-10" />
          </div>
          <h2 class="mt-4 text-xl font-bold text-gray-900 sm:text-2xl dark:text-white">
            ส่งคำขอลงโฆษณาเรียบร้อยแล้ว
          </h2>
          <p class="mt-1.5 text-sm text-gray-600 dark:text-gray-300">
            ทีมงานจะตรวจสอบโฆษณาและหลักฐานการโอนเงินของคุณโดยเร็วที่สุด
          </p>
        </div>

        <div
          v-if="submittedResult.replayed"
          class="mt-5 flex items-start gap-2.5 rounded-xl border border-sky-200 bg-sky-50 p-3.5 text-sm text-sky-900 dark:border-sky-500/30 dark:bg-sky-950/40 dark:text-sky-100"
        >
          <Icon icon="heroicons:information-circle" class="mt-0.5 h-5 w-5 flex-shrink-0 text-sky-600 dark:text-sky-400" />
          <p class="min-w-0 flex-1 break-words font-medium">
            ระบบได้รับรายการนี้ไว้แล้ว
          </p>
        </div>

        <!-- Important Warning -->
        <div class="mt-5 flex items-start gap-3 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-500/40 dark:bg-amber-950/40 dark:text-amber-100">
          <Icon icon="heroicons:shield-exclamation" class="mt-0.5 h-5 w-5 flex-shrink-0 text-amber-600 dark:text-amber-400" />
          <p class="min-w-0 flex-1 break-words font-medium leading-relaxed">
            เก็บลิงก์นี้ไว้ เป็นทางเดียวที่ใช้ดูผลและแก้ไข ถ้าทำหายต้องติดต่อผู้ดูแลระบบ อย่าส่งต่อให้คนอื่น
          </p>
        </div>

        <!-- Tracking URL Box -->
        <div class="mt-5 rounded-xl border border-gray-200 bg-gray-50 p-4 dark:border-vikinger-dark-50/40 dark:bg-vikinger-dark-200">
          <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
            ลิงก์สำหรับติดตามสถานะโฆษณา
          </p>
          <p class="mt-2 select-all break-all rounded-lg border border-gray-200 bg-white px-3 py-2.5 font-mono text-sm text-gray-900 dark:border-vikinger-dark-50/40 dark:bg-vikinger-dark-100 dark:text-gray-100">
            {{ trackingFullUrl }}
          </p>

          <div class="mt-4 flex flex-col gap-2.5 sm:flex-row">
            <button
              type="button"
              class="inline-flex min-h-[44px] flex-1 items-center justify-center gap-2 rounded-lg border border-vikinger-purple bg-white px-4 py-2.5 text-sm font-semibold text-vikinger-purple transition hover:bg-vikinger-purple/10 dark:bg-vikinger-dark-100 dark:text-indigo-300 dark:hover:bg-vikinger-purple/20"
              @click="copyTrackingLink"
            >
              <Icon
                :icon="linkCopied ? 'heroicons:clipboard-document-check' : 'heroicons:clipboard-document'"
                class="h-5 w-5 flex-shrink-0"
              />
              <span>{{ linkCopied ? 'คัดลอกลิงก์แล้ว' : 'คัดลอกลิงก์ติดตาม' }}</span>
            </button>

            <NuxtLink
              :to="submittedResult.tracking_path"
              class="inline-flex min-h-[44px] flex-1 items-center justify-center gap-2 rounded-lg bg-vikinger-purple px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-vikinger-purple/90"
            >
              <Icon icon="heroicons:arrow-top-right-on-square" class="h-5 w-5 flex-shrink-0" />
              <span>เปิดหน้าติดตามสถานะ</span>
            </NuxtLink>
          </div>
        </div>
      </div>

      <!-- Main Wizard Card (HopeUI Pro Wizard structure, Vikinger Purple branding) -->
      <div
        v-else-if="pageStatus === 'form' && optionsData"
        class="rounded-xl border border-gray-100 bg-white shadow-sm dark:border-vikinger-dark-50/30 dark:bg-vikinger-dark-100"
      >
        <!-- Card Header -->
        <div class="border-b border-gray-100 p-4 sm:p-6 dark:border-vikinger-dark-50/30">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="min-w-0 flex-1 break-words">
              <p class="text-xs font-medium text-gray-500 dark:text-gray-400">รายวิชาที่ลงโฆษณา</p>
              <h2 class="mt-0.5 text-lg font-bold text-gray-900 sm:text-xl dark:text-white">
                {{ optionsData.course?.title }}
              </h2>
            </div>
            <span class="flex-shrink-0 whitespace-nowrap rounded-full bg-vikinger-purple/10 px-3 py-1 text-xs font-semibold text-vikinger-purple dark:bg-vikinger-purple/20 dark:text-indigo-300">
              ขั้นตอน {{ step }} จาก 2
            </span>
          </div>

          <!-- HopeUI Stepper Tiles -->
          <ul class="mt-5 grid grid-cols-1 gap-3 sm:grid-cols-2 sm:gap-4">
            <li class="w-full">
              <div
                class="flex items-center gap-3 rounded-lg p-3.5 transition"
                :class="
                  step === 2
                    ? 'bg-emerald-500 text-white'
                    : 'bg-vikinger-purple text-white shadow-sm'
                "
              >
                <div
                  class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-full bg-white"
                  :class="step === 2 ? 'text-emerald-600' : 'text-vikinger-purple'"
                >
                  <Icon
                    :icon="step === 2 ? 'heroicons:check' : 'heroicons:document-text'"
                    class="h-5 w-5"
                  />
                </div>
                <div class="min-w-0 flex-1 break-words">
                  <p class="text-xs opacity-90">ขั้นที่ 1</p>
                  <p class="text-sm font-semibold sm:text-base">โฆษณาและผู้ติดต่อ</p>
                </div>
              </div>
            </li>

            <li class="w-full">
              <div
                class="flex items-center gap-3 rounded-lg p-3.5 transition"
                :class="
                  step === 2
                    ? 'bg-vikinger-purple text-white shadow-sm'
                    : 'bg-vikinger-purple/10 text-vikinger-purple dark:bg-vikinger-dark-200 dark:text-gray-300'
                "
              >
                <div
                  class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-full"
                  :class="
                    step === 2
                      ? 'bg-white text-vikinger-purple'
                      : 'bg-vikinger-purple text-white dark:bg-vikinger-dark-100 dark:text-indigo-300'
                  "
                >
                  <Icon icon="heroicons:banknotes" class="h-5 w-5" />
                </div>
                <div class="min-w-0 flex-1 break-words">
                  <p class="text-xs opacity-85">ขั้นที่ 2</p>
                  <p class="text-sm font-semibold sm:text-base">โอนเงินและแนบสลิป</p>
                </div>
              </div>
            </li>
          </ul>
        </div>

        <!-- Card Body -->
        <form class="relative p-4 sm:p-6" novalidate @submit.prevent="step === 1 ? handleNextStep() : handleSubmit()">
          <!-- Honeypot field (off-screen, sent only if non-empty) -->
          <input
            v-model="hpWebsite"
            type="text"
            name="hp_website"
            aria-hidden="true"
            tabindex="-1"
            autocomplete="off"
            class="pointer-events-none absolute -left-[9999px] h-px w-px opacity-0"
          />

          <!-- Uncertain Submission Warning -->
          <div
            v-if="uncertainNotice"
            class="mb-5 flex items-start gap-3 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-500/40 dark:bg-amber-950/40 dark:text-amber-100"
          >
            <Icon icon="heroicons:exclamation-triangle" class="mt-0.5 h-5 w-5 flex-shrink-0 text-amber-600 dark:text-amber-400" />
            <p class="min-w-0 flex-1 break-words font-semibold leading-relaxed">
              {{ uncertainNotice }}
            </p>
          </div>

          <!-- Price Changed Notice -->
          <div
            v-if="priceChangedNotice"
            class="mb-5 flex items-start gap-3 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-500/40 dark:bg-amber-950/40 dark:text-amber-100"
          >
            <Icon icon="heroicons:information-circle" class="mt-0.5 h-5 w-5 flex-shrink-0 text-amber-600 dark:text-amber-400" />
            <p class="min-w-0 flex-1 break-words font-medium leading-relaxed">
              {{ priceChangedNotice }}
            </p>
          </div>

          <!-- Top-level / Unmapped Validation Errors -->
          <div
            v-if="topBannerErrors.length > 0"
            class="mb-5 space-y-2 rounded-xl border border-rose-300 bg-rose-50 p-4 text-sm text-rose-900 dark:border-rose-500/40 dark:bg-rose-950/40 dark:text-rose-100"
          >
            <div class="flex items-start gap-2.5">
              <Icon icon="heroicons:exclamation-circle" class="mt-0.5 h-5 w-5 flex-shrink-0 text-rose-600 dark:text-rose-400" />
              <div class="min-w-0 flex-1 space-y-1 break-words">
                <p v-for="(msg, idx) in topBannerErrors" :key="idx" class="font-medium">
                  {{ msg }}
                </p>
                <p v-if="topBannerShowNoDoublePay" class="pt-1 font-bold text-rose-700 dark:text-rose-300">
                  หากโอนเงินแล้วอย่าโอนซ้ำ
                </p>
              </div>
            </div>
          </div>

          <!-- STEP 1: Ad & Contact -->
          <div v-if="step === 1" class="space-y-6">
            <section class="space-y-4">
              <h3 class="border-b border-gray-100 pb-2 text-base font-bold text-gray-900 dark:border-vikinger-dark-50/30 dark:text-white">
                รายละเอียดโฆษณา
              </h3>

              <!-- Title -->
              <div data-field="title">
                <label for="ad-title" class="mb-2 block text-sm font-semibold text-gray-800 dark:text-gray-200">
                  ชื่อโฆษณา <span class="text-rose-500">*</span>
                </label>
                <input
                  id="ad-title"
                  v-model="title"
                  type="text"
                  maxlength="255"
                  placeholder="เช่น คอร์สติวเข้ม หรือโปรโมชันร้านของคุณ"
                  class="min-h-[44px] w-full rounded-lg border bg-white px-3.5 py-2.5 text-base text-gray-900 placeholder-gray-400 outline-none transition focus:border-vikinger-purple focus:ring-2 focus:ring-vikinger-purple/20 sm:text-sm dark:bg-vikinger-dark-200 dark:text-white dark:placeholder-gray-500"
                  :class="getFieldError('title') ? 'border-rose-400 dark:border-rose-500' : 'border-gray-300 dark:border-vikinger-dark-50/50'"
                  @input="clearFieldError('title')"
                />
                <p v-if="getFieldError('title')" class="mt-1.5 text-sm font-medium text-rose-600 dark:text-rose-400">
                  {{ getFieldError('title') }}
                </p>
              </div>

              <!-- Description -->
              <div data-field="description">
                <label for="ad-description" class="mb-2 block text-sm font-semibold text-gray-800 dark:text-gray-200">
                  รายละเอียดเพิ่มเติม (ไม่บังคับ)
                </label>
                <textarea
                  id="ad-description"
                  v-model="description"
                  rows="3"
                  maxlength="5000"
                  placeholder="ข้อความแนะนำสินค้า บริการ หรือโปรโมชัน"
                  class="min-h-[88px] w-full rounded-lg border bg-white px-3.5 py-2.5 text-base text-gray-900 placeholder-gray-400 outline-none transition focus:border-vikinger-purple focus:ring-2 focus:ring-vikinger-purple/20 sm:text-sm dark:bg-vikinger-dark-200 dark:text-white dark:placeholder-gray-500"
                  :class="getFieldError('description') ? 'border-rose-400 dark:border-rose-500' : 'border-gray-300 dark:border-vikinger-dark-50/50'"
                  @input="clearFieldError('description')"
                />
                <p v-if="getFieldError('description')" class="mt-1.5 text-sm font-medium text-rose-600 dark:text-rose-400">
                  {{ getFieldError('description') }}
                </p>
              </div>

              <!-- Media Link -->
              <div data-field="media_link">
                <label for="ad-link" class="mb-2 block text-sm font-semibold text-gray-800 dark:text-gray-200">
                  ลิงก์ปลายทาง (ไม่บังคับ)
                </label>
                <input
                  id="ad-link"
                  v-model="mediaLink"
                  type="url"
                  maxlength="255"
                  placeholder="https://example.com"
                  class="min-h-[44px] w-full rounded-lg border bg-white px-3.5 py-2.5 text-base text-gray-900 placeholder-gray-400 outline-none transition focus:border-vikinger-purple focus:ring-2 focus:ring-vikinger-purple/20 sm:text-sm dark:bg-vikinger-dark-200 dark:text-white dark:placeholder-gray-500"
                  :class="getFieldError('media_link') ? 'border-rose-400 dark:border-rose-500' : 'border-gray-300 dark:border-vikinger-dark-50/50'"
                  @input="clearFieldError('media_link')"
                />
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                  รองรับเฉพาะลิงก์ที่ขึ้นต้นด้วย http:// หรือ https://
                </p>
                <p v-if="getFieldError('media_link')" class="mt-1.5 text-sm font-medium text-rose-600 dark:text-rose-400">
                  {{ getFieldError('media_link') }}
                </p>
              </div>

              <!-- Media Image -->
              <div data-field="media_image">
                <GuestImagePicker
                  v-model="mediaImage"
                  kind="media"
                  label="รูปภาพโฆษณา"
                  :required="true"
                  :error="getFieldError('media_image')"
                  @update:model-value="clearFieldError('media_image')"
                />
              </div>
            </section>

            <!-- Package Selection -->
            <section class="space-y-4">
              <h3 class="border-b border-gray-100 pb-2 text-base font-bold text-gray-900 dark:border-vikinger-dark-50/30 dark:text-white">
                เลือกแพ็กเกจการแสดงผล
              </h3>

              <!-- Duration -->
              <div data-field="duration">
                <label class="mb-2 block text-sm font-semibold text-gray-800 dark:text-gray-200">
                  ระยะเวลาแสดงต่อวิว (วินาที) <span class="text-rose-500">*</span>
                </label>
                <div class="flex flex-wrap gap-2">
                  <button
                    v-for="d in availableDurations"
                    :key="d"
                    type="button"
                    class="inline-flex min-h-[44px] flex-shrink-0 items-center justify-center whitespace-nowrap rounded-lg border px-4 py-2 text-sm font-semibold transition"
                    :class="
                      duration === d
                        ? 'border-vikinger-purple bg-vikinger-purple text-white shadow-sm'
                        : 'border-gray-300 bg-white text-gray-700 hover:border-vikinger-purple hover:text-vikinger-purple dark:border-vikinger-dark-50/50 dark:bg-vikinger-dark-200 dark:text-gray-200'
                    "
                    @click="duration = d; clearFieldError('duration')"
                  >
                    {{ d }} วินาที
                  </button>
                </div>
                <p v-if="getFieldError('duration')" class="mt-1.5 text-sm font-medium text-rose-600 dark:text-rose-400">
                  {{ getFieldError('duration') }}
                </p>
              </div>

              <!-- Total Views -->
              <div data-field="total_views">
                <label for="ad-views" class="mb-2 block text-sm font-semibold text-gray-800 dark:text-gray-200">
                  จำนวนวิวที่ต้องการ <span class="text-rose-500">*</span>
                </label>
                <div v-if="availableViewPresets.length > 0" class="mb-2.5 flex flex-wrap gap-2">
                  <button
                    v-for="preset in availableViewPresets"
                    :key="preset"
                    type="button"
                    class="inline-flex min-h-[44px] flex-shrink-0 items-center justify-center whitespace-nowrap rounded-lg border px-3.5 py-2 text-sm font-semibold transition"
                    :class="
                      parsedViews === preset
                        ? 'border-vikinger-purple bg-vikinger-purple text-white shadow-sm'
                        : 'border-gray-300 bg-white text-gray-700 hover:border-vikinger-purple hover:text-vikinger-purple dark:border-vikinger-dark-50/50 dark:bg-vikinger-dark-200 dark:text-gray-200'
                    "
                    @click="totalViewsInput = String(preset); clearFieldError('total_views')"
                  >
                    {{ preset.toLocaleString('th-TH') }} วิว
                  </button>
                </div>

                <input
                  id="ad-views"
                  v-model="totalViewsInput"
                  type="number"
                  inputmode="numeric"
                  step="1"
                  :min="pricing?.min_views"
                  :max="pricing?.max_views"
                  class="min-h-[44px] w-full rounded-lg border bg-white px-3.5 py-2.5 text-base text-gray-900 outline-none transition focus:border-vikinger-purple focus:ring-2 focus:ring-vikinger-purple/20 sm:text-sm dark:bg-vikinger-dark-200 dark:text-white"
                  :class="getFieldError('total_views') ? 'border-rose-400 dark:border-rose-500' : 'border-gray-300 dark:border-vikinger-dark-50/50'"
                  @input="clearFieldError('total_views')"
                />
                <p v-if="pricing" class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                  ระบุได้ตั้งแต่ {{ pricing.min_views.toLocaleString('th-TH') }} ถึง {{ pricing.max_views.toLocaleString('th-TH') }} วิว (จำนวนเต็ม)
                </p>
                <p v-if="getFieldError('total_views')" class="mt-1.5 text-sm font-medium text-rose-600 dark:text-rose-400">
                  {{ getFieldError('total_views') }}
                </p>
              </div>

              <!-- Live Price Box -->
              <div class="rounded-xl border border-vikinger-purple/25 bg-vikinger-purple/5 p-4 dark:border-vikinger-purple/35 dark:bg-vikinger-purple/10">
                <div class="flex flex-wrap items-center justify-between gap-2">
                  <div class="min-w-0 flex-1 break-words">
                    <p class="text-sm font-semibold text-gray-800 dark:text-gray-100">
                      ยอดชำระรวมโดยประมาณ
                    </p>
                    <p class="mt-0.5 text-xs text-gray-600 dark:text-gray-300">
                      {{ Number.isFinite(parsedViews) ? parsedViews.toLocaleString('th-TH') : '0' }} วิว × {{ duration }} วินาที × {{ pricing?.price_per_view_second ?? 0 }} บาท
                    </p>
                  </div>
                  <p class="flex-shrink-0 whitespace-nowrap text-2xl font-bold text-vikinger-purple dark:text-indigo-300">
                    ฿{{ formattedBudget }}
                  </p>
                </div>
              </div>
            </section>

            <!-- Contact Info -->
            <section class="space-y-4">
              <div class="border-b border-gray-100 pb-2 dark:border-vikinger-dark-50/30">
                <h3 class="text-base font-bold text-gray-900 dark:text-white">
                  ข้อมูลผู้ติดต่อ
                </h3>
                <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                  กรุณาระบุอีเมลหรือเบอร์โทรศัพท์อย่างน้อย 1 ช่องทาง เพื่อใช้ติดต่อกรณีมีข้อสงสัย
                </p>
              </div>

              <div data-field="guest_name">
                <label for="guest-name" class="mb-2 block text-sm font-semibold text-gray-800 dark:text-gray-200">
                  ชื่อผู้ติดต่อ หรือชื่อร้าน <span class="text-rose-500">*</span>
                </label>
                <input
                  id="guest-name"
                  v-model="guestName"
                  type="text"
                  maxlength="150"
                  placeholder="ชื่อ-นามสกุล หรือชื่อร้าน/แบรนด์"
                  class="min-h-[44px] w-full rounded-lg border bg-white px-3.5 py-2.5 text-base text-gray-900 placeholder-gray-400 outline-none transition focus:border-vikinger-purple focus:ring-2 focus:ring-vikinger-purple/20 sm:text-sm dark:bg-vikinger-dark-200 dark:text-white dark:placeholder-gray-500"
                  :class="getFieldError('guest_name') ? 'border-rose-400 dark:border-rose-500' : 'border-gray-300 dark:border-vikinger-dark-50/50'"
                  @input="clearFieldError('guest_name')"
                />
                <p v-if="getFieldError('guest_name')" class="mt-1.5 text-sm font-medium text-rose-600 dark:text-rose-400">
                  {{ getFieldError('guest_name') }}
                </p>
              </div>

              <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div data-field="guest_email">
                  <label for="guest-email" class="mb-2 block text-sm font-semibold text-gray-800 dark:text-gray-200">
                    อีเมล
                  </label>
                  <input
                    id="guest-email"
                    v-model="guestEmail"
                    type="email"
                    autocomplete="email"
                    placeholder="name@example.com"
                    class="min-h-[44px] w-full rounded-lg border bg-white px-3.5 py-2.5 text-base text-gray-900 placeholder-gray-400 outline-none transition focus:border-vikinger-purple focus:ring-2 focus:ring-vikinger-purple/20 sm:text-sm dark:bg-vikinger-dark-200 dark:text-white dark:placeholder-gray-500"
                    :class="getFieldError('guest_email') ? 'border-rose-400 dark:border-rose-500' : 'border-gray-300 dark:border-vikinger-dark-50/50'"
                    @input="clearFieldError('guest_email'); clearFieldError('guest_phone')"
                  />
                  <p v-if="getFieldError('guest_email')" class="mt-1.5 text-sm font-medium text-rose-600 dark:text-rose-400">
                    {{ getFieldError('guest_email') }}
                  </p>
                </div>

                <div data-field="guest_phone">
                  <label for="guest-phone" class="mb-2 block text-sm font-semibold text-gray-800 dark:text-gray-200">
                    เบอร์โทรศัพท์
                  </label>
                  <input
                    id="guest-phone"
                    v-model="guestPhone"
                    type="tel"
                    autocomplete="tel"
                    placeholder="081-234-5678"
                    class="min-h-[44px] w-full rounded-lg border bg-white px-3.5 py-2.5 text-base text-gray-900 placeholder-gray-400 outline-none transition focus:border-vikinger-purple focus:ring-2 focus:ring-vikinger-purple/20 sm:text-sm dark:bg-vikinger-dark-200 dark:text-white dark:placeholder-gray-500"
                    :class="getFieldError('guest_phone') ? 'border-rose-400 dark:border-rose-500' : 'border-gray-300 dark:border-vikinger-dark-50/50'"
                    @input="clearFieldError('guest_phone'); clearFieldError('guest_email')"
                  />
                  <p v-if="getFieldError('guest_phone')" class="mt-1.5 text-sm font-medium text-rose-600 dark:text-rose-400">
                    {{ getFieldError('guest_phone') }}
                  </p>
                </div>
              </div>
            </section>

            <!-- Step 1 Actions -->
            <div class="flex justify-end border-t border-gray-100 pt-5 dark:border-vikinger-dark-50/30">
              <button
                type="submit"
                :disabled="isCheckingNext"
                class="inline-flex min-h-[44px] w-full items-center justify-center gap-2 rounded-lg bg-vikinger-purple px-6 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-vikinger-purple/90 disabled:cursor-not-allowed disabled:opacity-60 sm:w-auto"
              >
                <Icon v-if="isCheckingNext" icon="svg-spinners:ring-resize" class="h-4 w-4 flex-shrink-0" />
                <span>{{ isCheckingNext ? 'กำลังตรวจสอบข้อมูล...' : 'ถัดไป' }}</span>
                <Icon v-if="!isCheckingNext" icon="heroicons:arrow-right" class="h-4 w-4 flex-shrink-0" />
              </button>
            </div>
          </div>

          <!-- STEP 2: Transfer & Slip -->
          <div v-else class="space-y-6">
            <!-- Package Summary -->
            <div class="rounded-xl border border-gray-200 bg-gray-50 p-4 dark:border-vikinger-dark-50/40 dark:bg-vikinger-dark-200">
              <h3 class="text-sm font-bold text-gray-900 dark:text-white">
                สรุปแพ็กเกจโฆษณา
              </h3>
              <dl class="mt-3 space-y-2 text-sm">
                <div class="flex items-start justify-between gap-3">
                  <dt class="flex-shrink-0 whitespace-nowrap text-gray-500 dark:text-gray-400">ชื่อโฆษณา</dt>
                  <dd class="min-w-0 flex-1 break-words text-right font-semibold text-gray-900 dark:text-gray-100">{{ title.trim() }}</dd>
                </div>
                <div class="flex items-start justify-between gap-3">
                  <dt class="flex-shrink-0 whitespace-nowrap text-gray-500 dark:text-gray-400">รายวิชา</dt>
                  <dd class="min-w-0 flex-1 break-words text-right font-medium text-gray-800 dark:text-gray-200">{{ optionsData.course?.title }}</dd>
                </div>
                <div class="flex items-start justify-between gap-3">
                  <dt class="flex-shrink-0 whitespace-nowrap text-gray-500 dark:text-gray-400">แพ็กเกจ</dt>
                  <dd class="min-w-0 flex-1 break-words text-right font-medium text-gray-800 dark:text-gray-200">
                    {{ parsedViews.toLocaleString('th-TH') }} วิว · {{ duration }} วินาที/วิว
                  </dd>
                </div>
                <div class="flex items-center justify-between gap-3 border-t border-gray-200 pt-2.5 dark:border-vikinger-dark-50/40">
                  <dt class="flex-shrink-0 whitespace-nowrap font-semibold text-gray-700 dark:text-gray-200">ยอดชำระรวม</dt>
                  <dd class="flex-shrink-0 whitespace-nowrap text-lg font-bold text-vikinger-purple dark:text-indigo-300">
                    ฿{{ formattedBudget }}
                  </dd>
                </div>
              </dl>
            </div>

            <!-- Transfer Account Card -->
            <GuestTransferAccountCard
              v-if="optionsData.transfer_account"
              :account="optionsData.transfer_account"
              :amount="budgetAmount"
            />

            <!-- Slip Fields -->
            <GuestSlipFields
              v-model:slip="slip"
              v-model:transfer-date="transferDate"
              v-model:transfer-time="transferTime"
              v-model:transfer-ref="guestTransferRef"
              :errors="fieldErrors"
              :disabled="isSubmitting"
              @update:slip="clearFieldError('slip')"
              @update:transfer-date="clearFieldError('transfer_date')"
              @update:transfer-time="clearFieldError('transfer_time')"
              @update:transfer-ref="clearFieldError('guest_transfer_ref')"
            />

            <!-- Policy Notice -->
            <div class="flex items-start gap-2.5 rounded-xl border border-amber-200 bg-amber-50 p-3.5 text-sm text-amber-900 dark:border-amber-500/30 dark:bg-amber-950/30 dark:text-amber-100">
              <Icon icon="heroicons:information-circle" class="mt-0.5 h-5 w-5 flex-shrink-0 text-amber-600 dark:text-amber-400" />
              <p class="min-w-0 flex-1 break-words font-medium leading-relaxed">
                ถ้าโฆษณาไม่ผ่านการตรวจ จะไม่คืนเงิน แต่แก้ไขแล้วส่งใหม่ได้
              </p>
            </div>

            <!-- Step 2 Actions -->
            <div class="space-y-2 border-t border-gray-100 pt-5 dark:border-vikinger-dark-50/30">
              <div class="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between">
                <button
                  type="button"
                  :disabled="isSubmitting"
                  class="inline-flex min-h-[44px] w-full items-center justify-center gap-2 rounded-lg border border-gray-300 bg-white px-5 py-2.5 text-sm font-semibold text-gray-700 transition hover:bg-gray-50 disabled:cursor-not-allowed disabled:opacity-60 sm:w-auto dark:border-vikinger-dark-50/50 dark:bg-vikinger-dark-200 dark:text-gray-200 dark:hover:bg-vikinger-dark-300"
                  @click="goBackToStep1"
                >
                  <Icon icon="heroicons:arrow-left" class="h-4 w-4 flex-shrink-0" />
                  <span>ย้อนกลับ</span>
                </button>

                <button
                  type="submit"
                  :disabled="isSubmitting"
                  class="inline-flex min-h-[44px] w-full items-center justify-center gap-2 rounded-lg bg-vikinger-purple px-6 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-vikinger-purple/90 disabled:cursor-not-allowed disabled:opacity-60 sm:w-auto"
                >
                  <Icon v-if="isSubmitting" icon="svg-spinners:ring-resize" class="h-4 w-4 flex-shrink-0" />
                  <Icon v-else icon="heroicons:check" class="h-4 w-4 flex-shrink-0" />
                  <span>{{ isSubmitting ? 'กำลังส่งคำขอ...' : 'ส่งคำขอลงโฆษณา' }}</span>
                </button>
              </div>
              <p class="text-xs text-gray-500 dark:text-gray-400">
                ถ้าโอนเงินแล้ว อย่าเปลี่ยนจำนวนวิวหรือวินาที เพราะยอดเงินจะไม่ตรงกับสลิป
              </p>
            </div>
          </div>
        </form>
      </div>
    </div>
  </div>
</template>
