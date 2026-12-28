<script setup lang="ts">
import { Icon } from '@iconify/vue'
import { compressImage, formatBytes } from '~/composables/useImageCompressor'

const props = withDefaults(defineProps<{
  modelValue: File | null
  kind: 'media' | 'slip'
  label: string
  error?: string
  existingUrl?: string | null
  required?: boolean
  disabled?: boolean
}>(), {
  error: '',
  existingUrl: null,
  required: false,
  disabled: false,
})

const emit = defineEmits<{
  'update:modelValue': [File | null]
}>()

const COMPRESS_THRESHOLD_BYTES = Math.floor(1.9 * 1024 * 1024)
const MAX_FINAL_BYTES = 2048 * 1024
const MAX_DIMENSION = 2000

const allowedTypes = computed(() =>
  props.kind === 'media'
    ? ['image/jpeg', 'image/png', 'image/webp']
    : ['image/jpeg', 'image/png', 'image/gif'],
)

const acceptAttr = computed(() => allowedTypes.value.join(','))

const formatHint = computed(() =>
  props.kind === 'media'
    ? 'รองรับไฟล์ JPG, PNG, WebP ขนาดไม่เกิน 2 MB'
    : 'รองรับไฟล์ JPG, PNG, GIF ขนาดไม่เกิน 2 MB',
)

const fileInputRef = ref<HTMLInputElement | null>(null)
const isProcessing = ref(false)
const localError = ref('')
const objectUrl = ref<string | null>(null)

function revokeObjectUrl() {
  if (objectUrl.value) {
    URL.revokeObjectURL(objectUrl.value)
    objectUrl.value = null
  }
}

watch(
  () => props.modelValue,
  (file) => {
    revokeObjectUrl()
    if (file) {
      objectUrl.value = URL.createObjectURL(file)
    }
  },
  { immediate: true },
)

onBeforeUnmount(() => {
  revokeObjectUrl()
})

const previewSrc = computed(() => objectUrl.value || props.existingUrl || null)
const displayError = computed(() => localError.value || props.error)

function loadHtmlImage(file: File): Promise<HTMLImageElement> {
  return new Promise((resolve, reject) => {
    const tempUrl = URL.createObjectURL(file)
    const img = new Image()
    img.onload = () => {
      URL.revokeObjectURL(tempUrl)
      resolve(img)
    }
    img.onerror = () => {
      URL.revokeObjectURL(tempUrl)
      reject(new Error('decode-failed'))
    }
    img.src = tempUrl
  })
}

function canvasToJpegBlob(canvas: HTMLCanvasElement, quality: number): Promise<Blob | null> {
  return new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', quality))
}

function toJpegFilename(name: string): string {
  const base = name.replace(/\.[^./\\]+$/, '')
  return `${base || 'image'}.jpg`
}

async function convertToJpeg(file: File): Promise<File | null> {
  let img: HTMLImageElement
  try {
    img = await loadHtmlImage(file)
  } catch {
    return null
  }

  const canvas = document.createElement('canvas')
  const ctx = canvas.getContext('2d')
  if (!ctx) return null

  const longest = Math.max(img.width, img.height)
  const scale = longest > MAX_DIMENSION ? MAX_DIMENSION / longest : 1
  const width = Math.max(1, Math.round(img.width * scale))
  const height = Math.max(1, Math.round(img.height * scale))

  canvas.width = width
  canvas.height = height

  ctx.fillStyle = '#ffffff'
  ctx.fillRect(0, 0, width, height)
  ctx.drawImage(img, 0, 0, width, height)

  const blob = await canvasToJpegBlob(canvas, 0.9)
  if (!blob) return null

  return new File([blob], toJpegFilename(file.name), {
    type: 'image/jpeg',
    lastModified: Date.now(),
  })
}

function triggerSelect() {
  if (isProcessing.value || props.disabled) return
  fileInputRef.value?.click()
}

function clearSelected() {
  if (isProcessing.value || props.disabled) return
  localError.value = ''
  if (fileInputRef.value) {
    fileInputRef.value.value = ''
  }
  emit('update:modelValue', null)
}

async function onFileChange(event: Event) {
  const input = event.target as HTMLInputElement
  const selected = input.files?.[0]
  input.value = ''

  if (!selected || isProcessing.value || props.disabled) return

  localError.value = ''
  isProcessing.value = true

  try {
    let workingFile: File = selected

    if (!allowedTypes.value.includes(workingFile.type)) {
      const converted = await convertToJpeg(workingFile)
      if (!converted) {
        localError.value =
          props.kind === 'media'
            ? 'ไม่รองรับไฟล์ชนิดนี้ กรุณาเลือกรูปภาพ JPG, PNG หรือ WebP'
            : 'ไม่รองรับไฟล์ชนิดนี้ กรุณาเลือกรูปภาพ JPG, PNG หรือ GIF'
        return
      }
      workingFile = converted
    }

    if (workingFile.size > COMPRESS_THRESHOLD_BYTES) {
      const compressed = await compressImage(workingFile, {
        maxBytes: COMPRESS_THRESHOLD_BYTES,
        maxDimension: MAX_DIMENSION,
      })
      workingFile = compressed.file
    }

    if (!allowedTypes.value.includes(workingFile.type)) {
      localError.value =
        props.kind === 'media'
          ? 'ชนิดไฟล์ไม่รองรับ กรุณาเลือกรูปภาพ JPG, PNG หรือ WebP'
          : 'ชนิดไฟล์ไม่รองรับ กรุณาเลือกรูปภาพ JPG, PNG หรือ GIF'
      return
    }

    if (workingFile.size > MAX_FINAL_BYTES) {
      localError.value = 'ไฟล์รูปภาพมีขนาดใหญ่เกิน 2 MB กรุณาเลือกรูปที่มีขนาดเล็กลง'
      return
    }

    emit('update:modelValue', workingFile)
  } finally {
    isProcessing.value = false
  }
}
</script>

