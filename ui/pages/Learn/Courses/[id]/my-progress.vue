<script setup lang="ts">
import { computed, inject, ref, type Ref } from 'vue'
import { Icon } from '@iconify/vue'
import MyLearningOverview from '@/components/learn/course/progress/MyLearningOverview.vue'

// Inject course data from parent
const course = inject<Ref<any>>('course', ref(null))
const courseMemberOfAuth = inject<Ref<any>>('courseMemberOfAuth', ref(null))
const isCourseAdmin = inject<Ref<boolean>>('isCourseAdmin', ref(false))

const route = useRoute()

const courseId = computed<number | undefined>(() => {
  const id = course.value?.id
  if (id === undefined || id === null) return undefined
  const num = Number(id)
  return Number.isFinite(num) ? num : undefined
})

const targetMemberId = computed<number | null>(() => {
  if (isCourseAdmin.value && route.query.member_id) {
    const num = Number(route.query.member_id)
    return Number.isFinite(num) && num > 0 ? num : null
  }
  return null
})
</script>

<template>
  <div class="space-y-3 sm:space-y-4 px-0 sm:px-4 lg:px-0 pb-6">
    <!-- Header -->
    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-3 sm:p-4">
      <h2 class="text-base sm:text-lg font-bold text-gray-900 dark:text-white flex items-center gap-2">
        <Icon icon="fluent:hat-graduation-24-regular" class="w-5 h-5 flex-shrink-0 text-primary-600 dark:text-primary-400" />
        <span class="min-w-0 flex-1 break-words">ภาพรวมการเรียน</span>
      </h2>
    </div>

    <!-- Learning Overview -->
    <MyLearningOverview
      :course-id="courseId"
      :member-id="targetMemberId"
      :is-course-admin="isCourseAdmin"
      :course-member-of-auth="courseMemberOfAuth"
    />
  </div>
</template>
