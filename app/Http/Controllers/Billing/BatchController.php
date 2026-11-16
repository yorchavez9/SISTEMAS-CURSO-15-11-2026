<?php

namespace App\Http\Controllers\Billing;

use App\Domain\Billing\Enums\BatchKind;
use App\Domain\Billing\Enums\ElectronicStatus;
use App\Domain\Billing\Models\ElectronicDocument;
use App\Domain\Billing\Models\SunatBatch;
use App\Domain\Billing\Models\SunatBatchItem;
use App\Domain\Billing\Services\BatchService;
use App\Domain\Billing\Services\DailySummaryService;
use App\Domain\Billing\Services\VoidingService;
use App\Domain\Company\Settings\Preferences;
use App\Http\Controllers\Controller;
use App\Http\Support\ListQuery;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Facturación › Bajas y resúmenes: comunicaciones de baja (RA), resúmenes
 * de anulación y resúmenes diarios de boletas (RC).
 */
class BatchController extends Controller
{
    public function __construct(private readonly BatchService $batches) {}

    public function index(Request $request, DailySummaryService $summaries): Response
    {
        $query = ListQuery::from($request, ['reference_date', 'id'], 'id', 'desc', ['kind', 'status']);

        $batches = SunatBatch::query()
            ->withCount('items')
            ->when(BatchKind::tryFrom((string) ($query->filters['kind'] ?? '')), fn (Builder $q, BatchKind $k) => $q->where('kind', $k))
            ->when(ElectronicStatus::tryFrom((string) ($query->filters['status'] ?? '')), fn (Builder $q, ElectronicStatus $s) => $q->where('status', $s))
            ->orderBy($query->sort, $query->direction)
            ->paginate($query->perPage)
            ->withQueryString()
            ->through(fn (SunatBatch $b) => [
                'id' => $b->id,
                'code' => $b->code(),
                'kind' => $b->kind->value,
                'kind_label' => $b->kind->label(),
                'reference_date' => $b->reference_date->toDateString(),
                'ticket' => $b->ticket,
                'items_count' => (int) $b->getAttribute('items_count'),
                'status' => $b->status->value,
                'status_label' => $b->status->label(),
                'created_at' => $b->created_at?->toIso8601String(),
            ]);

        return Inertia::render('billing/batches/index', [
            'batches' => $batches,
            'query' => $query->toArray(),
            'kinds' => BatchKind::options(),
            'pendingSummaryDates' => array_map(fn (string $date) => [
                'date' => $date,
                'count' => $summaries->pending()->whereDate('issue_date', $date)->count(),
            ], $summaries->pendingDates()),
            'can' => ['summary' => $request->user()?->can('billing.issue') ?? false],
        ]);
    }

    public function show(Request $request, int $batch): Response
    {
        $model = SunatBatch::query()->with(['items.document', 'user:id,name'])->findOrFail($batch);
        $user = $this->user($request);

        return Inertia::render('billing/batches/show', [
            'batch' => [
                'id' => $model->id,
                'code' => $model->code(),
                'kind' => $model->kind->value,
                'kind_label' => $model->kind->label(),
                'reference_date' => $model->reference_date->toDateString(),
                'api_id' => $model->api_id,
                'ticket' => $model->ticket,
                'send_mode' => $model->send_mode,
                'status' => $model->status->value,
                'status_label' => $model->status->label(),
                'sunat_status' => $model->sunat_status,
                'sunat_code' => $model->sunat_code,
                'sunat_description' => $model->sunat_description,
                'last_error' => $model->last_error,
                'attempts' => $model->attempts,
                'next_check_at' => $model->next_check_at?->toIso8601String(),
                'accepted_at' => $model->accepted_at?->toIso8601String(),
                'user' => $model->user?->name,
                'payload' => $this->batches->payload($model),
                'items' => $model->items->map(fn (SunatBatchItem $i) => [
                    'id' => $i->id,
                    'document_id' => $i->electronic_document_id,
                    'number' => $i->document->fullNumber(),
                    'type_label' => $i->document->document_type->label(),
                    'customer' => $i->document->customer_name,
                    'total' => $i->document->total,
                    'reason' => $i->reason,
                    'result' => $i->result,
                    'result_message' => $i->result_message,
                ]),
            ],
            'can' => [
                'issue' => $user->can('billing.issue') && $model->status->canIssue(),
                'refresh' => $model->api_id !== null && in_array($model->status, [ElectronicStatus::Registered, ElectronicStatus::NeedsReview], true),
                'send' => $user->can('billing.issue') && $model->status === ElectronicStatus::Registered && $model->sunat_status === 'pendiente',
            ],
        ]);
    }

    public function summary(Request $request, DailySummaryService $summaries): RedirectResponse
    {
        abort_unless($request->user()?->can('billing.issue'), 403);
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today']], [], ['date' => 'fecha']);

        $batch = $summaries->create((string) $data['date'], $this->user($request));
        $this->toast("Resumen {$batch->code()} creado con {$batch->items()->count()} boleta(s).");

        return to_route('billing.batches.show', $batch->id);
    }

    public function issue(Request $request, int $batch): RedirectResponse
    {
        abort_unless($request->user()?->can('billing.issue'), 403);
        $result = $this->batches->issue(SunatBatch::query()->findOrFail($batch), $this->user($request));
        $this->toast("{$result->code()}: {$result->status->label()}.");

        return back();
    }

    public function refresh(Request $request, int $batch): RedirectResponse
    {
        $result = $this->batches->refresh(SunatBatch::query()->findOrFail($batch), $this->user($request));
        $this->toast("{$result->code()}: {$result->status->label()}.");

        return back();
    }

    public function send(Request $request, int $batch): RedirectResponse
    {
        abort_unless($request->user()?->can('billing.issue'), 403);
        $result = $this->batches->send(SunatBatch::query()->findOrFail($batch), $this->user($request));
        $this->toast("{$result->code()} enviado a SUNAT.");

        return back();
    }

    /**
     * Solicita la anulación de un comprobante por la vía que corresponde.
     */
    public function void(Request $request, int $document, VoidingService $voiding): RedirectResponse
    {
        abort_unless($request->user()?->can('billing.void'), 403);
        $model = ElectronicDocument::query()->findOrFail($document);
        $min = app(Preferences::class)->integer('sales_void_reason_min_length');
        $data = $request->validate(['reason' => ['required', 'string', 'min:'.$min, 'max:250']], [], ['reason' => 'motivo']);

        $batch = $voiding->request($this->user($request), $model, trim((string) $data['reason']));

        if ($batch === null) {
            $this->toast("Comprobante {$model->fullNumber()} anulado en el sistema (no existía en SUNAT).");

            return back();
        }

        $this->toast("Anulación enviada por {$batch->kind->label()} ({$batch->code()}). Se aplicará cuando SUNAT la acepte.");

        return back();
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
