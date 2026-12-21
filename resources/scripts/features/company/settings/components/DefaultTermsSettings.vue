<script setup lang="ts">
import { ref } from 'vue'
import { useCompanyStore } from '@/scripts/stores/company.store'

const SETTING = 'default_terms_and_conditions'

const companyStore = useCompanyStore()

const isSaving = ref<boolean>(false)
const termsText = ref<string>(companyStore.selectedCompanySettings[SETTING] ?? '')

async function submitForm(): Promise<void> {
  isSaving.value = true

  try {
    await companyStore.updateCompanySettings({
      data: { settings: { [SETTING]: termsText.value.trim() } },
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
      :title="$t('settings.customization.invoices.default_terms')"
      :description="$t('settings.customization.invoices.default_terms_description')"
    >
      <BaseTextarea
        v-model="termsText"
        rows="7"
        maxlength="5000"
        :placeholder="$t('settings.customization.invoices.default_terms_placeholder')"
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
