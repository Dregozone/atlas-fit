<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\PersonalDataExport;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DownloadPersonalData extends Controller
{
    /**
     * Send the signed-in user a ZIP of everything the app stores about them.
     */
    public function __invoke(Request $request, PersonalDataExport $export): BinaryFileResponse
    {
        $path = $export->writeZipFor($request->user());

        return response()
            ->download($path, 'atlas-fit-data-'.now()->format('Y-m-d').'.zip', [
                'Content-Type' => 'application/zip',
                'Cache-Control' => 'no-store',
            ])
            ->deleteFileAfterSend();
    }
}
