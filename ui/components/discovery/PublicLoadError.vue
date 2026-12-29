<script setup lang="ts">
withDefaults(
  defineProps<{
    title: string
    message?: string
    retryLabel?: string
    loadingLabel?: string
    pending?: boolean
    heading?: 'h1' | 'h2'
  }>(),
  {
    message: 'มีผู้ใช้งานจำนวนมากหรือการเชื่อมต่อขัดข้อง กรุณาลองใหม่อีกครั้ง',
    retryLabel: 'ลองใหม่',
    loadingLabel: 'กำลังโหลด...',
    pending: false,
    heading: 'h2',
  },
)

defineEmits<{
  retry: []
}>()
</script>

<template>
  <div class="rounded-2xl bg-white p-4 sm:p-12 text-center dark:bg-slate-900">
    <component :is="heading" class="text-2xl font-bold">{{ title }}</component>
    <p class="mt-3 text-slate-500">{{ message }}</p>
    <button
      type="button"
      :disabled="pending"
      class="mt-6 min-h-[44px] rounded-xl bg-primary-600 px-6 py-3 font-bold text-white disabled:opacity-60"
      @click="$emit('retry')"
    >
      {{ pending ? loadingLabel : retryLabel }}
    </button>
  </div>
</template>
