<?php

namespace App\Console\Commands;

use App\Company;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class RotarTokenEmpresa extends Command
{
    protected $signature = 'apidian:rotar-token
                            {nit? : NIT de la empresa a la que se le cambia el token}
                            {--inseguros : Solo lista las empresas cuyo token se calcula con el NIT}';

    protected $description = 'Cambia el api_token de una empresa por uno aleatorio, o lista los tokens inseguros';

    public function handle()
    {
        if ($this->option('inseguros')) {
            return $this->listarInseguros();
        }

        $nit = $this->argument('nit');
        if (!$nit) {
            $this->error('Indica el NIT, o usa --inseguros para ver cuáles hay que cambiar.');
            return 1;
        }

        $company = Company::where('identification_number', $nit)->first();
        if (!$company || !$company->user) {
            $this->error("No existe una empresa con NIT {$nit}.");
            return 1;
        }

        if (!$this->confirm("El token actual de {$company->user->name} dejará de funcionar. ¿Continuar?")) {
            return 0;
        }

        $token = Str::random(80);
        $company->user->forceFill(['api_token' => $token])->save();

        $this->info('Token nuevo (actualízalo en el sistema que factura por esta empresa):');
        $this->line($token);

        return 0;
    }

    private function listarInseguros()
    {
        $filas = Company::with('user')->get()
            ->filter(fn ($c) => $c->user && hash_equals(hash('sha256', (string) $c->identification_number), (string) $c->user->api_token))
            ->map(fn ($c) => [$c->identification_number, $c->user->name, $c->user->email]);

        if ($filas->isEmpty()) {
            $this->info('Ninguna empresa tiene un token calculado con el NIT.');
            return 0;
        }

        $this->table(['NIT', 'Empresa', 'Correo'], $filas->values()->all());
        $this->warn("{$filas->count()} empresas con token inseguro. Cámbialo con: php artisan apidian:rotar-token <nit>");

        return 0;
    }
}
