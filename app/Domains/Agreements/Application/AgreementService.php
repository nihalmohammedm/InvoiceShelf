<?php

namespace App\Domains\Agreements\Application;

use App\Domains\Agreements\Models\Agreement;
use App\Domains\Agreements\Models\AgreementTemplate;
use App\Domains\Contacts\Models\Customer;
use App\Platform\Pdf\Rendering\PdfHtmlSanitizer;
use App\Support\PublicToken;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Everything the application does with agreements: writing them, and moving
 * them through the steps from draft to signed or ended.
 */
class AgreementService
{
    public function __construct(
        private readonly AgreementRenderer $renderer,
        private readonly AgreementTimeline $timeline,
        private readonly SignatureStamp $stamp,
    ) {}

    /**
     * A new draft. Its text is the given body, or the template's when none is
     * given. It starts in the customer's currency when it has a value.
     *
     * @param  array<string, mixed>  $payload
     */
    public function create(array $payload, int $companyId, int $creatorId): Agreement
    {
        return DB::transaction(function () use ($payload, $companyId, $creatorId): Agreement {
            if (empty($payload['body']) && ! empty($payload['template_id'])) {
                $payload['body'] = AgreementTemplate::query()->findOrFail($payload['template_id'])->body;
            }

            $payload['body'] = PdfHtmlSanitizer::sanitize((string) $payload['body']);

            if (isset($payload['value']) && empty($payload['currency_id'])) {
                $payload['currency_id'] = Customer::query()->find($payload['customer_id'])?->currency_id;
            }

            $sequence = (int) Agreement::query()->where('company_id', $companyId)->max('sequence_number') + 1;

            $agreement = Agreement::query()->create([
                ...$payload,
                'company_id' => $companyId,
                'creator_id' => $creatorId,
                'status' => Agreement::STATUS_DRAFT,
                'sequence_number' => $sequence,
                'agreement_number' => Agreement::NUMBER_PREFIX.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT),
                'unique_hash' => PublicToken::make(),
            ]);

            return $agreement->load(['customer', 'project', 'currency']);
        });
    }

    /**
     * Only a draft can be rewritten: once it has gone to the customer, what
     * they were sent must stay what it was.
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws ValidationException
     */
    public function update(Agreement $agreement, array $payload): Agreement
    {
        if (! $agreement->isDraft()) {
            throw ValidationException::withMessages(['id' => ['agreement_not_editable']]);
        }

        if (array_key_exists('body', $payload)) {
            $payload['body'] = PdfHtmlSanitizer::sanitize((string) $payload['body']);
        }

        $agreement->update($payload);

        return $agreement->fresh(['customer', 'project', 'currency']);
    }

    /**
     * Only a draft may be deleted. Anything that has been sent stays on
     * record, and so does its number.
     *
     * @throws ValidationException
     */
    public function delete(Agreement $agreement): void
    {
        if (! $agreement->isDraft()) {
            throw ValidationException::withMessages(['ids' => ['agreement_cannot_be_deleted']]);
        }

        $agreement->delete();
    }

    /**
     * The stages, scope and dates are written into the text here, so changing
     * the project or the estimate later never changes what the customer was
     * sent.
     *
     * @throws ValidationException
     */
    public function markSent(Agreement $agreement): Agreement
    {
        $this->assertStatus($agreement, [Agreement::STATUS_DRAFT]);

        $agreement->update([
            'body' => $this->renderer->fillWork((string) $agreement->body, $agreement),
            'estimate_id' => $this->timeline->estimate($agreement)?->id,
            'duration_days' => $this->timeline->durationDays($agreement),
            'status' => Agreement::STATUS_SENT,
            'sent_at' => now(),
        ]);

        return $agreement;
    }

    /**
     * The customer opened it. Only the first time counts, and only while it
     * is still waiting for them.
     */
    public function markViewed(Agreement $agreement): Agreement
    {
        if ($agreement->status === Agreement::STATUS_SENT) {
            $agreement->update(['status' => Agreement::STATUS_VIEWED, 'viewed_at' => now()]);
        }

        return $agreement;
    }

    /**
     * The customer agrees. What they read is kept, word for word, with who
     * agreed and when. The same moment is written into the drawn signature.
     *
     * @throws ValidationException
     */
    public function markSigned(Agreement $agreement, string $name, ?string $ip, ?string $signatureImage = null): Agreement
    {
        $this->assertStatus($agreement, [Agreement::STATUS_SENT, Agreement::STATUS_VIEWED]);

        // An agreement past its end date is waiting for the daily sweep to
        // mark it expired; it cannot be signed in the meantime.
        if ($agreement->end_date !== null && $agreement->end_date->lt(today())) {
            throw ValidationException::withMessages(['id' => ['agreement_expired']]);
        }

        $signedAt = now();

        $agreement->update([
            'signed_body' => $this->renderer->render($agreement),
            'signed_name' => $name,
            'signed_ip' => $ip,
            'signature_image' => $signatureImage === null
                ? null
                : $this->stamp->stamp($signatureImage, SignatureStamp::label($signedAt, $agreement->company_id)),
            'signed_at' => $signedAt,
            'status' => Agreement::STATUS_SIGNED,
        ]);

        return $agreement;
    }

    /**
     * @throws ValidationException
     */
    public function markDeclined(Agreement $agreement): Agreement
    {
        $this->assertStatus($agreement, [Agreement::STATUS_SENT, Agreement::STATUS_VIEWED]);

        $agreement->update(['status' => Agreement::STATUS_DECLINED, 'declined_at' => now()]);

        return $agreement;
    }

    /**
     * End an agreement that has gone to the customer, signed or not.
     *
     * @throws ValidationException
     */
    public function terminate(Agreement $agreement): Agreement
    {
        $this->assertStatus($agreement, [Agreement::STATUS_SENT, Agreement::STATUS_VIEWED, Agreement::STATUS_SIGNED]);

        $agreement->update(['status' => Agreement::STATUS_TERMINATED, 'terminated_at' => now()]);

        return $agreement->fresh(['customer', 'project', 'currency']);
    }

    /**
     * Mark every agreement whose end date has passed as expired. Drafts are
     * left alone, and the comparison is on the date, so one ending today runs
     * until tomorrow.
     */
    public function expireLapsed(?Carbon $today = null): int
    {
        return Agreement::query()
            ->whereIn('status', [Agreement::STATUS_SENT, Agreement::STATUS_VIEWED, Agreement::STATUS_SIGNED])
            ->whereDate('end_date', '<', $today ?? now())
            ->update(['status' => Agreement::STATUS_EXPIRED]);
    }

    /**
     * @param  array<int, string>  $allowed
     *
     * @throws ValidationException
     */
    private function assertStatus(Agreement $agreement, array $allowed): void
    {
        if (! in_array($agreement->status, $allowed, true)) {
            throw ValidationException::withMessages(['id' => ['agreement_wrong_status']]);
        }
    }
}
