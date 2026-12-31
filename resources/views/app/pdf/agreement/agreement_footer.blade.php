{{-- Chromium's footer, repeated on every page. It fills in the pageNumber and totalPages spans itself. --}}
<div style="box-sizing: border-box; width: 100%; height: 15mm; margin: 0; padding: 0 18mm; overflow: hidden; font-family: 'Noto Sans', Helvetica, Arial, sans-serif; -webkit-print-color-adjust: exact;">
    @include('agreements.partials.page-footer', ['pageNumber' => strtr(e($pageLabel), [
        '{page}' => '<span class="pageNumber"></span>',
        '{total}' => '<span class="totalPages"></span>',
    ])])
</div>
