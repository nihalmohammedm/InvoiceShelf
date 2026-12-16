<script setup lang="ts">
import { computed, nextTick, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { required, minLength, helpers } from '@vuelidate/validators'
import useVuelidate from '@vuelidate/core'
import { useAgreementStore } from '../store'
import { useCompanyStore } from '../../../../stores/company.store'
import { useGlobalStore } from '../../../../stores/global.store'
import { useNotificationStore } from '../../../../stores/notification.store'
import { agreementService } from '../../../../api/services/agreement.service'
import type { AgreementPayload } from '../../../../api/services/agreement.service'
import type { AgreementTemplate } from '../../../../types/domain/agreement'

const agreementStore = useAgreementStore()
const companyStore = useCompanyStore()
const globalStore = useGlobalStore()
const notificationStore = useNotificationStore()
const { t } = useI18n()
const route = useRoute()
const router = useRouter()

const isSaving = ref<boolean>(false)
const isFetchingInitialData = ref<boolean>(false)
const isEdit = computed<boolean>(() => route.name === 'agreements.edit')
const templates = ref<AgreementTemplate[]>([])
const placeholders = ref<string[]>([])

const form = reactive<AgreementPayload & { body: string }>({
  title: '',
  customer_id: route.query.customer ? Number(route.query.customer) : null,
  project_id: route.query.project ? Number(route.query.project) : null,
  template_id: null,
  body: '',
  start_date: new Date().toISOString().slice(0, 10),
  end_date: null,
  value: null,
  currency_id: null,
})

const agreementCurrency = computed(
  () =>
    globalStore.currencies.find((c) => c.id === form.currency_id) ??
    companyStore.selectedCompanyCurrency
)

const value = computed<number>({
  get: () => (form.value ?? 0) / 100,
  set: (amount) => {
    form.value = amount ? Math.round(amount * 100) : null
  },
})

const pageTitle = computed<string>(() =>
  isEdit.value ? t('agreements.edit_agreement') : t('agreements.new_agreement')
)

const rules = computed(() => ({
  title: {
    required: helpers.withMessage(t('validation.required'), required),
    minLength: helpers.withMessage(t('validation.name_min_length', { count: 2 }), minLength(2)),
  },
  customer_id: {
    required: helpers.withMessage(t('validation.required'), required),
  },
  start_date: {
    required: helpers.withMessage(t('validation.required'), required),
  },
  body: {
    required: helpers.withMessage(t('validation.required'), required),
  },
}))

// Not collecting the validators of components inside the form: the customer
// picker carries an add-customer dialog whose own required fields would
// otherwise make this form permanently invalid.
const v$ = useVuelidate(rules, form, { $scope: false })

/** Choosing a template copies its text into the editor; the text stays editable. */
watch(
  () => form.template_id,
  (id) => {
    const template = templates.value.find((item) => item.id === id)
    if (template && !isFetchingInitialData.value) {
      form.body = template.body
    }
  }
)

loadData()

async function loadTemplates(): Promise<void> {
  try {
    templates.value = (await agreementService.listTemplates()).data
  } catch {
    // Templates are a convenience: the text can always be written by hand.
    templates.value = []
  }
}

async function loadPlaceholders(): Promise<void> {
  try {
    const response = await agreementService.list({ limit: 1 })
    placeholders.value = response.meta.placeholders ?? []
  } catch {
    placeholders.value = []
  }
}

async function loadData(): Promise<void> {
  isFetchingInitialData.value = true

  try {
    await Promise.all([loadTemplates(), loadPlaceholders(), globalStore.fetchCurrencies()])

    if (isEdit.value) {
      const { data } = await agreementStore.fetchAgreement(Number(route.params.id))
      Object.assign(form, {
        title: data.title,
        customer_id: data.customer_id,
        project_id: data.project_id,
        template_id: data.template_id,
        body: data.body ?? '',
        start_date: data.start_date,
        end_date: data.end_date,
        value: data.value,
        currency_id: data.currency_id,
      })
    }
  } catch {
    // The store has already told the person what failed.
  } finally {
    isFetchingInitialData.value = false
  }
}

async function submitAgreement(): Promise<void> {
  v$.value.$touch()

  if (v$.value.$invalid) {
    // Name what is wrong: the message under a field can be off-screen.
    const labels: Record<string, string> = {
      title: t('agreements.title_field'),
      customer_id: t('agreements.customer'),
      start_date: t('agreements.start_date'),
      body: t('agreements.body'),
    }
    const wrong = v$.value.$errors.map((error) => labels[String(error.$property)] ?? String(error.$property))

    notificationStore.showNotification({
      type: 'error',
      message: `${t('agreements.fix_errors')} (${[...new Set(wrong)].join(', ')})`,
    })

    void nextTick(() => {
      document.querySelector<HTMLElement>('[data-agreement-form] .text-danger')?.scrollIntoView({ block: 'center' })
    })
    return
  }

  isSaving.value = true

  try {
    const payload: AgreementPayload = { ...form }

    if (isEdit.value) {
      await agreementStore.updateAgreement(Number(route.params.id), payload)
    } else {
      await agreementStore.addAgreement(payload)
    }

    router.push('/admin/agreements')
  } catch {
    // The store has already reported the failure.
  } finally {
    isSaving.value = false
  }
}
</script>

<template>
  <BasePage>
    <form data-agreement-form class="flex flex-col w-full max-w-3xl gap-4 md:gap-5" @submit.prevent="submitAgreement">
      <BasePageHeader :help="$t('page_help.agreements')" :title="pageTitle" phone-actions="bar">
        <BaseBreadcrumb>
          <BaseBreadcrumbItem :title="$t('general.home')" to="dashboard" />
          <BaseBreadcrumbItem :title="$t('agreements.agreement', 2)" to="/admin/agreements" />
          <BaseBreadcrumbItem :title="pageTitle" to="#" active />
        </BaseBreadcrumb>

        <template #actions>
          <BaseButton
            :content-loading="isFetchingInitialData"
            type="submit"
            :loading="isSaving"
            :disabled="isSaving"
          >
            <template #left="slotProps">
              <BaseIcon v-if="!isSaving" name="ArrowDownOnSquareIcon" :class="slotProps.class" />
            </template>
            {{ isEdit ? $t('agreements.update_agreement') : $t('agreements.save_agreement') }}
          </BaseButton>
        </template>
      </BasePageHeader>

      <BaseCard class="w-full" container-class="p-4 md:p-5">
        <BaseInputGrid layout="one-column">
          <BaseInputGroup
            :label="$t('agreements.title_field')"
            :content-loading="isFetchingInitialData"
            required
            :error="v$.title.$error && v$.title.$errors[0].$message"
          >
            <BaseInput
              v-model="form.title"
              :content-loading="isFetchingInitialData"
              :invalid="v$.title.$error"
              @input="v$.title.$touch()"
            />
          </BaseInputGroup>

          <BaseInputGroup
            :label="$t('agreements.customer')"
            :content-loading="isFetchingInitialData"
            required
            :error="v$.customer_id.$error && v$.customer_id.$errors[0].$message"
          >
            <BaseCustomerSelectInput
              v-if="!isEdit || !isFetchingInitialData"
              v-model="form.customer_id"
              :invalid="v$.customer_id.$error"
            />
          </BaseInputGroup>

          <BaseInputGroup :label="$t('agreements.project')" :content-loading="isFetchingInitialData">
            <BaseProjectSelectInput
              v-model="form.project_id"
              :customer-id="form.customer_id"
              :disabled="!form.customer_id"
            />
          </BaseInputGroup>

          <BaseInputGroup :label="$t('agreements.start_date')" required :content-loading="isFetchingInitialData">
            <BaseDatePicker v-model="form.start_date" :calendar-button="true" />
          </BaseInputGroup>

          <BaseInputGroup :label="$t('agreements.end_date')" :content-loading="isFetchingInitialData">
            <BaseDatePicker v-model="form.end_date" :calendar-button="true" />
          </BaseInputGroup>

          <BaseInputGroup
            :label="$t('agreements.value')"
            :help-text="$t('agreements.value_help')"
            :content-loading="isFetchingInitialData"
          >
            <BaseMoney
              :key="agreementCurrency?.id"
              v-model="value"
              :currency="agreementCurrency"
              :content-loading="isFetchingInitialData"
            />
          </BaseInputGroup>
        </BaseInputGrid>
      </BaseCard>

      <BaseCard class="w-full" container-class="p-4 md:p-5">
        <BaseInputGrid layout="one-column">
          <BaseInputGroup
            :label="$t('agreements.template')"
            :help-text="$t('agreements.template_help')"
            :content-loading="isFetchingInitialData"
          >
            <BaseMultiselect
              v-model="form.template_id"
              :options="templates"
              value-prop="id"
              label="name"
              track-by="name"
              searchable
              :placeholder="$t('agreements.no_template')"
              class="w-full"
            />
          </BaseInputGroup>

          <BaseInputGroup
            :label="$t('agreements.body')"
            :content-loading="isFetchingInitialData"
            required
            :error="v$.body.$error && v$.body.$errors[0].$message"
          >
            <BaseEditor
              v-model="form.body"
              :content-loading="isFetchingInitialData"
              :label="$t('agreements.body')"
            />
          </BaseInputGroup>

          <p v-if="placeholders.length" class="text-sm text-muted">
            {{ $t('agreements.placeholders_help') }}
            <code class="text-body">{{ placeholders.join(' ') }}</code>
          </p>
        </BaseInputGrid>
      </BaseCard>
    </form>
  </BasePage>
</template>
