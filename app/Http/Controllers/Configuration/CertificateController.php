<?php

namespace App\Http\Controllers\Configuration;

use App\Domain\Company\Models\Certificate;
use App\Domain\Company\Services\CompanyProfileService;
use App\Domain\Company\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Configuration\UploadCertificateRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Configuración › Certificado digital (solo metadatos en el sistema). */
class CertificateController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('configuration/certificates', [
            'certificates' => Certificate::query()->with('uploader:id,name')->latest('uploaded_at')->limit(20)->get()
                ->map(fn (Certificate $c) => [
                    'id' => $c->id,
                    'original_filename' => $c->original_filename,
                    'uploaded_at' => $c->uploaded_at->toIso8601String(),
                    'uploaded_by' => $c->uploader?->name,
                    'valid_until' => $c->valid_until?->toDateString(),
                    'status' => $c->status,
                    'api_message' => $c->api_message,
                ]),
        ]);
    }

    public function store(UploadCertificateRequest $request, CompanyProfileService $profile, CompanyContext $context): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $profile->uploadCertificate(
            $context->companyOrFail(),
            $user,
            $request->certificate(),
            $request->string('password')->toString(),
            $request->filled('valid_until') ? $request->string('valid_until')->toString() : null,
        );

        $this->toast('Certificado enviado a la API.');

        return back();
    }
}
