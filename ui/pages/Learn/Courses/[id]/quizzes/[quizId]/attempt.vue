<script setup lang="ts">
import { Icon } from '@iconify/vue'
import { onBeforeRouteLeave } from 'vue-router'
import Swal from 'sweetalert2'
import QuestionsListViewer from '@/components/learn/course/questions/QuestionsListViewer.vue'
import QuizSubmitSheet from '@/components/learn/course/quiz/QuizSubmitSheet.vue'
import QuizQuestionNavigator from '@/components/learn/course/quiz/QuizQuestionNavigator.vue'
import ContentLoader from '@/components/accessories/ContentLoader.vue'
import { formatScore } from '~/utils/scoreFormat'

import { useQuestionAnswersStore } from '@/stores/questionAnswers'
import { confirmLateFee, lateFeeExemptText, type QuizLateFee } from '@/composables/useQuizLateFee'

const route = useRoute()
const courseId = route.params.id
const quizId = route.params.quizId
const api = useApi()
const router = useRouter()
const answersStore = useQuestionAnswersStore()
const swal = useSweetAlert()
const viewerRef = ref<any>(null)
const stickyBarRef = ref<HTMLElement | null>(null)

const quiz = ref<any>(null)
const quizResult = ref<any>(null)
const isLoading = ref(true)
const isStarting = ref(false)
const isSubmitting = ref(false)
const eligibility = ref<any>(null)
const questionsHiddenReason = ref<string | null>(null)
const isLeavingConfirmed = ref(false)

// Normalize questions to handle both array and {data: []} formats
const normalizedQuestions = computed(() => {
  if (!quiz.value?.questions) return []
  return Array.isArray(quiz.value.questions) ? quiz.value.questions : (quiz.value.questions.data || [])
})

// Progress Tracking
const savedCount = computed(() => answersStore.savedQuestionsCount(quizId as string))
const pendingCount = computed(() =>
  answersStore.pendingFirstAnswerIds(quizId as string).length + answersStore.pendingEditIds(quizId as string).length)
const fullScore = computed(() => normalizedQuestions.value.reduce((s: number, q: any) => s + (Number(q.points) || 0), 0))

// Timer (Count Up)
const timeElapsed = ref(0)
const timerInterval = ref<any>(null)
const durationInterval = ref<any>(null)

// D3 — เวลาเป็นแค่คำแนะนำ
const suggestedSeconds = computed(() => (Number(quiz.value?.time_limit) || 0) * 60)
const isOverSuggested = computed(() => suggestedSeconds.value > 0 && timeElapsed.value > suggestedSeconds.value)

const formatThaiDateTime = (d?: string | null) => d
  ? new Date(d).toLocaleString('th-TH', { day: 'numeric', month: 'short', year: '2-digit', hour: '2-digit', minute: '2-digit' })
  : ''

const formattedTime = computed(() => {
  const hours = Math.floor(timeElapsed.value / 3600)
  const minutes = Math.floor((timeElapsed.value % 3600) / 60)
  const seconds = timeElapsed.value % 60

  return [
    hours.toString().padStart(2, '0'),
    minutes.toString().padStart(2, '0'),
    seconds.toString().padStart(2, '0'),
  ].join(':')
})

const notifyLateFee = (fee: QuizLateFee | null | undefined, accept: number | undefined) => {
  if (fee?.status === 'paid' && accept !== undefined) {
    swal.toast(`หักค่าทำหลังกำหนด ${fee.amount} แต้มแล้ว`, 'success')
  } else if (fee?.status === 'exempt') {
    swal.toast(lateFeeExemptText(fee), 'info')
  }
}

// Callers hold isStarting throughout fetching, confirmation and result creation.
const startResult = async (): Promise<any | null> => {
  let accept: number | undefined
  for (let round = 0; round < 3; round++) {
    try {
      const res = await api.post(`/api/courses/${courseId}/quizzes/${quizId}/results`, accept === undefined ? {} : { accept_late_fee: accept })
      notifyLateFee(res?.late_fee, accept)
      return res.quizResult
    } catch (err: any) {
      if (err?.data?.code !== 'LATE_FEE_CONFIRM_REQUIRED') throw err
      const amount = Number(err.data?.late_fee?.amount)
      if (!Number.isInteger(amount) || amount <= 0) throw err
      if (!(await confirmLateFee(amount))) return null
      accept = amount
    }
  }
  swal.toast('ค่าทำหลังกำหนดเปลี่ยนบ่อยเกินไป กรุณาลองใหม่', 'warning')
  return null
}

