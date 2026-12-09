<script setup lang="ts">
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue'
import { Icon } from '@iconify/vue'
import LessonPost from '~/components/learn/course/lesson/LessonPost.vue'
import LessonStepBar, { type LessonStepState } from '~/components/learn/course/lesson/LessonStepBar.vue'

// Use course store directly instead of inject
const courseStore = useCourseStore()
const course = computed(() => courseStore.currentCourse)
const isCourseAdmin = computed(() => courseStore.isCourseAdmin)

const route = useRoute()
const router = useRouter()
const api = useApi()
const swal = useSweetAlert()

// Get IDs from route
const courseId = computed(() => route.params.id as string)
const lessonId = computed(() => route.params.lessonId as string)

// Check if we're on a child route (e.g., /edit)
const isChildRoute = computed(() => {
  const path = route.path.toLowerCase()
  const lessonPath = `/learn/courses/${courseId.value}/lessons/${lessonId.value}`.toLowerCase()
  return path !== lessonPath && path.startsWith(lessonPath + '/')
})

// Lesson state
const lesson = ref<any>(null)
const allLessons = ref<any[]>([])
const isLoading = ref(true)
const error = ref<string | null>(null)

// User balance (from lesson API response for unlock modal)
const userPP = ref<number>(0)
const userWallet = ref<number>(0)

// Step bar state & sticky offset
const lessonPostRef = ref<InstanceType<typeof LessonPost> | null>(null)
const stepState = ref<LessonStepState | null>(null)
const stepBarWrapRef = ref<HTMLElement | null>(null)
const HEADER_HEIGHT = 64
const stickyTop = ref(HEADER_HEIGHT)
let tabsSlotObserver: ResizeObserver | null = null
let stepBarObserver: ResizeObserver | null = null

const updateStickyOffset = () => {
  if (typeof document === 'undefined') return
  const tabsHeight = document.getElementById('tabs-slot')?.offsetHeight ?? 0
  stickyTop.value = HEADER_HEIGHT + tabsHeight
  const barHeight = stepBarWrapRef.value?.offsetHeight ?? 0
  document.documentElement.style.setProperty(
    '--lesson-sticky-offset',
    `${stickyTop.value + barHeight + 8}px`
  )
}

watch(stepBarWrapRef, (el) => {
  stepBarObserver?.disconnect()
  stepBarObserver = null
  if (el && typeof ResizeObserver !== 'undefined') {
    stepBarObserver = new ResizeObserver(() => {
      updateStickyOffset()
    })
    stepBarObserver.observe(el)
  }
  updateStickyOffset()
})

const lessonStepOrder = computed(() => {
  if (lesson.value?.display_order) return Number(lesson.value.display_order)
  if (currentLessonIndex.value >= 0) return currentLessonIndex.value + 1
  return undefined
})

// Navigation computed properties
const currentLessonIndex = computed(() => {
  if (!lesson.value || allLessons.value.length === 0) return -1
  return allLessons.value.findIndex(l => l.id === lesson.value.id)
})

const prevLesson = computed(() => {
  if (currentLessonIndex.value <= 0) return null
  return allLessons.value[currentLessonIndex.value - 1]
})

const nextLesson = computed(() => {
  if (currentLessonIndex.value < 0 || currentLessonIndex.value >= allLessons.value.length - 1) return null
  return allLessons.value[currentLessonIndex.value + 1]
})

const totalLessons = computed(() => allLessons.value.length)

// Fetch course if not loaded
const ensureCourseLoaded = async () => {
  if (!course.value || course.value.id != courseId.value) {
    try {
      await courseStore.fetchCourse(courseId.value)
    } catch (err) {
      console.error('Failed to fetch course:', err)
    }
  }
}

// Fetch all lessons for navigation
const fetchAllLessons = async () => {
  try {
    const response = await api.get(`/api/courses/${courseId.value}/lessons`) as any
    const lessonPayload = response.lessons || response.data || response
    const normalizedLessons = Array.isArray(lessonPayload)
      ? lessonPayload
      : lessonPayload?.data || []

    allLessons.value = normalizedLessons.sort((a: any, b: any) => {
      const orderA = a.order ?? Number.MAX_SAFE_INTEGER
      const orderB = b.order ?? Number.MAX_SAFE_INTEGER

      if (orderA !== orderB) return orderA - orderB
      return (a.id ?? 0) - (b.id ?? 0)
    })
  } catch (err) {
    console.error('Failed to fetch lessons list:', err)
  }
}

