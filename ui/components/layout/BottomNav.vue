<script setup>
import { Icon } from '@iconify/vue'
const route = useRoute()

const navigation = [
  { 
    name: 'ฟีดข่าว', 
    href: '/play/newsfeed', 
    icon: 'fluent:chat-bubbles-question-24-regular', 
    activeIcon: 'fluent:chat-bubbles-question-24-filled' 
  },
  { 
    name: 'โรงเรียน', 
    href: '/academies', 
    icon: 'mdi:school-outline', 
    activeIcon: 'mdi:school' 
  },
  { 
    name: 'คอร์สเรียน', 
    href: '/Learn/Courses', 
    icon: 'fluent:book-24-regular', 
    activeIcon: 'fluent:book-24-filled' 
  },
  { 
    name: 'รายได้', 
    href: '/Earn/points',
    icon: 'fluent:wallet-24-regular', 
    activeIcon: 'fluent:wallet-24-filled' 
  },
  { 
    name: 'แดชบอร์ด', 
    href: '/dashboard', 
    icon: 'fluent:grid-24-regular', 
    activeIcon: 'fluent:grid-24-filled' 
  },
]
</script>

<template>
  <!-- z-40 ไม่ใช่ z-50: แถบเมนูล่างคือ "โครงของแอป" ต้องอยู่ใต้ overlay ชั่วคราว
       โมดัลทั้งเรพใช้ `fixed inset-0 z-50` ถ้าแถบนี้เป็น z-50 เท่ากันและถูกวาดทีหลัง
       ปุ่มท้ายโมดัลบนจอมือถือจะถูกทับจนกดไม่ได้ (แถบข้าง/ลิ้นชักของ layout ก็เป็น z-40 อยู่แล้ว) -->
  <div data-bottom-nav class="fixed bottom-0 left-0 right-0 z-40 bg-white dark:bg-vikinger-dark-100 border-t border-gray-200 dark:border-vikinger-dark-50/30 lg:hidden pb-safe">
    <div class="flex items-center justify-around h-16 px-1">
      <NuxtLink
        v-for="item in navigation"
        :key="item.href"
        :to="item.href"
        class="flex flex-col items-center justify-center w-full h-full gap-0.5 transition-colors relative group py-1"
        :class="route.path.startsWith(item.href) ? 'text-vikinger-purple dark:text-vikinger-cyan' : 'text-gray-500 dark:text-gray-400 hover:text-vikinger-purple dark:hover:text-vikinger-cyan'"
      >
        <div class="relative">
           <Icon :icon="route.path.startsWith(item.href) ? item.activeIcon : item.icon" class="w-6 h-6" />
        </div>
        <span class="text-[10px] font-medium truncate max-w-[64px] leading-tight">{{ item.name }}</span>
      </NuxtLink>
    </div>
  </div>
</template>

<style scoped>
.pb-safe {
  padding-bottom: env(safe-area-inset-bottom);
}
</style>
