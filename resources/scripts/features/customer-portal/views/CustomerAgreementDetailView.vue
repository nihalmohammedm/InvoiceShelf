<template>
  <BasePage>
    <BasePageHeader :title="agreement?.title ?? $t('agreements.title')">
      <BaseBreadcrumb>
        <BaseBreadcrumbItem
          :title="$t('agreements.agreement', 2)"
          :to="`/${store.companySlug}/customer/agreements`"
        />
      </BaseBreadcrumb>

      <template v-if="agreement" #actions>
        <BaseButton
          variant="primary-outline"
          tag="a"
          :href="agreement.public_pdf_url"
          target="_blank"
          rel="noopener"
        >
          {{ $t('agreements.download_pdf') }}
        </BaseButton>
        <BaseButton v-if="agreement.can_answer" tag="a" :href="agreement.public_url">
          {{ $t('agreements.review_and_sign') }}
        </BaseButton>
      </template>
    </BasePageHeader>

    <div v-if="isLoading" class="text-muted">{{ $t('general.loading') }}</div>

    <p v-else-if="!agreement" class="text-muted">{{ $t('agreements.not_found') }}</p>

    <template v-else>
      <BaseStatStrip :columns="3">
        <BaseStat :label="$t('agreements.status')" emphasis>
          {{ $t(`agreements.statuses.${agreement.status}`) }}
        </BaseStat>
        <BaseStat :label="$t('agreements.start_date')">{{ agreement.start_date }}</BaseStat>
        <BaseStat :label="$t('agreements.end_date')">{{ agreement.end_date ?? '-' }}</BaseStat>
      </BaseStatStrip>

      <BaseCard container-class="p-4 md:p-5">
        <p v-if="agreement.signed_at" class="mb-4 text-sm text-muted">
          {{ $t('agreements.public_signed', { name: agreement.signed_name, date: agreement.signed_at_label ?? agreement.signed_at.slice(0, 10) }) }}
        </p>
        <BaseSanitizedHtml :html="agreement.rendered_body" />
      </BaseCard>
    </template>
  </BasePage>
</template>

<script setup lang="ts">
import { ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useCustomerPortalStore } from '../store'
import type { PortalAgreement } from '../../../types/domain/agreement'

const route = useRoute()
const store = useCustomerPortalStore()

const agreement = ref<PortalAgreement | null>(null)
const isLoading = ref<boolean>(true)

async function load(): Promise<void> {
  isLoading.value = true

  try {
    agreement.value = await store.fetchAgreement(String(route.params.id))
  } catch {
    // An agreement that is not theirs reads as not found.
    agreement.value = null
  } finally {
    isLoading.value = false
  }
}

watch(() => route.params.id, load, { immediate: true })
</script>
