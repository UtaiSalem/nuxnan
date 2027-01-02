<template>
  <div
    class="hexagon-wrapper"
    :class="[wrapperClass, { animated }]"
    :style="wrapperStyle"
    role="img"
    :aria-label="altText"
  >
    <!-- Pure SVG Vikinger-style Rounded Hexagon Avatar -->
    <svg
      class="hexagon-svg"
      viewBox="0 0 100 110"
      :style="{ width: computedWidth, height: computedHeight }"
      aria-hidden="true"
    >
      <defs>
        <linearGradient :id="`grad-active-${uniqueId}`" x1="0%" y1="0%" x2="100%" y2="100%">
          <stop offset="0%" :stop-color="activeGradientColors[0]" />
          <stop offset="100%" :stop-color="activeGradientColors[1]" />
        </linearGradient>

        <clipPath :id="`clip-inner-${uniqueId}`">
          <path :d="innerHexPath" />
        </clipPath>
      </defs>

      <!-- Outer Card Cutout Backdrop (Vikinger .hexagon-148-164 style) -->
      <path
        v-if="showBackdrop"
        :d="backdropHexPath"
        class="fill-white dark:fill-[#1d2333] transition-colors"
      />

      <!-- Progress Track Hexagon (Vikinger .hexagon-border style) -->
      <path
        :d="progressHexPath"
        fill="none"
        :stroke="inactiveSegmentColor || undefined"
        :class="inactiveSegmentColor ? '' : 'stroke-[#e7e8ee] dark:stroke-[#2f3749]'"
        :stroke-width="computedBorderWidth"
        stroke-linejoin="round"
        stroke-linecap="round"
      />

      <!-- Active Gradient Progress Hexagon (Vikinger .hexagon-progress style) -->
      <path
        :d="progressHexPath"
        fill="none"
        :stroke="`url(#grad-active-${uniqueId})`"
        :stroke-width="computedBorderWidth"
        stroke-linejoin="round"
        stroke-linecap="round"
        pathLength="100"
        stroke-dasharray="100"
        :stroke-dashoffset="strokeDashOffset"
        class="hexagon-progress-border"
      />

      <!-- Rounded-Hexagon Clipped Photo -->
      <g :clip-path="`url(#clip-inner-${uniqueId})`">
        <rect
          x="0"
          y="0"
          width="100"
          height="110"
          :fill="bgColor || undefined"
          :class="bgColor ? '' : 'fill-slate-100 dark:fill-[#1d2333]'"
        />
        <image
          v-if="imageSrc"
          :href="imageSrc"
          x="10"
          y="12"
          width="80"
          height="86"
          preserveAspectRatio="xMidYMid slice"
          class="hexagon-image"
          @error="handleImageError"
        />
      </g>
    </svg>

    <!-- Fallback Icon when no image or image fails -->
    <div
      v-if="!imageSrc"
      class="hexagon-fallback pointer-events-none"
    >
      <Icon :icon="fallbackIcon" :style="{ fontSize: fallbackIconSize }" aria-hidden="true" />
    </div>

    <!-- Vikinger Double-Layered Hexagon Level Badge -->
    <div
      v-if="showLevel && level !== null"
      class="hexagon-level-badge"
      :class="[badgePosition === 'top-right' ? 'pos-top-right' : 'pos-bottom-right', levelBadgeClass]"
      :style="badgeContainerStyle"
    >
      <svg viewBox="0 0 50 55" class="badge-svg" aria-hidden="true">
        <!-- Outer border hexagon -->
        <path
          :d="badgeOuterPath"
          class="fill-white dark:fill-[#1d2333]"
        />
        <!-- Inner dark badge hexagon (Vikinger #45437f) -->
        <path
          :d="badgeInnerPath"
          :fill="badgeBgColor"
        />
      </svg>
      <span class="badge-text" :style="badgeTextStyle">{{ level }}</span>
    </div>

    <!-- Online Status Indicator -->
    <div
      v-if="showOnlineStatus"
      class="hexagon-status"
      :class="[isOnline ? 'online' : 'offline', statusClass]"
      :style="statusStyle"
      :aria-label="isOnline ? 'Online' : 'Offline'"
    />
  </div>
</template>

<script setup lang="ts">
import { computed, ref, useId, watch } from 'vue'
import { Icon } from '@iconify/vue'
import { DEFAULT_AVATAR } from '~/utils/avatarConstants'

interface GradientConfig {
  type?: 'linear' | 'radial'
  angle?: number
  colors: string[]
}

const gradeColors: Record<number, { color: string; gradient: string[] }> = {
  1: { color: '#4ade80', gradient: ['#4ade80', '#22c55e'] },
  2: { color: '#38bdf8', gradient: ['#38bdf8', '#0ea5e9'] },
  3: { color: '#a78bfa', gradient: ['#a78bfa', '#8b5cf6'] },
  4: { color: '#fb923c', gradient: ['#fb923c', '#f97316'] },
  5: { color: '#f472b6', gradient: ['#f472b6', '#ec4899'] },
  6: { color: '#fbbf24', gradient: ['#fbbf24', '#f59e0b'] },
}

const levelColorTiers: { minLevel: number; gradient: string[] }[] = [
  { minLevel: 1, gradient: ['#41efff', '#615dfa'] },
  { minLevel: 10, gradient: ['#1bc5bd', '#0dceca'] },
  { minLevel: 20, gradient: ['#23d2e2', '#615dfa'] },
  { minLevel: 40, gradient: ['#615dfa', '#4338ca'] },
  { minLevel: 60, gradient: ['#f59e0b', '#d97706'] },
  { minLevel: 80, gradient: ['#ec4899', '#db2777'] },
  { minLevel: 100, gradient: ['#fbbf24', '#f59e0b'] },
]

function getLevelColorTier(level: number) {
  let tier = levelColorTiers[0]
  for (const t of levelColorTiers) {
    if (level >= t.minLevel) tier = t
  }
  return tier
}

/**
 * Build a pointy-top rounded-corner hexagon SVG path starting at the top vertex
 * and winding clockwise (matching Vikinger's XM_Hexagon geometry).
 */
function buildRoundedHexagonPath(cx: number, cy: number, radius: number, cornerRadius: number): string {
  const vertices: Array<{ x: number; y: number }> = []
  for (let i = 0; i < 6; i++) {
    const angle = ((i * 60 - 90) * Math.PI) / 180
    vertices.push({
      x: cx + radius * Math.cos(angle),
      y: cy + radius * Math.sin(angle),
    })
  }

  const cr = Math.min(cornerRadius, radius * 0.45)
  const segments: string[] = []

  for (let i = 0; i < 6; i++) {
    const prev = vertices[(i + 5) % 6]
    const curr = vertices[i]
    const next = vertices[(i + 1) % 6]

    const dxPrev = prev.x - curr.x
    const dyPrev = prev.y - curr.y
    const lenPrev = Math.hypot(dxPrev, dyPrev)

    const dxNext = next.x - curr.x
    const dyNext = next.y - curr.y
    const lenNext = Math.hypot(dxNext, dyNext)

    const p1x = curr.x + (dxPrev / lenPrev) * cr
    const p1y = curr.y + (dyPrev / lenPrev) * cr
    const p2x = curr.x + (dxNext / lenNext) * cr
    const p2y = curr.y + (dyNext / lenNext) * cr

    if (i === 0) {
      segments.push(`M ${p1x.toFixed(2)} ${p1y.toFixed(2)}`)
    } else {
      segments.push(`L ${p1x.toFixed(2)} ${p1y.toFixed(2)}`)
    }
    segments.push(`Q ${curr.x.toFixed(2)} ${curr.y.toFixed(2)} ${p2x.toFixed(2)} ${p2y.toFixed(2)}`)
  }

  segments.push('Z')
  return segments.join(' ')
}

const props = withDefaults(defineProps<{
  src?: string | null
  alt?: string
  fallbackIcon?: string
  size?: 'xs' | 'sm' | 'md' | 'lg' | 'xl' | '2xl' | '3xl' | number
  borderWidth?: number
  borderGradient?: GradientConfig | null
  bgColor?: string
  badgeBgColor?: string
  showBackdrop?: boolean
  progress?: number | null
  grade?: number | null
  showLevel?: boolean
  level?: number | null
  badgePosition?: 'top-right' | 'bottom-right'
  useLevelBasedBorder?: boolean
  useGradeBasedBorder?: boolean
  inactiveSegmentColor?: string
  showOnlineStatus?: boolean
  isOnline?: boolean
  animated?: boolean
  wrapperClass?: string
  levelBadgeClass?: string
  statusClass?: string
  name?: string
  lazy?: boolean
}>(), {
  alt: 'Avatar',
  fallbackIcon: 'mdi:account',
  size: 'md',
  borderWidth: 6,
  borderGradient: () => ({ type: 'linear', angle: 135, colors: ['#41efff', '#615dfa'] }),
  bgColor: '',
  badgeBgColor: '#45437f',
  showBackdrop: true,
  progress: null,
  grade: null,
  showLevel: false,
  level: null,
  badgePosition: 'top-right',
  useLevelBasedBorder: false,
  useGradeBasedBorder: false,
  inactiveSegmentColor: '',
  showOnlineStatus: false,
  isOnline: false,
  animated: false,
  wrapperClass: '',
  levelBadgeClass: '',
  statusClass: '',
  lazy: true,
})

const emit = defineEmits<{
  (e: 'error', event: Event): void
}>()

const uniqueId = useId()

const sizePresets: Record<string, number> = {
  xs: 40,
  sm: 56,
  md: 100,
  lg: 140,
  xl: 180,
  '2xl': 220,
  '3xl': 280,
}

const computedSize = computed(() => {
  if (typeof props.size === 'number') return props.size
  return sizePresets[props.size] || sizePresets.md
})

const computedWidth = computed(() => `${computedSize.value}px`)
const computedHeight = computed(() => `${Math.round(computedSize.value * 1.1)}px`)

const computedBorderWidth = computed(() => {
  return Math.max(4, Math.min(8, props.borderWidth))
})

const activeGradientColors = computed(() => {
  if (props.useGradeBasedBorder && props.grade) {
    const gc = gradeColors[props.grade] || gradeColors[6]
    return gc.gradient
  }
  if (props.useLevelBasedBorder && props.level) {
    return getLevelColorTier(props.level).gradient
  }
  if (props.borderGradient && props.borderGradient.colors.length >= 2) {
    return props.borderGradient.colors.slice(0, 2)
  }
  return ['#41efff', '#615dfa']
})

// Rounded hexagon paths in 100x110 viewBox (center at 50, 55)
const backdropHexPath = buildRoundedHexagonPath(50, 55, 52, 7.5)
const progressHexPath = buildRoundedHexagonPath(50, 55, 45.5, 6.5)
const innerHexPath = buildRoundedHexagonPath(50, 55, 38.5, 5.5)

// Badge rounded hexagon paths in 50x55 viewBox (center at 25, 27.5)
const badgeOuterPath = buildRoundedHexagonPath(25, 27.5, 25, 4)
const badgeInnerPath = buildRoundedHexagonPath(25, 27.5, 19.5, 3.2)

const progressPercent = computed(() => {
  if (typeof props.progress === 'number' && !Number.isNaN(props.progress)) {
    return Math.min(100, Math.max(0, props.progress))
  }
  if (props.useGradeBasedBorder && props.grade) {
    const gradeValue = Math.min(6, Math.max(1, props.grade))
    return (gradeValue / 6) * 100
  }
  return 74
})

const strokeDashOffset = computed(() => {
  return Number((100 - progressPercent.value).toFixed(2))
})

const wrapperStyle = computed(() => ({
  width: computedWidth.value,
  height: computedHeight.value,
}))

const fallbackIconSize = computed(() => `${Math.round(computedSize.value * 0.36)}px`)

const badgeContainerStyle = computed(() => {
  const scale = computedSize.value / 100
  const width = Math.max(20, Math.round(23 * scale))
  return {
    width: `${width}px`,
    height: `${Math.round(width * 1.1)}px`,
  }
})

const badgeTextStyle = computed(() => {
  const scale = computedSize.value / 100
  return {
    fontSize: `${Math.max(9, Math.round(9.5 * scale))}px`,
  }
})

const statusStyle = computed(() => {
  const scale = computedSize.value / 100
  const size = Math.max(10, Math.round(13 * scale))
  return {
    width: `${size}px`,
    height: `${size}px`,
  }
})

const currentSrc = ref<string | null>(props.src || null)
const imageLoadFailed = ref(false)

watch(
  () => props.src,
  (next) => {
    imageLoadFailed.value = false
    currentSrc.value = next || null
  }
)

const imageSrc = computed(() => {
  if (imageLoadFailed.value) return null
  return currentSrc.value
})

const altText = computed(() => {
  if (props.alt !== 'Avatar') return props.alt
  if (props.name) return `Avatar of ${props.name}`
  return 'User avatar'
})

function handleImageError(event: Event) {
  if (currentSrc.value !== DEFAULT_AVATAR) {
    currentSrc.value = DEFAULT_AVATAR
  } else {
    imageLoadFailed.value = true
  }
  emit('error', event)
}
</script>

<style scoped>
.hexagon-wrapper {
  position: relative;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  user-select: none;
}

.hexagon-svg {
  display: block;
  overflow: visible;
  filter: drop-shadow(0 8px 18px rgba(15, 23, 42, 0.14));
}

.hexagon-progress-border {
  transition: stroke-dashoffset 0.55s cubic-bezier(0.4, 0, 0.2, 1), filter 0.3s ease;
}

.hexagon-image {
  transition: opacity 0.25s ease;
}

.hexagon-fallback {
  position: absolute;
  inset: 0;
  display: flex;
  align-items: center;
  justify-content: center;
  color: #94a3b8;
}

.hexagon-level-badge {
  position: absolute;
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 3;
  filter: drop-shadow(0 3px 6px rgba(15, 23, 42, 0.25));
}

.hexagon-level-badge.pos-top-right {
  top: 12%;
  right: 1%;
}

.hexagon-level-badge.pos-bottom-right {
  bottom: 2%;
  right: 2%;
}

.badge-svg {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
}

.badge-text {
  position: relative;
  z-index: 1;
  color: #ffffff;
  font-weight: 800;
  line-height: 1;
}

.hexagon-status {
  position: absolute;
  top: 12%;
  left: 6%;
  border-radius: 9999px;
  border: 2px solid #ffffff;
  z-index: 3;
}

:global(.dark) .hexagon-status {
  border-color: #1d2333;
}

.hexagon-status.online {
  background-color: #1df377;
  box-shadow: 0 0 8px rgba(29, 243, 119, 0.65);
}

.hexagon-status.offline {
  background-color: #94a3b8;
}

.hexagon-wrapper.animated:hover .hexagon-progress-border {
  filter: drop-shadow(0 0 6px rgba(65, 239, 255, 0.65));
}
</style>
