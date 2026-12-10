<script setup lang="ts">
import { ref } from 'vue'
import { useCompanyStore } from '@/scripts/stores/company.store'

const SETTING = 'document_footer'

const companyStore = useCompanyStore()

const isSaving = ref<boolean>(false)
const footerLine = ref<string>(companyStore.selectedCompanySettings[SETTING] ?? '')

async function submitForm(): Promise<void> {
  isSaving.value = true

  try {
    await companyStore.updateCompanySettings({
      data: { settings: { [SETTING]: footerLine.value.trim() } },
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
      :title="$t('settings.customization.invoices.document_footer')"
      :description="$t('settings.customization.invoices.document_footer_description')"
    >
      <BaseInput
        v-model="footerLine"
        maxlength="300"
        :placeholder="$t('settings.customization.invoices.document_footer_placeholder')"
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
