<?php

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Controller;
use App\Http\Requests\AttestationUpdateRequest;
use App\Models\Attestation;
use App\Models\AuditLog;
use App\Services\Attestations\AttestationDocument;
use App\Services\Attestations\AttestationService;
use App\Services\Attestations\PdfConverter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** An instructor reviews and corrects their own monthly attestations, and downloads them as PDF once approved. */
class AttestationController extends Controller
{
    public function show(Request $request, Attestation $attestation): View
    {
        $this->authorize('viewOwn', $attestation);
        $attestation->load(['weeks', 'application.instructor', 'application.term']);

        return view('instructor.attestation', ['attestation' => $attestation, 'totals' => $attestation->totals(),
            'editable' => $request->user()->can('editOwn', $attestation)]);
    }

    public function update(AttestationUpdateRequest $request, Attestation $attestation, AttestationService $service): RedirectResponse
    {
        try {
            $changed = $service->update($attestation, $request->weeks(), $request->user(), $request->studentTotal());
        } catch (\DomainException $e) {
            return back()->withErrors(['attestation' => $e->getMessage()]);
        }
        if ($changed !== []) {
            $attestation->update(['instructor_edited_at' => now()]);
        }

        return redirect()->route('instructor.attestations.show', $attestation)->with('status', __('app.attestations.my_saved'));
    }

    public function download(Request $request, Attestation $attestation, AttestationDocument $doc, PdfConverter $pdf): BinaryFileResponse|RedirectResponse
    {
        $this->authorize('downloadOwn', $attestation);
        $docx = $doc->docx($attestation);
        try {
            $file = $pdf->convert($docx);
        } catch (\Throwable $e) {
            report($e);

            return back()->withErrors(['export' => __('app.attestations.pdf_unavailable')]);
        } finally {
            @unlink($docx);
        }
        AuditLog::record($request->user()->id, 'download_attestation', $attestation, $request->ip());

        return response()->download($file, "kh3-{$attestation->year}-{$attestation->month}.pdf", ['Content-Type' => 'application/pdf'])->deleteFileAfterSend(true);
    }
}
