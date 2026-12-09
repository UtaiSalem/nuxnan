<script setup lang="ts">
import { Icon } from '@iconify/vue'
import QuizPost from '~/components/learn/course/quiz/QuizPost.vue'
import QuizDuplicateModal from '~/components/learn/course/quiz/QuizDuplicateModal.vue'
import QuizCreateModal from '~/components/learn/course/quiz/QuizCreateModal.vue'
import ContentLoader from '@/components/accessories/ContentLoader.vue'
import CourseStepTrack from '~/components/learn/course/progress/CourseStepTrack.vue'
import { useMyLearning, quizSteps, quizSummary, type MyLearningQuiz } from '~/composables/useMyLearning'

// Inject course data from parent
const course = inject<Ref<any>>('course')
const isCourseAdmin = inject<Ref<boolean>>('isCourseAdmin')
const courseMemberOfAuth = inject<Ref<any>>('courseMemberOfAuth', ref(null))
const route = useRoute()
const api = useApi()
const swal = useSweetAlert()

// Student learning overview (skipped for admins and non-members)
const learningCourseId = computed<number | undefined>(() => {
  if (!courseMemberOfAuth?.value || isCourseAdmin?.value) return undefined
  const id = Number(course?.value?.id)
  return Number.isFinite(id) && id > 0 ? id : undefined
})

const {
  data: myLearning,
  loading: learningLoading,
  error: learningError,
  refresh: refreshMyLearning,
} = useMyLearning(learningCourseId, ref(null))

const memberStatus = computed<'none' | 'pending' | 'approved'>(() =>
  !courseMemberOfAuth?.value
    ? 'none'
    : Number(courseMemberOfAuth.value.course_member_status) === 1
      ? 'approved'
      : 'pending'
)

const learningQuizById = computed<Map<number, MyLearningQuiz>>(() =>
  new Map((myLearning.value?.quizzes ?? []).map((q) => [Number(q.id), q]))
)

// แถบข้อสอบรายวิชา (P1-m) — หน้ารายการไม่มีวงเน้น
const quizTrack = computed(() => quizSteps(myLearning.value?.quizzes ?? []))
const quizTrackSummary = computed(() => myLearning.value ? quizSummary(myLearning.value.quizzes) : null)
const showQuizTrack = computed(() =>
  !!learningCourseId.value && !learningError.value && (myLearning.value?.quizzes.length ?? 0) > 0
)
const showQuizTrackSkeleton = computed(() =>
  !!learningCourseId.value && !learningError.value && !myLearning.value && learningLoading.value
)

// State
const quizzes = ref<any[]>([])
const isLoading = ref(true)
const error = ref<string | null>(null)

// Duplicate Modal State
const showDuplicateModal = ref(false)
const quizToDuplicate = ref<any>(null)

// Create Modal State
const showCreateModal = ref(false)

// Determine if at root route
const isRoot = computed(() => {
  return /\/quizzes\/?$/.test(route.path)
})

// Fetch quizzes
const fetchQuizzes = async (options?: { silent?: boolean }) => {
  if (!course?.value?.id) return
  const silent = Boolean(options?.silent)
  if (!silent) {
    isLoading.value = true
    error.value = null
  }
  try {
    const response = (await api.get(`/api/courses/${course.value.id}/quizzes`)) as any
    quizzes.value = response.quizzes || response.data || response || []
    if (silent) {
      error.value = null
    }
  } catch (err: any) {
    console.error('Error fetching quizzes:', err)
    if (!silent) {
      error.value = err.message || 'ไม่สามารถโหลดข้อสอบได้'
    }
  } finally {
    if (!silent) {
      isLoading.value = false
    }
  }
}

// Handlers
const handleCreate = () => {
  showCreateModal.value = true
}

// Handle quiz created from modal
const handleQuizCreated = (newQuiz: any) => {
  // Add to list without re-fetching
  if (newQuiz) {
    quizzes.value.unshift(newQuiz)
  }
}

const handleEdit = (quiz: any) => {
  navigateTo(`/Learn/Courses/${course?.value?.id}/quizzes/${quiz.id}/edit`)
}

const handleDelete = async (quiz: any) => {
  const detail = [
    quiz.questions_count ? `${quiz.questions_count} คำถาม` : null,
    quiz.user_results_count ? `${quiz.user_results_count} ผลคะแนน` : null,
  ].filter(Boolean).join(' · ')

  const ok = await swal.confirmDelete(
    `ข้อสอบ "${quiz.title || quiz.name}"`,
    `การลบจะลบ${detail || 'คำถาม คำตอบของนักเรียน และรูปภาพที่เกี่ยวข้อง'}ทั้งหมด<br>และจะคำนวณคะแนนรวมของรายวิชาใหม่`
  )
  if (!ok) return

  swal.showLoading('กำลังลบข้อสอบ...')
  try {
    await api.delete(`/api/courses/${course?.value?.id}/quizzes/${quiz.id}`)
    swal.close()
    swal.toast('ลบข้อสอบเรียบร้อย', 'success')
    quizzes.value = quizzes.value.filter((q: any) => q.id !== quiz.id)
  } catch (err: any) {
    swal.close()
    swal.error(err?.data?.msg || err?.data?.message || 'ไม่สามารถลบข้อสอบได้')
  }
}

const handleStart = (quiz: any) => {
  navigateTo(`/Learn/Courses/${course?.value?.id}/quizzes/${quiz.id}/attempt`)
}

const handleView = (quiz: any) => {
  navigateTo(`/Learn/Courses/${course?.value?.id}/quizzes/${quiz.id}`)
}

