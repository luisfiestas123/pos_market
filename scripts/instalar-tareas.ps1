# Crea las tareas de Windows de CasaMarket (PC de la tienda). Ejecutar en PowerShell COMO ADMINISTRADOR.
#   1) Cada minuto: programador de Laravel (envios y reintentos a SUNAT). Requiere QUEUE_VIA_SCHEDULER=true en .env
#   2) Cada dia: respaldo completo. Si el equipo estaba apagado a esa hora, se hace al encenderlo.
param(
    [string]$Php = 'C:\xampp\php\php.exe',
    [string]$HoraRespaldo = '21:30'
)
$ErrorActionPreference = 'Stop'
$proyecto = Split-Path -Parent $PSScriptRoot

$yo = New-Object Security.Principal.WindowsPrincipal([Security.Principal.WindowsIdentity]::GetCurrent())
if (-not $yo.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) { throw 'Abre PowerShell como administrador y vuelve a intentarlo.' }
if (-not (Test-Path -LiteralPath $Php)) { throw "No se encontro PHP en $Php. Indica la ruta con -Php" }

$sistema = New-ScheduledTaskPrincipal -UserId 'SYSTEM' -LogonType ServiceAccount -RunLevel Highest

$accion = New-ScheduledTaskAction -Execute $Php -Argument 'artisan schedule:run' -WorkingDirectory $proyecto
$cadaMinuto = New-ScheduledTaskTrigger -Once -At (Get-Date).Date -RepetitionInterval (New-TimeSpan -Minutes 1)
$ajustes = New-ScheduledTaskSettingsSet -MultipleInstances IgnoreNew -StartWhenAvailable -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -ExecutionTimeLimit (New-TimeSpan -Minutes 10)
Register-ScheduledTask -TaskName 'CasaMarket - Programador' -Action $accion -Trigger $cadaMinuto -Settings $ajustes -Principal $sistema -Force | Out-Null

$ps = Join-Path $env:SystemRoot 'System32\WindowsPowerShell\v1.0\powershell.exe'
$guion = Join-Path $PSScriptRoot 'respaldo.ps1'
$accion = New-ScheduledTaskAction -Execute $ps -Argument "-NoProfile -ExecutionPolicy Bypass -File `"$guion`"" -WorkingDirectory $proyecto
$diario = New-ScheduledTaskTrigger -Daily -At $HoraRespaldo
$ajustes = New-ScheduledTaskSettingsSet -StartWhenAvailable -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -ExecutionTimeLimit (New-TimeSpan -Hours 2)
Register-ScheduledTask -TaskName 'CasaMarket - Respaldo' -Action $accion -Trigger $diario -Settings $ajustes -Principal $sistema -Force | Out-Null

Write-Output 'TAREAS CREADAS: CasaMarket - Programador (cada minuto) y CasaMarket - Respaldo (diario).'
