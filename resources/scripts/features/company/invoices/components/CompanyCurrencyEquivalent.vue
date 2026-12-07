<template>
  <span v-if="show" class="block text-xs font-normal text-muted">
    ≈ <BaseFormatMoney :amount="amount" :currency="companyCurrency" />
  </span>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useCompanyStore } from '../../../../stores/company.store'

/**
 * The company-currency value of an amount on a document issued in another
 * currency, in small grey type beneath the document's own amount. Renders
 * nothing when the document is in the company's currency.
 */
interface Props {
  /** The `base_*` amount, already in the company's currency. */
  amount: number | null | undefined
  currencyId: number | null | undefined
}

const props = defineProps<Props>()

const companyStore = useCompanyStore()
const companyCurrency = computed(() => companyStore.selectedCompanyCurrency)

const show = computed<boolean>(() => {
  return (
    props.amount != null &&
    !!props.currencyId &&
    !!companyCurrency.value &&
    props.currencyId !== companyCurrency.value.id
  )
})
</script>