// Fetch lesson data
const fetchLesson = async () => {
  if (!courseId.value || !lessonId.value) return

  isLoading.value = true
  error.value = null

  try {
    const response = await api.get(`/api/courses/${courseId.value}/lessons/${lessonId.value}`) as any

    if (response.success !== false) {
      lesson.value = response.lesson || response.data || response
      // Extract balance for unlock modal
      if (response.authUserPP !== undefined) userPP.value = response.authUserPP
      if (response.authUserWallet !== undefined) userWallet.value = response.authUserWallet
    } else {
      error.value = 'ไม่สามารถโหลดข้อมูลบทเรียนได้'
    }
  } catch (err: any) {
    console.error('Failed to fetch lesson:', err)
    error.value = err.data?.message || 'เกิดข้อผิดพลาดในการโหลดบทเรียน'
  } finally {
    isLoading.value = false
  }
}

// Handler functions
const handleEdit = (lessonData: any) => {
  router.push(`/Learn/Courses/${courseId.value}/lessons/${lessonData.id}/edit`)
}

const handleDelete = async (lessonIdToDelete: number) => {
  const lessonTitle = lesson.value?.title || 'บทเรียนนี้'
  
  const result = await swal.confirm(
    `คุณแน่ใจหรือไม่ที่จะลบ "${lessonTitle}"?\n\nการกระทำนี้จะลบข้อมูลทั้งหมดที่เกี่ยวข้อง รวมถึง:\n• หัวข้อย่อยทั้งหมด\n• แบบฝึกหัดและคำถาม\n• ความคิดเห็น\n• ความคืบหน้าผู้เรียน\n\nการกระทำนี้ไม่สามารถย้อนกลับได้`,
    'ยืนยันการลบบทเรียน'
  )
  
  if (result) {
    try {
      const response = await api.delete(`/api/courses/${courseId.value}/lessons/${lessonIdToDelete}`) as any
      courseStore.invalidateCourse()
      swal.success(response.message || 'ลบบทเรียนสำเร็จ', 'สำเร็จ')
      router.push(`/Learn/Courses/${courseId.value}/lessons`)
    } catch (err: any) {
      console.error('Failed to delete lesson:', err)
      swal.error(err.data?.message || err.message || 'ไม่สามารถลบบทเรียนได้')
    }
  }
}

const handleLike = async (id: number) => {
  try {
    await api.post(`/api/courses/${courseId.value}/lessons/${id}/like`)
  } catch (err) {
    console.error('Failed to like lesson:', err)
  }
}

const handleDislike = async (id: number) => {
  try {
    await api.post(`/api/courses/${courseId.value}/lessons/${id}/dislike`)
  } catch (err) {
    console.error('Failed to dislike lesson:', err)
  }
}

const handleBookmark = async (id: number) => {
  try {
    const response = await api.post(`/api/courses/${courseId.value}/lessons/${id}/bookmark`) as any
    if (response.bookmarked) {
      swal.toast('บันทึกบทเรียนแล้ว', 'success')
    } else {
      swal.toast('ยกเลิกการบันทึกแล้ว', 'info')
    }
  } catch (err) {
    console.error('Failed to bookmark lesson:', err)
  }
}

const handleShare = (lessonData: any) => {
  // Copy lesson URL to clipboard
  const url = `${window.location.origin}/courses/${courseId.value}/lessons/${lessonData.id}`
  navigator.clipboard.writeText(url)
  swal.toast('คัดลอกลิงก์แล้ว', 'success')
}

// Handle topic created - add to lesson topics immediately
const handleTopicCreated = (newTopic: any) => {
  if (lesson.value && lesson.value.topics) {
    lesson.value.topics.push(newTopic)
  } else if (lesson.value) {
    lesson.value.topics = [newTopic]
  }
}

// Handle topic updated - update in lesson topics immediately
const handleTopicUpdated = (updatedTopic: any) => {
  if (lesson.value && lesson.value.topics) {
    const index = lesson.value.topics.findIndex((t: any) => t.id === updatedTopic.id)
    if (index !== -1) {
      lesson.value.topics[index] = updatedTopic
    }
  }
}

// Handle topic deleted - remove from lesson topics immediately
const handleTopicDeleted = (topicId: number) => {
  if (lesson.value && lesson.value.topics) {
    lesson.value.topics = lesson.value.topics.filter((t: any) => t.id !== topicId)
  }
}

