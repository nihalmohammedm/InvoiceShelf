<?php

namespace App\Domains\Agreements\Http\Controllers\CustomerPortal;

use App\Domains\Accounts\Models\Company;
use App\Domains\Agreements\Http\Resources\CustomerPortal\AgreementResource;
use App\Domains\Agreements\Models\Agreement;
use App\Platform\Http\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class AgreementsController extends Controller
{
    /**
     * Page through the agreements addressed to the signed-in contact. A draft
     * has not gone to anyone, so it reaches neither the list nor the count.
     */
    public function index(Request $request)
    {
        $contact = Auth::guard('customer')->user();

        $query = $this->visibleTo($contact->company_id, $contact->id)->with('currency');

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        $perPage = $request->has('limit') ? (int) $request->input('limit') : 10;

        return AgreementResource::collection($query->latest('id')->paginate($perPage))
            ->additional(['meta' => [
                'agreementTotalCount' => $this->visibleTo($contact->company_id, $contact->id)->count(),
            ]]);
    }

    /**
     * One agreement, looked up inside the portal's company and narrowed to the
     * signed-in contact so ids cannot be probed.
     */
    public function show(Company $company, $id)
    {
        $contact = Auth::guard('customer')->user();

        $agreement = $this->visibleTo((int) $company->id, $contact->id)->with('currency')->where('id', $id)->first();

        if ($agreement === null) {
            return response()->json(['error' => 'agreement_not_found'], Response::HTTP_NOT_FOUND);
        }

        return AgreementResource::make($agreement);
    }

    private function visibleTo(int $companyId, int $customerId)
    {
        return Agreement::query()
            ->where('company_id', $companyId)
            ->where('customer_id', $customerId)
            ->where('status', '<>', Agreement::STATUS_DRAFT);
    }
}
