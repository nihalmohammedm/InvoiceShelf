<script setup lang="ts">
import type { ColumnDef } from '@/scripts/components/table/DataTable.vue'
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { debouncedWatch } from '@vueuse/core'
import { useTimeEntryStore } from '../store'
import { formatDuration, parseDuration } from '../duration'
import { projectService } from '../../../../api/services/project.service'
import { useDialogStore } from '../../../../stores/dialog.store'
import { useCompanyStore } from '../../../../stores/company.store'
import { useUserStore } from '../../../../stores/user.store'
import { ABILITIES } from '../../../../config/abilities'
import type { Project } from '../../../../types/domain/project'
import type { TimeEntry } from '../../../../types/domain/time-entry'

type TableColumn = Omit<ColumnDef, 'label'> & { label?: string }

const route = useRoute()
const timeStore = useTimeEntryStore()
const dialogStore = useDialogStore()
const companyStore = useCompanyStore()
const userStore = useUserStore()
const { t } = useI18n()

const table = ref<{ refresh: () => void } | null>(null)
const projects = ref<Project[]>([])
const isSaving = ref<boolean>(false)
const editingId = ref<number | null>(null)
const durationError = ref<string>('')

const canCreate = computed<boolean>(() => userStore.hasAbilities(ABILITIES.CREATE_TIME_ENTRY))
const canEdit = computed<boolean>(() => userStore.hasAbilities(ABILITIES.EDIT_TIME_ENTRY))
const canDelete = computed<boolean>(() => userStore.hasAbilities(ABILITIES.DELETE_TIME_ENTRY))
const canManageAll = computed<boolean>(() => userStore.hasAbilities(ABILITIES.MANAGE_ALL_TIME_ENTRIES))

function today(): string {
  const now = new Date()
  const month = String(now.getMonth() + 1).padStart(2, '0')
  const day = String(now.getDate()).padStart(2, '0')

  return `${now.getFullYear()}-${month}-${day}`
}

const form = reactive({
  project_id: (route.query.project ? Number(route.query.project) : null) as number | null,
  entry_date: today(),
  duration: '',
  note: '',
  billable: true,
})

const filters = reactive({
  project_id: null as number | null,
  from_date: '',
  to_date: '',
  billed: '' as '' | 0 | 1,
})

/** Only the people who may change an entry get its edit and delete actions. */
function mayChange(entry: TimeEntry): boolean {
  return !entry.billed && (canManageAll.value || entry.user_id === userStore.currentUser?.id)
}

const columns = computed<TableColumn[]>(() => [
  { key: 'entry_date', label: t('time_entries.date'), mobile: 'title' },
  { key: 'project', label: t('time_entries.project'), sortable: false, mobile: 'subtitle' },
  { key: 'user', label: t('time_entries.person'), sortable: false },
  { key: 'note', label: t('time_entries.note'), sortable: false },
  { key: 'minutes', label: t('time_entries.duration'), align: 'end', mobile: 'trailing' },
  { key: 'amount', label: t('time_entries.amount'), align: 'end', sortable: false },
  { key: 'invoice', label: t('time_entries.invoice'), sortable: false },
  { key: 'actions', thClass: 'text-end', tdClass: 'text-end text-sm font-medium', sortable: false, mobile: 'actions' },
])

onMounted(async () => {
  const response = await projectService.list({ limit: 'all', status: 'active' })
  projects.value = response.data as Project[]
})

debouncedWatch(filters, () => table.value?.refresh(), { debounce: 300 })
watch(() => route.query.project, (id) => {
  form.project_id = id ? Number(id) : form.project_id
})

function resetForm(): void {
  editingId.value = null
  form.duration = ''
  form.note = ''
  form.billable = true
  form.entry_date = today()
  durationError.value = ''
}

function edit(entry: TimeEntry): void {
  editingId.value = entry.id
  form.project_id = entry.project_id
  form.entry_date = entry.entry_date
  form.duration = formatDuration(entry.minutes)
  form.note = entry.note ?? ''
  form.billable = entry.billable
  durationError.value = ''
}

