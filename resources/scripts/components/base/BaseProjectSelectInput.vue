<script setup lang="ts">
import { computed, watch } from 'vue'
import { projectService } from '../../api/services/project.service'
import type { Project } from '../../types/domain/project'

interface Props {
  modelValue?: number | null
  /** Only this customer's projects are offered; none are until one is chosen. */
  customerId?: number | null
  disabled?: boolean
}

const props = withDefaults(defineProps<Props>(), {
  modelValue: null,
  customerId: null,
  disabled: false,
})

const emit = defineEmits<{
  (e: 'update:modelValue', value: number | null): void
  (e: 'selected', project: Project | null): void
}>()

const selected = computed<number | null>({
  get: () => props.modelValue,
  set: (value) => emit('update:modelValue', value ? Number(value) : null),
})

/** A project of another customer cannot stay chosen when the customer changes. */
watch(
  () => props.customerId,
  (customerId, previous) => {
    // Only a customer that was already chosen being replaced or removed
    // clears the project; the customer arriving after load does not.
    if (previous && customerId !== previous) {
      emit('update:modelValue', null)
    }
  }
)

async function searchProjects(search: string): Promise<Project[]> {
  if (!props.customerId) {
    return []
  }

  const response = await projectService.list({
    search,
    customer_id: props.customerId,
    limit: 20,
  })

  return response.data
}

function onSelect(_value: unknown, option: Project | undefined): void {
  emit('selected', option ?? null)
}
</script>

<template>
  <BaseMultiselect
    :key="customerId ?? 'none'"
    v-model="selected"
    v-bind="$attrs"
    track-by="name"
    value-prop="id"
    label="name"
    :filter-results="false"
    resolve-on-load
    :delay="500"
    :searchable="true"
    :options="searchProjects"
    :placeholder="$t('projects.select_project')"
    :disabled="disabled || !customerId"
    can-deselect
    class="w-full"
    @select="onSelect"
  />
</template>
