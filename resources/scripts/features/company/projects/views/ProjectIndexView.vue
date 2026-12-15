<script setup lang="ts">
import type { ColumnDef } from '@/scripts/components/table/DataTable.vue'
import { ref, computed, reactive, onUnmounted } from 'vue'
import { debouncedWatch } from '@vueuse/core'
import { useI18n } from 'vue-i18n'
import { useProjectStore } from '../store'
import { useDialogStore } from '../../../../stores/dialog.store'
import { useCompanyStore } from '../../../../stores/company.store'
import { useUserStore } from '../../../../stores/user.store'
import { ABILITIES } from '../../../../config/abilities'
import ProjectDropdown from '../components/ProjectDropdown.vue'
import { PROJECT_STATUSES, PROJECT_BILLING_TYPES } from '../options'

type TableColumn = Omit<ColumnDef, 'label'> & { label?: string }

interface FetchParams {
  page: number
  sort: { fieldName: string; order: string }
}

const projectStore = useProjectStore()
const companyStore = useCompanyStore()
const dialogStore = useDialogStore()
const userStore = useUserStore()
const { t } = useI18n()

const showFilters = ref<boolean>(false)
const isFetchingInitialData = ref<boolean>(true)
const table = ref<{ refresh: () => void } | null>(null)

const filters = reactive({
  name: '',
  customer_id: null as number | null,
  status: '',
  billing_type: '',
})

const showEmptyScreen = computed<boolean>(
  () => !projectStore.totalProjects && !isFetchingInitialData.value
)

const selectField = computed<number[]>({
  get: () => projectStore.selectedProjects,
  set: (value) => projectStore.selectProjects(value),
})

const statusOptions = computed(() =>
  PROJECT_STATUSES.map((value) => ({ value, label: t(`projects.statuses.${value}`) }))
)
const billingOptions = computed(() =>
  PROJECT_BILLING_TYPES.map((value) => ({ value, label: t(`projects.billing_types.${value}`) }))
)

const columns = computed<TableColumn[]>(() => [
  { key: 'status_select', thClass: 'extra w-10', placeholderClass: 'w-10', sortable: false },
  { key: 'name', label: t('projects.name'), thClass: 'extra', tdClass: 'font-medium text-heading', mobile: 'title' },
  { key: 'customer', label: t('projects.customer'), sortable: false, mobile: 'subtitle' },
  { key: 'billing_type', label: t('projects.billing_type') },
  { key: 'rate', label: t('projects.rate'), align: 'end', mobile: 'trailing' },
  { key: 'status', label: t('projects.status') },
  { key: 'actions', thClass: 'text-end', tdClass: 'text-end text-sm font-medium', sortable: false, mobile: 'actions' },
])

function projectLink(row: { id?: number | string }): string {
  return `/admin/projects/${row.id}/view`
}

debouncedWatch(filters, () => table.value?.refresh(), { debounce: 500 })

onUnmounted(() => {
  if (projectStore.selectAllField) {
    projectStore.selectAllProjects()
  }
})

function clearFilter(): void {
  filters.name = ''
  filters.customer_id = null
  filters.status = ''
  filters.billing_type = ''
}

function toggleFilter(): void {
  if (showFilters.value) {
    clearFilter()
  }
  showFilters.value = !showFilters.value
}

async function fetchData({ page, sort }: FetchParams) {
  isFetchingInitialData.value = true
  const response = await projectStore.fetchProjects({
    search: filters.name,
    customer_id: filters.customer_id ?? '',
    status: filters.status as never,
    billing_type: filters.billing_type as never,
    orderByField: sort.fieldName || 'created_at',
    orderBy: (sort.order as 'asc' | 'desc') || 'desc',
    page,
  })
  isFetchingInitialData.value = false

  return {
    data: response.data,
    pagination: {
      totalPages: response.meta.last_page,
      currentPage: page,
      totalCount: response.meta.total,
      limit: 10,
    },
  }
}

function removeSelected(): void {
  dialogStore
    .openDialog({
      title: t('general.are_you_sure'),
      message: t('projects.confirm_delete', 2),
      yesLabel: t('general.ok'),
      noLabel: t('general.cancel'),
      variant: 'danger',
      hideNoButton: false,
      size: 'lg',
    })
    .then(async (res: boolean) => {
      if (res) {
        try {
          await projectStore.deleteProjects({ ids: projectStore.selectedProjects })
          table.value?.refresh()
        } catch {
          // The store has already reported the refusal.
        }
      }
    })
}
</script>

