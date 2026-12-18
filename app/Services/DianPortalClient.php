<?php

namespace App\Services;

use Exception;
use GuzzleHttp\Client;
use GuzzleHttp\Cookie\CookieJar;
use GuzzleHttp\Exception\GuzzleException;
use Psr\Http\Message\ResponseInterface;

/**
 * Sesión en el portal de HABILITACIÓN de la DIAN, abierta con el enlace que llega al correo.
 * El enlace y las cookies viven en memoria: no se guardan.
 */
class DianPortalClient
{
    const HOST = 'catalogo-vpfe-hab.dian.gov.co';

    private Client $http;

    public function __construct(?callable $handler = null)
    {
        $opciones = [
            'cookies' => new CookieJar(),
            'timeout' => 40,
            'connect_timeout' => 15,
            'http_errors' => false,
            'allow_redirects' => [
                'max' => 8,
                'protocols' => ['https'],
                'on_redirect' => function ($request, $response, $uri) {
                    if (strtolower($uri->getHost()) !== self::HOST) {
                        throw new Exception('El portal redirigió a un sitio que no es de la DIAN.');
                    }
                },
                'track_redirects' => true,
            ],
        ];
        if ($handler) {
            $opciones['handler'] = $handler;
        }
        $this->http = new Client($opciones);
    }

    /** @return array{url: string, html: string} página a la que llega la sesión */
    public function entrar(string $texto): array
    {
        $enlace = (new DianEnlaceExtractor())->extraer($texto);
        if (!$enlace) {
            throw new Exception('Ese texto no tiene un enlace de acceso de la DIAN.');
        }
        if ($enlace['ambiente'] !== 'habilitacion') {
            throw new Exception('El enlace es de producción. Se necesita uno de habilitación (catalogo-vpfe-hab).');
        }

        $pagina = $this->pedir($enlace['enlace']);
        if ($this->esIngreso($pagina) || stripos($pagina['url'], '/User/AuthToken') !== false) {
            throw new Exception('La DIAN no aceptó el enlace: puede estar vencido (60 minutos) o ya usado. Pide uno nuevo.');
        }

        return $pagina;
    }

    /** @return array{url: string, html: string} */
    public function leer(string $ruta): array
    {
        $pagina = $this->pedir('https://' . self::HOST . '/' . ltrim($ruta, '/'));
        if ($this->esIngreso($pagina)) {
            throw new Exception('La sesión de la DIAN se cerró.');
        }

        return $pagina;
    }

    /** Envía un formulario. No se reintenta: quien llama debe volver a leer para saber si quedó hecho. */
    public function enviar(string $ruta, array $campos): array
    {
        $pagina = $this->pedir('https://' . self::HOST . '/' . ltrim($ruta, '/'), $campos);
        if ($this->esIngreso($pagina)) {
            throw new Exception('La sesión de la DIAN se cerró.');
        }

        return $pagina;
    }

    private function pedir(string $url, ?array $campos = null): array
    {
        try {
            $respuesta = $campos === null
                ? $this->http->get($url)
                : $this->http->post($url, ['form_params' => $campos]);
        } catch (GuzzleException $e) {
            // Sin encadenar la original: su mensaje trae la URL, que puede tener el token.
            throw new Exception('No hay conexión con el portal de la DIAN. Intenta de nuevo en unos minutos.');
        }
        if ($respuesta->getStatusCode() >= 400) {
            throw new Exception('La DIAN respondió ' . $respuesta->getStatusCode() . '.');
        }

        return ['url' => $this->urlFinal($url, $respuesta), 'html' => (string) $respuesta->getBody()];
    }

    private function urlFinal(string $url, ResponseInterface $respuesta): string
    {
        $historial = $respuesta->getHeader('X-Guzzle-Redirect-History');

        return $historial ? end($historial) : $url;
    }

    private function esIngreso(array $pagina): bool
    {
        return (bool) preg_match('~/User/(Login|\w*Login)\b~i', parse_url($pagina['url'], PHP_URL_PATH) ?? '');
    }
}
