import { beforeEach, describe, expect, it } from 'vitest'
import { setActivePinia, createPinia } from 'pinia'
import { useQuestionAnswersStore } from '../stores/questionAnswers'

describe('useQuestionAnswersStore getters', () => {
  beforeEach(() => setActivePinia(createPinia()))

  it('separates saved answers from pending first answers while preserving answeredQuestionsCount', () => {
    const store = useQuestionAnswersStore()

    // บันทึกข้อ 1 (ตั้งทั้ง answered + temporary ค่าเดียวกัน เหมือนตอนโหลดจากหลังบ้าน)
    store.setAnsweredQuestion(1, 1, 101)
    store.setTemporaryAnswer(1, 1, 101)

    // เลือกข้อ 2 ค้างไว้แต่ยังไม่บันทึก
    store.setTemporaryAnswer(1, 2, 201)

    expect(store.savedQuestionsCount(1)).toBe(1)
    expect(store.pendingFirstAnswerIds(1)).toEqual(['2'])
    expect(store.pendingEditIds(1)).toEqual([])
    expect(store.answeredQuestionsCount(1)).toBe(2)
  })

  it('tracks pending edits for already saved questions without counting them as pending first answers', () => {
    const store = useQuestionAnswersStore()

    store.setAnsweredQuestion(1, 1, 101)
    store.setTemporaryAnswer(1, 1, 102)

    expect(store.pendingEditIds(1)).toEqual(['1'])
    expect(store.pendingFirstAnswerIds(1)).toEqual([])
    expect(store.savedQuestionsCount(1)).toBe(1)
  })

  it('removes question from pending sets and increments savedQuestionsCount after setAnsweredQuestion', () => {
    const store = useQuestionAnswersStore()

    store.setAnsweredQuestion(1, 1, 101)
    store.setTemporaryAnswer(1, 1, 101)
    store.setTemporaryAnswer(1, 2, 201)

    expect(store.pendingFirstAnswerIds(1)).toEqual(['2'])

    store.setAnsweredQuestion(1, 2, 201)

    expect(store.pendingFirstAnswerIds(1)).toEqual([])
    expect(store.pendingEditIds(1)).toEqual([])
    expect(store.savedQuestionsCount(1)).toBe(2)
  })

  it('isolates state between different quizIds', () => {
    const store = useQuestionAnswersStore()

    store.setAnsweredQuestion(5, 1, 501)
    store.setTemporaryAnswer(5, 2, 502)
    store.setAnsweredQuestion(5, 3, 503)
    store.setTemporaryAnswer(5, 3, 504)

    store.setAnsweredQuestion(6, 1, 601)
    store.setTemporaryAnswer(6, 1, 601)
    store.setTemporaryAnswer(6, 4, 604)

    expect(store.savedQuestionsCount(5)).toBe(2)
    expect(store.pendingFirstAnswerIds(5)).toEqual(['2'])
    expect(store.pendingEditIds(5)).toEqual(['3'])

    expect(store.savedQuestionsCount(6)).toBe(1)
    expect(store.pendingFirstAnswerIds(6)).toEqual(['4'])
    expect(store.pendingEditIds(6)).toEqual([])
  })
})
