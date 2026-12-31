<?php

namespace App\Domains\Agreements\Http\Resources;

use App\Domains\Agreements\Application\AgreementDelivery;
use App\Domains\Agreements\Application\AgreementRenderer;
use App\Domains\Agreements\Application\AgreementTimeline;
use App\Domains\Agreements\Application\Letterhead;
use App\Domains\Agreements\Application\SignatureStamp;
use App\Domains\Agreements\Models\Agreement;
use App\Domains\Contacts\Http\Resources\CustomerResource;
use App\Domains\Money\Http\Resources\CurrencyResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An agreement as the admin API publishes it. `body` is the text as written,
 * placeholders and all; `rendered_body` is what the customer reads, and for a
 * signed agreement the text that was signed. The rendered text is published
 * only for a single agreement, not on lists.
 */
class AgreementResource extends JsonResource
{
    /**
     * @param  Request  $request
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'agreement_number' => $this->agreement_number,
            'title' => $this->title,
            'status' => $this->status,
            'customer_id' => $this->customer_id,
            'project_id' => $this->project_id,
            'estimate_id' => $this->estimate_id,
            'template_id' => $this->template_id,
            'start_date' => $this->start_date?->toDateString(),
            'end_date' => $this->end_date?->toDateString(),
            'value' => $this->value,
            // As written on the agreement; `timeline` is what applies.
            'duration_days' => $this->duration_days,
            'timeline' => $this->when($request->route('agreement') !== null, fn () => $this->timeline()),
            'currency_id' => $this->currency_id,
            'unique_hash' => $this->unique_hash,
            // A draft has no page for its customer yet.
            'public_url' => $this->when(
                $this->status !== Agreement::STATUS_DRAFT,
                fn () => AgreementDelivery::publicUrl($this->resource),
            ),
            'public_pdf_url' => $this->when(
                $this->status !== Agreement::STATUS_DRAFT,
                fn () => AgreementDelivery::pdfUrl($this->resource),
            ),
            'sent_at' => $this->sent_at,
            'viewed_at' => $this->viewed_at,
            'signed_at' => $this->signed_at,
            'signed_at_label' => $this->when($request->route('agreement') !== null, fn () => SignatureStamp::signedAt($this->resource)),
            'signed_name' => $this->signed_name,
            'company_signatory' => $this->when($request->route('agreement') !== null, fn () => $this->creator?->name ?? $this->company?->owner?->name),
            // The lines beside the logo on the company's letterhead.
            'letterhead' => $this->when($request->route('agreement') !== null, fn () => $this->company ? Letterhead::lines($this->company) : []),
            'signature_image' => $this->when($request->route('agreement') !== null, fn () => $this->signature_image),
            'declined_at' => $this->declined_at,
            'terminated_at' => $this->terminated_at,
            'created_at' => $this->created_at,
            'body' => $this->when($request->route('agreement') !== null, fn () => $this->body),
            'rendered_body' => $this->when(
                $request->route('agreement') !== null,
                fn () => app(AgreementRenderer::class)->render($this->resource),
            ),
            'customer' => $this->whenLoaded('customer', fn () => new CustomerResource($this->customer)),
            'currency' => $this->whenLoaded('currency', fn () => $this->currency ? new CurrencyResource($this->currency) : null),
            'project' => $this->whenLoaded('project', fn () => $this->project ? [
                'id' => $this->project->id,
                'name' => $this->project->name,
            ] : null),
        ];
    }

    /**
     * @return array{duration_days: ?int, completion_date: ?string, estimate: ?array{id: int, estimate_number: string}}
     */
    private function timeline(): array
    {
        $timeline = app(AgreementTimeline::class);
        $estimate = $timeline->estimate($this->resource);

        return [
            'duration_days' => $timeline->durationDays($this->resource),
            'completion_date' => $timeline->completionDate($this->resource)?->toDateString(),
            'estimate' => $estimate ? ['id' => $estimate->id, 'estimate_number' => $estimate->estimate_number] : null,
        ];
    }
}
