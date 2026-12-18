@extends('layouts.app')

@php
    $campoSelect = function ($name, $label, $opciones, $default = null) {
        return compact('name', 'label', 'opciones', 'default');
    };
    $selects = [
        $campoSelect('type_document_identification_id', 'Tipo de documento', $tiposDocumento, 6),
        $campoSelect('type_organization_id', 'Tipo de organización', $organizaciones),
        $campoSelect('type_regime_id', 'Régimen', $regimenes),
        $campoSelect('type_liability_id', 'Responsabilidad fiscal', $responsabilidades),
        $campoSelect('municipality_id', 'Municipio', $municipios),
    ];
@endphp

@section('content')
<div class="card">
    <div class="card-header">
        <h4 class="mb-0">Paso 1 · Datos de la empresa</h4>
        <small class="text-muted">Como aparecen en el RUT.</small>
    </div>
    <div class="card-body">
        @if($errors->any())
            <div class="alert alert-danger">
                <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <form method="POST" action="{{ route('habilitacion.store') }}">
            @csrf
            <div class="row">
                <div class="form-group col-md-4">
                    <label>NIT (sin DV)</label>
                    <input name="nit" value="{{ old('nit') }}" class="form-control" required inputmode="numeric">
                </div>
                <div class="form-group col-md-1">
                    <label>DV</label>
                    <input name="dv" value="{{ old('dv') }}" class="form-control" required maxlength="1">
                </div>
                <div class="form-group col-md-7">
                    <label>Razón social</label>
                    <input name="business_name" value="{{ old('business_name') }}" class="form-control" required>
                </div>
                <div class="form-group col-md-6">
                    <label>Correo de la empresa</label>
                    <input type="email" name="email" value="{{ old('email') }}" class="form-control" required>
                </div>
                <div class="form-group col-md-3">
                    <label>Teléfono</label>
                    <input name="phone" value="{{ old('phone') }}" class="form-control" required inputmode="numeric">
                </div>
                <div class="form-group col-md-3">
                    <label>Matrícula mercantil</label>
                    <input name="merchant_registration" value="{{ old('merchant_registration', '0000000-00') }}" class="form-control" required>
                </div>
                <div class="form-group col-md-12">
                    <label>Dirección</label>
                    <input name="address" value="{{ old('address') }}" class="form-control" required>
                </div>

                @foreach($selects as $s)
                    <div class="form-group col-md-6">
                        <label>{{ $s['label'] }}</label>
                        <select name="{{ $s['name'] }}" class="form-control" required>
                            <option value="">Selecciona…</option>
                            @foreach($s['opciones'] as $o)
                                <option value="{{ $o->id }}" @selected(old($s['name'], $s['default']) == $o->id)>{{ $o->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
            </div>

            <button class="btn btn-primary">Crear empresa</button>
            <a href="{{ route('habilitacion.index') }}" class="btn btn-link">Cancelar</a>
        </form>
    </div>
</div>
@endsection
