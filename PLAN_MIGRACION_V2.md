# Plan de migración a V2 (Inertia + Vue)

Documento de trabajo para el responsable del proyecto y el agente. Creado el 2026-11-30.

## Cómo usar este documento

- **Antes de trabajar:** leer las secciones 3, 4 y 5, y revisar el estado en la sección 9.
- **Al trabajar:** un solo módulo a la vez, siguiendo la sección 6.
- **Al terminar una sesión:** actualizar la sección 9 y anotar decisiones en la sección 10.
- Si el código contradice este documento, verificar el código y corregir el documento.

---

## 1. Foto del proyecto (2026-11-30)

Proyecto **grande**, mantenido por un solo autor. Primer commit: 2026-01-20.

| Indicador | Valor aproximado |
|---|---|
| PHP sin vistas Blade | 121,000 líneas en 914 archivos |
| Vistas Blade | 108,000 líneas en 239 archivos |
| JavaScript y Vue | 5,700 líneas |
| Declaraciones de rutas | 655 |
| Controladores / modelos | 115 / 112 archivos |
| Servicios / Form Requests | 67 / 148 archivos |
| Migraciones / archivos de pruebas | 189 / 113 |
| Commits | 537 |

**Stack actual:** PHP 8.3, Laravel 12, MySQL, Blade, Inertia + Vue 3 (solo en BI), Tailwind 4, Vite, Spatie Permission, PHPUnit, Pint. Livewire está instalado, pero casi sin uso. Las colas, la caché y las sesiones usan la base de datos.

**Puntos débiles observados:**

- La base de datos se inició a mano; las migraciones se incorporaron después.
- De 240 vistas Blade (conteo posterior), 158 incluyen `<script>` y 90 usan `fetch` o axios.
- Vistas muy grandes, como `reporte-nuevo-incentivo-v6.blade.php` (unas 8,200 líneas).
- Controladores pesados: `IncentivosController`, `AgenciaController`, `ReporteController`.
- Versiones acumuladas: incentivos v4, v5 y v6; rentabilidad V6, V7, V10 y V11. **Falta confirmar cuáles siguen en uso.**
- 966 usos de SQL crudo o consultas directas en 87 archivos. Revisar que los valores vayan como parámetros.
- No se vio configuración de integración continua en `.github`.

No se ha hecho una revisión de calidad del código ni se ha ejecutado la suite de pruebas.

## 2. Decisiones tomadas

| Opción | Resultado | Motivo |
|---|---|---|
| Laravel + Inertia + Vue | **Elegida** | Aprovecha el PHP existente; Inertia y Vue ya funcionan en BI |
| Livewire | Descartada | Casi sin uso; los reportes son pesados e interactivos |
| React | Descartada | Cambiar no compensa teniendo Vue |
| API separada + SPA | Descartada por ahora | Solo si aparece una app móvil u otro cliente |
| Reescribir en otro lenguaje | Descartada | Costo muy alto sin beneficio que lo justifique |
| Proyecto nuevo en Laravel 13 con base nueva | Descartada | Duplica usuarios y catálogos, y obliga a sincronizar dos sistemas |
| **V2 dentro de este proyecto, misma base de datos** | **Elegida** | Migración gradual, módulo por módulo, sin afectar a los usuarios |

## 3. Estrategia

1. Las pantallas nuevas se construyen en este proyecto bajo el prefijo `/v2`.
2. Al principio solo las ve `superadmin`.
3. Cada módulo tiene su propio permiso, para abrirlo a usuarios piloto.
4. Se reutilizan las tablas que sirven; las demás se crean nuevas en la misma base.
5. **Cada módulo se activa en producción cuando está listo.** No se espera a tener todo.
6. La versión vieja del módulo se conserva hasta confirmar que la nueva funciona.

## 4. Reglas obligatorias

### Código

- [ ] No modificar vistas, rutas ni controladores viejos sin autorización.
- [ ] Nada nuevo en Blade con JavaScript, salvo PDF, correos y arreglos pequeños.
- [ ] Reutilizar los servicios correctos. No duplicar un mismo cálculo.
- [ ] Validación con Form Requests y lógica de negocio en servicios.
- [ ] Respetar `CLAUDE.md`. No cambiar dependencias sin autorización.
- [ ] Cada cambio lleva pruebas; ejecutar `vendor/bin/pint --dirty` al terminar.

### Base de datos

- [ ] **Nunca** ejecutar `migrate:fresh`, `migrate:refresh`, `migrate:reset` ni `db:wipe`.
- [ ] Desarrollar contra una **copia** de la base, nunca contra la de producción.
- [ ] Copia de seguridad verificada antes de migrar en producción.
- [ ] En tablas que usa el código viejo, **solo agregar** (columnas opcionales, índices). No renombrar, borrar ni cambiar tipos.
- [ ] Antes de añadir llaves foráneas o valores únicos, comprobar datos huérfanos y duplicados, y que el código viejo no choque con la restricción.
- [ ] Cada dato tiene **una sola tabla que manda**. Evitar escribir lo mismo en dos tablas.
- [ ] Una migración ya ejecutada no se edita; se crea otra.

