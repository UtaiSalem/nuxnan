<script setup>
import { computed, toRef } from 'vue';
import { Icon } from '@iconify/vue';

// ✅ Import composable
import { useMemberProgress } from '~/composables/useMemberProgress';

const props = defineProps({
    member: {
      type: Object,
      required: true,
      default: () => ({})
    },
    dataIndex: {
      type: Number,
      default: 0
    },
    isCourseAdmin: {
      type: Boolean,
      default: false
    },
    courseTotalScore: {
      type: Number,
      default: 100
    },
    availableGroups: {
      type: Array,
      default: () => []
    },
    assigningMemberId: {
      type: Number,
      default: null
    },
    isPendingView: {
      type: Boolean,
      default: false
    },
});

const emit = defineEmits([
    'request-unmember-course',
    'view-member',
    'edit-member',
    'assign-group',
    'approve-request',
    'reject-request',
    'unlock-member',
]);

// ✅ ใช้ composable สำหรับ progress calculation
const memberRef = toRef(props, 'member');
const totalScoreRef = computed(() => props.courseTotalScore);
const { 
  percentage, 
  progressStatus, 
  progressColor, 
  statusMessage,
  statusIcon,
  remainingScore,
  remainingPercentage,
  progressBarStyle,
  totalAchievedScore
} = useMemberProgress(memberRef, totalScoreRef);

const showGroupAssign = computed(() => props.availableGroups.length > 0);

// Member display data
const memberDisplayName = computed(() => 
  props.member?.member_name || 
  props.member?.user?.name || 
  props.member?.student?.name || 
  props.member?.name || 
  'Unknown'
);

const memberOrderNumber = computed(() => 
  props.member?.order_number || '#'
);

const memberGroupName = computed(() => 
  props.member?.group?.name || '-'
);

const memberAvatar = computed(() => 
  props.member?.avatar || 
  props.member?.user?.avatar || 
  props.member?.user?.profile_photo_url ||
  '/images/default-avatar.png'
);

const memberCode = computed(() =>
  props.member?.member_code || props.member?.user?.username || ''
);

// Handler functions
const handleUnmember = () => {
  emit('request-unmember-course', {
    memberId: props.member.id,
    memberName: memberDisplayName.value
  });
};

const handleViewMember = () => {
  emit('view-member', props.member);
};

const handleEditMember = () => {
  emit('edit-member', props.member);
};

const handleApprove = () => {
  emit('approve-request', props.member);
};

// Eligibility badge
const eligibilityStatus = computed(() => props.member?.eligibility_status || null)

