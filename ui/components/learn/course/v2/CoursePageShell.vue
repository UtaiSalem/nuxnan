<script setup lang="ts">
import { Icon } from '@iconify/vue'
import CourseHero from '~/components/learn/course/v2/CourseHero.vue'
import CourseHeroStats from '~/components/learn/course/v2/CourseHeroStats.vue'
import CourseTabBar from '~/components/learn/course/v2/CourseTabBar.vue'
import CourseSidebar from '~/components/learn/course/v2/CourseSidebar.vue'
import CourseLessonsMenu from '~/components/learn/course/v2/CourseLessonsMenu.vue'
import CourseInstructorWidget from '~/components/learn/course/CourseInstructorWidget.vue'
import CourseProgressWidget from '~/components/learn/course/CourseProgressWidget.vue'
import CourseLessonProgressWidget from '~/components/learn/course/CourseLessonProgressWidget.vue'
import CourseAssignmentProgressWidget from '~/components/learn/course/CourseAssignmentProgressWidget.vue'
import CourseQuizProgressWidget from '~/components/learn/course/CourseQuizProgressWidget.vue'
import CourseInfoWidget from '~/components/learn/course/CourseInfoWidget.vue'

// Widgets
import RecentlyViewedCoursesWidget from '~/components/widgets/RecentlyViewedCoursesWidget.vue'
import FavoriteCoursesWidget from '~/components/widgets/FavoriteCoursesWidget.vue'
import MemberedCoursesWidget from '~/components/widgets/MemberedCoursesWidget.vue'
import MyCoursesWidget from '~/components/widgets/MyCoursesWidget.vue'
import CampaignWidget from '~/components/campaign/CampaignWidget.vue'
import CourseSupportCtaWidget from '~/components/learn/course/v2/CourseSupportCtaWidget.vue'

// Feed-specific sidebars
import CourseFeedLeftSidebar from '~/components/learn/course/v2/CourseFeedLeftSidebar.vue'
import CourseFeedRightSidebar from '~/components/learn/course/v2/CourseFeedRightSidebar.vue'
import { useMyLearning, type MyLearningAssignment } from '~/composables/useMyLearning'

const props = defineProps<{
  course: any
  academy: any
  isCourseAdmin: boolean
  courseMemberOfAuth: any
  courseGroups: any[]
  isCheckingMembership?: boolean
  isEnrolling?: boolean
  isTogglingFavorite?: boolean
  isWishlisted?: boolean
}>()

const emit = defineEmits<{
  (e: 'refresh'): void
  (e: 'edit-name'): void
  (e: 'request-member'): void
  (e: 'purchase-course'): void
  (e: 'toggle-favorite'): void
  (e: 'update:selected-group-id', id: number | null): void
  (e: 'support-course'): void
}>()

const route = useRoute()
const courseId = computed(() => route.params.id as string)

// Kept for CourseLessonsMenu (progressByLessonId)
const { lessons } = useCourseLearningProgress(courseId.value, props.courseMemberOfAuth?.id, props.isCourseAdmin)

const progressByLessonId = computed(() => {
  if (!lessons.value) return {}
  return Object.fromEntries(lessons.value.map(lp => [lp.id, lp]))
})

// เปิดเฉพาะเมื่อ course ที่โหลดอยู่ตรงกับ route แล้ว (ตอนเปลี่ยนรายวิชา parent ยังถือ course/สิทธิ์ของรายวิชาเก่าระหว่างโหลด)
const learningCourseId = computed(() => {
  const id = Number(courseId.value)
  if (!props.course || Number(props.course.id) !== id) return undefined
  return props.courseMemberOfAuth && !props.isCourseAdmin ? id : undefined
})
const { data: myLearning, loading: myLearningLoading, errorCode: myLearningError } =
  useMyLearning(learningCourseId, ref(null))
const widgetsLoading = computed(() => myLearningLoading.value && !myLearning.value)
const widgetError = computed(() => (myLearningError.value ? 'โหลดข้อมูลไม่สำเร็จ' : null))

const allAssignments = computed<Array<{ assignment: MyLearningAssignment; lessonTitle: string | null }>>(() => {
  const d = myLearning.value
  if (!d) return []
  const items: Array<{ assignment: MyLearningAssignment; lessonTitle: string | null }> =
    d.assignments.map(assignment => ({ assignment, lessonTitle: null }))
  for (const lesson of d.lessons) {
    for (const assignment of lesson.assignments) {
      items.push({ assignment, lessonTitle: `บทที่ ${lesson.order}` })
    }
  }
  return items
})

