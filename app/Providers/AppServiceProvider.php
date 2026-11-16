<?php

namespace App\Providers;

use App\Domain\Company\Settings\Preferences;
use App\Domain\Company\Support\CompanyContext;
use App\Domain\Security\SystemRole;
use App\Integrations\SunatApi\AllowedBaseUrls;
use App\Integrations\SunatApi\Simulator\SunatApiSimulator;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Illuminate\Foundation\DevCommands;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Spatie\Activitylog\Models\Activity;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Una instancia por petición y por job: un job nunca hereda la
        // empresa activa de otro.
        $this->app->scoped(CompanyContext::class);
        $this->app->scoped(Preferences::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureAuthorization();
        $this->configureAuditing();

        // `php artisan dev` también levanta el programador: consulta los
        // comprobantes que SUNAT aún no respondió, resúmenes y bajas.
        DevCommands::artisan('schedule:work', 'scheduler');

        if (AllowedBaseUrls::simulatorEnabled()) {
            SunatApiSimulator::register();
        }
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    /**
     * El Administrador de la empresa activa tiene todos los permisos, incluso
     * los que se agreguen en módulos futuros antes de volver a sembrar roles.
     */
    protected function configureAuthorization(): void
    {
        Gate::before(function (User $user): ?bool {
            if (! app(CompanyContext::class)->has()) {
                return null;
            }

            return $user->hasRole(SystemRole::Administrator->value) ? true : null;
        });
    }

    protected function configureAuditing(): void
    {
        Activity::saving(function (Activity $activity): void {
            if ($activity->getAttribute('company_id') === null) {
                $activity->setAttribute('company_id', app(CompanyContext::class)->id());
            }
        });

        Event::listen(Login::class, function (Login $event): void {
            if (! $event->user instanceof User) {
                return;
            }

            $event->user->forceFill(['last_login_at' => now()])->saveQuietly();

            // Aún no hay empresa activa (la fija el middleware en la siguiente
            // petición): se registra en la empresa predeterminada si sigue
            // teniendo acceso, para que aparezca en su historial.
            $companyId = $event->user->default_company_id !== null
                ? CompanyContext::accessibleCompanies($event->user)->whereKey($event->user->default_company_id)->value('companies.id')
                : null;

            activity('seguridad')
                ->causedBy($event->user)
                ->event('login')
                ->tap(fn (Activity $activity) => $activity->setAttribute('company_id', $companyId))
                ->log('Inicio de sesión');
        });
    }
}