const returnToDetails = async () => {
  isLeavingConfirmed.value = true
  await router.replace(`/Learn/Courses/${courseId}/quizzes/${quizId}`)
}

const restartFromStartRequired = async () => {
  if (isStarting.value) return
  isStarting.value = true
  try {
    const result = await startResult()
    if (result == null) {
      await returnToDetails()
      return
    }
    quizResult.value = result
    swal.toast('เริ่มทำแล้ว กด บันทึกคำตอบ อีกครั้ง', 'info')
  } catch (err: any) {
    if (err?.data?.code === 'QUIZ_NOT_OPEN') {
      await swal.info(err.data.opens_at ? `ข้อสอบนี้เปิดให้ทำ ${formatThaiDateTime(err.data.opens_at)}` : 'ข้อสอบนี้ยังไม่เปิดให้ทำ', 'ยังไม่ถึงเวลาเปิด')
      await returnToDetails()
      return
    }
    swal.error(err?.data?.message || 'เริ่มทำข้อสอบไม่สำเร็จ กรุณาลองใหม่')
  } finally {
    isStarting.value = false
  }
}

// Fetch Data
const initQuiz = async () => {
      if (isStarting.value) return
      isStarting.value = true
      try {
        const res = await api.get(`/api/courses/${courseId}/quizzes/${quizId}`)
        if (res.is_open === false) {
          await Swal.fire({
            icon: 'info',
            title: 'ยังไม่ถึงเวลาเปิด',
            text: res.opens_at ? `ข้อสอบนี้เปิดให้ทำ ${formatThaiDateTime(res.opens_at)}` : 'ข้อสอบนี้ยังไม่เปิดให้ทำ',
            confirmButtonText: 'กลับไปหน้ารายละเอียด',
          })
          isLeavingConfirmed.value = true
          router.replace(`/Learn/Courses/${courseId}/quizzes/${quizId}`)
          return
        }

        eligibility.value = res.eligibility
        questionsHiddenReason.value = res.questions_hidden_reason

        // Guard: Not eligible to take exam
        if (res.canTakeExam === false) {
           await Swal.fire({
             icon: 'error',
             title: 'ไม่มีสิทธิ์เข้าสอบ',
             text: res.questions_hidden_reason || 'คุณยังไม่มีสิทธิ์ทำข้อสอบนี้ หรือคะแนนสะสมไม่เพียงพอ',
             confirmButtonText: 'กลับไปหน้ารายละเอียด'
           })
           isLeavingConfirmed.value = true
           router.replace(`/Learn/Courses/${courseId}/quizzes/${quizId}`)
           return
        }

        answersStore.clearQuizAnswers(quizId as string)
        quiz.value = res.quiz

        // Handle existing result
        if (quiz.value.current_result) {
            // Check if already completed
            if (quiz.value.current_result.completed_at) {
                const retry = await Swal.fire({
                    title: 'สอบแก้',
                    html: 'ระบบจะเปิดกระดาษคำตอบเดิมของคุณ<br>• ข้อที่ตอบแล้วยังอยู่ แก้ได้ทีละข้อ (มีค่าแก้ตามที่ครูตั้ง)<br>• ข้อที่ยังว่างตอบได้ฟรี<br>• คะแนนคิดใหม่ทันทีที่บันทึก',
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonText: 'เปิดกระดาษคำตอบ',
                    cancelButtonText: 'ยกเลิก',
                })

                if (retry.isConfirmed) {
                    const result = await startResult()
                    if (result == null) {
                        await returnToDetails()
                        return
                    }
                    quizResult.value = result
                } else {
                    isLeavingConfirmed.value = true
                    router.replace(`/Learn/Courses/${courseId}/quizzes/${quizId}`)
                    return
                }
            } else {
                quizResult.value = quiz.value.current_result;
            }
        } else {
            // Start new attempt
            const result = await startResult()
            if (result == null) {
                await returnToDetails()
                return
            }
            quizResult.value = result
        }
    
        // Init Timer logic (Count Up)
        // Load previous duration if exists
        if (quizResult.value && quizResult.value.duration) {
             timeElapsed.value = parseInt(quizResult.value.duration)
        } else {
             timeElapsed.value = 0
        }
        
        startTimer()
    
      } catch (err: any) {
        console.error(err)
        if (err?.data?.code === 'QUIZ_NOT_OPEN') {
          await Swal.fire({
            icon: 'info',
            title: 'ยังไม่ถึงเวลาเปิด',
            text: err.data.opens_at ? `ข้อสอบนี้เปิดให้ทำ ${formatThaiDateTime(err.data.opens_at)}` : 'ข้อสอบนี้ยังไม่เปิดให้ทำ',
            confirmButtonText: 'กลับไปหน้ารายละเอียด',
          })
          isLeavingConfirmed.value = true
          router.replace(`/Learn/Courses/${courseId}/quizzes/${quizId}`)
          return
        }
        Swal.fire('เกิดข้อผิดพลาด', err?.data?.message || 'โหลดข้อสอบไม่สำเร็จ กรุณาลองใหม่', 'error')
      } finally {
        isLoading.value = false
        isStarting.value = false
      }
    }

