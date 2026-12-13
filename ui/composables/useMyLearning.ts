import { computed, unref, watch, type ComputedRef, type Ref } from 'vue'
import type { QuizLateFee } from '~/composables/useQuizLateFee'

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
export type MyLearningLessonState = 'done' | 'in_progress' | 'not_started'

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
  state: MyLearningLessonState
  earned: MyLearningNumber
  max: MyLearningNumber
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
  late_fee: QuizLateFee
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
    unlisted_earned: MyLearningNumber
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

export type MyLearningStatusKind = 'done' | 'actionable' | 'pending' | 'locked' | 'overdue'

export interface MyLearningBadge {
  kind: MyLearningStatusKind
  text: string
}

export const STATUS_STYLE: Record<MyLearningStatusKind, { icon: string; color: string }> = {
  done: { icon: 'fluent:checkmark-circle-24-filled', color: 'text-green-600 dark:text-green-400' },
  actionable: { icon: 'fluent:play-circle-24-regular', color: 'text-primary-600 dark:text-primary-400' },
  pending: { icon: 'fluent:clock-24-regular', color: 'text-amber-600 dark:text-amber-400' },
  locked: { icon: 'fluent:lock-closed-24-regular', color: 'text-gray-400 dark:text-gray-500' },
  overdue: { icon: 'fluent:warning-24-regular', color: 'text-orange-600 dark:text-orange-400' },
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

    // Drop stale answers: only the latest request for this key may write.
    const isLatest = (): MyLearningEntry | null => {
      const target = store.value[k]
      if (!target || target.req !== req) return null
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

  watch(key, (k) => {
    if (store.value[k]?.loading) return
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

export function overdueText(iso: string): string {
  const d = daysOverdue(iso)
  return d <= 0 ? 'เลยกำหนดส่งวันนี้ · ยังทำได้' : `เลยกำหนดส่ง ${d} วัน · ยังทำได้`
}

export function dueText(iso: string): string {
  const n = daysUntil(iso)
  return n <= 1 ? 'กำหนดส่งวันนี้' : `กำหนดส่ง ${formatThaiDate(iso)} (อีก ${n} วัน)`
}

export function quizLockText(q: MyLearningQuiz): string {
  if (q.lock_reason === 'not_open_yet') {
    return q.opens_at ? `เปิดให้ทำ ${formatThaiDateTime(q.opens_at)}` : 'ยังไม่เปิดให้ทำ'
  }
  if (q.lock_reason === 'not_eligible') return 'ยังไม่มีสิทธิ์สอบ'
  return 'รออนุมัติ'
}

export function lessonStatus(lesson: MyLearningLesson): MyLearningStatusKind {
  const quizDone = lesson.quiz.total === 0 || lesson.quiz.answered === lesson.quiz.total
  const assignmentsDone = lesson.assignments.every(a => a.state !== 'not_submitted')
  if (lesson.read.done && quizDone && assignmentsDone) return 'done'
  const started = lesson.read.done
    || lesson.read.topics_done > 0
    || lesson.quiz.answered > 0
    || lesson.assignments.some(a => a.state !== 'not_submitted')
  return started ? 'pending' : 'actionable'
}

export function lessonReadBadge(lesson: MyLearningLesson): MyLearningBadge {
  if (lesson.read.done) return { kind: 'done', text: 'อ่านจบแล้ว' }
  if (lesson.read.topics_total > 0) {
    return {
      kind: lesson.read.topics_done > 0 ? 'pending' : 'actionable',
      text: `อ่านแล้ว ${lesson.read.topics_done}/${lesson.read.topics_total} หัวข้อ`,
    }
  }
  return { kind: 'actionable', text: 'ยังไม่ได้อ่าน' }
}

export function lessonQuizBadge(lesson: MyLearningLesson): MyLearningBadge {
  const q = lesson.quiz
  const base = `แบบทดสอบท้ายบท ${q.answered}/${q.total}`
  if (q.answered >= q.total) return { kind: 'done', text: base }
  if (q.locked) {
    const reason = q.lock_reason === 'read_first' ? 'อ่านให้จบก่อน' : 'รออนุมัติ'
    return { kind: 'locked', text: `${base} · ${reason}` }
  }
  return { kind: q.answered > 0 ? 'pending' : 'actionable', text: base }
}

export function quizBadge(q: MyLearningQuiz): MyLearningBadge {
  if (q.state === 'submitted') {
    const parts = [`${formatScore(q.score)}/${formatScore(q.max)}`]
    if (q.passed === true) parts.push('ผ่าน')
    if (q.passed === false) parts.push('ไม่ผ่าน')
    if (formatScore(q.counted_score) !== formatScore(q.score)) parts.push(`คะแนนที่นับเกรด ${formatScore(q.counted_score)}`)
    return { kind: 'done', text: parts.join(' · ') }
  }
  if (q.state === 'in_progress') {
    const parts = ['ทำค้าง']
    if (Number(q.counted_score) > 0) parts.push(`สอบแก้อยู่ คะแนนที่นับตอนนี้ ${formatScore(q.counted_score)}`)
    if (!q.actionable) parts.push(quizLockText(q))
    return { kind: 'pending', text: parts.join(' · ') }
  }
  if (!q.actionable) return { kind: 'locked', text: quizLockText(q) }
  if (q.overdue && q.due_at) return { kind: 'overdue', text: overdueText(q.due_at) }
  if (q.due_at) return { kind: 'actionable', text: dueText(q.due_at) }
  return { kind: 'actionable', text: 'ทำได้' }
}

export function assignmentBadge(a: MyLearningAssignment, isLessonLevel: boolean, canAnswer: boolean): MyLearningBadge {
  if (a.state === 'graded') return { kind: 'done', text: `${formatScore(a.score)}/${formatScore(a.max)}` }
  if (a.state === 'submitted') return { kind: 'pending', text: 'ส่งแล้ว · รอตรวจ' }
  if (isLessonLevel && a.locked) {
    return { kind: 'locked', text: a.lock_reason === 'read_first' ? 'อ่านบทให้จบก่อน' : 'รออนุมัติ' }
  }
  if (!isLessonLevel && !canAnswer) return { kind: 'locked', text: 'รออนุมัติ' }
  if (a.overdue && a.due_at) return { kind: 'overdue', text: overdueText(a.due_at) }
  if (a.due_at) return { kind: 'actionable', text: dueText(a.due_at) }
  return { kind: 'actionable', text: 'ยังไม่ส่ง' }
}

export type StepVisual = 'done' | 'partial' | 'todo' | 'pending_grade' | 'locked' | 'overdue'
export type StepTone = 'success' | 'primary' | 'muted' | 'warning'

export interface StepItem {
  id: number
  label: string
  sublabel: string | null
  title: string
  url: string
  visual: StepVisual
  caption: string
  tone: StepTone
  hint: string | null
}

export interface StepTrackSummary {
  text: string
  score: string | null
}

function toNum(v: MyLearningNumber | null | undefined): number {
  const n = Number(v)
  return Number.isFinite(n) ? n : 0
}

function quizLockShort(q: MyLearningQuiz): string {
  if (q.lock_reason === 'not_open_yet') {
    return q.opens_at ? `เปิด ${formatThaiDate(q.opens_at)}` : 'ยังไม่เปิดให้ทำ'
  }
  if (q.lock_reason === 'not_eligible') return 'ยังไม่มีสิทธิ์สอบ'
  return 'รออนุมัติ'
}

export function lessonSteps(lessons: MyLearningLesson[]): StepItem[] {
  return lessons.map((lesson) => {
    const base = {
      id: lesson.id,
      label: `บทที่ ${lesson.order}`,
      sublabel: lesson.title,
      title: lesson.title,
      url: lesson.url,
      hint: null as string | null,
    }

    const hasOverdueActionable = lesson.assignments.some(
      a => a.state === 'not_submitted' && a.overdue && !a.locked,
    )
    if (lesson.state !== 'done' && hasOverdueActionable) {
      return { ...base, visual: 'overdue', caption: 'เลยกำหนด · ยังทำได้', tone: 'warning' }
    }

    const hasPendingGrade = lesson.assignments.some(a => a.state === 'submitted')
    if (lesson.state !== 'not_started' && hasPendingGrade) {
      return { ...base, visual: 'pending_grade', caption: 'ส่งแล้ว · รอตรวจ', tone: 'primary' }
    }

    const max = toNum(lesson.max)
    if (max > 0) {
      if (lesson.state === 'done') {
        return { ...base, visual: 'done', caption: `ได้ ${formatScore(lesson.earned)} คะแนน`, tone: 'success' }
      }
      if (lesson.state === 'in_progress') {
        return {
          ...base,
          visual: 'partial',
          caption: `ได้ ${formatScore(lesson.earned)} / ${formatScore(lesson.max)}`,
          tone: 'primary',
        }
      }
      return { ...base, visual: 'todo', caption: `${formatScore(lesson.max)} คะแนน`, tone: 'muted' }
    }

    const visual: StepVisual = lesson.state === 'done'
      ? 'done'
      : lesson.state === 'in_progress'
        ? 'partial'
        : 'todo'
    if (lesson.read.done) {
      return { ...base, visual, caption: 'อ่านจบแล้ว', tone: 'success' }
    }
    if (lesson.read.topics_done > 0) {
      return { ...base, visual, caption: 'อ่านไปบางส่วน', tone: 'primary' }
    }
    return { ...base, visual, caption: 'ยังไม่ได้อ่าน', tone: 'muted' }
  })
}

export function quizSteps(quizzes: MyLearningQuiz[]): StepItem[] {
  return quizzes.map((q) => {
    const base = {
      id: q.id,
      label: q.title,
      sublabel: null as string | null,
      title: q.title,
      url: q.url,
    }

    if (q.state === 'submitted') {
      const hintParts: string[] = []
      if (q.passed === true) hintParts.push('ผ่าน')
      else if (q.passed === false) hintParts.push('ไม่ผ่าน')
      if (q.score != null && formatScore(q.score) !== formatScore(q.counted_score)) {
        hintParts.push(`ครั้งล่าสุด ${formatScore(q.score)}/${formatScore(q.max)}`)
      }
      return {
        ...base,
        visual: 'done',
        caption: `ได้ ${formatScore(q.counted_score)} คะแนน`,
        tone: 'success',
        hint: hintParts.length > 0 ? hintParts.join(' · ') : null,
      }
    }

    if (q.state === 'in_progress' && q.actionable) {
      return {
        ...base,
        visual: 'partial',
        caption: `ได้ ${formatScore(q.counted_score)} / ${formatScore(q.max)}`,
        tone: 'primary',
        hint: 'ทำค้าง',
      }
    }

    if (q.state === 'in_progress' && !q.actionable) {
      return {
        ...base,
        visual: 'locked',
        caption: `ทำค้าง · ${quizLockShort(q)}`,
        tone: 'muted',
        hint: null,
      }
    }

    if (!q.actionable) {
      return {
        ...base,
        visual: 'locked',
        caption: quizLockShort(q),
        tone: 'muted',
        hint: null,
      }
    }

    if (q.overdue) {
      return {
        ...base,
        visual: 'overdue',
        caption: 'เลยกำหนด · ยังทำได้',
        tone: 'warning',
        hint: null,
      }
    }

    return {
      ...base,
      visual: 'todo',
      caption: `${formatScore(q.max)} คะแนน`,
      tone: 'muted',
      hint: q.due_at ? `กำหนดส่ง ${formatThaiDate(q.due_at)}` : null,
    }
  })
}

export function assignmentSteps(items: MyLearningAssignment[], canAnswer: boolean): StepItem[] {
  return items.map((item) => {
    const base = {
      id: item.id,
      label: item.title,
      sublabel: null as string | null,
      title: item.title,
      url: item.url,
    }

    if (item.state === 'graded') {
      return {
        ...base,
        visual: 'done',
        caption: `ได้ ${formatScore(item.score)} คะแนน`,
        tone: 'success',
        hint: null,
      }
    }

    if (item.state === 'submitted') {
      return {
        ...base,
        visual: 'pending_grade',
        caption: 'ส่งแล้ว · รอตรวจ',
        tone: 'primary',
        hint: null,
      }
    }

    if (!canAnswer) {
      return {
        ...base,
        visual: 'locked',
        caption: 'รออนุมัติ',
        tone: 'muted',
        hint: null,
      }
    }

    if (item.overdue) {
      return {
        ...base,
        visual: 'overdue',
        caption: 'เลยกำหนด · ยังทำได้',
        tone: 'warning',
        hint: null,
      }
    }

    return {
      ...base,
      visual: 'todo',
      caption: item.max != null ? `${formatScore(item.max)} คะแนน` : 'ยังไม่ส่ง',
      tone: 'muted',
      hint: item.due_at ? `กำหนดส่ง ${formatThaiDate(item.due_at)}` : null,
    }
  })
}

export function lessonSummary(lessons: MyLearningLesson[]): StepTrackSummary {
  const done = lessons.filter(l => l.state === 'done').length
  const earned = lessons.reduce((sum, l) => sum + toNum(l.earned), 0)
  const max = lessons.reduce((sum, l) => sum + toNum(l.max), 0)
  return {
    text: `เรียนจบแล้ว ${formatScore(done)} จาก ${formatScore(lessons.length)} บท`,
    score: max > 0 ? `ได้ ${formatScore(earned)} / ${formatScore(max)} คะแนน` : null,
  }
}

export function quizSummary(quizzes: MyLearningQuiz[]): StepTrackSummary {
  const submitted = quizzes.filter(q => q.state === 'submitted').length
  const earned = quizzes.reduce((sum, q) => sum + toNum(q.counted_score), 0)
  const max = quizzes.reduce((sum, q) => sum + toNum(q.max), 0)
  return {
    text: `ส่งแล้ว ${formatScore(submitted)} จาก ${formatScore(quizzes.length)} ชุด`,
    score: max > 0 ? `ได้ ${formatScore(earned)} / ${formatScore(max)} คะแนน` : null,
  }
}

export function assignmentSummary(items: MyLearningAssignment[]): StepTrackSummary {
  const submitted = items.filter(a => a.state !== 'not_submitted').length
  const pending = items.filter(a => a.state === 'submitted').length
  const earned = items
    .filter(a => a.state === 'graded')
    .reduce((sum, a) => sum + toNum(a.score), 0)
  const max = items
    .filter(a => a.max != null)
    .reduce((sum, a) => sum + toNum(a.max), 0)
  const text = `ส่งแล้ว ${formatScore(submitted)} จาก ${formatScore(items.length)} ชิ้น`
    + (pending > 0 ? ` · รอตรวจ ${formatScore(pending)}` : '')
  return {
    text,
    score: max > 0 ? `ได้ ${formatScore(earned)} / ${formatScore(max)} คะแนน` : null,
  }
}
