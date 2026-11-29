<?php

use App\Models\Aula\Actividad;
use App\Models\Aula\Codigo;
use App\Models\Aula\Seccion;
use Database\Factories\UsuarioFactory;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ParserAstTestCase;

uses(ParserAstTestCase::class);

function entregaParaEvaluar(): array
{
    $profesor = UsuarioFactory::new()->profesor()->create();
    $estudiante = UsuarioFactory::new()->estudiante()->create();
    $seccion = Seccion::forceCreate(['id_usuario' => $profesor->getKey(), 'nombre_seccion' => 'Programación']);
    $actividad = Actividad::forceCreate(['nombre_actividad' => 'Ciclo For']);
    $seccion->actividades()->attach($actividad);
    $seccion->estudiantes()->attach($estudiante);
    $codigo = Codigo::forceCreate([
        'id_usuario' => $estudiante->getKey(),
        'id_actividad' => $actividad->getKey(),
        'nombre_codigo' => 'Entrega For',
        'nombre_archivo' => 'programa.py',
        'formato' => 'py',
        'contenido_codigo' => 'print(1)',
        'fecha_creacion_codigo' => '2026-11-27',
        'evaluacion' => ['aciertos' => 10, 'total' => 12],
    ]);

    return [$profesor, $estudiante, $seccion, $actividad, $codigo];
}

function datosDeEvaluacionDocente(Codigo $codigo): array
{
    return [
        'calificacion' => '6.5',
        'comentarios_generales' => 'Lograste el objetivo de la actividad.',
        'observaciones_codigo' => "Usa un nombre descriptivo para el índice.\nAgrega un caso de prueba.",
        'huella' => $codigo->huella(),
        'revision' => 0,
    ];
}

it('registra la evaluación, actualiza el estado y muestra la retroalimentación solo a quienes pueden ver la entrega', function (): void {
    [$profesor, $estudiante, , , $codigo] = entregaParaEvaluar();
    $datos = datosDeEvaluacionDocente($codigo);
    $depurador = route('depurador', $codigo);
    $catalogoDocente = route('aula.codigos.index', ['vista' => 'estudiantes']);

    $this->actingAs($profesor)->get($catalogoDocente)->assertInertia(fn (Assert $pagina) => $pagina
        ->where('codigos.data.0.estado_entrega', 'pendiente')
        ->where('codigos.data.0.calificacion_docente', null));
    $this->get(route('depurador', ['codigo' => $codigo, 'evaluar' => 1]))->assertInertia(fn (Assert $pagina) => $pagina
        ->where('puedeEvaluar', true)
        ->where('abrirEvaluacion', true)
        ->where('permisosCodigo.editar', false));
    $this->put(route('aula.codigos.evaluar', $codigo), $datos)->assertRedirect($depurador);

    $this->assertDatabaseHas('evaluacion_docente', [
        'id_codigo' => $codigo->getKey(),
        'id_profesor' => $profesor->getKey(),
        'id_actividad' => $codigo->id_actividad,
        'calificacion' => 6.5,
        'revision' => 1,
    ]);
    $this->get($catalogoDocente)->assertInertia(fn (Assert $pagina) => $pagina
        ->where('codigos.data.0.estado_entrega', 'evaluada')
        ->where('codigos.data.0.calificacion_docente', '6.5')
        ->where('codigos.data.0.evaluacion.aciertos', 10));
    $this->actingAs($estudiante)->get(route('aula.codigos.index'))->assertInertia(fn (Assert $pagina) => $pagina
        ->where('codigos.data.0.estado_entrega', 'evaluada')
        ->where('codigos.data.0.calificacion_docente', '6.5'));
    $this->get(route('depurador', ['codigo' => $codigo, 'evaluar' => 1]))->assertInertia(fn (Assert $pagina) => $pagina
        ->where('puedeEvaluar', false)
        ->where('abrirEvaluacion', false)
        ->where('evaluacionDocente.calificacion', '6.5')
        ->where('evaluacionDocente.comentarios_generales', $datos['comentarios_generales'])
        ->where('evaluacionDocente.observaciones_codigo', $datos['observaciones_codigo'])
        ->where('evaluacionDocente.codigo_modificado', false)
        ->where('codigo.evaluacion.aciertos', 10));
    $this->actingAs(UsuarioFactory::new()->estudiante()->create())->get($depurador)->assertForbidden();
});

