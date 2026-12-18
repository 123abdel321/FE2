@extends('layouts.app')

@php
    $pasos = [
        'empresa' => 'Empresa creada',
        'certificado' => 'Certificado digital',
        'software' => 'SoftwareID y PIN',
        'test_set_id' => 'TestSetId',
        'resoluciones' => 'Resoluciones de prueba',
    ];
    $software = $company->software;
@endphp

@section('content')
<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center">
        <div>
            <h4 class="mb-0">{{ optional($company->user)->name }}</h4>
            <small class="text-muted">NIT {{ $company->identification_number }}-{{ $company->dv }} · {{ $company->type_environment_id == 1 ? 'Producción' : 'Habilitación' }}</small>
        </div>
        <a href="{{ route('habilitacion.index') }}" class="btn btn-link">Volver</a>
    </div>
    <div class="card-body">
        @if(session('ok'))
            <div class="alert alert-success">{{ session('ok') }}</div>
        @endif
        @if($errors->any())
            <div class="alert alert-danger">
                <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <ul class="list-inline mb-0">
            @foreach($pasos as $clave => $nombre)
                <li class="list-inline-item mr-3">
                    @if($estado[$clave])
                        <i class="fas fa-check-circle text-success"></i>
                    @else
                        <i class="far fa-circle text-muted"></i>
                    @endif
                    {{ $nombre }}
                </li>
            @endforeach
        </ul>
    </div>
</div>

{{-- Paso 2: certificado --}}
<div class="card mb-3">
    <div class="card-header"><h5 class="mb-0">Paso 2 · Certificado digital (.p12)</h5></div>
    <div class="card-body">
        @if($company->certificate)
            <p class="text-success mb-2">
                Cargado. Vence el {{ \Carbon\Carbon::parse($company->certificate->expiration_date)->format('d/m/Y') }}.
                Puedes reemplazarlo:
            </p>
        @endif
        <form method="POST" action="{{ route('habilitacion.certificado', $company) }}" enctype="multipart/form-data" class="form-inline">
            @csrf
            <input type="file" name="certificado" accept=".p12,.pfx" class="form-control mr-2 mb-2" required>
            <input type="password" name="password" placeholder="Contraseña del certificado" class="form-control mr-2 mb-2" required autocomplete="off">
            <button class="btn btn-primary mb-2">Guardar certificado</button>
        </form>
    </div>
</div>

{{-- Paso 3: enlace de acceso a la DIAN (no se envía al servidor) --}}
<div class="card mb-3">
    <div class="card-header"><h5 class="mb-0">Paso 3 · Entrar a la DIAN</h5></div>
    <div class="card-body">
        <ol class="mb-3">
            <li>
                Pide el token en
                <a href="https://catalogo-vpfe-hab.dian.gov.co/User/Login" target="_blank" rel="noopener noreferrer">catalogo-vpfe-hab.dian.gov.co</a>
                con los datos del representante legal. El correo llega al email del RUT y el enlace dura 60 minutos.
            </li>
            <li>Copia el enlace del botón "Ingrese aquí" (clic derecho → Copiar vínculo), o copia el correo completo, y pégalo aquí.</li>
        </ol>

        <textarea id="dian-correo" rows="3" class="form-control mb-2" placeholder="Pega aquí el enlace o el correo de la DIAN" autocomplete="off"></textarea>
        <button type="button" id="dian-abrir" class="btn btn-success">Abrir portal DIAN</button>
        <span id="dian-mensaje" class="ml-2"></span>

        <p class="text-muted small mt-2 mb-0">
            El enlace no se envía al servidor ni se guarda: solo se abre en una pestaña nueva y se borra de este campo.
        </p>

        <div class="alert alert-info mt-3 mb-0">
            <strong>En el portal de la DIAN:</strong> configura el modo de operación como lo haces hoy y anota
            el <strong>SoftwareID</strong>, el <strong>PIN</strong> que definiste y el <strong>TestSetId</strong>
            que aparece en el detalle del set de pruebas. Con eso sigue el paso 4.
        </div>
    </div>
</div>

{{-- Paso 4: datos que entrega la DIAN --}}
<div class="card mb-3">
    <div class="card-header"><h5 class="mb-0">Paso 4 · Datos de la DIAN</h5></div>
    <div class="card-body">
        <form method="POST" action="{{ route('habilitacion.dian', $company) }}">
            @csrf
            <div class="row">
                <div class="form-group col-md-5">
                    <label>SoftwareID</label>
                    <input name="software_id" value="{{ old('software_id', optional($software)->identifier) }}" class="form-control" required placeholder="xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx">
                </div>
                <div class="form-group col-md-2">
                    <label>PIN</label>
                    <input name="pin" value="{{ old('pin', optional($software)->pin) }}" class="form-control" required inputmode="numeric">
                </div>
                <div class="form-group col-md-5">
                    <label>TestSetId</label>
                    <input name="test_set_id" value="{{ old('test_set_id', optional($software)->test_set_id) }}" class="form-control" required placeholder="xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx">
                </div>
            </div>
            <p class="text-muted small">
                Al guardar se configuran: el software con la URL de habilitación, el ambiente de pruebas y las
                resoluciones de prueba (factura SETP 990000000–995000000, nota crédito NC y nota débito ND).
            </p>
            <button class="btn btn-primary">Guardar y configurar</button>
        </form>
    </div>
</div>

{{-- Datos para el sistema que factura --}}
<div class="card mb-3">
    <div class="card-header"><h5 class="mb-0">Conexión del sistema de facturación</h5></div>
    <div class="card-body">
        <details>
            <summary>Ver token del API de esta empresa</summary>
            <code class="d-block mt-2" style="word-break: break-all">{{ optional($company->user)->api_token }}</code>
        </details>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var HOSTS = {
        'catalogo-vpfe-hab.dian.gov.co': 'habilitación',
        'catalogo-vpfe.dian.gov.co': 'producción'
    };
    var PATRON = /https:\/\/catalogo-vpfe(?:-hab)?\.dian\.gov\.co\/User\/AuthToken\?[^"'<>\s]+/i;

    function decodificarHtml(texto) {
        var t = document.createElement('textarea');
        t.innerHTML = texto;
        return t.value;
    }

    // Saca el enlace de un texto, de un HTML pegado o de un enlace protegido de Outlook.
    function extraerEnlace(texto) {
        var candidatos = [texto, decodificarHtml(texto)];
        try { candidatos.push(decodeURIComponent(decodificarHtml(texto))); } catch (e) {}

        for (var i = 0; i < candidatos.length; i++) {
            var m = candidatos[i].match(PATRON);
            if (!m) continue;
            try {
                var url = new URL(m[0]);
                if (HOSTS[url.hostname] && url.pathname === '/User/AuthToken' && url.searchParams.get('token')) {
                    return url;
                }
            } catch (e) {}
        }
        return null;
    }

    var campo = document.getElementById('dian-correo');
    var mensaje = document.getElementById('dian-mensaje');

    document.getElementById('dian-abrir').addEventListener('click', function () {
        var url = extraerEnlace(campo.value);
        if (!url) {
            mensaje.className = 'ml-2 text-danger';
            mensaje.textContent = 'No encontré un enlace de acceso de la DIAN en lo que pegaste.';
            return;
        }
        window.open(url.href, '_blank', 'noopener,noreferrer');
        campo.value = '';
        mensaje.className = 'ml-2 text-success';
        mensaje.textContent = 'Portal de ' + HOSTS[url.hostname] + ' abierto en otra pestaña.';
    });
})();
</script>
@endpush
