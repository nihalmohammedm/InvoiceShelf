<?php

namespace App\Domains\Agreements\Http\Controllers;

use App\Domains\Accounts\Models\CompanySetting;
use App\Domains\Agreements\Application\AgreementRenderer;
use App\Domains\Agreements\Application\AgreementService;
use App\Domains\Agreements\Application\AgreementSigningCode;
use App\Domains\Agreements\Application\Letterhead;
use App\Domains\Agreements\Events\AgreementAnswered;
use App\Domains\Agreements\Models\Agreement;
use App\Domains\Agreements\Rules\SignatureImage;
use App\Platform\Http\Controller;
use App\Platform\Pdf\Facades\Pdf;
use App\Platform\Pdf\Rendering\ImageUtils;
use App\Platform\Pdf\Rendering\PdfMetadata;
use App\Platform\Pdf\Rendering\PdfPageSetup;
use App\Support\SpaStylesheets;
use App\Support\SpaTranslations;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\View;
use Illuminate\Validation\ValidationException;

/**
 * The page a customer opens from the link in the email: read the agreement,
 * sign or decline it, and keep a PDF. The address carries the agreement's
 * secret hash and nothing else; a draft has no page at all.
 */
class PublicAgreementController extends Controller
{
    /** The margins of an agreement's PDF: the letterhead is in the top one, the footer in the bottom one. */
    private const PDF_MARGIN_TOP = '40mm';

    private const PDF_MARGIN_SIDE = '18mm';

    private const PDF_MARGIN_BOTTOM = '24mm';

    public function __construct(
        private readonly AgreementService $agreements,
        private readonly AgreementRenderer $renderer,
        private readonly AgreementSigningCode $codes,
    ) {}

    public function show(Agreement $agreement): Response
    {
        $this->open($agreement);

        $this->agreements->markViewed($agreement);

        return $this->page($agreement->refresh());
    }

    /**
     * Send the one-time code to the customer's WhatsApp. The typed name comes
     * back with the page so the signer does not lose it.
     */
    public function code(Request $request, Agreement $agreement): RedirectResponse|JsonResponse
    {
        $this->open($agreement);

        try {
            $this->assertAnswerable($agreement);
            $this->codes->send($agreement->loadMissing(['customer', 'company']));
        } catch (ValidationException $error) {
            $key = $error->errors()['id'][0] ?? 'agreement_wrong_status';

            // The page asks in the background so a drawn signature is not lost to a reload.
            if ($request->expectsJson()) {
                return response()->json(['error' => $key], 422);
            }

            return $this->back($agreement)->withInput($request->only('signed_name'))->withErrors(['agreement' => $key]);
        }

        if ($request->expectsJson()) {
            return response()->json(['sent' => true]);
        }

        return $this->back($agreement)->withInput($request->only('signed_name'))->with('code_sent', true);
    }

    /**
     * Click-to-sign: a typed name, a ticked consent box and, when the customer
     * the code sent to them on WhatsApp or by email. The name, the time, the
     * address it came from and the text as it stood are kept.
     */
    public function sign(Request $request, Agreement $agreement): RedirectResponse
    {
        $this->open($agreement);

        $data = $request->validate([
            'signed_name' => ['required', 'string', 'min:2', 'max:255'],
            'consent' => ['accepted'],
            'signature' => ['required', new SignatureImage],
            'code' => ['required', 'string', 'max:12'],
        ]);

        try {
            $this->assertAnswerable($agreement);

            $this->codes->verify($agreement, $data['code']);

            $this->agreements->markSigned($agreement, trim($data['signed_name']), $request->ip(), $data['signature']);
        } catch (ValidationException $error) {
            return $this->back($agreement)->withInput($request->only('signed_name'))
                ->withErrors(isset($error->errors()['code'])
                    ? ['code' => $error->errors()['code'][0]]
                    : ['agreement' => $error->errors()['id'][0] ?? 'agreement_wrong_status']);
        }

        AgreementAnswered::dispatch($agreement->id, $agreement->company_id, Agreement::STATUS_SIGNED);

        return $this->back($agreement);
    }

    public function decline(Agreement $agreement): RedirectResponse
    {
        $this->open($agreement);

        try {
            $this->agreements->markDeclined($agreement);
        } catch (ValidationException $error) {
            return $this->back($agreement)->withErrors(['agreement' => $error->errors()['id'][0] ?? 'agreement_wrong_status']);
        }

        AgreementAnswered::dispatch($agreement->id, $agreement->company_id, Agreement::STATUS_DECLINED);

        return $this->back($agreement);
    }

