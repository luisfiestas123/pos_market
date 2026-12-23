# Respaldo completo de CaserIA: base de datos, storage/app/private (XML, CDR, certificados, fotos del taller, logos),
# imagenes de productos y .env (contiene APP_KEY, necesaria para leer las credenciales cifradas).
#
# Uso:  powershell -ExecutionPolicy Bypass -File scripts\respaldo.ps1
# El archivo .zip contiene datos sensibles: guardalo en un lugar privado y copialo fuera de este equipo.
param(
    [string]$Destino = 'C:\respaldos\caseria',
    [string]$MysqlBin = 'C:\xampp\mysql\bin',
    [int]$DiasConservar = 30
)
$ErrorActionPreference = 'Stop'
$proyecto = Split-Path -Parent $PSScriptRoot

# Lee la conexion desde .env
$cfg = @{}
foreach ($linea in Get-Content -LiteralPath (Join-Path $proyecto '.env') -Encoding UTF8) {
    if ($linea -match '^\s*(DB_[A-Z]+)\s*=\s*(.*?)\s*$') { $cfg[$Matches[1]] = $Matches[2].Trim('"', "'") }
}
if (-not $cfg['DB_DATABASE']) { throw 'No se encontro DB_DATABASE en .env' }

$marca = Get-Date -Format 'yyyy-MM-dd_HHmmss'
$trabajo = Join-Path ([IO.Path]::GetTempPath()) "caseria_$marca"
$credenciales = Join-Path ([IO.Path]::GetTempPath()) "caseria_$marca.cnf"
New-Item -ItemType Directory -Force -Path $trabajo, $Destino | Out-Null

try {
    # La clave va en un archivo temporal para que no aparezca en la lista de procesos
    $clave = "$($cfg['DB_PASSWORD'])".Replace('\', '\\').Replace('"', '\"')
    [IO.File]::WriteAllText($credenciales, "[client]`nuser=`"$($cfg['DB_USERNAME'])`"`npassword=`"$clave`"`n")

    $sql = Join-Path $trabajo 'base_de_datos.sql'
    $opciones = @(
        "--defaults-extra-file=$credenciales", "--host=$($cfg['DB_HOST'])", "--port=$($cfg['DB_PORT'])",
        '--single-transaction', '--routines', '--triggers', '--default-character-set=utf8mb4',
        "--result-file=$sql", $cfg['DB_DATABASE']
    )
    & (Join-Path $MysqlBin 'mysqldump.exe') $opciones
    if ($LASTEXITCODE -ne 0) { throw "mysqldump fallo con el codigo $LASTEXITCODE" }

    # Un respaldo cortado o vacio no sirve: se comprueba que termino y que incluye las ventas
    $termino = (Get-Content -LiteralPath $sql -Tail 5) -match 'Dump completed'
    $ventas = Select-String -LiteralPath $sql -Pattern 'CREATE TABLE `sales`' -SimpleMatch -Quiet
    if (-not $termino -or -not $ventas) { throw 'El respaldo de la base esta incompleto' }

    Copy-Item -LiteralPath (Join-Path $proyecto '.env') -Destination (Join-Path $trabajo 'env.txt')
    foreach ($carpeta in 'private\sunat', 'private\certs', 'private\intakes', 'private\brand', 'public') {
        $origen = Join-Path $proyecto "storage\app\$carpeta"
        if (Test-Path -LiteralPath $origen) {
            $copia = Join-Path $trabajo "storage\app\$carpeta"
            New-Item -ItemType Directory -Force -Path (Split-Path -Parent $copia) | Out-Null
            Copy-Item -LiteralPath $origen -Destination $copia -Recurse
        }
    }

    $zip = Join-Path $Destino "caseria_$marca.zip"
    Compress-Archive -Path (Join-Path $trabajo '*') -DestinationPath $zip
    Write-Output ("RESPALDO CORRECTO: {0} ({1:N0} KB)" -f $zip, ((Get-Item -LiteralPath $zip).Length / 1KB))

    # Solo se borran respaldos antiguos cuando el nuevo salio bien
    Get-ChildItem -LiteralPath $Destino -Filter 'caseria_*.zip' |
        Where-Object { $_.LastWriteTime -lt (Get-Date).AddDays(-$DiasConservar) } |
        Remove-Item -Force
}
catch {
    Write-Output "RESPALDO FALLIDO: $($_.Exception.Message)"
    exit 1
}
finally {
    Remove-Item -LiteralPath $credenciales -Force -ErrorAction SilentlyContinue
    Remove-Item -LiteralPath $trabajo -Recurse -Force -ErrorAction SilentlyContinue
}
