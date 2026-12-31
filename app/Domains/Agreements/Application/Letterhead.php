<?php

namespace App\Domains\Agreements\Application;

use App\Domains\Accounts\Models\Company;

/**
 * What the company's letterhead says beside its logo: the postal address, how
 * to reach the company, and its tax numbers, all from Company Info. A detail
 * that is not filled in leaves no gap behind.
 */
class Letterhead
{
    /**
     * @return list<string>
     */
    public static function lines(Company $company): array
    {
        $address = $company->address;

        $town = self::join(' ', [
            self::join(', ', [$address?->city, $address?->state]),
            $address?->zip,
        ]);

        return array_values(array_filter([
            self::join(', ', [$address?->address_street_1, $address?->address_street_2]),
            self::join(', ', [$town, $address?->country_name]),
            trim((string) $address?->phone),
            self::join(' · ', [
                filled($company->tax_id) ? __('pdf_tax_id').': '.$company->tax_id : null,
                filled($company->vat_id) ? __('pdf_vat_id').': '.$company->vat_id : null,
            ]),
        ]));
    }

    /**
     * @param  list<?string>  $parts
     */
    private static function join(string $glue, array $parts): string
    {
        return implode($glue, array_filter(array_map(fn (?string $part): string => trim((string) $part, " ,\n\r\t"), $parts), 'filled'));
    }
}
