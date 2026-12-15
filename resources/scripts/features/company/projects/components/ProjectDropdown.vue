<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { useProjectStore } from '../store'
import { useDialogStore } from '../../../../stores/dialog.store'
import { useUserStore } from '../../../../stores/user.store'
import { ABILITIES } from '../../../../config/abilities'

interface Props {
  row: { id: number; name?: string } | null
  loadData?: (() => void) | null
}

const props = withDefaults(defineProps<Props>(), {
  loadData: null,
})

const dialogStore = useDialogStore()
const { t } = useI18n()
const projectStore = useProjectStore()
const userStore = useUserStore()

function removeProject(id: number): void {
  dialogStore
    .openDialog({
      title: t('general.are_you_sure'),
      message: t('projects.confirm_delete'),
      yesLabel: t('general.ok'),
      noLabel: t('general.cancel'),
      variant: 'danger',
      hideNoButton: false,
      size: 'lg',
    })
    .then(async (res: boolean) => {
      if (res) {
        try {
          const response = await projectStore.deleteProjects({ ids: [id] })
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
  <BaseDropdown :label="row?.name ? $t('general.actions_for', { name: String(row.name) }) : ''">
    <template #activator>
      <span class="inline-flex items-center justify-center rounded-lg w-9 h-9 text-muted hover:bg-hover-strong hover:text-heading">
        <BaseIcon name="EllipsisHorizontalIcon" class="w-5 h-5" />
      </span>
    </template>

    <BaseDropdownItem v-if="row" :to="`/admin/projects/${row.id}/view`">
      <BaseIcon name="EyeIcon" class="w-5 h-5 me-3 text-subtle group-hover:text-muted" />
      {{ $t('general.view') }}
    </BaseDropdownItem>

    <BaseDropdownItem
      v-if="userStore.hasAbilities(ABILITIES.EDIT_PROJECT) && row"
      :to="`/admin/projects/${row.id}/edit`"
    >
      <BaseIcon name="PencilIcon" class="w-5 h-5 me-3 text-subtle group-hover:text-muted" />
      {{ $t('general.edit') }}
    </BaseDropdownItem>

    <BaseDropdownItem
      v-if="userStore.hasAbilities(ABILITIES.DELETE_PROJECT) && row"
      @click="removeProject(row.id)"
    >
      <BaseIcon name="TrashIcon" class="w-5 h-5 me-3 text-subtle group-hover:text-muted" />
      {{ $t('general.delete') }}
    </BaseDropdownItem>
  </BaseDropdown>
</template>
