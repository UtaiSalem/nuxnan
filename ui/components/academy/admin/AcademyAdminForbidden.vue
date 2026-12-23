<script lang="ts">
// แคตตาล็อกชื่อสิทธิ์ภาษาไทย ใช้ร่วมกันทุก instance — ดึงครั้งเดียวต่อการเปิดเว็บ
const permissionLabelCache = new Map<string, string>()
let catalogRequest: Promise<void> | null = null
</script>

<script setup lang="ts">
/**
 * SA-1 — แสดงในกรอบเปลือกแอดมินเมื่อผู้ใช้ไม่มีสิทธิ์เปิด section ปัจจุบัน (แทนการเด้งออกเงียบ ๆ)
 */
import { Icon } from '@iconify/vue'
import type { AdminSection } from '~/utils/academyAdminNav'

const props = defineProps<{
  section: AdminSection | null
  academyName: string
  requiredKeys?: string[] | null
}>()

const keysToShow = computed(() => props.requiredKeys ?? props.section?.view ?? [])

const dashboardTo = computed(() => `/academies/${props.academyName}/admin`)

const api = useApi()
const labelVersion = ref(0)

const loadCatalog = () => {
  if (!catalogRequest) {
    catalogRequest = (async () => {
      try {
        const response: any = await api.get('/api/academies/permissions/all')
        const grouped = response?.permissions || {}
        for (const items of Object.values(grouped) as any[]) {
          for (const item of items || []) {
            if (item?.name && item?.display_name) permissionLabelCache.set(item.name, item.display_name)
          }
        }
      } catch {
        catalogRequest = null
      }
    })()
  }
  return catalogRequest
}

watch(
  keysToShow,
  async (keys) => {
    if (!import.meta.client || !keys?.length) return
    await loadCatalog()
    labelVersion.value++
  },
  { immediate: true },
)

const labelFor = (key: string) => {
  void labelVersion.value
  return permissionLabelCache.get(key) || key
}
</script>

<template>
  <div class="flex flex-col items-center gap-4 px-3 py-10 text-center sm:py-16">
    <div class="flex h-14 w-14 items-center justify-center rounded-full bg-amber-500/10 text-amber-600 dark:bg-amber-400/10 dark:text-amber-400">
      <Icon icon="fluent:shield-lock-24-regular" class="h-7 w-7" />
    </div>
    <h2 class="text-lg font-semibold text-gray-900 dark:text-white sm:text-xl">ไม่มีสิทธิ์เปิดหน้านี้</h2>

    <p v-if="!section" class="max-w-md break-words text-sm text-gray-600 dark:text-gray-300 sm:text-base">
      หน้านี้ยังไม่ได้ลงทะเบียนสิทธิ์ เปิดได้เฉพาะเจ้าของหรือผู้ดูแลโรงเรียน
    </p>
    <p v-else-if="section.adminOnly" class="max-w-md break-words text-sm text-gray-600 dark:text-gray-300 sm:text-base">
      หน้า "{{ section.label }}" เปิดได้เฉพาะเจ้าของหรือผู้ดูแลโรงเรียน
    </p>
    <template v-else>
      <p class="max-w-md break-words text-sm text-gray-600 dark:text-gray-300 sm:text-base">
        หน้า "{{ section.label }}" ต้องมีสิทธิ์อย่างน้อยหนึ่งข้อต่อไปนี้
      </p>
      <ul class="flex max-w-md flex-wrap justify-center gap-2">
        <li
          v-for="key in keysToShow"
          :key="key"
          class="flex min-w-0 max-w-full flex-col items-center rounded-md bg-gray-100 px-3 py-1.5 dark:bg-gray-700"
        >
          <span
            class="max-w-full break-words font-medium [overflow-wrap:anywhere] text-gray-800 dark:text-gray-100"
            :class="labelFor(key) === key ? 'font-mono text-xs' : 'text-sm'"
          >{{ labelFor(key) }}</span>
          <span
            v-if="labelFor(key) !== key"
            class="max-w-full font-mono text-[11px] text-gray-500 [overflow-wrap:anywhere] dark:text-gray-400"
          >{{ key }}</span>
        </li>
      </ul>
    </template>

    <p class="max-w-md break-words text-xs text-gray-500 dark:text-gray-400 sm:text-sm">
      ติดต่อผู้ดูแลโรงเรียนเพื่อขอสิทธิ์ที่หน้า "บทบาทและสิทธิ์"
    </p>
    <NuxtLink
      :to="dashboardTo"
      class="inline-flex min-h-[44px] items-center gap-2 rounded-lg bg-primary-500 px-4 py-2 text-sm font-medium text-white transition hover:bg-primary-600 dark:hover:bg-primary-400 sm:min-h-0"
    >
      <Icon icon="fluent:arrow-left-24-regular" class="h-5 w-5" />
      กลับแดชบอร์ด
    </NuxtLink>
  </div>
</template>
