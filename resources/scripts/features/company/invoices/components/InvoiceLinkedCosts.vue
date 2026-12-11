<script setup lang="ts">
import { computed } from 'vue'
import { useCompanyStore } from '../../../../stores/company.store'
import type { LinkedCost } from '../../../../types/domain/invoice'

/**
 * The expenses and bills made for an invoice, with what they cost and what is
 * left of the invoice once they are paid for. On the invoice form each one can
 * be added as a line; on the detail page the list is read-only.
 */
interface Props {
  costs: LinkedCost[]
  totalCost: number
  margin: number
  /** Show the "Add as line" button on costs that are not billed yet. */
  addable?: boolean
  /** Show the buttons that attach a cost to the invoice and detach one. */
  manageable?: boolean
}

const props = withDefaults(defineProps<Props>(), { addable: false, manageable: false })

const emit = defineEmits<{
  (e: 'add', cost: LinkedCost): void
  (e: 'link'): void
  (e: 'unlink', cost: LinkedCost): void
}>()

const companyStore = useCompanyStore()
const companyCurrency = computed(() => companyStore.selectedCompanyCurrency)

function costLink(cost: LinkedCost): string {
  return cost.type === 'bill' ? `/admin/bills/${cost.id}/view` : `/admin/expenses/${cost.id}/edit`
}

const hasCosts = computed<boolean>(() => props.costs.length > 0)
const isVisible = computed<boolean>(() => hasCosts.value || props.manageable)
</script>

<template>
  <BaseCard v-if="isVisible" class="mt-6">
    <div class="flex items-center justify-between gap-3 mb-1">
      <h2 class="font-semibold text-section text-heading">{{ $t('invoices.linked_costs') }}</h2>
      <BaseButton v-if="manageable" size="xs" variant="white" type="button" @click="emit('link')">
        <template #left="slotProps">
          <BaseIcon name="LinkIcon" :class="slotProps.class" />
        </template>
        {{ $t('invoices.link_cost_action') }}
      </BaseButton>
    </div>
    <p v-if="!hasCosts" class="py-3 text-sm text-muted">{{ $t('invoices.linked_costs_empty') }}</p>
    <p v-if="addable" class="mb-2 text-sm text-muted">{{ $t('invoices.linked_costs_help') }}</p>

    <div class="divide-y divide-line-light">
      <div
        v-for="cost in costs"
        :key="`${cost.type}-${cost.id}`"
        class="flex items-center justify-between gap-4 py-3 text-sm"
      >
        <div class="min-w-0">
          <router-link :to="costLink(cost)" class="font-medium text-primary-600 hover:text-primary-700">
            {{ cost.label || (cost.type === 'bill' ? $t('invoices.linked_cost_bill') : $t('invoices.linked_cost_expense')) }}
          </router-link>
          <span class="block mt-0.5 text-xs text-muted">
            {{ cost.type === 'bill' ? $t('invoices.linked_cost_bill') : $t('invoices.linked_cost_expense') }}
            <template v-if="cost.date"> · {{ cost.date }}</template>
          </span>
        </div>

        <div class="flex items-center gap-3">
          <BaseFormatMoney :amount="cost.base_amount" :currency="companyCurrency" class="font-medium text-heading" />

          <span
            v-if="cost.billed"
            class="inline-block px-2 py-0.5 text-xs font-medium rounded-md bg-status-green-bg text-status-green whitespace-nowrap"
          >
            {{ $t('invoices.linked_cost_billed') }}
          </span>
          <BaseButton
            v-else-if="manageable"
            size="xs"
            variant="white"
            type="button"
            @click="emit('unlink', cost)"
          >
            {{ $t('invoices.linked_cost_unlink') }}
          </BaseButton>
          <BaseButton v-else-if="addable" size="xs" variant="white" type="button" @click="emit('add', cost)">
            <template #left="slotProps">
              <BaseIcon name="PlusIcon" :class="slotProps.class" />
            </template>
            {{ $t('invoices.linked_cost_add') }}
          </BaseButton>
        </div>
      </div>
    </div>

    <div v-if="hasCosts" class="flex flex-col gap-1 pt-3 mt-1 text-sm border-t border-line-light">
      <div class="flex items-center justify-between">
        <span class="text-muted">{{ $t('invoices.linked_costs_total') }}</span>
        <BaseFormatMoney :amount="totalCost" :currency="companyCurrency" class="font-medium text-heading" />
      </div>
      <div class="flex items-center justify-between">
        <span class="text-muted">{{ $t('invoices.linked_costs_margin') }}</span>
        <BaseFormatMoney :amount="margin" :currency="companyCurrency" class="font-semibold text-heading" />
      </div>
    </div>
  </BaseCard>
</template>
