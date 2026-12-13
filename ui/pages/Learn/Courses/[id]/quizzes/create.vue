<script setup lang="ts">
import { Icon } from '@iconify/vue'
// import { VueDatePicker } from '@vuepic/vue-datepicker'
// import '@vuepic/vue-datepicker/dist/main.css'
import Swal from 'sweetalert2'

const route = useRoute()
const courseId = route.params.id
const api = useApi()
const router = useRouter()

definePageMeta({
  middleware: ['auth', async (to) => {
      const courseStore = useCourseStore()
      if (!courseStore.currentCourse || courseStore.currentCourse.id != to.params.id) {
          try {
             await courseStore.fetchCourse(to.params.id as string)
          } catch (e) {
             console.error('Middleware fetch course error', e)
             return abortNavigation('Course not found')
          }
      }
      
      if (!courseStore.isCourseAdmin) {
          return navigateTo(`/courses/${to.params.id}`)
      }
  }]
})

const isLoading = ref(false)
const errors = ref<string[]>([])

// Form Data
const form = reactive({
  title: '',
  description: '',
  start_date: null as Date | null,
  end_date: null as Date | null,
  time_limit: 60,
  passing_score: 50,
  late_pp_fine: 0,
  is_active: true,
  shuffle_questions: false
})

// Quiz Search/Suggestions
const quizSuggestions = ref<any[]>([])
const isSearchingQuizzes = ref(false)
const isTitleFocused = ref(false)
const isDuplicating = ref(false)

// Computed: show suggestions when focused and has results
const showSuggestions = computed(() => isTitleFocused.value && quizSuggestions.value.length > 0)

// Search quizzes when title changes
let searchTimeout: ReturnType<typeof setTimeout> | null = null
watch(() => form.title, (newTitle) => {
  if (searchTimeout) clearTimeout(searchTimeout)
  if (newTitle && newTitle.length >= 2) {
    searchTimeout = setTimeout(searchQuizzes, 300)
  } else {
    quizSuggestions.value = []
  }
})

const searchQuizzes = async () => {
  if (!form.title || form.title.length < 2) return

  isSearchingQuizzes.value = true
  try {
    const res = await api.get(`/api/quizzes/search?q=${encodeURIComponent(form.title)}`) as any
    // Handle different response formats
    if (Array.isArray(res)) {
      quizSuggestions.value = res
    } else if (res.quizzes) {
      quizSuggestions.value = res.quizzes
    } else if (res.data) {
      quizSuggestions.value = Array.isArray(res.data) ? res.data : []
    } else {
      quizSuggestions.value = []
    }
  } catch (err) {
    console.error('Error searching quizzes:', err)
    quizSuggestions.value = []
  } finally {
    isSearchingQuizzes.value = false
  }
}

const onTitleFocus = () => {
  isTitleFocused.value = true
  // If title already has enough chars, search immediately
  if (form.title && form.title.length >= 2 && quizSuggestions.value.length === 0) {
    searchQuizzes()
  }
}

const onTitleBlur = () => {
  // Delay to allow click on suggestion
  setTimeout(() => {
    isTitleFocused.value = false
  }, 300)
}

// Apply quiz values to form (without copying)
const applyQuizValues = (quiz: any) => {
  form.title = quiz.title || ''
  form.description = quiz.description || ''
  form.time_limit = quiz.time_limit || 60
  form.passing_score = quiz.passing_score || 50
  form.late_pp_fine = 0
  form.shuffle_questions = Boolean(quiz.shuffle_questions)
  form.is_active = Boolean(quiz.is_active)
  
  isTitleFocused.value = false
  
  Swal.fire({
    icon: 'info',
    title: 'นำค่ามาใช้แล้ว',
    text: 'ข้อมูลถูกนำมาใส่ในฟอร์มแล้ว กรุณาแก้ไขและบันทึก',
    timer: 2000,
    showConfirmButton: false
  })
}

// Remove quiz from suggestions
const removeFromSuggestions = (index: number) => {
  quizSuggestions.value = quizSuggestions.value.filter((_, i) => i !== index)
}

