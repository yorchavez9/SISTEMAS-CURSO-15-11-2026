<?php

namespace App\Http\Controllers\Billing;

use App\Domain\Billing\Enums\CreditNoteReason;
use App\Domain\Billing\Enums\DebitNoteReason;
use App\Domain\Billing\Enums\ElectronicDocumentType;
use App\Domain\Billing\Enums\ElectronicStatus;
use App\Domain\Billing\Models\ElectronicDocument;
use App\Domain\Billing\Models\ElectronicDocumentItem;
use App\Domain\Billing\Services\NoteService;
use App\Domain\Billing\Support\IssueDispatcher;
use App\Domain\Catalog\Enums\IgvAffectation;
use App\Domain\Company\Settings\PreferenceCatalog;
use App\Domain\Company\Settings\Preferences;
use App\Domain\Company\Support\CompanyContext;
use App\Domain\Sales\Models\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Facturación › Notas de crédito y débito: asistente por motivo y pago de
 * la devolución de dinero de una NC aceptada.
 */
class NoteController extends Controller
{
    public function __construct(
        private readonly NoteService $notes,
        private readonly Preferences $preferences,
    ) {}

    public function create(Request $request, int $document, string $kind): Response
    {
        $type = $this->type($request, $kind);
        $affected = ElectronicDocument::query()->with('items')->findOrFail($document);
        $returned = $this->notes->returnedQuantities($affected);

        $reasons = $type === ElectronicDocumentType::CreditNote
            ? array_map(fn (CreditNoteReason $r) => ['value' => $r->value, 'label' => $r->label(), 'mode' => $r->mode()], CreditNoteReason::cases())
            : array_map(fn (DebitNoteReason $r) => ['value' => $r->value, 'label' => $r->label(), 'mode' => $r->mode()], DebitNoteReason::cases());
        $enabled = $this->preferences->list($type === ElectronicDocumentType::CreditNote ? 'credit_note_reasons' : 'debit_note_reasons');

        return Inertia::render('billing/note-create', [
            'type' => $type->value,
            'typeLabel' => $type->label(),
            'kind' => $kind,
            'affected' => [
                'id' => $affected->id,
                'number' => $affected->fullNumber(),
                'type_label' => $affected->document_type->label(),
                'status' => $affected->status->value,
                'customer' => $affected->customer_name,
                'total' => $affected->total,
                'credited' => $this->notes->creditedTotal($affected),
                'items' => $affected->items->map(fn (ElectronicDocumentItem $i) => [
                    'id' => $i->id,
                    'description' => $i->description,
                    'unit' => $i->unit_code,
                    'quantity' => $i->quantity,
                    'returned' => $returned[$i->id] ?? '0',
                    'unit_price' => $i->unit_price,
                    'igv_affectation' => $i->igv_affectation,
                    'total' => $i->total,
                ]),
            ],
            'reasons' => array_values(array_filter($reasons, fn (array $r) => in_array($r['value'], $enabled, true))),
            'preselect' => $request->string('motivo')->toString() ?: null,
            'refundModes' => $type === ElectronicDocumentType::CreditNote
                ? $this->options('credit_note_refund_default')
                : [],
            'refundDefault' => $this->preferences->string('credit_note_refund_default'),
            'affectations' => IgvAffectation::options(),
            'settings' => [
                'igv_rate' => (string) app(CompanyContext::class)->companyOrFail()->settingsOrDefault()->igv_rate,
                'ivap_rate' => $this->preferences->string('ivap_rate'),
            ],
            'blocked' => $affected->status !== ElectronicStatus::Accepted || ! $affected->document_type->acceptsNotes()
                ? 'Solo se emiten notas sobre facturas o boletas aceptadas por SUNAT.'
                : null,
        ]);
    }

    public function store(Request $request, int $document, string $kind): RedirectResponse
    {
        $type = $this->type($request, $kind);
        $affected = ElectronicDocument::query()->findOrFail($document);
        $refundModes = array_map('strval', array_keys(PreferenceCatalog::definitions()['credit_note_refund_default']['options'] ?? []));

        $data = $request->validate([
            'reason_code' => ['required', 'string', 'size:2'],
            'reason_description' => ['nullable', 'string', 'max:250'],
            'refund_mode' => [$type === ElectronicDocumentType::CreditNote ? 'required' : 'prohibited', Rule::in($refundModes)],
            'lines' => ['array', 'max:300'],
            'lines.*.source_item_id' => ['nullable', 'integer'],
            'lines.*.description' => ['nullable', 'string', 'max:500'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:9999999', 'decimal:0,4'],
            'lines.*.unit_price' => ['required', 'numeric', 'gt:0', 'max:99999999', 'decimal:0,6'],
            'lines.*.affectation' => ['nullable', Rule::enum(IgvAffectation::class)],
        ], [], ['reason_code' => 'motivo', 'reason_description' => 'sustento', 'lines' => 'líneas']);

        $lines = array_values(array_map(fn (array $l) => [
            'source_item_id' => isset($l['source_item_id']) ? (int) $l['source_item_id'] : null,
            'description' => isset($l['description']) ? trim((string) $l['description']) : null,
            'quantity' => trim((string) $l['quantity']),
            'unit_price' => trim((string) $l['unit_price']),
            'affectation' => isset($l['affectation']) ? (string) $l['affectation'] : null,
        ], array_filter(is_array($data['lines'] ?? null) ? $data['lines'] : [], 'is_array')));

        $note = $this->notes->create(
            $this->user($request),
            $affected,
            $type,
            (string) $data['reason_code'],
            isset($data['reason_description']) ? (string) $data['reason_description'] : null,
            $lines,
            isset($data['refund_mode']) ? (string) $data['refund_mode'] : null,
        );

        if ($this->preferences->boolean('billing_enabled')) {
            IssueDispatcher::issue($note);
        }

        $this->toast("{$type->label()} {$note->series} registrada por S/ {$note->total}.");

        return to_route('billing.show', $note->id);
    }

    public function refund(Request $request, int $document): RedirectResponse
    {
        abort_unless($request->user()?->can('sales.collect'), 403);
        $note = ElectronicDocument::query()->findOrFail($document);
        $data = $request->validate(['payment_method_id' => ['required', 'integer']], [], ['payment_method_id' => 'medio de pago']);
        $method = PaymentMethod::query()->where('is_active', true)->findOrFail((int) $data['payment_method_id']);

        $this->notes->refund($this->user($request), $note, $method);
        $this->toast('Devolución registrada en tu turno de caja: S/ '.BigDecimal::of((string) $note->fresh()?->refund_amount)->toScale(2).'.');

        return back();
    }

    private function type(Request $request, string $kind): ElectronicDocumentType
    {
        $type = match ($kind) {
            'credito' => ElectronicDocumentType::CreditNote,
            'debito' => ElectronicDocumentType::DebitNote,
            default => abort(404),
        };

        abort_unless($request->user()?->can($type === ElectronicDocumentType::CreditNote ? 'billing.credit_note' : 'billing.debit_note'), 403);

        return $type;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function options(string $key): array
    {
        $options = PreferenceCatalog::definitions()[$key]['options'] ?? [];

        return array_map(
            fn (int|string $value, string $label) => ['value' => (string) $value, 'label' => $label],
            array_keys($options),
            array_values($options),
        );
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
