<?php

namespace App\Http\Controllers\Course;

use App\Http\Controllers\Controller;
use App\Models\Course\CourseCertificate;
use App\Services\Pdf\CertificatePdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * The public side of certificates: anyone (an employer, say) can check one by its code and download the PDF.
 * The code is printed on the certificate; withdrawn certificates show as no longer valid.
 */
class CertificateController extends Controller
{
    /**
     * The "Check a certificate" form; a typed code goes to its page.
     */
    public function lookup(Request $request): View|RedirectResponse
    {
        $code = CourseCertificate::normalizeCode((string) $request->query('code', ''));

        if ($code !== '') {
            return redirect()->route('certificates.show', $code);
        }

        return view('certificates.show', ['certificate' => null, 'code' => '']);
    }

    public function show(string $code): View|RedirectResponse|Response
    {
        $normalized = CourseCertificate::normalizeCode($code);

        if ($normalized !== $code && $normalized !== '') {
            return redirect()->route('certificates.show', $normalized);
        }

        $certificate = CourseCertificate::with('course:id,slug,title,status')->where('code', $normalized)->first();

        return response()->view('certificates.show', ['certificate' => $certificate, 'code' => $normalized], $certificate ? 200 : 404);
    }

    public function download(string $code, CertificatePdf $pdf): Response
    {
        $certificate = CourseCertificate::where('code', CourseCertificate::normalizeCode($code))->whereNull('revoked_at')->firstOrFail();

        return response($pdf->render($certificate), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$pdf->fileName($certificate).'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
