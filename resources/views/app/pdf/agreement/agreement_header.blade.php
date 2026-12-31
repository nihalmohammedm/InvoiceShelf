{{-- Chromium's header, repeated on every page (Gotenberg only; dompdf repeats the fixed one in agreement.blade.php). --}}
<div style="box-sizing: border-box; width: 100%; height: 36mm; margin: 0; padding: 6mm 18mm 0 18mm; overflow: hidden; font-family: 'Noto Sans', Helvetica, Arial, sans-serif; -webkit-print-color-adjust: exact;">
    @include('agreements.partials.letterhead', ['ink' => ['heading' => '#111827', 'muted' => '#6b7280', 'rule' => '#111827']])
</div>
