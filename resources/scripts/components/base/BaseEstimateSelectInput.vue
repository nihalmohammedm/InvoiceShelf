<script setup lang="ts">
import { computed, watch } from 'vue'
import { estimateService } from '../../api/services/estimate.service'
import type { Estimate } from '../../types/domain/estimate'

interface Props {
  modelValue?: number | null
  /** Only this customer's estimates are offered; none are until one is chosen. */
  customerId?: number | null
  disabled?: boolean
}

const props = withDefaults(defineProps<Props>(), {
  modelValue: null,
  customerId: null,
  disabled: false,
})

const emit = defineEmits<{
  (e: 'update:modelValue', value: number | null): void
  (e: 'selected', estimate: Estimate | null): void
}>()

const selected = computed<number | null>({
  get: () => props.modelValue,
  set: (value) => emit('update:modelValue', value ? Number(value) : null),
})

/** An estimate of another customer cannot stay chosen when the customer changes. */
watch(
  () => props.customerId,
  (customerId, previous) => {
    if (previous && customerId !== previous) {
      emit('update:modelValue', null)
    }
  }
)

async function searchEstimates(search: string): Promise<Estimate[]> {
  if (!props.customerId) {
    return []
  }

  const response = await estimateService.list({ search, customer_id: props.customerId, limit: 20 } as never)
  const estimates = response.data

  // The chosen one may be older than the page the list returns.
  if (!search && props.modelValue && !estimates.some((estimate) => estimate.id === props.modelValue)) {
    try {
      estimates.unshift((await estimateService.get(props.modelValue)).data)
    } catch {
      // It may have been deleted since; the others can still be chosen.
    }
  }

  return estimates
}

function onSelect(_value: unknown, option: Estimate | undefined): void {
  emit('selected', option ?? null)
}
</script>

<template>
  <BaseMultiselect
    :key="customerId ?? 'none'"
    v-model="selected"
    v-bind="$attrs"
    track-by="estimate_number"
    value-prop="id"
    label="estimate_number"
    :filter-results="false"
    resolve-on-load
    :delay="500"
    :searchable="true"
    :options="searchEstimates"
    :placeholder="$t('estimates.select_estimate')"
    :disabled="disabled || !customerId"
    can-deselect
    class="w-full"
    @select="onSelect"
  />
</template>