const duplicateQuiz = async (quiz: any) => {
  const result = await Swal.fire({
    title: 'คัดลอกข้อสอบ',
    html: `
      <p class="mb-4">คุณต้องการคัดลอก "${quiz.title}" มาใช้ในคอร์สนี้หรือไม่?</p>
      <input id="swal-new-title" class="swal2-input" placeholder="ชื่อข้อสอบใหม่" value="${quiz.title} (สำเนา)">
    `,
    icon: 'question',
    showCancelButton: true,
    confirmButtonText: 'คัดลอก',
    cancelButtonText: 'ยกเลิก',
    confirmButtonColor: '#8b5cf6',
    preConfirm: () => {
      const input = document.getElementById('swal-new-title') as HTMLInputElement
      if (!input.value.trim()) {
        Swal.showValidationMessage('กรุณาระบุชื่อข้อสอบ')
        return false
      }
      return input.value.trim()
    }
  })

  if (result.isConfirmed && result.value) {
    isDuplicating.value = true
    try {
      const res = await api.post(`/api/quizzes/${quiz.id}/duplicate`, {
        course_id: Number(courseId),
        title: result.value
      })

      if (res.success || res.quiz) {
        await Swal.fire({
          icon: 'success',
          title: 'คัดลอกสำเร็จ!',
          text: 'ข้อสอบถูกคัดลอกมายังคอร์สนี้แล้ว',
          timer: 2000,
          showConfirmButton: false
        })
        navigateTo(`/courses/${courseId}/quizzes/${res.quiz.id}/edit`)
      }
    } catch (err: any) {
      console.error('Error duplicating quiz:', err)
      Swal.fire({
        icon: 'error',
        title: 'เกิดข้อผิดพลาด',
        text: err?.data?.message || 'ไม่สามารถคัดลอกข้อสอบได้'
      })
    } finally {
      isDuplicating.value = false
    }
  }
  showSuggestions.value = false
}

const normalizedLateFee = computed(() => {
  const value = Number(form.late_pp_fine)
  return Number.isNaN(value) ? 0 : value
})
const isLateFeeValid = computed(() => {
  const value = normalizedLateFee.value
  return Number.isInteger(value) && value >= 0 && value <= 10000
})

// Validation
const isFormValid = computed(() => {
  return form.title.trim() !== '' && 
         form.time_limit > 0 && 
         form.passing_score >= 0 && 
         form.passing_score <= 100 &&
         isLateFeeValid.value &&
         (!form.start_date || !form.end_date || new Date(form.end_date) > new Date(form.start_date))
})

// Submit Handler
const handleSubmit = async () => {
  form.late_pp_fine = normalizedLateFee.value
  if (!isFormValid.value || isLoading.value) return
  
  isLoading.value = true
  errors.value = []

  try {
    const payload = {
        title: form.title,
        description: form.description,
        time_limit: form.time_limit,
        passing_score: form.passing_score,
        late_pp_fine: normalizedLateFee.value,
        is_active: form.is_active,
        shuffle_questions: form.shuffle_questions,
        start_date: form.start_date ? form.start_date.toISOString() : null,
        end_date: form.end_date ? form.end_date.toISOString() : null,
    }

    const res = await api.post(`/api/courses/${courseId}/quizzes`, payload)
    
    if (res.success) {
      Swal.fire({
        icon: 'success',
        title: form.is_active ? 'สร้างข้อสอบสำเร็จ — เผยแพร่แล้ว' : 'สร้างข้อสอบสำเร็จ — ฉบับร่าง',
        timer: 1500,
        showConfirmButton: false
      })
      // Redirect to edit page or list
      navigateTo(`/courses/${courseId}/quizzes`)
    }
  } catch (err: any) {
    console.error(err)
    if (err.data?.errors) {
      errors.value = Object.values(err.data.errors).flat() as string[]
    } else {
      errors.value = ['เกิดข้อผิดพลาดในการสร้างข้อสอบ']
    }
    Swal.fire({
      icon: 'error',
      title: 'เกิดข้อผิดพลาด',
      text: errors.value[0]
    })
  } finally {
    isLoading.value = false
  }
}
</script>

