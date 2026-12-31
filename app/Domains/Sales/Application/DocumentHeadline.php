<?php

namespace App\Domains\Sales\Application;

use App\Domains\Sales\Models\Estimate;
use App\Domains\Sales\Models\Invoice;

/**
 * The one-line summary of an invoice or estimate that PDFs print: what is owed
 * and by when. Returns HTML, ready to be printed unescaped.
 */
class DocumentHeadline
{
    public static function for(Invoice|Estimate $document): string
    {
        $currency = $document->customer->currency;
        $money = fn ($amount): string => format_money_pdf($amount, $currency).' '.e($currency->code);

        if ($document instanceof Estimate) {
            return $document->expiry_date
                ? __('pdf_headline_valid_until', ['amount' => $money($document->total), 'date' => e($document->formattedExpiryDate)])
                : $money($document->total);
        }

        if ($document->isCreditNote()) {
            return __('pdf_credit_note_label').' '.$money($document->total);
        }

        return (int) $document->due_amount <= 0
            ? __('pdf_headline_paid', ['amount' => $money($document->total)])
            : __('pdf_headline_due', ['amount' => $money($document->due_amount), 'date' => e($document->formattedDueDate)]);
    }
}
