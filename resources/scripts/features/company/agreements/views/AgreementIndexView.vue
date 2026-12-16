<script setup lang="ts">
import type { ColumnDef } from '@/scripts/components/table/DataTable.vue'
import { ref, computed, reactive, onUnmounted } from 'vue'
import { debouncedWatch } from '@vueuse/core'
import { useI18n } from 'vue-i18n'
import { useAgreementStore } from '../store'
import { useDialogStore } from '../../../../stores/dialog.store'
import { useUserStore } from '../../../../stores/user.store'
import { ABILITIES } from '../../../../config/abilities'
import AgreementDropdown from '../components/AgreementDropdown.vue'
import { AGREEMENT_STATUSES } from '../options'

type TableColumn = Omit<ColumnDef, 'label'> & { label?: string }

interface FetchParams {
  page: number
  sort: { fieldName: string; order: string }
}

const agreementStore = useAgreementStore()
const dialogStore = useDialogStore()
const userStore = useUserStore()
const { t } = useI18n()

const showFilters = ref<boolean>(false)
const isFetchingInitialData = ref<boolean>(true)
const table = ref<{ refresh: () => void } | null>(null)

const filters = reactive({
  title: '',
  customer_id: null as number | null,
  status: '',
})

const showEmptyScreen = computed<boolean>(
  () => !agreementStore.totalAgreements && !isFetchingInitialData.value
)

const selectField = computed<number[]>({
  get: () => agreementStore.selectedAgreements,
  set: (value) => agreementStore.selectAgreements(value),
})

const statusOptions = computed(() =>
  AGREEMENT_STATUSES.map((value) => ({ value, label: t(`agreements.statuses.${value}`) }))
)

const columns = computed<TableColumn[]>(() => [
  { key: 'status_select', thClass: 'extra w-10', placeholderClass: 'w-10', sortable: false },
  { key: 'agreement_number', label: t('agreements.number'), thClass: 'extra', tdClass: 'font-medium text-heading', mobile: 'title' },
  { key: 'title', label: t('agreements.title_field'), mobile: 'subtitle' },
  { key: 'customer', label: t('agreements.customer'), sortable: false },
  { key: 'status', label: t('agreements.status'), mobile: 'trailing' },
  { key: 'end_date', label: t('agreements.end_date') },
  { key: 'actions', thClass: 'text-end', tdClass: 'text-end text-sm font-medium', sortable: false, mobile: 'actions' },
])

function agreementLink(row: { id?: number | string }): string {
  return `/admin/agreements/${row.id}/view`
}

debouncedWatch(filters, () => table.value?.refresh(), { debounce: 500 })

onUnmounted(() => {
  if (agreementStore.selectAllField) {
    agreementStore.selectAllAgreements()
  }
})

function clearFilter(): void {
  filters.title = ''
  filters.customer_id = null
  filters.status = ''
}

function toggleFilter(): void {
  if (showFilters.value) {
    clearFilter()
  }
  showFilters.value = !showFilters.value
}

