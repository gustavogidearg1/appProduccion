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
        // Middleware "area:calidad" o "area:produccion|calidad" (alias en bootstrap/app.php).
        // Acceso según el sector del usuario en Club Comofra; ver la tabla al final de routes/web.php.
        // Va como clase anónima para no sumar archivos de clase (en el hosting exigen regenerar el autoload).
        $this->app->bind('acceso.area', fn () => new class {
            public function handle(\Illuminate\Http\Request $request, \Closure $next, string $area)
            {
                abort_unless($request->user()?->puedeVerArea($area), 403);
                return $next($request);
            }
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