<template>
  <div class="max-w-4xl mx-auto px-0 sm:px-3 sm:px-4 lg:px-6 pb-32 sm:pb-12 space-y-4 sm:space-y-6">
    <!-- Header -->
    <div class="flex items-center gap-4 mb-6">
      <button 
        @click="$router.back()"
        class="min-h-[44px] sm:min-h-0 min-w-[44px] sm:min-w-0 inline-flex items-center justify-center p-2 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-800 text-gray-500 transition-colors"
      >
        <Icon icon="fluent:arrow-left-24-regular" class="w-6 h-6" />
      </button>
      <div>
        <h1 class="text-2xl font-bold text-gray-900 dark:text-white">สร้างข้อสอบใหม่</h1>
        <p class="text-sm text-gray-500">กรอกข้อมูลเพื่อสร้างข้อสอบสำหรับรายวิชานี้</p>
      </div>
    </div>

    <!-- Form -->
    <div class="bg-white dark:bg-gray-800 rounded-xl shadow-sm border border-gray-200 dark:border-gray-700 overflow-hidden">
      <div class="p-4 sm:p-6 space-y-6">
        
        <!-- Basic Info -->
        <div class="grid gap-6">
          <div class="relative">
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
              ชื่อข้อสอบ <span class="text-red-500">*</span>
            </label>
            <div class="relative">
              <input 
                v-model="form.title"
                type="text"
                class="w-full px-4 py-2 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-purple-500 focus:border-transparent transition-shadow"
                placeholder="เช่น ข้อสอบบทที่ 1"
                @focus="onTitleFocus"
                @blur="onTitleBlur"
              />
              <Icon 
                v-if="isSearchingQuizzes"
                icon="svg-spinners:ring-resize"
                class="absolute right-3 top-1/2 -translate-y-1/2 w-5 h-5 text-purple-500"
              />
            </div>

            <!-- Quiz Suggestions Dropdown -->
            <Transition
              enter-active-class="transition ease-out duration-150"
              enter-from-class="opacity-0 -translate-y-2"
              enter-to-class="opacity-100 translate-y-0"
              leave-active-class="transition ease-in duration-100"
              leave-from-class="opacity-100 translate-y-0"
              leave-to-class="opacity-0 -translate-y-2"
            >
              <div
                v-if="showSuggestions && quizSuggestions.length > 0"
                class="absolute z-50 w-full mt-1 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-xl overflow-hidden"
              >
                <div class="px-4 py-2 bg-gradient-to-r from-purple-50 to-indigo-50 dark:from-purple-900/30 dark:to-indigo-900/30 border-b border-gray-100 dark:border-gray-700">
                  <p class="text-xs font-semibold text-purple-700 dark:text-purple-300 flex items-center gap-1.5">
                    <Icon icon="fluent:copy-24-regular" class="w-3.5 h-3.5" />
                    ข้อสอบที่คุณเคยสร้าง
                  </p>
                </div>
                <div class="max-h-64 overflow-y-auto">
                  <div
                    v-for="(quiz, index) in quizSuggestions"
                    :key="quiz.id"
                    class="flex items-center gap-3 px-4 py-3 hover:bg-gray-50 dark:hover:bg-gray-700/50 transition-colors border-b border-gray-100 dark:border-gray-700 last:border-b-0"
                  >
                    <!-- Quiz info - click to apply values -->
                    <button
                      type="button"
                      @mousedown.prevent="applyQuizValues(quiz)"
                      class="flex items-center gap-3 flex-1 text-left"
                    >
                      <div class="w-10 h-10 rounded-lg bg-gradient-to-br from-purple-500 to-indigo-600 flex items-center justify-center flex-shrink-0">
                        <Icon icon="fluent:quiz-new-24-filled" class="w-5 h-5 text-white" />
                      </div>
                      <div class="flex-1 min-w-0">
                        <p class="font-medium text-gray-900 dark:text-white truncate">
                          {{ quiz.title }}
                        </p>
                        <div class="flex items-center gap-3 text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                          <span class="flex items-center gap-1">
                            <Icon icon="fluent:document-24-regular" class="w-3.5 h-3.5" />
                            {{ quiz.questions_count || 0 }} ข้อ
                          </span>
                          <span class="flex items-center gap-1">
                            <Icon icon="fluent:star-24-regular" class="w-3.5 h-3.5" />
                            {{ quiz.total_score || 0 }} คะแนน
                          </span>
                          <span v-if="quiz.course" class="text-purple-600 dark:text-purple-400 truncate">
                            จาก: {{ quiz.course.name || quiz.course.title }}
                          </span>
                        </div>
                      </div>
                    </button>

                    <!-- Action buttons -->
                    <div class="flex items-center gap-1 flex-shrink-0">
                      <!-- Copy quiz button -->
                      <button
                        type="button"
                        @mousedown.prevent="duplicateQuiz(quiz)"
                        class="min-h-[44px] sm:min-h-0 min-w-[44px] sm:min-w-0 inline-flex items-center justify-center p-2 text-green-600 hover:bg-green-50 dark:hover:bg-green-900/20 rounded-lg transition-colors"
                        title="คัดลอกข้อสอบ (พร้อมคำถาม)"
                      >
                        <Icon icon="fluent:copy-24-regular" class="w-4 h-4" />
                      </button>
                      <!-- Remove from list button -->
                      <button
                        type="button"
                        @mousedown.prevent="removeFromSuggestions(index)"
                        class="min-h-[44px] sm:min-h-0 min-w-[44px] sm:min-w-0 inline-flex items-center justify-center p-2 text-gray-400 hover:text-red-500 hover:bg-red-50 dark:hover:bg-red-900/20 rounded-lg transition-colors"
                        title="ซ่อน"
                      >
                        <Icon icon="fluent:dismiss-16-regular" class="w-4 h-4" />
                      </button>
                    </div>
                  </div>
                </div>

                <!-- Footer hint -->
                <div class="px-4 py-2 bg-gray-50 dark:bg-gray-700/50 border-t border-gray-100 dark:border-gray-700">
                  <p class="text-xs text-gray-500 dark:text-gray-400">
                    <Icon icon="fluent:info-16-regular" class="w-3.5 h-3.5 inline mr-1" />
                    คลิกชื่อเพื่อนำค่ามาใช้ หรือคลิก <Icon icon="fluent:copy-24-regular" class="w-3 h-3 inline text-green-600" /> เพื่อคัดลอกพร้อมคำถาม
                  </p>
                </div>
              </div>
            </Transition>
          </div>

          <div>
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
              คำอธิบาย
            </label>
            <textarea 
              v-model="form.description"
              rows="3"
              class="w-full px-4 py-2 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-purple-500 focus:border-transparent transition-shadow"
              placeholder="รายละเอียดย่อ หรือคำชี้แจง..."
            ></textarea>
          </div>
        </div>

        <hr class="border-gray-200 dark:border-gray-700" />

        <!-- Settings -->
        <div class="grid md:grid-cols-2 gap-6">
          
          <!-- Time & Score -->
          <div class="space-y-4">
            <h3 class="font-medium text-gray-900 dark:text-white flex items-center gap-2">
              <Icon icon="fluent:timer-24-regular" class="w-5 h-5 text-gray-400" />
              การตั้งค่าเวลาและคะแนน
            </h3>
            
            <div>
              <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                เวลาแนะนำ (นาที) <span class="text-red-500">*</span>
              </label>
              <input 
                v-model.number="form.time_limit"
                type="number"
                min="1"
                class="w-full px-4 py-2 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-purple-500 focus:border-transparent"
              />
              <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">ใช้บอกนักเรียนให้กะเวลา · ระบบไม่ตัดเวลา ไม่ส่งให้อัตโนมัติ และไม่หักคะแนน</p>
            </div>

            <div>
              <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                เกณฑ์ผ่าน (%) <span class="text-red-500">*</span>
              </label>
              <div class="relative">
                <input 
                  v-model.number="form.passing_score"
                  type="number"
                  min="0"
                  max="100"
                  class="w-full px-4 py-2 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-purple-500 focus:border-transparent pr-8"
                />
                <span class="absolute right-3 top-2.5 text-gray-500">%</span>
              </div>
            </div>
            <div class="min-w-0">
              <label for="quiz-create-late-fee" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">ค่าทำหลังกำหนด (แต้ม)</label>
              <input id="quiz-create-late-fee" v-model.number="form.late_pp_fine" type="number" inputmode="numeric" min="0" max="10000" step="1" class="min-h-[44px] w-full min-w-0 px-4 py-2 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-purple-500 focus:border-transparent" />
              <p class="mt-1 text-xs break-words text-gray-500 dark:text-gray-400">หักครั้งเดียวตอนนักเรียนเริ่มทำครั้งแรกหลังกำหนดส่ง · 0 = ไม่มีค่า · คนที่สมัครหลังกำหนดหรือแต้มไม่พอได้รับยกเว้น · ทำต่อและสอบแก้ไม่เสียเพิ่ม</p>
              <p v-if="!isLateFeeValid" class="mt-1 text-xs break-words text-amber-600 dark:text-amber-400">ค่าทำหลังกำหนดต้องเป็นจำนวนเต็ม 0–10000</p>
            </div>
          </div>

          <!-- Schedule -->
          <div class="space-y-4">
            <h3 class="font-medium text-gray-900 dark:text-white flex items-center gap-2">
              <Icon icon="fluent:calendar-ltr-24-regular" class="w-5 h-5 text-gray-400" />
              กำหนดการ
            </h3>

            <div>
              <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                เปิดให้ทำ
              </label>
              <VueDatePicker 
                v-model="form.start_date"
                :format="'dd/MM/yyyy HH:mm'"
                auto-apply
                :teleport="true"
                input-class-name="bg-white dark:bg-gray-700 border-gray-300 dark:border-gray-600 text-gray-900 dark:text-white"
              />
              <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">ก่อนเวลานี้นักเรียนเห็นข้อสอบแต่ยังเริ่มทำไม่ได้ · เว้นว่าง = ทำได้ทันทีที่เผยแพร่</p>
            </div>

            <div>
              <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                กำหนดส่ง
              </label>
              <VueDatePicker 
                v-model="form.end_date"
                :format="'dd/MM/yyyy HH:mm'"
                auto-apply
                :teleport="true"
              />
              <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">เลยกำหนดแล้วนักเรียนยังทำได้ (สำหรับคนที่เข้าเรียนทีหลังและสอบแก้) · ใช้เรียงงานค้างและเตือนนักเรียน</p>
            </div>
          </div>
        </div>

        <hr class="border-gray-200 dark:border-gray-700" />

        <!-- Options -->
        <div class="flex flex-col sm:flex-row gap-6">
          <label class="flex items-center gap-3 cursor-pointer group">
            <div class="relative flex items-center">
              <input type="checkbox" v-model="form.shuffle_questions" class="peer sr-only">
              <div class="w-11 h-6 bg-gray-200 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-purple-300 dark:peer-focus:ring-purple-800 rounded-full peer dark:bg-gray-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all dark:border-gray-600 peer-checked:bg-purple-600"></div>
            </div>
            <span class="text-sm font-medium text-gray-900 dark:text-gray-300 group-hover:text-purple-600 dark:group-hover:text-purple-400 transition-colors">สลับข้อคำถาม</span>
          </label>

          <label class="flex items-center gap-3 cursor-pointer group">
            <div class="relative flex items-center">
              <input type="checkbox" v-model="form.is_active" class="peer sr-only">
              <div class="w-11 h-6 bg-gray-200 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-purple-300 dark:peer-focus:ring-purple-800 rounded-full peer dark:bg-gray-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all dark:border-gray-600 peer-checked:bg-green-600"></div>
            </div>
            <span class="text-sm font-medium text-gray-900 dark:text-gray-300 group-hover:text-green-600 dark:group-hover:text-green-400 transition-colors">เปิดใช้งาน (เผยแพร่)</span>
          </label>
        </div>

        <!-- Errors -->
        <div v-if="errors.length" class="bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg p-4">
          <div class="flex items-start gap-3">
            <Icon icon="fluent:error-circle-24-filled" class="w-5 h-5 text-red-500 mt-0.5" />
            <ul class="list-disc list-inside text-sm text-red-600 dark:text-red-400">
              <li v-for="(error, index) in errors" :key="index">{{ error }}</li>
            </ul>
          </div>
        </div>

      </div>
      
      <!-- Footer -->
      <div class="px-6 py-4 bg-gray-50 dark:bg-gray-700/50 border-t border-gray-200 dark:border-gray-700 flex justify-end gap-3">
        <button 
          @click="$router.back()"
          class="min-h-[44px] sm:min-h-0 px-4 py-2 rounded-lg border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-300 font-medium hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors"
          :disabled="isLoading"
        >
          ยกเลิก
        </button>
        <button 
          @click="handleSubmit"
          class="min-h-[44px] sm:min-h-0 px-6 py-2 rounded-lg bg-gradient-to-r from-purple-600 to-indigo-600 text-white font-medium hover:shadow-lg disabled:opacity-50 disabled:cursor-not-allowed transition-all flex items-center gap-2"
          :disabled="!isFormValid || isLoading"
        >
          <Icon v-if="isLoading" icon="svg-spinners:ring-resize" class="w-5 h-5" />
          <span>{{ isLoading ? 'กำลังบันทึก...' : 'สร้างข้อสอบ' }}</span>
        </button>
      </div>
    </div>


    <!-- Mobile Save Button (Sticky Bottom) -->
    <div class="fixed bottom-16 sm:bottom-0 left-0 right-0 px-4 pt-3 pb-3 bg-white/90 dark:bg-gray-900/90 backdrop-blur-lg border-t border-gray-200 dark:border-gray-800 lg:hidden z-40" style="padding-bottom: calc(0.75rem + env(safe-area-inset-bottom));">
      <button
        @click="handleSubmit"
        :disabled="!isFormValid || isLoading"
        class="w-full flex items-center justify-center gap-2 px-6 py-3 bg-gradient-to-r from-purple-600 to-indigo-600 text-white font-medium rounded-xl shadow-lg active:scale-95 transition-all disabled:opacity-50 min-h-[48px]"
      >
        <Icon v-if="isLoading" icon="svg-spinners:ring-resize" class="w-5 h-5" />
        <span>{{ isLoading ? 'กำลังบันทึก...' : 'สร้างข้อสอบ' }}</span>
      </button>
    </div>

    <!-- Loading overlay for duplicating -->
    <Teleport to="body">
      <Transition
        enter-active-class="transition ease-out duration-200"
        enter-from-class="opacity-0"
        enter-to-class="opacity-100"
        leave-active-class="transition ease-in duration-150"
        leave-from-class="opacity-100"
        leave-to-class="opacity-0"
      >
        <div
          v-if="isDuplicating"
          class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-sm"
        >
          <div class="bg-white dark:bg-gray-800 rounded-2xl p-4 sm:p-8 flex flex-col items-center gap-4 shadow-2xl">
            <div class="relative">
              <Icon icon="svg-spinners:ring-resize" class="w-14 h-14 text-purple-600" />
            </div>
            <div class="text-center">
              <p class="text-lg font-bold text-gray-900 dark:text-white">กำลังคัดลอกข้อสอบ...</p>
              <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">รวมถึงคำถามและรูปภาพทั้งหมด</p>
            </div>
          </div>
        </div>
      </Transition>
    </Teleport>
  </div>
</template>
