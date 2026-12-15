<?php

use Illuminate\Support\Facades\Schedule;

// Reintento automático de comprobantes pendientes / con error ante SUNAT
Schedule::command('sunat:send-pending')->everyTenMinutes()->withoutOverlapping(10);
Schedule::command('sunat:check-voids')->everyTenMinutes()->withoutOverlapping(10);

// Procesa la cola desde el programador: basta una sola tarea por minuto (PC de tienda u hosting con cron).
// En un VPS con Supervisor déjalo apagado (QUEUE_VIA_SCHEDULER=false).
// El bloqueo vence solo a los 10 minutos, por si el equipo se apaga a mitad de un envío.
if (config('casamarket.queue_via_scheduler')) {
    Schedule::command('queue:work --stop-when-empty --max-time=50')->everyMinute()->withoutOverlapping(10);
}