const eligibilityBadge = computed(() => {
  switch (eligibilityStatus.value) {
    case 'ineligible':
      return { label: 'หมดสิทธิ์สอบ', classes: 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300 border border-red-200 dark:border-red-700', clickable: true }
    case 'at_risk':
      return { label: 'กลุ่มเสี่ยง', classes: 'bg-orange-100 text-orange-700 dark:bg-orange-900/40 dark:text-orange-300 border border-orange-200 dark:border-orange-700', clickable: false }
    case 'unlocked':
      return { label: 'ปลดล็อคแล้ว', classes: 'bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300 border border-blue-200 dark:border-blue-700', clickable: false }
    default:
      return null
  }
})

const handleEligibilityBadgeClick = () => {
  if (eligibilityStatus.value === 'ineligible' && props.isCourseAdmin) {
    emit('unlock-member', props.member)
  }
}

const handleReject = () => {
  emit('reject-request', props.member);
};

</script>

<template>
    <!-- ✅ ใช้ v-if แทน hidden class -->
    <li v-if="props.member?.role !== 3"
        class="group relative bg-white dark:bg-gray-800 hover:bg-gradient-to-br hover:from-white hover:to-indigo-50 dark:hover:from-gray-800 dark:hover:to-gray-700 shadow-lg hover:shadow-xl p-4 rounded-xl w-full mb-3 transition-all duration-300 border border-gray-100 dark:border-gray-700 hover:border-indigo-200 dark:hover:border-indigo-900"
        :aria-label="`Member card for ${memberDisplayName}`"
        role="article">
        
        <!-- Admin Controls - Hover Action Buttons -->
        <div class="absolute top-3 right-3 z-10 opacity-0 group-hover:opacity-100 transition-opacity duration-200" v-if="isCourseAdmin && !isPendingView">
            <div class="flex items-center gap-1 bg-white dark:bg-gray-800 rounded-lg shadow-lg border border-gray-200 dark:border-gray-600 p-1">
                <button
                    @click="handleViewMember"
                    class="min-h-[44px] sm:min-h-0 min-w-[44px] sm:min-w-0 inline-flex items-center justify-center p-1.5 text-gray-500 hover:text-primary-600 hover:bg-primary-50 dark:hover:bg-primary-900/30 rounded-md transition-colors"
                    title="ดูรายละเอียด"
                >
                    <Icon icon="fluent:eye-24-regular" class="w-4 h-4" />
                </button>
                <button
                    @click="handleEditMember"
                    class="min-h-[44px] sm:min-h-0 min-w-[44px] sm:min-w-0 inline-flex items-center justify-center p-1.5 text-gray-500 hover:text-blue-600 hover:bg-blue-50 dark:hover:bg-blue-900/30 rounded-md transition-colors"
                    title="แก้ไข"
                >
                    <Icon icon="fluent:edit-24-regular" class="w-4 h-4" />
                </button>
                <button
                    @click="handleUnmember"
                    class="min-h-[44px] sm:min-h-0 min-w-[44px] sm:min-w-0 inline-flex items-center justify-center p-1.5 text-gray-500 hover:text-red-600 hover:bg-red-50 dark:hover:bg-red-900/30 rounded-md transition-colors"
                    title="ลบสมาชิก"
                >
                    <Icon icon="fluent:delete-24-regular" class="w-4 h-4" />
                </button>
            </div>
        </div>
        
        <!-- Flex Layout สำหรับจัดวาง Member Info และ Progress Bar -->
        <div class="flex flex-col lg:flex-row gap-4 items-start" :class="{'pr-10': isCourseAdmin && !isPendingView}">
            <!-- Member Info -->
            <div class="flex items-center w-full lg:w-72 lg:flex-shrink-0">
                <!-- Avatar with ring -->
                <div class="relative flex-shrink-0">
                    <img 
                        class="w-16 h-16 rounded-full ring-2 transition-all duration-300" 
                        :class="[progressColor.ring, `group-hover:${progressColor.ring}`]"
                        :src="memberAvatar" 
                        :alt="`${memberDisplayName}'s avatar`"
                        loading="lazy"
                    />
                    <!-- Status Badge -->
                    <div 
                        v-if="!isPendingView"
                        class="absolute -bottom-1 -right-1 px-2 py-0.5 rounded-full text-[10px] font-bold text-white shadow-lg"
                        :class="progressColor.bg">
                        {{ percentage }}%
                    </div>
                </div>
                
                <div class="ml-4 min-w-0 flex-1">
                    <!-- Name -->
                    <p :title="memberDisplayName"
                       class="text-gray-900 dark:text-white font-bold tracking-wide text-base leading-snug break-words line-clamp-2">
                        {{ memberDisplayName }}
                    </p>

                    <!-- Eligibility Badge -->
                    <span
                        v-if="eligibilityBadge && !isPendingView"
                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold mt-1 select-none"
                        :class="[eligibilityBadge.classes, eligibilityBadge.clickable && isCourseAdmin ? 'cursor-pointer hover:opacity-80 active:scale-95 transition-all' : '']"
                        :title="eligibilityBadge.clickable && isCourseAdmin ? 'คลิกเพื่อปลดล็อค' : undefined"
                        @click="eligibilityBadge.clickable ? handleEligibilityBadgeClick() : undefined"
                    >
                        <Icon
                            :icon="eligibilityStatus === 'ineligible' ? 'heroicons:x-circle' : eligibilityStatus === 'at_risk' ? 'heroicons:exclamation-triangle' : 'heroicons:lock-open'"
                            class="w-3 h-3"
                        />
                        {{ eligibilityBadge.label }}
                        <Icon v-if="eligibilityBadge.clickable && isCourseAdmin" icon="heroicons:lock-open" class="w-3 h-3 ml-0.5" />
                    </span>

                    <!-- Status Message -->
                    <div class="flex items-center mt-1 mb-2" :class="progressColor.text">
                        <Icon :icon="isPendingView ? 'heroicons:clock' : statusIcon" class="w-4 h-4 mr-1.5" />
                        <span class="text-xs font-semibold">{{ isPendingView ? 'รอการอนุมัติ' : statusMessage }}</span>
                    </div>
                    
                    <!-- Meta Info -->
                    <div class="flex items-center flex-wrap gap-x-3 gap-y-1 text-sm">
                        <!-- Order Number -->
                        <span class="flex items-center transition-colors"
                              :class="memberOrderNumber === '#' ? 'text-orange-500 dark:text-orange-400 font-bold' : 'text-gray-600 dark:text-gray-400 hover:text-indigo-600 dark:hover:text-indigo-400'">
                            <Icon icon="fluent:number-symbol-square-20-filled" class="w-5 h-5 mr-1" />
                            <span class="font-medium">{{ memberOrderNumber }}</span>
                        </span>
                        
                        <!-- Group -->
                        <template v-if="!isPendingView && !member.group && showGroupAssign && isCourseAdmin">
                            <div class="flex items-center gap-1">
                                <Icon icon="heroicons:user-group-solid" class="w-5 h-5 text-gray-400" />
                                <select
                                    :disabled="assigningMemberId === member.id"
                                    class="text-xs border border-gray-300 dark:border-gray-600 rounded-lg px-2 py-1 bg-white dark:bg-gray-700 text-gray-700 dark:text-gray-200 focus:ring-1 focus:ring-blue-500 outline-none disabled:opacity-50"
                                    @change="(e) => { const val = e.target.value; if (val) { emit('assign-group', { memberId: member.id, groupId: Number(val) }); e.target.value = '' } }"
                                >
                                    <option value="">เลือกกลุ่ม...</option>
                                    <option v-for="g in availableGroups" :key="g.id" :value="g.id">{{ g.name }}</option>
                                </select>
                                <Icon v-if="assigningMemberId === member.id" icon="svg-spinners:ring-resize" class="w-4 h-4 text-blue-500" />
                            </div>
                        </template>
                        <span v-else class="flex items-center text-gray-600 dark:text-gray-400 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors">
                            <Icon icon="heroicons:user-group-solid" class="w-5 h-5 mr-1" />
                            <span class="font-medium">{{ memberGroupName }}</span>
                        </span>
                    </div>
                </div>
            </div>
            
            <!-- Pending Approval Actions -->
            <div v-if="isPendingView && isCourseAdmin" class="flex flex-1 items-center gap-2 w-full lg:justify-end">
                <button
                    @click="handleApprove"
                    class="min-h-[44px] sm:min-h-0 flex-1 lg:flex-none flex items-center justify-center gap-2 px-6 py-2 bg-emerald-500 hover:bg-emerald-600 text-white font-bold rounded-lg transition-colors shadow-md shadow-emerald-500/20 active:scale-95"
                >
                    <Icon icon="heroicons:check-circle" class="w-5 h-5" />
                    <span>อนุมัติ</span>
                </button>
                <button
                    @click="handleReject"
                    class="min-h-[44px] sm:min-h-0 flex-1 lg:flex-none flex items-center justify-center gap-2 px-4 sm:px-6 py-2 bg-white dark:bg-gray-800 hover:bg-red-50 dark:hover:bg-red-900/20 text-red-500 border border-red-200 dark:border-red-800 font-bold rounded-lg transition-colors active:scale-95"
                >
                    <Icon icon="heroicons:x-circle" class="w-5 h-5" />
                    <span>ปฏิเสธ</span>
                </button>
            </div>

            <!-- Progress Bar -->
            <div v-if="!isPendingView" class="flex flex-col items-start lg:items-end w-full flex-1">
                <div class="flex items-center justify-between mb-2 w-full">
                    <div class="flex items-center">
                        <Icon icon="heroicons:academic-cap-solid" class="w-5 h-5 text-indigo-500 dark:text-indigo-400 mr-2" />
                        <span class="text-sm font-semibold text-gray-700 dark:text-gray-300">ความคืบหน้า</span>
                    </div>
                    <!-- <span class="text-xs text-gray-500 font-medium">
                        เหลืออีก {{ remainingPercentage }}%
                    </span> -->
                </div>
                
                <div class="relative w-full bg-gray-100 dark:bg-gray-700 rounded-full h-7 overflow-hidden shadow-inner">
                    <!-- Progress Fill with Gradient -->
                    <div 
                        class="h-full text-xs font-bold text-white flex items-center justify-center rounded-full transition-all duration-500 ease-out relative overflow-hidden bg-gradient-to-r"
                        :class="progressColor.gradient"
                        :style="`width: ${percentage}%`"
                        role="progressbar"
                        :aria-valuenow="percentage"
                        aria-valuemin="0"
                        aria-valuemax="100"
                        :aria-label="`Progress: ${percentage}% - ${progressStatus}`">
                        
                        <!-- Shimmer effect -->
                        <div class="absolute inset-0 bg-gradient-to-r from-transparent via-white/30 to-transparent animate-shimmer"></div>
                        
                        <!-- Percentage Text -->
                        <span class="relative z-10 font-bold">{{ percentage }}%</span>
                    </div>
                    
                    <!-- No Score State -->
                    <div v-if="percentage === 0" class="absolute inset-0 flex items-center justify-center">
                        <span class="text-xs font-medium text-gray-500">ยังไม่มีคะแนน</span>
                    </div>
                </div>
                
                <!-- Score Detail -->
                <div class="flex items-center justify-between w-full mt-2 text-xs">
                    <div class="text-gray-500 dark:text-gray-400">
                        <span class="font-medium" :class="progressColor.text">{{ totalAchievedScore }}</span>
                        <span class="mx-1">/</span>
                        <span>{{ courseTotalScore }}</span>
                        <span class="ml-1">คะแนน</span>
                    </div>
                    <!-- <div class="text-gray-400">
                        <span>เหลือ </span>
                        <span class="font-medium">{{ remainingScore }}</span>
                        <span> คะแนน</span>
                    </div> -->
                </div>
            </div>
        </div>
    </li>
</template>

<style scoped>
@keyframes shimmer {
    0% {
        transform: translateX(-100%);
    }
    100% {
        transform: translateX(100%);
    }
}

.animate-shimmer {
    animation: shimmer 2s infinite;
}
</style>
