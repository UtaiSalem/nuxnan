<template>
  <div class="min-h-screen bg-gray-50 dark:bg-gray-900 px-4 py-6 sm:px-6 sm:py-10">
    <!-- หน้าสาธารณะ: ใครก็เปิดได้ด้วยรหัสยืนยัน ไม่ต้องล็อกอิน -->
    <div class="mx-auto w-full max-w-2xl">
      <!-- หัวเรื่อง -->
      <div class="mb-4 sm:mb-6 text-center">
        <h1 class="text-xl sm:text-2xl font-medium text-gray-900 dark:text-white">
          ตรวจสอบใบประกาศ
        </h1>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400 break-words">
          รหัสยืนยัน: <span class="font-mono">{{ code }}</span>
        </p>
      </div>

      <!-- กำลังตรวจสอบ -->
      <div
        v-if="isLoading"
        class="flex flex-col items-center gap-3 rounded-lg bg-white dark:bg-gray-800 p-8 shadow"
      >
        <div class="h-10 w-10 animate-spin rounded-full border-b-2 border-primary-600"></div>
        <p class="text-sm text-gray-500 dark:text-gray-400">กำลังตรวจสอบ...</p>
      </div>

      <!-- ไม่พบใบประกาศ (empty state) -->
      <div
        v-else-if="notFound"
        class="rounded-lg bg-white dark:bg-gray-800 p-6 sm:p-10 text-center shadow"
      >
        <div class="mx-auto mb-4 flex h-16 w-16 items-center justify-center rounded-full bg-gray-100 dark:bg-gray-700">
          <Icon icon="solar:file-remove-bold-duotone" class="h-8 w-8 text-gray-400" />
        </div>
        <h2 class="text-base sm:text-lg font-medium text-gray-900 dark:text-white">
          ไม่พบใบประกาศนี้
        </h2>
        <p class="mx-auto mt-2 max-w-sm text-sm text-gray-500 dark:text-gray-400 break-words">
          รหัสยืนยันนี้ไม่ตรงกับใบประกาศใดในระบบ ลองตรวจตัวอักษรอีกครั้ง
          หรือสอบถามผู้ออกใบประกาศโดยตรง
        </p>
        <NuxtLink
          to="/"
          class="mt-6 inline-flex min-h-[44px] sm:min-h-0 items-center justify-center rounded-lg bg-gray-100 dark:bg-gray-700 px-5 py-2 text-sm font-medium text-gray-700 dark:text-gray-200 hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors"
        >
          กลับหน้าแรก
        </NuxtLink>
      </div>

      <!-- เรียก API ไม่สำเร็จ (คนละเรื่องกับไม่พบ) -->
      <div
        v-else-if="loadError"
        class="rounded-lg bg-white dark:bg-gray-800 p-6 sm:p-10 text-center shadow"
      >
        <div class="mx-auto mb-4 flex h-16 w-16 items-center justify-center rounded-full bg-amber-50 dark:bg-amber-900/20">
          <Icon icon="solar:danger-triangle-bold-duotone" class="h-8 w-8 text-amber-500" />
        </div>
        <h2 class="text-base sm:text-lg font-medium text-gray-900 dark:text-white">
          ตรวจสอบไม่สำเร็จ
        </h2>
        <p class="mt-2 text-sm text-gray-500 dark:text-gray-400 break-words">{{ loadError }}</p>
        <button
          type="button"
          class="mt-6 inline-flex min-h-[44px] sm:min-h-0 items-center justify-center rounded-lg bg-primary-600 px-5 py-2 text-sm font-medium text-white hover:bg-primary-700 transition-colors"
          @click="load"
        >
          ลองใหม่
        </button>
      </div>

      <!-- พบใบประกาศ -->
      <div v-else-if="certificate" class="overflow-hidden rounded-lg bg-white dark:bg-gray-800 shadow">
        <!-- แถบสถานะ: ฝั่งซ้ายข้อความยืดได้ ฝั่งขวาห้ามถูกบีบ -->
        <div
          class="flex items-center gap-3 px-4 py-3 sm:px-6"
          :class="statusBanner.wrapper"
        >
          <Icon :icon="statusBanner.icon" class="h-6 w-6 flex-shrink-0" :class="statusBanner.iconClass" />
          <div class="min-w-0 flex-1">
            <p class="text-sm sm:text-base font-medium break-words" :class="statusBanner.textClass">
              {{ statusBanner.title }}
            </p>
            <p v-if="statusBanner.note" class="mt-0.5 text-xs sm:text-sm break-words" :class="statusBanner.noteClass">
              {{ statusBanner.note }}
            </p>
          </div>
        </div>

        <div class="p-4 sm:p-6">
          <h2 class="text-lg sm:text-xl font-medium text-gray-900 dark:text-white break-words">
            {{ certificate.course_title || '—' }}
          </h2>
          <p class="mt-1 text-sm text-gray-500 dark:text-gray-400 break-words">
            {{ certificate.type_label || certificate.type }}
          </p>

          <dl class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div v-for="row in detailRows" :key="row.label" class="min-w-0">
              <dt class="text-xs sm:text-sm text-gray-500 dark:text-gray-400">{{ row.label }}</dt>
              <dd class="mt-0.5 text-sm sm:text-base font-medium text-gray-900 dark:text-white break-words">
                {{ row.value || '—' }}
              </dd>
            </div>
          </dl>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { Icon } from '@iconify/vue'

