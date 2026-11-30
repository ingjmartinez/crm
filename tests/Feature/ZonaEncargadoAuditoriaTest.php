<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ZonaEncargadoAuditoriaTest extends TestCase
{
    public function test_audit_report_route_is_restricted_to_superadmin(): void
    {
        $route = Route::getRoutes()->getByName('zona-encargados.auditoria');

        $this->assertNotNull($route);
        $this->assertContains('role:superadmin|admin2', $route->gatherMiddleware());
    }

    public function test_encargado_page_only_shows_history_link_to_superadmin(): void
    {
        $view = file_get_contents(resource_path('views/zona_encargado/index.blade.php'));

        $this->assertStringContainsString("@hasanyrole('superadmin|admin2')", $view);
        $this->assertStringContainsString("route('zona-encargados.auditoria')", $view);
    }

    public function test_audit_report_displays_previous_and_new_blocks(): void
    {
        $view = file_get_contents(resource_path('views/zona_encargado/auditoria.blade.php'));

        $this->assertStringContainsString('Bloque anterior → nuevo', $view);
        $this->assertStringContainsString("data_get(\$auditoria->datos, 'bloque_anterior_id')", $view);
        $this->assertStringContainsString("data_get(\$auditoria->datos, 'bloque_nuevo_id')", $view);
    }
}
