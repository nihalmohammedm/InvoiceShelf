<?php

namespace App\Domains\Sales\Http\Requests;

use App\Domains\Accounts\Models\CompanySetting;
use App\Domains\Contacts\Models\Customer;
use App\Domains\Metadata\Http\Requests\Concerns\ValidatesCustomFields;
use App\Domains\Projects\Models\TimeEntry;
use App\Domains\Sales\Application\Composition\InvoiceAttributes;
use App\Domains\Sales\Models\Invoice;
use App\Platform\Pdf\Rules\PdfTemplateExists;
use App\Rules\BelongsToCompany;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\Validator;

/**
 * Validates the invoice write surface and assembles the attributes the service
 * layer persists. Money arrives as integer minor units.
 */
class InvoicesRequest extends FormRequest
{
    use Concerns\ValidatesDocumentTaxPlaceholders;
    use ValidatesCustomFields;

    /**
     * Gatekeeping happens in the controller, against the invoice itself.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'invoice_date' => 'required',
            'due_date' => 'nullable',
            'customer_id' => ['required', new BelongsToCompany('customers', $this->header('company'))],
            'project_id' => ['nullable', $this->projectOfCustomer()],
            'time_entry_ids' => ['sometimes', 'array'],
            'time_entry_ids.*' => ['integer', $this->billableTimeOfProject()],
            'invoice_number' => ['required', $this->uniqueNumber()],
            'exchange_rate' => $this->foreignCurrency() ? 'required' : 'nullable',
            'discount' => 'numeric|required',
            'discount_val' => 'integer|required',
            'sub_total' => 'numeric|required',
            'total' => 'numeric|max:999999999999|required',
            'tax' => 'required',
            'template_name' => ['required', new PdfTemplateExists('invoice')],
            'items' => 'required|array',
            'items.*' => 'required|max:255',
            'items.*.description' => 'nullable',
            'items.*.name' => 'required',
            'items.*.quantity' => 'numeric|required',
            'items.*.price' => 'numeric|required',
            'items.*.item_id' => ['nullable', new BelongsToCompany('items', $this->header('company'))],
            'items.*.section_heading' => ['nullable', 'string', 'max:255'],
            'items.*.divider_before' => ['sometimes', 'boolean'],
            'items.*.is_consumable' => ['sometimes', 'boolean'],
            'items.*.entry_price' => ['nullable', 'integer'],
            'items.*.entry_currency_id' => ['nullable', 'integer', 'exists:currencies,id'],
            'items.*.expense_id' => ['nullable', new BelongsToCompany('expenses', $this->header('company'))],
            'items.*.bill_id' => ['nullable', new BelongsToCompany('bills', $this->header('company'))],
            'items.*.taxes' => ['sometimes', 'array'],
            'items.*.taxes.*.tax_type_id' => ['nullable', new BelongsToCompany('tax_types', $this->header('company'))],
            'taxes' => ['sometimes', 'array'],
            'taxes.*.tax_type_id' => ['nullable', new BelongsToCompany('tax_types', $this->header('company'))],
            ...$this->customFieldRules(),
            ...$this->customFieldRules('items.*.custom_fields'),
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $this->validateDocumentTaxPlaceholders($validator);
        $this->validateCustomFieldAnswers($validator);
        $this->validateCustomFieldAnswers($validator, 'items.*.custom_fields');
    }

    /**
     * The stored attributes for a create or an update.
     *
     * @return array<string, mixed>
     */
    public function getInvoicePayload(): array
    {
        return InvoiceAttributes::fromInput($this->all(), $this->header('company'), $this->user()?->id);
    }

    /**
     * A project may be named only if it is the company's own and belongs to
     * the customer being billed.
     */
    private function projectOfCustomer(): Exists
    {
        return Rule::exists('projects', 'id')
            ->where('company_id', $this->header('company'))
            ->where('customer_id', $this->input('customer_id'))
            ->whereNull('deleted_at');
    }

    /**
     * Time may be billed only on an invoice for its own project, and only if
     * it is billable and no other live invoice has it already.
     */
    private function billableTimeOfProject(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $invoice = $this->route('invoice');

            if (! $this->user()?->can('viewAny', TimeEntry::class)) {
                $fail('The selected :attribute is invalid.');

                return;
            }

            $entry = TimeEntry::query()
                ->where('company_id', $this->header('company'))
                ->where('project_id', $this->input('project_id'))
                ->where('billable', true)
                ->where(function ($query) use ($invoice): void {
                    $query->unbilled();

                    if ($invoice) {
                        $query->orWhere('invoice_id', $invoice->id);
                    }
                })
                ->whereKey($value)
                ->exists();

            if (! $entry) {
                $fail('The selected :attribute is invalid.');
            }
        };
    }

    /**
     * Numbers are unique inside a company; on a replace the invoice being
     * written is exempt from its own number.
     */
    private function uniqueNumber(): Unique
    {
        $rule = Rule::unique('invoices')->where('company_id', $this->header('company'));

        return $this->isMethod('PUT')
            ? $rule->ignore($this->route('invoice')->id)
            : $rule;
    }

    /**
     * True when the billed customer settles in something other than the
     * company's own currency, which makes a rate mandatory.
     */
    private function foreignCurrency(): bool
    {
        $homeCurrency = CompanySetting::getSetting('currency', $this->header('company'));
        $billed = Customer::find($this->customer_id);

        if (! $homeCurrency || ! $billed) {
            return false;
        }

        return (string) $billed->currency_id !== $homeCurrency;
    }
}
