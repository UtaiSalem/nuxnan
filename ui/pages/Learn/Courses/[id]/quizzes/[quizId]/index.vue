<script setup lang="ts">
import { Icon } from '@iconify/vue'
import { isLateFeeDue, lateFeeNote, type QuizLateFee } from '~/composables/useQuizLateFee'
import RadialProgress from '~/components/Common/RadialProgress.vue';
import QuizDuplicateModal from '~/components/learn/course/quiz/QuizDuplicateModal.vue';
import ExamEligibilityPanel from '~/components/learn/course/ExamEligibilityPanel.vue';
import CourseStepTrack from '~/components/learn/course/progress/CourseStepTrack.vue'
import { useMyLearning, quizSteps, quizSummary } from '~/composables/useMyLearning'

const route = useRoute()
const courseId = route.params.id
const quizId = route.params.quizId
const api = useApi()
const swal = useSweetAlert()

const isCourseAdmin = inject<Ref<boolean>>('isCourseAdmin')
const courseMemberOfAuth = inject<Ref<any>>('courseMemberOfAuth')
const { resolveLastViewedGroupId, saveLastViewedGroup } = useLastViewedGroup(courseId)

// Group filter selection — remember the group the admin last viewed
const onSelectGroup = (groupId: number) => {
  selectedGroupId.value = groupId
  if (isCourseAdmin?.value) saveLastViewedGroup(groupId, courseMemberOfAuth?.value)
}

// Restore the last viewed group once the quiz + group list are available (client only)
onMounted(() => {
  if (!isCourseAdmin?.value || selectedGroupId.value) return
  const lastId = resolveLastViewedGroupId(courseMemberOfAuth?.value)
  if (lastId && groups.value.some((g: any) => g.id === lastId)) {
    selectedGroupId.value = lastId
  }
})

// Duplicate Modal State
const showDuplicateModal = ref(false)

const openDuplicateModal = () => {
  showDuplicateModal.value = true
}

const handleDuplicated = (newQuiz: any) => {
  // If duplicated to same course, could navigate to new quiz
  if (newQuiz && newQuiz.course_id === Number(courseId)) {
    refresh()
  }
}

// Group filter state
const groups = ref<any[]>([])
const selectedGroupId = ref<number | null>(null)
const canTakeExam = ref(true)
const eligibility = ref<any>(null)
const lateFee = ref<QuizLateFee | null>(null)
const lateFeeText = computed(() => lateFeeNote(lateFee.value))
const remediationStatus = ref<any>(null)
const retakeStatus = ref<any>(null)
const remediationSessionsEnabled = false

// Fetch quiz details
const { data: quiz, refresh, pending } = await useAsyncData(
  `course-quiz-${quizId}`,
  async () => {
    const res = await api.get(`/api/courses/${courseId}/quizzes/${quizId}`)
    lateFee.value = res.late_fee ?? null
    if (res.groups) {
      groups.value = res.groups
    }
    if (res.canTakeExam !== undefined) {
      canTakeExam.value = res.canTakeExam
      eligibility.value = res.eligibility
    }
    
    remediationStatus.value = res.remediation_status || null
    retakeStatus.value = res.retake_status || null
    
    return res.quiz
  }
)

// แถบข้อสอบรายวิชา (P1-m) — เฉพาะสมาชิกที่ไม่ใช่ครู · ไม่บล็อกเนื้อหา
const trackCourseId = computed<number | undefined>(() => {
  if (!quiz.value || isCourseAdmin?.value || !courseMemberOfAuth?.value) return undefined
  const id = Number(courseId)
  return Number.isFinite(id) && id > 0 ? id : undefined
})
const { data: myLearning, loading: trackLoading, error: trackError, refresh: refreshTrack } =
  useMyLearning(trackCourseId, ref(null))

const quizTrack = computed(() => quizSteps(myLearning.value?.quizzes ?? []))
const quizTrackSummary = computed(() => myLearning.value ? quizSummary(myLearning.value.quizzes) : null)
// เทียบด้วย id — ห้ามเทียบ url กับ route.path (ตัวพิมพ์ /Learn/Courses ไม่ตรงกับ url จาก backend)
const activeTrackUrl = computed(() =>
  myLearning.value?.quizzes.find(q => String(q.id) === String(quizId))?.url ?? null
)
const showTrack = computed(() =>
  !!trackCourseId.value && !trackError.value && (myLearning.value?.quizzes.length ?? 0) > 0
)
const showTrackSkeleton = computed(() =>
  !!trackCourseId.value && !trackError.value && !myLearning.value && trackLoading.value
)

const onEligibilityUnlocked = () => {
  refresh()
  if (trackCourseId.value) refreshTrack()
}

// Filtered student results by group
const filteredStudentResults = computed(() => {
  if (!quiz.value?.student_results) return []
  if (!selectedGroupId.value) return quiz.value.student_results

  const group = groups.value.find((g: any) => g.id === selectedGroupId.value)
  if (!group) return quiz.value.student_results
  return quiz.value.student_results.filter((result: any) =>
    group.member_user_ids.includes(result.user_id)
  )
})

