<script setup lang="ts">
import { Icon } from '@iconify/vue'

// วงแหวน loading กลางของโปรเจค (แบบเดียวกับหน้าล็อกอิน) ใช้แทนไอคอนหมุนทุกชนิด
// ขนาดคุมด้วย class เช่น w-5 h-5 · ไม่ใส่ = 1em
defineOptions({ inheritAttrs: false })

withDefaults(defineProps<{
  /** brand = ม่วง-ฟ้า · current = สีเดียวกับตัวอักษร ใช้ในปุ่มและบนพื้นสี */
  tone?: 'brand' | 'current'
  loading?: boolean
  /** ไอคอนที่แสดงเมื่อ loading เป็น false */
  icon?: string
}>(), { tone: 'brand', loading: true, icon: undefined })
</script>

<template>
  <span
    v-if="loading"
    :role="$attrs['aria-label'] ? 'img' : undefined"
    :aria-hidden="$attrs['aria-label'] ? undefined : 'true'"
    v-bind="$attrs"
    class="nux-ring"
    :class="{ 'nux-ring--current': tone === 'current' }"
  >
    <span class="nux-ring__track"></span>
    <span class="nux-ring__outer"></span>
    <span class="nux-ring__inner"></span>
  </span>
  <Icon v-else-if="icon" :icon="icon" v-bind="$attrs" />
</template>

<style>
/* :where() = specificity 0 เพื่อให้ utility ของ Tailwind (w-5, absolute, mx-auto) ชนะเสมอ */
:where(.nux-ring) {
  position: relative;
  display: block;
  flex-shrink: 0;
  width: 1em;
  height: 1em;
  container-type: inline-size;
}
/* span แบบ inline ไม่รับ width/height */
.nux-ring.inline {
  display: inline-block;
  vertical-align: middle;
}
.nux-ring > span {
  position: absolute;
  inset: 0;
  box-sizing: border-box;
  border: 2px solid transparent;
  border-width: max(2px, 5cqw);
  border-radius: 9999px;
}
.nux-ring > .nux-ring__track {
  border-color: rgb(97 93 250 / 0.3);
}
.nux-ring > .nux-ring__outer {
  border-top-color: #615dfa;
  border-right-color: #23d2e2;
  animation: nux-ring-spin 1s linear infinite;
}
.nux-ring > .nux-ring__inner {
  inset: max(4px, 10%);
  border-bottom-color: #23d2e2;
  animation: nux-ring-spin 1s linear infinite reverse;
}
.nux-ring--current > .nux-ring__track {
  border-color: currentColor;
  opacity: 0.25;
}
.nux-ring--current > .nux-ring__outer {
  border-top-color: currentColor;
  border-right-color: currentColor;
}
.nux-ring--current > .nux-ring__inner {
  border-bottom-color: currentColor;
}
/* เล็กเกินไป เส้นสองวงจะติดกันเป็นปื้น */
@container (max-width: 27.9px) {
  .nux-ring > .nux-ring__inner {
    display: none;
  }
}
/* หมุนช้าลงแต่ไม่หยุด เพราะถ้าหยุดจะดูเหมือนค้าง */
@media (prefers-reduced-motion: reduce) {
  .nux-ring > span {
    animation-duration: 3s;
  }
}
@keyframes nux-ring-spin {
  to {
    transform: rotate(360deg);
  }
}
</style>
