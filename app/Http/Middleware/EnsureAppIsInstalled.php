<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAppIsInstalled
{
    /**
     * Handle an incoming request.
     *
     * Redirects to the web installer if the application has not been installed yet.
     * The install.lock file is the single source of truth for installation status.
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Instalador: só existe enquanto não há install.lock. Depois disso as rotas
        // de passo (criar admin, banco, chave de IA, finalizar) somem — sem isto
        // qualquer um que alcançasse a porta criava um usuário e entrava.
        // A página /install continua redirecionando para / (InstallController@index).
        if ($request->is('install*')) {
            if (file_exists(storage_path('install.lock')) && !$request->is('install')) {
                abort(404);
            }

            return $next($request);
        }

        // Always allow static assets and health check
        if ($request->is('up') || $request->is('_debugbar*')) {
            return $next($request);
        }

        // Check for the installation lock file
        if (!file_exists(storage_path('install.lock'))) {
            return redirect('/install');
        }

        return $next($request);
    }
}