async function save(): Promise<void> {
  const minutes = parseDuration(form.duration)

  if (minutes === null || minutes < 1 || minutes > 1440) {
    durationError.value = t('time_entries.invalid_duration')
    return
  }

  if (!form.project_id) {
    return
  }

  durationError.value = ''
  isSaving.value = true

  const payload = {
    project_id: form.project_id,
    entry_date: form.entry_date,
    minutes,
    note: form.note || null,
    billable: form.billable,
  }

  try {
    if (editingId.value) {
      await timeStore.updateEntry(editingId.value, payload)
    } else {
      await timeStore.addEntry(payload)
    }

    resetForm()
    table.value?.refresh()
  } finally {
    isSaving.value = false
  }
}

async function fetchData({ page, sort }: { page: number; sort: { fieldName: string; order: string } }) {
  const response = await timeStore.fetchEntries({
    project_id: filters.project_id ?? '',
    from_date: filters.from_date || undefined,
    to_date: filters.to_date || undefined,
    billed: filters.billed,
    orderByField: sort.fieldName || 'entry_date',
    orderBy: (sort.order as 'asc' | 'desc') || 'desc',
    page,
  })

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

function remove(entry: TimeEntry): void {
  dialogStore
    .openDialog({
      title: t('general.are_you_sure'),
      message: t('time_entries.confirm_delete'),
      yesLabel: t('general.ok'),
      noLabel: t('general.cancel'),
      variant: 'danger',
      hideNoButton: false,
      size: 'lg',
    })
    .then(async (res: boolean) => {
      if (res) {
        try {
          await timeStore.deleteEntries({ ids: [entry.id] })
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
    <BasePageHeader :help="$t('page_help.time_entries')" :title="$t('time_entries.title')">
      <BaseBreadcrumb>
        <BaseBreadcrumbItem :title="$t('general.home')" to="dashboard" />
        <BaseBreadcrumbItem :title="$t('time_entries.title')" to="#" active />
      </BaseBreadcrumb>
    </BasePageHeader>

    <!-- Log time -->
    <form
      v-if="canCreate"
      class="grid grid-cols-12 gap-4 p-4 mb-6 border glass rounded-xl md:p-5"
      @submit.prevent="save"
    >
      <BaseInputGroup class="col-span-12 md:col-span-4" :label="$t('time_entries.project')" required>
        <BaseMultiselect
          v-model="form.project_id"
          :options="projects"
          value-prop="id"
          label="name"
          track-by="name"
          searchable
          :can-deselect="false"
          :placeholder="$t('projects.select_project')"
          class="w-full"
        />
      </BaseInputGroup>

      <BaseInputGroup class="col-span-6 md:col-span-2" :label="$t('time_entries.date')" required>
        <BaseDatePicker v-model="form.entry_date" :calendar-button="true" />
      </BaseInputGroup>

      <BaseInputGroup
        class="col-span-6 md:col-span-2"
        :label="$t('time_entries.duration')"
        :help-text="$t('time_entries.duration_help')"
        :error="durationError"
        required
      >
        <BaseInput v-model="form.duration" placeholder="1:30" :invalid="!!durationError" />
      </BaseInputGroup>

      <BaseInputGroup class="col-span-12 md:col-span-4" :label="$t('time_entries.note')">
        <BaseInput v-model="form.note" />
      </BaseInputGroup>

      <div class="flex flex-wrap items-center justify-between col-span-12 gap-4">
        <label class="flex items-center gap-3 text-sm text-body">
          <BaseSwitch v-model="form.billable" />
          {{ $t('time_entries.billable') }}
        </label>

        <div class="flex items-center gap-3">
          <BaseButton v-if="editingId" type="button" variant="primary-outline" @click="resetForm">
            {{ $t('general.cancel') }}
          </BaseButton>
          <BaseButton type="submit" :loading="isSaving" :disabled="isSaving || !form.project_id">
            {{ editingId ? $t('time_entries.update') : $t('time_entries.log_time') }}
          </BaseButton>
        </div>
      </div>
    </form>

    <!-- Filters -->
    <div class="grid grid-cols-12 gap-4 mb-4">
      <BaseInputGroup class="col-span-12 md:col-span-4" :label="$t('time_entries.project')">
        <BaseMultiselect
          v-model="filters.project_id"
          :options="projects"
          value-prop="id"
          label="name"
          track-by="name"
          searchable
          :placeholder="$t('general.all')"
          class="w-full"
        />
      </BaseInputGroup>
      <BaseInputGroup class="col-span-6 md:col-span-2" :label="$t('time_entries.from')">
        <BaseDatePicker v-model="filters.from_date" :calendar-button="true" />
      </BaseInputGroup>
      <BaseInputGroup class="col-span-6 md:col-span-2" :label="$t('time_entries.to')">
        <BaseDatePicker v-model="filters.to_date" :calendar-button="true" />
      </BaseInputGroup>
      <BaseInputGroup class="col-span-12 md:col-span-4" :label="$t('time_entries.billing')">
        <BaseMultiselect
          v-model="filters.billed"
          :options="[
            { value: '', label: $t('general.all') },
            { value: 0, label: $t('time_entries.unbilled') },
            { value: 1, label: $t('time_entries.billed') },
          ]"
          value-prop="value"
          label="label"
          track-by="label"
          :can-deselect="false"
          class="w-full"
        />
      </BaseInputGroup>
    </div>

    <p class="mb-3 text-sm text-muted">
      {{ $t('time_entries.totals', { total: formatDuration(timeStore.totalMinutes), billable: formatDuration(timeStore.billableMinutes) }) }}
    </p>

    <div class="relative table-container">
      <BaseTable
        ref="table"
        :no-results-message="$t('time_entries.no_entries')"
        :data="fetchData"
        :columns="columns"
        :placeholder-count="5"
      >
        <template #cell-entry_date="{ row }">
          <span class="font-medium text-heading">{{ row.data.entry_date }}</span>
        </template>

        <template #cell-project="{ row }">
          <router-link
            v-if="row.data.project"
            :to="`/admin/projects/${row.data.project.id}/view`"
            class="hover:text-primary-600"
          >
            {{ row.data.project.name }}
          </router-link>
        </template>

        <template #cell-user="{ row }">
          <span>{{ row.data.user?.name ?? '-' }}</span>
        </template>

        <template #cell-note="{ row }">
          <BaseText :text="row.data.note ?? ''" />
          <span v-if="!row.data.billable" class="ms-2 text-xs text-muted">
            {{ $t('time_entries.non_billable') }}
          </span>
        </template>

        <template #cell-minutes="{ row }">
          <span class="font-medium tabular-nums text-heading">{{ formatDuration(row.data.minutes) }}</span>
        </template>

        <template #cell-amount="{ row }">
          <BaseFormatMoney
            v-if="row.data.amount !== null && row.data.billable"
            :amount="row.data.amount"
            :currency="companyStore.selectedCompanyCurrency"
          />
          <span v-else>-</span>
        </template>

        <template #cell-invoice="{ row }">
          <router-link
            v-if="row.data.invoice"
            :to="`/admin/invoices/${row.data.invoice.id}/view`"
            class="hover:text-primary-600"
          >
            {{ row.data.invoice.invoice_number }}
          </router-link>
          <span v-else>-</span>
        </template>

        <template #cell-actions="{ row }">
          <div v-if="mayChange(row.data)" class="flex items-center justify-end gap-2">
            <BaseButton v-if="canEdit" size="xs" variant="white" type="button" @click="edit(row.data)">
              {{ $t('general.edit') }}
            </BaseButton>
            <BaseButton v-if="canDelete" size="xs" variant="white" type="button" @click="remove(row.data)">
              {{ $t('general.delete') }}
            </BaseButton>
          </div>
        </template>
      </BaseTable>
    </div>
  </BasePage>
</template>
