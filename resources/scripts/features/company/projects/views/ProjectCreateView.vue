<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { required, minLength, helpers } from '@vuelidate/validators'
import useVuelidate from '@vuelidate/core'
import { useProjectStore } from '../store'
import { useCompanyStore } from '../../../../stores/company.store'
import { useGlobalStore } from '../../../../stores/global.store'
import { useUserStore } from '../../../../stores/user.store'
import { ABILITIES } from '../../../../config/abilities'
import { useNotificationStore } from '../../../../stores/notification.store'
import { itemService } from '../../../../api/services/item.service'
import { estimateService } from '../../../../api/services/estimate.service'
import { customerService } from '../../../../api/services/customer.service'
import BudgetCalculator from '../components/BudgetCalculator.vue'
import { addDays, workDuration } from '../../../../utils/work-duration'
import { PROJECT_STATUSES, PROJECT_BILLING_TYPES, PROJECT_TYPES, PROJECT_TYPE_STAGES } from '../options'
import type { ProjectType } from '../options'
import type { ProjectPayload } from '../../../../api/services/project.service'
import type { Unit } from '../../../../types/domain/item'
import type { ProjectMilestone } from '../../../../types/domain/project'

const projectStore = useProjectStore()
const companyStore = useCompanyStore()
const globalStore = useGlobalStore()
const notificationStore = useNotificationStore()
const userStore = useUserStore()
const { t } = useI18n()
const route = useRoute()
const router = useRouter()

const showStageErrors = ref<boolean>(false)
const isSaving = ref<boolean>(false)
const isFetchingInitialData = ref<boolean>(false)
const isEdit = computed<boolean>(() => route.name === 'projects.edit')
const units = ref<Unit[]>([])

