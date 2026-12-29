<script setup lang="ts">
import { authLink } from '~/utils/authReturn'
import CourseDonationModal from '~/components/donation/CourseDonationModal.vue'
import RichTextViewer from '~/components/RichTextViewer.vue'
import { usePublicCourses, type PublicCourse, type PublicCourseDetailResponse, type PublicSupportSummary } from '~/composables/usePublicCourses'
import { stripHtml } from '~/utils/textUtils'
const route = useRoute()
const auth = useAuthStore()
const { detail } = usePublicCourses()
const showDonation = ref(false)
const slug = computed(() => String(route.params.slug || ''))
const { data, pending, error, refresh } = await useAsyncData<PublicCourseDetailResponse>(
  () => `public-course-${slug.value}`,
  () => detail(slug.value),
)
const course = computed<PublicCourse | null>(() => data.value?.data ?? null)
const summary = computed<PublicSupportSummary | null>(() => course.value?.support_summary ?? null)
const isNotFound = computed(() => Number(error.value?.statusCode ?? error.value?.status) === 404)
const autoRetryPending = ref(!!error.value && !isNotFound.value)
onMounted(async () => {
  if (!autoRetryPending.value) return
  try {
    await refresh()
  } finally {
    autoRetryPending.value = false
  }
})
const descriptionIsHtml = computed(() => /<[a-z][\s\S]*>/i.test(course.value?.description || ''))
const openDonation = () => { if (!auth.isAuthenticated) return navigateTo(authLink(route.fullPath)); showDonation.value = true }
useHead(() => ({ title: course.value?.name || 'Support a Course', meta: course.value?.cover ? [{ property: 'og:image', content: course.value.cover }] : [] }))
</script>
<template><main class="min-h-screen bg-slate-50 px-0 sm:px-4 py-8 dark:bg-slate-950"><div class="mx-auto max-w-5xl"><div v-if="isNotFound" class="rounded-2xl bg-white p-4 sm:p-12 text-center dark:bg-slate-900"><h1 class="text-2xl font-bold">This course doesn't accept donations</h1><NuxtLink to="/courses" class="mt-6 inline-block text-primary-600">ค้นหารายวิชาอื่น</NuxtLink></div><template v-else-if="course"><nav class="mb-5 text-sm text-slate-500"><NuxtLink to="/courses">Courses</NuxtLink> / {{ course.name }}</nav><section class="overflow-hidden rounded-3xl bg-white shadow-sm dark:bg-slate-900"><img v-if="course.cover" :src="course.cover" :alt="course.name" class="h-64 w-full object-cover md:h-80"><div class="p-6 md:p-10"><p class="text-sm text-primary-600">{{ course.academy?.name }}</p><h1 class="mt-2 text-3xl font-black md:text-4xl">{{ course.name }}</h1><p class="mt-3 text-slate-500">About the teacher: {{ course.teacher_display_name || 'Teacher' }}</p><ClientOnly v-if="course.description && descriptionIsHtml"><RichTextViewer :content="course.description" size="sm" class="mt-8" /><template #fallback><p class="mt-8 whitespace-pre-line leading-7 text-slate-700 dark:text-slate-300">{{ stripHtml(course.description) }}</p></template></ClientOnly><p v-else-if="course.description" class="mt-8 whitespace-pre-line leading-7 text-slate-700 dark:text-slate-300">{{ course.description }}</p><button v-if="course.donation_enabled" class="mt-8 min-h-[44px] rounded-xl bg-amber-500 px-6 py-3 font-bold text-white shadow-lg" @click="openDonation">สนับสนุนรายวิชานี้ / Support this course</button><NuxtLink v-if="!auth.isAuthenticated" :to="{ path: '/advertise/guest', query: { course_id: course.id } }" class="mt-4 sm:mt-8 sm:ml-3 inline-flex min-h-[44px] items-center justify-center rounded-xl bg-vikinger-purple px-6 py-3 font-bold text-white shadow-sm transition hover:bg-vikinger-purple/90">ลงโฆษณาในรายวิชานี้</NuxtLink></div></section><section class="mt-6 grid gap-6 md:grid-cols-2"><div class="rounded-2xl bg-white p-4 sm:p-6 dark:bg-slate-900"><h2 class="text-xl font-bold">Active campaigns</h2><div v-for="item in summary?.campaign_progress || []" :key="item.campaign_id" class="mt-5"><div class="flex justify-between text-sm"><span>{{ item.title }}</span><span>{{ item.spent_budget }} / {{ item.total_budget ?? '∞' }}</span></div><div class="mt-2 h-2 rounded-full bg-slate-200"><div class="h-2 rounded-full bg-primary-600" :style="{ width: `${item.total_budget ? Math.min(100, item.spent_budget / item.total_budget * 100) : 0}%` }" /></div></div></div><div class="rounded-2xl bg-white p-4 sm:p-6 dark:bg-slate-900"><h2 class="text-xl font-bold">Recent supporters</h2><div v-for="(donor, index) in summary?.recent_donors || []" :key="index" class="mt-4 flex items-center gap-3"><div class="flex h-9 w-9 items-center justify-center rounded-full bg-primary-100 text-primary-700">{{ donor.display_name.charAt(0) }}</div><span>{{ donor.display_name }}</span></div><p class="mt-5 text-sm text-slate-500">💎 {{ summary?.total_donated_points || 0 }} points · 👥 {{ summary?.total_donors || 0 }} donors</p></div></section><CourseDonationModal v-if="course.donation_enabled" v-model:visible="showDonation" :course-id="course.id" :course-name="course.name" :course-owner-id="0" :balance="auth.user?.points ?? auth.user?.pp" /></template><div v-else-if="autoRetryPending" class="rounded-2xl bg-white p-4 sm:p-12 text-center text-slate-500 dark:bg-slate-900">กำลังโหลด...</div><div v-else class="rounded-2xl bg-white p-4 sm:p-12 text-center dark:bg-slate-900"><h1 class="text-2xl font-bold">โหลดข้อมูลรายวิชาไม่สำเร็จ</h1><p class="mt-3 text-slate-500">มีผู้ใช้งานจำนวนมากหรือการเชื่อมต่อขัดข้อง กรุณาลองใหม่อีกครั้ง</p><button type="button" :disabled="pending" class="mt-6 min-h-[44px] rounded-xl bg-primary-600 px-6 py-3 font-bold text-white disabled:opacity-60" @click="refresh()">{{ pending ? 'กำลังโหลด...' : 'ลองใหม่' }}</button></div></div></main></template>