const TABLE_ROUTES = [
  'learn-Courses-id-attendances',
  'learn-Courses-id-progress',
  'learn-Courses-id-members',
  'learn-Courses-id-external-scores',
  'learn-Courses-id-gradebook',
  'learn-Courses-id-gradebook-eligibility',
  'learn-Courses-id-gradebook-completion',
  'learn-Courses-id-gradebook-appeals',
  'learn-Courses-id-gradebook-remediation',
  'learn-Courses-id-gradebook-certificates'
]

const isTableLayout = computed(() => {
  const name = route.name?.toString() || ''
  return TABLE_ROUTES.some(r => name.toLowerCase() === r.toLowerCase())
})

const isTeacherProgressRoute = computed(() => {
  const name = route.name?.toString() || ''
  return props.isCourseAdmin && name.toLowerCase() === 'learn-courses-id-progress'
})

const isAttendancesRoute = computed(() => {
  const name = route.name?.toString() || ''
  return name.toLowerCase() === 'learn-courses-id-attendances'
})

// Determine if we are on the main course info page
const isCourseInfoRoute = computed(() => {
  const path = route.path
  const basePath = `/Learn/Courses/${courseId.value}`
  return path === basePath || path === `${basePath}/`
})

const isActiveStudent = computed(() => {
  const member = props.courseMemberOfAuth
  if (props.isCourseAdmin || !member) return false
  const awaitingPayment = member.status === 0 && Number(props.course?.tuition_fees ?? 0) > 0
  return member.course_member_status === 1 && !awaitingPayment
})

const isCourseBoardRoute = computed(() => {
  const path = route.path
  const basePath = `/Learn/Courses/${courseId.value}`
  return path === `${basePath}/feeds` || path === `${basePath}/feeds/`
})

const isCourseLessonsIndexRoute = computed(() => {
  const path = route.path
  const basePath = `/Learn/Courses/${courseId.value}/lessons`
  return path === basePath || path === `${basePath}/`
})

const shouldShowCourseInfoWidget = computed(() => isCourseInfoRoute.value || isCourseBoardRoute.value)

usePageLayoutWidgets({
  left: computed(() => !isTeacherProgressRoute.value && !isAttendancesRoute.value),
  right: computed(() => !isTableLayout.value),
  tableLayout: isTableLayout,
})

</script>

