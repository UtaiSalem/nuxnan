<script setup lang="ts">
/**
 * Academy Admin Dashboard - Main Page
 * หน้า Dashboard หลักของ Admin Panel
 */
import { Icon } from '@iconify/vue'
import AcademyAdminRevenueWidget from '~/components/academy/revenue/AcademyAdminRevenueWidget.vue'
import { useAcademyAdminContext } from '~/composables/useAcademyAdminContext'
import { canOpenAdminPath } from '~/utils/academyAdminNav'

definePageMeta({
  layout: 'main',
  ssr: false // Disable SSR to avoid hydration issues with auth
})

const api = useApi()
const { getAvatarUrl } = useAvatar()

// Academy is resolved once by the parent layout (admin.vue) and provided down.
const { academyId, academyName, can, isAdmin } = useAcademyAdminContext()
const canOpen = (path: string) => canOpenAdminPath(path, { isAdmin: isAdmin.value, can })

// State
const stats = ref({
  totalStudents: 0,
  totalTeachers: 0,
  totalCourses: 0,
  totalGroups: 0,
  pendingRequests: 0,
  activeToday: 0,
})
const recentActivities = ref<any[]>([])
const pendingRequests = ref<any[]>([])
const isLoading = ref(true)
const loadError = ref(false)
const summary = ref<{ active_today?: number; donations_pending?: number; attendance_today?: number; grades_pending?: number }>({})

const loadDashboard = async () => {
  if (!academyId.value) return
  isLoading.value = true
  loadError.value = false
  try {
    await Promise.all([
      fetchStats(),
      ...(can('members.manage') ? [fetchPendingRequests()] : []),
      fetchRecentActivities(),
      fetchSummary(),
    ])
  } catch (err: any) {
    console.error('Failed to load dashboard data:', err)
    loadError.value = true
  } finally {
    isLoading.value = false
  }
}

const fetchStats = async () => {
  if (!academyId.value) return

  try {
    // member stats: role_distribution อยู่ระดับบนสุดของ response (ไม่ใช่ by_role ใต้ stats)
    if (can('members.view')) {
      const statsRes: any = await api.get(`/api/academies/${academyId.value}/members/stats`)
      if (statsRes.success) {
        const roles = statsRes.role_distribution || {}
        stats.value.totalStudents = roles.student || 0
        stats.value.totalTeachers = roles.teacher || 0
        stats.value.pendingRequests = statsRes.stats?.pending || 0
      }
    }

    // courses count
    const coursesRes: any = await api.get(`/api/academies/${academyId.value}/courses`)
    if (coursesRes.success) {
      stats.value.totalCourses = coursesRes.courses?.length || 0
    }

    // groups count
    try {
      const groupsRes: any = await api.get(`/api/academies/${academyId.value}/groups`)
      if (groupsRes.success) {
        stats.value.totalGroups = groupsRes.groups?.length || 0
      }
    } catch (e) {
      console.warn('Groups endpoint unavailable')
    }
  } catch (err) {
    console.error('Failed to fetch stats:', err)
  }
}

const fetchPendingRequests = async () => {
  if (!academyId.value) return

  try {
    const response: any = await api.get(`/api/academies/${academyId.value}/pending-requests`)
    if (response.success) {
      pendingRequests.value = (response.pendingRequests || []).slice(0, 5)
    }
  } catch (err) {
    console.error('Failed to fetch pending:', err)
  }
}

const fetchRecentActivities = async () => {
  if (!academyId.value) return

  try {
    const response: any = await api.get(`/api/academies/${academyId.value}/activities`)
    if (response.success) {
      const activities = response.activities
      recentActivities.value = Array.isArray(activities) ? activities.slice(0, 5) : []
    }
  } catch (err) {
    console.error('Failed to fetch activities:', err)
  }
}

const fetchSummary = async () => {
  if (!academyId.value) return

  try {
    const response: any = await api.get(`/api/academies/${academyId.value}/dashboard/summary`)
    if (response.success) {
      summary.value = response.summary || {}
      stats.value.activeToday = summary.value.active_today ?? 0
    }
  } catch (err) {
    console.error('Failed to fetch summary:', err)
  }
}

const formatActivityTime = (ts: string) => {
  if (!ts) return ''
  const d = new Date(ts)
  if (isNaN(d.getTime())) return ts
  return d.toLocaleString('th-TH', { dateStyle: 'medium', timeStyle: 'short' })
}

