<?php

namespace App\Domains\Accounts\Http\Requests;

use App\Rules\Base64Mime;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The envelope carrying the company's signature image: a JSON document with a
 * file name and a data URI, like the logo's. PNG or JPEG only, because the
 * image is printed on agreements and a signature has no use for animation.
 */
class CompanySignatureRequest extends FormRequest
{
    private const ALLOWED_TYPES = ['jpg', 'png'];

    /**
     * Ownership of the company is settled by the gate in the controller.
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
            'company_signature' => ['nullable', new Base64Mime(self::ALLOWED_TYPES)],
        ];
    }
}
