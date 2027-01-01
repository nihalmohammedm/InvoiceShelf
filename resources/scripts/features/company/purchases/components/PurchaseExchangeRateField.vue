<template>
  <PurchaseField
    :label="$t('purchases.exchange_rate')"
    name="exchange_rate"
    required
  >
    <BaseInput
      v-model.number="rate"
      type="number"
      min="0.000001"
      step="0.000001"
      required
      :addon="foreign && currency ? `1 ${currency.code} =` : undefined"
      :disabled="disabled || !foreign || fetching"
    >
      <template #right>
        <span class="text-muted sm:text-sm">{{ companyCurrency?.code }}</span>
      </template>
    </BaseInput>
    <p
      v-if="warning"
      role="alert"
      class="mt-1.5 text-xs text-alert-warning-text"
    >
      {{ warning }}
    </p>
    <p v-if="foreign && help" class="mt-1.5 text-xs text-muted">{{ help }}</p>
    <button
      v-if="foreign && !disabled"
      type="button"
      class="mt-1.5 w-full text-start text-xs font-medium text-primary-600 hover:text-primary-700 disabled:opacity-60"
      :disabled="fetching"
      @click="refresh"
    >
      {{ $t('purchases.use_current_rate') }}
    </button>
  </PurchaseField>
</template>

<script setup lang="ts">
/**
 * What one unit of the document's currency is worth in the company's. Picking
 * a currency fetches its rate; when none can be had the field is emptied, so
 * the amount is never stored one to one by accident.
 */
import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useCompanyStore } from '@/scripts/stores/company.store'
import PurchaseField from './PurchaseField.vue'
import { exchangeRateFor } from '../helpers'

const props = withDefaults(
  defineProps<{
    currencyId: number | null
    currencies: { id: number; code: string }[]
    /** A saved document keeps its rate when the form opens. */
    saved?: boolean
    disabled?: boolean
    /** How this form uses the rate, when that is not obvious. */
    help?: string
  }>(),
  { saved: false, disabled: false, help: '' },
)
const rate = defineModel<number | string | null>({ required: true })

const { t } = useI18n()
const company = useCompanyStore()
const fetching = ref(false)
const notFound = ref(false)

const companyCurrency = computed(() => company.selectedCompanyCurrency)
const currency = computed(() => props.currencies.find((c) => c.id === props.currencyId))
const foreign = computed(
  () => !!props.currencyId && props.currencyId !== companyCurrency.value?.id,
)
const warning = computed<string>(() => {
  if (!foreign.value || fetching.value || props.disabled) return ''
  const names = { currency: currency.value?.code ?? '', company: companyCurrency.value?.code ?? '' }
  if (Number(rate.value) === 1) return t('purchases.rate_is_one', names)
  return notFound.value && !rate.value ? t('purchases.rate_not_found', names) : ''
})

async function lookUp(keepWhenMissing: boolean): Promise<void> {
  const currencyId = props.currencyId
  fetching.value = true
  // Saving before the answer arrives must not store the previous currency's rate.
  if (!keepWhenMissing) rate.value = null
  const found = await exchangeRateFor(currencyId)
  // A newer choice of currency has its own lookup under way.
  if (currencyId !== props.currencyId) return
  fetching.value = false
  notFound.value = found === null
  if (found !== null) rate.value = found
}

const refresh = () => lookUp(true)

watch(
  () => props.currencyId,
  () => {
    if (!props.disabled) lookUp(false)
  },
)
onMounted(() => {
  if (!props.saved && !props.disabled) lookUp(false)
})
</script>