const startTimer = () => {
    if (timerInterval.value) clearInterval(timerInterval.value)
    timerInterval.value = setInterval(() => {
        timeElapsed.value++
    }, 1000)
}

// Heartbeat & Warning
const updateDuration = async () => {
    if (!quizResult.value || !quizResult.value.id || isSubmitting.value) return
    try {
        await api.put(`/api/courses/${courseId}/quizzes/${quizId}/results/${quizResult.value.id}`, {
             duration: timeElapsed.value
        })
    } catch (e) {
        // Silent fail
        console.error('Heartbeat failed', e)
    }
}





    
    // Auto save duration every 10 seconds
// Native Browser Guard (For Refresh/Close)
const confirmLeave = (e: BeforeUnloadEvent) => {
    if (!isSubmitting.value && !isLeavingConfirmed.value) {
        e.preventDefault()
        e.returnValue = ''
    }
}

onMounted(() => {
    initQuiz()
    window.addEventListener('beforeunload', confirmLeave)
    
    // Auto save duration every 10 seconds
    durationInterval.value = setInterval(updateDuration, 10000)
})

onUnmounted(() => {
     if (timerInterval.value) clearInterval(timerInterval.value)
     if (durationInterval.value) clearInterval(durationInterval.value)
     window.removeEventListener('beforeunload', confirmLeave)
})

// Modern Route Guard
onBeforeRouteLeave((to, from, next) => {
    if (isSubmitting.value || isLeavingConfirmed.value) {
        next();
        return;
    }

    Swal.fire({
        title: 'ออกจากหน้าสอบ?',
        text: "การทำข้อสอบจะยังไม่ถูกส่ง คุณต้องการออกจริงหรือไม่?",
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#3085d6',
        confirmButtonText: 'ใช่, ออกเลย',
        cancelButtonText: 'ทำต่อ'
    }).then((result) => {
        if (result.isConfirmed) {
            isLeavingConfirmed.value = true
            next();
        } else {
            next(false);
        }
    });
});

const showNavigator = ref(false)
const showSubmitSheet = ref(false)
const sheet = ref<{ unanswered: number[]; pendingFirst: number[]; pendingEdit: number[] }>({ unanswered: [], pendingFirst: [], pendingEdit: [] })
const submitResult = ref<any>(null)
const unansweredAtSubmit = ref(0)

const navigatorItems = computed(() => {
  const qz = quizId as string
  const editSet = new Set(answersStore.pendingEditIds(qz).map(String))
  return normalizedQuestions.value.map((q: any, index: number) => {
    const isAnswered = answersStore.isQuestionAnswered(qz, q.id)
    const hasTemp = !!answersStore.getTemporaryAnswer(qz, q.id)
    const status: 'saved' | 'pending' | 'empty' =
      editSet.has(String(q.id)) || (!isAnswered && hasTemp)
        ? 'pending'
        : isAnswered
          ? 'saved'
          : 'empty'
    return { n: index + 1, status }
  })
})

const openNavigator = () => {
  if (isSubmitting.value || submitResult.value || showSubmitSheet.value) return
  showNavigator.value = true
}

const questionNumberOf = (qid: number | string) =>
  normalizedQuestions.value.findIndex((q: any) => String(q.id) === String(qid)) + 1