const form = reactive<ProjectPayload & { milestones: ProjectMilestone[] }>({
  name: '',
  description: '',
  customer_id: route.query.customer ? Number(route.query.customer) : null,
  billing_type: 'hourly',
  rate: null,
  currency_id: null,
  unit_id: null,
  budget_amount: null,
  budget_hours: null,
  budget_hourly_rate: null,
  budget_costs: null,
  budget_buffer_percent: null,
  budget_periods: null,
  budget_exchange_rate: null,
  daily_hour_limit: null,
  rush_fee_percent: null,
  out_of_scope_rate: null,
  minimum_hours: null,
  weekend_rate: null,
  late_fee_percent: null,
  status: 'active',
  start_date: null,
  end_date: null,
  estimate_id: null,
  milestones: [],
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

/** Whether the currency was picked by hand, or came with an estimate. */
const currencyChosen = ref<boolean>(false)

function chooseCurrency(id: number): void {
  currencyChosen.value = true
  form.currency_id = id
}

/**
 * A new project is saved in its customer's currency unless another is picked,
 * so the form shows that currency and the budget is worked out in it.
 */
async function followCustomerCurrency(): Promise<void> {
  const customerId = form.customer_id
  if (isEdit.value || currencyChosen.value || !customerId) return

  try {
    const { data } = await customerService.get(customerId)
    if (form.customer_id === customerId && !currencyChosen.value) {
      form.currency_id = data.currency_id
    }
  } catch {
    // The server falls back to the customer's currency by itself.
  }
}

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

const outOfScopeRate = computed<number>({
  get: () => (form.out_of_scope_rate ?? 0) / 100,
  set: (value) => {
    form.out_of_scope_rate = value ? Math.round(value * 100) : null
  },
})

const weekendRate = computed<number>({
  get: () => (form.weekend_rate ?? 0) / 100,
  set: (value) => {
    form.weekend_rate = value ? Math.round(value * 100) : null
  },
})

const stagesDays = computed<number>(() =>
  form.milestones.reduce((total, stage) => total + (stage.duration_days ?? 0), 0)
)

const completionDate = computed<string | null>(() => addDays(form.start_date, stagesDays.value))

function stageLabel(days: number): string {
  const { key, count } = workDuration(days)
  return t(key, { count }, count)
}

function addStage(): void {
  form.milestones.push({ name: '', description: null, duration_days: null, estimated_hours: null })
}

function moveStage(index: number, by: number): void {
  const [stage] = form.milestones.splice(index, 1)
  form.milestones.splice(index + by, 0, stage)
}

const projectType = ref<ProjectType | null>(null)

const projectTypeOptions = computed(() =>
  PROJECT_TYPES.map((value) => ({ value, label: t(`projects.project_types.${value}`) }))
)

/** Fills the stages with the usual ones for the chosen project type. */
function applyProjectType(type: ProjectType | null): void {
  if (!type) return

  const hasStages = form.milestones.some((stage) => stage.name.trim() || stage.duration_days)
  if (hasStages && !window.confirm(t('projects.project_type_replace_confirm'))) {
    projectType.value = null
    return
  }

  form.milestones = PROJECT_TYPE_STAGES[type].map((stage) => ({ ...stage }))
}

const stagesInvalid = computed<boolean>(() =>
  form.milestones.some((stage) => !stage.name.trim() || !stage.duration_days)
)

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

function openNewEstimate(projectId: number): void {
  router.push({
    path: '/admin/estimates/create',
    query: { customer: form.customer_id, project: projectId },
  })
}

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

/** The total of the estimate the project is linked to, in minor units. */
const estimateTotal = ref<number | null>(null)

/**
 * A project started from an estimate takes over its customer, currency and
 * total: the fixed fee and the budget both start at the estimate's amount.
 */
async function prefillFromEstimate(id: number): Promise<void> {
  const { data } = await estimateService.get(id)

  estimateTotal.value = data.total
  currencyChosen.value = true

  Object.assign(form, {
    name: data.items?.[0]?.name ?? data.estimate_number,
    customer_id: data.customer_id,
    estimate_id: data.id,
    billing_type: 'fixed',
    rate: data.total,
    // The budget is in the company's currency, the estimate in its own.
    budget_amount: data.base_total ?? data.total,
    currency_id: data.currency_id,
    start_date: new Date().toISOString().slice(0, 10),
  })
}

/** Picking an estimate on the form fills the fee and budget the same way. */
async function onEstimateChosen(id: number | null): Promise<void> {
  if (isEdit.value || !id) {
    estimateTotal.value = null
    return
  }

  const { data } = await estimateService.get(id)

  estimateTotal.value = data.total
  currencyChosen.value = true

  Object.assign(form, {
    customer_id: form.customer_id ?? data.customer_id,
    name: form.name.trim() ? form.name : (data.items?.[0]?.name ?? data.estimate_number),
    billing_type: 'fixed',
    rate: data.total,
    // The budget is in the company's currency, the estimate in its own.
    budget_amount: data.base_total ?? data.total,
    currency_id: data.currency_id,
  })
}

/**
 * Switching to a fixed fee with an estimate chosen puts its total in the fee,
 * and switching away takes it out: a total is no hourly rate.
 */
watch(
  () => form.billing_type,
  (type) => {
    if (type === 'fixed' && estimateTotal.value !== null && !form.rate) {
      form.rate = estimateTotal.value
    } else if (type !== 'fixed' && estimateTotal.value !== null && form.rate === estimateTotal.value) {
      form.rate = null
    }
  }
)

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
        budget_hours: data.budget_hours,
        budget_hourly_rate: data.budget_hourly_rate,
        budget_costs: data.budget_costs,
        budget_buffer_percent: data.budget_buffer_percent,
        budget_periods: data.budget_periods,
        budget_exchange_rate: data.budget_exchange_rate,
        daily_hour_limit: data.daily_hour_limit,
        rush_fee_percent: data.rush_fee_percent,
        out_of_scope_rate: data.out_of_scope_rate,
        minimum_hours: data.minimum_hours,
        weekend_rate: data.weekend_rate,
        late_fee_percent: data.late_fee_percent,
        status: data.status,
        start_date: data.start_date,
        end_date: data.end_date,
        estimate_id: data.estimate_id,
        milestones: data.milestones ?? [],
      })
    } else if (route.query.estimate) {
      await prefillFromEstimate(Number(route.query.estimate))
    } else {
      await followCustomerCurrency()
    }
  } catch {
    // The stores have already told the person what failed.
  } finally {
    isFetchingInitialData.value = false
  }
}

