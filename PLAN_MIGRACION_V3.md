# Plan de migración del CRM — revisión V3

Laravel 12 + Inertia + Vue 3. Documento de trabajo creado el 2026-11-30.

Esta es la **tercera revisión del plan**. V2 identifica la base técnica de Vue/Inertia y Velzon SaaS. Los módulos nuevos se integrarán en el menú habitual del CRM; no habrá un espacio de demostración separado. El prefijo `/v2` queda como base técnica restringida mientras se decide la publicación de cada módulo.

Revisa y amplía [PLAN_MIGRACION_V2.md](PLAN_MIGRACION_V2.md), que se conserva como antecedente. Ninguna tarea de implementación se considera ejecutada por aparecer en este documento.

## 1. Objetivo y decisiones que se mantienen

Migrar gradualmente el CRM para facilitar su uso y mantenimiento, conservando las reglas de negocio y la continuidad de las operaciones. El proyecto gestiona ventas, personal, incentivos, pagos y contabilidad: la modernización debe cubrir tanto la interfaz como la confiabilidad de sus resultados y procesos.

Se trabajará en dos líneas coordinadas: **estabilizar datos, cálculos y automatizaciones existentes**, y **migrar la experiencia de uso a V2**. Las correcciones prioritarias no deben esperar a que se sustituya su pantalla; tampoco se exigirá corregir todo el CRM antes de iniciar un piloto independiente y de bajo impacto.

- Mantener Laravel, MySQL e Inertia con Vue.
- Construir V2 dentro del repositorio actual, con la misma identidad de usuarios y los mismos catálogos compartidos que corresponda conservar.
- Trabajar por módulos completos: datos, reglas, autorización, interfaz y operación.
- Reutilizar modelos y servicios correctos; no duplicar cálculos para cambiar una pantalla.
- Conservar las pantallas antiguas hasta comprobar que su sustitución funciona.
- Separar las actualizaciones de Laravel y la incorporación de dependencias del trabajo funcional de cada módulo.
- Incorporar BI a la nueva estructura solo cuando se decida expresamente. Su implementación actual sirve como referencia, no como plantilla que deba copiarse completa.

## 2. Cómo usar el plan

1. Antes de trabajar, revisar las reglas de la sección 4, las prioridades de la sección 13, la ficha del módulo y el estado de la sección 14.
2. Trabajar en un módulo a la vez, salvo tareas independientes de preparación.
3. Para cada módulo, completar inventario, reglas, dependencias y criterios de aceptación antes de implementar su sustitución.
4. Al terminar una sesión de trabajo sobre V2, registrar resultado, evidencia y siguiente acción en su ficha y en la bitácora.
5. Si el código contradice el plan, comprobar el comportamiento y registrar la diferencia antes de decidir el cambio.

Aplican `AGENTS.md` y `CLAUDE.md`. Las autorizaciones ya otorgadas para una tarea siguen vigentes; no pedir de nuevo aprobación para pasos cubiertos por ellas. Las decisiones de negocio pendientes, los cambios de dependencias y las operaciones fuera del alcance autorizado se consultan al responsable.

## 3. Situación inicial: hechos y pendientes de comprobar

| Área | Evidencia disponible | Pendiente |
|---|---|---|
| Aplicación | Laravel 12, Blade e Inertia/Vue en BI | Inventario de pantallas activas y dependencias por módulo |
| Permisos | Spatie, catálogo de páginas y excepciones individuales `.view` | Resolver la publicación experimental de V2 y los roles de piloto |
| Frontend | Vite y Vue ya configurados; BI tiene entrada propia | Definir entrada, layout y componentes comunes de V2 |
| Compilación Docker | El Dockerfile ejecuta `npm ci` y `npm run build` | Confirmar que Dokploy utiliza ese archivo y cómo publica los recursos |
| Despliegue | El responsable informa despliegue automático desde `main` | Registrar configuración efectiva y secuencia de release |
| Infraestructura | `docker-compose.yml` declara Redis para algunos servicios | Verificar conexión efectiva de caché, sesiones, colas y workers en Dokploy |
| Datos | Existen tablas históricas creadas fuera de migraciones | Comparar esquema real con migraciones y consumidores existentes |
| Pruebas | PHPUnit usa SQLite en memoria; se han ejecutado grupos de pruebas | Obtener una línea base completa y reproducible |

La ejecución previa de 12 archivos de pruebas BI terminó con 123 pruebas correctas y 11 fallidas, con errores de tablas o columnas ausentes en sus esquemas de prueba. Es una referencia de esta revisión, no una certificación de la suite completa ni un motivo para ignorar esos fallos.

No copiar cifras de archivos o líneas como si fueran permanentes: cualquier medición debe incluir fecha, commit y procedimiento utilizado.

### Hallazgos de la revisión transversal del repositorio

Revisión estática del 2026-11-30 sobre el código de referencia `8c0614b`. No equivale a una prueba funcional de todos los flujos ni a verificar la configuración efectiva de producción. Las referencias siguientes permiten localizar el comportamiento; las condiciones de aceptación se desarrollan en las secciones posteriores.

| Hallazgo confirmado en el código | Evidencia | Acción propuesta |
|---|---|---|
| V6 y contabilidad reutilizan controladores y respuestas de V5 | [IncentivoV6Controller](app/Http/Controllers/IncentivoV6Controller.php), [gasto de incentivos](app/Http/Controllers/ContabilidadGastoIncentivoAgenciaController.php) | Extraer casos de uso independientes de HTTP y resultados compartidos |
| El guardado del período recibe importes del navegador y sustituye sus detalles al actualizar la revisión | [guardarPeriodo](app/Http/Controllers/IncentivoV6Controller.php), [validación](app/Http/Requests/GuardarPeriodoIncentivoV6Request.php) | Definir cálculo definitivo, ajustes permitidos y conservación de revisiones aprobadas |
| El ETL de ventas por producto borra la fecha antes de insertar por lotes | [ETL Lotobet](app/Services/Etl/LotobetVentasProductoEtlService.php) | Validar y publicar un lote completo conservando el último válido ante errores |
| La versión de los precálculos de encargados refleja horarios, no las ventas importadas | [PrecalculoEncargados](app/Services/Bi/PrecalculoEncargados.php) | Vincular resultados a sus fuentes y recalcular fechas corregidas |
| El auto proceso depende del minuto exacto y registra intento aunque haya error | [RunAutoProcesoProgramado](app/Console/Commands/RunAutoProcesoProgramado.php) | Recuperar ejecuciones vencidas y separar último intento de último éxito |
| Parte del cálculo se ejecuta en un procedimiento MySQL | [IncentivosController](app/Http/Controllers/IncentivosController.php), [CalculoIncentivo.sql](database/CalculoIncentivo.sql) | Inventariar objetos de base de datos y versionar el contrato de cálculo |
| Hay borrados mediante GET, verificaciones TLS desactivadas y contraseñas temporales compartidas | [rutas](routes/web.php), [sesión Lotobet](app/Services/Lotobet/LotobetSessionService.php), [usuarios](app/Http/Controllers/UserController.php) | Preparar correcciones de seguridad específicas y verificables |
| Hay HTML construido con datos sin escape en el punto de inserción | [vista de encargados](resources/views/zona_encargado/index.blade.php) | Usar renderizado escapado y revisar puntos equivalentes |
| Existen pruebas de interfaz basadas en texto o fragmentos de código, sin un comando habitual de pruebas de navegador | [pruebas de BI](tests/Unit/BiEncargadosPanelTest.php), [package.json](package.json) | Complementarlas con recorridos de comportamiento y conectar las pruebas JS al flujo habitual |