<template>
  <div class="w-full">
    <label class="mb-2 block text-sm font-semibold text-gray-800 dark:text-gray-200">
      {{ label }}
      <span v-if="required" class="text-rose-500">*</span>
    </label>

    <input
      ref="fileInputRef"
      type="file"
      :accept="acceptAttr"
      :disabled="isProcessing || disabled"
      class="sr-only"
      @change="onFileChange"
    />

    <div
      v-if="previewSrc"
      class="overflow-hidden rounded-xl border bg-gray-50 dark:bg-vikinger-dark-200"
      :class="displayError ? 'border-rose-400 dark:border-rose-500' : 'border-gray-200 dark:border-vikinger-dark-50/40'"
    >
      <div class="relative flex min-h-[180px] w-full items-center justify-center bg-gray-100/80 p-3 dark:bg-vikinger-dark-300/70">
        <img
          :src="previewSrc"
          :alt="label"
          class="max-h-72 w-full rounded-lg object-contain"
        />
        <div
          v-if="isProcessing"
          class="absolute inset-0 flex flex-col items-center justify-center gap-2 bg-white/80 dark:bg-vikinger-dark/80"
        >
          <Icon icon="svg-spinners:ring-resize" class="h-7 w-7 text-vikinger-purple" />
          <span class="text-sm font-medium text-gray-700 dark:text-gray-200">กำลังเตรียมรูปภาพ...</span>
        </div>
      </div>

      <div class="flex flex-wrap items-center justify-between gap-2 border-t border-gray-200 bg-white px-3 py-2.5 dark:border-vikinger-dark-50/30 dark:bg-vikinger-dark-100">
        <div class="min-w-0 flex-1 break-words text-xs text-gray-600 dark:text-gray-300">
          <template v-if="modelValue">
            <span class="font-medium text-gray-800 dark:text-gray-100">{{ modelValue.name }}</span>
            <span class="ml-1.5 text-gray-500 dark:text-gray-400">({{ formatBytes(modelValue.size) }})</span>
          </template>
          <template v-else>
            <span>รูปปัจจุบัน</span>
          </template>
        </div>

        <div class="flex flex-shrink-0 items-center gap-2 whitespace-nowrap">
          <button
            type="button"
            :disabled="isProcessing || disabled"
            class="inline-flex min-h-[44px] items-center justify-center gap-1.5 rounded-lg border border-vikinger-purple/40 bg-vikinger-purple/10 px-3.5 py-2 text-sm font-semibold text-vikinger-purple transition hover:bg-vikinger-purple hover:text-white disabled:cursor-not-allowed disabled:opacity-50 dark:border-vikinger-purple/50 dark:text-vikinger-purple dark:hover:text-white"
            @click="triggerSelect"
          >
            <Icon icon="heroicons:photo" class="h-4 w-4 flex-shrink-0" />
            <span>เปลี่ยนรูป</span>
          </button>

          <button
            v-if="modelValue"
            type="button"
            :disabled="isProcessing || disabled"
            class="inline-flex min-h-[44px] items-center justify-center gap-1.5 rounded-lg border border-rose-200 bg-rose-50 px-3.5 py-2 text-sm font-semibold text-rose-600 transition hover:bg-rose-100 disabled:cursor-not-allowed disabled:opacity-50 dark:border-rose-500/30 dark:bg-rose-950/30 dark:text-rose-400 dark:hover:bg-rose-950/60"
            @click="clearSelected"
          >
            <Icon icon="heroicons:trash" class="h-4 w-4 flex-shrink-0" />
            <span>ลบ</span>
          </button>
        </div>
      </div>
    </div>

    <button
      v-else
      type="button"
      :disabled="isProcessing || disabled"
      class="flex min-h-[120px] w-full flex-col items-center justify-center gap-2 rounded-xl border-2 border-dashed px-4 py-6 text-center transition disabled:cursor-not-allowed disabled:opacity-60"
      :class="
        displayError
          ? 'border-rose-400 bg-rose-50/40 text-rose-600 dark:border-rose-500 dark:bg-rose-950/20 dark:text-rose-400'
          : 'border-gray-300 bg-gray-50/70 text-gray-600 hover:border-vikinger-purple hover:bg-vikinger-purple/5 dark:border-vikinger-dark-50/50 dark:bg-vikinger-dark-200/70 dark:text-gray-300 dark:hover:border-vikinger-purple'
      "
      @click="triggerSelect"
    >
      <Icon
        v-if="isProcessing"
        icon="svg-spinners:ring-resize"
        class="h-8 w-8 text-vikinger-purple"
      />
      <Icon
        v-else
        icon="heroicons:cloud-arrow-up"
        class="h-8 w-8 text-vikinger-purple"
      />
      <span class="text-sm font-semibold text-gray-800 dark:text-gray-100">
        {{ isProcessing ? 'กำลังเตรียมรูปภาพ...' : 'แตะเพื่อเลือกรูปภาพ' }}
      </span>
      <span class="text-xs text-gray-500 dark:text-gray-400">
        {{ formatHint }}
      </span>
    </button>

    <p v-if="displayError" class="mt-1.5 text-sm font-medium text-rose-600 dark:text-rose-400">
      {{ displayError }}
    </p>
  </div>
</template>
