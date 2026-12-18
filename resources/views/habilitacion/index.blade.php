@extends('layouts.app')

@section('content')
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h4 class="mb-0">Habilitación DIAN</h4>
        <a href="{{ route('habilitacion.create') }}" class="btn btn-primary">Nueva empresa</a>
    </div>
    <div class="card-body">
        <table class="table table-sm table-hover">
            <thead>
                <tr>
                    <th>NIT</th>
                    <th>Empresa</th>
                    <th>Ambiente</th>
                    <th>Certificado</th>
                    <th>Software</th>
                    <th>TestSetId</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($empresas as $empresa)
                    <tr>
                        <td>{{ $empresa->identification_number }}-{{ $empresa->dv }}</td>
                        <td>{{ optional($empresa->user)->name }}</td>
                        <td>{{ $empresa->type_environment_id == 1 ? 'Producción' : 'Habilitación' }}</td>
                        <td>{!! $empresa->certificate ? '<span class="text-success">Sí</span>' : '<span class="text-danger">No</span>' !!}</td>
                        <td>{!! optional($empresa->software)->identifier ? '<span class="text-success">Sí</span>' : '<span class="text-danger">No</span>' !!}</td>
                        <td>{!! optional($empresa->software)->test_set_id ? '<span class="text-success">Sí</span>' : '<span class="text-muted">—</span>' !!}</td>
                        <td><a href="{{ route('habilitacion.show', $empresa) }}">Configurar</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted">No hay empresas.</td></tr>
                @endforelse
            </tbody>
        </table>
        {{ $empresas->links() }}
    </div>
</div>
@endsection
