<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useProjectStore } from '../store'
import { agreementService } from '../../../../api/services/agreement.service'
import { addDays, workDuration } from '../../../../utils/work-duration'
import type { Agreement } from '../../../../types/domain/agreement'
import { invoiceService } from '../../../../api/services/invoice.service'
import { useCompanyStore } from '../../../../stores/company.store'
import { useUserStore } from '../../../../stores/user.store'
import { ABILITIES } from '../../../../config/abilities'
import { formatDuration } from '../../time-entries/duration'
import type { Project, ProjectSummary } from '../../../../types/domain/project'

interface InvoiceRow {
  id: number
  invoice_number: string
  formatted_invoice_date: string
  status: string
  total: number
  due_amount: number
  currency?: unknown
}

const { t } = useI18n()
const route = useRoute()
const projectStore = useProjectStore()
const companyStore = useCompanyStore()
const userStore = useUserStore()

const project = ref<Project | null>(null)
const summary = ref<ProjectSummary | null>(null)
const invoices = ref<InvoiceRow[]>([])
const agreements = ref<Agreement[]>([])
const isLoading = ref<boolean>(true)

const currency = computed(() => companyStore.selectedCompanyCurrency)

const completionDate = computed(() => addDays(project.value?.start_date, project.value?.duration_days))

const estimatedMinutes = computed<number>(() => Math.round((project.value?.estimated_hours ?? 0) * 60))

function durationLabel(days: number): string {
  const { key, count } = workDuration(days)
  return t(key, { count }, count)
}

async function load(): Promise<void> {
  isLoading.value = true
  const id = Number(route.params.id)

  try {
    const response = await projectStore.fetchProject(id)
    project.value = response.data
    summary.value = response.meta.summary

    agreements.value = userStore.hasAbilities(ABILITIES.VIEW_AGREEMENT)
      ? (await agreementService.list({ project_id: id, limit: 'all' })).data
      : []

    const list = await invoiceService.list({ project_id: id, limit: 'all' })
    invoices.value = list.data as unknown as InvoiceRow[]
  } finally {
    isLoading.value = false
  }
}

watch(() => route.params.id, load, { immediate: true })
</script>

