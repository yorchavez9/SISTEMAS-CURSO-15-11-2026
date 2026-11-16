<?php

namespace App\Domain\Company\Services;

use App\Domain\Company\Enums\SeriesType;
use App\Domain\Company\Models\Company;
use App\Domain\Company\Models\DocumentSeries;
use App\Domain\Company\Models\Establishment;
use App\Integrations\SunatApi\Exceptions\SunatApiException;
use App\Integrations\SunatApi\Mapping\RemoteSeries;
use App\Integrations\SunatApi\SunatApiClientFactory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Series: las administra la API (#19–#24). El correlativo lo lleva la API;
 * MySQL guarda una réplica que nunca disminuye (docs/analisis/05 §4).
 */
class DocumentSeriesService
{
    public function __construct(
        private readonly SunatApiClientFactory $factory,
        private readonly ConfigurationSyncService $sync,
    ) {}

    /**
     * Crea una o varias series en la API y las replica en MySQL.
     *
     * @param  list<array{document_type: SeriesType, series: string, initial_number: int}>  $items
     */
    public function create(Company $company, User $user, Establishment $establishment, array $items): void
    {
        if ($establishment->api_id === null) {
            throw ValidationException::withMessages(['establishment_id' => 'La sucursal aún no está registrada en la API. Sincronízala primero.']);
        }

        $api = $this->factory->configurationFor($company);

        try {
            $api->createSeries(array_map(fn (array $item) => [
                'tipo' => $item['document_type']->value,
                'serie' => $item['series'],
                'sucursal_id' => (int) $establishment->api_id,
                'correlativo_inicial' => $item['initial_number'],
            ], $items));

            // La respuesta de POST /series no está documentada: se relee la
            // lista para obtener los ids de la API.
            $remote = collect($api->series());
        } catch (SunatApiException $e) {
            throw ValidationException::withMessages(['series' => 'API SUNAT: '.$e->getMessage()]);
        }

        DB::transaction(function () use ($company, $user, $establishment, $items, $remote): void {
            foreach ($items as $item) {
                /** @var RemoteSeries|null $match */
                $match = $remote->first(fn (RemoteSeries $s) => $s->type === $item['document_type']->value && $s->series === $item['series']);

                DocumentSeries::create([
                    'establishment_id' => $establishment->id,
                    'api_id' => $match?->apiId,
                    'document_type' => $item['document_type'],
                    'series' => $item['series'],
                    'last_number' => max($item['initial_number'], $match->lastNumber ?? 0),
                    'is_active' => true,
                    'synced_at' => now(),
                ]);
            }

            $this->sync->ensureDefaults($company);

            activity('configuracion')->causedBy($user)->event('created')
                ->withProperties(['series' => array_map(fn (array $i) => $i['series'], $items), 'sucursal' => $establishment->cod_local])
                ->log('Series creadas');
        });
    }

    public function setActive(Company $company, User $user, DocumentSeries $series, bool $active): void
    {
        if ($series->api_id !== null) {
            try {
                $this->factory->configurationFor($company)->setSeriesActive($series->api_id, $active);
            } catch (SunatApiException $e) {
                throw ValidationException::withMessages(['series' => 'API SUNAT: '.$e->getMessage()]);
            }
        }

        DB::transaction(function () use ($company, $user, $series, $active): void {
            $series->update(['is_active' => $active, 'is_default' => $active && $series->is_default]);
            $this->sync->ensureDefaults($company);

            activity('configuracion')->performedOn($series)->causedBy($user)->event('updated')
                ->log(($active ? 'Serie activada: ' : 'Serie desactivada: ').$series->series);
        });
    }

    /**
     * Solo series sin uso: una serie con comprobantes se desactiva, no se
     * elimina (#22). La API también lo valida.
     */
    public function delete(Company $company, User $user, DocumentSeries $series): void
    {
        if ($series->last_number > 0) {
            throw ValidationException::withMessages(['series' => 'La serie ya tiene comprobantes emitidos: desactívala en lugar de eliminarla.']);
        }

        if ($series->api_id !== null) {
            try {
                $this->factory->configurationFor($company)->deleteSeries($series->api_id);
            } catch (SunatApiException $e) {
                throw ValidationException::withMessages(['series' => 'API SUNAT: '.$e->getMessage()]);
            }
        }

        DB::transaction(function () use ($company, $user, $series): void {
            activity('configuracion')->performedOn($series)->causedBy($user)->event('deleted')
                ->log('Serie eliminada: '.$series->series);

            $series->delete();
            $this->sync->ensureDefaults($company);
        });
    }

    public function setDefault(User $user, DocumentSeries $series): void
    {
        if (! $series->is_active) {
            throw ValidationException::withMessages(['series' => 'Solo una serie activa puede ser la predeterminada.']);
        }

        DB::transaction(function () use ($user, $series): void {
            DocumentSeries::query()
                ->where('establishment_id', $series->establishment_id)
                ->where('document_type', $series->document_type)
                ->update(['is_default' => false]);
            $series->update(['is_default' => true]);

            activity('configuracion')->performedOn($series)->causedBy($user)->event('updated')
                ->log("Serie predeterminada: {$series->series}");
        });
    }
}
