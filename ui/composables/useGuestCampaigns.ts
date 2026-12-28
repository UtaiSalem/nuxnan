export type GuestApiErrorKind =
  | 'validation'
  | 'rate_limit'
  | 'not_found'
  | 'uncertain'
  | 'other'

export interface GuestCourseSummary {
  id: number
  title: string
}

export interface GuestPricing {
  price_per_view_second: number
  durations: number[]
  min_views: number
  max_views: number
}

export interface GuestTransferAccount {
  bank_name: string
  account_number: string
  account_name: string
}

export type GuestBlockedReason =
  | null
  | 'course_unavailable'
  | 'transfer_account_unavailable'

export interface GuestOptionsResponse {
  success: boolean
  accepting: boolean
  blocked_reason: GuestBlockedReason
  course: GuestCourseSummary | null
  pricing: GuestPricing
  transfer_account: GuestTransferAccount | null
}

export type GuestCampaignState =
  | 'rejected'
  | 'pending_review'
  | 'completed'
  | 'scheduled'
  | 'live'

export type GuestResubmitBlockedReason =
  | null
  | 'not_rejected'
  | 'payment_unavailable'
  | 'course_unavailable'
  | 'no_remaining_views'

export interface GuestCampaign {
  title: string
  description: string | null
  media_link: string | null
  media_image: string | null
  course: GuestCourseSummary | null
  budget_amount: number | string
  duration: number
  total_views: number
  remaining_views: number
  impressions_count: number
  review_status: string
  payment_status: string
  state: GuestCampaignState
  rejection_reason: string | null
  can_resubmit: boolean
  resubmit_blocked_reason: GuestResubmitBlockedReason
  requires_slip: boolean
  transfer_account: GuestTransferAccount | null
  created_at: string | null
  reviewed_at: string | null
  resubmitted_at: string | null
}

export interface GuestCreateResponse {
  success: boolean
  replayed: boolean
  tracking_token: string
  tracking_path: string
  campaign: GuestCampaign
}

export interface GuestTrackResponse {
  success: boolean
  campaign: GuestCampaign
}

export interface GuestResubmitResponse {
  success: boolean
  campaign: GuestCampaign
}

export interface GuestApiErrorOptions {
  kind: GuestApiErrorKind
  status: number | null
  message: string
  errors?: Record<string, string[]>
  reason?: string
  retryAfter?: number
}

export class GuestApiError extends Error {
  readonly kind: GuestApiErrorKind
  readonly status: number | null
  readonly errors: Record<string, string[]>
  readonly reason?: string
  readonly retryAfter?: number

  constructor(options: GuestApiErrorOptions) {
    super(options.message)
    this.name = 'GuestApiError'
    this.kind = options.kind
    this.status = options.status
    this.errors = options.errors ?? {}
    this.reason = options.reason
    this.retryAfter = options.retryAfter
  }
}

export function isGuestApiError(err: unknown): err is GuestApiError {
  return err instanceof GuestApiError
}

const HAS_THAI_RE = /[\u0E00-\u0E7F]/

function normalizeErrors(raw: unknown): Record<string, string[]> {
  if (!raw || typeof raw !== 'object' || Array.isArray(raw)) return {}
  const out: Record<string, string[]> = {}
  for (const [key, value] of Object.entries(raw as Record<string, unknown>)) {
    if (Array.isArray(value)) {
      const msgs = value.map(v => String(v)).filter(Boolean)
      if (msgs.length > 0) out[key] = msgs
    } else if (typeof value === 'string' && value.trim()) {
      out[key] = [value]
    }
  }
  return out
}

function parsePositiveInt(val: unknown): number | undefined {
  if (typeof val === 'number' && Number.isFinite(val) && val > 0) {
    return Math.ceil(val)
  }
  if (typeof val === 'string' && val.trim() !== '') {
    const n = Number(val.trim())
    if (Number.isFinite(n) && n > 0) return Math.ceil(n)
  }
  return undefined
}

function extractRetryAfter(err: any, body: any): number | undefined {
  const fromBody = parsePositiveInt(body?.retry_after)
  if (fromBody !== undefined) return fromBody

  const headers = err?.response?.headers
  if (headers) {
    const rawHeader =
      typeof headers.get === 'function'
        ? headers.get('retry-after') ?? headers.get('Retry-After')
        : headers['retry-after'] ?? headers['Retry-After']
    const fromHeader = parsePositiveInt(rawHeader)
    if (fromHeader !== undefined) return fromHeader
  }
  return undefined
}

