import { computed, unref, watch, type ComputedRef, type Ref } from 'vue'

/**
 * Student learning overview — single source of truth for
 * GET /api/courses/{course}/my-learning[?member_id=]
 * Shape mirrors api/nuxnanravel/app/Services/MyLearningService.php.
 * Every score number comes from the API — this file never adds scores up.
 */

/** Numeric DB values may arrive as strings (decimal columns). */
export type MyLearningNumber = number | string

export type MyLearningLessonLockReason = 'not_approved' | 'read_first' | null
export type MyLearningQuizLockReason = 'not_approved' | 'not_open_yet' | 'not_eligible' | null
export type MyLearningAssignmentState = 'not_submitted' | 'submitted' | 'graded'
export type MyLearningQuizState = 'not_started' | 'in_progress' | 'submitted'

export interface MyLearningAssignment {
  id: number
  title: string
  url: string
  state: MyLearningAssignmentState
  score: MyLearningNumber | null
  max: MyLearningNumber | null
  due_at: string | null
  overdue: boolean
  /** Only present on lesson-level assignments. */
  locked?: boolean
  lock_reason?: MyLearningLessonLockReason
}

export interface MyLearningLesson {
  id: number
  order: number
  title: string
  url: string
  read: { done: boolean; topics_done: number; topics_total: number }
  quiz: {
    total: number
    answered: number
    correct: number
    locked: boolean
    lock_reason: MyLearningLessonLockReason
  }
  assignments: MyLearningAssignment[]
}

export interface MyLearningQuiz {
  id: number
  title: string
  url: string
  state: MyLearningQuizState
  actionable: boolean
  lock_reason: MyLearningQuizLockReason
  opens_at: string | null
  due_at: string | null
  overdue: boolean
  suggested_minutes: number | null
  score: MyLearningNumber | null
  counted_score: MyLearningNumber
  max: MyLearningNumber
  passed: boolean | null
}

export type MyLearningNextStepType =
  | 'course_quiz_continue'
  | 'overdue'
  | 'due_soon'
  | 'lesson_read'
  | 'lesson_quiz'
  | 'lesson_assignment'
  | 'course_quiz'
  | 'course_assignment'
  | 'awaiting_approval'
  | 'exam_locked'
  | 'waiting_open'
  | 'done'

export interface MyLearningNextStep {
  type: MyLearningNextStepType
  title: string
  detail: string | null
  url: string | null
  due_at: string | null
}

/** [earned, max] */
export type MyLearningScorePair = [MyLearningNumber, MyLearningNumber]

export interface MyLearning {
  success: boolean
  member_id: number
  can_answer: boolean
  next_step: MyLearningNextStep
  backlog_count: number
  progress: { done: number; total: number }
  score: {
    earned: MyLearningNumber
    max: MyLearningNumber
    percentage: MyLearningNumber
    grade_name: string | null
    by_source: {
      lesson_quiz: MyLearningScorePair
      assignment: MyLearningScorePair
      course_quiz: MyLearningScorePair
      external: MyLearningScorePair
      bonus: MyLearningNumber
    }
    missing: { quiz_ids: number[]; assignment_ids: number[] }
  }
  lessons: MyLearningLesson[]
  assignments: MyLearningAssignment[]
  quizzes: MyLearningQuiz[]
  exam_eligibility: {
    status: 'eligible' | 'at_risk' | 'ineligible' | 'unlocked'
    can_take_exam: boolean
    absence_percent: MyLearningNumber
    unlock_options: Array<Record<string, any>>
    pending_override: any
  }
}

export type MyLearningErrorCode = 'NOT_MEMBER' | 'FORBIDDEN' | 'MEMBER_NOT_FOUND' | 'UNKNOWN' | null

interface MyLearningEntry {
  data: MyLearning | null
  loading: boolean
  error: unknown
  errorCode: MyLearningErrorCode
  /** id of the latest request issued for this key */
  req: number
}

