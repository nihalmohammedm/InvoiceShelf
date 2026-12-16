<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { useAgreementStore } from '../store'
import { useDialogStore } from '../../../../stores/dialog.store'
import { useUserStore } from '../../../../stores/user.store'
import { ABILITIES } from '../../../../config/abilities'
import { isEditable } from '../options'
import type { Agreement } from '../../../../types/domain/agreement'

interface Props {
  row: Pick<Agreement, 'id' | 'title' | 'status'> | null
  loadData?: (() => void) | null
}

const props = withDefaults(defineProps<Props>(), {
  loadData: null,
})

const dialogStore = useDialogStore()
const { t } = useI18n()
const agreementStore = useAgreementStore()
const userStore = useUserStore()

function removeAgreement(id: number): void {
  dialogStore
    .openDialog({
      title: t('general.are_you_sure'),
      message: t('agreements.confirm_delete'),
      yesLabel: t('general.ok'),
      noLabel: t('general.cancel'),
      variant: 'danger',
      hideNoButton: false,
      size: 'lg',
    })
    .then(async (res: boolean) => {
      if (res) {
        try {
          const response = await agreementStore.deleteAgreements({ ids: [id] })
          if (response.success) {
            props.loadData?.()
          }
        } catch {
          // The store has already reported the refusal.
        }
      }
    })
}
</script>

<template>
  <BaseDropdown :label="row?.title ? $t('general.actions_for', { name: String(row.title) }) : ''">
    <template #activator>
      <span class="inline-flex items-center justify-center rounded-lg w-9 h-9 text-muted hover:bg-hover-strong hover:text-heading">
        <BaseIcon name="EllipsisHorizontalIcon" class="w-5 h-5" />
      </span>
    </template>

    <BaseDropdownItem v-if="row" :to="`/admin/agreements/${row.id}/view`">
      <BaseIcon name="EyeIcon" class="w-5 h-5 me-3 text-subtle group-hover:text-muted" />
      {{ $t('general.view') }}
    </BaseDropdownItem>

    <BaseDropdownItem
      v-if="row && isEditable(row.status) && userStore.hasAbilities(ABILITIES.EDIT_AGREEMENT)"
      :to="`/admin/agreements/${row.id}/edit`"
    >
      <BaseIcon name="PencilIcon" class="w-5 h-5 me-3 text-subtle group-hover:text-muted" />
      {{ $t('general.edit') }}
    </BaseDropdownItem>

    <BaseDropdownItem
      v-if="row && isEditable(row.status) && userStore.hasAbilities(ABILITIES.DELETE_AGREEMENT)"
      @click="removeAgreement(row.id)"
    >
      <BaseIcon name="TrashIcon" class="w-5 h-5 me-3 text-subtle group-hover:text-muted" />
      {{ $t('general.delete') }}
    </BaseDropdownItem>
  </BaseDropdown>
</template>