const startQuiz = async () => {
  if (notOpen.value) return
  if (!canTakeExam.value && eligibility.value) {
    swal.warning('กรุณาดำเนินการคืนสิทธิ์สอบก่อนเริ่มทำข้อสอบ', 'ไม่มีสิทธิ์สอบ')
    return
  }

  navigateTo(`/Learn/Courses/${courseId}/quizzes/${quizId}/attempt`)
}

const editQuiz = () => {
  navigateTo(`/Learn/Courses/${courseId}/quizzes/${quizId}/edit`)
}

const deleteQuiz = async () => {
  const detail = [
    quiz.value.questions_count ? `${quiz.value.questions_count} คำถาม` : null,
    quiz.value.student_results?.length ? `${quiz.value.student_results.length} ผลคะแนน` : null,
  ].filter(Boolean).join(' · ')

  const ok = await swal.confirmDelete(
    `ข้อสอบ "${quiz.value.title}"`,
    `การลบจะลบ${detail || 'คำถาม คำตอบของนักเรียน และรูปภาพที่เกี่ยวข้อง'}ทั้งหมด<br>และจะคำนวณคะแนนรวมของรายวิชาใหม่`
  )
  if (!ok) return

  swal.showLoading('กำลังลบข้อสอบ...')
  try {
    await api.delete(`/api/courses/${courseId}/quizzes/${quizId}`)
    swal.close()
    swal.toast('ลบข้อสอบเรียบร้อย', 'success')
    navigateTo(`/Learn/Courses/${courseId}/quizzes`)
  } catch (err: any) {
    swal.close()
    swal.error(err?.data?.msg || err?.data?.message || 'ไม่สามารถลบข้อสอบได้')
  }
}


const recalculateScores = async () => {
  const confirmed = await swal.confirm(
    'ระบบจะคำนวณผลคะแนนของนักเรียนทุกคนใหม่ตามเกณฑ์ปัจจุบัน หากมีการแก้ไขคะแนนหรือข้อสอบหลังจากนักเรียนสอบเสร็จ แนะนำให้กดปุ่มนี้',
    'คำนวณคะแนนใหม่?',
    { confirmText: 'ยืนยัน, คำนวณใหม่', cancelText: 'ยกเลิก', icon: 'question' }
  )
  if (!confirmed) return

  swal.showLoading('กำลังคำนวณ...')
  try {
    const res = await api.post(`/api/courses/${courseId}/quizzes/${quizId}/recalculate`) as any
    swal.close()
    await swal.success(res?.message || 'คำนวณคะแนนเรียบร้อย', 'เรียบร้อย')
    refresh()
  } catch (err: any) {
    swal.close()
    swal.error(err?.data?.message || 'ไม่สามารถคำนวณคะแนนได้')
  }
}

// Formatters
const formatDate = (date: string) => {
  if (!date) return '-'
  return new Date(date).toLocaleDateString('th-TH', {
    year: 'numeric',
    month: 'long',
    day: 'numeric',
    hour: '2-digit',
    minute: '2-digit'
  })
}

/**
 * วันที่แบบตัวเลขล้วน สำหรับตาราง/รายการผลการสอบ — 13/08/2569 08:53
 * ชื่อเดือนไทยแบบยาวกินความกว้างคอลัมน์มากเกินไป
 * locale th-TH ใช้ปฏิทินพุทธเป็นค่าเริ่มต้น ปีจึงออกมาเป็น พ.ศ. เหมือน formatDate เดิม
 */
const formatDateNumeric = (date: string) => {
  if (!date) return '-'
  const d = new Date(date)
  if (isNaN(d.getTime())) return '-'
  const day = d.toLocaleDateString('th-TH', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
  })
  const time = d.toLocaleTimeString('th-TH', {
    hour: '2-digit',
    minute: '2-digit',
    hour12: false,
  })
  return `${day} ${time}`
}

