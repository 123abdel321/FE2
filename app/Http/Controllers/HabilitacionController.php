<?php

namespace App\Http\Controllers;

use App\Company;
use App\Department;
use App\Municipality;
use App\Services\HabilitacionService;
use App\TypeDocumentIdentification;
use App\TypeLiability;
use App\TypeOrganization;
use App\TypeRegime;
use Exception;
use Illuminate\Http\Request;

class HabilitacionController extends Controller
{
    public function __construct(private HabilitacionService $service)
    {
    }

    public function index()
    {
        $empresas = Company::with(['user', 'software', 'certificate'])
            ->orderByDesc('id')
            ->paginate(25);

        return view('habilitacion.index', compact('empresas'));
    }

    public function create()
    {
        $departamentos = Department::where('country_id', 46)->pluck('id');

        return view('habilitacion.create', [
            'tiposDocumento' => TypeDocumentIdentification::orderBy('name')->get(),
            'organizaciones' => TypeOrganization::all(),
            'regimenes' => TypeRegime::all(),
            'responsabilidades' => TypeLiability::orderBy('name')->get(),
            'municipios' => Municipality::whereIn('department_id', $departamentos)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'nit' => 'required|numeric|digits_between:1,15|unique:companies,identification_number',
            'dv' => 'required|numeric|digits:1|dian_dv:' . $request->nit,
            'business_name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'type_document_identification_id' => 'required|exists:type_document_identifications,id',
            'type_organization_id' => 'required|exists:type_organizations,id',
            'type_regime_id' => 'required|exists:type_regimes,id',
            'type_liability_id' => 'required|exists:type_liabilities,id',
            'municipality_id' => 'required|exists:municipalities,id',
            'merchant_registration' => 'required|string|max:255',
            'address' => 'required|string|max:255',
            'phone' => 'required|numeric|digits_between:7,10',
        ], [
            'nit.unique' => 'Ya existe una empresa con este NIT.',
            'email.unique' => 'Ese correo ya está registrado en otra empresa.',
            'dv.dian_dv' => 'El dígito de verificación no corresponde al NIT.',
        ]);

        $company = $this->service->crearEmpresa($data);

        return redirect()->route('habilitacion.show', $company)
            ->with('ok', 'Empresa creada. Sigue con el certificado.');
    }

    public function show(Company $company)
    {
        $company->load(['user', 'software', 'certificate']);

        return view('habilitacion.show', [
            'company' => $company,
            'estado' => $this->service->estado($company),
        ]);
    }

    public function certificado(Request $request, Company $company)
    {
        $request->validate([
            'certificado' => 'required|file|max:2048',
            'password' => 'required|string',
        ]);

        try {
            $this->service->guardarCertificado($company, $request->file('certificado'), $request->password);
        } catch (Exception $e) {
            return back()->withErrors(['certificado' => $e->getMessage()]);
        }

        return back()->with('ok', 'Certificado guardado.');
    }

    public function dian(Request $request, Company $company)
    {
        $data = $request->validate([
            'software_id' => 'required|uuid',
            'pin' => 'required|digits_between:3,10',
            'test_set_id' => 'required|uuid',
        ], [
            'software_id.uuid' => 'El SoftwareID debe tener el formato que muestra la DIAN (xxxxxxxx-xxxx-...).',
            'test_set_id.uuid' => 'El TestSetId debe tener el formato que muestra la DIAN (xxxxxxxx-xxxx-...).',
        ]);

        try {
            $this->service->configurarHabilitacion($company, $data['software_id'], $data['pin'], $data['test_set_id']);
        } catch (Exception $e) {
            return back()->withErrors(['software_id' => $e->getMessage()]);
        }

        return back()->with('ok', 'Software, ambiente de pruebas y resoluciones de prueba configurados.');
    }
}
