<script setup lang="ts">
import { nextTick, onMounted, ref, watch } from 'vue'
import { Icon } from '@iconify/vue'
import type { StepItem, StepTone, StepVisual } from '@/composables/useMyLearning'

const props = withDefaults(defineProps<{
  title: string
  steps: StepItem[]
  summary: { text: string; score: string | null } | null
  activeUrl?: string | null
  focusUrl?: string | null
  focusTick?: number
  emptyText?: string
  sectionId?: string
}>(), {
  activeUrl: null,
  focusUrl: null,
  focusTick: 0,
  emptyText: 'ยังไม่มีรายการ',
  sectionId: undefined,
})

const VISUAL_STYLE: Record<StepVisual, { circle: string; icon: string }> = {
  done: {
    circle: 'bg-primary-600 dark:bg-primary-500 text-white',
    icon: 'fluent:checkmark-24-filled',
  },
  partial: {
    circle: 'border-2 border-primary-600 dark:border-primary-400 bg-white dark:bg-gray-800 text-primary-600 dark:text-primary-400',
    icon: 'fluent:circle-half-fill-24-regular',
  },
  pending_grade: {
    circle: 'border-2 border-primary-600 dark:border-primary-400 bg-white dark:bg-gray-800 text-primary-600 dark:text-primary-400',
    icon: 'fluent:hourglass-half-24-regular',
  },
  todo: {
    circle: 'bg-gray-100 dark:bg-gray-700 text-gray-400 dark:text-gray-500',
    icon: 'fluent:document-24-regular',
  },
  locked: {
    circle: 'bg-gray-100 dark:bg-gray-700 text-gray-400 dark:text-gray-500',
    icon: 'fluent:lock-closed-24-regular',
  },
  overdue: {
    circle: 'border-2 border-orange-500 dark:border-orange-400 bg-white dark:bg-gray-800 text-orange-600 dark:text-orange-400',
    icon: 'fluent:warning-24-regular',
  },
}

const TONE_CLASS: Record<StepTone, string> = {
  success: 'rounded-full bg-green-50 dark:bg-green-900/30 px-2 text-green-700 dark:text-green-400',
  primary: 'text-primary-700 dark:text-primary-300',
  muted: 'text-gray-500 dark:text-gray-400',
  warning: 'text-orange-700 dark:text-orange-300',
}

function stepAriaLabel(step: StepItem): string {
  return step.hint
    ? `${step.title} · ${step.caption} · ${step.hint}`
    : `${step.title} · ${step.caption}`
}

const scroller = ref<HTMLElement | null>(null)

function centerOn(url: string | null | undefined) {
  if (import.meta.server || !url || !scroller.value) return
  const items = scroller.value.querySelectorAll<HTMLLIElement>('li[data-url]')
  let li: HTMLLIElement | null = null
  for (const el of items) {
    if (el.dataset.url === url) {
      li = el
      break
    }
  }
  if (!li) return
  const s = scroller.value.getBoundingClientRect()
  const r = li.getBoundingClientRect()
  scroller.value.scrollLeft += r.left - s.left - scroller.value.clientLeft - (scroller.value.clientWidth - r.width) / 2
}

onMounted(() => {
  if (props.activeUrl) {
    nextTick(() => centerOn(props.activeUrl))
  }
})

watch(
  () => [props.activeUrl, props.steps.length] as const,
  ([activeUrl]) => {
    if (activeUrl) {
      nextTick(() => centerOn(activeUrl))
    }
  },
)

watch(
  () => props.focusTick,
  () => {
    if (props.focusUrl) {
      nextTick(() => centerOn(props.focusUrl))
    }
  },
)
</script>

