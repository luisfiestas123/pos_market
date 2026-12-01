<?php

use Illuminate\Support\Facades\Schedule;

// Reintento automático de comprobantes pendientes / con error ante SUNAT
Schedule::command('sunat:send-pending')->everyTenMinutes()->withoutOverlapping();
Schedule::command('sunat:check-voids')->everyTenMinutes()->withoutOverlapping();
