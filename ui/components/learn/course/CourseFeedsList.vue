<script setup lang="ts">
/**
 * CourseFeedsList - Complete feed list for course posts
 * Features: Create/View/Edit posts, Comments, Replies, Like/Dislike, Share, Infinite Scroll
 */
import { Icon } from '@iconify/vue'
import { ref, computed, onMounted, onUnmounted, watch, inject, type Ref } from 'vue'
import CourseCreatePostBox from './CourseCreatePostBox.vue'
import CourseFeedPost from './CourseFeedPost.vue'
import CourseEditPostModal from './CourseEditPostModal.vue'

interface Props {
  courseId: string | number
  isCourseAdmin?: boolean
  groupId?: string | number
  initialTab?: string
  isBoardAdmin?: boolean
  canPost?: boolean
}

const props = withDefaults(defineProps<Props>(), {
  isCourseAdmin: false,
  isBoardAdmin: false,
  canPost: true,
  initialTab: 'all'
})

const api = useApi()
const swal = useSweetAlert()

// Get current user
const { user } = useAuth()

// State
const posts = ref<any[]>([])
const loading = ref(true)
const loadingMore = ref(false)
const hasMore = ref(true)
const page = ref(1)
const perPage = ref(10)
const error = ref<string | null>(null)

// Board access (members-only course board)
const canModerate = computed(() => props.isCourseAdmin || props.isBoardAdmin)
const accessDenied = ref(false)
const recheckingAccess = ref(false)
const courseMemberOfAuth = inject<Ref<any>>('courseMemberOfAuth', ref(null))
const requestCourseMember = inject<(() => void) | null>('requestCourseMember', null)
const isEnrolling = inject<Ref<boolean>>('isEnrolling', ref(false))
const refreshCourse = inject<((forceRefresh?: boolean) => Promise<void>) | null>('refreshCourse', null)
const course = inject<Ref<any>>('course', ref(null))
// Has a member row that is not approved (pending request OR deactivated — both stored as 0)
const isPendingMember = computed(() => !!courseMemberOfAuth.value && Number(courseMemberOfAuth.value.course_member_status) !== 1)
const isEnrollmentClosed = computed(() => !!course.value && course.value.is_enrollment_open === false)

// Edit modal state
const showEditModal = ref(false)
const editingPost = ref<any>(null)

// Active tab
const activeTab = ref(props.initialTab)

// Tabs
const tabs = [
  { id: 'all', label: 'ทั้งหมด', icon: 'fluent:feed-24-regular' },
  { id: 'discussions', label: 'พูดคุย', icon: 'fluent:chat-multiple-24-regular' },
  { id: 'questions', label: 'คำถาม', icon: 'fluent:question-circle-24-regular' },
  { id: 'materials', label: 'เอกสาร', icon: 'fluent:document-24-regular' },
  { id: 'announcements', label: 'ประกาศ', icon: 'fluent:megaphone-24-regular' },
]

// Infinite scroll
const loadMoreTrigger = ref<HTMLElement | null>(null)
let observer: IntersectionObserver | null = null

// Fetch posts
const fetchPosts = async (reset = false) => {
  if (reset) {
    page.value = 1
    hasMore.value = true
    error.value = null
  }
  
  loading.value = reset
  loadingMore.value = !reset
  
  try {
    const params: any = { 
      page: page.value, 
      per_page: perPage.value,
      group_id: props.groupId
    }
    
    // Add tab filter if not 'all'
    if (activeTab.value !== 'all') {
      params.type = activeTab.value
    }
    
    const response = await api.get(`/api/courses/${props.courseId}/posts`, { params }) as any
    accessDenied.value = false
    
    // Handle different response formats
    const data = response.data?.data || response.data || response.posts || []
    const pagination = response.pagination || response.meta || {}
    
    if (reset) {
      posts.value = Array.isArray(data) ? data : []
    } else {
      const newPosts = Array.isArray(data) ? data : []
      posts.value = [...posts.value, ...newPosts]
    }
    
    // Update hasMore based on response
    if (pagination.has_more !== undefined) {
      hasMore.value = pagination.has_more
    } else if (pagination.last_page !== undefined) {
      hasMore.value = page.value < pagination.last_page
    } else {
      hasMore.value = Array.isArray(data) && data.length === perPage.value
    }
  } catch (err: any) {
    if (err?.data?.code === 'course_members_only') {
      accessDenied.value = true
      posts.value = []
      hasMore.value = false
      error.value = null
      return
    }
    console.error('Error fetching posts:', err)
    error.value = 'ไม่สามารถโหลดโพสต์ได้'
    if (!reset) {
      // Don't show error for load more failures
      error.value = null
    }
  } finally {
    loading.value = false
    loadingMore.value = false
  }
}