const statCards = computed(() => [
  {
    label: 'นักเรียน',
    caption: 'สมาชิกที่อนุมัติแล้ว',
    value: stats.value.totalStudents,
    icon: 'fluent:hat-graduation-24-filled',
    tone: 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400',
    to: `/academies/${academyName.value}/admin/students`,
    path: 'students',
  },
  {
    label: 'ครู/อาจารย์',
    caption: 'บุคลากรในระบบ',
    value: stats.value.totalTeachers,
    icon: 'fluent:person-board-24-filled',
    tone: 'bg-blue-500/10 text-blue-600 dark:text-blue-400',
    to: `/academies/${academyName.value}/admin/staff`,
    path: 'staff',
  },
  {
    label: 'รายวิชา',
    caption: 'รายวิชาทั้งหมด',
    value: stats.value.totalCourses,
    icon: 'fluent:book-24-filled',
    tone: 'bg-purple-500/10 text-purple-600 dark:text-purple-400',
    to: `/academies/${academyName.value}/admin/courses`,
    path: 'courses',
  },
  {
    label: 'กลุ่ม/ห้อง',
    caption: 'ห้องเรียนและกลุ่ม',
    value: stats.value.totalGroups,
    icon: 'fluent:people-community-24-filled',
    tone: 'bg-cyan-500/10 text-cyan-600 dark:text-cyan-400',
    to: `/academies/${academyName.value}/admin/classrooms`,
    path: 'classrooms',
  },
  {
    label: 'รอดำเนินการ',
    caption: 'คำขอเข้าร่วมใหม่',
    value: stats.value.pendingRequests,
    icon: 'fluent:person-clock-24-filled',
    tone: 'bg-amber-500/10 text-amber-600 dark:text-amber-400',
    to: `/academies/${academyName.value}/admin/requests`,
    path: 'requests',
  },
  {
    label: 'ใช้งานวันนี้',
    caption: 'สมาชิกที่ใช้งานล่าสุด',
    value: stats.value.activeToday,
    icon: 'fluent:pulse-24-filled',
    tone: 'bg-green-500/10 text-green-600 dark:text-green-400',
    to: `/academies/${academyName.value}/admin/activity-log`,
    path: 'activity-log',
  },
])

const quickActions = computed(() => [
  {
    title: 'จัดการสมาชิก',
    description: 'ดูและจัดการสมาชิกทั้งหมด',
    icon: 'fluent:people-24-filled',
    to: `/academies/${academyName.value}/admin/members`,
    color: 'from-blue-500 to-blue-600',
    show: canOpen('members'),
  },
  {
    title: 'สร้างรายวิชา',
    description: 'สร้างรายวิชาใหม่',
    icon: 'fluent:book-add-24-filled',
    to: `/academies/${academyName.value}/admin/courses/create`,
    color: 'from-green-500 to-green-600',
    show: can('courses.create') && canOpen('courses'),
  },
  {
    title: 'จัดการกลุ่ม',
    description: 'ห้องเรียนและกลุ่มต่างๆ',
    icon: 'fluent:people-community-24-filled',
    to: `/academies/${academyName.value}/admin/classrooms`,
    color: 'from-purple-500 to-purple-600',
    show: canOpen('classrooms'),
  },
  {
    title: 'ฝ่ายงาน/แผนก',
    description: 'จัดการโครงสร้างฝ่ายงาน',
    icon: 'heroicons:building-office',
    to: `/academies/${academyName.value}/admin/departments`,
    color: 'from-cyan-500 to-cyan-600',
    show: canOpen('departments'),
  },
  {
    title: 'ประกาศใหม่',
    description: 'สร้างประกาศถึงสมาชิก',
    icon: 'fluent:megaphone-24-filled',
    to: `/academies/${academyName.value}/admin/announcements`,
    color: 'from-amber-500 to-amber-600',
    show: canOpen('announcements'),
  },
  {
    title: 'ดูรายงาน',
    description: 'รายงานและสถิติ',
    icon: 'fluent:chart-multiple-24-filled',
    to: `/academies/${academyName.value}/admin/reports`,
    color: 'from-cyan-500 to-cyan-600',
    show: canOpen('reports'),
  },
  {
    title: 'จัดการรายได้',
    description: 'จัดการการสนับสนุนและแคมเปญโฆษณา',
    icon: 'fluent:money-hand-24-filled',
    to: `/academies/${academyName.value}/admin/revenue`,
    color: 'from-emerald-500 to-emerald-600',
    show: canOpen('revenue'),
  },
  {
    title: 'ตั้งค่าโรงเรียน',
    description: 'แก้ไขข้อมูลโรงเรียน',
    icon: 'fluent:settings-24-filled',
    to: `/academies/${academyName.value}/admin/settings`,
    color: 'from-slate-600 to-slate-700',
    show: canOpen('settings'),
  },
])

