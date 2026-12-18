<?php

namespace App\Http\Controllers\Api;

use App\Company;
use App\Http\Controllers\Controller;
use App\Municipality;
use App\TypeDocumentIdentification;
use App\TypeLiability;
use App\TypeOrganization;
use App\TypeRegime;
use App\Services\DianEnlaceExtractor;
use App\Services\DianSoftwareRegistrador;
use App\Services\HabilitacionService;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Habilitación ante la DIAN para la empresa dueña del token (consumido por PortafolioERP).
 */
class HabilitacionController extends Controller
{
    public function __construct(private HabilitacionService $service)
    {
    }

    /**
     * Crea la empresa con códigos DIAN (no IDs internos de Fe2) y devuelve su token.
     * Ruta de administración: requiere APIDIAN_ADMIN_TOKEN.
     */
    public function crearEmpresa(Request $request)
    {
        $data = $request->validate([
            'nit' => 'required|numeric|digits_between:1,15',
            'dv' => 'required|numeric|digits:1|dian_dv:' . $request->nit,
            'business_name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'phone' => 'required|numeric|digits_between:7,10',
            'address' => 'required|string|max:255',
            'merchant_registration' => 'nullable|string|max:255',
            'tipo_documento' => 'required|exists:type_document_identifications,code',
            'tipo_organizacion' => 'required|exists:type_organizations,code',
            'regimen' => 'required|exists:type_regimes,code',
            'responsabilidad' => 'required|exists:type_liabilities,code',
            'municipio' => 'required|exists:municipalities,code',
        ], [
            'email.unique' => 'Ese correo ya está registrado en otra empresa de Fe2.',
            'dv.dian_dv' => 'El dígito de verificación no corresponde al NIT.',
        ]);

        if (Company::where('identification_number', $data['nit'])->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'La empresa ya existe en Fe2. Pide su token al administrador.',
            ], 409);
        }

        $company = $this->service->crearEmpresa([
            'nit' => $data['nit'],
            'dv' => $data['dv'],
            'business_name' => $data['business_name'],
            'email' => $data['email'],
            'phone' => $data['phone'],
            'address' => $data['address'],
            'merchant_registration' => ($data['merchant_registration'] ?? null) ?: '0000000-00',
            'type_document_identification_id' => TypeDocumentIdentification::where('code', $data['tipo_documento'])->value('id'),
            'type_organization_id' => TypeOrganization::where('code', $data['tipo_organizacion'])->value('id'),
            'type_regime_id' => TypeRegime::where('code', $data['regimen'])->value('id'),
            'type_liability_id' => TypeLiability::where('code', $data['responsabilidad'])->value('id'),
            'municipality_id' => Municipality::where('code', $data['municipio'])->value('id'),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Empresa creada en Fe2.',
            'token' => $company->user->api_token,
        ], 201);
    }

    /** Recibe el enlace o el correo de la DIAN y devuelve el enlace para abrir el portal. No lo guarda. */
    public function enlace(Request $request, DianEnlaceExtractor $extractor)
    {
        $request->validate(['texto' => 'required|string|max:200000']);

        $resultado = $extractor->extraer($request->texto);

        if (!$resultado) {
            return response()->json([
                'success' => false,
                'message' => 'No se encontró un enlace de acceso de la DIAN en el texto enviado.',
            ], 422);
        }

        return [
            'success' => true,
            'enlace' => $resultado['enlace'],
            'ambiente' => $resultado['ambiente'],
            'message' => 'El enlace vence 60 minutos después de que la DIAN envió el correo.',
        ];
    }

    /**
     * Entra al portal con el enlace, registra el software propio (o usa el que ya existe)
     * y deja la empresa configurada. Necesita la autorización del cliente.
     */
    public function automatica(Request $request, DianSoftwareRegistrador $registrador)
    {
        $request->validate([
            'texto' => 'required|string|max:200000',
            'autorizo' => 'required|accepted',
        ], ['autorizo.*' => 'Falta la autorización para registrar el software en la DIAN.']);

        $company = auth()->user()->company;
        $bloqueo = Cache::lock("habilitacion-dian-{$company->id}", 300);
        if (!$bloqueo->get()) {
            return response()->json(['success' => false, 'message' => 'Ya hay una configuración en curso para esta empresa. Espera un momento.'], 409);
        }

        // El portal de la DIAN es lento y son varias páginas.
        set_time_limit(280);

        try {
            $this->service->exigirHabilitacion($company);
            $software = $registrador->obtener(
                $request->texto,
                (string) $company->identification_number,
                $company->software->identifier ?? null
            );
            $this->service->configurarHabilitacion($company, $software['software_id'], $software['pin'], $software['test_set_id']);
        } catch (\Illuminate\Database\QueryException $e) {
            throw $e; // su mensaje trae el SQL con el PIN: no se le muestra al cliente
        } catch (Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } finally {
            $bloqueo->release();
        }

        return [
            'success' => true,
            'message' => ($software['creado'] ? 'Software registrado en la DIAN y empresa configurada.' : 'Se usó el software que ya estaba registrado en la DIAN.')
                . ($software['aprobado'] ? ' Ese software ya tiene aprobado el set de pruebas.' : ''),
            'software_id' => $software['software_id'],
            'test_set_id' => $software['test_set_id'],
            'creado' => $software['creado'],
            'aprobado' => $software['aprobado'],
            'estado' => $this->datosEstado($company->fresh()),
        ];
    }

    /** Guarda SoftwareID, PIN y TestSetId y deja la empresa lista para el set de pruebas. */
    public function configurar(Request $request)
    {
        $data = $request->validate([
            'software_id' => 'required|uuid',
            'pin' => 'required|digits_between:3,10',
            'test_set_id' => 'required|uuid',
        ]);

        $company = auth()->user()->company;

        try {
            $this->service->configurarHabilitacion($company, $data['software_id'], $data['pin'], $data['test_set_id']);
        } catch (Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 409);
        }

        return [
            'success' => true,
            'message' => 'Software, ambiente de pruebas y resoluciones de prueba configurados.',
            'estado' => $this->datosEstado($company->fresh()),
        ];
    }

    public function estado()
    {
        return [
            'success' => true,
            'estado' => $this->datosEstado(auth()->user()->company),
        ];
    }

    private function datosEstado($company): array
    {
        $software = $company->software;
        $certificado = $company->certificate;

        return [
            'ambiente' => $company->type_environment_id == 1 ? 'produccion' : 'habilitacion',
            'pasos' => $this->service->estado($company),
            'certificado_vence' => $certificado ? date('Y-m-d', strtotime($certificado->expiration_date)) : null,
            'software_id' => $software->identifier ?? null,
            'test_set_id' => $software->test_set_id ?? null,
        ];
    }
}