### Seguridad

- [ ] Proteger la **ruta** en el servidor. Ocultar el menú no basta.
- [ ] Permiso separado para ver y para modificar.
- [ ] Recordar que `/v2` escribe sobre datos reales cuando la tabla es compartida.

### Pruebas

- `phpunit.xml` usa SQLite en memoria, separado de MySQL.
- Ejecutar `php artisan config:clear` antes de probar (`composer test` ya lo hace). Una configuración en caché puede ignorar ese aislamiento.
- Las tablas creadas a mano pueden no existir en SQLite. Resolverlo con migraciones base protegidas con `Schema::hasTable()`, probadas primero en la copia.
- El SQL propio de MySQL puede fallar en SQLite. Si hace falta, usar una base MySQL **exclusiva para pruebas**.
- La comparación de resultados viejos y nuevos con datos reales se hace contra la copia, no dentro de la suite en SQLite.

## 5. Arquitectura V2

### Estructura

```
routes/v2.php
app/Http/Controllers/V2/
app/Http/Requests/V2/
app/Http/Middleware/HandleV2InertiaRequests.php
resources/views/v2.blade.php
resources/js/v2/app.js
resources/js/v2/Layouts/
resources/js/v2/Components/
resources/js/v2/pages/<Modulo>/
tests/Feature/V2/
```

Los servicios y modelos compartidos se quedan donde están.

### Rutas

En `routes/web.php`, una sola vez:

```php
Route::middleware([
    'auth',
    'force.password.change',
    \App\Http\Middleware\EnsureViewPermission::class,
    \App\Http\Middleware\HandleV2InertiaRequests::class,
])->prefix('v2')->name('v2.')->group(base_path('routes/v2.php'));
```

En `routes/v2.php`, por módulo:

```php
Route::get('/zonas', [ZonaController::class, 'index'])
    ->middleware('can:v2.zonas.view')
    ->name('zonas.index');

Route::post('/zonas', [ZonaController::class, 'store'])
    ->middleware('can:v2.zonas.gestionar')
    ->name('zonas.store');
```

El nombre del módulo es un ejemplo.

### Permisos (sistema que ya existe)

- `Gate::before` en `AppServiceProvider` da acceso total a `superadmin`.
- Los permisos terminados en `.view` admiten permitir o negar **por usuario**.
- `EnsureViewPermission` solo controla las rutas registradas en el catálogo (`ViewPermissionCatalog`). Una ruta que no esté ahí **pasa sin control**, por eso cada ruta V2 lleva `can:`.

Para cada módulo:

1. Crear los permisos `v2.<modulo>.view` y `v2.<modulo>.gestionar` con una migración o seeder repetible (`Permission::findOrCreate`).
2. Registrar la ruta en `config/view_permissions.php` para poder asignarla desde la gestión de usuarios:

```php
'v2' => [
    '/v2/zonas' => 'v2.zonas.view',
],
```

3. No asignarlos a ningún rol durante el desarrollo. Revisar que ningún seeder los asigne automáticamente.
4. Probar que un usuario sin permiso recibe 403, tanto al ver como al guardar.

### Inertia y Vue

Seguir el patrón de BI (`HandleBiInertiaRequests`, `bi.blade.php`, `resources/js/bi/app.js`), con estas diferencias:

- Vista raíz `v2`.
- Añadir `resources/js/v2/app.js` a `input` en `vite.config.js`.
- Cargar las páginas automáticamente:

```js
const pages = import.meta.glob('./pages/**/*.vue');

createInertiaApp({
    resolve: (name) => pages[`./pages/${name}.vue`](),
    // setup igual que en BI
});
```

- Entre pantallas V2 se usa `<Link>`; hacia pantallas viejas, un `<a href>` normal.
- En cada despliegue ejecutar `npm run build`.

## 6. Proceso por módulo

### Paso 1. Inventario

- [ ] Pantallas, rutas, controladores y servicios.
- [ ] Tablas que lee y que escribe.
- [ ] Otros módulos, comandos, trabajos o integraciones que usan esas tablas.
- [ ] Qué está sin uso y no se migra.

### Paso 2. Reglas de negocio

- [ ] Documentarlas en lenguaje claro.
- [ ] **Revisión del responsable antes de programar.**
- [ ] No descartar una regla rara sin confirmar para qué existe.

### Paso 3. Datos

Decidir por tabla:

| Caso | Acción |
|---|---|
| La tabla sirve | Reutilizar |
| Falta algo menor | Agregar columnas opcionales o índices |
| El diseño no sirve | Crear tabla nueva e importador |

Si hay tabla nueva:

- [ ] Migración con llaves foráneas, índices y nombres consistentes.
- [ ] Guardar el identificador anterior (`legacy_id`).
- [ ] Comando importador que pueda ejecutarse muchas veces sin duplicar.
- [ ] El importador contempla registros modificados y borrados.
- [ ] Definir quién más lee la tabla vieja y qué pasará con ellos tras el cambio.
- [ ] Definir cómo volver atrás, incluido lo escrito en la tabla nueva.

