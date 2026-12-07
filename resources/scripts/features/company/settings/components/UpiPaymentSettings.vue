<script setup lang="ts">
import { ref, computed, reactive } from 'vue'
import { useI18n } from 'vue-i18n'
import { helpers } from '@vuelidate/validators'
import useVuelidate from '@vuelidate/core'
import { useCompanyStore } from '@/scripts/stores/company.store'
import { extractValidationErrors } from '@/scripts/utils/error-handling'

const ID_SETTING = 'upi_id'
const NAME_SETTING = 'upi_payee_name'

// Mirrors UpiPayments::ID_PATTERN.
const UPI_ID_PATTERN = /^[a-zA-Z0-9.\-_]{2,256}@[a-zA-Z0-9]{2,64}$/

const { t } = useI18n()
const companyStore = useCompanyStore()

const isSaving = ref<boolean>(false)
const serverError = ref<string | null>(null)

const upiSettings = reactive<{ upi_id: string; upi_payee_name: string }>({
  upi_id: companyStore.selectedCompanySettings[ID_SETTING] ?? '',
  upi_payee_name: companyStore.selectedCompanySettings[NAME_SETTING] ?? '',
})

const rules = computed(() => ({
  upiSettings: {
    upi_id: {
      format: helpers.withMessage(
        t('settings.customization.invoices.upi_id_invalid'),
        (value: string) => !value || UPI_ID_PATTERN.test(value.trim())
      ),
    },
  },
}))

const v$ = useVuelidate(rules, { upiSettings })

const idError = computed<string | null>(() => {
  const field = v$.value.upiSettings.upi_id

  if (field.$error) {
    return field.$errors[0].$message as string
  }

  return serverError.value
})

async function submitForm(): Promise<void> {
  serverError.value = null
  v$.value.upiSettings.$touch()

  if (v$.value.upiSettings.$invalid) {
    return
  }

  isSaving.value = true

  try {
    await companyStore.updateCompanySettings({
      data: {
        settings: {
          [ID_SETTING]: upiSettings.upi_id.trim(),
          [NAME_SETTING]: upiSettings.upi_payee_name.trim(),
        },
      },
      message: 'settings.customization.invoices.invoice_settings_updated',
    })
  } catch (err: unknown) {
    serverError.value = extractValidationErrors(err)[`settings.${ID_SETTING}`]?.[0] ?? null
  } finally {
    isSaving.value = false
  }
}
</script>

<template>
  <form @submit.prevent="submitForm">
    <BaseSettingCard
      :title="$t('settings.customization.invoices.upi')"
      :description="$t('settings.customization.invoices.upi_description')"
    >
      <BaseInputGroup
        :label="$t('settings.customization.invoices.upi_id')"
        :error="idError"
        class="mb-4"
      >
        <BaseInput
          v-model="upiSettings.upi_id"
          type="text"
          :placeholder="$t('settings.customization.invoices.upi_id_placeholder')"
          :invalid="!!idError"
          @input="v$.upiSettings.upi_id.$touch()"
        />
      </BaseInputGroup>

      <BaseInputGroup :label="$t('settings.customization.invoices.upi_payee_name')">
        <BaseInput
          v-model="upiSettings.upi_payee_name"
          type="text"
          maxlength="100"
          :placeholder="$t('settings.customization.invoices.upi_payee_name_placeholder')"
        />
      </BaseInputGroup>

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
