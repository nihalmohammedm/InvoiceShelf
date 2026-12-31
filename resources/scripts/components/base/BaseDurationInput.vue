<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

type Unit = 'weeks' | 'days'

interface Props {
  /** The time in days, however it was typed. */
  modelValue?: number | null
  invalid?: boolean
}

const props = withDefaults(defineProps<Props>(), { modelValue: null, invalid: false })

const emit = defineEmits<{ (e: 'update:modelValue', value: number | null): void }>()

const { t } = useI18n()

const unit = ref<Unit>('weeks')
const amount = ref<number | null>(null)

const units = computed(() => [
  { value: 'weeks', label: t('general.weeks') },
  { value: 'days', label: t('general.days') },
])

function toDays(): number | null {
  const count = Math.round(Number(amount.value))
  return count > 0 ? count * (unit.value === 'weeks' ? 7 : 1) : null
}

/** A value from outside is shown in weeks when it is whole weeks; what is being typed is left alone. */
watch(
  () => props.modelValue,
  (days) => {
    if ((days ?? null) === toDays()) {
      return
    }
    unit.value = !days || days % 7 === 0 ? 'weeks' : 'days'
    amount.value = days ? days / (unit.value === 'weeks' ? 7 : 1) : null
  },
  { immediate: true }
)

function onAmount(value: string | number): void {
  amount.value = value === '' ? null : Number(value)
  emit('update:modelValue', toDays())
}

function onUnit(value: Unit): void {
  unit.value = value
  emit('update:modelValue', toDays())
}
</script>

<template>
  <div class="flex gap-2">
    <BaseInput
      :model-value="amount ?? ''"
      type="number"
      min="1"
      step="1"
      :invalid="invalid"
      :aria-label="$t('general.duration')"
      class="w-24 shrink-0"
      @update:model-value="onAmount"
    />
    <BaseMultiselect
      :model-value="unit"
      :options="units"
      value-prop="value"
      label="label"
      :can-deselect="false"
      :aria-label="$t('general.duration_unit')"
      class="w-full"
      @update:model-value="onUnit"
    />
  </div>
</template>