La revisión midió 240 vistas Blade: 158 incluyen `<script>` y 90 realizan peticiones mediante `fetch`, axios o `$.ajax`. La vista de incentivos V6 ronda 8.200 líneas y `Dashboard.vue` ronda 1.050. Dividir responsabilidades también es necesario en Vue: el cambio de tecnología no establece por sí mismo límites de tamaño o acoplamiento.

**Decisiones de negocio aún pendientes:** si guardar un período representa borrador o cierre; qué importes permiten ajuste manual; si los reportes históricos utilizan las asignaciones actuales o las vigentes en la fecha; y qué diferencias de fórmula entre versiones son intencionales. No presentar estas decisiones como defectos demostrados ni cambiar resultados sin acordarlas.

## 4. Reglas obligatorias

### Código y alcance

- Seguir las convenciones del proyecto, Form Requests, servicios y pruebas PHPUnit.
- Consultar la documentación de la versión instalada mediante Laravel Boost antes de cambios del ecosistema Laravel.
- No cambiar dependencias sin autorización.
- Crear las pantallas nuevas en Vue. Blade queda para la vista raíz, PDF, correos y mantenimiento autorizado del sistema existente.
- Los cambios en rutas, vistas, controladores o servicios antiguos deben estar incluidos en el alcance autorizado y tener pruebas de regresión cuando afecten su comportamiento.
- Los enlaces entre páginas V2 usan Inertia; los enlaces hacia pantallas antiguas usan navegación completa.
- Ejecutar las pruebas afectadas y `vendor/bin/pint --dirty`. Compilar el frontend cuando se modifique.

### Datos y entornos

- Nunca ejecutar `migrate:fresh`, `migrate:refresh`, `migrate:reset` ni `db:wipe` como parte de esta migración.
- Desarrollar contra una copia aislada, no contra producción.
- La copia debe tener credenciales propias y correos, tareas programadas e integraciones externas desactivados o dirigidos a entornos de prueba.
- No guardar copias de producción, credenciales ni datos personales en Git. Usar datos sintéticos o anonimizados para las pruebas automatizadas.
- Verificar la restauración de la copia de seguridad, no solamente que el archivo exista.
- En tablas compartidas, los cambios iniciales son aditivos y compatibles: columnas opcionales e índices evaluados. No renombrar, eliminar ni cambiar tipos durante la convivencia.
- Antes de agregar claves foráneas o restricciones únicas, revisar datos existentes y todos sus escritores.
- Una migración ejecutada no se edita; se agrega otra.
- Evaluar tiempo, bloqueo y espacio de cada cambio de esquema sobre una copia representativa antes de programar su ejecución en producción.

### Correcciones prioritarias en el sistema existente

Estas correcciones se planifican por alcance e impacto, aunque la pantalla todavía sea Blade:

- Sustituir borrados mediante GET por acciones explícitas con método adecuado, autorización y protección CSRF. Verificar que visitar o precargar una URL no modifique datos.
- Restablecer validación TLS de integraciones, corrigiendo certificados o confianza del entorno; no sustituir un error de certificado por `verify => false`.
- Sustituir la contraseña temporal compartida por invitaciones o restablecimientos individuales, con vencimiento y límites de intentos. Revisar también la limitación de intentos del login y de la confirmación del código.
- Restringir la asignación de roles privilegiados y registrar cambios administrativos de acceso, con actor, fecha y antes/después.
- Eliminar interpolación de datos sin escape en `innerHTML`; emplear nodos de texto o renderizado escapado.
- Revisar volcados SQL, datos exportados y scripts provisionales presentes en el repositorio y en el artefacto de despliegue. Acordar su conservación fuera de Git cuando corresponda; no borrar ni reescribir el historial automáticamente.

La apertura de un piloto exige resolver o aislar los riesgos que afecten a sus operaciones y dependencias. La lista no supone que ya se hayan aplicado correcciones ni autoriza por sí sola cambios en producción.

## 5. Publicación: desplegar no equivale a activar

Cada módulo tendrá un control de publicación en el servidor, independiente de sus permisos. Su estado debe compartirse entre las instancias y poder cambiarse sin depender de ocultar botones en el navegador.

**Decisión del responsable, 2026-12-01: durante la migración, V2 será exclusiva de usuarios con el rol `superadmin`.** El resto de los usuarios continuará utilizando las pantallas actuales. Los estados piloto o activo no amplían por sí solos esta restricción; abrir V2 a otros roles requiere una nueva decisión explícita del responsable.

Aplicar `role:superadmin` al grupo completo `/v2` y a cualquier endpoint auxiliar de V2 que quede fuera de ese prefijo. Ocultar también sus entradas de navegación para los demás roles. Tener permisos V2, un `allow` individual o un enlace directo no sustituye el rol exigido.

| Estado de publicación | Acceso | Escritura |
|---|---|---|
| Desactivado | Nadie entra por las rutas funcionales | Bloqueada |
| Interno | Solo `superadmin` | Según permisos y el modo de escritura del módulo |
| Piloto interno | Solo `superadmin` | Solo dentro del alcance habilitado |
| Activo | Solo `superadmin` mientras siga vigente la exclusividad | Según permiso de acción y alcance de datos |
| Pausado | Lectura o pantalla de mantenimiento, según la ficha | Bloqueada para todos, incluidos administradores |

La habilitación del módulo, el permiso para ejecutar la acción y el alcance de los datos son comprobaciones distintas. Tener un permiso no permite saltarse una publicación desactivada o una pausa de escrituras.

El control de publicación y pausa debe ejecutarse en un middleware o control independiente del bypass de `Gate::before`. Implementarlo únicamente como otro `can:` permitiría que el acceso total de `superadmin` ignorase el bloqueo prometido.

Si el piloto cubre solo determinadas agencias, empresas o rutas, el servidor debe aplicar ese alcance a consultas y escrituras; un filtro visual no lo garantiza.

Pruebas obligatorias: acceso directo, acciones POST/PUT/DELETE, endpoints de datos y exportaciones, tanto dentro como fuera del piloto.

