<?php

namespace App\Http\Controllers\Api;

use App\Company;
use App\Http\Controllers\Controller;
use App\Services\GetAcquirerService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class DianConsultController extends Controller
{
    /** Consulta con el certificado de la empresa dueña del token. */
    public function getAcquirer(Request $request)
    {
        return $this->consultar($request, auth()->user()->company);
    }

    /**
     * Consulta con el certificado de la empresa de APIDIAN_CONSULTA_NIT (PortafolioERP).
     * Ruta de administración: la usa PortafolioERP para validar nits de empresas que aún no tienen conexión propia.
     */
    public function getAcquirerAdmin(Request $request)
    {
        $nit = (string) config('apidian.consulta_nit');
        if ($nit === '') {
            return response()->json([
                'success' => false,
                'message' => 'Falta APIDIAN_CONSULTA_NIT: la empresa con la que se consulta en la DIAN.',
            ], 422);
        }

        return $this->consultar($request, Company::where('identification_number', $nit)->first());
    }

    private function consultar(Request $request, ?Company $company)
    {
        $request->validate([
            'identification_type' => 'required|string|in:11,12,13,21,22,31,41,42,47,48,50,91',
            'identification_number' => 'required|string|max:20',
        ]);

        if (
            !$company ||
            !$company->certificate ||
            !$company->certificate->path
        ) {
            return response()->json([
                'success' => false,
                'message' => 'La empresa no tiene un certificado digital cargado.',
            ], 422);
        }

        $cacheKey = sprintf(
            'dian:acquirer:%s:%s:%s',
            $company->id,
            $request->identification_type,
            $request->identification_number
        );

        try {
            $data = Cache::remember(
                $cacheKey,
                now()->addDay(),
                function () use ($request, $company) {
                    $service = new GetAcquirerService(
                        $company->certificate->path,
                        $company->certificate->password
                    );

                    return $service->consult(
                        $request->identification_type,
                        $request->identification_number
                    );
                }
            );

            return response()->json([
                'success' => true,
                'data' => $data,
                'message' => 'Consulta realizada correctamente.',
            ]);

        } catch (\Throwable $e) {

            Log::error('Error consultando GetAcquirer DIAN', [
                'company_id' => $company->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'No se pudo consultar el adquiriente: ' .
                    $e->getMessage(),
            ], 422);
        }
    }
}