const openSubmitSheet = () => {
  if (isSubmitting.value || submitResult.value) return
  showNavigator.value = false
  const qz = quizId as string
  const toNumbers = (ids: string[]) => ids.map(questionNumberOf).filter((n) => n > 0).sort((a, b) => a - b)
  sheet.value = {
    unanswered: normalizedQuestions.value
      .filter((q: any) => !answersStore.isQuestionAnswered(qz, q.id) && !answersStore.getTemporaryAnswer(qz, q.id))
      .map((q: any) => questionNumberOf(q.id)),
    pendingFirst: toNumbers(answersStore.pendingFirstAnswerIds(qz)),
    pendingEdit: toNumbers(answersStore.pendingEditIds(qz)),
  }
  showSubmitSheet.value = true
}

const goToQuestion = (n: number) => {
  showSubmitSheet.value = false
  const q = normalizedQuestions.value[n - 1]
  if (!q) return
  nextTick(() => {
    const el = document.getElementById(`quiz-q-${q.id}`)
    if (!el) return
    const bar = stickyBarRef.value
    // where the bar sits once stuck = its CSS `top` + its own height (independent of current scroll)
    const cssTop = bar ? parseFloat(getComputedStyle(bar).top) : NaN
    const stuckTop = Number.isFinite(cssTop) ? cssTop : 152   // 152 = top-[152px], the mobile value
    const barBottom = bar ? stuckTop + bar.offsetHeight : 0
    const top = el.getBoundingClientRect().top + window.scrollY - barBottom - 12
    window.scrollTo({ top: Math.max(0, top), behavior: 'smooth' })
  })
}

const stopClocks = () => {
  if (timerInterval.value) { clearInterval(timerInterval.value); timerInterval.value = null }
  if (durationInterval.value) { clearInterval(durationInterval.value); durationInterval.value = null }
}
const resumeClocks = () => {
  startTimer()
  if (!durationInterval.value) durationInterval.value = setInterval(updateDuration, 10000)
}

const submitAttempt = async () => {
  if (isSubmitting.value) return
  isSubmitting.value = true
  try {
    // 1) ข้อที่เลือกค้างและยังไม่เคยบันทึก = ตอบครั้งแรก (ฟรี) → บันทึกให้ก่อนส่ง · ข้อที่กำลังแก้ไม่แตะ
    const r = await viewerRef.value?.savePendingFirstAnswers?.()
    if (r?.failed?.length) {
      isSubmitting.value = false
      openSubmitSheet()
      swal.error(`บันทึกข้อ ${r.failed.map(questionNumberOf).join(', ')} ไม่สำเร็จ — กรุณากด "บันทึกคำตอบ" ที่ข้อนั้นแล้วส่งใหม่`)
      return
    }
    unansweredAtSubmit.value = normalizedQuestions.value.length - answersStore.savedQuestionsCount(quizId as string)

    // 2) หยุดเวลาแล้วส่ง
    stopClocks()
    if (!quizResult.value?.id) throw new Error('Result ID not found')
    const res: any = await api.put(`/api/courses/${courseId}/quizzes/${quizId}/results/${quizResult.value.id}`, {
      finalize: true,
      duration: timeElapsed.value,
    })
    submitResult.value = res?.quizResult ?? { score: null, percentage: null, status: null }
    showSubmitSheet.value = false
    isLeavingConfirmed.value = true
    window.scrollTo({ top: 0, behavior: 'smooth' })
  } catch (err: any) {
    console.error(err)
    swal.error(err?.data?.message || 'ส่งข้อสอบไม่สำเร็จ กรุณาลองใหม่')
    isSubmitting.value = false
    resumeClocks()
  }
}


</script>