<template>
  <BasePage>
    <BasePageHeader :help="$t('page_help.projects')" :title="$t('projects.title')">
      <BaseBreadcrumb>
        <BaseBreadcrumbItem :title="$t('general.home')" to="dashboard" />
        <BaseBreadcrumbItem :title="$t('projects.project', 2)" to="#" active />
      </BaseBreadcrumb>

      <template #actions>
        <div class="flex items-center justify-end space-x-5">
          <BaseButton
            v-show="projectStore.totalProjects"
            variant="primary-outline"
            :aria-expanded="showFilters"
            @click="toggleFilter"
          >
            {{ $t('general.filter') }}
            <template #right="slotProps">
              <BaseIcon v-if="!showFilters" :class="slotProps.class" name="FunnelIcon" />
              <BaseIcon v-else name="XMarkIcon" :class="slotProps.class" />
            </template>
          </BaseButton>

          <BaseButton
            v-if="userStore.hasAbilities(ABILITIES.CREATE_PROJECT)"
            @click="$router.push('/admin/projects/create')"
          >
            <template #left="slotProps">
              <BaseIcon name="PlusIcon" :class="slotProps.class" />
            </template>
            {{ $t('projects.add_project') }}
          </BaseButton>
        </div>
      </template>
    </BasePageHeader>

    <BaseFilterWrapper :show="showFilters" @clear="clearFilter">
      <BaseInputGroup :label="$t('projects.name')" class="text-start">
        <BaseInput v-model="filters.name" type="text" name="name" autocomplete="off" />
      </BaseInputGroup>

      <BaseInputGroup :label="$t('projects.customer')" class="text-start">
        <BaseCustomerSelectInput v-model="filters.customer_id" can-deselect />
      </BaseInputGroup>

      <BaseInputGroup :label="$t('projects.status')" class="text-start">
        <BaseMultiselect
          v-model="filters.status"
          :options="statusOptions"
          value-prop="value"
          label="label"
          track-by="label"
          :placeholder="$t('general.all')"
          class="w-full"
        />
      </BaseInputGroup>

      <BaseInputGroup :label="$t('projects.billing_type')" class="text-start">
        <BaseMultiselect
          v-model="filters.billing_type"
          :options="billingOptions"
          value-prop="value"
          label="label"
          track-by="label"
          :placeholder="$t('general.all')"
          class="w-full"
        />
      </BaseInputGroup>
    </BaseFilterWrapper>

    <BaseEmptyPlaceholder
      v-show="showEmptyScreen"
      art="item"
      :ghost="4"
      :title="$t('projects.no_projects')"
      :description="$t('projects.empty_description')"
    >
      <template v-if="userStore.hasAbilities(ABILITIES.CREATE_PROJECT)" #actions>
        <BaseButton variant="primary" @click="$router.push('/admin/projects/create')">
          <template #left="slotProps">
            <BaseIcon name="PlusIcon" :class="slotProps.class" />
          </template>
          {{ $t('projects.add_new_project') }}
        </BaseButton>
      </template>
    </BaseEmptyPlaceholder>

    <div v-show="!showEmptyScreen" class="relative table-container">
      <BaseTable
        ref="table"
        :no-results-message="$t('projects.no_matching_projects')"
        :data="fetchData"
        :columns="columns"
        :placeholder-count="projectStore.totalProjects >= 20 ? 10 : 5"
        :row-to="projectLink"
        :selected-count="
          userStore.hasAbilities(ABILITIES.DELETE_PROJECT) ? projectStore.selectedProjects.length : 0
        "
      >
        <template #bulk-actions>
          <BaseButton size="xs" variant="white" @click="removeSelected">
            <template #left="slotProps">
              <BaseIcon name="TrashIcon" :class="slotProps.class" />
            </template>
            {{ $t('general.delete') }}
          </BaseButton>
        </template>

        <template #header>
          <div class="absolute items-center start-6 top-3.5 select-none">
            <BaseCheckbox
              v-model="projectStore.selectAllField"
              :aria-label="$t('general.select_all')"
              variant="primary"
              @change="projectStore.selectAllProjects"
            />
          </div>
        </template>

        <template #cell-status_select="{ row }">
          <div class="relative block">
            <BaseCheckbox
              :id="row.id"
              v-model="selectField"
              :aria-label="$t('general.select_named', { name: row.data.name })"
              :value="row.data.id"
            />
          </div>
        </template>

        <template #cell-name="{ row }">
          <router-link
            :to="{ path: `projects/${row.data.id}/view` }"
            class="font-medium text-heading hover:text-primary-600"
          >
            <BaseText :text="row.data.name" />
          </router-link>
        </template>

        <template #cell-customer="{ row }">
          <span>{{ row.data.customer?.name ?? '-' }}</span>
        </template>

        <template #cell-billing_type="{ row }">
          <span>{{ $t(`projects.billing_types.${row.data.billing_type}`) }}</span>
        </template>

        <template #cell-rate="{ row }">
          <BaseFormatMoney
            v-if="row.data.rate !== null"
            :amount="row.data.rate"
            :currency="row.data.currency ?? companyStore.selectedCompanyCurrency"
          />
          <span v-else>-</span>
        </template>

        <template #cell-status="{ row }">
          <span>{{ $t(`projects.statuses.${row.data.status}`) }}</span>
        </template>

        <template #cell-actions="{ row }">
          <ProjectDropdown :row="row.data" :load-data="() => table?.refresh()" />
        </template>
      </BaseTable>
    </div>
  </BasePage>
</template>
