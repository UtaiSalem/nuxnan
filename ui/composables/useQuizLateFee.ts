import { useSweetAlert } from '~/composables/useSweetAlert'

export type QuizLateFeeStatus = 'none' | 'paid' | 'not_applicable' | 'not_due' | 'exempt' | 'due'
export type QuizLateFeeReason = 'enrolled_after_due' | 'points_frozen' | 'insufficient_points' | null

export interface QuizLateFee {
  amount: number
  due_at: string | null
  status: QuizLateFeeStatus
  reason: QuizLateFeeReason
}

export function lateFeeExemptText(fee: QuizLateFee): string {
  switch (fee.reason) {
    case 'enrolled_after_due': return 'คุณสมัครเข้าวิชาหลังกำหนดส่ง จึงได้รับยกเว้นค่าทำหลังกำหนด'
    case 'insufficient_points': return 'แต้มของคุณไม่พอ ระบบยกเว้นค่าทำหลังกำหนดให้'
    case 'points_frozen': return 'แต้มของคุณถูกระงับอยู่ ระบบยกเว้นค่าทำหลังกำหนดให้'
    default: return ''
  }
}

export function lateFeeNote(fee: QuizLateFee | null | undefined): string | null {
  if (!fee) return null
  switch (fee.status) {
    case 'due': return `ค่าทำหลังกำหนด ${fee.amount} แต้ม หักครั้งเดียวตอนกดเริ่มทำ (ระบบถามยืนยันก่อน)`
    case 'not_due': return fee.amount > 0 ? `ถ้าเริ่มทำครั้งแรกหลังกำหนดส่ง มีค่าทำหลังกำหนด ${fee.amount} แต้ม` : null
    case 'exempt': return lateFeeExemptText(fee)
    case 'paid': return 'จ่ายค่าทำหลังกำหนดแล้ว · ทำต่อและสอบแก้ไม่เสียเพิ่ม'
    case 'not_applicable': return 'เริ่มทำไว้แล้ว จึงไม่มีค่าทำหลังกำหนด'
    default: return null
  }
}

export function isLateFeeDue(fee: QuizLateFee | null | undefined): boolean {
  return fee?.status === 'due' && fee.amount > 0
}

export function confirmLateFee(amount: number): Promise<boolean> {
  return useSweetAlert().confirm(
    `เริ่มทำข้อสอบนี้หลังกำหนดส่ง มีค่าทำหลังกำหนด ${amount} แต้ม หักครั้งเดียวตอนนี้ · ทำต่อและสอบแก้ภายหลังไม่เสียเพิ่ม`,
    'ค่าทำหลังกำหนด',
    { confirmText: 'ยืนยัน เริ่มทำ', cancelText: 'ยกเลิก' },
  )
}
