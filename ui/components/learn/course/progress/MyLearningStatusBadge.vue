<script setup lang="ts">
import { computed } from 'vue'
import { Icon } from '@iconify/vue'

/**
 * One status icon/color set for the whole learning overview (plan 3.5).
 * done ✅ · actionable ▶️ · pending ⏳ · locked 🔒 · overdue ⚠️ (orange — never red)
 */
type StatusKind = 'done' | 'actionable' | 'pending' | 'locked' | 'overdue'

const props = withDefaults(defineProps<{
  kind: StatusKind
  text?: string
  /** accessible label when rendered icon-only */
  srLabel?: string
  iconClass?: string
}>(), {
  text: '',
  srLabel: '',
  iconClass: 'w-4 h-4',
})

const STYLES: Record<StatusKind, { icon: string; color: string }> = {
  done: { icon: 'fluent:checkmark-circle-24-filled', color: 'text-green-600 dark:text-green-400' },
  actionable: { icon: 'fluent:play-circle-24-regular', color: 'text-primary-600 dark:text-primary-400' },
  pending: { icon: 'fluent:clock-24-regular', color: 'text-amber-600 dark:text-amber-400' },
  locked: { icon: 'fluent:lock-closed-24-regular', color: 'text-gray-400 dark:text-gray-500' },
  overdue: { icon: 'fluent:warning-24-regular', color: 'text-orange-600 dark:text-orange-400' },
}

const style = computed(() => STYLES[props.kind] ?? STYLES.actionable)
</script>

<template>
  <span class="inline-flex items-start gap-1 min-w-0" :class="style.color">
    <Icon :icon="style.icon" class="flex-shrink-0 mt-px" :class="iconClass" aria-hidden="true" />
    <span v-if="text" class="min-w-0 break-words">{{ text }}</span>
    <span v-else-if="srLabel" class="sr-only">{{ srLabel }}</span>
  </span>
</template>
