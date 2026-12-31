<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useCompanyStore } from '../../../../stores/company.store'
import type { Agreement } from '../../../../types/domain/agreement'

/**
 * An agreement laid out as the customer receives it: letterhead, who it is for, the
 * text, and the signature lines. The same look as the customer's page and the
 * PDF (resources/views/agreements/partials), so what staff review is what the
 * customer reads.
 */
interface Props {
  agreement: Agreement
}

const props = defineProps<Props>()

const { t } = useI18n()
const companyStore = useCompanyStore()

const company = computed(() => companyStore.selectedCompany)
const companyName = computed<string>(() => company.value?.name ?? '')
const customerName = computed<string>(() => props.agreement.customer?.name ?? '')
const period = computed<string>(() =>
  props.agreement.end_date
    ? `${props.agreement.start_date} – ${props.agreement.end_date}`
    : props.agreement.start_date
)
</script>

<template>
  <div class="agr-doc">
    <div class="agr-letterhead">
      <div class="logo">
        <img v-if="company?.logo" :src="company.logo" :alt="companyName">
      </div>
      <div class="details">
        <div class="name">{{ companyName }}</div>
        <div v-for="line in agreement.letterhead ?? []" :key="line">{{ line }}</div>
      </div>
    </div>

    <header class="agr-header">
      <h1 class="agr-title">{{ customerName }}</h1>
      <p class="agr-prepared">
        {{ t('agreements.prepared_by', { company: companyName, customer: customerName }) }} | {{ period }}
      </p>
      <p class="agr-ref">{{ agreement.agreement_number }} · {{ agreement.title }}</p>
    </header>

    <BaseSanitizedHtml class="agr-body" :html="agreement.rendered_body" />

    <table class="agr-sign">
      <tbody>
        <tr>
          <td>
            <div class="label">{{ t('agreements.client_signature') }}</div>
            <img v-if="agreement.signed_at && agreement.signature_image" class="signature stamped" :src="agreement.signature_image" :alt="agreement.signed_at_label ?? ''" />
            <div v-if="agreement.signed_at" class="signed">{{ agreement.signed_name }}</div>
            <div class="line">{{ agreement.signed_at_label ?? '' }}</div>
          </td>
          <td class="gap" />
          <td class="right">
            <div class="label">{{ t('agreements.company_signatory', { company: companyName }) }}</div>
            <img v-if="company?.signature" class="signature" :src="company.signature" alt="" />
            <div v-if="agreement.company_signatory" class="signed">{{ agreement.company_signatory }}</div>
            <div class="line">{{ agreement.start_date }}</div>
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>

<style>
/* Mirrors resources/views/agreements/partials/styles.blade.php, with the theme's tokens. */
.agr-doc {
  color: var(--color-body);
  font-size: 14px;
  line-height: 1.6;
}

.agr-header {
  text-align: center;
  padding-bottom: 20px;
  margin-bottom: 24px;
  border-bottom: 1px solid var(--color-line-default);
}

.agr-letterhead {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 28px;
  padding-bottom: 10px;
  border-bottom: 2px solid var(--color-heading);
}

.agr-letterhead .logo {
  width: 34%;
}

.agr-letterhead .logo img {
  max-width: 100%;
  max-height: 60px;
}

.agr-letterhead .details {
  width: 66%;
  text-align: end;
  font-size: 10px;
  line-height: 14px;
  color: var(--color-muted);
}

.agr-letterhead .name {
  font-size: 15px;
  line-height: 20px;
  font-weight: bold;
  color: var(--color-heading);
}

.agr-title {
  font-size: 28px;
  font-weight: bold;
  color: var(--color-heading);
  margin: 0 0 8px 0;
}

.agr-prepared,
.agr-ref {
  font-size: 12px;
  color: var(--color-muted);
  margin: 0;
}

.agr-ref {
  margin-top: 4px;
}

.agr-body h1,
.agr-body h2,
.agr-body h3 {
  color: var(--color-heading);
  font-weight: bold;
  line-height: 1.3;
}