function pickThaiMessage(candidate: unknown, fallback: string): string {
  if (typeof candidate === 'string') {
    const trimmed = candidate.trim()
    if (
      trimmed &&
      HAS_THAI_RE.test(trimmed) &&
      !/too many attempts/i.test(trimmed)
    ) {
      return trimmed
    }
  }
  return fallback
}

function toGuestApiError(err: any): GuestApiError {
  if (err instanceof GuestApiError) return err

  const rawStatus =
    err?.response?.status ?? err?.statusCode ?? err?.status ?? null
  const status =
    typeof rawStatus === 'number' && Number.isFinite(rawStatus) && rawStatus > 0
      ? rawStatus
      : null

  const body = err?.response?._data ?? err?.data ?? null
  const reason =
    typeof body?.reason === 'string' && body.reason.trim()
      ? body.reason.trim()
      : undefined
  const errors = normalizeErrors(body?.errors)

  if (status === 422) {
    return new GuestApiError({
      kind: 'validation',
      status,
      message: pickThaiMessage(
        body?.message,
        'กรุณาตรวจสอบข้อมูลที่กรอกอีกครั้ง',
      ),
      errors,
      reason,
    })
  }

  if (status === 429) {
    const retryAfter = extractRetryAfter(err, body)
    const message =
      retryAfter !== undefined
        ? `ส่งคำขอถี่เกินไป กรุณารอ ${retryAfter} วินาทีแล้วลองใหม่อีกครั้ง`
        : 'ส่งคำขอถี่เกินไป กรุณารอสักครู่แล้วลองใหม่อีกครั้ง'
    return new GuestApiError({
      kind: 'rate_limit',
      status,
      message,
      errors,
      reason,
      retryAfter,
    })
  }

  if (status === 404) {
    return new GuestApiError({
      kind: 'not_found',
      status,
      message: pickThaiMessage(body?.message, 'ไม่พบรายการที่ต้องการ'),
      errors,
      reason,
    })
  }

  if (status === null || status >= 500) {
    return new GuestApiError({
      kind: 'uncertain',
      status,
      message: 'ไม่สามารถยืนยันผลจากเซิร์ฟเวอร์ได้ในขณะนี้',
      errors,
      reason,
    })
  }

  if (status === 413) {
    return new GuestApiError({
      kind: 'other',
      status,
      message: 'ขนาดไฟล์ใหญ่เกินที่ระบบกำหนด กรุณาย่อรูปแล้วลองใหม่อีกครั้ง',
      errors,
      reason,
    })
  }

  return new GuestApiError({
    kind: 'other',
    status,
    message: pickThaiMessage(
      body?.message,
      'เกิดข้อผิดพลาด กรุณาลองใหม่อีกครั้ง',
    ),
    errors,
    reason,
  })
}

export function useGuestCampaigns() {
  const config = useRuntimeConfig()
  const apiBase = String(config.public.apiBase || '').replace(/\/$/, '')

  const getRequest = async <T>(
    path: string,
    query?: Record<string, string | number>,
  ): Promise<T> => {
    try {
      return await $fetch<T>(`${apiBase}${path}`, {
        method: 'GET',
        query,
        headers: {
          Accept: 'application/json',
        },
        credentials: 'omit',
        retry: 0,
        timeout: 20000,
      })
    } catch (err) {
      throw toGuestApiError(err)
    }
  }

  const postFormData = async <T>(
    path: string,
    body: FormData,
  ): Promise<T> => {
    try {
      return await $fetch<T>(`${apiBase}${path}`, {
        method: 'POST',
        body,
        headers: {
          Accept: 'application/json',
        },
        credentials: 'omit',
        retry: 0,
        timeout: 90000,
      })
    } catch (err) {
      throw toGuestApiError(err)
    }
  }

  const options = (courseId: number | string) =>
    getRequest<GuestOptionsResponse>('/api/campaigns/guest/options', {
      course_id: courseId,
    })

  const create = (fd: FormData) =>
    postFormData<GuestCreateResponse>('/api/campaigns/guest', fd)

  const track = (token: string) =>
    getRequest<GuestTrackResponse>(
      `/api/campaigns/track/${encodeURIComponent(token)}`,
    )

  const resubmit = (token: string, fd: FormData) =>
    postFormData<GuestResubmitResponse>(
      `/api/campaigns/track/${encodeURIComponent(token)}/resubmit`,
      fd,
    )

  return {
    options,
    create,
    track,
    resubmit,
  }
}