const KNOWN_CODES = ['NOT_MEMBER', 'FORBIDDEN', 'MEMBER_NOT_FOUND'] as const

let requestSeq = 0

function toErrorCode(err: any): MyLearningErrorCode {
  const code = err?.data?.code
  return (KNOWN_CODES as readonly string[]).includes(code) ? (code as MyLearningErrorCode) : 'UNKNOWN'
}

export function useMyLearning(
  courseId: Ref<number | undefined>,
  memberId: Ref<number | null | undefined>,
): {
  data: ComputedRef<MyLearning | null>
  loading: ComputedRef<boolean>
  error: ComputedRef<unknown>
  errorCode: ComputedRef<MyLearningErrorCode>
  refresh: () => Promise<void>
} {
  const api = useApi()
  // key -> state chunk, shared by every component that uses the same course/member
  const store = useState<Record<string, MyLearningEntry>>('my-learning', () => ({}))

  const key = computed(() => `my-learning:${unref(courseId)}:${unref(memberId) ?? 'me'}`)

  const ensure = (k: string): MyLearningEntry => {
    if (!store.value[k]) {
      store.value[k] = { data: null, loading: false, error: null, errorCode: null, req: 0 }
    }
    return store.value[k]
  }

  const entry = computed<MyLearningEntry | undefined>(() => store.value[key.value])

  const data = computed(() => entry.value?.data ?? null)
  const loading = computed(() => entry.value?.loading ?? false)
  const error = computed(() => entry.value?.error ?? null)
  const errorCode = computed<MyLearningErrorCode>(() => entry.value?.errorCode ?? null)

  async function refresh(): Promise<void> {
    if (import.meta.server) return
    const id = unref(courseId)
    if (!id) return
    const mid = unref(memberId)
    const k = key.value
    const req = ++requestSeq
    const current = ensure(k)
    current.req = req
    current.loading = true
    current.error = null
    current.errorCode = null

    const url = `/api/courses/${id}/my-learning` + (mid ? `?member_id=${mid}` : '')

    // Drop stale answers: only the latest request for the still-active key may write.
    const isLatest = (): MyLearningEntry | null => {
      const target = store.value[k]
      if (!target || target.req !== req) return null
      if (key.value !== k) {
        target.loading = false
        return null
      }
      return target
    }

    try {
      const res = (await api.get(url)) as MyLearning
      const target = isLatest()
      if (!target) return
      target.data = res
      target.loading = false
    } catch (err: any) {
      const target = isLatest()
      if (!target) return
      target.error = err
      target.errorCode = toErrorCode(err)
      target.loading = false
    }
  }

  watch(key, () => {
    refresh()
  }, { immediate: true })

  return { data, loading, error, errorCode, refresh }
}

/** Max 2 decimals, trailing zeros trimmed: 54.50 → "54.5", 18 → "18". */
export function formatScore(n: number | string | null | undefined): string {
  const value = Number(n)
  if (!Number.isFinite(value)) return '0'
  return String(Number(value.toFixed(2)))
}

/** "30 ก.ย." */
export function formatThaiDate(iso: string): string {
  return new Intl.DateTimeFormat('th-TH', {
    day: 'numeric',
    month: 'short',
    timeZone: 'Asia/Bangkok',
  }).format(new Date(iso))
}

/** "5 ธ.ค. 09:00" */
export function formatThaiDateTime(iso: string): string {
  return new Intl.DateTimeFormat('th-TH', {
    day: 'numeric',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
    timeZone: 'Asia/Bangkok',
  }).format(new Date(iso))
}

export function daysUntil(iso: string): number {
  const due = new Date(iso).getTime()
  return Math.ceil((due - Date.now()) / 86400000)
}

export function daysOverdue(iso: string): number {
  const due = new Date(iso).getTime()
  return Math.floor((Date.now() - due) / 86400000)
}
