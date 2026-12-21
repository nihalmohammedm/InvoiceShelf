<?php

namespace App\Domains\Accounts\Http\Requests;

use App\Domains\Accounts\Application\MemberVisibleSettings;
use App\Domains\Sales\Application\UpiPayments;
use App\Platform\WhatsApp\WhatsAppDelivery;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The payload behind writing preferences: one map of option names to values.
 *
 * Values are not constrained, apart from the invoice payment link, which is
 * printed for customers to click and so must be a web address; the currency
 * is guarded by the controller once the books are open. The names are, a
 * little: the mail transport and module settings are refused, because each
 * has an endpoint of its own that validates it.
 */
class UpdateSettingsRequest extends FormRequest
{
    /**
     * Owner-only, but the gate that says so runs in the controller.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'settings' => [
                'bail',
                'required',
                'array',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $visibility = app(MemberVisibleSettings::class);
                    $refused = array_filter(array_keys($value), fn (int|string $key): bool => $visibility->isPrivate((string) $key));

                    if ($refused !== []) {
                        $fail('These settings have their own page and cannot be changed here: '.implode(', ', $refused).'.');
                    }
                },
            ],
            'settings.pdf_filename_format' => ['nullable', 'string', 'max:255'],
            'settings.'.WhatsAppDelivery::ENABLED_SETTING => ['sometimes', Rule::in(['YES', 'NO'])],
            'settings.'.WhatsAppDelivery::COUNTRY_CODE_SETTING => ['nullable', 'string', 'regex:/^\+?\d{1,4}$/'],
            'settings.bank_details' => ['nullable', 'string', 'max:1000'],
            'settings.default_terms_and_conditions' => ['nullable', 'string', 'max:5000'],
            'settings.document_footer' => ['nullable', 'string', 'max:300'],
            'settings.'.UpiPayments::ID_SETTING => ['nullable', 'string', 'regex:'.UpiPayments::ID_PATTERN],
            'settings.'.UpiPayments::NAME_SETTING => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'settings.'.WhatsAppDelivery::COUNTRY_CODE_SETTING => 'WhatsApp country code',
            'settings.'.UpiPayments::ID_SETTING => 'UPI ID',
            'settings.'.UpiPayments::NAME_SETTING => 'UPI payee name',
        ];
    }

    /**
     * Preferences the application keeps itself are dropped rather than refused:
     * the preferences page sends back every setting it was given, these
     * included, and nothing may change them.
     */
    protected function prepareForValidation(): void
    {
        $settings = $this->input('settings');

        if (! is_array($settings)) {
            return;
        }

        $visibility = app(MemberVisibleSettings::class);

        $this->merge(['settings' => array_filter(
            $settings,
            fn (int|string $key): bool => ! $visibility->isKeptByTheApplication((string) $key),
            ARRAY_FILTER_USE_KEY,
        )]);
    }

    /**
     * An emptied PDF filename format or bank details arrives as null
     * (ConvertEmptyStringsToNull), and a setting cannot hold null, so it is
     * stored as an empty string: PDFs named by their number, no bank details.
     */
    protected function passedValidation(): void
    {
        $settings = $this->input('settings');

        foreach (['pdf_filename_format', 'bank_details', 'default_terms_and_conditions', 'document_footer', WhatsAppDelivery::COUNTRY_CODE_SETTING, UpiPayments::ID_SETTING, UpiPayments::NAME_SETTING] as $option) {
            if (array_key_exists($option, $settings) && $settings[$option] === null) {
                $settings[$option] = '';
            }
        }

        $this->merge(['settings' => $settings]);
    }
}
