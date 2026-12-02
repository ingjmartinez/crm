<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('auto-proceso:run-due')->everyMinute();
Schedule::command('chatbot:close-inactive-sessions')->everyMinute();
Schedule::command('bi:capturar-ventas-hora')->everyFiveMinutes()->between('06:00', '22:04')->withoutOverlapping(10)->appendOutputTo(storage_path('logs/bi-captura.log'));
Schedule::command('bi:capturar-seguimiento-encargados')->everyFiveMinutes()->between('06:05', '22:10')->timezone('America/Santo_Domingo')->environments('production')->withoutOverlapping(5)->runInBackground()->appendOutputTo(storage_path('logs/bi-seguimiento.log'));
Schedule::command('bi:resumir-ventas-dia')->dailyAt('05:00')->withoutOverlapping(180);
Schedule::command('bi:resumir-ventas-dia')->dailyAt('06:30')->withoutOverlapping(180);
Schedule::command('bi:resumir-ventas-dia')->dailyAt('12:30')->withoutOverlapping(180);
Schedule::command('bi:resumir-ventas-dia --solo-faltantes')->dailyAt('16:30')->withoutOverlapping(180);
Schedule::command('bi:precalcular-encargados')->dailyAt('05:30')->timezone('America/Santo_Domingo')->environments('production')->withoutOverlapping(180)->runInBackground()->appendOutputTo(storage_path('logs/bi-encargados-precalculo.log'));
Schedule::command('queue:work bi-encargados --queue=bi-encargados --stop-when-empty --timeout=3600 --tries=2 --max-time=50')->everyMinute()->environments('production')->withoutOverlapping(70)->runInBackground()->appendOutputTo(storage_path('logs/bi-encargados-cola.log'));
