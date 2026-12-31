<script setup lang="ts">
import SupportDonationModal from './SupportDonationModal.vue'
defineProps<{ visible: boolean; academyId: number; academyName: string; balance?: number; initialType?: 'point' | 'cash' | 'wallet' }>()
defineEmits<{ 'update:visible': [boolean]; donated: [unknown] }>()
</script>
<template>
  <SupportDonationModal :visible="visible" scope="academy" :target-id="academyId" :target-name="academyName" :balance="balance" :initial-type="initialType" @update:visible="$emit('update:visible', $event)" @donated="$emit('donated', $event)" />
</template>