const canCreateEstimate = computed<boolean>(
  () =>
    !form.estimate_id &&
    userStore.hasAbilities(ABILITIES.CREATE_ESTIMATE) &&
    userStore.hasAbilities(ABILITIES.EDIT_PROJECT)
)

/** Saves the project, then goes on to an estimate for it when asked to. */
async function submitProject(thenEstimate = false): Promise<void> {
  v$.value.$touch()

  if (v$.value.$invalid || stagesInvalid.value) {
    showStageErrors.value = true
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

      if (thenEstimate) {
        openNewEstimate(Number(route.params.id))
        return
      }
    } else {
      const { data } = await projectStore.addProject(payload)

      if (thenEstimate) {
        openNewEstimate(data.id)
        return
      }

      // From an estimate, the agreement is the next step, and it starts there.
      if (form.estimate_id) {
        router.push(`/admin/projects/${data.id}/view`)
        return
      }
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
      @submit.prevent="submitProject()"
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
              @update:model-value="followCustomerCurrency"
            />
          </BaseInputGroup>

          <BaseInputGroup
            :label="$t('projects.estimate')"
            :help-text="$t('projects.estimate_help')"
            :content-loading="isFetchingInitialData"
          >
            <BaseEstimateSelectInput
              v-if="!isFetchingInitialData"
              v-model="form.estimate_id"
              :customer-id="form.customer_id"
              @update:model-value="onEstimateChosen"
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
              @update:model-value="chooseCurrency"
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
            v-if="form.billing_type === 'hourly'"
            :label="$t('projects.minimum_hours')"
            :help-text="$t('projects.minimum_hours_help')"
            :content-loading="isFetchingInitialData"
          >
            <BaseInput v-model="form.minimum_hours" type="number" min="0" max="9999" step="any" />
          </BaseInputGroup>

          <BaseInputGroup
            v-if="form.billing_type === 'hourly'"
            :label="$t('projects.daily_hour_limit')"
            :help-text="$t('projects.daily_hour_limit_help')"
            :content-loading="isFetchingInitialData"
          >
            <BaseInput v-model="form.daily_hour_limit" type="number" min="0.25" max="24" step="0.25" />
          </BaseInputGroup>

          <BaseInputGroup
            :label="$t('projects.weekend_rate')"
            :help-text="$t('projects.weekend_rate_help')"
            :content-loading="isFetchingInitialData"
          >
            <BaseMoney
              :key="projectCurrency?.id"
              v-model="weekendRate"
              :currency="projectCurrency"
              :content-loading="isFetchingInitialData"
            />
          </BaseInputGroup>

          <BaseInputGroup
            :label="$t('projects.rush_fee')"
            :help-text="$t('projects.rush_fee_help')"
            :content-loading="isFetchingInitialData"
          >
            <BaseInput v-model="form.rush_fee_percent" type="number" min="0" max="500" step="any" />
          </BaseInputGroup>

          <BaseInputGroup
            :label="$t('projects.out_of_scope_rate')"
            :help-text="$t('projects.out_of_scope_rate_help')"
            :content-loading="isFetchingInitialData"
          >
            <BaseMoney
              :key="projectCurrency?.id"
              v-model="outOfScopeRate"
              :currency="projectCurrency"
              :content-loading="isFetchingInitialData"
            />
          </BaseInputGroup>

          <BaseInputGroup
            :label="$t('projects.late_fee')"
            :help-text="$t('projects.late_fee_help')"
            :content-loading="isFetchingInitialData"
          >
            <BaseInput v-model="form.late_fee_percent" type="number" min="0" max="100" step="any" />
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

          <BudgetCalculator
            v-if="!isFetchingInitialData"
            :form="form"
            :project-currency="projectCurrency"
            :company-currency="companyStore.selectedCompanyCurrency"
            :can-create-estimate="canCreateEstimate"
            @change="(changes) => Object.assign(form, changes)"
            @create-estimate="submitProject(true)"
            @stage-hours="(index, hours) => (form.milestones[index].estimated_hours = hours)"
          />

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

      <BaseCard class="w-full" container-class="p-4 md:p-5">
        <h2 class="text-lg font-medium text-heading">{{ $t('projects.stages') }}</h2>
        <p class="mt-1 text-sm text-muted">{{ $t('projects.stages_help') }}</p>

        <BaseInputGroup
          v-if="!isEdit"
          class="mt-4 max-w-sm"
          :label="$t('projects.project_type')"
          :help-text="$t('projects.project_type_help')"
        >
          <BaseMultiselect
            v-model="projectType"
            :options="projectTypeOptions"
            value-prop="value"
            label="label"
            track-by="label"
            :placeholder="$t('projects.project_type_placeholder')"
            class="w-full"
            @update:model-value="applyProjectType"
          />
        </BaseInputGroup>

        <ol class="mt-4 space-y-4">
          <li
            v-for="(stage, index) in form.milestones"
            :key="index"
            class="p-4 border rounded-lg border-line-default"
          >
            <div class="flex items-center justify-between mb-3">
              <span class="text-sm font-medium text-heading">
                {{ $t('projects.stage_number', { number: index + 1 }) }}
              </span>
              <div class="flex gap-1">
                <button
                  type="button"
                  class="p-2 rounded-lg text-muted hover:bg-hover disabled:opacity-40"
                  :disabled="index === 0"
                  :aria-label="$t('projects.stage_up', { number: index + 1 })"
                  @click="moveStage(index, -1)"
                >
                  <BaseIcon name="ChevronUpIcon" class="w-4 h-4" />
                </button>
                <button
                  type="button"
                  class="p-2 rounded-lg text-muted hover:bg-hover disabled:opacity-40"
                  :disabled="index === form.milestones.length - 1"
                  :aria-label="$t('projects.stage_down', { number: index + 1 })"
                  @click="moveStage(index, 1)"
                >
                  <BaseIcon name="ChevronDownIcon" class="w-4 h-4" />
                </button>
                <button
                  type="button"
                  class="p-2 rounded-lg text-muted hover:bg-hover"
                  :aria-label="$t('projects.stage_remove', { number: index + 1 })"
                  @click="form.milestones.splice(index, 1)"
                >
                  <BaseIcon name="TrashIcon" class="w-4 h-4" />
                </button>
              </div>
            </div>

            <div class="grid gap-4 md:grid-cols-2">
              <BaseInputGroup
                :label="$t('projects.stage_name')"
                required
                :error="showStageErrors && !stage.name.trim() && $t('validation.required')"
              >
                <BaseInput v-model="stage.name" :invalid="showStageErrors && !stage.name.trim()" />
              </BaseInputGroup>
              <BaseInputGroup
                :label="$t('projects.stage_time')"
                required
                :error="showStageErrors && !stage.duration_days && $t('validation.required')"
              >
                <BaseDurationInput
                  v-model="stage.duration_days"
                  :invalid="showStageErrors && !stage.duration_days"
                />
              </BaseInputGroup>
              <BaseInputGroup :label="$t('projects.description')" class="md:col-span-2">
                <BaseTextarea v-model="stage.description" :name="`stage-${index}`" rows="2" />
              </BaseInputGroup>
            </div>
          </li>
        </ol>

        <div class="flex flex-wrap items-center justify-between gap-3 mt-4">
          <BaseButton type="button" variant="primary-outline" @click="addStage">
            <template #left="slotProps">
              <BaseIcon name="PlusIcon" :class="slotProps.class" />
            </template>
            {{ $t('projects.add_stage') }}
          </BaseButton>
          <p v-if="stagesDays" class="text-sm text-body">
            {{ $t('projects.stages_total', { time: stageLabel(stagesDays) }) }}
            <template v-if="completionDate">
              {{ $t('projects.stages_completion', { date: completionDate }) }}
            </template>
          </p>
        </div>
      </BaseCard>
    </form>
  </BasePage>
</template>
