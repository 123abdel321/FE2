<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Storage;

/**
 * Muestra la configuración de la empresa dueña del token.
 * Contraseñas, PIN y token nunca se devuelven: solo se indica si están guardados.
 */
class ConsultaConfiguracionController extends Controller
{
    public function __invoke()
    {
        $usuario = auth()->user();
        $empresa = $usuario->company;

        if (!$empresa) {
            return response()->json([
                'success' => false,
                'message' => 'Este usuario no tiene una empresa configurada.',
            ], 404);
        }

        return [
            'success' => true,
            'empresa' => [
                'nit' => $empresa->identification_number,
                'dv' => $empresa->dv,
                'nombre' => $usuario->name,
                'email' => $usuario->email,
                'telefono' => $empresa->phone,
                'direccion' => $empresa->address,
                'matricula_mercantil' => $empresa->merchant_registration,
                'activa' => (bool) $empresa->state,
                'municipio' => $this->catalogo($empresa->municipality),
                'departamento' => $this->catalogo(optional($empresa->municipality)->department),
                'pais' => $this->catalogo($empresa->country),
                'tipo_documento' => $this->catalogo($empresa->type_document_identification),
                'tipo_organizacion' => $this->catalogo($empresa->type_organization),
                'regimen' => $this->catalogo($empresa->type_regime),
                'responsabilidad' => $this->catalogo($empresa->type_liability),
                'impuesto' => $this->catalogo($empresa->tax),
                'moneda' => $this->catalogo($empresa->type_currency),
                'logo' => Storage::exists("public/{$empresa->identification_number}/{$empresa->identification_number}{$empresa->dv}.jpg"),
            ],
            'ambientes' => [
                'facturacion' => $this->ambiente($empresa->type_environment_id),
                'nomina' => $this->ambiente($empresa->payroll_type_environment_id),
                'documentos_equivalentes' => $this->ambiente($empresa->eqdocs_type_environment_id),
            ],
            'certificado' => $this->certificado($empresa->certificate),
            'software' => $this->software($empresa->software),
            'resoluciones' => $empresa->resolutions->map(fn ($r) => [
                'id' => $r->id,
                'tipo_documento' => ['id' => $r->type_document_id] + ($this->catalogo($r->type_document) ?? []),
                'prefijo' => $r->prefix,
                'resolucion' => $r->resolution,
                'fecha_resolucion' => $r->resolution_date,
                'clave_tecnica' => $r->technical_key,
                'desde' => $r->from,
                'hasta' => $r->to,
                'vigente_desde' => $r->date_from,
                'vigente_hasta' => $r->date_to,
                'vencida' => $r->date_to ? date('Y-m-d', strtotime($r->date_to)) < date('Y-m-d') : false,
            ])->values(),
            'correo' => [
                'propio' => (bool) $usuario->validate_mail_server(),
                'servidor' => $usuario->mail_host,
                'puerto' => $usuario->mail_port,
                'usuario' => $usuario->mail_username,
                'cifrado' => $usuario->mail_encryption,
                'password_guardado' => !empty($usuario->mail_password),
            ],
            'plan' => $empresa->type_plan ? [
                'nombre' => $empresa->type_plan->name,
                'fecha_inicio' => $empresa->start_plan_date,
            ] : null,
        ];
    }

    private function certificado($certificado): ?array
    {
        if (!$certificado) {
            return null;
        }

        $vence = $certificado->expiration_date ? strtotime($certificado->expiration_date) : false;

        return [
            'archivo_existe' => is_file($certificado->path),
            'vence' => $vence ? date('Y-m-d', $vence) : null,
            'vencido' => $vence ? $vence < time() : null,
        ];
    }

    private function software($software): ?array
    {
        if (!$software) {
            return null;
        }

        return [
            'facturacion' => [
                'software_id' => $software->identifier,
                'pin_guardado' => !empty($software->pin),
                'test_set_id' => $software->test_set_id,
                'url' => $software->url,
            ],
            'nomina' => [
                'software_id' => $software->identifier_payroll,
                'pin_guardado' => !empty($software->pin_payroll),
                'url' => $software->url_payroll,
            ],
            'documentos_equivalentes' => [
                'software_id' => $software->identifier_eqdocs,
                'pin_guardado' => !empty($software->pin_eqdocs),
                'url' => $software->url_eqdocs,
            ],
        ];
    }

    private function ambiente($id): ?string
    {
        return [1 => 'produccion', 2 => 'habilitacion'][(int) $id] ?? null;
    }

    private function catalogo($registro): ?array
    {
        return $registro ? ['codigo' => $registro->code, 'nombre' => $registro->name] : null;
    }
}
