<template>
  <form @submit.prevent="handleSubmit" class="space-y-6 w-full">
    <!-- Step 1: Referral Code Input -->
    <div v-if="!referralCodeValidated" class="space-y-4">
      <div class="text-center mb-4">
        <h3 class="text-lg font-bold text-gray-800 mb-2">{{ $t('auth.referralCodeRequired') }}</h3>
        <p class="text-sm text-gray-600">{{ $t('auth.enterReferralCode') }}</p>
      </div>

      <InputText
        v-model="referralCode"
        :placeholder="$t('auth.referralCodePlaceholder')"
        :label="$t('auth.referralCode')"
        id="referral-code"
        name="referral_code"
        autocomplete="off"
        :disabled="validatingReferralCode"
        maxlength="8"
      />

      <div v-if="referralError" class="text-red-500 text-sm text-center font-medium">
        {{ referralError }}
      </div>

      <div v-if="referralSuccess" class="text-green-500 text-sm text-center font-medium">
        {{ referralSuccess }}
      </div>

      <!-- Display referrer information when found -->
      <div v-if="referrerInfo && !referralCodeValidated" class="bg-blue-50 border border-blue-200 rounded-lg p-4">
        <div class="flex items-center space-x-3">
          <img 
            :src="getAvatarUrl(referrerInfo?.avatar)" 
            :alt="referrerInfo?.username"
            class="w-12 h-12 rounded-full object-cover"
          />
          <div class="flex-1">
            <p class="text-sm font-bold text-gray-800">Referrer Found!</p>
            <p class="text-sm text-gray-600">{{ referrerInfo.username }}</p>
            <p class="text-xs text-gray-500">Code: {{ referrerInfo.personal_code }}</p>
          </div>
        </div>
      </div>

      <AppButton
        type="button"
        :text="validatingReferralCode ? $t('common.loading') : $t('common.next')"
        variant="secondary"
        :disabled="!referralCode || validatingReferralCode || !!referralError || !referralSuccess"
        @click="continueToRegistration"
      />

      <div class="relative my-4">
        <div class="absolute inset-0 flex items-center">
          <div class="w-full border-t border-gray-200"></div>
        </div>
        <div class="relative flex justify-center text-sm">
          <span class="px-2 bg-white text-gray-500 font-bold">{{ $t('auth.or').toUpperCase() }}</span>
        </div>
      </div>

      <AppButton
        type="button"
        :text="$t('auth.noReferrer')"
        variant="warning"
        @click="useAdminReferralCode"
        :disabled="validatingReferralCode"
      />
    </div>

    <!-- Step 2: Registration Form (shown after referral code is validated) -->
    <div v-else class="space-y-4">
      <!-- Display referrer information in registration form -->
      <div v-if="referrerInfo" class="bg-blue-50 border border-blue-200 rounded-lg p-4">
        <div class="flex items-center justify-between gap-2">
          <div class="flex min-w-0 flex-1 items-center space-x-3">
            <img
              :src="getAvatarUrl(referrerInfo?.avatar)"
              :alt="referrerInfo?.username"
              class="w-12 h-12 flex-shrink-0 rounded-full object-cover"
            />
            <div class="min-w-0 flex-1">
              <p class="text-sm font-bold text-gray-800">Referrer Found!</p>
              <p class="text-sm text-gray-600 break-words">{{ referrerInfo.username }}</p>
              <p class="text-xs text-gray-500 break-words">Code: {{ referrerInfo.personal_code }}</p>
            </div>
          </div>
          <button
            type="button"
            @click="resetReferralCode"
            class="inline-flex min-h-[44px] flex-shrink-0 items-center whitespace-nowrap px-2 text-xs text-blue-600 underline hover:text-blue-800 sm:min-h-0 sm:px-0"
          >
            {{ $t('common.edit') }}
          </button>
        </div>
      </div>
      
      <!-- Admin code verified message (when no referrer info) -->
      <div v-else class="bg-green-50 border border-green-200 rounded-lg p-3 mb-4">
        <div class="flex items-center justify-between gap-2">
          <p class="min-w-0 flex-1 text-sm text-green-800 break-words">
            <span class="font-bold">✓ Admin Referral Code Verified</span>
          </p>
          <button
            type="button"
            @click="resetReferralCode"
            class="inline-flex min-h-[44px] flex-shrink-0 items-center whitespace-nowrap px-2 text-xs text-green-600 underline hover:text-green-800 sm:min-h-0 sm:px-0"
          >
            Change
          </button>
        </div>
      </div>

      <InputText
        v-model="form.email"
        type="email"
        :placeholder="$t('auth.email')"
        :label="$t('auth.email')"
        id="register-email"
        name="email"
        autocomplete="email"
      />
      <InputText
        v-model="form.username"
        :placeholder="$t('auth.username')"
        :label="$t('auth.username')"
        id="register-username"
        name="username"
        autocomplete="username"
      />
      <InputText
        v-model="form.password"
        type="password"
        :placeholder="$t('auth.password')"
        :label="$t('auth.password')"
        id="register-password"
        name="password"
        autocomplete="new-password"
      />
      <InputText
        v-model="form.password_confirmation"
        type="password"
        :placeholder="$t('auth.confirmPassword')"
        :label="$t('auth.confirmPassword')"
        id="register-password-confirmation"
        name="password_confirmation"
        autocomplete="new-password"
      />


      <div
        v-if="success"
        class="rounded-lg border border-green-200 bg-green-50 p-3 text-center sm:p-4"
      >
        <p class="text-sm font-medium text-green-700 break-words sm:text-base">{{ success }}</p>
        <NuxtLink
          v-if="registered"
          :to="authLink(route.query.return, 'login')"
          class="mt-2 inline-flex min-h-[44px] items-center justify-center px-3 text-sm font-semibold text-green-800 underline sm:mt-3"
        >
          ไปหน้าเข้าสู่ระบบ
        </NuxtLink>
      </div>

      <AppButton
        type="submit"
        :text="loading ? $t('common.loading') : $t('auth.registerTitle')"
        variant="gradient"
        :disabled="loading || registered"
      />

      <div class="relative my-4">
        <div class="absolute inset-0 flex items-center">
          <div class="w-full border-t border-gray-200"></div>
        </div>
        <div class="relative flex justify-center text-sm">
          <span class="px-2 bg-white text-gray-500 font-bold">{{ $t('auth.or').toUpperCase() }}</span>
        </div>
      </div>

      <AppButton
        type="button"
        :text="$t('auth.signInWithGoogle')"
        variant="google"
        @click="handleGoogleRegister"
      />

      <p class="text-xs text-center text-gray-500 font-medium leading-relaxed">
        If you have any problems, <a href="#" class="text-vikinger-blue font-bold">contact us</a>!
      </p>
    </div>
  </form>
