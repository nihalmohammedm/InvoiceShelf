<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { required, minLength, helpers } from '@vuelidate/validators'
import useVuelidate from '@vuelidate/core'
import { useProjectStore } from '../store'
import { useCompanyStore } from '../../../../stores/company.store'
import { useGlobalStore } from '../../../../stores/global.store'
import { useNotificationStore } from '../../../../stores/notification.store'
import { itemService } from '../../../../api/services/item.service'
import { PROJECT_STATUSES, PROJECT_BILLING_TYPES } from '../options'
import type { ProjectPayload } from '../../../../api/services/project.service'
import type { Unit } from '../../../../types/domain/item'

const projectStore = useProjectStore()
const companyStore = useCompanyStore()
const globalStore = useGlobalStore()
const notificationStore = useNotificationStore()
const { t } = useI18n()
const route = useRoute()
const router = useRouter()

const isSaving = ref<boolean>(false)
const isFetchingInitialData = ref<boolean>(false)
const isEdit = computed<boolean>(() => route.name === 'projects.edit')
const units = ref<Unit[]>([])

const form = reactive<ProjectPayload>({
  name: '',
  description: '',
  customer_id: route.query.customer ? Number(route.query.customer) : null,
  billing_type: 'hourly',
  rate: null,
  currency_id: null,
  unit_id: null,
  budget_amount: null,
  status: 'active',
  start_date: null,
  end_date: null,
})

const statusOptions = computed(() =>
  PROJECT_STATUSES.map((value) => ({ value, label: t(`projects.statuses.${value}`) }))
)
const billingOptions = computed(() =>
  PROJECT_BILLING_TYPES.map((value) => ({ value, label: t(`projects.billing_types.${value}`) }))
)

/** The currency the rate is entered in: the project's own, else the company's. */
const projectCurrency = computed(
  () =>
    globalStore.currencies.find((c) => c.id === form.currency_id) ??
    companyStore.selectedCompanyCurrency
)

const rate = computed<number>({
  get: () => (form.rate ?? 0) / 100,
  set: (value) => {
    form.rate = Math.round(value * 100)
  },
})

const budget = computed<number>({
  get: () => (form.budget_amount ?? 0) / 100,
  set: (value) => {
    form.budget_amount = value ? Math.round(value * 100) : null
  },
})

const pageTitle = computed<string>(() =>
  isEdit.value ? t('projects.edit_project') : t('projects.new_project')
)

const rateLabel = computed<string>(() => t(`projects.rate_labels.${form.billing_type}`))

const rules = computed(() => ({
  name: {
    required: helpers.withMessage(t('validation.required'), required),
    minLength: helpers.withMessage(t('validation.name_min_length', { count: 2 }), minLength(2)),
  },
  customer_id: {
    required: helpers.withMessage(t('validation.required'), required),
  },
}))

// Not collecting the validators of components inside the form: the customer
// picker carries an add-customer dialog whose own required fields would
// otherwise make this form permanently invalid.
const v$ = useVuelidate(rules, form, { $scope: false })

loadData()

/**
 * Units are only a convenience (they pre-fill invoice lines), so a role that
 * may not list them, or a failed request, must not keep the form from loading.
 */
async function loadUnits(): Promise<void> {
  try {
    const unitList = await itemService.listUnits({ limit: 'all' })
    units.value = unitList.data as unknown as Unit[]
  } catch {
    units.value = []
  }
}

async function loadData(): Promise<void> {
  isFetchingInitialData.value = true

  try {
    await Promise.all([loadUnits(), globalStore.fetchCurrencies()])

    if (isEdit.value) {
      const { data } = await projectStore.fetchProject(Number(route.params.id))
      Object.assign(form, {
        name: data.name,
        description: data.description,
        customer_id: data.customer_id,
        billing_type: data.billing_type,
        rate: data.rate,
        currency_id: data.currency_id,
        unit_id: data.unit_id,
        budget_amount: data.budget_amount,
        status: data.status,
        start_date: data.start_date,
        end_date: data.end_date,
      })
    }
  } catch {
    // The stores have already told the person what failed.
  } finally {
    isFetchingInitialData.value = false
  }
}

async function submitProject(): Promise<void> {
  v$.value.$touch()

  if (v$.value.$invalid) {
    notificationStore.showNotification({
      type: 'error',
      message: 'projects.fix_errors',
    })
    return
  }

  isSaving.value = true

  try {
    const payload: ProjectPayload = { ...form }

    if (isEdit.value) {
      await projectStore.updateProject(Number(route.params.id), payload)
    } else {
      await projectStore.addProject(payload)
    }

    router.push('/admin/projects')
  } catch {
    // The store has already reported the failure.
  } finally {
    isSaving.value = false
  }
}
</script>

