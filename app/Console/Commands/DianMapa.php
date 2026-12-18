<?php

namespace App\Console\Commands;

use App\Services\DianPortalClient;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Entra al portal de habilitación con el enlace del correo y anota cómo son las pantallas
 * (enlaces, formularios y scripts). Solo lee: no envía formularios ni abre rutas que cambien datos.
 */
class DianMapa extends Command
{
    protected $signature = 'dian:mapa {--max=40 : Máximo de páginas a leer}';
    protected $description = 'Saca el mapa de las pantallas del portal de habilitación de la DIAN (solo lectura)';

    const CARPETA = 'dian-mapa';
    const INTERES = '~contribu|operation|software|habilit|document|config|electronic|regist|participa|testset|wizard~i';
    // Un GET también puede cambiar datos: estas rutas se anotan, pero no se abren.
    const NO_ABRIR = '~log(off|out|in)|salir|delete|remove|elimin|cancel|add|create|update|save|insert|sync|send|approve|reject|accept|enable|disable|activ|change|restart|reset|/set|download|export|authtoken~i';

    public function handle(DianPortalClient $portal): int
    {
        $texto = (string) $this->ask('Pega el enlace de la DIAN (no se guarda)');

        try {
            $pagina = $portal->entrar($texto);
        } catch (Throwable $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }
        $this->info('Sesión abierta.');

        Storage::deleteDirectory(self::CARPETA);
        $mapa = [];
        $vistas = [];
        $cola = [];
        $noAbiertas = [];
        $scripts = [];
        $max = max(1, (int) $this->option('max'));
        $ruta = $this->ruta($pagina['url']) ?? '/';

        while (true) {
            $vistas[$ruta] = true;
            if ($pagina) {
                $datos = $this->describir($pagina['html']);
                $n = count($mapa) + 1;
                $mapa[] = ['n' => $n, 'ruta' => $this->ocultar($ruta)] + $datos['resumen'];
                Storage::put(self::CARPETA . sprintf('/%02d.html', $n), $this->ocultar($pagina['html']));
                $this->line(sprintf('%02d  %s', $n, $this->ocultar($ruta)));

                foreach ($datos['enlaces'] as $destino => $nombre) {
                    if (isset($vistas[$destino]) || isset($cola[$destino])) {
                        continue;
                    }
                    if (preg_match(self::NO_ABRIR, $destino)) {
                        $noAbiertas[$destino] = $nombre;
                    } elseif (preg_match(self::INTERES, $destino . ' ' . $nombre)) {
                        $cola[$destino] = $nombre;
                    }
                }
                $scripts += array_flip($datos['scripts']);
            }

            if (!$cola || count($vistas) >= $max) {
                break;
            }
            $ruta = array_key_first($cola);
            unset($cola[$ruta]);
            usleep(500000);
            try {
                $pagina = $portal->leer($ruta);
            } catch (Throwable $e) {
                $pagina = null;
                $this->warn('No se pudo leer ' . $this->ocultar($ruta));
            }
        }

        foreach (array_keys($scripts) as $i => $script) {
            try {
                Storage::put(self::CARPETA . sprintf('/js/%02d-%s', $i + 1, basename(parse_url($script, PHP_URL_PATH))), $portal->leer($script)['html']);
            } catch (Throwable $e) {
                $this->warn('No se pudo leer ' . $script);
            }
        }

        $sinAbrir = [];
        foreach ($noAbiertas + $cola as $destino => $nombre) {
            $sinAbrir[] = ['ruta' => $this->ocultar($destino), 'nombre' => $this->ocultar($nombre)];
        }
        Storage::put(self::CARPETA . '/mapa.json', json_encode(
            ['paginas' => $mapa, 'sin_abrir' => $sinAbrir],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        ));

        $this->info(count($mapa) . ' páginas guardadas en ' . Storage::path(self::CARPETA));

        return self::SUCCESS;
    }

    private function describir(string $html): array
    {
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">' . ($html ?: '<p></p>'));
        $xp = new DOMXPath($dom);

        $enlaces = [];
        foreach ($xp->query('//*[@href or @onclick or @data-url]') as $nodo) {
            $nombre = trim(preg_replace('/\s+/u', ' ', $nodo->textContent));
            $candidatos = $nodo->nodeName === 'a' ? [$nodo->getAttribute('href')] : [];
            $candidatos[] = $nodo->getAttribute('data-url');
            if (preg_match('~location(?:\.href)?\s*=\s*["\']([^"\']+)~i', $nodo->getAttribute('onclick'), $m)) {
                $candidatos[] = $m[1];
            }
            foreach ($candidatos as $c) {
                if ($ruta = $this->ruta($c)) {
                    $enlaces[$ruta] ??= mb_substr($nombre, 0, 80);
                }
            }
        }

        $formularios = [];
        foreach ($xp->query('//form') as $form) {
            $campos = [];
            foreach ($xp->query('.//input|.//select|.//textarea|.//button', $form) as $campo) {
                /** @var DOMElement $campo */
                $campos[] = trim($campo->nodeName . ' ' . $campo->getAttribute('type') . ' ' . ($campo->getAttribute('name') ?: '#' . $campo->getAttribute('id')));
            }
            $formularios[] = [
                'accion' => $this->ocultar($form->getAttribute('action')),
                'metodo' => strtoupper($form->getAttribute('method') ?: 'GET'),
                'campos' => $campos,
            ];
        }

        $scripts = [];
        foreach ($xp->query('//script[@src]') as $script) {
            $ruta = $this->ruta($script->getAttribute('src'));
            if ($ruta && !preg_match('~jquery|bootstrap|nifty|moment|datatables|\.min\.js~i', $ruta)) {
                $scripts[] = $ruta;
            }
        }

        return [
            'enlaces' => $enlaces,
            'scripts' => $scripts,
            'resumen' => [
                'titulo' => $this->ocultar(trim($xp->evaluate('string(//title)'))),
                'captcha' => (bool) preg_match('~cf-turnstile|g-recaptcha|h-captcha~i', $html),
                'formularios' => $formularios,
            ],
        ];
    }

    /** Ruta dentro del portal, o null si es externa, ancla o javascript. */
    private function ruta(string $url): ?string
    {
        $url = trim($url);
        $host = parse_url($url, PHP_URL_HOST);
        if ($host ? strtolower($host) !== DianPortalClient::HOST : !str_starts_with($url, '/')) {
            return null;
        }
        $partes = parse_url($url);

        return ($partes['path'] ?? '/') . (isset($partes['query']) ? '?' . $partes['query'] : '');
    }

    /** Quita datos personales y secretos: correos, números largos, UUID y tokens. */
    private function ocultar(string $texto): string
    {
        return preg_replace([
            '~(<input[^>]*__RequestVerificationToken[^>]*value=")[^"]*~i',
            '~(<input[^>]*(?:pin|password)[^>]*value=")[^"]*~i',
            '~[\w.+-]+@[\w-]+\.[\w.-]+~',
            '~[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}~i',
            '~\d{5,}~',
        ], ['$1OCULTO', '$1OCULTO', 'CORREO', 'UUID', 'NUMERO'], $texto) ?? '';
    }
}
