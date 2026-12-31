{{--
    The company's letterhead: logo on one side, name and details on the other, over a rule.

    Expects $company, $logoSrc, $letterhead (lines) and $ink, the colours. Every
    style is inline because Chromium prints a PDF's header in a context of its
    own, without the document's CSS.
--}}
<table class="agr-letterhead" role="presentation" style="width: 100%; border-collapse: collapse; border-bottom: 2px solid {{ $ink['rule'] }};">
    <tr>
        <td style="width: 34%; padding: 0 12px 10px 0; vertical-align: middle; text-align: left;">
            @if ($logoSrc)
                <img src="{{ $logoSrc }}" alt="{{ $company->name }}" style="max-width: 100%; max-height: 60px;">
            @endif
        </td>
        <td style="width: 66%; padding: 0 0 10px 0; vertical-align: middle; text-align: right; font-size: 10px; line-height: 14px; color: {{ $ink['muted'] }};">
            <div style="font-size: 15px; line-height: 20px; font-weight: bold; color: {{ $ink['heading'] }};">{{ $company->name }}</div>
            @foreach ($letterhead as $line)
                <div>{{ $line }}</div>
            @endforeach
        </td>
    </tr>
</table>