it('rechaza la evaluación del estudiante o de un profesor sin la matrícula y actividad en una sección propia', function (): void {
    [$profesor, $estudiante, $seccion, $actividad, $codigo] = entregaParaEvaluar();
    $otroProfesor = UsuarioFactory::new()->profesor()->create();
    $otraSeccion = Seccion::forceCreate(['id_usuario' => $otroProfesor->getKey(), 'nombre_seccion' => 'Otra clase']);
    $otraSeccion->actividades()->attach($actividad);
    $ruta = route('aula.codigos.evaluar', $codigo);
    $datos = datosDeEvaluacionDocente($codigo);

    $this->putJson($ruta, $datos)->assertUnauthorized();
    $this->actingAs($estudiante)->putJson($ruta, $datos)->assertForbidden();
    $this->actingAs($otroProfesor)->putJson($ruta, $datos)->assertForbidden();
    $seccion->estudiantes()->detach($estudiante);
    $this->actingAs($profesor)->putJson($ruta, $datos)->assertForbidden();

    $this->assertDatabaseCount('evaluacion_docente', 0);
});

it('valida el rango, la precisión y la longitud de la evaluación', function (): void {
    [$profesor, , , , $codigo] = entregaParaEvaluar();

    $this->actingAs($profesor)->putJson(route('aula.codigos.evaluar', $codigo), array_replace(datosDeEvaluacionDocente($codigo), [
        'calificacion' => '7.11',
        'comentarios_generales' => str_repeat('a', 3001),
        'observaciones_codigo' => str_repeat('a', 3001),
    ]))->assertUnprocessable()->assertJsonValidationErrors(['calificacion', 'comentarios_generales', 'observaciones_codigo']);

    $this->assertDatabaseCount('evaluacion_docente', 0);
});

it('evita sobrescribir una revisión nueva y conserva la retroalimentación de una versión anterior', function (): void {
    [$profesor, $estudiante, , , $codigo] = entregaParaEvaluar();
    $ruta = route('aula.codigos.evaluar', $codigo);
    $datos = datosDeEvaluacionDocente($codigo);
    $this->actingAs($profesor)->put($ruta, $datos)->assertRedirect();
    $this->putJson($ruta, $datos)->assertUnprocessable()->assertJsonValidationErrors('revision');

    $codigo->update(['contenido_codigo' => 'print(2)']);
    $this->putJson($ruta, array_replace($datos, ['revision' => 1]))
        ->assertUnprocessable()->assertJsonValidationErrors('huella');
    $this->actingAs($estudiante)->get(route('depurador', $codigo))->assertInertia(fn (Assert $pagina) => $pagina
        ->where('evaluacionDocente.calificacion', '6.5')
        ->where('evaluacionDocente.codigo_modificado', true));

    $this->actingAs($profesor)->put($ruta, [
        'calificacion' => '7',
        'huella' => $codigo->huella(),
        'revision' => 1,
    ])->assertRedirect();
    $this->assertDatabaseCount('evaluacion_docente', 1);
    $this->actingAs($estudiante)->get(route('depurador', $codigo))->assertInertia(fn (Assert $pagina) => $pagina
        ->where('evaluacionDocente.calificacion', '7.0')
        ->where('evaluacionDocente.comentarios_generales', null)
        ->where('evaluacionDocente.codigo_modificado', false));
});

it('mantiene separadas las evaluaciones cuando un código se reasigna a una actividad distinta', function (): void {
    [$profesor, $estudiante, $seccion, $actividadOriginal, $codigo] = entregaParaEvaluar();
    $ruta = route('aula.codigos.evaluar', $codigo);
    $this->actingAs($profesor)->put($ruta, datosDeEvaluacionDocente($codigo))->assertRedirect();

    $otra = Actividad::forceCreate(['nombre_actividad' => 'Ciclo While']);
    $seccion->actividades()->attach($otra);
    $codigo->forceFill(['id_actividad' => $otra->getKey()])->save();
    $this->actingAs($estudiante)->get(route('depurador', $codigo))->assertInertia(fn (Assert $pagina) => $pagina
        ->where('evaluacionDocente', null));

    $this->actingAs($profesor)->put($ruta, array_replace(datosDeEvaluacionDocente($codigo), ['calificacion' => '5.5']))->assertRedirect();
    $this->assertDatabaseCount('evaluacion_docente', 2);
    $this->assertDatabaseHas('evaluacion_docente', ['id_actividad' => $actividadOriginal->getKey(), 'calificacion' => 6.5]);
    $this->actingAs($estudiante)->get(route('depurador', $codigo))->assertInertia(fn (Assert $pagina) => $pagina
        ->where('evaluacionDocente.calificacion', '5.5'));
});
