<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { agreementService } from '../../../../api/services/agreement.service'
import { useDialogStore } from '../../../../stores/dialog.store'
import { useNotificationStore } from '../../../../stores/notification.store'
import { useUserStore } from '../../../../stores/user.store'
import { ABILITIES } from '../../../../config/abilities'
import { handleApiError } from '../../../../utils/error-handling'
import type { AgreementTemplate } from '../../../../types/domain/agreement'

const { t } = useI18n()
const dialogStore = useDialogStore()
const notificationStore = useNotificationStore()
const userStore = useUserStore()

const templates = ref<AgreementTemplate[]>([])
const isLoading = ref<boolean>(true)
const isSaving = ref<boolean>(false)
const isInstalling = ref<boolean>(false)
const editingId = ref<number | null>(null)
const showForm = ref<boolean>(false)
const submitted = ref<boolean>(false)

const form = reactive<{ name: string; body: string }>({ name: '', body: '' })

const canWrite = computed<boolean>(() => userStore.hasAbilities(ABILITIES.EDIT_AGREEMENT))
const nameInvalid = computed<boolean>(() => submitted.value && form.name.trim() === '')
const bodyInvalid = computed<boolean>(() => submitted.value && form.body.trim() === '')

async function load(): Promise<void> {
  isLoading.value = true

  try {
    templates.value = (await agreementService.listTemplates()).data
  } catch (err: unknown) {
    handleApiError(err)
  } finally {
    isLoading.value = false
  }
}

function startNew(): void {
  editingId.value = null
  form.name = ''
  form.body = ''
  submitted.value = false
  showForm.value = true
}

function startEdit(template: AgreementTemplate): void {
  editingId.value = template.id
  form.name = template.name
  form.body = template.body
  submitted.value = false
  showForm.value = true
}

function cancel(): void {
  showForm.value = false
}

async function save(): Promise<void> {
  submitted.value = true

  if (!form.name.trim() || !form.body.trim()) {
    notificationStore.showNotification({ type: 'error', message: 'agreements.fix_errors' })
    return
  }

  isSaving.value = true

  try {
    if (editingId.value) {
      await agreementService.updateTemplate(editingId.value, { ...form })
    } else {
      await agreementService.createTemplate({ ...form })
    }

    notificationStore.showNotification({ type: 'success', message: 'agreements.template_saved' })
    showForm.value = false
    await load()
  } catch (err: unknown) {
    handleApiError(err)
  } finally {
    isSaving.value = false
  }
}

async function installStarters(): Promise<void> {
  isInstalling.value = true

  try {
    const { added } = await agreementService.installStarterTemplates()
    notificationStore.showNotification({
      type: 'success',
      message: added ? 'agreements.starters_added' : 'agreements.starters_already',
    })
    await load()
  } catch (err: unknown) {
    handleApiError(err)
  } finally {
    isInstalling.value = false
  }
}

function remove(template: AgreementTemplate): void {
  dialogStore
    .openDialog({
      title: t('general.are_you_sure'),
      message: t('agreements.confirm_delete_template'),
      yesLabel: t('general.ok'),
      noLabel: t('general.cancel'),
      variant: 'danger',
      hideNoButton: false,
      size: 'lg',
    })
    .then(async (res: boolean) => {
      if (res) {
        try {
          await agreementService.deleteTemplate(template.id)
          notificationStore.showNotification({ type: 'success', message: 'agreements.template_deleted' })
          await load()
        } catch (err: unknown) {
          handleApiError(err)
        }
      }
    })
}

onMounted(load)
</script>

<template>
  <BasePage>
    <BasePageHeader :help="$t('page_help.agreements')" :title="$t('agreements.templates')">
      <BaseBreadcrumb>
        <BaseBreadcrumbItem :title="$t('general.home')" to="dashboard" />
        <BaseBreadcrumbItem :title="$t('agreements.agreement', 2)" to="/admin/agreements" />
        <BaseBreadcrumbItem :title="$t('agreements.templates')" to="#" active />
      </BaseBreadcrumb>

      <template #actions>
        <BaseButton
          v-if="userStore.hasAbilities(ABILITIES.CREATE_AGREEMENT)"
          variant="primary-outline"
          :loading="isInstalling"
          :disabled="isInstalling"
          @click="installStarters"
        >
          {{ $t('agreements.add_starter_templates') }}
        </BaseButton>

        <BaseButton v-if="canWrite" @click="startNew">
          <template #left="slotProps">
            <BaseIcon name="PlusIcon" :class="slotProps.class" />
          </template>
          {{ $t('agreements.add_template') }}
        </BaseButton>
      </template>
    </BasePageHeader>

    <BaseCard v-if="showForm" class="mb-6 max-w-3xl" container-class="p-4 md:p-5">
      <form @submit.prevent="save">
        <BaseInputGrid layout="one-column">
          <BaseInputGroup
            :label="$t('agreements.template_name')"
            required
            :error="nameInvalid ? $t('validation.required') : ''"
          >
            <BaseInput v-model="form.name" :invalid="nameInvalid" />
          </BaseInputGroup>

          <BaseInputGroup
            :label="$t('agreements.body')"
            required
            :error="bodyInvalid ? $t('validation.required') : ''"
          >
            <BaseEditor v-model="form.body" :label="$t('agreements.body')" />
          </BaseInputGroup>
        </BaseInputGrid>

        <div class="flex justify-end gap-3 mt-4">
          <BaseButton variant="primary-outline" type="button" @click="cancel">
            {{ $t('general.cancel') }}
          </BaseButton>
          <BaseButton type="submit" :loading="isSaving" :disabled="isSaving">
            {{ $t('general.save') }}
          </BaseButton>
        </div>
      </form>
    </BaseCard>

    <div v-if="isLoading" class="text-muted">{{ $t('general.loading') }}</div>

    <p v-else-if="!templates.length && !showForm" class="text-muted">
      {{ $t('agreements.no_templates') }}
    </p>

    <ul v-else class="max-w-3xl divide-y divide-line-light">
      <li v-for="template in templates" :key="template.id" class="flex items-center justify-between py-3">
        <span class="font-medium text-heading">{{ template.name }}</span>
        <span v-if="canWrite" class="flex gap-3">
          <BaseButton size="sm" variant="primary-outline" @click="startEdit(template)">
            {{ $t('general.edit') }}
          </BaseButton>
          <BaseButton
            v-if="userStore.hasAbilities(ABILITIES.DELETE_AGREEMENT)"
            size="sm"
            variant="danger"
            @click="remove(template)"
          >
            {{ $t('general.delete') }}
          </BaseButton>
        </span>
      </li>
    </ul>
  </BasePage>
</template>
