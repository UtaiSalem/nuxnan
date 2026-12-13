<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { Icon } from '@iconify/vue'
import { useApi } from '~/composables/useApi'
import { useSweetAlert } from '~/composables/useSweetAlert'

type Field = 'order_number' | 'member_code' | 'member_name' | 'group_id'
type ProfileValues = Record<Field, string | number | null>
type Locks = Record<Field, { locked: boolean; reason: string | null }>
interface Profile {
  values: ProfileValues
  effective: Partial<ProfileValues>
  locked: Locks
  groups: { id: number; name: string }[]
}

const props = defineProps<{ courseId: string | number; memberId: string | number }>()
const api = useApi()
const swal = useSweetAlert()
const profile = ref<Profile | null>(null)
const loading = ref(true)
const loadError = ref('')
const saveError = ref('')
const isSaving = ref(false)
const form = ref<ProfileValues>({ order_number: '', member_code: '', member_name: '', group_id: null })
const fields: { key: Field; label: string; placeholder: string }[] = [
  { key: 'order_number', label: 'เลขที่', placeholder: 'ระบุเลขที่...' },
  { key: 'member_code', label: 'รหัสประจำตัว', placeholder: 'ระบุรหัสประจำตัว...' },
  { key: 'member_name', label: 'ชื่อ-นามสกุล', placeholder: 'ระบุชื่อ-นามสกุล...' },
  { key: 'group_id', label: 'กลุ่มเรียน', placeholder: '' },
]
const canEdit = computed(() => fields.some(({ key }) => profile.value?.locked[key]?.locked === false))
let loadVersion = 0

const loadProfile = async () => {
  const version = ++loadVersion
  loading.value = true
  loadError.value = ''
  saveError.value = ''
  profile.value = null
  try {
    const response = await api.get<{ success: boolean; data: Profile }>(`/api/courses/${props.courseId}/members/${props.memberId}/own-profile`)
    if (version !== loadVersion) return
    profile.value = response.data
    form.value = { ...response.data.values }
  } catch (error: any) {
    if (version !== loadVersion) return
    loadError.value = error.data?.message || 'ไม่สามารถโหลดข้อมูลในรายวิชาได้'
  } finally {
    if (version === loadVersion) loading.value = false
  }
}

const displayValue = (field: Field) => {
  if (!profile.value) return '-'
  if (field === 'group_id') {
    return profile.value.groups.find(group => String(group.id) === String(profile.value?.values.group_id))?.name || 'ไม่มีกลุ่ม'
  }
  const value = profile.value.values[field]
  return (value === null || value === '' ? profile.value.effective[field] : value) ?? '-'
}

const saveProfile = async () => {
  if (!profile.value || isSaving.value) return
  const version = loadVersion
  const payload: Partial<ProfileValues> = {}
  for (const { key } of fields) {
    if (profile.value.locked[key]?.locked !== false) continue
    const value = form.value[key]
    payload[key] = key === 'order_number' || key === 'group_id'
      ? (value === '' || value === null ? null : Number(value))
      : (value || null)
  }
  isSaving.value = true
  saveError.value = ''
  try {
    await api.patch(`/api/courses/${props.courseId}/members/${props.memberId}/update-own-profile`, payload)
    if (version !== loadVersion) return
    swal.success('บันทึกข้อมูลเรียบร้อย')
    await loadProfile()
  } catch (error: any) {
    if (version !== loadVersion) return
    if (error.status === 422 && error.data?.locked_fields) {
      if (error.data.locked && profile.value) {
        profile.value.locked = { ...profile.value.locked, ...error.data.locked }
      }
      saveError.value = error.data.message || 'ข้อมูลบางรายการถูกล็อกแล้ว กรุณาตรวจสอบข้อมูลอีกครั้ง'
    } else {
      saveError.value = error.status === 403
        ? 'คุณไม่มีสิทธิ์แก้ไขข้อมูลนี้'
        : error.data?.message || 'บันทึกข้อมูลไม่สำเร็จ'
    }
  } finally {
    isSaving.value = false
  }
}

onMounted(loadProfile)
watch([() => props.courseId, () => props.memberId], loadProfile)
</script>

