<?php

namespace App\Providers;

use App\Domain\Auth\Contracts\ExternalUserRepositoryInterface;
use App\Domain\Auth\Contracts\PasswordVerifierInterface;
use App\Domain\Dashboard\Contracts\CatalogRepositoryInterface;
use App\Domain\Dashboard\Contracts\RecruitmentMetricsRepositoryInterface;
use App\Domain\Dashboard\Contracts\StageSlaProviderInterface;
use App\Domain\Dashboard\Contracts\StageSlaWriterInterface;
use App\Domain\Dashboard\Contracts\VacancyStatsRepositoryInterface;
use App\Domain\Portal\Contracts\PortalRepositoryInterface;
use App\Domain\Vacancies\Contracts\VacancyRepositoryInterface;
use App\Infrastructure\Auth\Repositories\EloquentExternalUserRepository;
use App\Infrastructure\Auth\Security\JasyptPasswordVerifier;
use App\Infrastructure\Dashboard\DbStageSlaProvider;
use App\Infrastructure\Dashboard\EloquentRecruitmentMetricsRepository;
use App\Infrastructure\Dashboard\EloquentVacancyStatsRepository;
use App\Infrastructure\Dashboard\ExternalCatalogRepository;
use App\Infrastructure\Portal\Repositories\EloquentPortalRepository;
use App\Infrastructure\Vacancies\EloquentVacancyRepository;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Hexagonal: Puerto (Domain) -> Adaptador (Infrastructure).
        // El caso de uso solo pide la interfaz, Laravel inyecta el Eloquent externo.
        $this->app->bind(
            ExternalUserRepositoryInterface::class,
            EloquentExternalUserRepository::class,
        );

        // Verificador Jasypt legacy: la clave maestra es SEC_ENCRYP y se
        // lee en la BD (igual que Java); el .env solo es respaldo.
        $this->app->bind(
            PasswordVerifierInterface::class,
            fn () => new JasyptPasswordVerifier($this->legacyEncryptionKey()),
        );

        // Hexagonal Dashboard: puertos -> adaptadores.
        $this->app->bind(
            VacancyStatsRepositoryInterface::class,
            EloquentVacancyStatsRepository::class,
        );
        $this->app->bind(
            CatalogRepositoryInterface::class,
            ExternalCatalogRepository::class,
        );
        $this->app->bind(
            RecruitmentMetricsRepositoryInterface::class,
            EloquentRecruitmentMetricsRepository::class,
        );
        $this->app->bind(
            StageSlaProviderInterface::class,
            DbStageSlaProvider::class,
        );
        $this->app->bind(
            StageSlaWriterInterface::class,
            DbStageSlaProvider::class,
        );

        // Hexagonal Vacantes: el adaptador Livewire depende del puerto, no de Eloquent.
        $this->app->bind(
            VacancyRepositoryInterface::class,
            EloquentVacancyRepository::class,
        );

        // Hexagonal Portal: la landing y el admin dependen del puerto, no de Eloquent.
        $this->app->bind(
            PortalRepositoryInterface::class,
            EloquentPortalRepository::class,
        );
    }

    /**
     * Clave maestra del cifrado legacy (SEC_ENCRYP).
     * Fuente de verdad: core_parametros_generales, como la lee Java.
     * Respaldo: .env DB_EXTERNAL_PASSWORD_KEY (mismo valor hoy).
     * Se resuelve perezosamente (al pedir el verificador), nunca en boot.
     */
    private function legacyEncryptionKey(): string
    {
        try {
            $value = DB::connection('external_auth')
                ->table('core_parametros_generales')
                ->where('clave', 'SEC_ENCRYP')
                ->value('valor');

            if (is_string($value) && $value !== '') {
                return $value;
            }
        } catch (\Throwable) {
            // Sin BD disponible: se usa el respaldo de .env.
        }

        return (string) config('database.connections.external_auth.password_key', '');
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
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
}
