<?php

namespace Tests\Feature\V2;

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class V2FoundationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        foreach ([
            '0001_01_01_000000_create_users_table.php',
            '2026_02_23_000000_create_permission_tables.php',
            '2026_06_05_100000_add_must_change_password_to_users_table.php',
            '2026_10_05_172013_create_user_view_permissions_table.php',
        ] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Route::middleware(Route::getRoutes()->getByName('v2.dashboard')->gatherMiddleware())
            ->get('/v2/__foundation-test', fn () => Inertia::render('FoundationTest'))
            ->name('test.v2.foundation');
    }

    public function test_guests_must_sign_in(): void
    {
        $this->get('/v2')->assertRedirect(route('login'));
        $this->get('/v2/__foundation-test')->assertRedirect(route('login'));
    }

    /** @return array<string, array{string}> */
    public static function restrictedRoles(): array
    {
        return ['admin' => ['admin'], 'admin2' => ['admin2'], 'rh' => ['rh']];
    }

    #[DataProvider('restrictedRoles')]
    public function test_other_roles_cannot_access_v2_even_with_permissions(string $role): void
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate($role, 'web'));
        $user->givePermissionTo(Permission::findOrCreate('v2.dashboard.view', 'web'));
        $user->viewPermissions()->attach(Permission::findByName('v2.dashboard.view'), ['allowed' => true]);
        $this->actingAs($user)->get('/v2')->assertForbidden();
        $this->get('/v2/__foundation-test')->assertForbidden();
        $this->getJson('/v2')->assertForbidden();
    }

    public function test_superadmin_keeps_the_blade_shell_with_an_isolated_vue_content_root(): void
    {
        $user = User::factory()->create(['name' => 'Administrador V2']);
        $user->assignRole(Role::findOrCreate('superadmin', 'web'));
        $this->actingAs($user)->get('/v2')->assertRedirect('/dashboard');
        $this->get('/v2/componentes')->assertNotFound();
        $this->get('/v2/__foundation-test')->assertOk()
            ->assertViewIs('v2')->assertSee('data-layout="vertical"', false)
            ->assertSee('data-topbar="light"', false)->assertSee('data-sidebar="dark"', false)
            ->assertSee('id="page-topbar"', false)->assertSee('id="navbar-nav"', false)
            ->assertSee('class="crm-vue-content"', false)->assertDontSee('id="v2-sidebar"', false)
            ->assertDontSee('bi-loading')->assertInertia(fn (Assert $page) => $page
            ->component('FoundationTest', false)->where('auth.user.name', 'Administrador V2')
            ->missing('auth.user.password')->has('navigation', 4)
            ->where('navigation.0.url', '/dashboard')->where('navigation.0.inertia', false));
        $version = app(\App\Http\Middleware\HandleV2InertiaRequests::class)->version(\Illuminate\Http\Request::create('/v2'));
        $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => $version])->get('/v2/__foundation-test')->assertOk()
            ->assertHeader('X-Inertia', 'true')->assertJsonPath('component', 'FoundationTest');
    }

    public function test_forced_password_change_still_applies_to_v2(): void
    {
        $user = User::factory()->create(['must_change_password' => true]);
        $user->assignRole(Role::findOrCreate('superadmin', 'web'));
        $this->actingAs($user)->get('/v2')->assertRedirect(route('password.force.form'));
    }

    public function test_all_v2_routes_have_the_superadmin_boundary(): void
    {
        $routes = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($route): bool => str_starts_with($route->getName() ?? '', 'v2.'));
        $this->assertCount(1, $routes);
        foreach ($routes as $route) {
            $this->assertContains('auth', $route->gatherMiddleware());
            $this->assertContains('role:superadmin', $route->gatherMiddleware());
            $this->assertContains(\App\Http\Middleware\HandleV2InertiaRequests::class, $route->gatherMiddleware());
        }
    }
}
