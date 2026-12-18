<?php

namespace App\Services;

/**
 * Saca el enlace de acceso al portal de la DIAN ("Ingrese aquí") de un texto:
 * el enlace solo, el HTML del correo o un enlace envuelto por Outlook (safelinks).
 */
class DianEnlaceExtractor
{
    const HOSTS = [
        'catalogo-vpfe-hab.dian.gov.co' => 'habilitacion',
        'catalogo-vpfe.dian.gov.co' => 'produccion',
    ];

    const PATRON = '~https://catalogo-vpfe(?:-hab)?\.dian\.gov\.co/User/AuthToken\?[^"\'<>\s]+~i';

    /**
     * @return array{enlace: string, ambiente: string}|null
     */
    public function extraer(string $texto): ?array
    {
        $html = html_entity_decode($texto, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        foreach ([$texto, $html, rawurldecode($html)] as $candidato) {
            if (!preg_match(self::PATRON, $candidato, $m)) {
                continue;
            }

            $partes = parse_url($m[0]);
            $host = strtolower($partes['host'] ?? '');
            parse_str($partes['query'] ?? '', $query);

            if (isset(self::HOSTS[$host]) && ($partes['path'] ?? '') === '/User/AuthToken' && !empty($query['token'])) {
                return ['enlace' => $m[0], 'ambiente' => self::HOSTS[$host]];
            }
        }

        return null;
    }
}