const getStatusBadge = computed(() => {
  if (!quiz.value) return {}
  if (quiz.value.is_active) {
    return { text: 'เผยแพร่แล้ว', class: 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400' }
  }
  return { text: 'ฉบับร่าง', class: 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-400' }
})

// D4.1 — ค่าจาก backend (P0-i: quiz.is_open) ก่อน ไม่มีค่อยคิดจาก start_date
const notOpen = computed(() => {
  const q = quiz.value
  if (!q) return false
  if (q.is_open !== undefined && q.is_open !== null) return q.is_open === false
  return !!q.start_date && new Date(q.start_date) > new Date()
})
const isSubmitted = computed(() => !!quiz.value?.current_result?.completed_at)
const inProgress = computed(() => !!quiz.value?.current_result && !quiz.value.current_result.completed_at)
const isOverdue = computed(() => !!quiz.value?.end_date && new Date(quiz.value.end_date) < new Date())
const startLabel = computed(() => {
  if (notOpen.value) return `เปิดให้ทำ ${formatDate(quiz.value?.start_date)}`
  if (inProgress.value) return 'ทำต่อ'
  if (isSubmitted.value) return 'สอบแก้'
  return isLateFeeDue(lateFee.value)
    ? `เริ่มทำ · ค่าทำหลังกำหนด ${lateFee.value!.amount} แต้ม`
    : 'เริ่มทำ'
})

</script>

<template>
  <div class="container mx-auto px-0 sm:px-4 py-6 max-w-4xl">
    
    <!-- Loading -->
    <div v-if="pending" class="flex justify-center p-8 sm:p-12">
      <Icon icon="svg-spinners:3-dots-fade" class="w-10 h-10 text-gray-400" />
    </div>

    <div v-else-if="quiz">
      <!-- Header / Nav -->
      <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 mb-6">
        <button 
          @click="navigateTo(`/Learn/Courses/${courseId}/quizzes`)"
          class="flex items-center gap-2 text-gray-500 hover:text-gray-900 dark:hover:text-white transition-colors"
        >
          <Icon icon="fluent:arrow-left-24-regular" class="w-5 h-5" />
          <span>กลับไปหน้ารวมข้อสอบ</span>
        </button>

        <div v-if="isCourseAdmin" class="flex items-center gap-2 flex-wrap">
          <button 
            @click="openDuplicateModal"
            class="min-h-[44px] sm:min-h-0 px-4 py-2 rounded-lg bg-purple-50 text-purple-600 hover:bg-purple-100 dark:bg-purple-900/20 dark:text-purple-400 dark:hover:bg-purple-900/30 transition-colors flex items-center gap-2"
          >
            <Icon icon="fluent:copy-24-regular" class="w-5 h-5" />
            <span class="hidden sm:inline">คัดลอก</span>
          </button>
          <button 
            @click="editQuiz"
            class="min-h-[44px] sm:min-h-0 px-4 py-2 rounded-lg bg-blue-50 text-blue-600 hover:bg-blue-100 dark:bg-blue-900/20 dark:text-blue-400 dark:hover:bg-blue-900/30 transition-colors flex items-center gap-2"
          >
            <Icon icon="fluent:edit-24-regular" class="w-5 h-5" />
            <span class="hidden sm:inline">แก้ไข</span>
          </button>
          <button 
            @click="deleteQuiz"
            class="min-h-[44px] sm:min-h-0 px-4 py-2 rounded-lg bg-red-50 text-red-600 hover:bg-red-100 dark:bg-red-900/20 dark:text-red-400 dark:hover:bg-red-900/30 transition-colors flex items-center gap-2"
          >
            <Icon icon="fluent:delete-24-regular" class="w-5 h-5" />
            <span class="hidden sm:inline">ลบ</span>
          </button>
        </div>
      </div>

      <!-- แถบข้อสอบรายวิชา (P1-m) — เฉพาะสมาชิกที่ไม่ใช่ครู -->
      <div
        v-if="showTrackSkeleton"
        class="mb-4 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-3 sm:p-6 animate-pulse"
        aria-hidden="true"
      >
        <div class="h-4 w-24 rounded bg-gray-200 dark:bg-gray-700" />
        <div class="mt-4 flex gap-6 overflow-hidden">
          <div v-for="n in 4" :key="n" class="flex-shrink-0 flex flex-col items-center gap-2">
            <div class="w-11 h-11 rounded-full bg-gray-200 dark:bg-gray-700" />
            <div class="h-3 w-14 rounded bg-gray-200 dark:bg-gray-700" />
          </div>
        </div>
      </div>
      <CourseStepTrack
        v-else-if="showTrack"
        class="mb-4"
        title="ข้อสอบรายวิชา"
        :steps="quizTrack"
        :summary="quizTrackSummary"
        :active-url="activeTrackUrl"
        empty-text="ยังไม่มีข้อสอบ"
      />

      <!-- Main Content -->
      <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-200 dark:border-gray-700 overflow-hidden">
        
        <!-- Cover / Banner Area -->
        <div class="bg-gradient-to-r from-purple-600 to-indigo-600 p-4 sm:p-6 sm:p-8 text-white">
          <div class="flex flex-col sm:flex-row items-center sm:items-start text-center sm:text-left gap-4">
            <div class="w-16 h-16 rounded-xl bg-white/20 backdrop-blur-sm flex items-center justify-center border border-white/30 shrink-0">
              <Icon icon="fluent:quiz-new-24-filled" class="w-8 h-8 text-white" />
            </div>
            <div>
              <div class="flex flex-wrap justify-center sm:justify-start items-center gap-2 mb-2">
                <span v-if="isCourseAdmin" class="px-2 py-0.5 rounded-full text-xs font-medium bg-white/20 text-white border border-white/20">
                  {{ getStatusBadge.text }}
                </span>
                <span v-if="quiz.time_limit" class="flex items-center gap-1 text-xs bg-black/20 px-2 py-0.5 rounded-full">
                  <Icon icon="fluent:timer-24-filled" class="w-3 h-3" />
                  แนะนำ {{ quiz.time_limit }} นาที
                </span>
              </div>
              <h1 class="text-3xl font-bold mb-2">{{ quiz.title }}</h1>
              <p class="text-purple-100 text-lg opacity-90">{{ quiz.description || 'ไม่มีคำอธิบาย' }}</p>
            </div>
          </div>
        </div>

        <!-- Info Grid -->
        <div class="grid md:grid-cols-3 divide-y md:divide-y-0 md:divide-x divide-gray-200 dark:divide-gray-700 border-b border-gray-200 dark:border-gray-700">
          <div class="p-4 sm:p-6 text-center">
            <div class="text-sm text-gray-500 mb-1">จำนวนข้อ</div>
            <div class="text-2xl font-bold text-gray-900 dark:text-white">
              {{ quiz.questions_count ?? quiz.questions?.length ?? 0 }}
            </div>
          </div>
          <div class="p-4 sm:p-6 text-center">
            <div class="text-sm text-gray-500 mb-1">คะแนนเต็ม</div>
            <div class="text-2xl font-bold text-gray-900 dark:text-white">
              {{ quiz.total_score || 0 }}
            </div>
          </div>
          <div class="p-4 sm:p-6 text-center">
            <div class="text-sm text-gray-500 mb-1">เกณฑ์ผ่าน</div>
            <div class="text-2xl font-bold text-gray-900 dark:text-white">
              {{ quiz.passing_score }}%
            </div>
          </div>
        </div>

        <!-- Dates -->
        <div class="p-4 sm:p-6 bg-gray-50 dark:bg-gray-700/30 border-b border-gray-200 dark:border-gray-700">
          <div class="grid md:grid-cols-2 gap-4 text-sm">
            <div class="flex items-center gap-3">
              <div class="w-10 h-10 flex-shrink-0 rounded-full bg-blue-100 dark:bg-blue-900/30 flex items-center justify-center text-blue-600 dark:text-blue-400">
                <Icon icon="fluent:calendar-ltr-24-regular" class="w-5 h-5" />
              </div>
              <div class="min-w-0 flex-1 break-words">
                <p class="text-gray-500">เปิดให้ทำ</p>
                <p class="font-medium text-gray-900 dark:text-white">{{ quiz.start_date ? formatDate(quiz.start_date) : 'ทำได้ทันที' }}</p>
              </div>
            </div>
            <div class="flex items-center gap-3">
              <div class="w-10 h-10 flex-shrink-0 rounded-full bg-orange-100 dark:bg-orange-900/30 flex items-center justify-center text-orange-600 dark:text-orange-400">
                <Icon icon="fluent:calendar-end-24-regular" class="w-5 h-5" />
              </div>
              <div class="min-w-0 flex-1 break-words">
                <p class="text-gray-500">กำหนดส่ง</p>
                <p class="font-medium text-gray-900 dark:text-white">{{ quiz.end_date ? formatDate(quiz.end_date) : 'ไม่มีกำหนด' }}</p>
                <p v-if="!isCourseAdmin && isOverdue && !isSubmitted" class="mt-0.5 text-xs font-medium text-orange-600 dark:text-orange-400">เลยกำหนดแล้ว · ยังทำได้</p>
              </div>
            </div>
          </div>
        </div>

        <!-- Action Area -->
        <div class="p-4 sm:p-6 lg:p-8 text-center">
          <div v-if="!isCourseAdmin">
             <!-- Eligibility Panel / Retake Grant -->
             <div v-if="(!canTakeExam && eligibility) || retakeStatus?.can_retake" class="mb-8 text-left">
               <ExamEligibilityPanel 
                  :course-id="courseId" 
                  :can-take-exam="canTakeExam" 
                  :eligibility="eligibility"
                  :retake-status="retakeStatus"
                  @unlocked="onEligibilityUnlocked"
               />
             </div>

             <!-- Remediation Status Card -->
             <div v-if="remediationSessionsEnabled && remediationStatus" class="mb-6 p-4 rounded-xl border-2 transition-all"
                  :class="[
                    remediationStatus.enrollment?.status === 'passed' ? 'bg-green-50 border-green-200 dark:bg-green-900/10 dark:border-green-800' :
                    remediationStatus.enrollment?.status === 'failed' ? 'bg-red-50 border-red-200 dark:bg-red-900/10 dark:border-red-800' :
                    'bg-blue-50 border-blue-200 dark:bg-blue-900/10 dark:border-blue-800'
                  ]">
               <div class="flex items-start gap-3">
                 <div class="p-2 rounded-lg"
                      :class="[
                        remediationStatus.enrollment?.status === 'passed' ? 'bg-green-100 text-green-600' :
                        remediationStatus.enrollment?.status === 'failed' ? 'bg-red-100 text-red-600' :
                        'bg-blue-100 text-blue-600'
                      ]">
                   <Icon :icon="remediationStatus.enrollment?.status === 'passed' ? 'fluent:checkmark-circle-24-filled' : 
                               remediationStatus.enrollment?.status === 'failed' ? 'fluent:dismiss-circle-24-filled' : 
                               'fluent:info-24-filled'" class="w-6 h-6" />
                 </div>
                 <div class="flex-1 text-left">
                   <h4 class="font-bold text-gray-900 dark:text-white mb-1">
                     รอบแก้ตัว: {{ remediationStatus.session_title }}
                   </h4>
                   
                   <!-- Case 1: Not enrolled -->
                   <template v-if="!remediationStatus.enrollment">
                     <p class="text-sm text-gray-600 dark:text-gray-400 mb-3">คุณมีสิทธิ์ลงทะเบียนสอบแก้ตัวสำหรับวิชานี้</p>
                     <NuxtLink :to="`/Learn/Courses/${courseId}/gradebook/remediation`" 
                               class="inline-flex items-center gap-1 text-sm font-bold text-blue-600 hover:underline">
                       ดูรายละเอียดและลงทะเบียน <Icon icon="fluent:arrow-right-24-regular" />
                     </NuxtLink>
                   </template>

                   <!-- Case 2: Enrolled/Confirmed -->
                   <template v-else-if="['enrolled', 'confirmed'].includes(remediationStatus.enrollment.status)">
                     <p class="text-sm text-gray-600 dark:text-gray-400">คุณลงทะเบียนรอบแก้ตัวไว้แล้ว กรุณารอผลการพิจารณาหรือเข้าสอบตามกำหนดการ</p>
                   </template>

                   <!-- Case 3: Passed -->
                   <template v-else-if="remediationStatus.enrollment.status === 'passed'">
                     <p class="text-sm text-gray-600 dark:text-gray-400 mb-1">คุณผ่านการแก้ตัวแล้ว! คุณสามารถสอบใหม่เพื่อปรับปรุงคะแนนได้</p>
                     <p v-if="remediationStatus.enrollment.remediation_score" class="text-xs font-bold text-green-600">
                       คะแนนแก้ตัวที่ได้รับ: {{ remediationStatus.enrollment.remediation_score }}
                     </p>
                   </template>

                   <!-- Case 4: Failed -->
                   <template v-else-if="remediationStatus.enrollment.status === 'failed'">
                     <p class="text-sm text-gray-600 dark:text-gray-400">คุณไม่ผ่านการแก้ตัวในรอบนี้</p>
                   </template>
                 </div>
               </div>
             </div>

             <div v-if="quiz.current_result && quiz.current_result.completed_at" class="bg-gray-100 dark:bg-gray-700/50 rounded-xl p-4 sm:p-6 mb-6">
                <h3 class="text-lg font-semibold mb-4 text-center">ผลสอบของคุณ</h3>
                <p class="-mt-2 mb-2 text-center text-xs text-gray-500 dark:text-gray-400">ส่งเมื่อ {{ formatDate(quiz.current_result.completed_at) }}</p>
                <div class="flex justify-center gap-12 text-center py-4">
                    <div class="flex flex-col items-center">
                        <RadialProgress 
                            :percentage="(quiz.current_result.score / quiz.total_score) * 100" 
                            :color="quiz.current_result.status === 3 ? (parseFloat(quiz.current_result.percentage) < quiz.passing_score + 10 ? 'text-orange-500' : 'text-green-600') : 'text-red-500'" 
                            :trackColor="'text-gray-100 dark:text-gray-700'"
                            :size="100" 
                            :strokeWidth="8"
                        >
                            <div class="flex flex-col items-center mt-1">
                                <span class="text-2xl font-bold" :class="quiz.current_result.status === 3 ? (parseFloat(quiz.current_result.percentage) < quiz.passing_score + 10 ? 'text-orange-600' : 'text-green-600') : 'text-red-600'">
                                    {{ quiz.current_result.score }}
                                </span>
                                <span class="text-xs text-gray-400 font-medium">/ {{ quiz.total_score }}</span>
                            </div>
                        </RadialProgress>
                        <div class="text-sm font-bold mt-3 text-gray-500">คะแนน</div>
                    </div>

                    <div class="flex flex-col items-center">
                         <RadialProgress 
                            :percentage="parseFloat(quiz.current_result.percentage)" 
                            :color="quiz.current_result.status === 3 ? (parseFloat(quiz.current_result.percentage) < quiz.passing_score + 10 ? 'text-orange-500' : 'text-green-600') : 'text-red-500'" 
                            :trackColor="'text-gray-100 dark:text-gray-700'"
                            :size="100" 
                            :strokeWidth="8"
                        >
                            <span class="text-xl font-bold" :class="quiz.current_result.status === 3 ? (parseFloat(quiz.current_result.percentage) < quiz.passing_score + 10 ? 'text-orange-600' : 'text-green-600') : 'text-red-600'">
                                {{ parseFloat(quiz.current_result.percentage).toFixed(0) }}%
                            </span>
                        </RadialProgress>
                        <div class="text-sm font-bold mt-3 text-gray-500">เปอร์เซ็นต์</div>
                    </div>
                </div>
                 <div class="mt-4 text-center">
                    <span class="px-3 py-1 rounded-full text-sm font-bold" 
                        :class="quiz.current_result.status === 3 ? (parseFloat(quiz.current_result.percentage) < quiz.passing_score + 10 ? 'bg-orange-100 text-orange-700' : 'bg-green-100 text-green-700') : 'bg-red-100 text-red-700'">
                         {{ quiz.current_result.status === 3 ? (parseFloat(quiz.current_result.percentage) < quiz.passing_score + 10 ? 'ผ่านเฉียดฉิว' : 'ผ่านฉลุย') : 'ไม่ผ่าน' }}
                    </span>
                 </div>
             </div>

            <div v-if="inProgress" class="mx-auto mb-4 flex max-w-md items-start gap-2 rounded-xl border border-amber-200 bg-amber-50 p-3 text-left text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-900/20 dark:text-amber-300">
              <Icon icon="fluent:hourglass-half-24-regular" class="h-5 w-5 flex-shrink-0" />
              <p class="min-w-0 flex-1 break-words">ทำค้างอยู่ · บันทึกคำตอบแล้ว {{ quiz.current_result.attempted_questions || 0 }} จาก {{ quiz.questions_count ?? 0 }} ข้อ</p>
            </div>

            <button 
              @click="startQuiz"
              :disabled="notOpen"
              class="inline-flex min-h-[44px] w-full items-center justify-center gap-3 rounded-xl px-6 py-3 text-base font-bold sm:w-auto sm:px-8 sm:py-4 sm:text-lg"
              :class="notOpen ? 'cursor-not-allowed bg-gray-200 text-gray-500 dark:bg-gray-700 dark:text-gray-400' : 'bg-gradient-to-r from-purple-600 to-indigo-600 text-white transition-all duration-300 hover:scale-105 hover:shadow-lg'"
            >
              <Icon :icon="notOpen ? 'fluent:lock-closed-24-filled' : isSubmitted ? 'fluent:arrow-rotate-clockwise-24-filled' : 'fluent:play-circle-24-filled'" class="w-8 h-8 flex-shrink-0" />
              <span class="min-w-0 break-words">{{ startLabel }}</span>
            </button>
            <ul v-if="!isSubmitted" class="mx-auto mt-4 max-w-md space-y-2 text-left text-sm text-gray-600 dark:text-gray-300">
              <li v-if="quiz.time_limit" class="flex items-start gap-2">
                <Icon icon="fluent:checkmark-circle-16-regular" class="mt-0.5 h-4 w-4 flex-shrink-0 text-indigo-500" />
                <span class="min-w-0 flex-1 break-words">เวลาแนะนำ {{ quiz.time_limit }} นาที — ใช้เกินได้ ไม่หักคะแนน ระบบไม่ส่งให้เอง</span>
              </li>
              <li class="flex items-start gap-2">
                <Icon icon="fluent:checkmark-circle-16-regular" class="mt-0.5 h-4 w-4 flex-shrink-0 text-indigo-500" />
                <span class="min-w-0 flex-1 break-words">เลือกคำตอบแล้วกด "บันทึกคำตอบ" ทีละข้อ · ข้อที่เลือกค้างไว้ ระบบบันทึกให้ตอนกด "ส่งข้อสอบ"</span>
              </li>
              <li class="flex items-start gap-2">
                <Icon icon="fluent:checkmark-circle-16-regular" class="mt-0.5 h-4 w-4 flex-shrink-0 text-indigo-500" />
                <span class="min-w-0 flex-1 break-words">ตอบครั้งแรกฟรี · แก้คำตอบที่บันทึกแล้วมีค่าแก้ตามที่ครูตั้ง</span>
              </li>
              <li class="flex items-start gap-2">
                <Icon icon="fluent:checkmark-circle-16-regular" class="mt-0.5 h-4 w-4 flex-shrink-0 text-indigo-500" />
                <span class="min-w-0 flex-1 break-words">กด "ส่งข้อสอบ" เมื่อทำเสร็จ แล้วรู้คะแนนทันที</span>
              </li>
              <li v-if="lateFeeText" class="flex items-start gap-2">
                <Icon icon="fluent:coin-multiple-24-regular" class="mt-0.5 h-4 w-4 flex-shrink-0 text-amber-600 dark:text-amber-400" />
                <span class="min-w-0 flex-1 break-words">{{ lateFeeText }}</span>
              </li>
              <li v-if="isOverdue" class="flex items-start gap-2">
                <Icon icon="fluent:checkmark-circle-16-regular" class="mt-0.5 h-4 w-4 flex-shrink-0 text-indigo-500" />
                <span class="min-w-0 flex-1 break-words">เลยกำหนดส่งแล้วก็ยังทำได้</span>
              </li>
            </ul>
            <p v-else class="mx-auto mt-4 max-w-md break-words text-sm text-gray-600 dark:text-gray-300">
              "สอบแก้" คือเปิดกระดาษคำตอบเดิม — ข้อที่ตอบแล้วยังอยู่ แก้ได้ทีละข้อ (มีค่าแก้ตามที่ครูตั้ง) · ข้อที่ยังว่างตอบได้ฟรี · คะแนนคิดใหม่ทันทีที่บันทึก
            </p>
          </div>
          <div v-else>
            <!-- Group Filter -->
            <div v-if="groups.length > 0" class="mb-4">
              <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-3">
                <Icon icon="fluent:people-team-24-regular" class="w-5 h-5 inline-block mr-1" />
                กรองตามกลุ่ม
              </label>
              <div class="flex flex-wrap gap-2">
                <button class="min-h-[44px] sm:min-h-0"
                  @click="selectedGroupId = null"
                  :class="[
                    'px-4 py-2 rounded-lg text-sm font-medium transition-all duration-200 border',
                    !selectedGroupId
                      ? 'border-purple-500 bg-purple-50 text-purple-700 dark:bg-purple-900/20 dark:text-purple-400 dark:border-purple-500 shadow-sm'
                      : 'border-gray-200 dark:border-gray-700 text-gray-600 dark:text-gray-400 hover:border-purple-300 dark:hover:border-purple-700'
                  ]"
                >
                  ทั้งหมด
                  <span class="ml-1 text-xs opacity-70">({{ quiz.student_results?.length || 0 }})</span>
                </button>
                <button class="min-h-[44px] sm:min-h-0"
                  v-for="group in groups"
                  :key="group.id"
                  @click="onSelectGroup(group.id)"
                  :class="[
                    'px-4 py-2 rounded-lg text-sm font-medium transition-all duration-200 border',
                    selectedGroupId === group.id
                      ? 'border-purple-500 bg-purple-50 text-purple-700 dark:bg-purple-900/20 dark:text-purple-400 dark:border-purple-500 shadow-sm'
                      : 'border-gray-200 dark:border-gray-700 text-gray-600 dark:text-gray-400 hover:border-purple-300 dark:hover:border-purple-700'
                  ]"
                >
                  {{ group.name || `กลุ่ม ${group.id}` }}
                  <span class="ml-1 text-xs opacity-70">({{ group.member_count || 0 }})</span>
                </button>
              </div>
            </div>

            <!-- ผลการสอบ: มือถือแสดงเป็นแถวรายชื่อ, sm+ แสดงเป็นตารางที่เลื่อนแนวนอนได้เอง
                 จงใจไม่ครอบพื้นหลัง/ขอบเป็นการ์ดอีกชั้น เพราะอยู่ในการ์ดขาวใบนอกอยู่แล้ว -->
            <div class="text-left">
                <h3 class="text-base sm:text-lg font-semibold mb-3 sm:mb-4 text-gray-900 dark:text-white">
                  ผลการสอบของนักเรียน
                  <span v-if="selectedGroupId" class="text-sm font-normal text-gray-500 ml-2">
                    ({{ filteredStudentResults.length }} คน)
                  </span>
                </h3>

                <div v-if="filteredStudentResults.length === 0" class="py-8 text-center text-sm text-gray-500 border-t border-gray-200 dark:border-gray-700">
                    {{ selectedGroupId ? 'ไม่มีนักเรียนในกลุ่มนี้ที่ทำข้อสอบ' : 'ยังไม่มีใครทำข้อสอบชุดนี้' }}
                </div>

                <template v-else>
                    <!-- มือถือ: แถวรายชื่อซ้อนลงล่าง -->
                    <ul class="sm:hidden divide-y divide-gray-200 dark:divide-gray-700 border-t border-gray-200 dark:border-gray-700">
                        <li v-for="result in filteredStudentResults" :key="result.id" class="py-3">
                            <div class="flex items-start gap-3">
                                <div class="w-9 h-9 flex-shrink-0 rounded-full bg-gray-200 dark:bg-gray-700 overflow-hidden">
                                    <img v-if="result.user?.avatar" :src="result.user.avatar" class="w-full h-full object-cover">
                                    <Icon v-else icon="fluent:person-24-filled" class="w-full h-full p-1 text-gray-400" />
                                </div>
                                <div class="min-w-0 flex-1">
                                    <p class="text-sm font-medium text-gray-900 dark:text-white break-words">
                                        {{ result.user?.name || 'Unknown' }}
                                    </p>
                                    <p class="text-xs text-gray-500 dark:text-gray-400 break-words mt-0.5">
                                        {{ result.completed_at ? formatDateNumeric(result.completed_at) : (result.started_at ? 'กำลังทำข้อสอบ' : '-') }}
                                    </p>
                                    <div class="flex items-center gap-2 mt-1.5">
                                        <span class="text-sm font-bold text-gray-900 dark:text-white whitespace-nowrap">
                                            {{ result.score }} / {{ quiz.total_score }}
                                        </span>
                                        <span class="text-xs text-gray-500 dark:text-gray-400 whitespace-nowrap">
                                            ({{ parseFloat(result.percentage).toFixed(1) }}%)
                                        </span>
                                    </div>
                                </div>
                                <span v-if="result.completed_at"
                                    class="flex-shrink-0 whitespace-nowrap px-2 py-1 rounded text-xs font-bold"
                                    :class="result.status === 3 ? 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400' : 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-400'"
                                >
                                    {{ result.status === 3 ? 'ผ่าน' : 'ไม่ผ่าน' }}
                                </span>
                                <span v-else class="flex-shrink-0 whitespace-nowrap text-xs text-gray-500 italic">รอผล</span>
                            </div>
                        </li>
                    </ul>

                    <!-- sm ขึ้นไป: ตาราง เลื่อนแนวนอนในกล่องตัวเองเมื่อจอแคบ
                         รวมคะแนนกับเปอร์เซ็นต์เป็นคอลัมน์เดียว (รูปแบบเดียวกับโหมดมือถือ)
                         เพราะคอลัมน์เนื้อหาของ layout กว้าง 460-620px ตาราง 5 คอลัมน์ลงไม่พอดี -->
                    <div class="hidden sm:block overflow-x-auto">
                        <table class="min-w-full text-sm text-left">
                            <thead class="text-xs text-gray-500 dark:text-gray-400 uppercase border-b border-gray-200 dark:border-gray-700">
                                <tr>
                                    <th class="px-3 py-3 font-medium whitespace-nowrap">นักเรียน</th>
                                    <th class="px-3 py-3 font-medium whitespace-nowrap">วันที่สอบ</th>
                                    <th class="px-3 py-3 font-medium whitespace-nowrap">คะแนน</th>
                                    <th class="px-3 py-3 font-medium whitespace-nowrap">สถานะ</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                                <tr v-for="result in filteredStudentResults" :key="result.id">
                                    <td class="px-3 py-3 min-w-[9rem]">
                                        <div class="flex items-center gap-2">
                                            <div class="w-8 h-8 flex-shrink-0 rounded-full bg-gray-200 dark:bg-gray-700 overflow-hidden">
                                                <img v-if="result.user?.avatar" :src="result.user.avatar" class="w-full h-full object-cover">
                                                <Icon v-else icon="fluent:person-24-filled" class="w-full h-full p-1 text-gray-400" />
                                            </div>
                                            <span class="min-w-0 font-medium text-gray-900 dark:text-white break-words">{{ result.user?.name || 'Unknown' }}</span>
                                        </div>
                                    </td>
                                    <td class="px-3 py-3 whitespace-nowrap text-gray-600 dark:text-gray-400">
                                        {{ result.completed_at ? formatDateNumeric(result.completed_at) : (result.started_at ? 'กำลังทำข้อสอบ' : '-') }}
                                    </td>
                                    <td class="px-3 py-3 whitespace-nowrap">
                                        <span class="font-medium text-gray-900 dark:text-white">{{ result.score }} / {{ quiz.total_score }}</span>
                                        <span class="ml-1 text-xs text-gray-500 dark:text-gray-400">({{ parseFloat(result.percentage).toFixed(1) }}%)</span>
                                    </td>
                                    <td class="px-3 py-3 whitespace-nowrap">
                                        <span v-if="result.completed_at"
                                            class="px-2 py-1 rounded text-xs font-bold"
                                            :class="result.status === 3 ? 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400' : 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-400'"
                                        >
                                            {{ result.status === 3 ? 'ผ่าน' : 'ไม่ผ่าน' }}
                                        </span>
                                        <span v-else class="text-gray-500 italic">...</span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </template>
            </div>
            
            <div class="mt-4 flex justify-end gap-2">
                 <button 
                  @click="recalculateScores"
                  class="min-h-[44px] sm:min-h-0 px-4 py-2 rounded-lg bg-orange-50 text-orange-600 hover:bg-orange-100 dark:bg-orange-900/20 dark:text-orange-400 dark:hover:bg-orange-900/30 transition-colors flex items-center gap-2"
                >
                  <Icon icon="fluent:arrow-sync-24-filled" class="w-5 h-5" />
                  คำนวณคะแนนใหม่
                </button>
                 <button 
                  @click="editQuiz"
                  class="min-h-[44px] sm:min-h-0 px-4 py-2 rounded-lg bg-blue-50 text-blue-600 hover:bg-blue-100 dark:bg-blue-900/20 dark:text-blue-400 dark:hover:bg-blue-900/30 transition-colors flex items-center gap-2"
                >
                  <Icon icon="fluent:edit-24-regular" class="w-5 h-5" />
                  แก้ไขข้อสอบ
                </button>
            </div>
          </div>
        </div>
      </div>

    </div>
    
    <!-- Not Found -->
    <div v-else class="text-center py-12">
      <Icon icon="fluent:error-circle-24-regular" class="w-16 h-16 text-gray-300 mx-auto mb-4" />
      <h3 class="text-xl font-semibold text-gray-900 dark:text-white">ไม่พบข้อมูลข้อสอบ</h3>
      <button 
        @click="navigateTo(`/Learn/Courses/${courseId}/quizzes`)"
        class="mt-4 text-purple-600 hover:underline"
      >
        กลับไปหน้ารวม
      </button>
    </div>

    <!-- Duplicate Modal -->
    <QuizDuplicateModal
      :show="showDuplicateModal"
      :quiz="quiz"
      :current-course-id="courseId"
      @close="showDuplicateModal = false"
      @duplicated="handleDuplicated"
    />
  </div>
</template>