### Paso 4. Lógica y pruebas

- [ ] Servicios, Form Requests y controlador V2.
- [ ] Pruebas de casos normales, errores y permisos.
- [ ] Comparar viejo y nuevo con datos reales en la copia: cantidades y totales por mes, agencia y empleado, según aplique.

### Paso 5. Vistas

- [ ] Páginas Vue con layout y componentes reutilizables.
- [ ] Estados de carga, vacío y error.
- [ ] Revisión en pantalla de escritorio y móvil.

### Paso 6. Piloto

- [ ] Desplegar visible solo para `superadmin`.
- [ ] Dar permiso a dos o tres usuarios.
- [ ] Usar en paralelo y comparar resultados varios días.

### Paso 7. Cambio

- [ ] Copia de seguridad.
- [ ] Si hay tabla nueva: cerrar el módulo unos minutos, ejecutar el importador y verificar totales.
- [ ] Dar el permiso a los usuarios y apuntar el menú a `/v2`.
- [ ] Impedir que se siga escribiendo desde la pantalla vieja.
- [ ] Vigilar errores y resultados.

### Paso 8. Retiro

- [ ] Tras un periodo estable, quitar vistas, rutas y controladores viejos.
- [ ] Redirigir las direcciones antiguas.
- [ ] Archivar las tablas reemplazadas antes de borrarlas, en una decisión aparte.
- [ ] Hacer la limpieza pendiente de columnas y restricciones.

## 7. Fases

### Fase 0. Preparación

- [ ] Preparar la copia de la base de datos para desarrollo.
- [ ] Ejecutar la suite de pruebas y anotar el resultado actual.
- [ ] Inventario general: tablas con y sin migración, relaciones faltantes, tablas sin uso.
- [ ] Confirmar qué versiones de incentivos y rentabilidad siguen en uso.
- [ ] Añadir a `CLAUDE.md` y `AGENTS.md`, fuera del bloque `laravel-boost-guidelines`: «Para trabajo en V2, seguir `PLAN_MIGRACION_V2.md`».

### Fase 1. Base de V2

- [ ] Middleware, vista raíz, entrada de Vite y rutas.
- [ ] Layout, menú y componentes básicos (tabla, formulario, avisos).
- [ ] Página de inicio `/v2` protegida y su prueba de permisos.

### Fase 2. Módulo piloto

Un catálogo pequeño, para probar el proceso completo. Candidatos por confirmar en el inventario: tipos de pago, catálogo de juegos o zonas.

### Fase 3. Catálogos base

Zonas, rutas, agencias y empleados.

### Fase 4. Módulos operativos y reportes

El orden se define según el inventario: dependencias, uso y dolor actual.

### Fase 5. Módulos críticos

Incentivos y contabilidad, cuando el proceso ya esté probado.

## 8. Mejoras recomendadas (pendientes de aprobar)

| Mejora | Cuándo |
|---|---|
| TypeScript en el código Vue nuevo | Decidir antes de la Fase 1 |
| Librería de componentes (p. ej. PrimeVue) | Decidir antes de la Fase 1 |
| Larastan junto a Pint | Fase 0 o 1 |
| Integración continua (pruebas y análisis) | Fase 0 o 1 |
| Colas para PDF, Excel y cálculos largos | Al migrar cada módulo que lo necesite |
| Redis | Solo cuando las mediciones lo justifiquen |
| Actualizar a Laravel 13 | Como tarea separada, no mezclada con un módulo |

MySQL se mantiene. Ante reportes lentos: primero índices y tablas de resumen.

## 9. Estado

Estados: Pendiente · Inventario · Desarrollo · Piloto · Activo · Retirado.

| Módulo | Estado | Notas |
|---|---|---|
| Fase 0: preparación | Pendiente | |
| Fase 1: base de V2 | Pendiente | |
| Módulo piloto | Pendiente | Por elegir |
| BI | Ya en Vue | Fuera de la estructura V2; decidir si se integra |

**Siguiente paso:** preparar la copia de la base y hacer el inventario general.

## 10. Bitácora de decisiones

| Fecha | Decisión |
|---|---|
| 2026-11-30 | V2 dentro de este proyecto, misma base de datos, activación módulo por módulo |

## 11. Instrucciones para pedir trabajo al agente

**Inventario:**

> Lee PLAN_MIGRACION_V2.md. Haz el inventario del módulo X (Paso 1) y documenta sus reglas de negocio (Paso 2). No modifiques código.

**Desarrollo:**

> Lee PLAN_MIGRACION_V2.md. Con las reglas ya aprobadas del módulo X, propón los cambios de datos (Paso 3) y espera mi aprobación antes de crear migraciones.

**Cierre:**

> Actualiza el estado y la bitácora de PLAN_MIGRACION_V2.md con lo que se hizo y lo que falta.
