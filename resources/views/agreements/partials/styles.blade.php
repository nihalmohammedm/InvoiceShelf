{{-- The look of an agreement document, shared by the customer's page and the PDF. $web picks the theme's colour tokens; the PDF needs fixed colours. --}}
@php
    $c = $web
        ? ['heading' => 'var(--color-heading)', 'body' => 'var(--color-body)', 'muted' => 'var(--color-muted)', 'line' => 'var(--color-line-default)', 'box' => 'var(--color-surface-secondary)', 'head' => 'var(--color-surface-secondary)']
        : ['heading' => '#111827', 'body' => '#1f2937', 'muted' => '#6b7280', 'line' => '#e5e7eb', 'box' => '#f9fafb', 'head' => '#f9fafb'];
@endphp
<style type="text/css">
    .agr-doc { color: {{ $c['body'] }}; font-size: 14px; line-height: 1.6; }
    .agr-header { text-align: center; padding-bottom: 20px; margin-bottom: 24px; border-bottom: 1px solid {{ $c['line'] }}; }
    .agr-letterhead { margin-bottom: 28px; }
    .agr-title { font-size: 28px; font-weight: bold; color: {{ $c['heading'] }}; margin: 0 0 8px 0; }
    .agr-prepared { font-size: 12px; color: {{ $c['muted'] }}; margin: 0; }
    .agr-ref { font-size: 12px; color: {{ $c['muted'] }}; margin: 4px 0 0 0; }

    .agr-body h1, .agr-body h2, .agr-body h3 { color: {{ $c['heading'] }}; font-weight: bold; line-height: 1.3; page-break-after: avoid; }
    .agr-body h2 { font-size: 18px; margin: 28px 0 10px 0; padding-top: 22px; border-top: 1px solid {{ $c['line'] }}; }
    .agr-body > h2:first-child { border-top: 0; padding-top: 0; margin-top: 0; }
    .agr-body h3 { font-size: 15px; margin: 18px 0 6px 0; }
    .agr-body p { margin: 0 0 10px 0; }
    .agr-body ul, .agr-body ol { margin: 0 0 10px 0; padding-left: 22px; }
    .agr-body li { margin-bottom: 4px; }

    /* The introduction: a quoted block is set apart as a soft box. */
    .agr-body blockquote { margin: 0 0 26px 0; padding: 18px 22px; background: {{ $c['box'] }}; border-radius: 14px; }
    .agr-body blockquote h2 { margin-top: 0; padding-top: 0; border-top: 0; }
    .agr-body blockquote p:last-child { margin-bottom: 0; }

    .agr-body table { width: 100%; border-collapse: collapse; margin: 14px 0 18px 0; font-size: 12px; }
    .agr-body th, .agr-body td { border: 1px solid {{ $c['line'] }}; padding: 10px 12px; text-align: left; vertical-align: top; }
    .agr-body th { background: {{ $c['head'] }}; font-weight: normal; color: {{ $c['body'] }}; }
    .agr-body th:first-child, .agr-body td:first-child { width: 30%; }
    .agr-body th:nth-child(2), .agr-body td:nth-child(2) { width: 16%; min-width: 92px; }
    .agr-body td p, .agr-body th p { margin: 0 0 4px 0; }
    .agr-body td ul, .agr-body th ul { margin: 4px 0; padding-left: 16px; }

    .agr-sign { page-break-inside: avoid; width: 100%; margin-top: 56px; border-collapse: collapse; }
    .agr-sign td { width: 45%; vertical-align: top; padding: 0; font-size: 12px; }
    .agr-sign td.gap { width: 10%; }
    /* The signing area: one height on both sides, its content sitting at the bottom, on the line. */
    .agr-sign .area { width: 100%; height: 195px; border-collapse: collapse; }
    .agr-sign .area td { width: auto; height: 195px; vertical-align: bottom; padding: 0; }
    .agr-sign .label { font-weight: bold; color: {{ $c['heading'] }}; padding-bottom: 8px; }
    .agr-sign .line { border-top: 1px solid {{ $c['line'] }}; padding-top: 6px; color: {{ $c['muted'] }}; min-height: 16px; }
    .agr-sign .signed { font-size: 16px; font-style: italic; color: {{ $c['heading'] }}; padding-bottom: 4px; }
    .agr-sign .signature { display: block; max-width: 100%; max-height: 72px; margin-bottom: 4px; background: #fff; }
    /* Taller, so the date and time written under the drawing can be read. */
    .agr-sign .stamped { max-height: 110px; }
    .agr-sign .right { text-align: right; }
    .agr-sign .right .area td { text-align: right; }
    .agr-sign .right .signature { margin-left: auto; }
    /* The company stamp is printed larger than a hand-drawn signature. */
    .agr-sign .right .stamped { max-height: 140px; }

    @if (! $web)
    /* Pages: a table moves to the next page whole, and the signatures keep the closing words with them. */
    .agr-body table, .agr-body tr, .agr-body li, .agr-closing { page-break-inside: avoid; }
    .agr-closing .agr-body > h2:first-child { margin-top: 28px; padding-top: 22px; border-top: 1px solid {{ $c['line'] }}; }
    @endif

    @if ($web)
    /* Phones: a wide table scrolls sideways inside the page instead of running off it. */
    .agr-doc { overflow-wrap: break-word; }
    @media (max-width: 640px) {
        .agr-title { font-size: 22px; }
        .agr-body h2 { font-size: 16px; margin-top: 22px; padding-top: 18px; }
        .agr-body blockquote { padding: 14px 16px; }
        .agr-body table { display: block; overflow-x: auto; -webkit-overflow-scrolling: touch; }
        .agr-body th, .agr-body td { min-width: 130px; padding: 8px 10px; }
        .agr-body th:first-child, .agr-body td:first-child { min-width: 150px; }
        .agr-body th:last-child, .agr-body td:last-child { min-width: 220px; }
        .agr-body td ul, .agr-body th ul { padding-left: 14px; }
        .agr-sign td { font-size: 11px; }
    }
    @endif
</style>
