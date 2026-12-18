<?php

namespace App\Services;

use App\Company;
use App\User;
use Exception;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Configura una empresa para el ambiente de habilitación de la DIAN.
 * Hace lo mismo que los endpoints /config/* del API, pero sin depender
 * del usuario autenticado, para usarlo desde el panel.
 */
class HabilitacionService
{
    const URL_HABILITACION = 'https://vpfe-hab.dian.gov.co/WcfDianCustomerServices.svc';
    const AMBIENTE_HABILITACION = 2;

    /** Resoluciones que la DIAN usa para el set de pruebas de facturación. */
    const RESOLUCIONES_PRUEBA = [
        [
            'type_document_id' => 1, // Factura de venta
            'prefix' => 'SETP',
            'resolution' => '18760000001',
            'resolution_date' => '2019-01-19',
            'technical_key' => 'fc8eac422eba16e22ffd8c6f94b3f40a6e38162c',
            'from' => 990000000,
            'to' => 995000000,
            'date_from' => '2019-01-19',
            'date_to' => '2030-01-19',
        ],
        ['type_document_id' => 4, 'prefix' => 'NC', 'from' => 1, 'to' => 99999999], // Nota crédito
        ['type_document_id' => 5, 'prefix' => 'ND', 'from' => 1, 'to' => 99999999], // Nota débito
    ];

    public function crearEmpresa(array $data): Company
    {
        return DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['business_name'],
                'email' => $data['email'],
                'password' => bcrypt(Str::random(40)),
            ]);
            $user->api_token = Str::random(80);
            $user->save();

            return $user->company()->create([
                'identification_number' => $data['nit'],
                'dv' => $data['dv'],
                'language_id' => 79,
                'tax_id' => 1,
                'type_environment_id' => self::AMBIENTE_HABILITACION,
                'payroll_type_environment_id' => self::AMBIENTE_HABILITACION,
                'eqdocs_type_environment_id' => self::AMBIENTE_HABILITACION,
                'type_operation_id' => 10,
                'type_document_identification_id' => $data['type_document_identification_id'],
                'country_id' => 46,
                'type_currency_id' => 35,
                'type_organization_id' => $data['type_organization_id'],
                'type_regime_id' => $data['type_regime_id'],
                'type_liability_id' => $data['type_liability_id'],
                'municipality_id' => $data['municipality_id'],
                'merchant_registration' => $data['merchant_registration'],
                'address' => $data['address'],
                'phone' => $data['phone'],
                'type_plan_id' => 0,
                'type_plan2_id' => 0,
                'type_plan3_id' => 0,
                'type_plan4_id' => 0,
                'state' => 1,
            ]);
        });
    }

    public function guardarCertificado(Company $company, UploadedFile $archivo, string $password): void
    {
        $binario = file_get_contents($archivo->getRealPath());

        $binario = app(CertificadoP12::class)->normalizar($binario, $password);
        openssl_pkcs12_read($binario, $datos, $password);

        $x509 = openssl_x509_parse(openssl_x509_read($datos['cert']));
        $vence = $x509['validTo_time_t'];
        if ($vence < time()) {
            throw new Exception('El certificado venció el ' . date('d/m/Y', $vence) . '.');
        }

        $nombre = "{$company->identification_number}{$company->dv}.p12";

        DB::transaction(function () use ($company, $binario, $password, $nombre, $vence) {
            $company->certificate()->delete();
            Storage::put("certificates/{$nombre}", $binario);
            $company->certificate()->create([
                'name' => $nombre,
                'password' => $password,
                'expiration_date' => date('Y/m/d H:i:s', $vence),
            ]);
        });
    }

    /**
     * Guarda los datos que entrega el portal de la DIAN y deja la empresa
     * lista para enviar el set de pruebas.
     */
    public function configurarHabilitacion(Company $company, string $softwareId, string $pin, string $testSetId): void
    {
        $this->exigirHabilitacion($company);

        DB::transaction(function () use ($company, $softwareId, $pin, $testSetId) {
            $company->software()->updateOrCreate([], [
                'identifier' => $softwareId,
                'pin' => $pin,
                'test_set_id' => $testSetId,
                'url' => self::URL_HABILITACION,
                'identifier_payroll' => $company->software->identifier_payroll ?? '',
                'pin_payroll' => $company->software->pin_payroll ?? '',
                'url_payroll' => self::URL_HABILITACION,
                'identifier_eqdocs' => $company->software->identifier_eqdocs ?? '',
                'pin_eqdocs' => $company->software->pin_eqdocs ?? '',
                'url_eqdocs' => self::URL_HABILITACION,
            ]);

            $company->update(['type_environment_id' => self::AMBIENTE_HABILITACION]);

            foreach (self::RESOLUCIONES_PRUEBA as $resolucion) {
                $company->resolutions()->updateOrCreate(
                    ['type_document_id' => $resolucion['type_document_id'], 'prefix' => $resolucion['prefix']],
                    $resolucion
                );
            }
        });
    }

    public function exigirHabilitacion(Company $company): void
    {
        if ($company->type_environment_id == 1) {
            throw new Exception('La empresa ya está en producción: no se puede volver a configurar como habilitación.');
        }
    }

    /** Estado de cada paso, para mostrar el avance en el panel. */
    public function estado(Company $company): array
    {
        $software = $company->software;

        return [
            'empresa' => true,
            'certificado' => (bool) $company->certificate,
            'software' => $software && $software->identifier !== '' && $software->pin !== '',
            'test_set_id' => $software && !empty($software->test_set_id),
            'resoluciones' => $company->resolutions()->where('prefix', 'SETP')->exists(),
        ];
    }
}
