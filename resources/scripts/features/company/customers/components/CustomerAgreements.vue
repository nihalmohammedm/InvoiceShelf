<script setup lang="ts">
import { ref, watch } from 'vue'
import { agreementService } from '../../../../api/services/agreement.service'
import { useUserStore } from '../../../../stores/user.store'
import { ABILITIES } from '../../../../config/abilities'
import type { Agreement } from '../../../../types/domain/agreement'

interface Props {
  customerId: number
}

const props = defineProps<Props>()

const userStore = useUserStore()

const agreements = ref<Agreement[]>([])
const isLoading = ref<boolean>(true)

async function load(): Promise<void> {
  isLoading.value = true

  try {
    agreements.value = (await agreementService.list({ customer_id: props.customerId, limit: 'all' })).data
  } catch {
    agreements.value = []
  } finally {
    isLoading.value = false
  }
}

watch(() => props.customerId, load, { immediate: true })
</script>

<template>
  <div>
    <div class="flex justify-end mb-4">
      <BaseButton
        v-if="userStore.hasAbilities(ABILITIES.CREATE_AGREEMENT)"
        @click="$router.push({ path: '/admin/agreements/create', query: { customer: customerId } })"
      >
        <template #left="slotProps">
          <BaseIcon name="PlusIcon" :class="slotProps.class" />
        </template>
        {{ $t('agreements.add_agreement') }}
      </BaseButton>
    </div>

    <div v-if="isLoading" class="text-muted">{{ $t('general.loading') }}</div>

    <p v-else-if="!agreements.length" class="text-muted">{{ $t('agreements.customer_none') }}</p>

    <ul v-else class="divide-y divide-line-light">
      <li v-for="agreement in agreements" :key="agreement.id">
        <router-link
          :to="`/admin/agreements/${agreement.id}/view`"
          class="flex items-center justify-between gap-4 py-3 hover:bg-hover"
        >
          <span class="min-w-0">
            <span class="block font-medium truncate text-heading">{{ agreement.title }}</span>
            <span class="block text-sm text-muted">
              {{ agreement.agreement_number }} · {{ agreement.start_date }}<template v-if="agreement.end_date"> – {{ agreement.end_date }}</template>
            </span>
          </span>
          <span class="text-sm shrink-0 text-body">{{ $t(`agreements.statuses.${agreement.status}`) }}</span>
        </router-link>
      </li>
    </ul>
  </div>
</template>