// Handle topics reordered - apply new order immediately (ไม่ต้อง refetch / ไม่แฟลช skeleton)
const handleTopicsReordered = (topics: any[]) => {
  if (lesson.value) {
    lesson.value.topics = topics
  }
}

// Load data on mount
onMounted(async () => {
  if (typeof document !== 'undefined') {
    updateStickyOffset()
    const tabsEl = document.getElementById('tabs-slot')
    if (tabsEl && typeof ResizeObserver !== 'undefined') {
      tabsSlotObserver = new ResizeObserver(() => {
        updateStickyOffset()
      })
      tabsSlotObserver.observe(tabsEl)
    }
  }
  await ensureCourseLoaded()
  await Promise.all([
    fetchLesson(),
    fetchAllLessons()
  ])
})

onBeforeUnmount(() => {
  tabsSlotObserver?.disconnect()
  tabsSlotObserver = null
  stepBarObserver?.disconnect()
  stepBarObserver = null
  if (typeof document !== 'undefined') {
    document.documentElement.style.removeProperty('--lesson-sticky-offset')
  }
})

// Reload lesson when route changes (navigation)
watch(lessonId, async () => {
  stepState.value = null
  await fetchLesson()
})

// Reload lesson when returning from edit page (updated query param)
watch(() => route.query.updated, async (newVal) => {
  if (newVal) {
    await fetchLesson()
    await fetchAllLessons()
    // Clean up the query param without triggering navigation
    router.replace({ path: route.path, query: {} })
  }
})

// Set page title
watch(lesson, (newLesson) => {
  if (newLesson?.title) {
    useHead({
      title: `${newLesson.title} - ${course.value?.name || 'บทเรียน'}`,
    })
  }
})
</script>

<template>
  <div>
    <!-- Child Route Content (edit) -->
    <NuxtPage v-if="isChildRoute" />

    <!-- Main Lesson View (only show when not on child route) -->
    <template v-else>
      <!-- Loading State -->
      <div v-if="isLoading" class="flex justify-center items-center min-h-[50vh]">
        <div class="text-center">
          <div class="animate-spin rounded-full h-12 w-12 border-b-2 border-blue-600 mx-auto mb-4"></div>
          <p class="text-gray-500 dark:text-gray-400">กำลังโหลดบทเรียน...</p>
        </div>
      </div>

      <!-- Error State -->
      <div v-else-if="error" class="flex justify-center items-center min-h-[50vh]">
        <div class="bg-red-50 dark:bg-red-900/20 rounded-xl p-4 sm:p-8 text-center max-w-md">
          <Icon icon="fluent:error-circle-24-regular" class="w-16 h-16 text-red-500 mx-auto mb-4" />
          <h3 class="text-xl font-bold text-red-700 dark:text-red-400 mb-2">เกิดข้อผิดพลาด</h3>
          <p class="text-red-600 dark:text-red-400 mb-4">{{ error }}</p>
          <button
            @click="fetchLesson"
            class="min-h-[44px] sm:min-h-0 px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors"
          >
            ลองใหม่
          </button>
        </div>
      </div>

      <!-- Lesson Content using LessonPost -->
      <div v-else-if="lesson" class="max-w-4xl mx-auto px-4">
        <div
          v-if="!isCourseAdmin && stepState && !stepState.isCreator"
          ref="stepBarWrapRef"
          class="sticky z-20 mb-3 empty:hidden"
          :style="{ top: stickyTop + 'px' }"
        >
          <LessonStepBar
            :state="stepState"
            :lesson-order="lessonStepOrder"
            @select="(id) => lessonPostRef?.openStep(id)"
          />
        </div>

        <LessonPost
          ref="lessonPostRef"
          :lesson="lesson" 
          :isAdmin="isCourseAdmin"
          :user-p-p="userPP"
          :user-wallet="userWallet"
          :prev-lesson="prevLesson"
          :next-lesson="nextLesson"
          :current-index="currentLessonIndex"
          :total-lessons="totalLessons"
          @edit="handleEdit"
          @delete="handleDelete"
          @like="handleLike"
          @dislike="handleDislike"
          @bookmark="handleBookmark"
          @share="handleShare"
          @refresh="fetchLesson"
          @topic-created="handleTopicCreated"
          @topic-updated="handleTopicUpdated"
          @topic-deleted="handleTopicDeleted"
          @topics-reordered="handleTopicsReordered"
          @step-state="(s) => stepState = s"
        />
      </div>
    </template>
  </div>
</template>
