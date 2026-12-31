<?php

namespace App\Domains\Agreements\Http\Resources\CustomerPortal;

use App\Domains\Agreements\Application\AgreementDelivery;
use App\Domains\Agreements\Application\AgreementRenderer;
use App\Domains\Agreements\Application\SignatureStamp;
use App\Domains\Agreements\Models\Agreement;
use App\Domains\Money\Http\Resources\CustomerPortal\CurrencyResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An agreement as its own customer sees it in the portal: what the agreement
 * says and where it stands, never who wrote it or the signer's address. The
 * text is published for a single agreement only. Signing happens on the public
 * page, so the portal hands over its address.
 */
class AgreementResource extends JsonResource
{
    /**
     * @param  Request  $request
     */
    public function toArray($request): array
    {
        /** @var Agreement $agreement */
        $agreement = $this->resource;
        $single = $request->route('id') !== null;

        return [
            'id' => $agreement->id,
            'agreement_number' => $agreement->agreement_number,
            'title' => $agreement->title,
            'status' => $agreement->status,
            'start_date' => $agreement->start_date?->toDateString(),
            'end_date' => $agreement->end_date?->toDateString(),
            'value' => $agreement->value,
            'signed_at' => $agreement->signed_at,
            'signed_at_label' => $this->when($single, fn () => SignatureStamp::signedAt($agreement)),
            'signed_name' => $agreement->signed_name,
            'public_url' => AgreementDelivery::publicUrl($agreement),
            'public_pdf_url' => AgreementDelivery::pdfUrl($agreement),
            'can_answer' => $agreement->isAwaitingAnswer(),
            'currency' => $this->whenLoaded('currency', fn () => $agreement->currency ? new CurrencyResource($agreement->currency) : null),
            'rendered_body' => $this->when($single, fn () => app(AgreementRenderer::class)->render($agreement)),
        ];
    }
}