async function fetchData({ page, sort }: FetchParams) {
  isFetchingInitialData.value = true
  const response = await agreementStore.fetchAgreements({
    search: filters.title,
    customer_id: filters.customer_id ?? '',
    status: filters.status as never,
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
      message: t('agreements.confirm_delete', 2),
      yesLabel: t('general.ok'),
      noLabel: t('general.cancel'),
      variant: 'danger',
      hideNoButton: false,
      size: 'lg',
    })
    .then(async (res: boolean) => {
      if (res) {
        try {
          await agreementStore.deleteAgreements({ ids: agreementStore.selectedAgreements })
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
    <BasePageHeader :help="$t('page_help.agreements')" :title="$t('agreements.title')">
      <BaseBreadcrumb>
        <BaseBreadcrumbItem :title="$t('general.home')" to="dashboard" />
        <BaseBreadcrumbItem :title="$t('agreements.agreement', 2)" to="#" active />
      </BaseBreadcrumb>

      <template #actions>
        <div class="flex items-center justify-end space-x-5">
          <BaseButton
            v-show="agreementStore.totalAgreements"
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

          <BaseButton variant="primary-outline" @click="$router.push('/admin/agreements/templates')">
            {{ $t('agreements.templates') }}
          </BaseButton>

          <BaseButton
            v-if="userStore.hasAbilities(ABILITIES.CREATE_AGREEMENT)"
            @click="$router.push('/admin/agreements/create')"
          >
            <template #left="slotProps">
              <BaseIcon name="PlusIcon" :class="slotProps.class" />
            </template>
            {{ $t('agreements.add_agreement') }}
          </BaseButton>
        </div>
      </template>
    </BasePageHeader>

    <BaseFilterWrapper :show="showFilters" @clear="clearFilter">
      <BaseInputGroup :label="$t('agreements.title_field')" class="text-start">
        <BaseInput v-model="filters.title" type="text" name="title" autocomplete="off" />
      </BaseInputGroup>

      <BaseInputGroup :label="$t('agreements.customer')" class="text-start">
        <BaseCustomerSelectInput v-model="filters.customer_id" can-deselect />
      </BaseInputGroup>

      <BaseInputGroup :label="$t('agreements.status')" class="text-start">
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
    </BaseFilterWrapper>

    <BaseEmptyPlaceholder
      v-show="showEmptyScreen"
      art="item"
      :ghost="4"
      :title="$t('agreements.no_agreements')"
      :description="$t('agreements.empty_description')"
    >
      <template v-if="userStore.hasAbilities(ABILITIES.CREATE_AGREEMENT)" #actions>
        <BaseButton variant="primary" @click="$router.push('/admin/agreements/create')">
          <template #left="slotProps">
            <BaseIcon name="PlusIcon" :class="slotProps.class" />
          </template>
          {{ $t('agreements.add_new_agreement') }}
        </BaseButton>
      </template>
    </BaseEmptyPlaceholder>

    <div v-show="!showEmptyScreen" class="relative table-container">
      <BaseTable
        ref="table"
        :no-results-message="$t('agreements.no_matching_agreements')"
        :data="fetchData"
        :columns="columns"
        :placeholder-count="agreementStore.totalAgreements >= 20 ? 10 : 5"
        :row-to="agreementLink"
        :selected-count="
          userStore.hasAbilities(ABILITIES.DELETE_AGREEMENT) ? agreementStore.selectedAgreements.length : 0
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
              v-model="agreementStore.selectAllField"
              :aria-label="$t('general.select_all')"
              variant="primary"
              @change="agreementStore.selectAllAgreements"
            />
          </div>
        </template>

        <template #cell-status_select="{ row }">
          <div class="relative block">
            <BaseCheckbox
              :id="row.id"
              v-model="selectField"
              :aria-label="$t('general.select_named', { name: row.data.title })"
              :value="row.data.id"
            />
          </div>
        </template>

        <template #cell-agreement_number="{ row }">
          <router-link
            :to="{ path: `agreements/${row.data.id}/view` }"
            class="font-medium text-heading hover:text-primary-600"
          >
            {{ row.data.agreement_number }}
          </router-link>
        </template>

        <template #cell-title="{ row }">
          <BaseText :text="row.data.title" />
        </template>

        <template #cell-customer="{ row }">
          <span>{{ row.data.customer?.name ?? '-' }}</span>
        </template>

        <template #cell-status="{ row }">
          <span>{{ $t(`agreements.statuses.${row.data.status}`) }}</span>
        </template>

        <template #cell-end_date="{ row }">
          <span>{{ row.data.end_date ?? '-' }}</span>
        </template>

        <template #cell-actions="{ row }">
          <AgreementDropdown :row="row.data" :load-data="() => table?.refresh()" />
        </template>
      </BaseTable>
    </div>
  </BasePage>
</template>
