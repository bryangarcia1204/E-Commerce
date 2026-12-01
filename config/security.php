<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Content-Security-Policy
    |--------------------------------------------------------------------------
    | CSP_MODE: enforce (bloquea) | report-only (solo informa) | off.
    | Por defecto "enforce" en producción y "off" en local para no estorbar
    | al servidor de Vite (HMR usa otro puerto).
    | CSP_EXTRA_SCRIPT / CSP_EXTRA_CONNECT / CSP_EXTRA_IMG / CSP_EXTRA_FRAME:
    | orígenes extra separados por espacios (p. ej. el dominio del proveedor
    | de anuncios definido en ADS_SCRIPT).
    | Nota: Alpine.js (build estándar) necesita 'unsafe-eval'; migrar a
    | @alpinejs/csp permitiría retirarlo.
    */
    'csp' => [
        'mode' => env('CSP_MODE', env('APP_ENV') === 'production' ? 'enforce' : 'off'),

        'script_extra' => env('CSP_EXTRA_SCRIPT', ''),
        'connect_extra' => env('CSP_EXTRA_CONNECT', ''),
        'img_extra' => env('CSP_EXTRA_IMG', ''),
        'frame_extra' => env('CSP_EXTRA_FRAME', ''),
    ],

];