<template>
  <BasePage>
    <form
      class="flex flex-col w-full max-w-2xl gap-4 md:gap-5"
      @submit.prevent="submitProject"
    >
      <BasePageHeader :help="$t('page_help.projects')" :title="pageTitle" phone-actions="bar">
        <BaseBreadcrumb>
          <BaseBreadcrumbItem :title="$t('general.home')" to="dashboard" />
          <BaseBreadcrumbItem :title="$t('projects.project', 2)" to="/admin/projects" />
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
            {{ isEdit ? $t('projects.update_project') : $t('projects.save_project') }}
          </BaseButton>
        </template>
      </BasePageHeader>

      <BaseCard class="w-full" container-class="p-4 md:p-5">
        <BaseInputGrid layout="one-column">
          <BaseInputGroup
            :label="$t('projects.name')"
            :content-loading="isFetchingInitialData"
            required
            :error="v$.name.$error && v$.name.$errors[0].$message"
          >
            <BaseInput
              v-model="form.name"
              :content-loading="isFetchingInitialData"
              :invalid="v$.name.$error"
              @input="v$.name.$touch()"
            />
          </BaseInputGroup>

          <BaseInputGroup
            :label="$t('projects.customer')"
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

          <BaseInputGroup :label="$t('projects.billing_type')" :content-loading="isFetchingInitialData">
            <BaseMultiselect
              v-model="form.billing_type"
              :options="billingOptions"
              value-prop="value"
              label="label"
              track-by="label"
              :can-deselect="false"
              class="w-full"
            />
          </BaseInputGroup>

          <BaseInputGroup
            :label="$t('projects.currency')"
            :help-text="$t('projects.currency_help')"
            :content-loading="isFetchingInitialData"
          >
            <BaseMultiselect
              :model-value="projectCurrency?.id"
              value-prop="id"
              label="name"
              track-by="name"
              :options="globalStore.currencies"
              searchable
              :can-deselect="false"
              class="w-full"
              @update:model-value="(id: number) => (form.currency_id = id)"
            />
          </BaseInputGroup>

          <BaseInputGroup :label="rateLabel" :content-loading="isFetchingInitialData">
            <BaseMoney
              :key="projectCurrency?.id"
              v-model="rate"
              :currency="projectCurrency"
              :content-loading="isFetchingInitialData"
            />
          </BaseInputGroup>

          <BaseInputGroup
            :label="$t('projects.unit')"
            :help-text="$t('projects.unit_help')"
            :content-loading="isFetchingInitialData"
          >
            <BaseMultiselect
              v-model="form.unit_id"
              :options="units"
              value-prop="id"
              label="name"
              track-by="name"
              searchable
              :placeholder="$t('items.select_a_unit')"
              class="w-full"
            />
          </BaseInputGroup>

          <BaseInputGroup
            :label="$t('projects.budget')"
            :help-text="$t('projects.budget_help')"
            :content-loading="isFetchingInitialData"
          >
            <BaseMoney
              v-model="budget"
              :currency="companyStore.selectedCompanyCurrency"
              :content-loading="isFetchingInitialData"
            />
          </BaseInputGroup>

          <BaseInputGroup :label="$t('projects.status')" :content-loading="isFetchingInitialData">
            <BaseMultiselect
              v-model="form.status"
              :options="statusOptions"
              value-prop="value"
              label="label"
              track-by="label"
              :can-deselect="false"
              class="w-full"
            />
          </BaseInputGroup>

          <BaseInputGroup :label="$t('projects.start_date')" :content-loading="isFetchingInitialData">
            <BaseDatePicker v-model="form.start_date" :calendar-button="true" />
          </BaseInputGroup>

          <BaseInputGroup :label="$t('projects.end_date')" :content-loading="isFetchingInitialData">
            <BaseDatePicker v-model="form.end_date" :calendar-button="true" />
          </BaseInputGroup>

          <BaseInputGroup :label="$t('projects.description')" :content-loading="isFetchingInitialData">
            <BaseTextarea
              v-model="form.description"
              :content-loading="isFetchingInitialData"
              name="description"
              rows="3"
            />
          </BaseInputGroup>
        </BaseInputGrid>
      </BaseCard>
    </form>
  </BasePage>
</template>