<template>
  <section
    :id="sectionId"
    class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden scroll-mt-20"
  >
    <h3 class="px-3 py-3 sm:px-6 text-sm sm:text-base font-semibold text-gray-900 dark:text-white border-b border-gray-200 dark:border-gray-700">
      {{ title }}
    </h3>

    <slot name="notice" />

    <p
      v-if="steps.length === 0"
      class="px-3 py-4 sm:px-6 text-sm text-gray-500 dark:text-gray-400"
    >
      {{ emptyText }}
    </p>

    <template v-else>
      <div ref="scroller" class="overflow-x-auto">
        <ol class="flex items-start px-3 py-4 sm:px-6 w-max min-w-full">
          <li
            v-for="(step, index) in steps"
            :key="step.id"
            :data-url="step.url"
            class="relative flex-shrink-0 min-w-[88px] sm:min-w-[104px] flex flex-col items-center text-center px-1"
          >
            <span
              v-if="index > 0"
              aria-hidden="true"
              class="pointer-events-none absolute top-[21px] left-0 right-1/2 h-0.5"
              :class="steps[index - 1]?.visual === 'done'
                ? 'bg-primary-500 dark:bg-primary-400'
                : 'bg-gray-200 dark:bg-gray-700'"
            />
            <span
              v-if="index < steps.length - 1"
              aria-hidden="true"
              class="pointer-events-none absolute top-[21px] left-1/2 right-0 h-0.5"
              :class="step.visual === 'done'
                ? 'bg-primary-500 dark:bg-primary-400'
                : 'bg-gray-200 dark:bg-gray-700'"
            />

            <NuxtLink
              :to="step.url"
              :aria-label="stepAriaLabel(step)"
              :title="step.title"
              :aria-current="step.url === activeUrl ? 'step' : undefined"
              class="relative z-10 w-11 h-11 rounded-full flex items-center justify-center transition-colors focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2 dark:focus-visible:ring-offset-gray-800"
              :class="[
                VISUAL_STYLE[step.visual].circle,
                step.url === activeUrl
                  ? 'outline-2 outline-dashed outline-offset-4 outline-primary-500 dark:outline-primary-400'
                  : 'focus-visible:outline-none',
              ]"
            >
              <Icon :icon="VISUAL_STYLE[step.visual].icon" class="w-5 h-5" aria-hidden="true" />
            </NuxtLink>

            <NuxtLink
              :to="step.url"
              tabindex="-1"
              aria-hidden="true"
              class="mt-2 flex flex-col items-center hover:opacity-80 transition-opacity"
            >
              <span class="block whitespace-nowrap text-xs sm:text-sm font-medium text-gray-700 dark:text-gray-200 truncate max-w-[120px] sm:max-w-[144px]">
                {{ step.label }}
              </span>
              <span
                v-if="step.sublabel"
                class="block whitespace-nowrap text-xs text-gray-500 dark:text-gray-400 truncate max-w-[120px] sm:max-w-[144px]"
              >
                {{ step.sublabel }}
              </span>
            </NuxtLink>

            <span
              class="mt-1 inline-block whitespace-nowrap text-xs sm:text-sm"
              :class="TONE_CLASS[step.tone]"
            >
              {{ step.caption }}
            </span>

            <span
              v-if="step.hint"
              class="whitespace-nowrap text-xs text-gray-400 dark:text-gray-500"
            >
              {{ step.hint }}
            </span>
          </li>
        </ol>
      </div>

      <div
        v-if="summary"
        class="mx-3 mb-3 sm:mx-6 sm:mb-6 rounded-lg bg-gray-50 dark:bg-gray-700/40 px-3 py-2 flex flex-col gap-0.5 sm:flex-row sm:items-center sm:gap-3 text-sm"
      >
        <span class="min-w-0 flex-1 break-words text-gray-700 dark:text-gray-200">
          {{ summary.text }}
        </span>
        <span
          v-if="summary.score"
          class="font-semibold text-gray-900 dark:text-white sm:whitespace-nowrap"
        >
          {{ summary.score }}
        </span>
      </div>
    </template>
  </section>
</template>
