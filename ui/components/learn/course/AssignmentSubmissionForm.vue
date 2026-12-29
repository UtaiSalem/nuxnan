<script setup lang="ts">
import { ref, onMounted, watch, nextTick } from 'vue'
import { Icon } from '@iconify/vue'
import RichTextEditor from '../../RichTextEditor.vue'
import AnswerAttachmentPicker from '~/components/learn/course/assignments/AnswerAttachmentPicker.vue'

const props = defineProps<{
  assignment: any
  courseId: string | number
  existingAnswer?: any
  isEditing?: boolean
  showCancel?: boolean
}>()

const emit = defineEmits<{
  (e: 'submitted'): void
  (e: 'cancel'): void
}>()

const api = useApi()
const swal = useSweetAlert()

const answerContent = ref('')
const answerFiles = ref<File[]>([])
const imagePreviews = ref<string[]>([]) // เก็บ preview URLs
const existingImages = ref<any[]>([])
const deletedImageIds = ref<number[]>([])
const answerAttachments = ref<File[]>([])
const existingAttachments = ref<any[]>([])
const deletedAttachmentIds = ref<number[]>([])
const isSubmitting = ref(false)

const handleAnswerImageError = (event: Event) => {
  const el = event.target as HTMLImageElement
  el.style.display = 'none'
  if (el.parentElement) {
    const placeholder = document.createElement('div')
    placeholder.className = 'w-full h-full flex items-center justify-center'
    placeholder.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" class="w-8 h-8 text-gray-400" viewBox="0 0 24 24"><path fill="currentColor" d="M21 19V5c0-1.1-.9-2-2-2H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2zM8.5 13.5l2.5 3.01L14.5 12l4.5 6H5l3.5-4.5z"/></svg>'
    el.parentElement.appendChild(placeholder)
  }
}

// Initialize form
watch(() => props.existingAnswer, (newVal) => {
    if (newVal) {
        answerContent.value = newVal.content || ''
        existingImages.value = [...(newVal.images || [])]
        existingAttachments.value = [...(newVal.attachments || [])]
    } else {
        answerContent.value = ''
        existingImages.value = []
        existingAttachments.value = []
    }
}, { immediate: true, deep: true })

const handleFileSelect = (event: Event) => {
  const input = event.target as HTMLInputElement
  if (input.files) {
    const newFiles = Array.from(input.files)
    answerFiles.value = [...answerFiles.value, ...newFiles]
    
    // สร้าง preview URLs สำหรับรูปใหม่
    newFiles.forEach(file => {
      const reader = new FileReader()
      reader.onload = (e) => {
        imagePreviews.value.push(e.target?.result as string)
      }
      reader.readAsDataURL(file)
    })
  }
  // Reset input เพื่อให้สามารถเลือกไฟล์เดิมซ้ำได้
  input.value = ''
}

const removeFile = (index: number) => {
  answerFiles.value.splice(index, 1)
  imagePreviews.value.splice(index, 1)
}

const removeExistingImage = (imageId: number) => {
  const index = existingImages.value.findIndex(img => img.id === imageId)
  if (index !== -1) {
    existingImages.value.splice(index, 1)
    deletedImageIds.value.push(imageId)
  }
}

const onRemoveExistingAttachment = (id: number) => {
  const index = existingAttachments.value.findIndex(att => att.id === id)
  if (index !== -1) {
    existingAttachments.value.splice(index, 1)
    deletedAttachmentIds.value.push(id)
  }
}

const submitAnswer = async () => {
    if (!answerContent.value.trim() && answerFiles.value.length === 0 && existingImages.value.length === 0 && answerAttachments.value.length === 0 && existingAttachments.value.length === 0) return

    isSubmitting.value = true
    try {
        const formData = new FormData()
        formData.append('content', answerContent.value)
        formData.append('course_id', props.courseId as string)

        answerFiles.value.forEach((file, index) => {
            formData.append(`images[${index}]`, file)
        })

        if (deletedImageIds.value.length > 0) {
           deletedImageIds.value.forEach((id, index) => {
               formData.append(`deleted_images[${index}]`, id.toString())
           })
        }

        answerAttachments.value.forEach((file, index) => {
            formData.append(`attachments[${index}]`, file)
        })

        if (deletedAttachmentIds.value.length > 0) {
           deletedAttachmentIds.value.forEach((id, index) => {
               formData.append(`deleted_attachments[${index}]`, id.toString())
           })
        }
        
        await api.post(`/api/assignments/${props.assignment.id}/answers`, formData)
        
        swal.toast('ส่งคำตอบเรียบร้อยแล้ว', 'success')
        emit('submitted') // Parent should refresh data
        
        // Reset form
        answerContent.value = ''
        answerFiles.value = []
        imagePreviews.value = []
        deletedImageIds.value = []
        answerAttachments.value = []
        existingAttachments.value = []
        deletedAttachmentIds.value = []
    } catch (error) {
        console.error('Submission error:', error)
        swal.toast('ส่งคำตอบไม่สำเร็จ', 'error')
    } finally {
        isSubmitting.value = false
    }
}
</script>

