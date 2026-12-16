<template>
  <BasePage>
    <BasePageHeader :title="$t('agreements.title')">
      <BaseBreadcrumb>
        <BaseBreadcrumbItem
          :title="$t('general.home')"
          :to="`/${store.companySlug}/customer/dashboard`"
        />
        <BaseBreadcrumbItem :title="$t('agreements.agreement', 2)" to="#" active />
      </BaseBreadcrumb>
    </BasePageHeader>

    <BaseEmptyPlaceholder
      v-if="showEmptyScreen"
      art="estimate"
      :ghost="5"
      :title="$t('agreements.no_agreements')"
      :description="$t('agreements.portal_empty_description')"
    />

    <div v-show="!showEmptyScreen" class="relative table-container">
      <BaseTable
        ref="tableRef"
        :data="fetchData"
        :columns="columns"
        :placeholder-count="store.totalAgreements >= 20 ? 10 : 5"
        :row-to="agreementLink"
      >
        <template #cell-agreement_number="{ row }">
          <router-link
            :to="{ path: `agreements/${row.data.id}/view` }"
            class="font-medium text-primary-600 hover:text-primary-700"
          >
            {{ row.data.agreement_number }}
          </router-link>
        </template>

        <template #cell-title="{ row }">
          <BaseText :text="row.data.title" />
        </template>

        <template #cell-status="{ row }">
          <span>{{ $t(`agreements.statuses.${row.data.status}`) }}</span>
        </template>

        <template #cell-end_date="{ row }">
          <span>{{ row.data.end_date ?? '-' }}</span>
        </template>

        <template #cell-actions="{ row }">
          <BaseDropdown>
            <template #activator>
              <BaseIcon name="EllipsisHorizontalIcon" class="h-5 text-muted" />
            </template>
            <BaseDropdownItem :to="`agreements/${row.data.id}/view`">
              <BaseIcon name="EyeIcon" class="h-5 me-3 text-body" />
              {{ $t('general.view') }}
            </BaseDropdownItem>
          </BaseDropdown>
        </template>
      </BaseTable>
    </div>
  </BasePage>
</template>

<script setup lang="ts">
import type { ColumnDef } from '@/scripts/components/table/DataTable.vue'
import { ref, computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useCustomerPortalStore } from '../store'
import type { PortalAgreement } from '../../../types/domain/agreement'

const store = useCustomerPortalStore()
const { t } = useI18n()

const isFetchingInitialData = ref<boolean>(true)
const tableRef = ref<{ refresh: () => void } | null>(null)

const showEmptyScreen = computed<boolean>(
  () => !store.totalAgreements && !isFetchingInitialData.value,
)

type TableColumn = Omit<ColumnDef, 'label'> & { label?: string }

const columns = computed<TableColumn[]>(() => [
  { key: 'agreement_number', label: t('agreements.number'), thClass: 'extra', tdClass: 'font-medium text-heading', mobile: 'title' },
  { key: 'title', label: t('agreements.title_field'), mobile: 'subtitle' },
  { key: 'status', label: t('agreements.status'), mobile: 'trailing' },
  { key: 'end_date', label: t('agreements.end_date') },
  { key: 'actions', thClass: 'text-end', tdClass: 'text-end text-sm font-medium', sortable: false, mobile: 'actions' },
])

function agreementLink(row: { id?: number | string }): string {
  return `/${store.companySlug}/customer/agreements/${row.id}/view`
}

interface FetchParams {
  page: number
}

interface FetchResult {
  data: PortalAgreement[]
  pagination: {
    totalPages: number
    currentPage: number
    totalCount: number
    limit: number
  }
}

async function fetchData({ page }: FetchParams): Promise<FetchResult> {
  isFetchingInitialData.value = true
  const response = await store.fetchAgreements({ page })
  isFetchingInitialData.value = false

  return {
    data: response.data.data,
    pagination: {
      totalPages: response.data.meta.last_page,
      currentPage: page,
      totalCount: response.data.meta.total,
      limit: 10,
    },
  }
}
</script>
