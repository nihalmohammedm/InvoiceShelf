<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { exchangeRateService } from '../../../../api/services/exchange-rate.service'
import { estimateBudget } from '../budget'
import type { BudgetInputs } from '../budget'
import type { Currency } from '../../../../types/domain/currency'

type Changes = Partial<Omit<BudgetInputs, 'milestones'>> & { budget_amount?: number | null }

interface Props {
  form: BudgetInputs & { budget_amount?: number | null }
  projectCurrency?: Currency | null
  companyCurrency?: Currency | null
  /** Offer to save the project and go on to its estimate. */
  canCreateEstimate?: boolean
}

const props = withDefaults(defineProps<Props>(), {
  projectCurrency: null,
  companyCurrency: null,
  canCreateEstimate: false,
})

const emit = defineEmits<{
  (e: 'change', changes: Changes): void
  (e: 'stageHours', index: number, hours: number | null): void
  (e: 'createEstimate'): void
}>()

const isOpen = ref<boolean>(false)

const isForeign = computed<boolean>(
  () =>
    !!props.projectCurrency &&
    !!props.companyCurrency &&
    props.projectCurrency.id !== props.companyCurrency.id
)

const estimate = computed(() => estimateBudget(props.form, isForeign.value))

const rateMissing = computed<boolean>(() => props.form.billing_type !== 'fixed' && !props.form.rate)

/** How far the fixed fee is from what the work is estimated at. */
const feeDifference = computed<number | null>(() =>
  props.form.billing_type === 'fixed' && props.form.rate && estimate.value.work > 0
    ? props.form.rate - estimate.value.total
    : null
)

const canUse = computed<boolean>(() => estimate.value.work > 0 && estimate.value.budget !== null)

const isUsed = computed<boolean>(
  () => canUse.value && props.form.budget_amount === estimate.value.budget
)

/** An emptied number input hands over an empty string. */
function toFigure(value: string | number): number | null {
  return value === '' ? null : Number(value)
}

function toMinor(value: string | number): number | null {
  return Math.round(Number(value) * 100) || null
}

// A rate belongs to one currency, so a change of currency asks for a new one.
watch(
  () => props.projectCurrency?.id,
  (id, previous) => {
    if (previous === undefined || id === previous) return
    emit('change', { budget_exchange_rate: null })
    if (isOpen.value) fetchExchangeRate()
  }
)

async function fetchExchangeRate(): Promise<void> {
  const currencyId = props.projectCurrency?.id
  if (!isForeign.value || !currencyId) return

  try {
    const { exchangeRate } = await exchangeRateService.getRate(currencyId)
    // A rate typed in while this one was on its way stays.
    const stillNeeded = props.projectCurrency?.id === currencyId && !props.form.budget_exchange_rate
    if (exchangeRate && stillNeeded) {
      emit('change', { budget_exchange_rate: exchangeRate })
    }
  } catch {
    // Without a provider the rate is typed in.
  }
}

/** The figures become the budget too, unless one was entered already. */
function createEstimate(): void {
  if (!props.form.budget_amount && canUse.value) {
    emit('change', { budget_amount: estimate.value.budget })
  }
  emit('createEstimate')
}

function toggle(): void {
  isOpen.value = !isOpen.value
  if (isOpen.value && !props.form.budget_exchange_rate) fetchExchangeRate()
}
</script>

