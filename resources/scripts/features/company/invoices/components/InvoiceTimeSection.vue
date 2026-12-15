<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useInvoiceStore } from '../store'
import { projectService } from '../../../../api/services/project.service'
import { timeEntryService } from '../../../../api/services/time-entry.service'
import { formatDuration } from '../../time-entries/duration'
import { useCompanyStore } from '../../../../stores/company.store'
import type { TimeEntry } from '../../../../types/domain/time-entry'
import type { Project } from '../../../../types/domain/project'

/**
 * The logged time of the invoice's project that nobody has billed, with the
 * ones this invoice already bills ticked. Ticking an entry ties it to the
 * invoice on save; "Add as lines" turns the ticked entries that are not on a
 * line yet into lines of the invoice, one per rate.
 */
const invoiceStore = useInvoiceStore()
const companyStore = useCompanyStore()
const { t } = useI18n()

const entries = ref<TimeEntry[]>([])
const project = ref<Project | null>(null)
const isLoading = ref<boolean>(false)
/** Entries already turned into a line during this edit. */
const added = ref<Set<number>>(new Set())

const projectId = computed<number | null>(() => invoiceStore.newInvoice.project_id)
const invoiceId = computed<number>(() => invoiceStore.newInvoice.id ?? 0)

const selected = computed<number[]>({
  get: () => invoiceStore.newInvoice.time_entry_ids,
  set: (ids) => {
    invoiceStore.newInvoice.time_entry_ids = ids
  },
})

/** Entries ticked that this invoice did not already bill and no line covers yet. */
const pending = computed<TimeEntry[]>(() =>
  entries.value.filter(
    (entry) =>
      selected.value.includes(entry.id) &&
      entry.invoice_id !== (invoiceStore.newInvoice.id ?? -1) &&
      !added.value.has(entry.id),
  ),
)

const selectedMinutes = computed<number>(() =>
  entries.value.filter((entry) => selected.value.includes(entry.id)).reduce((sum, entry) => sum + entry.minutes, 0),
)

async function load(): Promise<void> {
  if (!projectId.value) {
    entries.value = []
    project.value = null
    return
  }

  isLoading.value = true

  try {
    const [list, detail] = await Promise.all([
      timeEntryService.list({
        project_id: projectId.value,
        billable: 1,
        available_for_invoice: invoiceId.value,
        limit: 'all',
      }),
      projectService.get(projectId.value),
    ])

    entries.value = list.data as unknown as TimeEntry[]
    project.value = detail.data
  } finally {
    isLoading.value = false
  }
}

watch([projectId, invoiceId], () => void load(), { immediate: true })

// A different project means different time. The project arriving after the
// invoice has loaded does not count as a change.
watch(projectId, (id, previous) => {
  if (previous && id !== previous) {
    selected.value = []
    added.value = new Set()
  }
})

function toggle(entry: TimeEntry, checked: boolean): void {
  selected.value = checked
    ? [...selected.value, entry.id]
    : selected.value.filter((id) => id !== entry.id)
}

function describe(rows: TimeEntry[]): string {
  return rows
    .map((entry) => [entry.entry_date, entry.note].filter(Boolean).join(' – '))
    .join('\n')
}

/**
 * One line per rate: the hours as the quantity, the rate as the price. A rate
 * in another currency than the invoice's is left off so it is never taken for
 * the invoice's own; the line then needs its price typed in.
 */
function addLines(): void {
  const rows = pending.value

  if (!rows.length || !project.value) {
    return
  }

  const sameCurrency = !project.value.currency_id || project.value.currency_id === invoiceStore.newInvoice.currency_id
  const groups = new Map<number | null, TimeEntry[]>()

  rows.forEach((entry) => {
    groups.set(entry.hourly_rate, [...(groups.get(entry.hourly_rate) ?? []), entry])
  })

  groups.forEach((group, rate) => {
    const items = invoiceStore.newInvoice.items
    const last = items[items.length - 1]
    const lastIsEmpty = !!last && !last.name && !last.item_id && !last.price

    if (!lastIsEmpty) {
      invoiceStore.addItem()
    }

    const index = invoiceStore.newInvoice.items.length - 1
    const hours = Math.round((group.reduce((sum, entry) => sum + entry.minutes, 0) / 60) * 10000) / 10000
    const price = rate !== null && sameCurrency ? rate : 0

    invoiceStore.updateItem({
      ...invoiceStore.newInvoice.items[index],
      index,
      name: project.value?.name ?? t('time_entries.line_name'),
      description: describe(group),
      quantity: hours,
      price,
      total: Math.round(hours * price),
      sub_total: Math.round(hours * price),
      unit_name: project.value?.unit?.name ?? null,
    })
  })

  rows.forEach((entry) => added.value.add(entry.id))
}
</script>

<template>
  <section v-if="projectId" class="mt-6 border glass rounded-xl">
    <header class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 border-b border-line-light md:px-5">
      <div>
        <h3 class="font-medium text-heading">{{ $t('time_entries.bill_time_title') }}</h3>
        <p class="text-xs text-muted">{{ $t('time_entries.bill_time_help') }}</p>
      </div>
      <BaseButton size="sm" type="button" variant="primary-outline" :disabled="!pending.length" @click="addLines">
        {{ $t('time_entries.add_as_lines', { count: pending.length }) }}
      </BaseButton>
    </header>

    <p v-if="!isLoading && !entries.length" class="px-4 py-5 text-sm text-muted md:px-5">
      {{ $t('time_entries.nothing_to_bill') }}
    </p>

    <ul v-else class="divide-y divide-line-light">
      <li v-for="entry in entries" :key="entry.id" class="flex items-center gap-3 px-4 py-2.5 text-sm md:px-5">
        <BaseCheckbox
          :model-value="selected.includes(entry.id)"
          :aria-label="$t('time_entries.select_entry')"
          @update:model-value="(checked: boolean) => toggle(entry, checked)"
        />
        <span class="w-24 text-muted shrink-0">{{ entry.entry_date }}</span>
        <span class="flex-1 min-w-0 truncate text-body">{{ entry.note }}</span>
        <span class="font-medium tabular-nums text-heading">{{ formatDuration(entry.minutes) }}</span>
        <BaseFormatMoney
          v-if="entry.amount !== null"
          :amount="entry.amount"
          :currency="project?.currency ?? companyStore.selectedCompanyCurrency"
          class="w-28 text-end"
        />
      </li>
    </ul>

    <footer v-if="entries.length" class="px-4 py-2.5 text-xs text-muted border-t border-line-light md:px-5">
      {{ $t('time_entries.selected_total', { total: formatDuration(selectedMinutes) }) }}
    </footer>
  </section>
</template>