// ไม่ใส่ middleware = หน้าสาธารณะ (middleware ของโปรเจคนี้เป็นแบบ opt-in รายหน้า)
definePageMeta({
  layout: false,
})

const route = useRoute()
const config = useRuntimeConfig()

const code = computed(() => String(route.params.code ?? ''))

const isLoading = ref(true)
const notFound = ref(false)
const loadError = ref('')
const certificate = ref<any>(null)
const revoked = ref(false)
const revocationReason = ref('')
const expired = ref(false)
const isValid = ref(false)

const load = async () => {
  isLoading.value = true
  notFound.value = false
  loadError.value = ''
  certificate.value = null

  try {
    const res: any = await $fetch(
      `${config.public.apiBase}/api/certificates/verify/${encodeURIComponent(code.value)}`,
      { headers: { Accept: 'application/json' } }
    )
    const data = res?.data ?? {}

    certificate.value = data.certificate ?? null
    isValid.value = Boolean(data.valid)
    revoked.value = Boolean(data.revoked)
    revocationReason.value = data.revocation_reason ?? ''
    expired.value = Boolean(data.expired)

    if (!certificate.value) {
      notFound.value = true
    }
  } catch (err: any) {
    // $fetch คืน FetchError พร้อม statusCode/status และ body ที่ .data
    const status = err?.statusCode ?? err?.status
    if (status === 404) {
      notFound.value = true
    } else {
      loadError.value = err?.data?.message || err?.response?._data?.message || 'เชื่อมต่อเซิร์ฟเวอร์ไม่สำเร็จ'
    }
  } finally {
    isLoading.value = false
  }
}

const statusBanner = computed(() => {
  if (revoked.value) {
    return {
      wrapper: 'bg-red-50 dark:bg-red-900/20',
      icon: 'solar:close-circle-bold-duotone',
      iconClass: 'text-red-600 dark:text-red-400',
      textClass: 'text-red-800 dark:text-red-300',
      noteClass: 'text-red-700/80 dark:text-red-400/80',
      title: 'ใบประกาศนี้ถูกเพิกถอนแล้ว',
      note: revocationReason.value || 'ผู้ออกใบประกาศเป็นผู้เพิกถอน',
    }
  }

  if (expired.value) {
    return {
      wrapper: 'bg-amber-50 dark:bg-amber-900/20',
      icon: 'solar:clock-circle-bold-duotone',
      iconClass: 'text-amber-600 dark:text-amber-400',
      textClass: 'text-amber-800 dark:text-amber-300',
      noteClass: 'text-amber-700/80 dark:text-amber-400/80',
      title: 'ใบประกาศนี้หมดอายุแล้ว',
      note: 'ข้อมูลด้านล่างยังเป็นของจริง แต่ใบนี้เลยกำหนดอายุการรับรองแล้ว',
    }
  }

  if (isValid.value) {
    return {
      wrapper: 'bg-emerald-50 dark:bg-emerald-900/20',
      icon: 'solar:verified-check-bold-duotone',
      iconClass: 'text-emerald-600 dark:text-emerald-400',
      textClass: 'text-emerald-800 dark:text-emerald-300',
      noteClass: 'text-emerald-700/80 dark:text-emerald-400/80',
      title: 'ใบประกาศนี้เป็นของจริง',
      note: 'ออกโดยระบบ และยังไม่ถูกเพิกถอน',
    }
  }

  return {
    wrapper: 'bg-gray-100 dark:bg-gray-700',
    icon: 'solar:info-circle-bold-duotone',
    iconClass: 'text-gray-500 dark:text-gray-400',
    textClass: 'text-gray-800 dark:text-gray-200',
    noteClass: 'text-gray-600 dark:text-gray-400',
    title: 'ใบประกาศนี้ยังใช้รับรองไม่ได้',
    note: certificate.value?.status_label || '',
  }
})

const detailRows = computed(() => [
  { label: 'ผู้รับใบประกาศ', value: certificate.value?.student_name },
  { label: 'เลขที่ใบประกาศ', value: certificate.value?.number },
  { label: 'วันที่เรียนจบ', value: certificate.value?.completion_date },
  { label: 'วันที่ออกใบประกาศ', value: certificate.value?.issue_date },
])

useHead({ title: 'ตรวจสอบใบประกาศ' })

// โหลดฝั่ง client ไม่ทำตอน SSR — $fetch เรียก API สาธารณะโดยไม่ต้องใช้ token
onMounted(load)
</script>
