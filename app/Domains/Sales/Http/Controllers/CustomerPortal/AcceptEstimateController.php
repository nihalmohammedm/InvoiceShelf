<?php

namespace App\Domains\Sales\Http\Controllers\CustomerPortal;

use App\Domains\Accounts\Models\Company;
use App\Domains\Sales\Events\EstimateAnswered;
use App\Domains\Sales\Http\Requests\AnswerEstimateRequest;
use App\Domains\Sales\Http\Resources\CustomerPortal\EstimateResource;
use App\Domains\Sales\Models\Estimate;
use App\Platform\Http\Controller;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AcceptEstimateController extends Controller
{
    /**
     * Record the contact's verdict on one of their own offers, accepted or
     * rejected, and let the company know when it is a new one. One that was
     * never sent, or has expired, is not open for an answer.
     *
     * @param  string  $id
     * @return Response
     */
    public function __invoke(AnswerEstimateRequest $request, Company $company, $id)
    {
        $contact = Auth::guard('customer')->id();

        $estimate = $company->estimates()->whereCustomer($contact)->where('id', $id)->first();

        if ($estimate === null) {
            return response()->json(['error' => 'estimate_not_found'], Response::HTTP_NOT_FOUND);
        }

        if (in_array($estimate->status, [Estimate::STATUS_DRAFT, Estimate::STATUS_EXPIRED], true)) {
            throw ValidationException::withMessages(['status' => ['estimate_not_answerable']]);
        }

        $status = (string) $request->validated('status');
        $changed = $estimate->status !== $status;

        $estimate->update(['status' => $status]);

        if ($changed) {
            EstimateAnswered::dispatch((int) $estimate->id, (int) $estimate->company_id, $status);
        }

        return EstimateResource::make($estimate);
    }
}