// Load more
const loadMore = async () => {
  if (loadingMore.value || !hasMore.value) return
  page.value++
  await fetchPosts(false)
}

// Refresh
const refreshFeed = async () => {
  await fetchPosts(true)
}

// Handle new post created
const handlePostCreated = (newPost: any) => {
  if (newPost && (activeTab.value === 'all' || newPost.post_type === activeTab.value)) {
    posts.value.unshift(newPost)
  }
}

// Handle post updated
const handlePostUpdated = (updatedPost: any) => {
  const index = posts.value.findIndex(p => p.id === updatedPost.id)
  if (index !== -1) {
    posts.value[index] = { ...posts.value[index], ...updatedPost }
    // Type changed while viewing a filtered tab -> it no longer belongs here
    const merged = posts.value[index]
    if (activeTab.value !== 'all' && merged.post_type && merged.post_type !== activeTab.value) {
      posts.value.splice(index, 1)
    }
  }
  showEditModal.value = false
  editingPost.value = null
}

// Handle post deleted
const handlePostDeleted = (postId: number) => {
  posts.value = posts.value.filter(p => p.id !== postId)
}

// Open edit modal
const openEditModal = (post: any) => {
  if (!post?.id) return
  editingPost.value = { ...post }
  showEditModal.value = true
}

// Re-check board access after the member status may have changed on the server
const recheckAccess = async () => {
  if (recheckingAccess.value) return
  recheckingAccess.value = true
  try {
    await refreshCourse?.(true)
    await fetchPosts(true)
  } finally {
    recheckingAccess.value = false
  }
}

// Reload the board after joining / being approved
watch(() => courseMemberOfAuth.value?.course_member_status, (n, o) => {
  if (n !== o && accessDenied.value && !recheckingAccess.value) fetchPosts(true)
})

// Reload the board if the viewer becomes a course/board admin
watch(() => [props.isBoardAdmin, props.isCourseAdmin], ([board, admin], [oldBoard, oldAdmin]) => {
  if (accessDenied.value && ((board && !oldBoard) || (admin && !oldAdmin))) fetchPosts(true)
})

// Handle tab change
const changeTab = (tabId: string) => {
  if (activeTab.value === tabId) return
  activeTab.value = tabId
  fetchPosts(true)
}

// Setup IntersectionObserver for infinite scroll
const setupObserver = () => {
  observer?.disconnect()
  if (!loadMoreTrigger.value) return

  observer = new IntersectionObserver(
    (entries) => {
      const target = entries[0]
      if (target?.isIntersecting && hasMore.value && !loadingMore.value && !loading.value) {
        loadMore()
      }
    },
    {
      root: null,
      rootMargin: '200px',
      threshold: 0,
    }
  )

  observer.observe(loadMoreTrigger.value)
}

// sentinel มี v-if จึง unmount/mount ใหม่ทุกครั้งที่ loading หรือ hasMore เปลี่ยน
// ต้องผูก observer กับตัว element จริง ไม่ใช่ตั้งครั้งเดียวตอน mount
watch(loadMoreTrigger, (el) => {
  if (el) {
    setupObserver()
  } else {
    observer?.disconnect()
  }
}, { flush: 'post' })

// Init — observer ผูกผ่าน watch(loadMoreTrigger) ด้านบน ไม่ต้องตั้งที่นี่
onMounted(() => {
  fetchPosts(true)
})

onUnmounted(() => {
  if (observer) {
    observer.disconnect()
  }
})
</script>

