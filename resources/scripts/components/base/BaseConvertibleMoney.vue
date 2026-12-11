<template>
  <div>
    <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
      <div class="w-full min-w-0 sm:flex-1">
        <BaseMoney
          :key="entryCurrency?.id"
          v-model="entryMajor"
          :currency="entryCurrency"
          :disabled="disabled"
          :content-loading="contentLoading"
        />
      </div>
      <div v-if="!contentLoading" class="w-full sm:w-28 sm:shrink-0">
        <BaseMultiselect
          v-model="entryCurrencyId"
          :disabled="disabled"
          :options="currencyOptions"
          :can-deselect="false"
          searchable
          :aria-label="$t('settings.exchange_rate.entry_currency')"
        />
      </div>
    </div>
    <p v-if="isForeign && currency" class="mt-1 text-xs text-muted">
      <template v-if="unavailable">
        {{ $t('settings.exchange_rate.entry_rate_unavailable', { currency: currency.code }) }}
      </template>
      <template v-else>
        = <BaseFormatMoney :amount="model" :currency="currency" />
      </template>
    </p>
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { convertItemPrice } from '@/scripts/features/shared/document-form/use-item-price-conversion'
import { useCompanyStore } from '@/scripts/stores/company.store'
import { useGlobalStore } from '@/scripts/stores/global.store'
import type { Currency } from '@/scripts/types/domain/currency'

/**
 * A money field whose amount can be typed in any currency. `model` stays in
 * minor units of `currency` (the record's own currency, the one it is stored
 * in); picking another currency beside the field converts what is typed into
 * it with the rates the app already uses (`rate` is one unit of `currency` in
 * the company's currency, the pivot every rate points at).
 */
interface Props {
  currency?: Currency | null
  /** One unit of `currency` in the company's currency. */
  rate?: number | string | null
  disabled?: boolean
  contentLoading?: boolean
}

const props = withDefaults(defineProps<Props>(), {
  currency: null,
  rate: null,
  disabled: false,
  contentLoading: false,
})

const model = defineModel<number>({ required: true })

const companyStore = useCompanyStore()
const globalStore = useGlobalStore()

onMounted(() => {
  if (!globalStore.currencies.length) void globalStore.fetchCurrencies()
})

const entryCurrencyId = ref<number | null>(props.currency?.id ?? null)
const entryMinor = ref<number>(model.value ?? 0)
const unavailable = ref(false)
let ticket = 0

const isForeign = computed(
  () => !!props.currency && entryCurrencyId.value !== null && entryCurrencyId.value !== props.currency.id,
)

const entryCurrency = computed<Currency | null>(() => {
  if (!isForeign.value) return props.currency
  return globalStore.currencies.find((c: Currency) => c.id === entryCurrencyId.value) ?? props.currency
})

const currencyOptions = computed(() =>
  globalStore.currencies.map((c: Currency) => ({ value: c.id, label: c.code })),
)

const entryMajor = computed<number>({
  get: () => (isForeign.value ? entryMinor.value : (model.value ?? 0)) / 100,
  set: (value) => {
    const minor = Math.round(Number(value) * 100)

    if (isForeign.value) {
      entryMinor.value = minor
      void convert()
    } else {
      model.value = minor
    }
  },
})

async function convert(): Promise<void> {
  if (!isForeign.value || !props.currency) return

  const mine = ++ticket
  const converted = await convertItemPrice({
    price: entryMinor.value,
    itemCurrencyId: entryCurrencyId.value,
    documentCurrencyId: props.currency.id,
    documentRate: props.rate === null ? null : Number(props.rate),
    companyCurrencyId: companyStore.selectedCompanyCurrency?.id,
  })

  if (mine !== ticket) return

  unavailable.value = converted === null
  if (converted !== null) model.value = converted
}

watch(entryCurrencyId, (id, previous) => {
  if (id === previous) return

  // The typed number stays; only the currency it is in changes.
  const typed = previous !== null && previous === props.currency?.id ? model.value : entryMinor.value

  if (id === props.currency?.id) {
    unavailable.value = false
    model.value = typed
  } else {
    entryMinor.value = typed
    void convert()
  }
})

// A different record currency (new supplier, customer or expense currency) starts over in it.
watch(
  () => props.currency?.id,
  (id) => {
    entryCurrencyId.value = id ?? null
    entryMinor.value = model.value ?? 0
    unavailable.value = false
  },
)

// A rate that arrives late or is edited re-prices what was typed in a foreign currency.
watch(
  () => props.rate,
  () => void convert(),
)
</script>
