<?php

namespace App\Domains\Sales\Application;

use App\Domains\Accounts\Models\CompanySetting;
use App\Domains\Sales\Models\Invoice;
use App\Platform\Pdf\Rendering\QrCode;

/**
 * The UPI QR code printed on an invoice, so a customer in India can pay it
 * from any UPI app.
 *
 * The company saves its UPI ID (a virtual payment address such as
 * name@bank) and the name to show as payee. For an INR invoice with a
 * balance left, the QR encodes a `upi://pay` link with the amount and the
 * invoice number filled in. UPI only moves rupees, so invoices in any other
 * currency, credit notes and settled invoices get nothing. Like the payment
 * link, this only points at where to pay: payments are still recorded by hand.
 */
class UpiPayments
{
    public const ID_SETTING = 'upi_id';

    public const NAME_SETTING = 'upi_payee_name';

    /**
     * What a UPI ID looks like: a handle, an @, and the bank's code.
     */
    public const ID_PATTERN = '/^[a-zA-Z0-9.\-_]{2,256}@[a-zA-Z0-9]{2,64}$/';

    /**
     * @return array{id: string, name: string, uri: string, qr: string}|null
     */
    public function forInvoice(Invoice $invoice): ?array
    {
        if ($invoice->isCreditNote() || (int) $invoice->due_amount <= 0) {
            return null;
        }

        if (strtoupper((string) $invoice->currency?->code) !== 'INR') {
            return null;
        }

        $id = trim((string) CompanySetting::getSetting(self::ID_SETTING, $invoice->company_id));

        if (preg_match(self::ID_PATTERN, $id) !== 1) {
            return null;
        }

        $name = trim((string) CompanySetting::getSetting(self::NAME_SETTING, $invoice->company_id));

        $query = [
            'pa' => $id,
            'pn' => $name,
            'am' => number_format((int) $invoice->due_amount / 100, 2, '.', ''),
            'cu' => 'INR',
            'tn' => 'Invoice '.$invoice->invoice_number,
        ];

        $uri = 'upi://pay?'.implode('&', array_map(
            fn (string $key, string $value): string => $key.'='.str_replace('%40', '@', rawurlencode($value)),
            array_keys(array_filter($query, fn (string $value): bool => $value !== '')),
            array_filter($query, fn (string $value): bool => $value !== ''),
        ));

        return [
            'id' => $id,
            'name' => $name,
            'uri' => $uri,
            'qr' => QrCode::svgDataUri($uri),
        ];
    }
}
