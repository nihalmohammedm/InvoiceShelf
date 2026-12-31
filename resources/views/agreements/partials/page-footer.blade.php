{{-- Foot of every PDF page: which agreement it is, and room on the right for the page number. $pageNumber is markup, empty when the PDF engine draws the number itself. --}}
<table role="presentation" style="width: 100%; border-collapse: collapse; border-top: 1px solid #d1d5db; font-size: 10px; line-height: 14px; color: #6b7280;">
    <tr>
        <td style="padding: 6px 12px 0 0; text-align: left; vertical-align: top;">{{ $agreement->agreement_number }} · {{ \Illuminate\Support\Str::limit($agreement->title, 70) }}</td>
        <td style="width: 110px; padding: 6px 0 0 0; text-align: right; vertical-align: top; white-space: nowrap;">{!! $pageNumber !!}</td>
    </tr>
</table>
