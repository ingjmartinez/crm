<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Middleware;
use Symfony\Component\HttpFoundation\Response;

class HandleV2InertiaRequests extends Middleware
{
    protected $rootView = 'v2';

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        config()->set('inertia.use_script_element_for_initial_page', true);

        return parent::handle($request, $next);
    }

    /** @return array<string, mixed> */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => ['user' => $request->user()?->only('name', 'email')],
            'navigation' => [
                ['label' => 'Dashboard', 'url' => route('dashboard.index', [], false), 'icon' => 'dashboard', 'inertia' => false],
                ['label' => 'BI', 'url' => route('bi.index', [], false), 'icon' => 'layers', 'inertia' => false],
                ['label' => 'Usuarios', 'url' => route('usuarios.index', [], false), 'icon' => 'shield', 'inertia' => false],
                ['label' => 'Contabilidad', 'url' => route('contabilidad.index', [], false), 'icon' => 'layers', 'inertia' => false],
            ],
            'legacyUrl' => route('dashboard.index', [], false),
            'logoutUrl' => route('logout', [], false),
            'csrfToken' => csrf_token(),
        ];
    }
}
