<?php

use App\Http\MotorSemantico;
use App\Http\ParserAst;
use App\Models\Aula\Codigo;
use Database\Factories\UsuarioParserFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\ParserAstTestCase;

uses(ParserAstTestCase::class);

function codigoEvaluacion(int $autor): Codigo
{
    $codigo = new Codigo([
        'nombre_codigo' => 'Contador', 'nombre_archivo' => 'contador.py', 'formato' => 'py',
        'contenido_codigo' => "contador = 0\nsuma = 0\nwhile contador < 3:\n    contador += 1\n    suma += contador\nprint(suma)",
    ]);
    $codigo->id_usuario = $autor;
    $codigo->fecha_creacion_codigo = '2026-11-19';
    $traza = json_decode(file_get_contents(base_path('tests/Fixtures/actividad/parser_contador_v1.json')), true, flags: JSON_THROW_ON_ERROR);
    $traza['@graph'][] = ['@type' => 'PasoDeEjecucion', 'numeroPaso' => 13, 'linea' => 6, 'instruccion' => 'print(suma)', 'salida' => '6'];
    $codigo->traza_json = $traza;
    $codigo->save();

    return $codigo;
}

it('guarda 9 de 12 primeros aciertos sin contar la salida, excluye fallas técnicas y reemplaza el resultado al terminar otro recorrido', function (): void {
    $usuario = UsuarioParserFactory::new()->estudiante()->create();
    $codigo = codigoEvaluacion($usuario->getKey());
    $respuestas = [1 => 0, 2 => 0, 3 => true, 4 => 1, 5 => 1, 6 => true, 7 => 2, 8 => 3, 9 => true, 10 => 3, 11 => 6, 12 => false];
    $fallaPendiente = true;
    Http::preventStrayRequests();
    Http::fake([config('services.motor_semantico.url') => function (Request $peticion) use ($respuestas, &$fallaPendiente) {
        $paso = $peticion['numeroPaso'];
        if ($paso === 1 && $fallaPendiente) {
            $fallaPendiente = false;

            return Http::response([], 503);
        }

        return Http::response([
            'numeroPaso' => $paso, 'correcto' => $peticion['respuesta'] === $respuestas[$paso],
            'valorEsperado' => $respuestas[$paso], 'tipoError' => null, 'mensaje' => 'Validado por el motor.',
        ]);
    }]);
    $this->actingAs($usuario);
    $url = route('depurador.evaluacion.finalizar', $codigo);
    $datos = ['intento' => str_repeat('a', 32), 'huella_traza' => MotorSemantico::huellaTraza($codigo->traza_json)];
    $validar = fn (int $paso, int|bool $valor, array $intento) => $this->postJson(route('depurador.validar'), $intento + [
        'codigo' => $codigo->getKey(), 'numeroPaso' => $paso, 'respuesta' => $valor,
    ]);

    $validar(1, 0, $datos)->assertStatus(502);
    $validar(13, 6, $datos)->assertUnprocessable()->assertJsonValidationErrors('numeroPaso');
    foreach ($respuestas as $paso => $valor) {
        if (in_array($paso, [3, 5, 12], true)) {
            $validar($paso, is_bool($valor) ? ! $valor : $valor + 1, $datos)->assertOk()->assertJsonPath('correcto', false);
        }
        $validar($paso, $valor, $datos)->assertOk();
    }

    expect($codigo->fresh()->evaluacion)->toBeNull();
    $this->postJson($url, $datos + ['aciertos' => 12])->assertOk()->assertExactJson(['aciertos' => 9, 'total' => 12]);
    $this->postJson($url, $datos)->assertOk()->assertExactJson(['aciertos' => 9, 'total' => 12]);
    $this->get(route('aula.codigos.index'))->assertInertia(fn ($pagina) => $pagina
        ->where('codigos.data.0.evaluacion.aciertos', 9)->where('codigos.data.0.evaluacion.total', 12));

    $nuevo = array_replace($datos, ['intento' => str_repeat('b', 32)]);
    $this->postJson($url, $nuevo)->assertUnprocessable()->assertJsonValidationErrors('evaluacion');
    expect($codigo->fresh()->resumenEvaluacion())->toBe(['aciertos' => 9, 'total' => 12]);

    foreach ($respuestas as $paso => $valor) {
        $validar($paso, $valor, $nuevo)->assertOk();
    }
    $this->postJson($url, $nuevo)->assertOk()->assertExactJson(['aciertos' => 12, 'total' => 12]);
    $this->postJson($url, $datos)->assertUnprocessable();
    expect($codigo->fresh()->resumenEvaluacion())->toBe(['aciertos' => 12, 'total' => 12]);
});

it('impide guardar para otro estudiante y rechaza una traza anterior', function (): void {
    $autor = UsuarioParserFactory::new()->estudiante()->create();
    $otro = UsuarioParserFactory::new()->estudiante()->create();
    $codigo = codigoEvaluacion($autor->getKey());
    $url = route('depurador.evaluacion.finalizar', $codigo);
    $datos = ['intento' => str_repeat('a', 32), 'huella_traza' => str_repeat('a', 64)];

    $this->postJson($url, $datos)->assertUnauthorized();
    $this->actingAs($otro)->postJson($url, $datos)->assertForbidden();
    $this->actingAs($autor)->postJson($url, $datos)->assertConflict();
    expect($codigo->fresh()->evaluacion)->toBeNull();
});

it('conserva el resultado al cambiar el nombre y lo invalida si cambia el programa', function (): void {
    $autor = UsuarioParserFactory::new()->estudiante()->create();
    $codigo = codigoEvaluacion($autor->getKey());
    $traza = json_decode(file_get_contents(base_path('tests/Fixtures/actividad/parser_contador_v1.json')), true, flags: JSON_THROW_ON_ERROR);
    $codigo->contenido_codigo = "contador = 0\nsuma = 0\nwhile contador < 3:\n    contador += 1\n    suma += contador";
    $codigo->traza_json = $traza;
    $codigo->evaluacion = ['aciertos' => 9, 'total' => 12];
    $codigo->save();
    $this->mock(ParserAst::class, fn ($mock) => $mock->shouldReceive('generar')->twice()->andReturn($traza));
    $this->actingAs($autor);
    $url = route('aula.codigos.update', $codigo);
    $datos = [
        'nombre_codigo' => 'Nombre nuevo', 'nombre_archivo' => 'contador.py', 'formato' => 'py',
        'contenido_codigo' => $codigo->contenido_codigo, 'huella' => $codigo->huella(), 'id_actividad' => null,
    ];

    $this->put($url, $datos)->assertRedirect(route('depurador', $codigo));
    $codigo->refresh();
    expect($codigo->resumenEvaluacion())->toBe(['aciertos' => 9, 'total' => 12]);

    $this->put($url, array_replace($datos, [
        'contenido_codigo' => $codigo->contenido_codigo."\n# Cambio de fuente",
        'huella' => $codigo->huella(),
    ]))->assertRedirect(route('depurador', $codigo));
    expect($codigo->fresh()->evaluacion)->toBeNull();
});