## 6. Permisos de V2 y administración de accesos

### Catálogo y capacidades

- Usar claves explícitas y estables, independientes de los títulos del menú.
- Separar identificador técnico, nombre visible y descripción.
- Registrar las páginas en el catálogo para navegación y gestión de accesos.
- Aplicar autorización explícita a cada ruta, aunque figure en el catálogo.
- Mantener el control de publicación de la sección 5 como barrera adicional.

Ejemplo de capacidades de un módulo:

| Permiso | Uso |
|---|---|
| `v2.zonas.view` | Consultar las páginas y datos del módulo |
| `v2.zonas.gestionar` | Crear y editar, cuando esa agrupación sea suficiente |
| `v2.zonas.eliminar` | Eliminar, si el módulo admite esa operación |
| `v2.zonas.exportar` | Exportar, cuando deba diferenciarse de consultar |

No crear permisos sin una operación concreta que los compruebe. En módulos críticos, desglosar acciones como aprobar, pagar o recalcular cuando la regla de negocio lo requiera.

Los permisos de acción, como `.gestionar`, no se administran mediante las excepciones individuales actuales de páginas `.view`. Las escrituras necesitan también acceso a la página porque `EnsureViewPermission` controla sus subrutas. Mientras V2 sea exclusiva de `superadmin`, no se crearán ni asignarán roles de piloto para otros usuarios. Si posteriormente se autoriza abrirla, el rol lector incluirá `.view` y el gestor incluirá `.view` más las acciones autorizadas. Extender las excepciones individuales a otras acciones sería una tarea independiente.

### Restricciones que deben resolverse antes del piloto

- `MissingViewPermissionsSeeder` otorga automáticamente vistas del catálogo a roles administrativos. Los módulos V2 no publicados deben quedar excluidos explícitamente.
- `RolePermissionSeeder` obtiene permisos existentes para `admin2` y sincroniza asignaciones. No debe utilizarse como actualización general que abra V2 o reemplace decisiones administrativas.
- Un permiso individual `allow` tampoco debe permitir entrar a un módulo desactivado o fuera del piloto.
- La restricción `superadmin` debe seguir bloqueando a `admin`, `admin2` y otros usuarios aunque reciban permisos V2 por un seeder o una excepción individual.
- Separar editar datos de un usuario de administrar sus accesos. Limitar los roles que cada administrador puede asignar y proteger roles del sistema.
- Conservar y probar las restricciones de `admin2`, especialmente para eliminación. Un nuevo permiso no debe contradecir silenciosamente esas reglas.

Las actualizaciones de permisos serán específicas e idempotentes. La creación de un permiso no implica concederlo a todos los roles. Si una actualización agrega o retira una concesión existente, debe indicar a quién afecta y por qué.

### Matriz mínima de pruebas

- Superadmin en estado interno y bloqueo durante una pausa de escrituras.
- Usuario sin el rol `superadmin`, con y sin permisos V2: navegación oculta y acceso directo denegado.
- Usuarios `admin` y `admin2` con permisos V2 o `allow` individual: acceso denegado mientras siga vigente la exclusividad.
- Superadmin en piloto interno: operaciones permitidas únicamente en el alcance habilitado.
- Si se autoriza abrir V2 en el futuro: piloto lector sin escritura y piloto gestor con acciones limitadas.
- Bloqueo individual de una página que el rol permite.
- Acceso por URL directa y a endpoints secundarios.
- Reejecución de seeders sin conceder acceso a módulos experimentales.
- Asignación de roles administrativos restringida en el servidor.

## 7. Arquitectura propuesta

