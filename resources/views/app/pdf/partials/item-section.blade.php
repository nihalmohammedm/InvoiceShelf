{{--
    The divider and section heading a line can carry, printed as rows above it.
    Expects $item and $columns, the number of columns in the items table.
    Borders sit on the cell: dompdf ignores them on a row.
--}}
@if ($item->divider_before)
    <tr>
        <td colspan="{{ $columns }}" style="padding: 8px 0 0; border-bottom: 1px solid #b0b0b0; font-size: 1px; line-height: 1px;">&nbsp;</td>
    </tr>
@endif
@if (filled($item->section_heading))
    <tr style="page-break-after: avoid;">
        <td colspan="{{ $columns }}" style="padding: 12px 0 2px; text-align: left; font-size: 13px; font-weight: bold;">{{ $item->section_heading }}</td>
    </tr>
@endif
