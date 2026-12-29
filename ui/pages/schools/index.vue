<template>
  <div class="max-w-6xl mx-auto px-0 py-6 sm:px-6">
    <div class="text-center py-8">
      <h1 class="text-3xl font-bold mb-2">{{ $t('discoverySchools.title') }}</h1>
      <p class="text-gray-500">{{ $t('discoverySchools.subtitle') }}</p>
    </div>

    <div class="flex flex-wrap gap-3 mb-6 items-end">
      <div class="flex-1 min-w-[200px]">
        <InputText v-model="filters.q" :placeholder="$t('discoverySchools.search_placeholder')" class="w-full" @input="onSearchDebounced" />
      </div>
      <Select v-model="filters.sort" :options="sortOptions" option-label="label" option-value="value" :aria-label="$t('discoverySchools.sort.label')" class="w-full min-h-[44px] items-center sm:min-h-0 sm:w-52" />
    </div>

    <div v-if="autoRetryPending || (pending && !error && !schools.length)" class="text-center py-16 text-gray-400">
      {{ $t('discoverySchools.loading') }}
    </div>

    <PublicLoadError
      v-else-if="error"
      :title="$t('discoverySchools.load_failed')"
      :message="$t('discoverySchools.load_failed_hint')"
      :retry-label="$t('discoverySchools.retry')"
      :loading-label="$t('discoverySchools.loading')"
      :pending="pending"
      @retry="reload"
    />

    <div v-else-if="!schools.length" class="text-center py-16">
      <div class="text-6xl mb-3">🏫</div>
      <div class="text-gray-500">{{ $t('discoverySchools.empty') }}</div>
    </div>

    <div v-else class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
      <SchoolSupportCard v-for="s in schools" :key="s.id" :school="s" />
    </div>

    <Paginator
      v-if="!error && meta && meta.total > (meta.per_page || 12)"
      :first="((meta.current_page || 1) - 1) * (meta.per_page || 12)"
      :rows="meta.per_page || 12"
      :total-records="meta.total"
      @page="onPage"
      class="mt-6"
    />
  </div>
</template>

<script setup lang="ts">
import { computed, reactive, watch } from 'vue'
import { usePublicSchools, type PublicSchoolListParams } from '~/composables/usePublicSchools'
import { usePublicLoadRecovery } from '~/composables/usePublicLoadRecovery'
import SchoolSupportCard from '~/components/discovery/SchoolSupportCard.vue'
import PublicLoadError from '~/components/discovery/PublicLoadError.vue'
import InputText from 'primevue/inputtext'
import Paginator from 'primevue/paginator'
import Select from 'primevue/select'

const { t } = useI18n()
useHead({ title: () => t('discoverySchools.title') })

const filters = reactive<{ q: string; sort: NonNullable<PublicSchoolListParams['sort']>; page: number }>({ q: '', sort: 'recent', page: 1 })
const sortOptions = computed(() => [
  { label: t('discoverySchools.sort.recent'), value: 'recent' },
  { label: t('discoverySchools.sort.most_supported'), value: 'most_supported' },
  { label: t('discoverySchools.sort.most_courses'), value: 'most_courses' },
])

const { list } = usePublicSchools()
const { data, pending, error, refresh } = await useAsyncData(
  'public-schools',
  () => list({ q: filters.q || undefined, sort: filters.sort, page: filters.page }),
)
const { autoRetryPending } = usePublicLoadRecovery(error, refresh)
const schools = computed(() => (error.value ? [] : (data.value?.data || [])))
const meta = computed(() => (error.value ? null : (data.value?.meta || null)))

function reload () {
  return refresh()
}

let searchTimer: any
function onSearchDebounced () {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => { filters.page = 1; reload() }, 300)
}

watch(() => filters.sort, () => { filters.page = 1; reload() })

function onPage (e: any) { filters.page = (e.page || 0) + 1; reload() }
</script>
