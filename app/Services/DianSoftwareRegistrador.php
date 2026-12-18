<?php

namespace App\Services;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Exception;

/**
 * Hace en el portal de habilitación lo que haría el cliente a mano:
 * Factura electrónica → Configurar modos de operación → Software propio → Asociar,
 * y lee el SoftwareID, el PIN y el TestSetId.
 *
 * No es un API oficial: si la DIAN cambia sus pantallas, se detiene con un mensaje claro
 * y queda la configuración manual.
 */
class DianSoftwareRegistrador
{
    const SOFTWARE_PROPIO = '2';
    const UUID = '~^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$~i';

    public function __construct(private DianPortalClient $portal)
    {
    }

    /**
     * @param string|null $softwareActual SoftwareID que ya tiene la empresa, para preferirlo
     * @return array{software_id: string, pin: string, test_set_id: string, creado: bool, aprobado: bool}
     */
    public function obtener(string $texto, string $nit, ?string $softwareActual = null): array
    {
        $this->portal->entrar($texto);

        $rutaModos = $this->rutaModos();
        $xp = $this->xpath($this->portal->leer($rutaModos)['html']);
        $form = $this->formulario($xp);

        // Antes de registrar nada: el enlace debe ser de esta misma empresa.
        $nitPortal = preg_replace('/\D/', '', $this->valor($xp, $form, 'Code'));
        if ($nitPortal === '' || $nitPortal !== preg_replace('/\D/', '', $nit)) {
            throw new Exception('El enlace de la DIAN es de otra empresa: el NIT no coincide con el de esta empresa.');
        }

        $creado = false;
        $fila = $this->elegir($this->filas($xp), $softwareActual);

        if (!$fila) {
            $fila = $this->registrar($xp, $form, $rutaModos);
            $creado = true;
        }

        return [
            'software_id' => $fila['id'],
            'pin' => $fila['pin'],
            'test_set_id' => $this->testSetId($fila['set']),
            'creado' => $creado,
            'aprobado' => $fila['estado'] === 'aceptado',
        ];
    }

    private function rutaModos(): string
    {
        $xp = $this->xpath($this->portal->leer('/Contributor/Check')['html']);
        $ruta = $xp->evaluate('string(//a[starts-with(@href, "/Contributor/ConfigureOperationModes/")]/@href)');
        if (!$ruta) {
            throw new Exception('El portal de la DIAN no muestra "Configurar modos de operación". Entra al portal y completa primero el registro como facturador electrónico.');
        }

        return $ruta;
    }

    private function registrar(DOMXPath $xp, DOMElement $form, string $rutaModos): array
    {
        if (preg_match('~canAsociateAOperationMode\s*=\s*"no"~i', $xp->document->textContent)) {
            throw new Exception('La DIAN no permite asociar otro modo de operación a esta empresa en este momento.');
        }

        $softwareId = $this->valor($xp, $form, 'Software.Id');
        $token = $this->valor($xp, $form, '__RequestVerificationToken');
        if (!preg_match(self::UUID, $softwareId) || $token === '') {
            throw $this->cambioPortal();
        }

        // Los mismos campos que envía el navegador (los deshabilitados no viajan).
        $campos = [
            '__RequestVerificationToken' => $token,
            'Id' => $this->valor($xp, $form, 'Id'),
            'Code' => $this->valor($xp, $form, 'Code'),
            'ContributorTypeId' => $this->valor($xp, $form, 'ContributorTypeId'),
            'OperationModeId' => self::SOFTWARE_PROPIO,
            'ProviderId' => $xp->evaluate('string((.//select[@name="ProviderId"]/option[@selected] | .//select[@name="ProviderId"]/option)[1]/@value)', $form),
            'Software.Name' => config('apidian.software_name'),
            'Software.Pin' => (string) random_int(10000, 99999),
            'Software.Id' => $softwareId,
        ];

        $falla = null;
        $respuesta = '';
        try {
            $respuesta = $this->portal->enviar($form->getAttribute('action'), $campos)['html'];
        } catch (Exception $e) {
            $falla = $e;
        }

        // Lo que vale es la lista del portal, no la respuesta del envío.
        try {
            $filas = $this->filas($this->xpath($this->portal->leer($rutaModos)['html']));
        } catch (Exception $e) {
            throw new Exception('No se pudo confirmar si la DIAN registró el software. Pide un enlace nuevo e intenta otra vez: si quedó registrado, se usará ese.');
        }
        foreach ($filas as $fila) {
            if (strcasecmp($fila['id'], $softwareId) === 0) {
                return $fila;
            }
        }

        $motivo = $falla ? $falla->getMessage() : $this->avisoPortal($respuesta);
        throw new Exception('La DIAN no registró el software.' . ($motivo ? ' ' . $motivo : ''));
    }