<template>
  <div class="space-y-4">
    <!-- Members-only board (403 course_members_only) -->
    <div
      v-if="accessDenied"
      class="bg-white dark:bg-vikinger-dark-200 rounded-xl border border-gray-100 dark:border-vikinger-dark-100 shadow-sm p-4 sm:p-8 text-center"
    >
      <div class="w-14 h-14 sm:w-16 sm:h-16 mx-auto mb-4 rounded-full bg-blue-50 dark:bg-blue-900/30 flex items-center justify-center">
        <Icon icon="fluent:lock-closed-24-regular" class="w-7 h-7 sm:w-8 sm:h-8 text-blue-600 dark:text-blue-400" />
      </div>
      <h3 class="text-base sm:text-lg font-semibold text-gray-800 dark:text-gray-100 mb-2 break-words">กระดานนี้เฉพาะสมาชิกรายวิชา</h3>

      <!-- Has a member row that is not approved (pending or deactivated) -->
      <template v-if="isPendingMember">
        <p class="text-sm sm:text-base text-gray-500 dark:text-gray-400 mb-5 break-words">
          คุณยังไม่ได้รับอนุมัติให้เข้ากระดานนี้ หากส่งคำขอแล้ว กรุณารอผู้สอนอนุมัติ หรือติดต่อผู้สอน
        </p>
        <div class="flex flex-col items-center gap-3">
          <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-sm font-medium bg-amber-50 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300">
            ยังไม่ได้รับอนุมัติ
          </span>
          <button
            type="button"
            @click="recheckAccess"
            :disabled="recheckingAccess"
            class="w-full sm:w-auto min-h-[44px] inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-full border border-gray-200 dark:border-vikinger-dark-100 text-sm sm:text-base font-medium text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-vikinger-dark-100 transition-colors disabled:opacity-60 disabled:cursor-not-allowed whitespace-nowrap"
          >
            <Icon icon="fluent:arrow-sync-24-regular" class="w-5 h-5 flex-shrink-0" :class="{ 'animate-spin': recheckingAccess }" />
            ตรวจสอบสถานะอีกครั้ง
          </button>
        </div>
      </template>

      <!-- Not a member, enrollment closed -->
      <template v-else-if="isEnrollmentClosed">
        <p class="text-sm sm:text-base text-gray-500 dark:text-gray-400 mb-5 break-words">
          รายวิชานี้ไม่เปิดรับสมัครในขณะนี้
        </p>
        <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-sm font-medium bg-gray-100 text-gray-600 dark:bg-vikinger-dark-100 dark:text-gray-300">
          ปิดรับสมัครแล้ว
        </span>
      </template>

      <!-- Not a member -->
      <template v-else>
        <p class="text-sm sm:text-base text-gray-500 dark:text-gray-400 mb-5 break-words">
          เข้าร่วมรายวิชาเพื่ออ่านและพูดคุยกับเพื่อนร่วมชั้น
        </p>
        <button
          v-if="requestCourseMember"
          type="button"
          @click="requestCourseMember?.()"
          :disabled="isEnrolling"
          class="w-full sm:w-auto min-h-[44px] inline-flex items-center justify-center gap-2 px-6 py-2.5 rounded-full bg-blue-600 hover:bg-blue-700 text-white font-medium transition-colors disabled:opacity-60 disabled:cursor-not-allowed whitespace-nowrap"
        >
          <Icon v-if="isEnrolling" icon="fluent:spinner-ios-20-regular" class="w-5 h-5 flex-shrink-0 animate-spin" />
          <Icon v-else icon="fluent:person-add-24-regular" class="w-5 h-5 flex-shrink-0" />
          {{ isEnrolling ? 'กำลังส่งคำขอ...' : 'ขอเข้าร่วม' }}
        </button>
      </template>
    </div>

    <template v-else>
    <!-- Create Post Box -->
    <CourseCreatePostBox 
      v-if="canPost || canModerate"
      :course-id="courseId" 
      :group-id="groupId"
      :is-board-admin="canModerate"
      :default-post-type="activeTab === 'all' ? 'discussions' : (activeTab === 'announcements' && !canModerate ? 'discussions' : activeTab)"
      @post-created="handlePostCreated" 
    />
    <!-- Group composer gated: not in this group -->
    <div
      v-else
      class="flex items-start gap-2 p-3 sm:p-4 rounded-xl bg-blue-50 dark:bg-blue-900/20 text-sm text-blue-700 dark:text-blue-300"
    >
      <Icon icon="fluent:info-24-regular" class="w-5 h-5 flex-shrink-0" />
      <span class="min-w-0 flex-1 break-words">เข้าร่วมกลุ่มนี้ก่อนจึงจะโพสต์ได้</span>
    </div>

    <!-- Feed Tabs -->
    <div class="flex items-center gap-2 overflow-x-auto pb-2 scrollbar-hide">
      <button
        v-for="tab in tabs"
        :key="tab.id"
        @click="changeTab(tab.id)"
        class="min-h-[44px] sm:min-h-0 flex items-center gap-2 px-4 py-2 rounded-full text-sm font-medium whitespace-nowrap transition-all duration-300"
        :class="
          activeTab === tab.id
            ? 'bg-gradient-to-r from-blue-600 to-blue-700 text-white shadow-lg'
            : 'bg-white dark:bg-vikinger-dark-200 text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-vikinger-dark-100'
        "
      >
        <Icon :icon="tab.icon" class="w-4 h-4" />
        {{ tab.label }}
      </button>
    </div>
    
    <!-- Error State -->
    <div v-if="error && !loading" class="bg-red-50 dark:bg-red-900/20 rounded-xl p-4 sm:p-6 text-center">
      <Icon icon="fluent:error-circle-24-regular" class="w-12 h-12 mx-auto mb-3 text-red-500" />
      <p class="text-red-600 dark:text-red-400 mb-4">{{ error }}</p>
      <button 
        @click="refreshFeed" 
        class="min-h-[44px] sm:min-h-0 px-6 py-2 bg-blue-600 text-white rounded-full hover:bg-blue-700 transition-colors"
      >
        <Icon icon="fluent:arrow-sync-24-regular" class="w-4 h-4 inline mr-2" />
        ลองใหม่อีกครั้ง
      </button>
    </div>
    
    <!-- Loading State -->
    <div v-else-if="loading" class="space-y-4">
      <div
        v-for="i in 3"
        :key="i"
        class="bg-white dark:bg-vikinger-dark-200 rounded-xl p-4 sm:p-6 animate-pulse"
      >
        <div class="flex items-center gap-4 mb-4">
          <div class="w-10 h-10 bg-gray-200 dark:bg-vikinger-dark-100 rounded-full"></div>
          <div class="flex-1 space-y-2">
            <div class="h-4 bg-gray-200 dark:bg-vikinger-dark-100 rounded w-1/4"></div>
            <div class="h-3 bg-gray-200 dark:bg-vikinger-dark-100 rounded w-1/6"></div>
          </div>
        </div>
        <div class="space-y-2">
          <div class="h-4 bg-gray-200 dark:bg-vikinger-dark-100 rounded w-full"></div>
          <div class="h-4 bg-gray-200 dark:bg-vikinger-dark-100 rounded w-3/4"></div>
        </div>
      </div>
    </div>
    
    <!-- Posts Feed -->
    <template v-else>
      <!-- Refresh Button -->
      <div class="flex justify-center">
        <button 
          @click="refreshFeed" 
          class="min-h-[44px] sm:min-h-0 flex items-center gap-2 px-4 py-2 text-sm text-blue-600 hover:bg-blue-50 dark:hover:bg-blue-900/20 rounded-full transition-colors"
        >
          <Icon icon="fluent:arrow-sync-24-regular" class="w-4 h-4" />
          รีเฟรชฟีด
        </button>
      </div>
      
      <!-- Posts List -->
      <TransitionGroup 
        v-if="posts.length > 0"
        tag="div" 
        name="feed"
        class="space-y-4"
      >
        <CourseFeedPost
          v-for="post in posts"
          :key="post.id"
          :post="post"
          :course-id="courseId"
          :current-user-id="user?.id"
          :is-course-admin="canModerate"
          @edit="openEditModal"
          @delete="handlePostDeleted"
          @post-updated="handlePostUpdated"
        />
      </TransitionGroup>
      
      <!-- Empty State -->
      <div 
        v-else 
        class="bg-white dark:bg-vikinger-dark-200 rounded-xl p-4 sm:p-8 text-center"
      >
        <Icon icon="fluent:chat-24-regular" class="w-16 h-16 mx-auto mb-4 text-gray-300 dark:text-gray-600" />
        <h3 class="text-lg font-semibold text-gray-700 dark:text-gray-300 mb-2">
          ยังไม่มีโพสต์
        </h3>
        <p class="text-gray-500 dark:text-gray-400">
          เป็นคนแรกที่โพสต์ในรายวิชานี้!
        </p>
      </div>
      
      <!-- Infinite Scroll Trigger -->
      <div 
        ref="loadMoreTrigger"
        v-if="hasMore && posts.length > 0"
        class="flex justify-center py-6"
      >
        <div 
          v-if="loadingMore" 
          class="flex items-center gap-2 px-4 sm:px-6 py-3 bg-white dark:bg-vikinger-dark-200 text-blue-600 rounded-full shadow-sm"
        >
          <Icon icon="fluent:spinner-ios-20-regular" class="w-5 h-5 animate-spin" />
          กำลังโหลด...
        </div>
        <div v-else class="h-4 w-full"></div>
      </div>
      
      <!-- End of Feed -->
      <div 
        v-if="!hasMore && posts.length > 0" 
        class="text-center py-6 text-gray-500 dark:text-gray-400"
      >
        <Icon icon="fluent:checkmark-circle-24-regular" class="w-8 h-8 mx-auto mb-2 text-green-500" />
        <p>คุณได้ดูโพสต์ทั้งหมดแล้ว!</p>
      </div>
    </template>
    </template>
    
    <!-- Edit Post Modal -->
    <CourseEditPostModal
      v-if="showEditModal && editingPost"
      :show="showEditModal"
      :post="editingPost"
      :course-id="courseId"
      :is-board-admin="canModerate"
      @close="showEditModal = false; editingPost = null"
      @post-updated="handlePostUpdated"
    />
  </div>
</template>

<style scoped>
/* Hide scrollbar but allow scrolling */
.scrollbar-hide {
  -ms-overflow-style: none;
  scrollbar-width: none;
}

.scrollbar-hide::-webkit-scrollbar {
  display: none;
}

/* Feed animations */
.feed-enter-active {
  transition: all 0.4s ease-out;
}

.feed-leave-active {
  transition: all 0.3s ease-in;
}

.feed-enter-from {
  opacity: 0;
  transform: translateY(20px);
}

.feed-leave-to {
  opacity: 0;
  transform: translateY(-20px);
}
</style>
