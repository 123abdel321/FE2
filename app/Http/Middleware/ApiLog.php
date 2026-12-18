<?php

namespace App\Http\Middleware;

use Closure;
use App\Log;

class ApiLog
{
    /**
     * Handle an incoming request.
     *
     * @param \Illuminate\Http\Request $request
     * @param \Closure                 $next
     *
     * @return mixed
     */
    /** Campos que nunca se guardan en el log (certificados, claves, enlace de acceso a la DIAN). */
    const OCULTOS = ['password', 'certificate', 'mail_password', 'pin', 'pinpayroll', 'pineqdocs', 'enlace', 'texto'];

    public function handle($request, Closure $next)
    {
        Log::create([
            'payload' => [
                'body' => $this->ocultar($request->toArray()),
                'uri' => $request->getRequestUri(),
            ],
            'user_id' => optional(auth()->user())->id,
        ]);

        return $next($request);
    }

    private function ocultar(array $datos): array
    {
        foreach ($datos as $clave => $valor) {
            if (is_array($valor)) {
                $datos[$clave] = $this->ocultar($valor);
            } elseif (in_array(strtolower((string) $clave), self::OCULTOS, true)) {
                $datos[$clave] = '***';
            }
        }

        return $datos;
    }
}
