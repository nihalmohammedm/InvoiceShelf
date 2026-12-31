<template>
  <div class="grid grid-cols-12 gap-4 mt-5 mb-6 md:gap-8 md:mb-8">
    <BaseCustomerSelectPopup
      :valid="v.customer_id"
      :content-loading="isLoading"
      type="invoice"
      class="col-span-12 lg:col-span-6 pe-0"
    />

    <RecurringFields
      v-if="isRecurring"
      :is-loading="isLoading"
      :is-edit="isEdit"
      :custom-fields="customFields"
      :custom-field-scope="customFieldScope"
    />

    <BaseInputGrid
      v-else
      class="relative z-20 col-span-12 p-4 border lg:col-span-6 glass rounded-xl md:p-5"
    >
      <BaseInputGroup
        :label="$t('invoices.invoice_date')"
        :content-loading="isLoading"
        required
        :error="v.invoice_date.$error && v.invoice_date.$errors[0].$message"
      >
        <BaseDatePicker
          v-model="invoiceStore.newInvoice.invoice_date"
          :content-loading="isLoading"
          :calendar-button="true"
          calendar-button-icon="calendar"
          :enable-time="enableTime"
          :time24hr="time24h"
        />
      </BaseInputGroup>

      <BaseInputGroup
        :label="$t('invoices.due_date')"
        :content-loading="isLoading"
      >
        <BaseDatePicker
          v-model="invoiceStore.newInvoice.due_date"
          :content-loading="isLoading"
          :calendar-button="true"
          calendar-button-icon="calendar"
        />
      </BaseInputGroup>

      <BaseInputGroup
        :label="$t('invoices.invoice_number')"
        :content-loading="isLoading"
        :error="v.invoice_number.$error && v.invoice_number.$errors[0].$message"
        required
      >
        <BaseInput
          v-model="invoiceStore.newInvoice.invoice_number"
          :content-loading="isLoading"
          @input="v.invoice_number.$touch()"
        />
      </BaseInputGroup>

      <BaseInputGroup
        v-if="canViewProjects"
        :label="$t('projects.project')"
        :content-loading="isLoading"
      >
        <BaseProjectSelectInput
          v-model="invoiceStore.newInvoice.project_id"
          :customer-id="invoiceStore.newInvoice.customer_id"
          @selected="fillFromProject"
        />
      </BaseInputGroup>

      <ExchangeRateConverter
        :store="invoiceStore"
        store-prop="newInvoice"
        :v="v"
        :is-loading="isLoading"
        :is-edit="isEdit"
        :customer-currency="invoiceStore.newInvoice.currency_id"
      />

      <!-- Document-level custom fields sit with the number and the dates:
           they are attributes of the document, not a separate section. -->
      <CustomFieldInput
        v-for="field in customFields"
        :key="field.id"
        :custom-field-scope="customFieldScope"
        :field="field"
      />
    </BaseInputGrid>
  </div>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { ExchangeRateConverter } from '../../../shared/document-form'
import { useInvoiceStore } from '../store'
import { useUserStore } from '../../../../stores/user.store'
import { ABILITIES } from '../../../../config/abilities'
import type { Project } from '../../../../types/domain/project'
import RecurringFields from './RecurringFields.vue'
import CustomFieldInput from '@/scripts/features/shared/custom-fields/CustomFieldInput.vue'
import { useCustomFields } from '@/scripts/features/shared/custom-fields/use-custom-fields'

interface ValidationField {
  $error: boolean
  $errors: Array<{ $message: string }>
  $touch: () => void
}

interface Props {
  v: Record<string, ValidationField>
  isLoading?: boolean
  isEdit?: boolean
  isRecurring?: boolean
  companySettings?: Record<string, string>
}

const props = withDefaults(defineProps<Props>(), {
  isLoading: false,
  isEdit: false,
  isRecurring: false,
  companySettings: () => ({}),
})

const invoiceStore = useInvoiceStore()
const userStore = useUserStore()
const canViewProjects = computed<boolean>(() => userStore.hasAbilities(ABILITIES.VIEW_PROJECT))
const customFieldScope = 'newInvoice'

const customFields = useCustomFields({
  store: invoiceStore,
  storeProp: 'newInvoice',
  type: 'Invoice',
  isEdit: () => props.isEdit === true,
})


/**
 * Picking a project fills the one blank line a new invoice starts with: the
 * project's name, its rate (an hourly rate per unit, a fixed fee or retainer
 * once) and its unit. A line the person already typed on is left alone. The
 * rate stays in the project's currency and the line converts it.
 */
function fillFromProject(project: Project | null): void {
  const items = invoiceStore.newInvoice.items
  const line = items[0]

  if (!project || items.length !== 1 || line.name || line.item_id || line.price) {
    return
  }

  if (project.rate === null) {
    return
  }

  line.name = project.name
  line.price = project.rate
  line.entry_price = project.rate
  line.entry_currency_id = project.currency_id ?? invoiceStore.newInvoice.currency_id ?? null
  line.quantity = 1
  line.unit_name = project.unit?.name ?? null
}

const enableTime = computed<boolean>(() => {
  return props.companySettings?.invoice_use_time === 'YES'
})

const time24h = computed<boolean>(() => {
  const format = props.companySettings?.carbon_time_format ?? ''
  return format.indexOf('H') > -1
})
</script>