const acceptRequest = async (memberId: number) => {
  try {
    await api.post(`/api/academies/${academyId.value}/members/${memberId}/accept`)
    pendingRequests.value = pendingRequests.value.filter(r => r.id !== memberId)
    await fetchStats()
  } catch (err) {
    console.error('Failed to accept:', err)
  }
}

const rejectRequest = async (memberId: number) => {
  try {
    await api.post(`/api/academies/${academyId.value}/members/${memberId}/reject`)
    pendingRequests.value = pendingRequests.value.filter(r => r.id !== memberId)
    await fetchStats()
  } catch (err) {
    console.error('Failed to reject:', err)
  }
}

onMounted(loadDashboard)
</script>

<template>
  <div>
    <div v-if="isLoading" class="flex items-center justify-center py-20">
      <div class="animate-spin rounded-full h-10 w-10 border-4 border-primary-500 border-t-transparent"></div>
    </div>

    <div v-else-if="loadError" class="flex flex-col items-center justify-center gap-4 py-16 text-center">
      <Icon icon="fluent:error-circle-24-regular" class="h-12 w-12 text-red-500" />
      <p class="text-gray-600 dark:text-gray-300">โหลดข้อมูลแดชบอร์ดไม่สำเร็จ</p>
      <button
        @click="loadDashboard"
        class="inline-flex min-h-[44px] items-center gap-2 rounded-lg bg-primary-500 px-4 py-2 font-medium text-white transition hover:bg-primary-600"
      >
        <Icon icon="fluent:arrow-clockwise-24-regular" class="h-5 w-5" />
        ลองใหม่
      </button>
    </div>

    <div v-else class="space-y-6">
      <!-- HopeUI nav header: wave banner behind, content cards overlap it -->
      <div class="relative isolate">
        <div class="absolute inset-x-0 top-0 -z-10 h-52 overflow-hidden rounded-2xl lg:h-56">
          <img
            src="/images/hopeui/top-header.png"
            alt=""
            class="hero-wave h-full w-full rounded-2xl object-cover"
          />
        </div>
        <div class="flex flex-wrap items-center justify-between gap-4 p-6 lg:p-8">
          <div>
            <h1 class="mb-2 text-2xl font-bold text-white">Dashboard</h1>
            <p class="mb-4 text-white">ภาพรวมการบริหารจัดการโรงเรียน</p>
          </div>
          <div>
            <NuxtLink
              v-if="canOpen('announcements')"
              :to="`/academies/${academyName}/admin/announcements`"
              class="inline-flex min-h-[44px] items-center gap-2 rounded-lg bg-white/20 px-4 py-2 font-medium text-white shadow-md backdrop-blur transition hover:bg-white/30 hover:shadow-xl dark:hover:bg-white/30"
            >
              <Icon icon="fluent:megaphone-24-filled" class="w-5 h-5" />
              สร้างประกาศ
            </NuxtLink>
          </div>
        </div>

        <!-- Stats Cards (HopeUI card style, pulled up over the banner) -->
        <div class="grid grid-cols-2 gap-3 px-1 sm:gap-4 lg:grid-cols-3">
        <div
          v-for="stat in statCards"
          :key="stat.label"
          class="relative flex flex-col overflow-hidden rounded-lg bg-white p-3 shadow-md transition hover:shadow-lg dark:bg-gray-800 sm:p-5"
        >
          <div class="mb-2 flex items-center justify-between gap-2">
            <div :class="['flex-shrink-0 rounded p-2 sm:p-2.5', stat.tone]">
              <Icon :icon="stat.icon" class="h-5 w-5" />
            </div>
            <NuxtLink
              v-if="canOpen(stat.path)"
              :to="stat.to"
              class="inline-flex min-h-[44px] min-w-[44px] items-center justify-center flex-shrink-0 rounded-full bg-primary-500/10 px-2 py-1 text-xs font-semibold leading-none text-primary-600 transition hover:bg-primary-500/20 dark:text-primary-400"
            >
              ดู
            </NuxtLink>
          </div>
          <p class="font-medium text-gray-900 dark:text-white text-sm sm:text-base break-words">{{ stat.label }}</p>
          <h2 class="text-xl font-bold text-gray-900 dark:text-white sm:text-2xl lg:text-3xl">{{ stat.value }}</h2>
          <small class="mt-0.5 text-xs text-gray-500 dark:text-gray-400 break-words">{{ stat.caption }}</small>
        </div>
        </div>
      </div>

      <!-- Action signals: งานค้างจากเมนูอื่น (รอบนี้ บริจาค + เข้าเรียน) -->
      <div
        v-if="summary.donations_pending !== undefined || summary.attendance_today !== undefined || summary.grades_pending !== undefined"
        class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3"
      >
        <NuxtLink
          v-if="summary.donations_pending !== undefined && canOpen('revenue')"
          :to="`/academies/${academyName}/admin/revenue`"
          class="flex items-center gap-4 rounded-lg bg-white p-5 shadow-sm transition hover:shadow-lg dark:bg-gray-800"
        >
          <div class="flex-shrink-0 rounded-xl bg-amber-500/10 p-3 text-amber-600 dark:text-amber-400">
            <Icon icon="fluent:money-hand-24-filled" class="h-6 w-6" />
          </div>
          <div class="min-w-0 flex-1">
            <p class="text-2xl font-bold text-gray-900 dark:text-white">{{ summary.donations_pending }}</p>
            <p class="text-sm text-gray-500 dark:text-gray-400 break-words">รายการบริจาครอตรวจสอบ</p>
          </div>
        </NuxtLink>
        <div
          v-else-if="summary.donations_pending !== undefined"
          class="flex items-center gap-4 rounded-lg bg-white p-5 shadow-sm dark:bg-gray-800"
        >
          <div class="flex-shrink-0 rounded-xl bg-amber-500/10 p-3 text-amber-600 dark:text-amber-400">
            <Icon icon="fluent:money-hand-24-filled" class="h-6 w-6" />
          </div>
          <div class="min-w-0 flex-1">
            <p class="text-2xl font-bold text-gray-900 dark:text-white">{{ summary.donations_pending }}</p>
            <p class="text-sm text-gray-500 dark:text-gray-400 break-words">รายการบริจาครอตรวจสอบ</p>
          </div>
        </div>
        <NuxtLink
          v-if="summary.attendance_today !== undefined && canOpen('school-attendance')"
          :to="`/academies/${academyName}/admin/school-attendance`"
          class="flex items-center gap-4 rounded-lg bg-white p-5 shadow-sm transition hover:shadow-lg dark:bg-gray-800"
        >
          <div class="flex-shrink-0 rounded-xl bg-blue-500/10 p-3 text-blue-600 dark:text-blue-400">
            <Icon icon="fluent:clipboard-task-24-filled" class="h-6 w-6" />
          </div>
          <div class="min-w-0 flex-1">
            <p class="text-2xl font-bold text-gray-900 dark:text-white">{{ summary.attendance_today }}</p>
            <p class="text-sm text-gray-500 dark:text-gray-400 break-words">บันทึกการเข้าเรียนวันนี้</p>
          </div>
        </NuxtLink>
        <div
          v-else-if="summary.attendance_today !== undefined"
          class="flex items-center gap-4 rounded-lg bg-white p-5 shadow-sm dark:bg-gray-800"
        >
          <div class="flex-shrink-0 rounded-xl bg-blue-500/10 p-3 text-blue-600 dark:text-blue-400">
            <Icon icon="fluent:clipboard-task-24-filled" class="h-6 w-6" />
          </div>
          <div class="min-w-0 flex-1">
            <p class="text-2xl font-bold text-gray-900 dark:text-white">{{ summary.attendance_today }}</p>
            <p class="text-sm text-gray-500 dark:text-gray-400 break-words">บันทึกการเข้าเรียนวันนี้</p>
          </div>
        </div>
        <NuxtLink
          v-if="summary.grades_pending !== undefined && canOpen('gradebook')"
          :to="`/academies/${academyName}/admin/gradebook`"
          class="flex items-center gap-4 rounded-lg bg-white p-5 shadow-sm transition hover:shadow-lg dark:bg-gray-800"
        >
          <div class="flex-shrink-0 rounded-xl bg-purple-500/10 p-3 text-purple-600 dark:text-purple-400">
            <Icon icon="fluent:star-24-filled" class="h-6 w-6" />
          </div>
          <div class="min-w-0 flex-1">
            <p class="text-2xl font-bold text-gray-900 dark:text-white">{{ summary.grades_pending }}</p>
            <p class="text-sm text-gray-500 dark:text-gray-400 break-words">คะแนนรอตรวจ</p>
          </div>
        </NuxtLink>
        <div
          v-else-if="summary.grades_pending !== undefined"
          class="flex items-center gap-4 rounded-lg bg-white p-5 shadow-sm dark:bg-gray-800"
        >
          <div class="flex-shrink-0 rounded-xl bg-purple-500/10 p-3 text-purple-600 dark:text-purple-400">
            <Icon icon="fluent:star-24-filled" class="h-6 w-6" />
          </div>
          <div class="min-w-0 flex-1">
            <p class="text-2xl font-bold text-gray-900 dark:text-white">{{ summary.grades_pending }}</p>
            <p class="text-sm text-gray-500 dark:text-gray-400 break-words">คะแนนรอตรวจ</p>
          </div>
        </div>
      </div>

      <!-- Quick Actions (HopeUI widget-card style) -->
      <div>
        <h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">การดำเนินการด่วน</h2>
        <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-3 xl:grid-cols-4">
          <template v-for="action in quickActions" :key="action.title">
            <NuxtLink
              v-if="action.show"
              :to="action.to"
              class="group relative flex flex-col overflow-hidden rounded-lg bg-white p-3 shadow-sm transition-all duration-200 hover:-translate-y-1 hover:shadow-lg dark:bg-gray-800 sm:p-5"
            >
              <div class="mb-3 flex items-start justify-between sm:mb-4">
                <div :class="['flex h-10 w-10 items-center justify-center rounded-xl bg-gradient-to-br shadow-md sm:h-12 sm:w-12', action.color]">
                  <Icon :icon="action.icon" class="h-5 w-5 text-white sm:h-6 sm:w-6" />
                </div>
                <Icon
                  icon="fluent:arrow-right-24-regular"
                  class="w-5 h-5 -translate-x-1 text-primary-500 opacity-0 transition-all duration-200 group-hover:translate-x-0 group-hover:opacity-100"
                />
              </div>
              <h3 class="font-semibold text-gray-900 dark:text-white group-hover:text-primary-600 dark:group-hover:text-primary-400 transition-colors text-sm sm:text-base break-words">
                {{ action.title }}
              </h3>
              <p class="text-xs text-gray-500 dark:text-gray-400 mt-1 sm:text-sm break-words">{{ action.description }}</p>
            </NuxtLink>
          </template>
        </div>
      </div>

      <!-- Revenue Summary -->
      <div v-if="academyId && can('finance.view')" class="space-y-3">
        <div class="flex items-center justify-between">
          <h2 class="text-lg font-semibold text-gray-900 dark:text-white">สรุปรายได้</h2>
          <NuxtLink
            v-if="canOpen('revenue')"
            :to="`/academies/${academyName}/admin/revenue`"
            class="inline-flex min-h-[44px] items-center gap-1 rounded-full bg-primary-500/10 px-3 py-1 text-xs font-semibold leading-none text-primary-600 transition hover:bg-primary-500/20 dark:text-primary-400"
          >
            ดูรายละเอียดรายได้
          </NuxtLink>
        </div>
        <AcademyAdminRevenueWidget :academy-id="academyId" />
      </div>

      <div class="grid grid-cols-1 gap-6 xl:grid-cols-2">
        <!-- Pending Requests -->
        <div v-if="can('members.manage')" class="flex flex-col overflow-hidden rounded-lg bg-white shadow-sm dark:bg-gray-800">
          <div class="flex items-center justify-between p-5 border-b border-gray-100 dark:border-gray-700">
            <h3 class="font-semibold text-gray-900 dark:text-white flex items-center gap-2">
              <Icon icon="fluent:person-add-24-regular" class="w-5 h-5 text-amber-500" />
              คำขอเข้าร่วม
            </h3>
            <NuxtLink
              v-if="canOpen('requests')"
              :to="`/academies/${academyName}/admin/requests`"
              class="inline-flex min-h-[44px] items-center rounded-full bg-primary-500/10 px-2.5 py-1 text-xs font-semibold leading-none text-primary-600 transition hover:bg-primary-500/20 dark:text-primary-400"
            >
              ดูทั้งหมด
            </NuxtLink>
          </div>
          
          <div v-if="pendingRequests.length === 0" class="p-8 text-center">
            <Icon icon="fluent:checkmark-circle-24-regular" class="w-12 h-12 mx-auto text-green-500 mb-3" />
            <p class="text-gray-500 dark:text-gray-400">ไม่มีคำขอรอดำเนินการ</p>
          </div>
          
          <div v-else class="divide-y divide-gray-100 dark:divide-gray-700">
            <div v-for="request in pendingRequests" :key="request.id" class="p-4 flex items-center gap-4">
              <img
                :src="getAvatarUrl(request.user)"
                :alt="request.user?.name"
                class="w-10 h-10 rounded-full object-cover"
              />
              <div class="flex-1 min-w-0">
                <p class="font-medium text-gray-900 dark:text-white truncate">{{ request.user?.name }}</p>
                <p class="text-sm text-gray-500 dark:text-gray-400 truncate">{{ request.user?.username || '-' }}</p>
              </div>
              <div class="flex items-center gap-2">
                <button 
                  @click="acceptRequest(request.id)"
                  class="min-h-[44px] sm:min-h-0 min-w-[44px] sm:min-w-0 inline-flex items-center justify-center p-2 text-green-600 hover:bg-green-50 dark:hover:bg-green-900/30 rounded-lg transition-colors"
                >
                  <Icon icon="fluent:checkmark-24-filled" class="w-5 h-5" />
                </button>
                <button 
                  @click="rejectRequest(request.id)"
                  class="min-h-[44px] sm:min-h-0 min-w-[44px] sm:min-w-0 inline-flex items-center justify-center p-2 text-red-600 hover:bg-red-50 dark:hover:bg-red-900/30 rounded-lg transition-colors"
                >
                  <Icon icon="fluent:dismiss-24-filled" class="w-5 h-5" />
                </button>
              </div>
            </div>
          </div>
        </div>

        <!-- Recent Activities -->
        <div class="flex flex-col overflow-hidden rounded-lg bg-white shadow-sm dark:bg-gray-800" :class="{ 'xl:col-span-2': !can('members.manage') }">
          <div class="flex items-center justify-between p-5 border-b border-gray-100 dark:border-gray-700">
            <h3 class="font-semibold text-gray-900 dark:text-white flex items-center gap-2">
              <Icon icon="fluent:history-24-regular" class="w-5 h-5 text-blue-500" />
              กิจกรรมล่าสุด
            </h3>
            <NuxtLink
              v-if="canOpen('activity-log')"
              :to="`/academies/${academyName}/admin/activity-log`"
              class="inline-flex min-h-[44px] items-center rounded-full bg-primary-500/10 px-2.5 py-1 text-xs font-semibold leading-none text-primary-600 transition hover:bg-primary-500/20 dark:text-primary-400"
            >
              ดูทั้งหมด
            </NuxtLink>
          </div>
          
          <div v-if="recentActivities.length === 0" class="p-8 text-center">
            <Icon icon="fluent:calendar-empty-24-regular" class="w-12 h-12 mx-auto text-gray-400 mb-3" />
            <p class="text-gray-500 dark:text-gray-400">ยังไม่มีกิจกรรม</p>
          </div>
          
          <div v-else class="divide-y divide-gray-100 dark:divide-gray-700">
            <div v-for="activity in recentActivities" :key="activity.id" class="p-4 flex items-start gap-4">
              <div class="p-2 bg-gray-100 dark:bg-gray-700 rounded-lg">
                <Icon icon="fluent:flash-24-regular" class="w-5 h-5 text-gray-600 dark:text-gray-400" />
              </div>
              <div class="flex-1 min-w-0">
                <p class="text-gray-900 dark:text-white">{{ activity.description || activity.title }}</p>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ formatActivityTime(activity.created_at) }}</p>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
/* HopeUI banner slow-zoom (animated-scaleX) */
.hero-wave {
  animation: hero-wave-scale 45s 1s ease-in-out infinite;
}

@keyframes hero-wave-scale {
  0% { transform: scale(1); }
  50% { transform: scale(1.175); }
  100% { transform: scale(1); }
}
</style>
