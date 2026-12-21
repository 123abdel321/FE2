<?php

return [

    /*
    | Token para las rutas de administración del API (crear/actualizar/borrar
    | empresas, planes y administradores). Se envía como
    | "Authorization: Bearer <token>" o en la cabecera "X-Admin-Token".
    | Si está vacío, esas rutas responden 403.
    */
    'admin_token' => env('APIDIAN_ADMIN_TOKEN'),

    /*
    | Ruta del comando openssl que convierte los certificados .p12 con cifrado
    | antiguo. Vacío = usa el "openssl" del sistema.
    */
    'openssl_bin' => env('OPENSSL_BIN'),

    /*
    | Nombre con el que se registra el software propio de cada empresa en el
    | portal de habilitación de la DIAN.
    */
    'software_name' => env('APIDIAN_SOFTWARE_NAME', 'PortafolioERP'),

    /*
    | Correos (separados por coma) de los usuarios que pueden entrar al panel
    | web. Las empresas también son usuarios, así que sin esta lista cualquiera
    | de ellas vería los tokens de las demás.
    */
    /*
    | NIT (sin dígito de verificación) de la empresa con cuyo certificado se
    | consultan adquirientes en la DIAN desde la ruta de administración
    | /consult/acquirer-admin. Es la de PortafolioERP.
    */
    'consulta_nit' => env('APIDIAN_CONSULTA_NIT'),

    'panel_admins' => array_values(array_filter(array_map(
        fn ($email) => strtolower(trim($email)),
        explode(',', (string) env('APIDIAN_PANEL_ADMINS', ''))
    ))),

];
