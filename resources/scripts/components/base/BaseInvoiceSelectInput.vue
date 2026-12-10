<script setup lang="ts">
import { computed } from 'vue'
import { invoiceService } from '../../api/services/invoice.service'

interface Props {
  modelValue?: number | null
  disabled?: boolean
}

const props = withDefaults(defineProps<Props>(), {
  modelValue: null,
  disabled: false,
})

const emit = defineEmits<{
  (e: 'update:modelValue', value: number | null): void
}>()

interface InvoiceOption {
  id: number
  invoice_number: string
  customer?: { name?: string } | null
}

const selected = computed<number | null>({
  get: () => props.modelValue,
  set: (value) => emit('update:modelValue', value ? Number(value) : null),
})

/**
 * Invoices that match what was typed. The invoice already chosen is added when
 * it is not on the first page, so its number shows instead of a bare id.
 */
async function searchInvoices(search: string): Promise<InvoiceOption[]> {
  const response = await invoiceService.list({ search, limit: 20 } as never)
  const results = (response.data ?? []) as unknown as InvoiceOption[]

  if (props.modelValue && !results.some((invoice) => invoice.id === props.modelValue)) {
    try {
      const chosen = await invoiceService.get(props.modelValue)
      results.unshift(chosen.data as unknown as InvoiceOption)
    } catch {
      // The invoice is gone; the select simply shows no label.
    }
  }

  return results.map((invoice) => ({
    ...invoice,
    label: invoice.customer?.name
      ? `${invoice.invoice_number} · ${invoice.customer.name}`
      : invoice.invoice_number,
  }))
}
</script>

<template>
  <BaseMultiselect
    v-model="selected"
    v-bind="$attrs"
    track-by="label"
    value-prop="id"
    label="label"
    :filter-results="false"
    resolve-on-load
    :delay="500"
    :searchable="true"
    :options="searchInvoices"
    :placeholder="$t('invoices.link_to_invoice_placeholder')"
    :disabled="disabled"
    can-deselect
    class="w-full"
  />
</template>
