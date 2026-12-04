<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Seguimiento de encargado</title>
    <style>
        @page { margin: 30px 32px 38px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #283449; }
        h1 { font-size: 22px; margin: 0 0 6px; color: #344776; }
        h2 { font-size: 14px; margin: 22px 0 9px; color: #344776; }
        h3 { font-size: 11px; margin: 0 0 6px; }
        p { line-height: 1.5; margin: 5px 0; }
        .muted { color: #617085; }
        .note { background: #edf5fa; padding: 10px; margin: 12px 0; }
        table { border-collapse: collapse; width: 100%; margin-bottom: 10px; table-layout: fixed; }
        thead { display: table-header-group; }
        th { text-align: left; background: #344776; color: white; padding: 7px 6px; }
        td { padding: 6px; border-bottom: 1px solid #dce2eb; vertical-align: top; word-wrap: break-word; }
        tr { page-break-inside: avoid; }
        .stats td { background: #f2f5fa; padding: 12px; border: 4px solid white; }
        .value { font-size: 17px; font-weight: bold; color: #008eac; }
        .right { text-align: right; }
        .danger { color: #c03e44; }
        .warning { color: #b45309; }
        .page { page-break-before: always; }
        .case-head { background: #f2f5fa; padding: 9px; }
        .case { page-break-inside: avoid; }
        .footer { position: fixed; bottom: -24px; left: 0; right: 0; font-size: 8px; color: #617085; }
    </style>
</head>
<body>
@php($dinero = fn ($valor) => $valor === null ? 'Sin captura' : 'DOP '.number_format($valor, 2))
<div class="footer">BI · Seguimiento por encargado · {{ $nombre }} · Generado {{ $generado->format('d/m/Y H:i') }}</div>
<h1>Reporte semanal del encargado</h1>
<h3>{{ $nombre }}</h3>
<p><strong>{{ $tituloContenido }}</strong></p>
<p>{{ $inicio->format('d/m/Y') }} al {{ $fin->format('d/m/Y') }} · Generado por {{ $usuario }} · {{ $generado->format('d/m/Y H:i') }}</p>
@if($contenido === 'completo')
<table class="stats"><tr>
    <td>Ventas capturadas acumuladas<br><span class="value">{{ $dinero($ventasCapturadas) }}</span></td>
    <td>Agencias con captura histórica<br><span class="value">{{ count($agencias) }}</span></td>
    <td>Incidencias reportadas / resueltas<br><span class="value">{{ $resumen['nuevas'] }} / {{ $resumen['resueltas'] }}</span></td>
    <td>Pendientes al final del período<br><span class="value">{{ $resumen['abiertas'] }}</span></td>
</tr></table>
<div class="note">
    Ventas tradicionales y no tradicionales, según la última captura disponible de cada día. Hoy es parcial y los días cerrados sin captura de las 22:00 son incompletos. Las fechas sin información no se consideran ventas cero.
    El acumulado refleja únicamente las capturas disponibles; puede no representar una semana completa.
    Las asignaciones son históricas. Las incidencias explican situaciones operativas y no alteran ventas, metas ni cumplimiento.
</div>
<h2>Evolución diaria</h2>
<p class="muted">Variación de ventas frente a la semana anterior: {{ $resumen['variacionVentas'] === null ? 'Sin comparación suficiente' : $resumen['variacionVentas'].'%' }}.
    Cambio de terminales sin ventas en el último día comparable: {{ $resumen['cambioSinVentas'] === null ? 'Sin comparación suficiente' : sprintf('%+d', $resumen['cambioSinVentas']) }}.</p>
<table><thead><tr><th style="width:15%">Fecha / captura</th><th>Ventas</th><th>Semana anterior</th><th>Terminales</th><th>Sin ventas</th><th>Con incidencia</th><th>Sin incidencia</th><th>Nuevas / resueltas</th><th>Resolución media</th></tr></thead><tbody>
@foreach($resumen['dias'] as $dia)
<tr><td>{{ $dia['fecha'] }}<br><span class="muted">{{ $dia['ventas'] === null ? 'Sin captura' : ($dia['parcial'] ? 'En curso' : ($dia['incompleta'] ? 'Incompleta' : 'Cierre 22:00')) }}
    @if($capturas->has($dia['fecha'])) · {{ $capturas[$dia['fecha']]->hora }}:00 @endif</span></td>
    <td>{{ $dinero($dia['ventas']) }}</td><td>{{ $dinero($dia['ventasAnterior']) }}</td><td>{{ $dia['terminales'] ?? '—' }}</td><td>{{ $dia['sinVentas'] ?? '—' }}</td>
    <td>{{ $dia['conIncidencia'] ?? '—' }}</td><td>{{ $dia['sinJustificar'] ?? '—' }}</td><td>{{ $dia['nuevas'] }} / {{ $dia['resueltas'] }}</td><td>{{ $dia['horasResolucion'] === null ? '—' : $dia['horasResolucion'].' h' }}</td></tr>
@endforeach
</tbody></table>
<h2>Incidencias por motivo</h2>
<table><thead><tr><th>Motivo</th><th>Casos que afectaron el período</th></tr></thead><tbody>
@forelse($casos->groupBy('motivo') as $motivo => $grupo)<tr><td>{{ $motivos[$motivo] ?? $motivo }}</td><td>{{ $grupo->count() }}</td></tr>
@empty<tr><td colspan="2">No hay incidencias registradas para este período.</td></tr>@endforelse
</tbody></table>
<h2 class="page">Ventas por agencia</h2>
<p class="muted">Suma de la última captura diaria disponible, sin sumar lecturas horarias acumuladas. Los días en cero pueden ser parciales o incompletos según la tabla diaria.</p>
<table><thead><tr><th>Terminal</th><th style="width:38%">Agencia</th><th>Venta capturada</th><th>Días con captura</th><th>Días en cero</th></tr></thead><tbody>
@forelse($agencias as $agencia)<tr><td>{{ $agencia['terminal'] }}</td><td>{{ $agencia['nombre'] }}</td><td>{{ $dinero($agencia['ventas']) }}</td><td>{{ $agencia['dias'] }}</td><td>{{ $agencia['ceros'] }}</td></tr>
@empty<tr><td colspan="5">Sin capturas históricas de agencias en este período.</td></tr>@endforelse
</tbody></table>
@endif
@if($contenido !== 'completo')
<p class="note">Solo se muestran las agencias con venta cero en la última captura de cada día que cumplen la condición elegida. Hoy es parcial; una fecha sin captura no se interpreta como venta cero. Los casos rechazados no justifican agencias.</p>
@endif
<h2>Rendimiento de horarios</h2>
<p class="muted">Una evaluación por terminal y día. Cumple con primer ponche registrado hasta las 7:15 a. m., inclusive. No se exige salida ni horario configurado. Hoy es provisional. Fuente: asistencias LotoBet registradas en el sistema.
@if($contenido !== 'completo') Solo se incluyen las agencias en cero que cumplen el filtro de este PDF.@endif</p>
<table><thead><tr><th>Fecha</th><th>Terminales evaluadas</th><th>Cumplen hasta 7:15</th><th>Cumplimiento</th><th>Después de 7:15</th><th>Sin ponche</th></tr></thead><tbody>
@foreach($horarios as $horario)
<tr><td>{{ $horario['fecha'] }}</td>
@if($horario['sinAsignacion'] ?? false)<td colspan="5">Sin captura histórica de asignaciones para evaluar este día.</td>
@else<td>{{ $horario['evaluados'] }}</td><td>{{ $horario['disponible'] ? $horario['cumplen'] : 'Sin datos' }}</td><td>{{ $horario['porcentaje'] === null ? '—' : $horario['porcentaje'].'%' }}</td>
<td class="warning">{{ $horario['disponible'] ? $horario['tardanzas'] : 'Sin datos' }}</td><td class="danger">{{ $horario['disponible'] ? $horario['sinPonche'] : 'Sin datos' }}</td>@endif</tr>
@endforeach
</tbody></table>
<table><thead><tr><th>Fecha</th><th>Terminal</th><th style="width:30%">Agencia</th><th>Primer ponche</th><th>Atención requerida</th></tr></thead><tbody>
@php($alertasHorario = 0)
@foreach($horarios as $horario)
@foreach($horario['detalle'] ?? [] as $terminal)
@if(in_array($terminal['estado'], ['tarde', 'sin_ponche'], true))
@php($alertasHorario++)
<tr class="{{ $terminal['estado'] === 'tarde' ? 'warning' : 'danger' }}"><td>{{ $horario['fecha'] }}</td><td>{{ $terminal['terminal'] }}</td><td>{{ $terminal['nombre'] ?? '' }}</td><td>{{ $terminal['entrada'] ? substr($terminal['entrada'], 11) : 'Sin ponche' }}</td><td>{{ $terminal['estado'] === 'tarde' ? 'Entrada después de 7:15 a. m.' : 'Sin ponche registrado' }}</td></tr>
@endif
@endforeach
@endforeach
@if(!$alertasHorario)<tr><td colspan="5">No hay alertas de horarios en las terminales con información evaluable.</td></tr>@endif
</tbody></table>
<h2>Agencias sin ventas por día</h2>
<p class="muted">«Con incidencia» incluye reportes pendientes de validar que se solapan con ese día. Los casos rechazados no se usan como justificación. El estado mostrado es el actual.</p>
<table><thead><tr><th style="width:16%">Fecha / hora</th><th style="width:12%">Terminal</th><th style="width:30%">Agencia</th><th>Incidencias asociadas</th></tr></thead><tbody>
@forelse($ceros as $cero)<tr><td>{{ $cero['fecha'] }} · {{ $cero['hora'] }}:00</td><td>{{ $cero['terminal'] }}</td><td>{{ $cero['nombre'] ?? '' }}</td><td>
@forelse($cero['casos'] as $caso)#{{ $caso->id }} · {{ $motivos[$caso->motivo] ?? $caso->motivo }} · {{ $estados[$caso->estado] ?? $caso->estado }}<br>
@empty<span class="danger">Sin incidencia registrada</span>@endforelse</td></tr>
@empty<tr><td colspan="4">{{ $capturas->isEmpty() ? 'Sin capturas para evaluar agencias sin ventas.' : 'No hay agencias en cero que cumplan la condición seleccionada.' }}</td></tr>@endforelse
</tbody></table>
@if($contenido === 'completo')
<h2 class="page">Detalle y seguimiento de incidencias</h2>
<p class="muted">Todos los estados, sin paginación. Incluye casos anteriores que afectaron esta semana. Estado actual y seguimiento hasta la fecha de generación; los movimientos posteriores al período se identifican por su fecha.</p>
@forelse($casos as $caso)
<div class="case">
<div class="case-head"><h3>#{{ $caso->id }} · Terminal {{ $caso->terminal }} · {{ $caso->agencia_nombre }}</h3>
    {{ $motivos[$caso->motivo] ?? $caso->motivo }} · Estado actual: {{ $estados[$caso->estado] ?? $caso->estado }} · {{ $caso->empresa }} · {{ $caso->ruta }}</div>
<p>Inicio: {{ $caso->inicio_en->format('d/m/Y H:i') }} · Reportada: {{ $caso->created_at->format('d/m/Y H:i') }} · Cierre: {{ $caso->cerrada_en?->format('d/m/Y H:i') ?? 'Pendiente' }} ·
    {{ $caso->cerrada_en ? 'Duración hasta cierre' : 'Tiempo transcurrido' }}: {{ round($caso->inicio_en->diffInHours($caso->cerrada_en ?? $generado), 1) }} h · Evidencia: {{ $caso->evidencia_path ? 'Adjunta en el sistema' : 'Sin adjunto' }}</p>
<p>{{ $caso->observacion }}</p>
<table><thead><tr><th style="width:16%">Fecha</th><th style="width:22%">Usuario</th><th style="width:20%">Estado registrado</th><th>Nota</th></tr></thead><tbody>
@forelse($caso->eventos as $evento)<tr><td>{{ $evento->created_at->format('d/m/Y H:i') }}</td><td>{{ $evento->usuario_nombre }}</td><td>{{ $estados[$evento->estado] ?? $evento->estado }}</td><td>{{ $evento->nota }}</td></tr>
@empty<tr><td colspan="4">Sin movimientos de seguimiento.</td></tr>@endforelse
</tbody></table>
</div>
@empty<p>No hay incidencias que afecten el período seleccionado.</p>@endforelse
@endif
</body>
</html>
