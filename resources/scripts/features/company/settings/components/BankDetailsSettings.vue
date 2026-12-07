<script setup lang="ts">
import { ref } from 'vue'
import { useCompanyStore } from '@/scripts/stores/company.store'

const SETTING = 'bank_details'

const companyStore = useCompanyStore()

const isSaving = ref<boolean>(false)
const bankDetails = ref<string>(companyStore.selectedCompanySettings[SETTING] ?? '')

async function submitForm(): Promise<void> {
  isSaving.value = true

  try {
    await companyStore.updateCompanySettings({
      data: { settings: { [SETTING]: bankDetails.value.trim() } },
      message: 'settings.customization.invoices.invoice_settings_updated',
    })
  } finally {
    isSaving.value = false
  }
}
</script>

<template>
  <form @submit.prevent="submitForm">
    <BaseSettingCard
      :title="$t('settings.customization.invoices.bank_details')"
      :description="$t('settings.customization.invoices.bank_details_description')"
    >
      <BaseTextarea
        v-model="bankDetails"
        rows="7"
        maxlength="1000"
        :placeholder="$t('settings.customization.invoices.bank_details_placeholder')"
      />

      <BaseButton
        :loading="isSaving"
        :disabled="isSaving"
        variant="primary"
        type="submit"
        class="mt-4"
      >
        <template #left="slotProps">
          <BaseIcon
            v-if="!isSaving"
            :class="slotProps.class"
            name="ArrowDownOnSquareIcon"
          />
        </template>
        {{ $t('settings.customization.save') }}
      </BaseButton>
    </BaseSettingCard>
  </form>
</template>
