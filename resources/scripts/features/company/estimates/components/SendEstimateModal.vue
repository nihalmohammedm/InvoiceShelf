<template>
  <BaseModal
    :show="modalActive"
    closable
    @close="closeModal"
    @open="setInitialData"
  >
    <template #header>
      {{ modalTitle }}
    </template>

    <form @submit.prevent="submitForm">
      <div class="px-8 py-8 sm:p-6">
        <BaseInputGrid layout="one-column" class="col-span-7">
          <p v-if="phone" class="text-sm text-body">
            {{ $t('estimates.send_whatsapp_to', { name: customerName, phone }) }}
          </p>
          <p v-else class="text-sm text-status-red">
            {{ $t('estimates.send_no_phone') }}
          </p>

          <BaseInputGroup
            :label="$t('general.body')"
            required
            :error="
              v$.body.$error ? (v$.body.$errors[0]?.$message as string) : undefined
            "
          >
            <BaseCustomInput
              v-model="form.body"
              :fields="estimateMailFields"
            />
          </BaseInputGroup>
        </BaseInputGrid>
      </div>

      <div
        class="z-0 flex justify-end p-4 border-t border-line-default border-solid"
      >
        <BaseButton
          class="me-3"
          variant="primary-outline"
          type="button"
          @click="closeModal"
        >
          {{ $t('general.cancel') }}
        </BaseButton>

        <BaseButton
          :loading="isLoading"
          :disabled="isLoading || !phone"
          variant="primary"
          type="submit"
        >
          <template #left="slotProps">
            <BaseIcon
              v-if="!isLoading"
              :class="slotProps.class"
              name="PaperAirplaneIcon"
            />
          </template>
          {{ $t('general.send') }}
        </BaseButton>
      </div>
    </form>
  </BaseModal>
</template>

<script setup lang="ts">
import { ref, computed, reactive } from 'vue'
import { useI18n } from 'vue-i18n'
import { useVuelidate } from '@vuelidate/core'
import { required, helpers } from '@vuelidate/validators'
import { useModalStore } from '../../../../stores/modal.store'
import { useCompanyStore } from '../../../../stores/company.store'
import { useNotificationStore } from '../../../../stores/notification.store'
import { handleApiError } from '@/scripts/utils/error-handling'
import { useEstimateStore } from '../store'

interface EstimateMessageForm {
  id: number | string | null
  body: string | null
}

type FieldType = 'customer' | 'estimate' | 'company'

const modalStore = useModalStore()
const companyStore = useCompanyStore()
const notificationStore = useNotificationStore()
const estimateStore = useEstimateStore()
const { t } = useI18n()

const isLoading = ref<boolean>(false)

const estimateMailFields = ref<FieldType[]>([
  'customer',
  'estimate',
  'company',
])

const form = reactive<EstimateMessageForm>({
  id: null,
  body: null,
})

const modalActive = computed<boolean>(() => {
  return modalStore.active && modalStore.componentName === 'SendEstimateModal'
})

const modalTitle = computed<string>(() => {
  return modalStore.title
})

const modalData = computed<Record<string, unknown> | null>(() => {
  return modalStore.data as Record<string, unknown> | null
})

const customer = computed<Record<string, unknown> | null>(() => {
  return (modalData.value?.customer as Record<string, unknown> | undefined) ?? null
})

const customerName = computed<string>(() => (customer.value?.name as string) ?? '')

const phone = computed<string>(() => ((customer.value?.phone as string) ?? '').trim())

const rules = computed(() => ({
  body: {
    required: helpers.withMessage(t('validation.required'), required),
  },
}))

const v$ = useVuelidate(rules, form)

function setInitialData(): void {
  form.id = modalStore.id
  form.body = companyStore.selectedCompanySettings.estimate_mail_body ?? null
}

async function submitForm(): Promise<void> {
  v$.value.$touch()

  if (v$.value.$invalid) {
    return
  }

  try {
    isLoading.value = true

    await estimateStore.sendEstimate({
      id: form.id as number,
      body: form.body ?? undefined,
    })

    isLoading.value = false

    notificationStore.showNotification({
      type: 'success',
      message: 'estimates.estimate_sent_successfully',
    })

    if (modalStore.refreshData) {
      modalStore.refreshData()
    }

    closeModal()
  } catch (err: unknown) {
    isLoading.value = false
    notificationStore.showNotification({
      type: 'error',
      message: handleApiError(err).message || t('estimates.something_went_wrong'),
    })
  }
}

function closeModal(): void {
  modalStore.closeModal()
  setTimeout(() => {
    v$.value.$reset()
  }, 300)
}
</script>
