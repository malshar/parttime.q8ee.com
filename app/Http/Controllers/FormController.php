<?php

namespace App\Http\Controllers;

use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Static college forms, hosted for logged-in users (spec §6): no applicant data involved. */
class FormController extends Controller
{
    public function undertaking(): BinaryFileResponse
    {
        return response()->file(resource_path('forms/undertaking-cts.pdf'), [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="undertaking.pdf"',
        ]);
    }
}
