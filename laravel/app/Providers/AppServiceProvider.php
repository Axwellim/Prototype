<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(\App\Services\RevisionLenguaje::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->app->setLocale('es');
        \Illuminate\Support\Facades\Queue::before(function (\Illuminate\Queue\Events\JobProcessing $event) {
            if (in_array($event->job->resolveName(),[\App\Jobs\ClasificarDocumento::class,\App\Jobs\ProcesarDocumento::class],true))
                app(\App\Services\CatalogosInstitucionales::class)->cargar();
        });
    }
}
