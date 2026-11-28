<?php

namespace App\Http;

use App\Models\Aula\Codigo;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class EvaluacionCodigo
{
    public static function version(Codigo $codigo): string
    {
        return hash('sha256', json_encode([$codigo->contenido_codigo, $codigo->formato, $codigo->traza_json], JSON_THROW_ON_ERROR));
    }

    /** @return list<int> */
    private function pasosEvaluables(array $traza): array
    {
        if (($traza['versionFormato'] ?? null) !== '1.0' || ! is_array($traza['@graph'] ?? null)) {
            return [];
        }

        $pasos = [];
        foreach ($traza['@graph'] as $evento) {
            if (! is_array($evento) || ! is_int($evento['numeroPaso'] ?? null)) {
                continue;
            }

            $modifica = array_key_exists('modifica', $evento);
            $valor = $evento['modifica']['valorNuevo'] ?? null;
            $enteroSeguro = (is_int($valor) || is_float($valor))
                && floor((float) $valor) === (float) $valor && abs($valor) <= 9007199254740991;
            if (($modifica && $enteroSeguro) || (! $modifica && isset($evento['evalua']) && is_bool($evento['resultado'] ?? null))) {
                $pasos[] = $evento['numeroPaso'];
            }
        }

        return $pasos;
    }

    private function clave(Codigo $codigo, string $intento, string $version): string
    {
        return "evaluacion-codigo:{$codigo->getKey()}:{$codigo->id_usuario}:{$version}:{$intento}";
    }

    /** @param Closure(): array{numeroPaso: int, correcto: bool, valorEsperado: int|bool, tipoError: ?string, mensaje: string} $validar */
    public function registrar(Codigo $codigo, array $traza, int $paso, string $intento, Closure $validar): array
    {
        if (! in_array($paso, $this->pasosEvaluables($traza), true)) {
            throw ValidationException::withMessages(['numeroPaso' => 'Este paso no forma parte de la evaluación.']);
        }

        $clave = $this->clave($codigo, $intento, self::version($codigo));
        $segundos = max(30, (int) config('services.motor_semantico.timeout', 10) + 10);
        $resultado = Cache::lock($clave.':lock', $segundos)->get(function () use ($clave, $paso, $validar): array {
            $resultado = $validar();
            $primerosIntentos = Cache::get($clave, []);
            if (! array_key_exists($paso, $primerosIntentos)) {
                $primerosIntentos[$paso] = $resultado['correcto'];
                Cache::put($clave, $primerosIntentos, now()->addHours(2));
            }

            return $resultado;
        });

        abort_if($resultado === false, 409, 'Ya se está procesando una respuesta de este recorrido. Vuelve a intentarlo.');

        return $resultado;
    }

    /** @return array{aciertos: int, total: int} */
    public function finalizar(Codigo $codigo, string $intento, string $huellaTraza): array
    {
        $version = self::version($codigo);
        $clave = $this->clave($codigo, $intento, $version);
        $resumen = Cache::lock($clave.':lock', 30)->get(function () use ($codigo, $intento, $huellaTraza, $version, $clave): array {
            $resumen = DB::transaction(function () use ($codigo, $intento, $huellaTraza, $version, $clave): array {
                $actual = Codigo::query()->lockForUpdate()->findOrFail($codigo->getKey());
                Gate::authorize('update', $actual);
                $traza = $actual->traza_json;
                abort_unless(is_array($traza)
                    && hash_equals(MotorSemantico::huellaTraza($traza), $huellaTraza)
                    && hash_equals(self::version($actual), $version), 409, 'El código o su traza cambiaron. Vuelve a abrir el código.');

                $anterior = $actual->evaluacion;
                if (($anterior['intento'] ?? null) === $intento && ($anterior['version'] ?? null) === $version) {
                    return $actual->resumenEvaluacion();
                }

                $pasos = $this->pasosEvaluables($traza);
                $respuestas = Cache::get($clave, []);
                if ($pasos === [] || array_diff($pasos, array_keys($respuestas)) !== []) {
                    throw ValidationException::withMessages([
                        'evaluacion' => 'Faltan respuestas evaluadas o el recorrido expiró. Completa las preguntas o reinicia el recorrido.',
                    ]);
                }

                $aciertos = 0;
                foreach ($pasos as $paso) {
                    $aciertos += (int) $respuestas[$paso];
                }
                $resumen = ['aciertos' => $aciertos, 'total' => count($pasos)];
                $actual->evaluacion = $resumen + ['intento' => $intento, 'version' => $version];
                $actual->save();

                return $resumen;
            });

            Cache::forget($clave);

            return $resumen;
        });

        abort_if($resumen === false, 409, 'Aún se está validando un paso. Vuelve a guardar el puntaje.');

        return $resumen;
    }
}
