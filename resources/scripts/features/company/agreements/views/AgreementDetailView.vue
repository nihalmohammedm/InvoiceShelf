<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useAgreementStore } from '../store'
import { useDialogStore } from '../../../../stores/dialog.store'
import { useCompanyStore } from '../../../../stores/company.store'
import { useNotificationStore } from '../../../../stores/notification.store'
import { useUserStore } from '../../../../stores/user.store'
import { ABILITIES } from '../../../../config/abilities'
import AgreementDocument from '../components/AgreementDocument.vue'
import { isEditable, isTerminable } from '../options'
import type { Agreement } from '../../../../types/domain/agreement'

const route = useRoute()
const { t } = useI18n()
const agreementStore = useAgreementStore()
const dialogStore = useDialogStore()
const companyStore = useCompanyStore()
const notificationStore = useNotificationStore()
const userStore = useUserStore()

const agreement = ref<Agreement | null>(null)
const isLoading = ref<boolean>(true)

const currency = computed(() => agreement.value?.currency ?? companyStore.selectedCompanyCurrency)

async function load(): Promise<void> {
  isLoading.value = true

  try {
    agreement.value = (await agreementStore.fetchAgreement(Number(route.params.id))).data
  } finally {
    isLoading.value = false
  }
}

const isSending = ref<boolean>(false)

function send(): void {
  if (!agreement.value) {
    return
  }

  const id = agreement.value.id
  const customer = agreement.value.customer
  const destination = customer?.email || customer?.phone || ''

  dialogStore
    .openDialog({
      title: t('agreements.send_title'),
      message: destination
        ? t('agreements.confirm_send', { to: destination })
        : t('agreements.confirm_send_no_address'),
      yesLabel: t('agreements.send'),
      noLabel: t('general.cancel'),
      variant: 'primary',
      hideNoButton: false,
      size: 'lg',
    })
    .then(async (res: boolean) => {
      if (!res) {
        return
      }

      isSending.value = true

      try {
        agreement.value = (await agreementStore.sendAgreement(id)).data
      } catch {
        // The store has already reported the refusal.
      } finally {
        isSending.value = false
      }
    })
}

async function copyLink(): Promise<void> {
  if (!agreement.value?.public_url) {
    return
  }

  try {
    await navigator.clipboard.writeText(agreement.value.public_url)
    notificationStore.showNotification({ type: 'success', message: 'agreements.link_copied' })
  } catch {
    // Copying can be blocked by the browser; the link is still on the page.
  }
}

function terminate(): void {
  if (!agreement.value) {
    return
  }

  const id = agreement.value.id

  dialogStore
    .openDialog({
      title: t('general.are_you_sure'),
      message: t('agreements.confirm_terminate'),
      yesLabel: t('general.ok'),
      noLabel: t('general.cancel'),
      variant: 'danger',
      hideNoButton: false,
      size: 'lg',
    })
    .then(async (res: boolean) => {
      if (res) {
        try {
          agreement.value = (await agreementStore.terminateAgreement(id)).data
        } catch {
          // The store has already reported the refusal.
        }
      }
    })
}

watch(() => route.params.id, load, { immediate: true })
</script>

