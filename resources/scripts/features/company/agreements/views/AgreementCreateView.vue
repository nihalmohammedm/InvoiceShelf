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
import { estimateService } from '../../../../api/services/estimate.service'
import { projectService } from '../../../../api/services/project.service'
import { addDays, workDuration } from '../../../../utils/work-duration'
import type { Project } from '../../../../types/domain/project'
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
  estimate_id: route.query.estimate ? Number(route.query.estimate) : null,
  duration_days: null,
  template_id: null,
  body: '',
  start_date: new Date().toISOString().slice(0, 10),
  end_date: null,
  value: null,
  currency_id: null,
})

const linkedProject = ref<Project | null>(null)

/** The project's stages decide the time when it has any; otherwise it is written here. */
const projectDays = computed<number | null>(() => linkedProject.value?.duration_days ?? null)
const completionDate = computed<string | null>(() =>
  addDays(form.start_date, projectDays.value ?? form.duration_days)
)
const projectTime = computed<string>(() => {
  if (!projectDays.value) {
    return ''
  }
  const { key, count } = workDuration(projectDays.value)
  return t(key, { count }, count)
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

/** Bring in the project's timeline and, when it is newly chosen, what it already settles. */
async function useProject(id: number | null | undefined, prefill: boolean): Promise<void> {
  if (!id) {
    linkedProject.value = null
    return
  }

  try {
    const { data } = await projectService.get(id)

    // Another project may have been chosen while this one was loading.
    if (form.project_id !== id) {
      return
    }

    linkedProject.value = data

    if (prefill) {
      form.title ||= data.name
      form.start_date = data.start_date ?? form.start_date
      form.estimate_id = data.estimate_id ?? form.estimate_id
      await useEstimate(data.estimate_id)
    }
  } catch {
    // Without it the form still works; the server applies the project's time.
    linkedProject.value = null
  }
}

/** The value last taken from an estimate, to tell it from one typed by hand. */
let estimateValue: number | null = null

/** The estimate's total is the agreement's value, unless one was typed. */
async function useEstimate(id: number | null | undefined): Promise<void> {
  const isTyped = (): boolean => !!form.value && form.value !== estimateValue

  if (!id || isTyped()) {
    return
  }

  try {
    const { data } = await estimateService.get(id)

    if (form.estimate_id === id && !isTyped()) {
      estimateValue = data.total
      form.value = data.total
      form.currency_id = data.currency_id
    }
  } catch {
    // The value can be typed by hand.
  }
}

watch(
  () => form.project_id,
  (id) => {
    if (!isFetchingInitialData.value) {
      void useProject(id, true)
    }
  }
)

watch(
  () => form.estimate_id,
  (id) => {
    if (!isFetchingInitialData.value) {
      void useEstimate(id)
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
        estimate_id: data.estimate_id,
        duration_days: data.duration_days,
        template_id: data.template_id,
        body: data.body ?? '',
        start_date: data.start_date,
        end_date: data.end_date,
        value: data.value,
        currency_id: data.currency_id,
      })
      await useProject(data.project_id, false)
    } else if (form.project_id) {
      await useProject(form.project_id, true)
    } else {
      await useEstimate(form.estimate_id)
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

          <BaseInputGroup
            :label="$t('agreements.estimate')"
            :help-text="$t('agreements.estimate_help')"
            :content-loading="isFetchingInitialData"
          >
            <BaseEstimateSelectInput
              v-if="!isFetchingInitialData"
              v-model="form.estimate_id"
              :customer-id="form.customer_id"
            />
          </BaseInputGroup>

          <BaseInputGroup :label="$t('agreements.start_date')" required :content-loading="isFetchingInitialData">
            <BaseDatePicker v-model="form.start_date" :calendar-button="true" />
          </BaseInputGroup>

          <BaseInputGroup :label="$t('agreements.expected_time')" :content-loading="isFetchingInitialData">
            <p v-if="projectDays" class="text-body">
              {{ $t('agreements.time_from_project', { time: projectTime }) }}
            </p>
            <BaseDurationInput v-else v-model="form.duration_days" />
            <p v-if="completionDate" class="mt-1 text-sm text-muted">
              {{ $t('agreements.expected_completion_on', { date: completionDate }) }}
            </p>
          </BaseInputGroup>

          <BaseInputGroup
            :label="$t('agreements.end_date')"
            :help-text="$t('agreements.end_date_help')"
            :content-loading="isFetchingInitialData"
          >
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
