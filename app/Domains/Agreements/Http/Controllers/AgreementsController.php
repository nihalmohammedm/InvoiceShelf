<?php

namespace App\Domains\Agreements\Http\Controllers;

use App\Domains\Agreements\Application\AgreementDelivery;
use App\Domains\Agreements\Application\AgreementRenderer;
use App\Domains\Agreements\Application\AgreementService;
use App\Domains\Agreements\Http\Requests\AgreementsRequest;
use App\Domains\Agreements\Http\Requests\DeleteAgreementsRequest;
use App\Domains\Agreements\Http\Requests\SendAgreementRequest;
use App\Domains\Agreements\Http\Resources\AgreementResource;
use App\Domains\Agreements\Models\Agreement;
use App\Platform\Http\Controller;
use Illuminate\Http\Request;

/**
 * Endpoints for the service agreements of the active company.
 */
class AgreementsController extends Controller
{
    private const DEFAULT_LIMIT = 10;

    public function __construct(
        private readonly AgreementService $agreements,
        private readonly AgreementDelivery $delivery,
    ) {}

    public function index(Request $request)
    {
        $this->authorize('viewAny', Agreement::class);

        $agreements = Agreement::query()
            ->whereCompany()
            ->with(['customer', 'currency', 'project'])
            ->applyFilters($request->all())
            ->latest('id')
            ->paginateData($request->input('limit', self::DEFAULT_LIMIT));

        return AgreementResource::collection($agreements)->additional([
            'meta' => ['placeholders' => AgreementRenderer::PLACEHOLDERS],
        ]);
    }

    public function show(Agreement $agreement)
    {
        $this->authorize('view', $agreement);

        return new AgreementResource($agreement->load(['customer', 'currency', 'project']));
    }

    public function store(AgreementsRequest $request)
    {
        $this->authorize('create', Agreement::class);

        return new AgreementResource($this->agreements->create(
            $request->getAgreementPayload(),
            (int) $request->header('company'),
            (int) $request->user()->getAuthIdentifier(),
        ));
    }

    public function update(AgreementsRequest $request, Agreement $agreement)
    {
        $this->authorize('update', $agreement);

        return new AgreementResource($this->agreements->update($agreement, $request->getAgreementPayload()));
    }

    /**
     * Drop a batch of drafts. Ids of another company are skipped quietly, and
     * an agreement that has been sent refuses the whole request.
     */
    public function delete(DeleteAgreementsRequest $request)
    {
        $this->authorize('delete multiple agreements');

        $own = Agreement::query()
            ->whereCompany()
            ->whereIn('id', $request->input('ids'))
            ->get();

        foreach ($own as $agreement) {
            $this->authorize('delete', $agreement);
        }

        foreach ($own as $agreement) {
            $this->agreements->delete($agreement);
        }

        return response()->json(['success' => true]);
    }

    /**
     * Email a draft to its customer and mark it sent.
     */
    public function send(SendAgreementRequest $request, Agreement $agreement)
    {
        $this->authorize('send', $agreement);

        return new AgreementResource(
            $this->delivery->send($agreement, $request->validated())->load(['customer', 'currency', 'project'])
        );
    }

    /**
     * End an agreement that has gone to the customer. When the customer had
     * signed it they are told, and the answer says how or that they could not be.
     */
    public function terminate(Agreement $agreement)
    {
        $this->authorize('update', $agreement);

        $wasSigned = $agreement->status === Agreement::STATUS_SIGNED;

        $terminated = $this->agreements->terminate($agreement)->load(['customer', 'currency', 'project']);

        // A customer who signed is told it has ended; one who only received the link is not.
        $notified = $wasSigned ? $this->delivery->notifyTerminated($terminated) : null;

        return (new AgreementResource($terminated))->additional(['customer_notified' => $notified, 'customer_should_be_notified' => $wasSigned]);
    }
}