<template>
    <div class="bg-white dark:bg-gray-800 rounded-2xl p-4 sm:p-6 border border-gray-200 dark:border-gray-700 shadow-lg">
       <h3 class="text-lg font-bold text-gray-900 dark:text-white mb-4 flex items-center gap-2">
          <Icon icon="fluent:form-new-24-regular" class="w-6 h-6 text-orange-500" />
          {{ isEditing ? 'แก้ไขการส่งงาน' : 'ส่งงาน' }}
       </h3>
       
       <div class="space-y-4">
          <RichTextEditor 
             v-model="answerContent"
             placeholder="พิมพ์คำตอบของคุณ..."
             class="min-h-[120px]"
          />

          <div>
              <label class="block mb-2 text-sm font-medium text-gray-700 dark:text-gray-300">แนบรูปภาพผลงาน</label>
              <div class="flex items-center justify-center w-full">
                  <label class="flex flex-col items-center justify-center w-full h-24 border-2 border-gray-300 border-dashed rounded-xl cursor-pointer bg-gray-50 dark:bg-gray-900 hover:bg-gray-100 dark:border-gray-700 dark:hover:border-gray-500 dark:hover:bg-gray-800 transition-colors">
                      <div class="flex flex-col items-center justify-center pt-5 pb-6">
                          <Icon icon="fluent:image-add-24-regular" class="w-8 h-8 text-gray-400 mb-1" />
                          <p class="text-sm text-gray-500 dark:text-gray-400">คลิกเพื่ออัพโหลดรูปภาพ</p>
                      </div>
                      <input type="file" multiple accept="image/*" class="hidden" @change="handleFileSelect" />
                  </label>
              </div>
          </div>

           <!-- Selected Files - แสดงเป็น Preview รูปภาพ -->
          <div v-if="imagePreviews.length" class="grid grid-cols-3 sm:grid-cols-4 md:grid-cols-5 gap-3">
             <div 
               v-for="(preview, i) in imagePreviews" 
               :key="i" 
               class="relative group aspect-square rounded-xl overflow-hidden border-2 border-gray-200 dark:border-gray-700 bg-gray-100 dark:bg-gray-900"
             >
               <img :src="preview" class="w-full h-full object-cover" :alt="answerFiles[i]?.name || 'preview'" />
               <div class="absolute inset-0 bg-black/40 opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center">
                 <button 
                   @click="removeFile(i)" 
                   class="min-h-[44px] sm:min-h-0 min-w-[44px] sm:min-w-0 inline-flex items-center justify-center p-2 bg-red-500 text-white rounded-full hover:bg-red-600 transition-colors shadow-lg"
                 >
                   <Icon icon="fluent:delete-16-filled" class="w-5 h-5" />
                 </button>
               </div>
               <!-- ชื่อไฟล์ -->
               <div class="absolute bottom-0 left-0 right-0 bg-gradient-to-t from-black/70 to-transparent p-2">
                 <p class="text-white text-xs truncate">{{ answerFiles[i]?.name }}</p>
               </div>
             </div>
          </div>

           <!-- Existing Images - รูปที่เคยอัปโหลดแล้ว -->
           <div v-if="existingImages.length" class="space-y-2">
             <p class="text-sm font-medium text-gray-600 dark:text-gray-400">รูปภาพที่อัปโหลดแล้ว:</p>
             <div class="grid grid-cols-3 sm:grid-cols-4 md:grid-cols-5 gap-3">
               <div 
                 v-for="img in existingImages" 
                 :key="img.id" 
                 class="relative group aspect-square rounded-xl overflow-hidden border-2 border-green-200 dark:border-green-700 bg-gray-100 dark:bg-gray-900"
               >
                 <img :src="img.full_url || img.image_url" class="w-full h-full object-cover" @error="handleAnswerImageError" />
                 <div class="absolute inset-0 bg-black/40 opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center">
                   <button 
                     @click="removeExistingImage(img.id)" 
                     class="min-h-[44px] sm:min-h-0 min-w-[44px] sm:min-w-0 inline-flex items-center justify-center p-2 bg-red-500 text-white rounded-full hover:bg-red-600 transition-colors shadow-lg"
                   >
                     <Icon icon="fluent:delete-16-filled" class="w-5 h-5" />
                   </button>
                 </div>
                 <!-- Badge ว่าอัปโหลดแล้ว -->
                 <div class="absolute top-2 left-2">
                   <span class="px-2 py-0.5 bg-green-500 text-white text-[10px] font-bold rounded-full">อัปโหลดแล้ว</span>
                 </div>
               </div>
             </div>
           </div>

           <AnswerAttachmentPicker 
             v-model="answerAttachments" 
             :existing="existingAttachments"
             @remove-existing="onRemoveExistingAttachment" 
           />
       </div>
       
       <div class="mt-6 flex gap-3 justify-end">
          <button 
             v-if="isEditing && showCancel !== false" 
             @click="emit('cancel')"
             class="min-h-[44px] sm:min-h-0 px-4 sm:px-6 py-2.5 rounded-xl font-bold text-gray-500 hover:text-gray-700 hover:bg-gray-100 transition-colors"
          >
             ยกเลิก
          </button>
          <button 
             @click="submitAnswer"
             :disabled="isSubmitting"
             class="min-h-[44px] sm:min-h-0 px-8 py-2.5 rounded-xl font-bold text-white bg-gradient-to-r from-orange-500 to-red-500 hover:from-orange-600 hover:to-red-600 shadow-lg hover:shadow-orange-500/25 disabled:opacity-50 disabled:cursor-not-allowed transition-all flex items-center gap-2"
          >
             <CommonLoadingRing v-if="isSubmitting" tone="current" class="w-5 h-5" />
             {{ isSubmitting ? 'กำลังส่ง...' : (isEditing ? 'บันทึกการแก้ไข' : 'ส่งงาน') }}
          </button>
       </div>
    </div>
</template>
