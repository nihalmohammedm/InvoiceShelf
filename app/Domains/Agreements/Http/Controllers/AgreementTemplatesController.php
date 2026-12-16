<?php

namespace App\Domains\Agreements\Http\Controllers;

use App\Domains\Agreements\Application\AgreementTemplateInstaller;
use App\Domains\Agreements\Http\Requests\AgreementTemplateRequest;
use App\Domains\Agreements\Http\Resources\AgreementTemplateResource;
use App\Domains\Agreements\Models\AgreementTemplate;
use App\Platform\Http\Controller;
use App\Platform\Pdf\Rendering\PdfHtmlSanitizer;
use Illuminate\Http\Request;

/**
 * Endpoints for the agreement templates of the active company.
 */
class AgreementTemplatesController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('viewAny', AgreementTemplate::class);

        return AgreementTemplateResource::collection(
            AgreementTemplate::query()->whereCompany()->orderBy('name')->get()
        );
    }

    /**
     * Add the starter templates that ship with the app to this company. One it
     * already has is left as it is.
     */
    public function installStarters(Request $request, AgreementTemplateInstaller $installer)
    {
        $this->authorize('create', AgreementTemplate::class);

        $added = $installer->install((int) $request->header('company'), (int) $request->user()->id);

        return response()->json(['success' => true, 'added' => $added]);
    }

    public function show(AgreementTemplate $agreementTemplate)
    {
        $this->authorize('view', $agreementTemplate);

        return new AgreementTemplateResource($agreementTemplate);
    }

    public function store(AgreementTemplateRequest $request)
    {
        $this->authorize('create', AgreementTemplate::class);

        $template = AgreementTemplate::query()->create([
            'name' => $request->input('name'),
            'body' => PdfHtmlSanitizer::sanitize((string) $request->input('body')),
            'company_id' => (int) $request->header('company'),
            'creator_id' => (int) $request->user()->getAuthIdentifier(),
        ]);

        return new AgreementTemplateResource($template);
    }

    public function update(AgreementTemplateRequest $request, AgreementTemplate $agreementTemplate)
    {
        $this->authorize('update', $agreementTemplate);

        $agreementTemplate->update([
            'name' => $request->input('name'),
            'body' => PdfHtmlSanitizer::sanitize((string) $request->input('body')),
        ]);

        return new AgreementTemplateResource($agreementTemplate->fresh());
    }

    /**
     * An agreement keeps its own copy of the text, so a template that has
     * been used can still go.
     */
    public function destroy(AgreementTemplate $agreementTemplate)
    {
        $this->authorize('delete', $agreementTemplate);

        $agreementTemplate->delete();

        return response()->json(['success' => true]);
    }
}