    /**
     * The agreement as a PDF: the signed text once signed, with who signed it.
     */
    public function pdf(Agreement $agreement)
    {
        $this->open($agreement);

        $agreement->loadMissing(['customer', 'company']);

        $locale = $this->language($agreement);
        App::setLocale($locale);

        $pageLabel = SpaTranslations::get($locale, 'agreements.page_of');

        // The PDF engine reads the logo from disk; a remote disk gives an address it cannot always reach.
        $logo = $agreement->company->logo_path;

        View::share([
            'agreement' => $agreement,
            'company' => $agreement->company,
            'body' => $this->renderer->render($agreement),
            'logoSrc' => $logo ? ImageUtils::toBase64Src($logo) : null,
            'letterhead' => Letterhead::lines($agreement->company),
            'pageLabel' => $pageLabel,
            'companySignatureSrc' => ($companySignature = $agreement->company->signature_path) ? ImageUtils::toBase64Src($companySignature) : null,
            't' => fn (string $key, array $replace = []): string => SpaTranslations::get($locale, $key, $replace),
        ]);

        // The configured paper with a real margin on every page. Invoices keep
        // the configured margin of zero because their header band bleeds to the
        // edge; an agreement is a letter: room around its text, and the
        // letterhead, footer and page number in the margins.
        $page = PdfPageSetup::fromConfig()
            ->withMargins(self::PDF_MARGIN_TOP, self::PDF_MARGIN_SIDE, self::PDF_MARGIN_BOTTOM, self::PDF_MARGIN_SIDE)
            ->withPageNumbers($pageLabel);

        return Pdf::loadView('app.pdf.agreement.agreement', PdfMetadata::forDocument(
            __('agreement_pdf_label'),
            $agreement->agreement_number,
            $agreement->company,
        ), $page)->stream($agreement->agreement_number.'.pdf');
    }

    /**
     * A draft has not gone to anyone, so it has no public page.
     */
    private function open(Agreement $agreement): void
    {
        abort_if($agreement->status === Agreement::STATUS_DRAFT, 404);
    }

    /**
     * @throws ValidationException when the agreement is no longer waiting for an answer
     */
    private function assertAnswerable(Agreement $agreement): void
    {
        if (! in_array($agreement->status, [Agreement::STATUS_SENT, Agreement::STATUS_VIEWED], true)) {
            throw ValidationException::withMessages(['id' => ['agreement_wrong_status']]);
        }

        // Past its end date it waits for the daily sweep; it cannot be signed meanwhile.
        if ($agreement->end_date !== null && $agreement->end_date->lt(today())) {
            throw ValidationException::withMessages(['id' => ['agreement_expired']]);
        }
    }

    private function back(Agreement $agreement): RedirectResponse
    {
        return redirect()->route('agreement.public', ['agreement' => $agreement->unique_hash]);
    }

    private function language(Agreement $agreement): string
    {
        return (string) (CompanySetting::getSetting('language', $agreement->company_id) ?: config('app.locale'));
    }

    private function page(Agreement $agreement): Response
    {
        $agreement->loadMissing(['customer', 'company']);

        $locale = $this->language($agreement);
        App::setLocale($locale);

        $answerable = in_array($agreement->status, [Agreement::STATUS_SENT, Agreement::STATUS_VIEWED], true)
            && ($agreement->end_date === null || ! $agreement->end_date->lt(today()));

        return response()
            ->view('agreements.public', [
                'agreement' => $agreement,
                'company' => $agreement->company,
                'body' => $this->renderer->render($agreement),
                'letterhead' => Letterhead::lines($agreement->company),
                'companySignatureSrc' => $agreement->company->signature,
                'answerable' => $answerable,
                'codeChannel' => $answerable ? $this->codes->channel($agreement) : null,
                'codeTo' => $answerable ? $this->codes->maskedDestination($agreement) : null,
                'stylesheets' => SpaStylesheets::urls(),
                'theme' => get_company_setting('customer_portal_theme', $agreement->company_id) ?: 'invoiceshelf',
                'locale' => $locale,
                't' => fn (string $key, array $replace = []): string => SpaTranslations::get($locale, $key, $replace),
            ])
            ->header('X-Frame-Options', 'DENY')
            ->header('Referrer-Policy', 'no-referrer');
    }
}
