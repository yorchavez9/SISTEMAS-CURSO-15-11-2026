<?php

namespace App\Http\Controllers\Billing;

use App\Domain\Billing\Models\CpeVerification;
use App\Domain\Billing\Models\ElectronicDocument;
use App\Domain\Billing\Services\VerificationService;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Verificación en SUNAT (consultar-cpe) de comprobantes propios y de
 * terceros, y recuperación del CDR (consultar-cdr).
 */
class VerificationController extends Controller
{
    public function __construct(private readonly VerificationService $verifications) {}

    public function index(): Response
    {
        return Inertia::render('billing/verify', [
            'history' => CpeVerification::query()->with('user:id,name')->latest('id')->limit(30)->get()
                ->map(fn (CpeVerification $v) => [
                    'id' => $v->id,
                    'own' => $v->electronic_document_id !== null,
                    'document_id' => $v->electronic_document_id,
                    'reference' => "{$v->issuer_ruc} · {$v->document_type} {$v->series}-{$v->number}",
                    'issue_date' => $v->issue_date->toDateString(),
                    'total' => $v->total,
                    'status' => $v->status,
                    'status_label' => CpeVerification::statusLabel($v->status),
                    'message' => $v->message,
                    'user' => $v->user?->name,
                    'created_at' => $v->created_at?->toIso8601String(),
                ]),
            'result' => session('verification'),
        ]);
    }

    public function external(Request $request): RedirectResponse
    {
        $verification = $this->verifications->verifyExternal($this->user($request), $request->only(['issuer_ruc', 'document_type', 'series', 'number', 'issue_date', 'total']));
        session()->flash('verification', [
            'status' => $verification->status,
            'status_label' => CpeVerification::statusLabel($verification->status),
            'message' => $verification->message,
            'details' => $verification->details,
        ]);

        return back();
    }

    public function own(Request $request, int $document): RedirectResponse
    {
        $model = ElectronicDocument::query()->findOrFail($document);
        $verification = $this->verifications->verifyOwn($model, $this->user($request));
        $this->toast('SUNAT: '.CpeVerification::statusLabel($verification->status).'.', $verification->status === 'aceptado' ? 'success' : 'warning');

        return back();
    }

    public function cdr(Request $request, int $document): RedirectResponse
    {
        abort_unless($request->user()?->can('billing.retry'), 403);
        $model = ElectronicDocument::query()->findOrFail($document);
        $this->verifications->recoverCdr($model, $this->user($request));
        $this->toast("CDR de {$model->fullNumber()} recuperado de SUNAT.");

        return back();
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
