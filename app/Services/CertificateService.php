<?php

namespace App\Services;

use Carbon\Carbon;

class CertificateService
{
    /**
     * Valida un certificado digital (.pem con clave privada, o .pfx/.p12 con contraseña).
     *
     * @return array{subject:string,expires_at:Carbon}|null null si no es válido o no incluye la clave privada
     */
    public function inspect(string $content, ?string $password = null): ?array
    {
        if (str_contains($content, 'BEGIN CERTIFICATE')) {
            if (! str_contains($content, 'PRIVATE KEY')) {
                return null; // sin clave privada no se puede firmar
            }
            preg_match('/-----BEGIN CERTIFICATE-----.*?-----END CERTIFICATE-----/s', $content, $m);
            $cert = $m[0] ?? null;
        } else {
            if (! openssl_pkcs12_read($content, $bundle, (string) $password)) {
                return null;
            }
            $cert = $bundle['cert'] ?? null;
        }

        $info = $cert ? @openssl_x509_parse($cert) : false;
        if (! $info) {
            return null;
        }

        return [
            'subject' => $info['subject']['CN'] ?? '',
            'expires_at' => Carbon::createFromTimestamp($info['validTo_time_t']),
        ];
    }
}