<template>
  <div class="course-page-shell">
    <Teleport to="#hero-slot">
      <CourseHero 
        :course="course" 
        :is-admin="isCourseAdmin" 
        :academy="academy"
        :course-member-of-auth="courseMemberOfAuth"
        :is-checking-membership="isCheckingMembership"
        :hide-cover="!isCourseInfoRoute"
        :compact="isActiveStudent && !isCourseInfoRoute"
        @edit-name="$emit('edit-name')"
        @refresh="$emit('refresh')"
        @request-member="$emit('request-member')"
        @purchase-course="$emit('purchase-course')"
        @support-course="$emit('support-course')"
      >
        <template #stats>
          <CourseHeroStats 
            :lessons-count="course?.course_lessons_count ?? course?.lessons_count ?? 0"
            :enrolled-students="course?.enrolled_students ?? 0"
            :rating="course?.rating"
            :groups-count="course?.groups ?? 0"
          />
        </template>
      </CourseHero>
    </Teleport>

    <Teleport to="#tabs-slot">
      <CourseTabBar
        :course-id="courseId"
        :course-name="props.course?.name || ''"
        :is-course-admin="isCourseAdmin"
        :course-member-of-auth="courseMemberOfAuth"
      />
    </Teleport>

    <Teleport to="#left-widgets-slot">
      <!-- Feed-specific left sidebar -->
      <CourseFeedLeftSidebar
        v-if="isCourseBoardRoute && course"
        :course="course"
        :is-course-admin="isCourseAdmin"
      />

      <!-- Default left widgets (non-feed pages) -->
      <template v-if="!isCourseBoardRoute && !isAttendancesRoute">
        <!-- On the lessons index page, left side is reserved for lesson-related widgets only -->
        <CourseInstructorWidget v-if="course && !isCourseLessonsIndexRoute" :course="course" :owner="course.user" />

        <CourseInfoWidget
          v-if="course && isTableLayout && shouldShowCourseInfoWidget"
          :course="course"
          :course-member-of-auth="courseMemberOfAuth"
          :is-course-admin="isCourseAdmin"
          :course-groups="courseGroups"
          :is-checking-membership="isCheckingMembership"
          :is-enrolling="isEnrolling"
          :is-toggling-favorite="isTogglingFavorite"
          :is-wishlisted="isWishlisted"
          @enroll="$emit('request-member')"
          @toggle-favorite="$emit('toggle-favorite')"
          @purchase="$emit('purchase-course')"
          @update:selected-group-id="$emit('update:selected-group-id', $event)"
        />

        <template v-if="!isTableLayout">
          <template v-if="!isCourseLessonsIndexRoute">
            <RecentlyViewedCoursesWidget />
            <FavoriteCoursesWidget />
          </template>

          <div
            v-if="courseMemberOfAuth && !isCourseAdmin && isCourseLessonsIndexRoute"
            class="lg:sticky lg:top-40 space-y-4"
          >
            <CourseProgressWidget
              :data="myLearning"
              :course-id="courseId"
              :is-loading="widgetsLoading"
              :error="widgetError"
            />

            <CourseLessonProgressWidget
              :lessons="myLearning?.lessons ?? []"
              :is-loading="widgetsLoading"
              :error="widgetError"
            />

            <CourseLessonsMenu
              v-if="course"
              :course-id="courseId"
              :is-admin="isCourseAdmin"
              :progress-map="!isCourseAdmin ? progressByLessonId : undefined"
            />
          </div>

          <div
            v-if="isCourseAdmin && isCourseLessonsIndexRoute && course"
            class="lg:sticky lg:top-40 space-y-4"
          >
            <CourseLessonsMenu
              :course-id="courseId"
              :is-admin="true"
            />
          </div>
        </template>
      </template>
    </Teleport>

    <Teleport to="#right-widgets-slot">
      <CourseSupportCtaWidget />
      <!-- Feed-specific right sidebar -->
      <CourseFeedRightSidebar
        v-if="isCourseBoardRoute && course"
        :course="course"
      />

      <!-- Default right widgets (non-feed pages) -->
      <template v-if="!isCourseBoardRoute">
        <CampaignWidget v-if="course" scope="course" :academy-id="course.academy_id" :course-id="course.id" placement="course-sidebar" hide-when-empty />
        <!-- Course-related widgets moved here on the lessons index page -->
        <CourseInstructorWidget v-if="course && isCourseLessonsIndexRoute" :course="course" :owner="course.user" :show-lessons-menu="false" />

        <CourseInfoWidget
          v-if="course && !isTableLayout && shouldShowCourseInfoWidget"
          :course="course"
          :course-member-of-auth="courseMemberOfAuth"
          :is-course-admin="isCourseAdmin"
          :course-groups="courseGroups"
          :is-checking-membership="isCheckingMembership"
          :is-enrolling="isEnrolling"
          :is-toggling-favorite="isTogglingFavorite"
          :is-wishlisted="isWishlisted"
          @enroll="$emit('request-member')"
          @toggle-favorite="$emit('toggle-favorite')"
          @purchase="$emit('purchase-course')"
          @update:selected-group-id="$emit('update:selected-group-id', $event)"
        />

        <template v-if="courseMemberOfAuth && !isCourseInfoRoute && !isCourseAdmin">
          <CourseProgressWidget
            v-if="!isCourseLessonsIndexRoute"
            :data="myLearning"
            :course-id="courseId"
            :is-loading="widgetsLoading"
            :error="widgetError"
          />

          <CourseLessonProgressWidget
            v-if="!isCourseLessonsIndexRoute"
            :lessons="myLearning?.lessons ?? []"
            :is-loading="widgetsLoading"
            :error="widgetError"
          />

          <CourseAssignmentProgressWidget
            v-if="widgetsLoading || !!myLearningError || allAssignments.length > 0"
            :items="allAssignments"
            :can-answer="myLearning?.can_answer !== false"
            :is-loading="widgetsLoading"
            :error="widgetError"
          />

          <CourseQuizProgressWidget
            v-if="widgetsLoading || !!myLearningError || (myLearning?.quizzes.length ?? 0) > 0"
            :quizzes="myLearning?.quizzes ?? []"
            :is-loading="widgetsLoading"
            :error="widgetError"
          />
        </template>

        <CourseSidebar
          v-if="!isTableLayout"
          :course="course"
          :is-admin="isCourseAdmin"
          :course-member-of-auth="courseMemberOfAuth"
          :show-lessons-menu="!isCourseLessonsIndexRoute"
        />

        <template v-if="isCourseLessonsIndexRoute">
          <RecentlyViewedCoursesWidget />
          <FavoriteCoursesWidget />
        </template>

        <MemberedCoursesWidget />
        <MyCoursesWidget />
      </template>
    </Teleport>

    <!-- Main Content Area -->
    <slot />
  </div>
</template>


