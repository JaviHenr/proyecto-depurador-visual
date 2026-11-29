<?php

use App\Models\Aula\Actividad;
use App\Models\Aula\Codigo;
use App\Models\Aula\Seccion;
use Database\Factories\UsuarioFactory;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ParserAstTestCase;

uses(ParserAstTestCase::class);

it('muestra las actividades de sus matrículas y el código propio más reciente con sus puntajes', function (): void {
    $profesor = UsuarioFactory::new()->profesor()->create();
    $estudiante = UsuarioFactory::new()->estudiante()->create();
    $otroEstudiante = UsuarioFactory::new()->estudiante()->create();
    $seccion = Seccion::forceCreate(['id_usuario' => $profesor->getKey(), 'nombre_seccion' => 'Programación 1']);
    $taller = Seccion::forceCreate(['id_usuario' => $profesor->getKey(), 'nombre_seccion' => 'Taller inscrito']);
    $seccionAjena = Seccion::forceCreate(['id_usuario' => $profesor->getKey(), 'nombre_seccion' => 'Sección ajena']);
    $seccion->estudiantes()->attach($estudiante);
    $taller->estudiantes()->attach($estudiante);

    $conCodigo = Actividad::forceCreate(['nombre_actividad' => 'For', 'fecha_creacion_actividad' => '2026-09-21']);
    $sinCodigo = Actividad::forceCreate(['nombre_actividad' => 'Primer While', 'instrucciones' => 'Observa la condición.', 'fecha_creacion_actividad' => '2026-11-27']);
    $privada = Actividad::forceCreate(['nombre_actividad' => 'Actividad ajena', 'fecha_creacion_actividad' => '2026-11-28']);
    $seccion->actividades()->attach([$conCodigo->getKey(), $sinCodigo->getKey()]);
    $taller->actividades()->attach($conCodigo);
    $seccionAjena->actividades()->attach([$conCodigo->getKey(), $privada->getKey()]);

    $base = [
        'id_usuario' => $estudiante->getKey(),
        'id_actividad' => $conCodigo->getKey(),
        'nombre_archivo' => 'programa.py',
        'formato' => 'py',
        'contenido_codigo' => 'print(1)',
    ];
    $reciente = Codigo::forceCreate($base + [
        'nombre_codigo' => 'Más reciente', 'fecha_creacion_codigo' => '2026-11-27',
        'evaluacion' => ['aciertos' => 10, 'total' => 12],
    ]);
    Codigo::forceCreate($base + ['nombre_codigo' => 'Anterior', 'fecha_creacion_codigo' => '2026-11-22']);
    Codigo::forceCreate(array_replace($base, [
        'id_usuario' => $otroEstudiante->getKey(),
        'id_actividad' => $sinCodigo->getKey(),
        'nombre_codigo' => 'Código ajeno',
        'fecha_creacion_codigo' => '2026-11-28',
    ]));
    $this->actingAs($profesor)->put(route('aula.codigos.evaluar', $reciente), [
        'calificacion' => '6.5', 'huella' => $reciente->huella(), 'revision' => 0,
    ])->assertRedirect();

    $this->actingAs($estudiante)->get(route('actividades'))->assertInertia(fn (Assert $page) => $page
        ->component('Aula/ActividadesEstudiante')
        ->where('actividades.total', 2)
        ->where('actividades.data.0.nombre_actividad', 'Primer While')
        ->where('actividades.data.0.instrucciones', 'Observa la condición.')
        ->where('actividades.data.0.codigo_reciente', null)
        ->where('actividades.data.0.codigos_propios_count', 0)
        ->where('actividades.data.1.nombre_actividad', 'For')
        ->where('actividades.data.1.codigos_propios_count', 2)
        ->where('actividades.data.1.codigo_reciente.id_codigo', $reciente->getKey())
        ->where('actividades.data.1.codigo_reciente.evaluacion', ['aciertos' => 10, 'total' => 12])
        ->where('actividades.data.1.codigo_reciente.calificacion_docente', '6.5')
        ->has('actividades.data.1.secciones', 2)
        ->where('actividades.data.1.secciones.0.id_seccion', $seccion->getKey())
        ->where('actividades.data.1.secciones.1.id_seccion', $taller->getKey()));
});

it('busca por nombre de actividad o sección sin revelar secciones ajenas', function (): void {
    $profesor = UsuarioFactory::new()->profesor()->create();
    $estudiante = UsuarioFactory::new()->estudiante()->create();
    $seccion = Seccion::forceCreate(['id_usuario' => $profesor->getKey(), 'nombre_seccion' => 'Taller nocturno']);
    $ajena = Seccion::forceCreate(['id_usuario' => $profesor->getKey(), 'nombre_seccion' => 'Turno privado']);
    $seccion->estudiantes()->attach($estudiante);
    $actividad = Actividad::forceCreate(['nombre_actividad' => 'Suma con For']);
    $seccion->actividades()->attach($actividad);
    $ajena->actividades()->attach($actividad);

    $this->actingAs($estudiante)->get(route('actividades', ['q' => 'FOR']))->assertInertia(fn (Assert $page) => $page
        ->where('filtros.q', 'FOR')->where('actividades.total', 1));
    $this->get(route('actividades', ['q' => 'nocturno']))->assertInertia(fn (Assert $page) => $page
        ->where('actividades.total', 1));
    $this->get(route('actividades', ['q' => 'privado']))->assertInertia(fn (Assert $page) => $page
        ->where('actividades.total', 0));
});

it('sirve el estado vacío al estudiante sin matrícula y mantiene la entrada del profesor', function (): void {
    $estudiante = UsuarioFactory::new()->estudiante()->create();
    $profesor = UsuarioFactory::new()->profesor()->create();

    $this->actingAs($estudiante)->get(route('actividades'))->assertInertia(fn (Assert $page) => $page
        ->component('Aula/ActividadesEstudiante')->where('actividades.total', 0));
    $this->actingAs($profesor)->get(route('actividades'))->assertInertia(fn (Assert $page) => $page
        ->component('Actividades'));
});