<template>
  <BasePage>
    <BasePageHeader :help="$t('page_help.projects')" :title="project?.name ?? $t('projects.title')">
      <BaseBreadcrumb>
        <BaseBreadcrumbItem :title="$t('general.home')" to="dashboard" />
        <BaseBreadcrumbItem :title="$t('projects.project', 2)" to="/admin/projects" />
        <BaseBreadcrumbItem :title="project?.name ?? ''" to="#" active />
      </BaseBreadcrumb>

      <template #actions>
        <div class="flex items-center justify-end space-x-5">
          <BaseButton
            v-if="project && userStore.hasAbilities(ABILITIES.EDIT_PROJECT)"
            variant="primary-outline"
            @click="$router.push(`/admin/projects/${project.id}/edit`)"
          >
            {{ $t('general.edit') }}
          </BaseButton>

          <BaseButton
            v-if="project && userStore.hasAbilities(ABILITIES.CREATE_TIME_ENTRY)"
            variant="primary-outline"
            @click="$router.push({ path: '/admin/time', query: { project: project.id } })"
          >
            {{ $t('time_entries.log_time') }}
          </BaseButton>

          <BaseButton
            v-if="
              project &&
              !project.estimate_id &&
              project.status !== 'completed' &&
              userStore.hasAbilities(ABILITIES.CREATE_ESTIMATE) &&
              userStore.hasAbilities(ABILITIES.EDIT_PROJECT)
            "
            variant="primary-outline"
            @click="
              $router.push({
                path: '/admin/estimates/create',
                query: { customer: project.customer_id, project: project.id },
              })
            "
          >
            {{ $t('projects.create_estimate') }}
          </BaseButton>

          <BaseButton
            v-if="project && userStore.hasAbilities(ABILITIES.CREATE_AGREEMENT)"
            variant="primary-outline"
            @click="
              $router.push({
                path: '/admin/agreements/create',
                query: { customer: project.customer_id, project: project.id },
              })
            "
          >
            {{ $t('projects.create_agreement') }}
          </BaseButton>

          <BaseButton
            v-if="project && userStore.hasAbilities(ABILITIES.CREATE_INVOICE)"
            @click="
              $router.push({
                path: '/admin/invoices/create',
                query: { customer: project.customer_id, project: project.id },
              })
            "
          >
            <template #left="slotProps">
              <BaseIcon name="PlusIcon" :class="slotProps.class" />
            </template>
            {{ $t('projects.create_invoice') }}
          </BaseButton>
        </div>
      </template>
    </BasePageHeader>

    <div v-if="isLoading" class="text-muted">{{ $t('general.loading') }}</div>

    <template v-else-if="project && summary">
      <BaseCard class="mb-6" container-class="p-4 md:p-5">
        <dl class="grid grid-cols-2 gap-4 md:grid-cols-4">
          <div>
            <dt class="text-sm text-muted">{{ $t('projects.customer') }}</dt>
            <dd class="font-medium text-heading">{{ project.customer?.name }}</dd>
          </div>
          <div>
            <dt class="text-sm text-muted">{{ $t('projects.billing_type') }}</dt>
            <dd class="font-medium text-heading">
              {{ $t(`projects.billing_types.${project.billing_type}`) }}
            </dd>
          </div>
          <div>
            <dt class="text-sm text-muted">{{ $t(`projects.rate_labels.${project.billing_type}`) }}</dt>
            <dd class="font-medium text-heading">
              <BaseFormatMoney
                v-if="project.rate !== null"
                :amount="project.rate"
                :currency="project.currency ?? currency"
              />
              <span v-else>-</span>
            </dd>
          </div>
          <div v-if="project.billing_type === 'hourly' && project.daily_hour_limit">
            <dt class="text-sm text-muted">{{ $t('projects.daily_hour_limit') }}</dt>
            <dd class="font-medium text-heading">{{ project.daily_hour_limit }}</dd>
          </div>
          <div v-if="project.rush_fee_percent">
            <dt class="text-sm text-muted">{{ $t('projects.rush_fee') }}</dt>
            <dd class="font-medium text-heading">{{ project.rush_fee_percent }}</dd>
          </div>
          <div v-if="project.out_of_scope_rate">
            <dt class="text-sm text-muted">{{ $t('projects.out_of_scope_rate') }}</dt>
            <dd class="font-medium text-heading">
              <BaseFormatMoney :amount="project.out_of_scope_rate" :currency="project.currency ?? currency" />
            </dd>
          </div>
          <div v-if="project.billing_type === 'hourly' && project.minimum_hours">
            <dt class="text-sm text-muted">{{ $t('projects.minimum_hours') }}</dt>
            <dd class="font-medium text-heading">{{ project.minimum_hours }}</dd>
          </div>
          <div v-if="project.weekend_rate">
            <dt class="text-sm text-muted">{{ $t('projects.weekend_rate') }}</dt>
            <dd class="font-medium text-heading">
              <BaseFormatMoney :amount="project.weekend_rate" :currency="project.currency ?? currency" />
            </dd>
          </div>
          <div v-if="project.late_fee_percent">
            <dt class="text-sm text-muted">{{ $t('projects.late_fee') }}</dt>
            <dd class="font-medium text-heading">{{ project.late_fee_percent }}</dd>
          </div>
          <div>
            <dt class="text-sm text-muted">{{ $t('projects.status') }}</dt>
            <dd class="font-medium text-heading">{{ $t(`projects.statuses.${project.status}`) }}</dd>
          </div>
          <div v-if="project.estimate">
            <dt class="text-sm text-muted">{{ $t('projects.estimate') }}</dt>
            <dd class="font-medium text-heading">
              <router-link :to="`/admin/estimates/${project.estimate.id}/view`" class="hover:text-primary-600">
                {{ project.estimate.estimate_number }}
              </router-link>
            </dd>
          </div>
          <div v-if="project.estimate && project.estimate.consumables_total > 0">
            <dt class="text-sm text-muted">{{ $t('projects.consumables') }}</dt>
            <dd class="font-medium text-heading">
              <BaseFormatMoney :amount="project.estimate.consumables_total" :currency="project.currency ?? currency" />
            </dd>
            <dd class="mt-1 text-sm text-muted">
              {{ $t('projects.your_earning') }}:
              <BaseFormatMoney
                :amount="project.estimate.total - project.estimate.consumables_total"
                :currency="project.currency ?? currency"
              />
            </dd>
          </div>
          <div v-if="project.start_date">
            <dt class="text-sm text-muted">{{ $t('projects.start_date') }}</dt>
            <dd class="font-medium text-heading">{{ project.start_date }}</dd>
          </div>
          <div v-if="project.duration_days">
            <dt class="text-sm text-muted">{{ $t('projects.expected_time') }}</dt>
            <dd class="font-medium text-heading">{{ durationLabel(project.duration_days) }}</dd>
          </div>
          <div v-if="completionDate">
            <dt class="text-sm text-muted">{{ $t('projects.expected_completion') }}</dt>
            <dd class="font-medium text-heading">{{ completionDate }}</dd>
          </div>
        </dl>

        <p v-if="project.description" class="mt-4 text-body whitespace-pre-line">
          {{ project.description }}
        </p>
      </BaseCard>

      <BaseCard class="mb-6" container-class="p-4 md:p-5">
        <dl class="grid grid-cols-2 gap-4 md:grid-cols-5">
          <div>
            <dt class="text-sm text-muted">{{ $t('projects.billed') }}</dt>
            <dd class="text-lg font-semibold text-heading">
              <BaseFormatMoney :amount="summary.billed" :currency="currency" />
            </dd>
          </div>
          <div>
            <dt class="text-sm text-muted">{{ $t('projects.paid') }}</dt>
            <dd class="text-lg font-semibold text-heading">
              <BaseFormatMoney :amount="summary.paid" :currency="currency" />
            </dd>
          </div>
          <div>
            <dt class="text-sm text-muted">{{ $t('projects.outstanding') }}</dt>
            <dd class="text-lg font-semibold text-heading">
              <BaseFormatMoney :amount="summary.due" :currency="currency" />
            </dd>
          </div>
          <div>
            <dt class="text-sm text-muted">{{ $t('projects.budget') }}</dt>
            <dd class="text-lg font-semibold text-heading">
              <BaseFormatMoney
                v-if="project.budget_amount !== null"
                :amount="project.budget_amount"
                :currency="currency"
              />
              <span v-else>-</span>
            </dd>
          </div>
          <div>
            <dt class="text-sm text-muted">{{ $t('projects.budget_remaining') }}</dt>
            <dd class="text-lg font-semibold text-heading">
              <BaseFormatMoney
                v-if="summary.budget_remaining !== null"
                :amount="summary.budget_remaining"
                :currency="currency"
              />
              <span v-else>-</span>
            </dd>
          </div>
        </dl>
      </BaseCard>

      <BaseCard v-if="userStore.hasAbilities(ABILITIES.VIEW_TIME_ENTRY)" class="mb-6" container-class="p-4 md:p-5">
        <dl class="grid grid-cols-2 gap-4" :class="project.estimated_hours ? 'md:grid-cols-4' : 'md:grid-cols-3'">
          <div v-if="project.estimated_hours">
            <dt class="text-sm text-muted">{{ $t('projects.estimated_time') }}</dt>
            <dd class="text-lg font-semibold tabular-nums text-heading">
              {{ formatDuration(estimatedMinutes) }}
            </dd>
          </div>
          <div>
            <dt class="text-sm text-muted">{{ $t('projects.logged') }}</dt>
            <dd class="text-lg font-semibold tabular-nums text-heading">
              {{ formatDuration(summary.logged_minutes) }}
            </dd>
            <dd
              v-if="estimatedMinutes && summary.logged_minutes > estimatedMinutes"
              class="mt-1 text-sm text-danger"
            >
              {{ $t('projects.over_estimate', { time: formatDuration(summary.logged_minutes - estimatedMinutes) }) }}
            </dd>
          </div>
          <div>
            <dt class="text-sm text-muted">{{ $t('projects.unbilled_time') }}</dt>
            <dd class="text-lg font-semibold tabular-nums text-heading">
              {{ formatDuration(summary.unbilled_minutes) }}
            </dd>
          </div>
          <div>
            <dt class="text-sm text-muted">{{ $t('projects.unbilled_value') }}</dt>
            <dd class="text-lg font-semibold text-heading">
              <BaseFormatMoney :amount="summary.unbilled_amount" :currency="project.currency ?? currency" />
            </dd>
          </div>
        </dl>
      </BaseCard>

      <template v-if="project.milestones?.length">
        <h2 class="mb-3 text-lg font-medium text-heading">{{ $t('projects.stages') }}</h2>
        <BaseCard class="mb-6" container-class="p-0">
          <ol class="divide-y divide-line-light">
            <li
              v-for="stage in project.milestones"
              :key="stage.id"
              class="flex items-start justify-between gap-4 px-4 py-3 md:px-5"
            >
              <div>
                <p class="font-medium text-heading">{{ stage.name }}</p>
                <p v-if="stage.description" class="text-sm whitespace-pre-line text-muted">
                  {{ stage.description }}
                </p>
              </div>
              <span class="text-sm shrink-0 text-body">{{ durationLabel(stage.duration_days ?? 0) }}</span>
            </li>
          </ol>
        </BaseCard>
      </template>

      <template v-if="agreements.length">
        <h2 class="mb-3 text-lg font-medium text-heading">{{ $t('agreements.title') }}</h2>
        <BaseCard class="mb-6" container-class="p-0">
          <ul class="divide-y divide-line-light">
            <li v-for="agreement in agreements" :key="agreement.id">
              <router-link
                :to="`/admin/agreements/${agreement.id}/view`"
                class="flex items-center justify-between gap-4 px-4 py-3 hover:bg-hover md:px-5"
              >
                <span class="font-medium text-heading">{{ agreement.agreement_number }}</span>
                <span class="text-sm text-body">{{ agreement.title }}</span>
                <span class="text-sm text-muted">{{ $t(`agreements.statuses.${agreement.status}`) }}</span>
              </router-link>
            </li>
          </ul>
        </BaseCard>
      </template>

      <h2 class="mb-3 text-lg font-medium text-heading">{{ $t('projects.invoices') }}</h2>

      <BaseCard container-class="p-0">
        <p v-if="!invoices.length" class="p-4 md:p-5 text-muted">
          {{ $t('projects.no_invoices') }}
        </p>

        <ul v-else class="divide-y divide-line-light">
          <li v-for="invoice in invoices" :key="invoice.id">
            <router-link
              :to="`/admin/invoices/${invoice.id}/view`"
              class="flex items-center justify-between px-4 py-3 hover:bg-hover md:px-5"
            >
              <span class="font-medium text-heading">{{ invoice.invoice_number }}</span>
              <span class="text-sm text-muted">{{ invoice.formatted_invoice_date }}</span>
              <BaseFormatMoney :amount="invoice.total" :currency="invoice.currency ?? currency" />
            </router-link>
          </li>
        </ul>
      </BaseCard>
    </template>
  </BasePage>
</template>