<template>
  <div>
    <BaseButton
      type="button"
      variant="primary-outline"
      :aria-expanded="isOpen"
      @click="toggle"
    >
      <template #left="slotProps">
        <BaseIcon name="CalculatorIcon" :class="slotProps.class" />
      </template>
      {{ isOpen ? $t('projects.budget_calculator.close') : $t('projects.budget_calculator.open') }}
    </BaseButton>

    <section v-if="isOpen" class="p-4 mt-3 border rounded-lg border-line-default">
      <h3 class="font-medium text-heading">{{ $t('projects.budget_calculator.title') }}</h3>
      <p class="mt-1 text-sm text-muted">{{ $t('projects.budget_calculator.help') }}</p>

      <p v-if="rateMissing" class="mt-3 text-sm text-danger">
        {{ $t('projects.budget_calculator.rate_missing') }}
      </p>

      <div class="grid gap-4 mt-4 md:grid-cols-2">
        <BaseInputGroup
          v-if="form.billing_type === 'retainer'"
          :label="$t('projects.budget_calculator.periods')"
        >
          <BaseInput
            :model-value="form.budget_periods ?? ''"
            type="number"
            min="1"
            max="1200"
            step="1"
            @update:model-value="(value: string | number) => emit('change', { budget_periods: toFigure(value) })"
          />
        </BaseInputGroup>

        <template v-else>
          <fieldset v-if="form.milestones.length" class="md:col-span-2">
            <legend class="text-sm font-medium text-heading">
              {{ $t('projects.budget_calculator.stage_hours') }}
            </legend>
            <div class="grid gap-3 mt-2 md:grid-cols-2">
              <BaseInputGroup
                v-for="(stage, index) in form.milestones"
                :key="index"
                :label="stage.name.trim() || $t('projects.stage_number', { number: index + 1 })"
              >
                <BaseInput
                  :model-value="stage.estimated_hours ?? ''"
                  type="number"
                  min="0"
                  step="any"
                  @update:model-value="(value: string | number) => emit('stageHours', index, toFigure(value))"
                />
              </BaseInputGroup>
            </div>
          </fieldset>

          <BaseInputGroup
            v-else
            :label="$t('projects.budget_calculator.hours')"
            :help-text="$t('projects.budget_calculator.hours_help')"
          >
            <BaseInput
              :model-value="form.budget_hours ?? ''"
              type="number"
              min="0"
              step="any"
              @update:model-value="(value: string | number) => emit('change', { budget_hours: toFigure(value) })"
            />
          </BaseInputGroup>

          <BaseInputGroup
            v-if="form.billing_type === 'fixed'"
            :label="$t('projects.budget_calculator.hourly_rate')"
            :help-text="$t('projects.budget_calculator.hourly_rate_help')"
          >
            <BaseMoney
              :key="projectCurrency?.id"
              :model-value="(form.budget_hourly_rate ?? 0) / 100"
              :currency="projectCurrency"
              @update:model-value="(value: string | number) => emit('change', { budget_hourly_rate: toMinor(value) })"
            />
          </BaseInputGroup>
        </template>

        <BaseInputGroup
          :label="$t('projects.budget_calculator.costs')"
          :help-text="$t('projects.budget_calculator.costs_help')"
        >
          <BaseMoney
            :key="projectCurrency?.id"
            :model-value="(form.budget_costs ?? 0) / 100"
            :currency="projectCurrency"
            @update:model-value="(value: string | number) => emit('change', { budget_costs: toMinor(value) })"
          />
        </BaseInputGroup>

        <BaseInputGroup
          :label="$t('projects.budget_calculator.buffer')"
          :help-text="$t('projects.budget_calculator.buffer_help')"
        >
          <BaseInput
            :model-value="form.budget_buffer_percent ?? ''"
            type="number"
            min="0"
            max="500"
            step="any"
            @update:model-value="(value: string | number) => emit('change', { budget_buffer_percent: toFigure(value) })"
          />
        </BaseInputGroup>

        <BaseInputGroup
          v-if="isForeign"
          :label="$t('projects.budget_calculator.exchange_rate')"
          :help-text="
            $t('projects.budget_calculator.exchange_rate_help', {
              company: companyCurrency?.code,
              project: projectCurrency?.code,
            })
          "
        >
          <BaseInput
            :model-value="form.budget_exchange_rate ?? ''"
            type="number"
            min="0"
            step="any"
            @update:model-value="(value: string | number) => emit('change', { budget_exchange_rate: toFigure(value) })"
          />
        </BaseInputGroup>
      </div>

      <dl class="pt-4 mt-4 space-y-2 text-sm border-t border-line-light text-body">
        <div class="flex justify-between gap-4">
          <dt v-if="form.billing_type === 'retainer'">
            {{ $t('projects.budget_calculator.work_retainer') }}
          </dt>
          <dt v-else>
            {{
              $t(
                estimate.usesMinimum
                  ? 'projects.budget_calculator.work_minimum'
                  : 'projects.budget_calculator.work_hours',
                { hours: estimate.hours }
              )
            }}
          </dt>
          <dd><BaseFormatMoney :amount="estimate.work" :currency="projectCurrency" /></dd>
        </div>
        <div class="flex justify-between gap-4">
          <dt>{{ $t('projects.budget_calculator.buffer_amount') }}</dt>
          <dd><BaseFormatMoney :amount="estimate.buffer" :currency="projectCurrency" /></dd>
        </div>
        <div class="flex justify-between gap-4">
          <dt>{{ $t('projects.budget_calculator.costs') }}</dt>
          <dd><BaseFormatMoney :amount="estimate.costs" :currency="projectCurrency" /></dd>
        </div>
        <div class="flex justify-between gap-4 text-base font-semibold text-heading">
          <dt>{{ $t('projects.budget_calculator.total') }}</dt>
          <dd class="text-end">
            <BaseFormatMoney :amount="estimate.total" :currency="projectCurrency" />
            <div v-if="isForeign && estimate.budget !== null" class="text-sm font-normal text-muted">
              <BaseFormatMoney :amount="estimate.budget" :currency="companyCurrency" />
            </div>
          </dd>
        </div>
      </dl>

      <i18n-t
        v-if="feeDifference"
        :keypath="
          feeDifference > 0
            ? 'projects.budget_calculator.fee_above'
            : 'projects.budget_calculator.fee_below'
        "
        tag="p"
        scope="global"
        class="mt-3 text-sm"
        :class="feeDifference > 0 ? 'text-muted' : 'text-danger'"
      >
        <template #amount>
          <BaseFormatMoney :amount="Math.abs(feeDifference)" :currency="projectCurrency" />
        </template>
      </i18n-t>

      <div class="flex flex-wrap items-center gap-3 mt-4">
        <BaseButton
          type="button"
          :disabled="!canUse || isUsed"
          @click="emit('change', { budget_amount: estimate.budget })"
        >
          {{ $t('projects.budget_calculator.use') }}
        </BaseButton>
        <BaseButton
          v-if="canCreateEstimate"
          type="button"
          variant="primary-outline"
          :disabled="estimate.work <= 0"
          @click="createEstimate"
        >
          {{ $t('projects.budget_calculator.save_and_estimate') }}
        </BaseButton>
        <span v-if="isUsed" class="text-sm text-muted">
          {{ $t('projects.budget_calculator.used') }}
        </span>
      </div>
      <p v-if="canCreateEstimate" class="mt-2 text-sm text-muted">
        {{ $t('projects.budget_calculator.save_and_estimate_help') }}
      </p>
    </section>
  </div>
</template>