<template>
  <div class="container mx-auto px-0 sm:px-3 py-4 sm:px-4 sm:py-6 max-w-4xl">
      <!-- Loading -->
      <!-- Loading (ContentLoader) -->
      <ContentLoader v-if="isLoading" />

      <div v-else-if="quiz && quizResult" class="relative">
          <!-- Header with Timer & Actions -->
          <div ref="stickyBarRef" class="sticky top-[152px] sm:top-40 z-20 bg-white/95 dark:bg-gray-800/95 backdrop-blur-sm rounded-xl shadow-xl border border-blue-100 dark:border-gray-700 p-2 sm:p-4 mb-4 sm:mb-6 flex flex-col gap-2 transition-all duration-300">
              <div class="flex w-full flex-col lg:flex-row items-center justify-between gap-2 lg:gap-4">
                  <div class="flex items-center justify-between w-full lg:flex-1 lg:min-w-0 gap-2 px-1 sm:px-0">
                      <div class="flex items-center gap-2 min-w-0 flex-1 overflow-hidden">
                          <div class="w-1.5 h-6 bg-blue-600 rounded-full hidden sm:block flex-shrink-0"></div>
                          <h1 class="text-sm sm:text-lg font-bold text-gray-800 dark:text-white truncate">
                              {{ quiz.title }}
                          </h1>
                      </div>
                      <!-- Mobile Saved & Pending Count -->
                      <div class="sm:hidden flex flex-shrink-0 items-center gap-1">
                          <div class="flex items-center gap-1 whitespace-nowrap text-[10px] font-bold text-blue-600 dark:text-blue-400 bg-blue-50 dark:bg-blue-900/30 px-2 py-1 rounded-full border border-blue-100 dark:border-blue-800">
                              <Icon icon="fluent:checkbox-checked-24-filled" class="w-3 h-3 flex-shrink-0" />
                              <span>บันทึกแล้ว {{ savedCount }}/{{ normalizedQuestions.length }}</span>
                          </div>
                          <span
                              v-if="pendingCount > 0"
                              class="whitespace-nowrap rounded-full bg-amber-100 px-2 py-1 text-[10px] font-bold text-amber-800 dark:bg-amber-900/40 dark:text-amber-300 sm:text-xs"
                          >
                              ยังไม่บันทึก {{ pendingCount }}
                          </span>
                      </div>
                  </div>

                  <div class="flex items-center justify-between w-full lg:w-auto lg:justify-end lg:shrink-0 gap-2 sm:gap-3 border-t lg:border-t-0 border-gray-100 dark:border-gray-700 pt-2 lg:pt-0">
                       <!-- Saved & Pending Count (Desktop) -->
                       <div class="hidden sm:flex items-center gap-1.5 flex-shrink-0">
                           <div class="flex items-center gap-1.5 text-sm font-medium text-gray-600 dark:text-gray-400 bg-gray-50 dark:bg-gray-700/50 px-3 py-1.5 rounded-lg border border-gray-100 dark:border-gray-600">
                               <Icon icon="fluent:checkbox-checked-24-filled" class="w-5 h-5 text-green-500 flex-shrink-0" />
                               <span class="whitespace-nowrap">บันทึกแล้ว <span class="font-bold text-gray-900 dark:text-white">{{ savedCount }}</span> / {{ normalizedQuestions.length }} ข้อ</span>
                           </div>
                           <span
                               v-if="pendingCount > 0"
                               class="whitespace-nowrap rounded-full bg-amber-100 px-2 py-1 text-[10px] font-bold text-amber-800 dark:bg-amber-900/40 dark:text-amber-300 sm:text-xs"
                           >
                               ยังไม่บันทึก {{ pendingCount }}
                           </span>
                       </div>

                       <div class="flex items-center justify-between sm:justify-end gap-2 w-full sm:w-auto min-w-0">
                            <!-- Timer Card -->
                            <div :class="[
                                'shrink-0 inline-flex h-10 sm:h-12 w-[136px] sm:w-[156px] items-center justify-center gap-1.5 px-3 rounded-xl font-mono font-bold text-base sm:text-xl tabular-nums whitespace-nowrap text-white shadow-lg ring-2 transition-all duration-300',
                                isSubmitting
                                    ? 'bg-gray-500 ring-gray-200 dark:ring-gray-700 opacity-75'
                                    : isOverSuggested
                                        ? 'bg-gradient-to-r from-amber-600 to-amber-500 ring-amber-100 dark:ring-amber-900/50'
                                        : 'bg-gradient-to-r from-blue-700 to-blue-500 shadow-blue-200 dark:shadow-none ring-blue-100 dark:ring-blue-900/50'
                            ]">
                                <Icon icon="fluent:timer-24-filled" :class="['w-5 h-5 sm:w-6 sm:h-6 flex-shrink-0', !isSubmitting && 'animate-pulse']" />
                                {{ formattedTime }}
                            </div>

                            <!-- Question Navigator Button -->
                            <button
                               v-if="normalizedQuestions.length > 0"
                               type="button"
                               aria-label="เลือกข้อ"
                               @click="openNavigator"
                               :disabled="isSubmitting || !!submitResult"
                               class="ml-auto sm:ml-0 min-h-[44px] min-w-[44px] px-2.5 rounded-xl border border-gray-200 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 disabled:opacity-60 disabled:cursor-not-allowed flex-shrink-0 inline-flex items-center justify-center gap-1.5 font-semibold text-sm transition-colors"
                            >
                                <Icon icon="fluent:grid-24-regular" class="w-5 h-5 flex-shrink-0" aria-hidden="true" />
                                <span class="hidden sm:inline whitespace-nowrap">ข้อ</span>
                            </button>

                            <!-- Submit Button (Header) -->
                            <button
                               type="button"
                               @click="openSubmitSheet"
                               :disabled="isSubmitting || !!submitResult"
                               class="min-h-[44px] sm:min-h-0 shrink-0 px-3 sm:px-5 py-1.5 sm:py-2.5 bg-indigo-600 text-white rounded-xl hover:bg-indigo-700 disabled:opacity-60 disabled:cursor-not-allowed font-bold shadow-lg shadow-indigo-200 dark:shadow-none transition-all active:scale-95 flex items-center justify-center gap-1.5 sm:gap-2 border-b-4 border-indigo-800 hover:border-b-2 hover:translate-y-[2px]"
                            >
                                <Icon icon="fluent:send-24-filled" class="w-4 h-4 sm:w-5 sm:h-5 flex-shrink-0" />
                                <span class="whitespace-nowrap text-sm sm:text-base">ส่งข้อสอบ</span>
                            </button>
                       </div>
                  </div>
              </div>

              <!-- D3 Suggested Time Notice -->
              <p
                  v-if="suggestedSeconds > 0"
                  class="w-full text-center text-[11px] sm:text-left sm:text-xs"
                  :class="isOverSuggested ? 'font-semibold text-amber-700 dark:text-amber-400' : 'text-gray-500 dark:text-gray-400'"
              >
                  {{ isOverSuggested ? 'เกินเวลาแนะนำแล้ว ทำต่อได้ ไม่หักคะแนน' : `เวลาแนะนำ ${quiz.time_limit} นาที · ใช้เกินได้ ไม่หักคะแนน` }}
              </p>
          </div>

          <!-- Rules Banner -->
          <div
              v-if="!submitResult"
              class="mb-4 rounded-xl border border-blue-100 bg-blue-50 p-3 text-xs text-blue-900 dark:border-blue-900/50 dark:bg-blue-900/20 dark:text-blue-200 sm:text-sm"
          >
              <ul class="list-disc space-y-1 pl-4">
                  <li>เลือกคำตอบแล้วกด "บันทึกคำตอบ" ทีละข้อ · ข้อที่ยังไม่บันทึกมีกรอบสีส้ม</li>
                  <li>ตอบครั้งแรกฟรี · แก้คำตอบที่บันทึกแล้วมีค่าแก้ตามที่ครูตั้ง</li>
                  <li>ทำเสร็จกด "ส่งข้อสอบ" — ข้อที่เลือกค้างไว้ ระบบบันทึกให้ก่อนส่ง</li>
              </ul>
          </div>

          <!-- Post-Submit Result Screen -->
          <section
              v-if="submitResult"
              class="rounded-2xl border border-gray-200 bg-white p-4 text-center shadow-sm dark:border-gray-700 dark:bg-gray-800 sm:p-8"
              aria-live="polite"
          >
              <Icon icon="fluent:checkmark-circle-24-filled" class="mx-auto h-12 w-12 text-emerald-500 dark:text-emerald-400" />
              <h2 class="mt-3 text-xl font-bold text-gray-900 dark:text-white sm:text-2xl">
                  ส่งข้อสอบแล้ว
              </h2>

              <p
                  v-if="submitResult.score !== null && submitResult.score !== undefined"
                  class="mt-3 text-3xl font-black text-gray-900 dark:text-white sm:text-4xl"
              >
                  {{ formatScore(submitResult.score) }}
                  <span class="text-base font-medium text-gray-500 dark:text-gray-400">/ {{ formatScore(fullScore) }} คะแนน</span>
              </p>

              <p
                  v-if="submitResult.percentage !== null && submitResult.percentage !== undefined"
                  class="mt-2 flex flex-wrap items-center justify-center gap-2 text-sm text-gray-700 dark:text-gray-300"
              >
                  <span class="font-bold">{{ Math.round(Number(submitResult.percentage) || 0) }}%</span>
                  <span
                      v-if="submitResult.status !== null && submitResult.status !== undefined"
                      :class="[
                          'inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-bold',
                          Number(submitResult.status) === 3
                              ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300'
                              : 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300'
                      ]"
                  >
                      {{ Number(submitResult.status) === 3 ? 'ผ่านเกณฑ์' : 'ยังไม่ผ่านเกณฑ์' }}
                  </span>
                  <span v-if="quiz?.passing_score !== null && quiz?.passing_score !== undefined" class="text-gray-500 dark:text-gray-400">
                      (เกณฑ์ผ่าน {{ quiz.passing_score }}%)
                  </span>
              </p>

              <p class="mt-3 text-sm text-gray-600 dark:text-gray-300">
                  คะแนนนี้นับเข้าคะแนนรายวิชาแล้ว
              </p>

              <p v-if="unansweredAtSubmit > 0" class="mt-1 text-sm text-amber-700 dark:text-amber-400">
                  ไม่ได้ตอบ {{ unansweredAtSubmit }} ข้อ (ข้อนั้นได้ 0 คะแนน)
              </p>

              <div class="mt-6 flex flex-col gap-2 sm:flex-row sm:justify-center">
                  <button
                      type="button"
                      class="min-h-[44px] rounded-xl bg-indigo-600 px-5 font-bold text-white hover:bg-indigo-700 dark:bg-indigo-500 dark:hover:bg-indigo-600"
                      @click="router.replace(`/Learn/Courses/${courseId}/quizzes/${quizId}`)"
                  >
                      ดูรายละเอียดข้อสอบ
                  </button>
                  <button
                      type="button"
                      class="min-h-[44px] rounded-xl border border-gray-300 px-5 font-semibold text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700"
                      @click="router.replace(`/Learn/Courses/${courseId}/quizzes`)"
                  >
                      กลับหน้ารวมข้อสอบ
                  </button>
              </div>
          </section>

          <!-- Main Question Runner -->
          <div v-else-if="normalizedQuestions.length > 0">
             <QuestionsListViewer
                ref="viewerRef"
                v-model="quizResult"
                :questions="normalizedQuestions"
                :quizId="parseInt(quizId as string)"
                :courseId="parseInt(courseId as string)"
                :quiz="quiz"
                :quizResult="quizResult"
                @start-required="restartFromStartRequired"
                :questionApiRoute="`/api/quizs/${quizId}`"
            />
            
            <div class="mt-8 flex justify-center pb-10">
                 <button
                    type="button"
                    @click="openSubmitSheet"
                    :disabled="isSubmitting || !!submitResult"
                    :class="[
                        'min-h-[44px] px-8 py-3 text-white rounded-xl font-bold shadow-lg transition-all active:scale-95 flex items-center justify-center gap-2 border-b-4',
                        isSubmitting || submitResult
                            ? 'bg-gray-500 border-gray-600 opacity-75 cursor-not-allowed'
                            : 'bg-indigo-600 hover:bg-indigo-700 border-indigo-800 hover:border-b-2 hover:translate-y-[2px] shadow-indigo-200 dark:shadow-none'
                    ]"
                 >
                    <Icon icon="fluent:send-24-filled" class="w-5 h-5 flex-shrink-0" />
                    <span class="whitespace-nowrap">ส่งข้อสอบ</span>
                 </button>
            </div>
          </div>

          <div v-else class="flex flex-col items-center justify-center p-20 bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-200 dark:border-gray-700">
             <Icon icon="fluent:document-error-24-regular" class="w-16 h-16 text-gray-300 mb-4" />
             <h3 class="text-xl font-medium text-gray-600 dark:text-gray-400">ยังไม่มีคำถามในข้อสอบชุดนี้</h3>
             <p class="text-gray-400 mt-2">โปรดติดต่อผู้สอน</p>
          </div>
      </div>

      <QuizQuestionNavigator
          :open="showNavigator"
          :items="navigatorItems"
          @close="showNavigator = false"
          @go-to="goToQuestion"
      />

      <QuizSubmitSheet
          :open="showSubmitSheet"
          :total="normalizedQuestions.length"
          :saved="savedCount"
          :unanswered="sheet.unanswered"
          :pending-first="sheet.pendingFirst"
          :pending-edit="sheet.pendingEdit"
          :submitting="isSubmitting"
          @close="showSubmitSheet = false"
          @confirm="submitAttempt"
          @go-to="goToQuestion"
      />
  </div>
</template>