.agr-body h2 {
  font-size: 18px;
  margin: 28px 0 10px 0;
  padding-top: 22px;
  border-top: 1px solid var(--color-line-default);
}

.agr-body > h2:first-child {
  border-top: 0;
  padding-top: 0;
  margin-top: 0;
}

.agr-body h3 {
  font-size: 15px;
  margin: 18px 0 6px 0;
}

.agr-body p {
  margin: 0 0 10px 0;
}

.agr-body ul {
  margin: 0 0 10px 0;
  padding-inline-start: 22px;
  list-style: disc;
}

.agr-body ol {
  margin: 0 0 10px 0;
  padding-inline-start: 22px;
  list-style: decimal;
}

.agr-body li {
  margin-bottom: 4px;
}

/* The introduction: a quoted block is set apart as a soft box. */
.agr-body blockquote {
  margin: 0 0 26px 0;
  padding: 18px 22px;
  background: var(--color-surface-secondary);
  border-radius: 14px;
}

.agr-body blockquote h2 {
  margin-top: 0;
  padding-top: 0;
  border-top: 0;
}

.agr-body blockquote p:last-child {
  margin-bottom: 0;
}

.agr-body table {
  width: 100%;
  border-collapse: collapse;
  margin: 14px 0 18px 0;
  font-size: 12px;
}

.agr-body th,
.agr-body td {
  border: 1px solid var(--color-line-default);
  padding: 10px 12px;
  text-align: start;
  vertical-align: top;
}

.agr-body th {
  background: var(--color-surface-secondary);
  font-weight: normal;
}

.agr-body th:first-child,
.agr-body td:first-child {
  width: 30%;
}

.agr-body th:nth-child(2),
.agr-body td:nth-child(2) {
  width: 16%;
  min-width: 92px;
}

.agr-body td p,
.agr-body th p {
  margin: 0 0 4px 0;
}

.agr-body td ul,
.agr-body th ul {
  margin: 4px 0;
  padding-inline-start: 16px;
}

.agr-sign {
  width: 100%;
  margin-top: 56px;
  border-collapse: collapse;
}

.agr-sign td {
  width: 45%;
  vertical-align: bottom;
  padding: 0;
  font-size: 12px;
}

.agr-sign td.gap {
  width: 10%;
}

.agr-sign .label {
  font-weight: bold;
  color: var(--color-heading);
  padding-bottom: 28px;
}

.agr-sign .line {
  border-top: 1px solid var(--color-line-default);
  padding-top: 6px;
  color: var(--color-muted);
  min-height: 16px;
}

.agr-sign .signature {
  display: block;
  max-width: 100%;
  max-height: 72px;
  margin-bottom: 4px;
}

/* Taller, so the date and time written under the drawing can be read. */
.agr-sign .stamped {
  max-height: 110px;
}

.agr-sign .signed {
  font-size: 16px;
  font-style: italic;
  color: var(--color-heading);
  padding-bottom: 4px;
}

.agr-sign .right {
  text-align: end;
}

/* Phones: a wide table scrolls sideways inside the page instead of running off it. */
.agr-doc {
  overflow-wrap: break-word;
}

@media (max-width: 640px) {
  .agr-title {
    font-size: 22px;
  }

  .agr-body h2 {
    font-size: 16px;
    margin-top: 22px;
    padding-top: 18px;
  }

  .agr-body blockquote {
    padding: 14px 16px;
  }

  .agr-body table {
    display: block;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
  }

  .agr-body th,
  .agr-body td {
    min-width: 130px;
    padding: 8px 10px;
  }

  .agr-body th:first-child,
  .agr-body td:first-child {
    min-width: 150px;
  }

  .agr-body th:last-child,
  .agr-body td:last-child {
    min-width: 220px;
  }

  .agr-body td ul,
  .agr-body th ul {
    padding-inline-start: 14px;
  }
}
</style>