```text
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

Los modelos y servicios compartidos permanecen donde están. Evitar crear un segundo modelo o servicio con las mismas reglas solo por pertenecer a V2.

### Casos de uso y contrato de cálculo

- Un controlador adapta la petición y la respuesta. Otro controlador, un comando o un job no debe reutilizar su lógica fabricando peticiones ni leyendo respuestas HTTP internas.
- Extraer casos de uso compartidos para consulta, cálculo, guardado y exportación, con entradas validadas y resultados explícitos.
- Antes de sustituir V4, V5 o V6, identificar qué reglas difieren y cuáles son comunes. Una nueva versión visual no implica una nueva fórmula.
- Inventariar procedimientos almacenados, vistas, triggers y eventos MySQL, además de tablas. Comprobar qué definición se ejecuta realmente y versionar su instalación y actualización.
- Definir casos conocidos del cálculo con fuentes, parámetros, fechas, moneda, precisión y resultado esperado. Compararlos al extraer lógica de PHP, SQL o JavaScript.
- El servidor produce o verifica el cálculo definitivo. La simulación en el navegador no constituye por sí sola el resultado autorizado para guardar, aprobar o pagar.
- Las reglas compartidas no deben depender del `localStorage` de un operador. Separar preferencias visuales de configuración de negocio, cuya vigencia y auditoría pertenecen al servidor.

Registrar el grupo `/v2` con autenticación, cambio obligatorio de contraseña, `role:superadmin`, middleware de Inertia y control del catálogo. Añadir el control de publicación por módulo y los `can:` correspondientes en todas sus rutas. Comprobar la misma restricción en endpoints auxiliares, exportaciones y navegación.

La entrada de Vite y la vista raíz serán propias de V2. Resolver las páginas con `import.meta.glob`, siguiendo las versiones instaladas y mostrando un error claro si falta una página.

Las URLs externas del proyecto se obtendrán mediante Laravel Boost cuando se compartan con el responsable. Para enlaces internos se usarán rutas con nombre.

### Contrato visual común

**Plantilla elegida por el responsable el 2026-12-01:** Velzon, variante SaaS, edición Laravel + Vue/Inertia.

- Fuente local: `D:\Template-Velzon\Laravel_Vue\Laravel+Vue\saas`.
- Entrada de referencia: `resources/js/app.js` del template.
- Estilos de referencia: `resources/scss/config/saas/app.scss`, sus variables, componentes, fuentes e iconos.
- Layouts y componentes de referencia: `resources/js/Layouts/` y `resources/js/Components/` del template.
- El encabezado SCSS identifica Velzon 4.1.0. La configuración revisada inicia con layout horizontal, barra superior oscura y modo claro; validar la navegación definitiva en una pantalla de referencia antes de extenderla a todos los módulos.

Conservar la identidad de la variante SaaS: colores, tipografías, espaciados, botones, formularios, tarjetas, tablas, modales y estados visuales. Adaptar los componentes al catálogo, autorizaciones y datos del CRM.

El responsable autorizó instalar el conjunto de librerías del template para una prueba reversible, conservando Laravel, Vue e Inertia actuales. Verificar compatibilidad y avisos de seguridad; sustituir integraciones obsoletas como Inertia antiguo, máscaras de Vue 2 y calendario Bootstrap 4. No copiar íntegramente `package.json`, `composer.json`, autenticación, migraciones o rutas de demostración.

Integrar los estilos en la entrada y raíz propias de V2. Comprobar la convivencia con el CSS existente y los estilos base de Tailwind para evitar cambios involuntarios en Blade o BI. Cargar las bibliotecas de cada componente cuando se necesiten y mantener las personalizaciones del CRM identificables respecto de los archivos originales del template.

**Primera entrega visual:** validar el primer módulo real que se solicite: navegación, encabezado, tarjetas, tabla con filtros, formulario validado, botones, modal y avisos según su alcance. Revisar escritorio, móvil, teclado, carga y errores. No conservar un dashboard de demostración separado; utilizar el módulo validado como referencia para los siguientes.

Antes de terminar el piloto, disponer de componentes o convenciones para:

- Layout, navegación y encabezados con nombres comprensibles.
- Tablas con búsqueda, filtros en la URL, paginación y estados vacíos.
- Formularios con errores junto al campo, conservación de valores y prevención de envíos duplicados.
- Acciones visibles según permisos y comprobadas también en servidor.
- Fechas, zona horaria, moneda y redondeo acordados con el negocio.
- Confirmación de operaciones importantes y resumen de cambios cuando corresponda.
- Uso por teclado, foco visible y presentación móvil.
- Carga inicial distinta del refresco automático: conservar contenido válido y evitar consultas simultáneas innecesarias.
- Trabajos largos con estado pendiente, procesando, completado o fallido, y posibilidad de recuperar el resultado.

Cada pantalla de datos debe distinguir **cargando, sin actividad confirmada, fuente no disponible, datos parciales, desactualizado y resultado definitivo**, según corresponda. Mostrar fuente, alcance, fecha de corte y fecha de cálculo; un fallo de importación no se presenta como ventas en cero.

Para guardados por lotes, indicar cantidades confirmadas y pendientes. Si el proceso es parcial, comunicarlo y permitir continuar de forma controlada; no mostrar un simple error que oculte cambios ya confirmados.

Cargar librerías y exportadores solo donde se utilizan, con versiones controladas. Mantener una sola fuente editable por recurso; evitar copias manuales entre `resources` y `public`. Al migrar una pantalla, retirar restos de demostración del tema y barridos globales del DOM que deducen permisos por el texto de botones.

## 8. Convivencia de datos: una fuente y un escritor por operación

Cada ficha debe declarar la tabla principal y quién puede escribir durante cada etapa.

| Situación | Regla |
|---|---|
| Misma tabla y mismas reglas | Reutilizar servicios; no introducir la misma operación en ambas pantallas |
| Piloto de consulta | V2 lee y compara; la versión anterior conserva la escritura |
| Piloto con escritura | Definir el alcance de V2 y bloquear la escritura antigua para ese mismo alcance |
| Tabla nueva | Definir el instante de cambio de fuente y la correspondencia de identificadores |
| Operación con efectos externos | Garantizar que pagos, correos, archivos o integraciones no se ejecuten dos veces |

El bloqueo del escritor antiguo debe existir en el servidor y alcanzar pantallas, endpoints, importadores, comandos, jobs e integraciones. Si un consumidor no puede respetarlo, el piloto será de consulta hasta resolver esa dependencia.

No reimportar sobre modificaciones realizadas en V2 sin una política de conflictos. No usar doble escritura como solución predeterminada.

### Importadores cuando se crea una tabla nueva

- Correspondencia única por `legacy_id` y, cuando aplique, origen o tabla fuente.
- Ejecución repetible sin duplicar registros ni efectos secundarios.
- Procesamiento por lotes, puntos de reanudación y registro de errores.
- Modalidad de simulación o validación antes de aplicar cambios.
- Límites transaccionales definidos; una interrupción no debe dejar operaciones de negocio a medias.
- Criterio para modificaciones posteriores a la primera copia y para conflictos entre versiones.
- Política explícita de borrados: no interpretar una exportación incompleta como eliminación masiva.
- Conciliación de cantidades, importes y relaciones, con resultados registrados.
- Duración y volumen medidos para estimar la ventana real de cambio.

### Importaciones recurrentes e integraciones existentes

Aplicar estas condiciones también a cargas diarias sobre tablas existentes, no solo a importadores de migración:

1. Identificar cada ejecución por fuente, alcance y período; conservar la relación entre intento, lote de datos y publicación.
2. Descargar, interpretar y validar antes de sustituir datos vigentes. Distinguir una respuesta vacía confirmada por el proveedor de un error, un token vencido, un campo ausente o una respuesta incompleta.
3. Preparar el lote sin exponer resultados parciales. Elegir publicación por lote activo, tabla de preparación o sustitución transaccional acotada según el volumen y los lectores existentes.
4. No mantener una transacción de datos abierta durante una llamada externa o un procesamiento largo. Serializar la publicación por fuente y alcance para impedir que dos ejecuciones se pisen.
5. Verificar cantidades, importes, duplicados y relaciones antes de publicar. Definir qué conflictos rechazan el lote y cuáles permiten publicarlo como parcial con una advertencia explícita.
6. Conservar el último lote válido cuando falle la nueva carga. Un día realmente sin actividad puede publicarse como vacío tras su validación; no asumir que todo cero es un fallo.
7. Registrar resultado completo, parcial o rechazado y los registros pendientes. Reintentar sin duplicar datos ni repetir efectos externos.

**Aceptación:** una prueba debe interrumpir un lote posterior al primero y demostrar que los lectores siguen viendo el conjunto válido anterior; otra debe verificar la publicación de un vacío legítimo y el rechazo de una respuesta incompleta. La publicación parcial solo se admite si está expresamente definida para ese proceso.

### Dependencias, frescura e invalidación de resultados

- Registrar qué importaciones, horarios, clasificaciones y reglas alimentan cada resumen o cálculo, y la versión o lote utilizado.
- Al corregir, borrar o publicar datos, identificar las fechas y alcances afectados y marcar sus resultados derivados como pendientes de actualización.
- Recalcular también correcciones históricas fuera de la ventana reciente. No depender únicamente de forzar los últimos siete días durante la noche.
- Permitir seguir consultando el último resultado válido cuando sea apropiado, pero mostrar su estado y fecha de origen; no marcarlo como actualizado mientras usa una versión anterior.
- Definir claves de caché, vigencia e invalidación según todas las entradas relevantes. Documentar si la invalidación es inmediata, diferida o manual y su impacto operativo.

La invalidación automática aplica a resultados de consulta y cálculos que admiten actualización. Un cierre aprobado conserva sus fuentes y resultados: una corrección posterior se informa como diferencia y, si corresponde, origina una revisión nueva; no reescribe el cierre automáticamente.

**Aceptación:** corregir una venta de un período anterior a la ventana nocturna, comprobar que su resumen deja de figurar como vigente y verificar el nuevo total tras recalcular. Repetir para cambios de horarios y reglas cuando sean entradas del cálculo.

### Identidad de datos y vigencia histórica

- Definir la identidad interna de empleados, agencias, terminales y empresas, y la correspondencia con cada sistema externo.
- Conservar los códigos originales. No eliminar ceros iniciales, puntuación o alias de manera global sin definir qué significan en cada dominio.
- Cuando un código solo es único dentro de un sistema, usar la identidad compuesta correspondiente, por ejemplo sistema y terminal.
- Mantener un diagnóstico de registros sin correspondencia, duplicados y homologaciones pendientes; no omitirlos silenciosamente de totales o pagos.
- Decidir si la responsabilidad de una agencia se evalúa con la asignación actual o la vigente en la fecha consultada. Si se requiere historia, guardar vigencias y probar traslados entre responsables.
- Identificar reglas y configuraciones con vigencia: un cambio actual no debe alterar silenciosamente un resultado cerrado anterior.

### Períodos, ajustes y revisiones de cálculo

Antes de cambiar el guardado de incentivos, acordar si representa un borrador editable, una revisión o un cierre definitivo, y qué estados y responsables necesita realmente el negocio.

- Vincular el resultado a una ejecución identificada: fuentes, parámetros, fórmula, configuración, fechas, usuario y versión del código u objeto SQL aplicable.
- Recalcular en servidor o comprobar contra esa ejecución antes de aceptar importes definitivos. Detectar entradas desactualizadas entre consulta y guardado.
- Distinguir ajustes manuales autorizados de valores calculados; registrar motivo, autor y valor anterior/nuevo.
- Conservar las revisiones aprobadas. Un recálculo no reemplaza sus detalles: produce una revisión nueva con comparación y decisión explícita sobre cuál queda vigente.
- Vincular exportaciones y pagos a la revisión utilizada. Descargar o reintentar un archivo no debe registrar un pago ni repetir una operación externa por accidente.

**Aceptación:** modificar un importe calculado en la petición y verificar que se rechaza o se trata mediante el flujo de ajuste autorizado; corregir una fuente después de aprobar y comprobar que la revisión anterior sigue siendo reproducible e identificable.

## 9. Esquema y estrategia de pruebas

### Establecer una línea base

Registrar commit, fecha, versiones, configuración de pruebas, comando, resultado y fallos conocidos. Las pruebas del módulo modificado deben pasar; cualquier fallo adicional requiere explicación y resolución antes de activarlo.

`composer test` limpia la configuración antes de ejecutar las pruebas. Confirmar el aislamiento de la base antes de cualquier prueba que cree o elimine tablas.

### Tablas históricas sin migraciones

Comparar el esquema real con el esquema esperado: columnas, tipos, valores predeterminados, índices, restricciones y relaciones.

`Schema::hasTable()` puede evitar recrear una tabla, pero no demuestra compatibilidad. No marcar una base como preparada si simplemente se omitió una tabla incompatible. Revisar expresamente que el `down()` de una migración base no elimine una tabla preexistente que no creó.

Elegir una estrategia de esquema inicial reproducible después del inventario. Probar la instalación en una base vacía aislada y la actualización sobre una copia existente, sin comandos destructivos sobre bases compartidas.

### Niveles de verificación

1. **Pruebas rápidas:** reglas, validaciones, servicios y endpoints con SQLite cuando su comportamiento sea equivalente.
2. **Integración MySQL:** obligatoria para importadores y consultas dependientes de JSON, agrupaciones, índices, bloqueos o SQL específico.
3. **Regresión:** confirmar que extraer o reutilizar servicios no altera las pantallas antiguas que siguen activas.
4. **Comparación funcional:** datos representativos en la copia, incluyendo cierres, cambios de mes y casos excepcionales.
5. **Interfaz:** escritorio, móvil, errores, formularios, navegación y refrescos con respuestas lentas.

Las comprobaciones de cadenas o fragmentos extraídos de archivos no sustituyen las pruebas de comportamiento. Conectar las pruebas JavaScript al comando habitual y a la integración continua. La incorporación de un runner nuevo requiere acordar la dependencia.

Seleccionar inicialmente entre cinco y diez recorridos críticos de navegador: acceso y permisos, búsqueda y filtros, formulario inválido, guardado correcto, carga fallida, recuperación de un proceso y operación relevante del módulo. Probar que un refresco lento conserva el contenido y no cancela repetidamente la petición en curso.

Añadir pruebas de publicación de lotes, reintentos, concurrencia, invalidación de precálculos, códigos con ceros iniciales y cambios de vigencia. Los procedimientos MySQL activos necesitan casos verificables en MySQL aislado; una sustitución ficticia en SQLite no certifica su fórmula.

Para importes financieros, acordar moneda, precisión y redondeo antes de comparar. No admitir diferencias mediante una tolerancia arbitraria; cualquier diferencia permitida debe quedar explicada y aprobada en las reglas del módulo.

### Rendimiento

Medir tiempos de respuesta, volumen leído, consumo de memoria y duración de trabajos con datos representativos. Registrar cargas con caché fría y caliente.

Las consultas largas y los reportes pesados requieren un diseño explícito: índices, resúmenes, caché con invalidación definida o trabajos en cola. No resolverlos únicamente aumentando timeouts o refrescando más frecuentemente.

## 10. Proceso y criterios de aceptación por módulo

| Etapa | Trabajo | Condición para avanzar |
|---|---|---|
| Inventario | Pantallas, rutas, tablas, objetos SQL, reglas, consumidores y escritores | Dependencias conocidas y alcance delimitado |
| Diseño | Datos compartidos o nuevos, permisos, publicación y reversión | Reglas de negocio y decisiones de datos acordadas |
| Desarrollo | Servicios, endpoints, Vue y pruebas | Flujos acordados completos y pruebas afectadas correctas |
| Listo para piloto | Conciliación, rendimiento, recuperación y reversión | Evidencias revisadas, riesgos del alcance resueltos o aislados y usuarios definidos |
| Piloto | Observación durante el ciclo de negocio relevante | Sin diferencias inexplicadas y con incidencias resueltas |
| Activo | Cambio de accesos y escritor principal | Cambio verificado y seguimiento asignado |
| Retiro | Quitar consumidores y entradas antiguas | Sin consumidores pendientes y con redirecciones probadas |

La duración del piloto depende del ciclo de negocio: no basta usar una pantalla varios días si falta comprobar un cierre, una nómina o un cambio de mes relevante.

Retirar una pantalla no autoriza borrar sus tablas. El archivo y la eliminación de datos se deciden aparte.

## 11. Despliegue, operación recurrente y reversión

### Secuencia de release

Antes del primer módulo, documentar dónde se ejecuta cada paso en Dokploy y quién lo verifica:

1. Pruebas y compilación del artefacto correspondiente al commit.
2. Comprobación de copia de seguridad y compatibilidad del código anterior con el esquema nuevo.
3. Aplicación controlada de migraciones aditivas y actualizaciones específicas de permisos.
4. Publicación del código y recursos con el módulo todavía desactivado o interno.
5. Actualización de configuración, rutas y caché según el procedimiento real del entorno.
6. Reinicio o sustitución de workers y comprobación de jobs pendientes compatibles.
7. Prueba breve de autenticación, permisos, consulta y operación principal.
8. Apertura al piloto interno de superadmin o activación restringida, de acuerdo con su criterio de aceptación. Una apertura a otros roles requiere una decisión explícita adicional.

El orden exacto entre migraciones y publicación dependerá de cómo Dokploy ejecute el release; debe quedar ensayado y registrado. No asumir que el entrypoint ejecuta migraciones o seeders. La compilación ya forma parte del Dockerfile revisado y no debe repetirse manualmente sin necesidad.

### Cambio de escritor cuando hay tabla nueva

1. Pausar las escrituras del alcance afectado y terminar o detener sus trabajos en curso.
2. Ejecutar la importación final o aplicar los cambios pendientes desde el punto de corte definido.
3. Conciliar datos y confirmar la nueva fuente principal.
4. Mantener bloqueados los escritores antiguos de ese alcance.
5. Activar V2 y comprobar nuevas operaciones.

Estimar la ventana después del ensayo. No prometer un cierre de pocos minutos sin medición.

### Ficha de reversión obligatoria

- Síntomas que la activan y responsable de la decisión.
- Cómo pausar escrituras y mantener la consulta cuando sea posible.
- Commit o artefacto anterior conocido y compatible.
- Qué migraciones aditivas permanecerán al revertir el código.
- Tratamiento de datos creados o modificados por V2: compatibilidad directa, importación inversa verificada o corrección controlada.
- Tratamiento de jobs, efectos externos e importaciones pendientes.
- Conciliación y prueba de operación después de revertir.

Restaurar toda la base no es la reversión predeterminada: puede perder operaciones recientes de otros módulos. El procedimiento debe ensayarse en la copia antes de activar escrituras V2 sobre tablas nuevas.

### Programación, colas y recuperación

- Definir un contrato común de ejecución, aunque inicialmente convivan Laravel Queue y mecanismos antiguos: identificador, estado, alcance, intento, avance, resultado y error.
- Ejecutar tareas vencidas pendientes, con una política explícita de recuperación tras caídas; no depender de que el scheduler coincida con un minuto exacto.
- Separar último intento, último éxito y próxima ejecución. Un intento fallido no se considera finalizado satisfactoriamente ni bloquea por sí solo la recuperación del día.
- Reservar el trabajo de forma atómica antes de ejecutarlo. Aplicar exclusión por operación y alcance para evitar que dos workers procesen el mismo trabajo.
- Verificar conexión y cola efectivas, timeout del job, timeout del worker, duración observada y tiempo de reserva (`retry_after`). La reserva debe cubrir la ejecución y su margen de terminación para impedir una reentrega mientras el primer worker sigue trabajando.
- Los valores predeterminados observados en el repositorio no prueban la configuración de producción. Confirmarla por proceso antes de ajustar tiempos o infraestructura.
- Definir idempotencia, puntos de reanudación, reintentos de pasos fallidos y tratamiento de procesos abandonados en estado `running`.
- Recuperar un fallo sin duplicar pagos, mensajes, archivos, filas ni otras operaciones con efectos externos. El resultado parcial debe quedar visible aunque el job haya terminado técnicamente.

**Aceptación:** simular ausencia del scheduler durante la hora prevista, dos workers concurrentes y la caída de un worker. Verificar recuperación posterior, un único resultado publicado y ausencia de efectos duplicados.

### Panel de operación y calidad de datos

Presentar por proceso y fuente: fecha de datos esperada y disponible, última publicación válida, ejecución en curso, avance, duración, cantidades aceptadas/rechazadas y mensaje de error comprensible.

Ofrecer acciones autorizadas de consultar detalle, descargar conflictos y reintentar pasos recuperables. No convertir un botón de reintento en una ejecución masiva sin alcance o confirmación de su impacto.

Definir responsable y umbral para alertas de fuente atrasada, fallos repetidos, procesos abandonados o discrepancias de conciliación. Relacionar registros técnicos con un identificador de ejecución, evitando datos personales y secretos innecesarios en logs.

## 12. Fases y alcance inicial

### Fase 0. Preparación mínima común

- [ ] Copia aislada y restauración comprobada.
- [ ] Configuración efectiva de producción y procedimiento Dokploy registrados, sin secretos.
- [ ] Línea base de pruebas y fallos conocidos.
- [ ] Clasificar los hallazgos de seguridad y consistencia, asignar responsable y delimitar correcciones inmediatas en el sistema existente.
- [ ] Inventariar procesos automáticos, sus escritores y la configuración efectiva de colas, reservas y reintentos.
- [ ] Control de publicación y estrategia de permisos definidos.
- [ ] Selección del piloto con inventario de sus dependencias.
- [ ] Comprobaciones automáticas iniciales de pruebas, Pint y compilación, antes de abrir el piloto.
- [ ] Incorporar referencias a este plan en `AGENTS.md` y `CLAUDE.md`, fuera del bloque administrado por Boost, como tarea de preparación autorizada.

El inventario profundo de todo el CRM no bloquea este inicio: se completa por módulo antes de migrarlo.

Las correcciones de mayor riesgo para datos o accesos se ejecutan en tareas pequeñas y verificables, en paralelo a la preparación de V2 cuando sean independientes. La implementación y el despliegue requieren el alcance autorizado; añadir una tarea al plan no significa que esté aprobada ni realizada.

### Fase 1. Base de V2

- [x] Grupo de rutas, middleware, raíz de Inertia y entrada de Vite.

Base técnica implementada el 2026-12-01: raíz y entrada independientes, estilos SaaS, sidebar vertical y componentes reutilizables. Por decisión del responsable se retiraron el enlace «Nuevo espacio V2», el inicio y la guía visual de demostración; `/v2` redirige a `/dashboard`. Los futuros módulos se enlazarán desde el menú habitual, con permisos y publicación propios.

La ampliación instala las librerías con versiones fijadas en el lock y un registro de carga dinámica (`resources/js/v2/libraries.js`). Los componentes Bootstrap y widgets comunes se registran como componentes asíncronos. Cada pantalla futura debe comprobar opciones, accesibilidad y configuración de servicios externos antes de publicar su uso. CKEditor requiere configurar una licencia compatible antes de habilitarlo en una pantalla. Instalar una librería no equivale a migrar los módulos actuales.

Referencia para reversión: commit anterior `5c65b52`. Esta entrega no cambia tablas ni datos. Para retirar la prueba, revertir únicamente su commit y desplegar nuevamente. La duración total de Dokploy debe medirse en el servidor, incluyendo instalación y creación de imagen.

Verificación local de la prueba ampliada (Windows, Node 25.1.0; Docker usa Node 20):

- `npm ci --no-audit --no-fund`: 59,55 s; lock reproducible.
- `npm run build`: 53,28 s totales / 50,91 s de Vite, frente a 11,81 s totales / 9,98 s de Vite antes de ampliar librerías.
- 50 cargadores de librerías y 22 componentes Bootstrap resueltos; validadores, máscaras y adaptador ECharts comprobados mediante Node.
- 20 pruebas PHPUnit, 128 aserciones, en base V2, permisos individuales y sidebar. Tras ajustar la raíz V2, sus 7 pruebas / 48 aserciones volvieron a pasar. Pint correcto.
- Entrada JS legacy: 51.516 bytes, idéntica a la referencia. Carga estática JS/CSS de BI generada por Vite: 348.824 bytes / 108.848 gzip, frente a 332.539 / 102.356; aumento de 6.492 bytes gzip por código compartido de Vue.
- Recursos compilados: unos 12 MB en disco. Los chunks grandes de editor y gráficos son dinámicos; no forman parte de la carga inicial legacy o BI. Se conservan los avisos de tamaño de Vite y de `eval` de Lottie; su uso visual se validará al implementar una pantalla que los necesite.
- Auditoría npm: cinco avisos ya existentes (`concurrently`, `shell-quote`, `follow-redirects`, `source-map-js`, `vite`), sin avisos nuevos del kit. La corrección de esas dependencias previas queda pendiente como tarea separada.
- Sin medición de fluidez del navegador ni tiempo real de Dokploy todavía. Instalar todas las herramientas no modifica automáticamente las pantallas existentes.
- [ ] Control de publicación en servidor.
- [x] Grupo V2 restringido a `superadmin`, incluso con permisos directos en otros roles. Sin enlace de demostración en el menú legacy. No se crearon asignaciones nuevas.
- [ ] Layout y componentes mínimos del contrato visual.
- [ ] Pruebas de publicación, permisos y alcance de datos.

### Fase 2. Piloto

El piloto será interno y exclusivo de `superadmin`. La participación de usuarios de otros roles queda pendiente de autorización futura; no es un paso automático del plan.

Elegir un módulo con pocas escrituras, pocas dependencias, reglas claras y resultados fáciles de comprobar. Evaluar también su uso real y reversibilidad.

No elegir únicamente por el número de pantallas. Juegos afecta clasificación de ventas y zonas participa en asignaciones: requieren inventario antes de considerarlos catálogos de bajo impacto. Si es necesario, empezar con una consulta de solo lectura.

### Fase 3. Catálogos y módulos operativos

Ordenar por dependencias y beneficio. Migrar agencias o empleados solo después de identificar procesos, reportes e integraciones que los usan.

### Fase 4. Reportes y procesos largos

Aplicar patrones comunes de filtros, exportaciones, resúmenes, caché y trabajos en cola. Incorporar trazabilidad de fuentes, invalidación de resultados y panel de procesos. Comparar resultados y rendimiento con el sistema anterior.

### Fase 5. Módulos críticos y retiro gradual

Migrar incentivos y contabilidad cuando el proceso de pruebas, conciliación y reversión ya esté ensayado. Antes de habilitar nuevos cierres, acordar cálculo definitivo, ajustes y revisiones, y probar la equivalencia de los objetos SQL y servicios utilizados. Retirar versiones antiguas por módulo, con evidencia de que no quedan consumidores.

## 13. Decisiones pendientes y prioridades

### Trabajos derivados de la auditoría

Alta significa atender primero según el alcance afectado, no desplegar cambios masivos ni detener automáticamente todos los módulos. Cada trabajo debe tener ficha, responsable y pruebas antes de pasar a ejecución.

| Prioridad | Trabajo | Criterio mínimo de aceptación |
|---|---|---|
| Alta | Acciones destructivas, accesos privilegiados, autenticación, TLS y HTML sin escape | Acceso indebido rechazado; GET sin efectos; integración con certificado validado; datos renderizados como texto |
| Alta | Publicación de importaciones sin exponer cargas incompletas | Fallo intermedio conserva el último conjunto válido; vacío legítimo y error de proveedor se distinguen |
| Alta | Cálculo definitivo y revisiones de incentivos | Reglas de ajustes acordadas; servidor verifica resultado; revisión aprobada conservada |
| Alta | Procesos automáticos recuperables y reservas de trabajos | Ejecución vencida recuperada; dos workers no duplican la misma operación |
| Alta en reportes afectados | Invalidación de precálculos y cachés | Corrección histórica identifica dependientes y actualiza el resultado con trazabilidad |
| Media, antes de migrar consumidores | Identidad y homologación de datos | Casos de duplicados, códigos externos y ceros iniciales resueltos con reglas explícitas |
| Media, obligatoria para históricos afectados | Vigencia de asignaciones y configuración | Definido si la consulta usa responsabilidad actual o histórica, con pruebas del caso |
| Media | Panel de operación, catálogo de indicadores y pruebas reales de uso | Usuario distingue falta de actividad de fuente fallida; resultados explicables y recorridos críticos correctos |

### Diccionario de indicadores y versiones operativas

Para ventas, premios, utilidad, cumplimiento, incentivo y demás indicadores compartidos, registrar: nombre visible, fórmula, categorías incluidas/excluidas, fuente, alcance, fecha de corte, zona horaria, redondeo, responsable y estado de actualización.

Si dos reportes muestran cifras diferentes, determinar si representan reglas distintas o un defecto. Documentar las diferencias intencionales antes de unificar cálculos. Identificar qué reporte es operativo, cuál es de comparación y cuál es histórico; los nombres V4/V5/V6 por sí solos no explican esa función al usuario.

### Herramientas y decisiones de implementación

| Decisión | Prioridad / momento |
|---|---|
| Implementación y persistencia del control de publicación | Antes de abrir cualquier piloto |
| Apertura de V2 a usuarios distintos de `superadmin` | No autorizada actualmente; requiere nueva decisión explícita |
| Roles asignables, claves protegidas y acceso efectivo por usuario | Antes de delegar administración de accesos V2 |
| Fuente de verdad y escritor por módulo | Antes de habilitar escrituras |
| Estados del período, ajustes manuales, revisión y aprobación | Antes de modificar el guardado de cálculos o pagos |
| Identidad externa/interna y vigencias de asignación | Antes de consolidar reportes o migrar catálogos compartidos |
| Versión de fuentes, objetos SQL y reglas de cálculo | Antes de certificar equivalencia o reproducibilidad |
| MySQL aislado y ejecución de pruebas de integración | Antes de validar importadores o consultas específicas |
| Integración continua y configuración de despliegue | Preparación y base de V2 |
| Dependencias de Velzon SaaS | Conjunto autorizado para prueba reversible; carga dinámica y versiones verificadas. TypeScript no incorporado |
| Análisis estático adicional | Incorporación gradual, con nivel inicial y línea base definidos |
| Redis u otros cambios de infraestructura | Solo tras verificar la configuración real y medir necesidad |
| Actualización de Laravel | Tarea independiente |

No implementar una mejora opcional sin definir su alcance. Las decisiones pendientes de herramientas no deben detener el inventario y la definición de reglas de negocio.

## 14. Seguimiento y ficha por módulo

Estados de trabajo: **Pendiente · Inventario · Diseño · Desarrollo · Listo para piloto · Piloto · Activo · Retirado**. El estado de trabajo es distinto del estado de publicación de la sección 5.

| Módulo / fase | Estado de trabajo | Publicación | Responsable | Dependencia o bloqueo | Siguiente acción | Evidencia |
|---|---|---|---|---|---|---|
| Preparación mínima | Pendiente | No aplica | Por asignar | Copia, entorno y pruebas base | Confirmar aislamiento y release real | Pendiente |
| Correcciones prioritarias del sistema existente | Pendiente | Sistema actual | Por asignar | Clasificar impacto y alcance de cada hallazgo | Abrir fichas pequeñas de seguridad y consistencia | Referencias de la sección 3; implementación pendiente |
| Confiabilidad de importaciones y procesos | Pendiente | Sistema actual | Por asignar | Inventario de consumidores y workers | Definir publicación de lotes y recuperación | Secciones 8 y 11; pendiente de ensayo |
| Contrato de cálculo y revisiones | Pendiente | Sistema actual | Por asignar | Definir borrador/cierre y ajustes permitidos | Documentar una ejecución de incentivos y sus fuentes | Regla de negocio pendiente |
| Base de V2 | Desarrollo | Base técnica restringida; sin pantallas de demostración | Responsable del CRM | Medir despliegue real y validar el próximo módulo | Reutilizar componentes en el siguiente requerimiento | `tests/Feature/V2/V2FoundationTest.php`; compilación de Vite correcta |
| Módulo piloto | Pendiente | Desactivado al implementarse | Por asignar | Selección e inventario | Comparar candidatos y elegir | Pendiente |
| BI existente | Ya operativo en Vue | Fuera de este control propuesto | Responsable del CRM | Decidir si se incorpora a V2 | Mantenerlo y registrar aprendizajes | Historial del repositorio |

Para cada módulo, completar una ficha con:

1. Objetivo, alcance y exclusiones.
2. Responsable, cuentas superadmin del piloto interno y alcance de datos; cualquier ampliación de roles requiere decisión registrada.
3. Pantallas, endpoints, consumidores, tablas, objetos SQL y escritores.
4. Reglas de negocio y diferencias intencionales frente a la versión anterior.
5. Permisos, publicación y fuente principal por etapa.
6. Cambios de esquema, identidad e importación, si corresponden, con publicación y reanudación definidas.
7. Criterios de aceptación, conciliación y rendimiento.
8. Pruebas ejecutadas y resultados, con commit y entorno.
9. Secuencia de activación y reversión ensayada.
10. Versiones de fuentes, invalidación de resultados y responsable operativo.
11. Ajustes, revisiones y trazabilidad de exportaciones o pagos cuando correspondan.
12. Bloqueos, decisiones pendientes y siguiente acción.

No marcar como completada una tarea sin evidencia. No registrar contraseñas, tokens, copias de datos personales ni secretos de despliegue.

## 15. Bitácora de decisiones

| Fecha | Decisión |
|---|---|
| 2026-11-30 | Mantener V2 dentro del proyecto actual y migrar por módulos |
| 2026-11-30 | Crear revisión documental V3; conservar el prefijo de aplicación `/v2` |
| 2026-11-30 | Incorporar al plan control de publicación independiente, escritor único, reversión de datos y criterios de aceptación; su implementación queda pendiente |
| 2026-11-30 | Incorporar los hallazgos de la auditoría transversal: seguridad, publicación de importaciones, recuperación de procesos, contratos de cálculo, revisiones, identidad, frescura de datos y pruebas de comportamiento; sin ejecutar cambios de aplicación |
| 2026-12-01 | Seleccionar Velzon SaaS Laravel + Vue/Inertia, ubicado en `D:\Template-Velzon\Laravel_Vue\Laravel+Vue\saas`, como fuente visual de V2; integración y validación visual pendientes |
| 2026-12-01 | Restringir la visibilidad y el acceso a V2 exclusivamente a `superadmin` durante la migración; piloto interno y apertura a otros roles solo mediante nueva decisión explícita |
| 2026-12-01 | Implementar la base local con Velzon SaaS y sidebar vertical; Bootstrap 5.3.7 y Sass 1.77.6 autorizados por el responsable. Entrada independiente y pruebas de acceso |
| 2026-12-01 | Autorizar la prueba del conjunto de librerías de Velzon y retirar el espacio de demostración. Conservar estilos, entrada y componentes reutilizables para requerimientos por módulo desde el menú habitual. Mantener restringida la base técnica a superadmin |

## 16. Instrucciones de trabajo al agente

**Inventario y diseño:**

> Lee PLAN_MIGRACION_V3.md. Revisa el módulo X, sus reglas, tablas, objetos SQL, consumidores y escritores. Completa su ficha y señala decisiones pendientes, incluyendo ajustes manuales, vigencias e invalidación de resultados. No cambies código todavía.

**Corrección prioritaria existente:**

> Lee PLAN_MIGRACION_V3.md. Analiza el hallazgo X dentro del alcance acordado. Implementa su corrección con pruebas de error y recuperación, conservando los resultados del negocio que no se haya autorizado cambiar. No esperes a migrar toda la pantalla para corregir un riesgo independiente.

**Implementación con alcance acordado:**

> Lee PLAN_MIGRACION_V3.md y la ficha del módulo X. Implementa el alcance acordado con publicación controlada, autorización y pruebas. Consulta solo las decisiones que no estén cubiertas por la autorización existente.

**Verificación de release:**

> Revisa el commit de X contra su ficha: pruebas, recursos compilados, migraciones, permisos, compatibilidad y reversión. Indica si cumple los criterios para la etapa solicitada y qué falta.

**Cierre de sesión:**

> Actualiza el estado y la bitácora de PLAN_MIGRACION_V3.md con resultados verificables, decisiones pendientes y siguiente acción.

**Siguiente paso del proyecto:** confirmar copia aislada, procedimiento efectivo de Dokploy y línea base de pruebas; clasificar y asignar las correcciones prioritarias del sistema actual, y seleccionar un piloto independiente de bajo impacto. Para incentivos, acordar primero el significado de guardar un período y de sus ajustes manuales.
