import { computed, onMounted, ref, type Ref } from 'vue'

export const usePublicLoadRecovery = (error: Ref<any>, refresh: () => Promise<any>) => {
  const isNotFound = computed(() => Number(error.value?.statusCode ?? error.value?.status) === 404)
  const autoRetryPending = ref(!!error.value && !isNotFound.value)

  onMounted(async () => {
    if (!autoRetryPending.value) return
    try {
      await refresh()
    } finally {
      autoRetryPending.value = false
    }
  })

  return { isNotFound, autoRetryPending }
}