</template>

<script setup lang="ts">
import InputText from '../atoms/InputText.vue'
import AppButton from '../atoms/Button.vue'
import Checkbox from '../atoms/Checkbox.vue'
import { authLink, saveOAuthReturn } from '~/utils/authReturn'

const props = defineProps<{
  initialCode?: string
}>()

const route = useRoute()
const authStore = useAuthStore()
const config = useRuntimeConfig()

// Referral code state
const referralCode = ref(props.initialCode || '')
const referralCodeValidated = ref(false)
const validatingReferralCode = ref(false)
const referralError = ref('')
const referralSuccess = ref('')
const referrerInfo = ref<{
  username: string
  personal_code: string
  avatar: string
} | null>(null)

// Auto-validate on mount if initialCode is provided and valid
onMounted(() => {
  if (props.initialCode && props.initialCode.length === 8 && /^\d{8}$/.test(props.initialCode)) {
    validateReferralCode()
  }
})

// Helper function to get full avatar URL
const getAvatarUrl = (avatar: string | undefined) => {
  if (!avatar) {
    // Return default UI Avatars if no avatar provided
    return 'https://ui-avatars.com/api/?name=User&color=7F9CF5&background=EBF4FF'
  }
  
  if (avatar.startsWith('http')) {
    return avatar // Already a full URL (e.g., UI Avatars or Google profile)
  }
  
  // Prepend backend URL for Laravel storage paths
  return `${useRuntimeConfig().public.apiBase}${avatar}`
}

// Registration form state
const form = reactive({
  name: '',
  email: '',
  username: '',
  password: '',
  password_confirmation: '',
  newsletter: true,
})

const loading = ref(false)
const error = ref('')
const success = ref('')
const registered = ref(false)

// Watch referral code input - auto-validate when 8 digits entered
watch(referralCode, (newValue) => {
  // Clear previous states when user types
  referralError.value = ''
  referrerInfo.value = null
  
  // Auto-validate when exactly 8 digits are entered
  if (newValue.length === 8 && /^\d{8}$/.test(newValue)) {
    validateReferralCode()
  } else if (newValue.length > 8) {
    referralError.value = 'Referral code must be exactly 8 digits'
  }
})

