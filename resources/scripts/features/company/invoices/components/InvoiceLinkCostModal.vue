<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { expenseService } from '../../../../api/services/expense.service'
import { invoiceService } from '../../../../api/services/invoice.service'
import { purchaseService } from '../../../../api/services/purchase.service'
import { useCompanyStore } from '../../../../stores/company.store'
import { useNotificationStore } from '../../../../stores/notification.store'
import { debouncedWatch } from '@vueuse/core'
import LoadingIcon from '@/scripts/components/icons/LoadingIcon.vue'

/**
 * Attach an existing expense or bill to the invoice: the costs that no invoice
 * claims yet, searchable by number or note.
 */
interface Props {
  show: boolean
  invoiceId: number
}

const props = defineProps<Props>()

const emit = defineEmits<{
  (e: 'close'): void
  (e: 'linked'): void
}>()

interface Candidate {
  id: number
  label: string
  date: string
  amount: number
}

const { t } = useI18n()
const companyStore = useCompanyStore()
const notificationStore = useNotificationStore()
const companyCurrency = computed(() => companyStore.selectedCompanyCurrency)

const type = ref<'expense' | 'bill'>('expense')
const search = ref<string>('')
const candidates = ref<Candidate[]>([])
const isLoading = ref<boolean>(false)
const linkingId = ref<number | null>(null)

async function load(): Promise<void> {
  isLoading.value = true

  try {
    if (type.value === 'expense') {
      const response = await expenseService.list({ unlinked: 1, search: search.value || undefined, limit: 20 } as never)

      candidates.value = (response.data ?? []).map((expense) => ({
        id: expense.id,
        label: expense.expense_number || expense.notes || t('invoices.linked_cost_expense'),
        date: expense.formatted_expense_date,
        amount: expense.base_amount,
      }))
    } else {
      const response = await purchaseService.list('bills', { unlinked: 1, search: search.value || undefined, limit: 20 })

      candidates.value = (response.data ?? []).map((bill) => {
        const row = bill as unknown as Record<string, unknown>

        return {
          id: bill.id,
          label: String(row.number ?? t('invoices.linked_cost_bill')),
          date: String(row.document_date ?? ''),
          amount: Number(row.base_total ?? 0),
        }
      })
    }
  } finally {
    isLoading.value = false
  }
}

watch(
  () => props.show,
  (open) => {
    if (open) {
      search.value = ''
      void load()
    }
  },
)

watch(type, () => void load())
debouncedWatch(search, () => void load(), { debounce: 400 })

async function link(candidate: Candidate): Promise<void> {
  linkingId.value = candidate.id

  try {
    await invoiceService.linkCost(props.invoiceId, { type: type.value, id: candidate.id })
    notificationStore.showNotification({ type: 'success', message: t('invoices.linked_cost_linked') })
    emit('linked')
    candidates.value = candidates.value.filter((row) => row.id !== candidate.id)
  } finally {
    linkingId.value = null
  }
}
</script>

<template>
  <BaseModal :show="show" closable @close="emit('close')">
    <template #header>{{ $t('invoices.link_cost_title') }}</template>

    <div class="px-4 py-4 space-y-4 md:px-8 md:py-6">
      <div class="flex gap-2">
        <BaseButton size="sm" type="button" :variant="type === 'expense' ? 'primary' : 'white'" @click="type = 'expense'">
          {{ $t('invoices.linked_cost_expense') }}
        </BaseButton>
        <BaseButton size="sm" type="button" :variant="type === 'bill' ? 'primary' : 'white'" @click="type = 'bill'">
          {{ $t('invoices.linked_cost_bill') }}
        </BaseButton>
      </div>

      <BaseInput v-model="search" :placeholder="$t('general.search')" />

      <div v-if="isLoading" class="flex justify-center py-8">
        <LoadingIcon class="h-6 animate-spin text-primary-400" />
      </div>

      <p v-else-if="!candidates.length" class="py-6 text-sm text-center text-muted">
        {{ $t('invoices.link_cost_none') }}
      </p>

      <div v-else class="divide-y divide-line-light">
        <div v-for="candidate in candidates" :key="candidate.id" class="flex items-center justify-between gap-4 py-3 text-sm">
          <div class="min-w-0">
            <span class="block font-medium truncate text-heading">{{ candidate.label }}</span>
            <span class="block mt-0.5 text-xs text-muted">{{ candidate.date }}</span>
          </div>
          <div class="flex items-center gap-3">
            <BaseFormatMoney :amount="candidate.amount" :currency="companyCurrency" class="font-medium text-heading" />
            <BaseButton
              size="xs"
              variant="white"
              type="button"
              :loading="linkingId === candidate.id"
              :disabled="linkingId !== null"
              @click="link(candidate)"
            >
              {{ $t('invoices.link_cost_action') }}
            </BaseButton>
          </div>
        </div>
      </div>
    </div>
  </BaseModal>
</template>
