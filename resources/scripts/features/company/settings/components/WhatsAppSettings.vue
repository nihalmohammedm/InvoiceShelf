<script setup lang="ts">
import { ref, computed, reactive } from 'vue'
import { useI18n } from 'vue-i18n'
import { helpers } from '@vuelidate/validators'
import useVuelidate from '@vuelidate/core'
import { useCompanyStore } from '@/scripts/stores/company.store'
import { extractValidationErrors } from '@/scripts/utils/error-handling'

const ENABLED_SETTING = 'whatsapp_enabled'
const COUNTRY_SETTING = 'whatsapp_default_country_code'

const { t } = useI18n()
const companyStore = useCompanyStore()

const isSaving = ref<boolean>(false)
const serverError = ref<string | null>(null)

const whatsAppSettings = reactive<{
  whatsapp_enabled: string
  whatsapp_default_country_code: string
}>({
  whatsapp_enabled: companyStore.selectedCompanySettings[ENABLED_SETTING] ?? 'NO',
  whatsapp_default_country_code: companyStore.selectedCompanySettings[COUNTRY_SETTING] ?? '',
})

const enabledField = computed<boolean>({
  get: () => whatsAppSettings.whatsapp_enabled === 'YES',
  set: (newValue: boolean) => {
    whatsAppSettings.whatsapp_enabled = newValue ? 'YES' : 'NO'
  },
})

const rules = computed(() => ({
  whatsAppSettings: {
    whatsapp_default_country_code: {
      digits: helpers.withMessage(
        t('settings.customization.invoices.whatsapp_country_code_invalid'),
        (value: string) => !value || /^\+?\d{1,4}$/.test(value.trim())
      ),
    },
  },
}))

const v$ = useVuelidate(rules, { whatsAppSettings })

const countryError = computed<string | null>(() => {
  const field = v$.value.whatsAppSettings.whatsapp_default_country_code

  if (field.$error) {
    return field.$errors[0].$message as string
  }

  return serverError.value
})

async function submitForm(): Promise<void> {
  serverError.value = null
  v$.value.whatsAppSettings.$touch()

  if (v$.value.whatsAppSettings.$invalid) {
    return
  }

  isSaving.value = true

  try {
    await companyStore.updateCompanySettings({
      data: {
        settings: {
          [ENABLED_SETTING]: whatsAppSettings.whatsapp_enabled,
          [COUNTRY_SETTING]: whatsAppSettings.whatsapp_default_country_code.trim(),
        },
      },
      message: 'settings.customization.invoices.invoice_settings_updated',
    })
  } catch (err: unknown) {
    serverError.value = extractValidationErrors(err)[`settings.${COUNTRY_SETTING}`]?.[0] ?? null
  } finally {
    isSaving.value = false
  }
}
</script>

<template>
  <form @submit.prevent="submitForm">
    <BaseSettingCard
      :title="$t('settings.customization.invoices.whatsapp')"
      :description="$t('settings.customization.invoices.whatsapp_description')"
    >
      <BaseSwitchSection
        v-model="enabledField"
        :title="$t('settings.customization.invoices.whatsapp_enable')"
        :description="$t('settings.customization.invoices.whatsapp_enable_description')"
        class="mb-4"
      />

      <BaseInputGroup
        :label="$t('settings.customization.invoices.whatsapp_country_code')"
        :help-text="$t('settings.customization.invoices.whatsapp_country_code_help')"
        :error="countryError"
      >
        <BaseInput
          v-model="whatsAppSettings.whatsapp_default_country_code"
          type="text"
          maxlength="5"
          :placeholder="$t('settings.customization.invoices.whatsapp_country_code_placeholder')"
          :invalid="!!countryError"
          @input="v$.whatsAppSettings.whatsapp_default_country_code.$touch()"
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