// Validate referral code
const validateReferralCode = async () => {
  if (!referralCode.value) {
    referralError.value = 'Please enter a referral code'
    return
  }

  if (referralCode.value.length !== 8) {
    referralError.value = 'Referral code must be exactly 8 digits'
    return
  }

  validatingReferralCode.value = true
  referralError.value = ''
  referralSuccess.value = ''
  referrerInfo.value = null

  try {
    const response = await $fetch(`${config.public.apiBase}/api/validate-referral-code`, {
      method: 'POST',
      body: {
        reference_code: referralCode.value,
      },
    }) as {
      success: boolean
      message: string
      is_admin?: boolean
      referrer?: {
        username: string
        personal_code: string
        avatar?: string
      }
    }

    if (response.success) {
      if (response.is_admin) {
        referralSuccess.value = 'Admin referral code verified!'
      } else if (response.referrer) {
        // Store referrer information
        referrerInfo.value = {
          username: response.referrer.username,
          personal_code: response.referrer.personal_code,
          avatar: response.referrer.avatar || `https://ui-avatars.com/api/?name=${encodeURIComponent(response.referrer.username)}&color=7F9CF5&background=EBF4FF`,
        }
        referralSuccess.value = `Referral code verified! Referred by: ${response.referrer.username}`
      }
      
      // Auto-advance to registration form after successful validation
      setTimeout(() => {
        referralCodeValidated.value = true
      }, 800) // Small delay to show success message briefly
    }
  } catch (e: any) {
    console.error('Referral code validation failed', e)
    referralError.value = e.data?.message || 'ผู้ใช้รหัสนี้ไม่มีอยู่ กรุณาตรวจสอบรหัสอ้างอิงและผู้แนะนำ'
    referrerInfo.value = null
  } finally {
    validatingReferralCode.value = false
  }
}

// Manual continue after validation
const continueToRegistration = () => {
  if (referralSuccess.value) {
    referralCodeValidated.value = true
  }
}

// Use admin referral code (no referrer)
const useAdminReferralCode = () => {
  referralCode.value = '11111111' // Padded to 8 digits to trigger auto-validation
  // Auto-validation will trigger via the watcher
}

// Reset referral code (go back to step 1)
const resetReferralCode = () => {
  referralCodeValidated.value = false
  referralCode.value = ''
  referralError.value = ''
  referralSuccess.value = ''
  referrerInfo.value = null
}

// Handle regular registration
const handleSubmit = async () => {
  // Validation
  if (!form.email || !form.username || !form.password || !form.password_confirmation) {
    error.value = 'Please fill in all required fields'
    return
  }

  // Email validation
  const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/
  if (!emailRegex.test(form.email)) {
    error.value = 'Please enter a valid email address'
    return
  }

  // Username validation
  form.username = form.username.trim().replace(/\s+/g, ' ')
  const nameRegex = /^[\u0E00-\u0E7Fa-zA-Z0-9]+(?: [\u0E00-\u0E7Fa-zA-Z0-9]+)*$/
  if (form.username.length < 3) {
    error.value = 'ชื่อต้องมีอย่างน้อย 3 ตัวอักษร'
    return
  }
  if (!nameRegex.test(form.username)) {
    error.value = 'ชื่อใช้ได้เฉพาะตัวอักษร ตัวเลข และเว้นวรรค (ห้ามอักขระพิเศษ)'
    return
  }

  // Password validation
  if (form.password.length < 8) {
    error.value = 'Password must be at least 8 characters'
    return
  }

  // Validate password confirmation
  if (form.password !== form.password_confirmation) {
    error.value = 'Passwords do not match'
    return
  }

  loading.value = true
  error.value = ''
  success.value = ''

  try {
    // Register with the new JWT auth system including reference_code
    const response = await authStore.register({
      username: form.username,
      email: form.email,
      password: form.password,
      password_confirmation: form.password_confirmation,
      reference_code: referralCode.value,
    })

    // บัญชีใหม่ต้องรอผู้ดูแลอนุมัติก่อน จึงไม่มี token และไม่พาเข้าแอป
    // (ถ้าพาเข้าไปจะเจอ 403 จาก middleware `verified` เกือบทุกหน้า)
    success.value = response?.message || 'สมัครสมาชิกสำเร็จ บัญชีของคุณรอการอนุมัติจากผู้ดูแล'
    registered.value = true
    loading.value = false
  } catch (e: any) {
    console.error('Registration failed', e)
    error.value = e.message || e.data?.message || 'Registration failed. Please try again.'
    loading.value = false
    authStore.isLoginTransitioning = false
  }
}

// Handle Google registration
const handleGoogleRegister = () => {
  saveOAuthReturn(route.query.return)
  // Pass referral code to OAuth flow
  window.location.href = `${config.public.apiBase}/auth/google/redirect?reference_code=${referralCode.value}`
}
</script>
