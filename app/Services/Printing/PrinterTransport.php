<?php

namespace App\Services\Printing;

use App\Models\PrinterSetting;

/** Envía los bytes ESC/POS a la ticketera por red, por impresora compartida de Windows o por puerto serie/archivo. */
class PrinterTransport
{
    /** Bytes que imprimirá la tablet o celular con la app RawBT (el servidor no ve esa ticketera: el navegador se los pasa). */
    private string $deviceBytes = '';

    /** Entrega (una sola vez) lo que debe imprimir la tablet o celular, en base64, o null si no hay nada. */
    public function takeDeviceJob(): ?string
    {
        $bytes = $this->deviceBytes;
        $this->deviceBytes = '';

        return $bytes === '' ? null : base64_encode($bytes);
    }

    public function send(PrinterSetting $s, string $data): void
    {
        if (! $s->isConfigured()) {
            throw new PrinterException('La impresora aún no está configurada. Ve a Ajustes → Impresoras.');
        }

        match ($s->connection) {
            'network' => $this->network((string) $s->host, (int) ($s->port ?: 9100), $data),
            'windows' => $this->windows((string) $s->share_name, $data),
            'serial' => $this->serial((string) $s->device, (int) ($s->baud ?: 9600), $data),
            'rawbt' => $this->deviceBytes .= $data,
            default => throw new PrinterException('Tipo de conexión no válido.'),
        };
    }

    private function network(string $host, int $port, string $data): void
    {
        $socket = @fsockopen($host, $port, $errno, $error, 5);
        if (! $socket) {
            throw new PrinterException("No se pudo conectar con la impresora en {$host}:{$port} ({$error}). Revisa que esté encendida, que la IP sea la correcta y que esté en la misma red.");
        }

        stream_set_timeout($socket, 10);
        try {
            $this->writeAll($socket, $data, "No se pudo enviar el ticket a {$host}:{$port}.");
            fflush($socket);
        } finally {
            fclose($socket);
        }
    }

    private function windows(string $name, string $data): void
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            throw new PrinterException('«USB: impresora de Windows» solo funciona cuando '.config('app.name').' corre en Windows (XAMPP). Usa conexión por red o puerto serie.');
        }

        // Acepta "TICKETERA" (esta PC) o una ruta completa "\\OTRA-PC\TICKETERA"
        $unc = str_starts_with($name, '\\\\') ? $name : '\\\\localhost\\'.$name;

        $tmp = tempnam(sys_get_temp_dir(), 'pos');
        if ($tmp === false || file_put_contents($tmp, $data) === false) {
            throw new PrinterException('No se pudo preparar el ticket para imprimir (carpeta temporal sin permiso).');
        }

        try {
            $output = [];
            exec('copy /Y /B '.escapeshellarg($tmp).' '.escapeshellarg($unc).' 2>&1', $output, $code);
        } finally {
            @unlink($tmp);
        }

        $text = trim(implode(' ', array_map(fn ($l) => mb_convert_encoding((string) $l, 'UTF-8', 'CP850'), $output)));
        if ($code !== 0 || ! preg_match('/\b1\s+(file|archivo)/i', $text)) {
            throw new PrinterException("Windows no pudo enviar el ticket a «{$name}». Comparte la impresora con ese nombre exacto (Panel de control → Impresoras → Propiedades → Compartir). Detalle: ".($text ?: 'sin respuesta'));
        }
    }

    private function serial(string $device, int $baud, string $data): void
    {
        $isCom = (bool) preg_match('/^COM\d+$/i', $device);
        $target = $device;

        if ($isCom && PHP_OS_FAMILY === 'Windows') {
            @exec('mode '.escapeshellarg(strtoupper($device)).' BAUD='.$baud.' PARITY=N DATA=8 STOP=1 2>&1');
            $target = '\\\\.\\'.strtoupper($device);
        }

        $handle = @fopen($target, 'wb');
        if (! $handle) {
            throw new PrinterException("No se pudo abrir «{$device}». Revisa el nombre del puerto (por ejemplo COM3) y que ningún otro programa lo esté usando. Este puerto es de la PC donde corre el sistema: si la ticketera Bluetooth está vinculada a la tablet o al celular, elige «Bluetooth de la tablet o celular (app RawBT)» en Ajustes → Impresoras.");
        }

        try {
            $this->writeAll($handle, $data, "No se pudo enviar el ticket a «{$device}».");
        } finally {
            fclose($handle);
        }
    }

    /** @param resource $stream */
    private function writeAll($stream, string $data, string $failure): void
    {
        $length = strlen($data);
        $sent = 0;
        while ($sent < $length) {
            $n = @fwrite($stream, substr($data, $sent, 8192));
            if ($n === false || $n === 0) {
                throw new PrinterException($failure);
            }
            $sent += $n;
        }
    }
}