<template>
  <div class="min-w-0 bg-white dark:bg-gray-800 p-3 sm:p-6 rounded-xl shadow-sm border border-gray-100 dark:border-gray-700">
    <div class="mb-6">
      <h3 class="flex items-start gap-2 text-base sm:text-lg font-bold text-gray-800 dark:text-white">
        <Icon icon="fluent:person-edit-24-filled" class="flex-shrink-0 whitespace-nowrap mt-1 text-blue-500" />
        <span class="min-w-0 flex-1 break-words">ข้อมูลของฉันในรายวิชา</span>
      </h3>
      <p class="mt-1 break-words text-sm text-gray-500 dark:text-gray-400">แก้ไขข้อมูลของคุณในรายวิชานี้ · ข้อมูลที่มาจากทะเบียนโรงเรียนแก้ไขได้โดยครูผู้สอนเท่านั้น</p>
    </div>

    <div v-if="loading" class="flex justify-center py-12" role="status" aria-label="กำลังโหลดข้อมูล">
      <Icon icon="eos-icons:loading" class="w-10 h-10 text-blue-600 dark:text-blue-400" />
    </div>
    <div v-else-if="loadError" class="break-words text-sm text-gray-700 dark:text-gray-300" role="alert">
      <p>{{ loadError }}</p>
      <button type="button" class="mt-3 min-h-[44px] rounded-lg bg-blue-600 hover:bg-blue-700 px-5 py-2 text-white" @click="loadProfile">ลองใหม่</button>
    </div>
    <form v-else-if="profile" @submit.prevent="saveProfile">
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4 sm:gap-6">
        <div v-for="field in fields" :key="field.key" class="min-w-0">
          <label :for="`course-profile-${courseId}-${memberId}-${field.key}`" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">{{ field.label }}</label>
          <template v-if="profile.locked[field.key]?.locked">
            <div class="min-h-[44px] break-words rounded-lg bg-gray-50 dark:bg-gray-700 p-3 text-sm text-gray-800 dark:text-gray-100">{{ displayValue(field.key) }}</div>
            <p class="mt-1 flex items-start gap-1 text-xs text-gray-500 dark:text-gray-400">
              <Icon icon="fluent:lock-closed-24-regular" class="flex-shrink-0 whitespace-nowrap mt-0.5" />
              <span class="min-w-0 flex-1 break-words">{{ profile.locked[field.key].reason }}</span>
            </p>
          </template>
          <select v-else-if="field.key === 'group_id'" :id="`course-profile-${courseId}-${memberId}-${field.key}`" v-model="form.group_id" class="min-h-[44px] w-full min-w-0 rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 text-gray-800 dark:text-gray-100 text-sm focus:ring-blue-500 focus:border-blue-500">
            <option :value="null">-- ไม่ระบุกลุ่ม --</option>
            <option v-for="group in profile.groups" :key="group.id" :value="group.id">{{ group.name }}</option>
          </select>
          <input v-else :id="`course-profile-${courseId}-${memberId}-${field.key}`" v-model="form[field.key]" :type="field.key === 'order_number' ? 'number' : 'text'" :placeholder="String(profile.effective[field.key] ?? field.placeholder)" class="min-h-[44px] w-full min-w-0 rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 text-gray-800 dark:text-gray-100 text-sm focus:ring-blue-500 focus:border-blue-500" />
        </div>
      </div>
      <p v-if="saveError" role="alert" class="mt-4 break-words text-sm text-red-600 dark:text-red-400">{{ saveError }}</p>
      <div class="mt-6 flex justify-end">
        <button v-if="canEdit" type="submit" :disabled="isSaving" class="min-h-[44px] bg-blue-600 hover:bg-blue-700 text-white px-5 py-2 rounded-lg text-sm font-medium transition-colors flex items-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed">
          <Icon v-if="isSaving" icon="eos-icons:loading" class="flex-shrink-0 whitespace-nowrap" />
          <span class="min-w-0 flex-1 break-words">{{ isSaving ? 'กำลังบันทึก...' : 'บันทึกการเปลี่ยนแปลง' }}</span>
        </button>
        <p v-else class="break-words text-sm text-gray-500 dark:text-gray-400">ข้อมูลทั้งหมดมาจากทะเบียนโรงเรียน · ติดต่อครูผู้สอนหากต้องการแก้ไข</p>
      </div>
    </form>
  </div>
</template>