<template>
  <BasePage>
    <BasePageHeader :help="$t('page_help.agreements')" :title="agreement?.title ?? $t('agreements.title')">
      <BaseBreadcrumb>
        <BaseBreadcrumbItem :title="$t('general.home')" to="dashboard" />
        <BaseBreadcrumbItem :title="$t('agreements.agreement', 2)" to="/admin/agreements" />
        <BaseBreadcrumbItem :title="agreement?.agreement_number ?? ''" to="#" active />
      </BaseBreadcrumb>

      <template #actions>
        <div class="flex items-center justify-end space-x-5">
          <BaseButton
            v-if="agreement && isEditable(agreement.status) && userStore.hasAbilities(ABILITIES.EDIT_AGREEMENT)"
            variant="primary-outline"
            @click="$router.push(`/admin/agreements/${agreement.id}/edit`)"
          >
            {{ $t('general.edit') }}
          </BaseButton>

          <BaseButton
            v-if="agreement && isEditable(agreement.status) && userStore.hasAbilities(ABILITIES.SEND_AGREEMENT)"
            :loading="isSending"
            :disabled="isSending"
            @click="send"
          >
            {{ $t('agreements.send') }}
          </BaseButton>

          <BaseButton
            v-if="agreement?.public_url"
            variant="primary-outline"
            @click="copyLink"
          >
            {{ $t('agreements.copy_link') }}
          </BaseButton>

          <BaseButton
            v-if="agreement?.public_pdf_url"
            variant="primary-outline"
            tag="a"
            :href="agreement.public_pdf_url"
            target="_blank"
            rel="noopener"
          >
            {{ $t('agreements.download_pdf') }}
          </BaseButton>

          <BaseButton
            v-if="agreement && isTerminable(agreement.status) && userStore.hasAbilities(ABILITIES.EDIT_AGREEMENT)"
            variant="danger"
            @click="terminate"
          >
            {{ $t('agreements.terminate') }}
          </BaseButton>
        </div>
      </template>
    </BasePageHeader>

    <div v-if="isLoading" class="text-muted">{{ $t('general.loading') }}</div>

    <template v-else-if="agreement">
      <BaseCard class="mb-6" container-class="p-4 md:p-5">
        <dl class="grid grid-cols-2 gap-4 md:grid-cols-4">
          <div>
            <dt class="text-sm text-muted">{{ $t('agreements.status') }}</dt>
            <dd class="font-medium text-heading">{{ $t(`agreements.statuses.${agreement.status}`) }}</dd>
          </div>
          <div>
            <dt class="text-sm text-muted">{{ $t('agreements.customer') }}</dt>
            <dd class="font-medium text-heading">{{ agreement.customer?.name }}</dd>
          </div>
          <div v-if="agreement.project">
            <dt class="text-sm text-muted">{{ $t('agreements.project') }}</dt>
            <dd class="font-medium text-heading">
              <router-link :to="`/admin/projects/${agreement.project.id}/view`" class="hover:text-primary-600">
                {{ agreement.project.name }}
              </router-link>
            </dd>
          </div>
          <div>
            <dt class="text-sm text-muted">{{ $t('agreements.start_date') }}</dt>
            <dd class="font-medium text-heading">{{ agreement.start_date }}</dd>
          </div>
          <div>
            <dt class="text-sm text-muted">{{ $t('agreements.end_date') }}</dt>
            <dd class="font-medium text-heading">{{ agreement.end_date ?? '-' }}</dd>
          </div>
          <div v-if="agreement.timeline?.estimate">
            <dt class="text-sm text-muted">{{ $t('agreements.estimate') }}</dt>
            <dd class="font-medium text-heading">
              <router-link
                :to="`/admin/estimates/${agreement.timeline.estimate.id}/view`"
                class="hover:text-primary-600"
              >
                {{ agreement.timeline.estimate.estimate_number }}
              </router-link>
            </dd>
          </div>
          <div v-if="agreement.timeline?.completion_date">
            <dt class="text-sm text-muted">{{ $t('agreements.expected_completion') }}</dt>
            <dd class="font-medium text-heading">{{ agreement.timeline.completion_date }}</dd>
          </div>
          <div v-if="agreement.value !== null">
            <dt class="text-sm text-muted">{{ $t('agreements.value') }}</dt>
            <dd class="font-medium text-heading">
              <BaseFormatMoney :amount="agreement.value" :currency="currency" />
            </dd>
          </div>
          <div v-if="agreement.signed_at">
            <dt class="text-sm text-muted">{{ $t('agreements.signed_by') }}</dt>
            <dd class="font-medium text-heading">{{ agreement.signed_name }}</dd>
          </div>
        </dl>
      </BaseCard>

      <BaseCard container-class="p-4 md:p-5">
        <p v-if="agreement.status === 'SIGNED'" class="mb-4 text-sm text-muted">
          {{ $t('agreements.signed_text_locked') }}
        </p>
        <AgreementDocument :agreement="agreement" />
      </BaseCard>
    </template>
  </BasePage>
</template>