    /** Software propio de la lista, con los datos de cada uno. */
    private function filas(DOMXPath $xp): array
    {
        $filas = [];
        foreach ($xp->query('//tr[td]') as $tr) {
            $set = $xp->evaluate('string(.//a[starts-with(@href, "/TestSet/View?")]/@href)', $tr);
            if ($set === '') {
                continue;
            }
            parse_str(parse_url($set, PHP_URL_QUERY) ?? '', $query);
            if (($query['operationModeId'] ?? '') !== self::SOFTWARE_PROPIO) {
                continue;
            }

            $celdas = [];
            foreach ($xp->query('./td', $tr) as $td) {
                $celdas[] = trim(preg_replace('/\s+/u', ' ', $td->textContent));
            }
            [, $fecha, $estado, $nombre, $id, $pin] = array_pad($celdas, 6, '');
            if (!preg_match(self::UUID, $id) || !preg_match('/^\d{3,10}$/', $pin)
                || strcasecmp($query['softwareId'] ?? '', $id) !== 0) {
                throw $this->cambioPortal();
            }

            $filas[] = [
                'id' => strtolower($id),
                'pin' => $pin,
                'nombre' => $this->clave($nombre),
                'estado' => mb_strtolower($estado),
                'fecha' => implode('', array_reverse(explode('-', $fecha))), // dd-mm-aaaa → aaaammdd
                'set' => $set,
            ];
        }

        return $filas;
    }

    /** El que ya usa la empresa; si no, uno nuestro sin aprobar; si no, el nuestro aprobado más reciente. */
    private function elegir(array $filas, ?string $softwareActual): ?array
    {
        $filas = array_filter($filas, fn ($f) => !str_contains($f['estado'], 'rechazad'));

        foreach ($filas as $fila) {
            if ($softwareActual && strcasecmp($fila['id'], $softwareActual) === 0) {
                return $fila;
            }
        }

        $nuestras = array_filter($filas, fn ($f) => $f['nombre'] === $this->clave(config('apidian.software_name')));
        usort($nuestras, fn ($a, $b) => [$a['estado'] === 'aceptado', $b['fecha']] <=> [$b['estado'] === 'aceptado', $a['fecha']]);

        return $nuestras[0] ?? null;
    }

    private function testSetId(string $ruta): string
    {
        $xp = $this->xpath($this->portal->leer($ruta)['html']);
        $id = $xp->evaluate('string(//input[@name="TestSetId"]/@value)');
        if (!preg_match(self::UUID, $id) || trim($id, '0-') === '') {
            throw new Exception('El software está registrado, pero la DIAN aún no muestra el TestSetId. Pide un enlace nuevo e intenta en unos minutos: se usará el mismo software.');
        }

        return $id;
    }

    private function formulario(DOMXPath $xp): DOMElement
    {
        $form = $xp->query('//form[@action="/Contributor/AddContributorOperations"]')->item(0);
        if (!$form instanceof DOMElement) {
            throw $this->cambioPortal();
        }

        return $form;
    }

    private function valor(DOMXPath $xp, DOMElement $form, string $nombre): string
    {
        return trim($xp->evaluate('string((.//input[@name="' . $nombre . '"])[1]/@value)', $form));
    }

    /** Mensaje de error que el portal pinta en la página, si lo hay. */
    private function avisoPortal(string $html): string
    {
        if (preg_match("~showNotification\('(?:warning|danger)',\s*'[^']*',\s*'floating',\s*'Aviso\.',\s*'([^']+)'~u", $html, $m)) {
            return mb_substr(trim(strip_tags(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'))), 0, 300);
        }

        $xp = $this->xpath($html);

        return mb_substr(trim($xp->evaluate('string(//*[contains(@class, "field-validation-error")])')), 0, 300);
    }

    private function clave(string $nombre): string
    {
        return preg_replace('/[^a-z0-9]/', '', mb_strtolower($nombre));
    }

    private function cambioPortal(): Exception
    {
        return new Exception('El portal de la DIAN cambió y no se pudo leer. Configura los datos a mano en el paso 4.');
    }

    private function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">' . ($html ?: '<p></p>'));

        return new DOMXPath($dom);
    }
}