// Handle Duplicate
const handleDuplicate = (quiz: any) => {
  quizToDuplicate.value = quiz
  showDuplicateModal.value = true
}

const handleDuplicated = async (newQuiz: any) => {
  // If duplicated to same course, refresh list
  if (newQuiz && newQuiz.course_id === course?.value?.id) {
    await fetchQuizzes()
  }
}

onMounted(() => {
  fetchQuizzes()
})

watch(isRoot, (nowRoot) => {
  if (!nowRoot) return
  if (learningCourseId.value) {
    refreshMyLearning()
  }
  fetchQuizzes({ silent: true })
})
</script>

<template>
  <div class="px-0 sm:px-3 sm:px-4 lg:px-0 pb-6">
    <!-- Child Route Content -->
    <NuxtPage />

    <!-- Main Quizzes List (only show when at root) -->
    <template v-if="isRoot">
      <!-- Loading State -->
      <ContentLoader v-if="isLoading" />
      
      <!-- Error State -->
      <div
        v-else-if="error"
        class="bg-red-50 dark:bg-red-900/20 rounded-xl p-4 sm:p-8 text-center max-w-md mx-auto"
      >
        <Icon icon="fluent:error-circle-24-regular" class="w-16 h-16 text-red-500 mx-auto mb-4" />
        <h3 class="text-xl font-bold text-red-700 dark:text-red-400 mb-2">เกิดข้อผิดพลาด</h3>
        <p class="text-red-600 dark:text-red-400 mb-4">{{ error }}</p>
        <button
          @click="fetchQuizzes()"
          class="min-h-[44px] sm:min-h-0 px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors"
        >
          ลองใหม่
        </button>
      </div>

      <!-- Content -->
      <template v-else>
        <!-- Header with Create Button (Admin Only) -->
        <div
          v-if="isCourseAdmin"
          class="bg-gradient-to-r from-purple-600 via-indigo-600 to-blue-600 dark:from-purple-800 dark:via-indigo-800 dark:to-blue-800 rounded-2xl p-6 shadow-xl mb-6"
        >
          <div class="flex items-center justify-between">
            <div class="flex items-center gap-4">
              <div
                class="w-14 h-14 rounded-xl bg-white/20 backdrop-blur-sm flex items-center justify-center shadow-lg"
              >
                <Icon icon="healthicons:i-exam-qualification-outline" class="w-7 h-7 text-white" />
              </div>
              <div>
                <h2 class="text-2xl font-bold text-white mb-1">ข้อสอบทั้งหมด</h2>
                <p class="text-white/80 text-sm">{{ quizzes.length }} ชุด</p>
              </div>
            </div>
            <button
              @click="handleCreate"
              class="flex items-center gap-2 px-5 py-3 bg-white text-purple-600 rounded-xl hover:bg-purple-50 transition-all duration-300 shadow-lg hover:shadow-xl transform hover:scale-105 font-bold"
            >
              <Icon icon="fluent:add-circle-24-filled" class="w-5 h-5" />
              <span>เพิ่มข้อสอบ</span>
            </button>
          </div>
        </div>

        <!-- แถบข้อสอบรายวิชา (P1-m) — เฉพาะสมาชิกที่ไม่ใช่ครู -->
        <div
          v-if="showQuizTrackSkeleton"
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
          v-else-if="showQuizTrack"
          class="mb-4"
          title="ข้อสอบรายวิชา"
          :steps="quizTrack"
          :summary="quizTrackSummary"
          empty-text="ยังไม่มีข้อสอบ"
        />

        <!-- Empty State -->
        <div
          v-if="!quizzes.length"
          class="bg-white dark:bg-gray-800 rounded-2xl shadow-lg p-4 sm:p-12 text-center"
        >
          <Icon
            icon="healthicons:i-exam-qualification-outline"
            class="w-24 h-24 text-gray-300 dark:text-gray-600 mx-auto mb-4"
          />
          <h3 class="text-xl font-semibold text-gray-900 dark:text-white mb-2">
            ยังไม่มีข้อสอบในรายวิชานี้
          </h3>
          <p class="text-gray-600 dark:text-gray-400">
            {{ isCourseAdmin ? 'เริ่มสร้างข้อสอบชุดแรกของคุณ' : 'อาจารย์กำลังเตรียมข้อสอบอยู่' }}
          </p>
        </div>

        <!-- Quizzes Feed -->
        <div v-for="(quiz, index) in quizzes" :key="quiz.id">
          <QuizPost
            :quiz="quiz"
            :is-admin="isCourseAdmin"
            :course-id="course?.id"
            :quiz-index="index + 1"
            :learning="learningQuizById.get(Number(quiz.id)) ?? null"
            :eligibility="myLearning?.exam_eligibility ?? null"
            :member-status="memberStatus"
            :learning-loading="learningLoading && !myLearning"
            @edit="handleEdit"
            @delete="handleDelete"
            @start="handleStart"
            @view="handleView"
            @duplicate="handleDuplicate"
          />
        </div>
      </template>
    </template>
    

    <!-- Duplicate Modal -->
    <QuizDuplicateModal
      :show="showDuplicateModal"
      :quiz="quizToDuplicate"
      :current-course-id="course?.id"
      @close="showDuplicateModal = false"
      @duplicated="handleDuplicated"
    />

    <!-- Create Modal -->
    <QuizCreateModal
      :show="showCreateModal"
      :course-id="course?.id"
      @close="showCreateModal = false"
      @created="handleQuizCreated"
    />
  </div>
</template>
