<template>
  <div>
    <BaseMoney
      :key="entryCurrency?.id ?? 'default'"
      v-model="price"
      :invalid="invalid || unavailable"
      :content-loading="loading"
      :currency="entryCurrency"
      :aria-label="$t('invoices.item.price')"
    />

    <div v-if="!loading" class="flex flex-wrap items-center gap-x-2 mt-1 text-xs text-muted">
      <!-- A native select: compact on every line, searchable by typing, and the phone's own picker -->
      <select
        v-model="currencyId"
        class="w-auto py-0.5 ps-1 pe-6 text-xs bg-transparent border-0 rounded-md cursor-pointer text-muted hover:text-heading focus:outline-hidden focus:ring-2 focus:ring-focus"
        :aria-label="$t('settings.exchange_rate.entry_currency')"
      >
        <option
          v-for="option in options"
          :key="option.id"
          :value="option.id"
          class="bg-surface text-heading"
        >
          {{ option.code }}
        </option>
      </select>

      <span v-if="converted !== null && documentCurrency">
        = <BaseFormatMoney :amount="converted" :currency="documentCurrency" />
      </span>
    </div>

    <p v-if="unavailable && documentCurrency" class="mt-1 text-xs text-danger" role="alert">
      {{ $t('settings.exchange_rate.entry_rate_unavailable', { currency: documentCurrency.code }) }}
    </p>
  </div>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useCompanyStore } from '../../../stores/company.store'
import { useGlobalStore } from '../../../stores/global.store'
import type { Currency } from '../../../types/domain/currency'

/** A line's unit price, typed in any currency, with what it comes to in the document's. */
interface Props {
  documentCurrency: Currency | null
  /** The price in the document's currency, in minor units; null when it was typed in that. */
  converted: number | null
  /** No rate is known for the chosen currency, so there is no price yet. */
  unavailable: boolean
  invalid?: boolean
  loading?: boolean
}

const props = withDefaults(defineProps<Props>(), { invalid: false, loading: false })

/** The typed amount, in major units. */
const price = defineModel<number>('price', { required: true })
const currencyId = defineModel<number | null>('currencyId', { required: true })

const companyStore = useCompanyStore()
const globalStore = useGlobalStore()

const entryCurrency = computed<Currency | null>(
  () =>
    [props.documentCurrency, companyStore.selectedCompanyCurrency, ...globalStore.currencies].find(
      (currency) => currency?.id === currencyId.value,
    ) ?? props.documentCurrency,
)

// The company's and the customer's currency first, then the rest by code.
const options = computed<Currency[]>(() => {
  const first = [companyStore.selectedCompanyCurrency, props.documentCurrency].filter(
    (currency): currency is Currency => !!currency?.id,
  )
  const rest = [...globalStore.currencies].sort((a, b) => a.code.localeCompare(b.code))

  return [...new Map([...first, ...rest].map((currency) => [currency.id, currency])).values()]
})
</script>
