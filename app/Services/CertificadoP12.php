<?php

namespace App\Services;

use Exception;
use Symfony\Component\Process\Process;

/**
 * Deja un certificado .p12/.pfx listo para usarse con OpenSSL 3.
 *
 * Muchas entidades certificadoras entregan el .p12 con cifrado antiguo (RC2/3DES), que OpenSSL 3
 * rechaza con "digital envelope routines::unsupported". En ese caso se abre con el proveedor
 * "legacy" del comando openssl y se vuelve a empaquetar con cifrado moderno y la misma contraseña,
 * para que también funcione al firmar los documentos.
 */
class CertificadoP12
{
    /**
     * @return string contenido del .p12 legible por PHP
     * @throws Exception con un mensaje para mostrar al usuario
     */
    public function normalizar(string $binario, string $password): string
    {
        while (openssl_error_string()); // descarta errores de operaciones anteriores

        if (openssl_pkcs12_read($binario, $certs, $password)) {
            return $binario;
        }

        $errores = '';
        while ($error = openssl_error_string()) {
            $errores .= $error . ' ';
        }

        if (stripos($errores, 'mac verify') !== false || stripos($errores, 'bad decrypt') !== false) {
            throw new Exception('La contraseña del certificado no es correcta.');
        }
        if (stripos($errores, 'unsupported') === false) {
            throw new Exception('El archivo no es un certificado .p12 o .pfx válido.');
        }

        return $this->reempaquetar($this->abrirAntiguo($binario, $password), $password);
    }

    /** Devuelve la llave y los certificados en PEM. La llave solo pasa por memoria, nunca se escribe en disco. */
    private function abrirAntiguo(string $binario, string $password): string
    {
        $archivo = tempnam(sys_get_temp_dir(), 'p12');

        try {
            file_put_contents($archivo, $binario);

            foreach ($this->ejecutables() as $openssl) {
                try {
                    $proceso = new Process([$openssl, 'pkcs12', '-legacy', '-in', $archivo, '-nodes', '-passin', 'stdin']);
                    $proceso->setTimeout(20);
                    $proceso->setInput($password . "\n");
                    $proceso->run();
                } catch (\Throwable $e) {
                    continue; // ese ejecutable no existe: se prueba el siguiente
                }

                if ($proceso->isSuccessful() && strpos($proceso->getOutput(), 'PRIVATE KEY') !== false) {
                    return $proceso->getOutput();
                }
            }
        } finally {
            @unlink($archivo);
        }

        throw new Exception('El certificado usa un cifrado antiguo y el servidor no pudo convertirlo. '
            . 'Revisa que openssl tenga el proveedor "legacy" (variable OPENSSL_BIN de Fe2).');
    }

    private function reempaquetar(string $pem, string $password): string
    {
        $llave = openssl_pkey_get_private($pem);
        preg_match_all('/-----BEGIN CERTIFICATE-----.+?-----END CERTIFICATE-----/s', $pem, $m);

        $principal = null;
        $cadena = [];
        foreach ($m[0] as $cert) {
            if ($principal === null && $llave && openssl_x509_check_private_key($cert, $llave)) {
                $principal = $cert;
            } else {
                $cadena[] = $cert;
            }
        }

        if (!$principal) {
            throw new Exception('El certificado no incluye la llave privada que le corresponde.');
        }

        $opciones = $cadena ? ['extracerts' => $cadena] : [];
        if (!openssl_pkcs12_export($principal, $nuevo, $llave, $password, $opciones)
            || !openssl_pkcs12_read($nuevo, $certs, $password)) {
            throw new Exception('No se pudo convertir el certificado a un formato compatible.');
        }

        return $nuevo;
    }

    private function ejecutables(): array
    {
        return array_values(array_unique(array_filter([
            config('apidian.openssl_bin'),
            'openssl',
            // Windows: el openssl de Git trae el proveedor legacy
            PHP_OS_FAMILY === 'Windows' ? 'C:\Program Files\Git\mingw64\bin\openssl.exe' : null,
        ])));
    }
}
