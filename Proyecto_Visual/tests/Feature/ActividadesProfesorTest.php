<?php

use App\Models\Aula\Actividad;
use App\Models\Aula\Codigo;
use App\Models\Aula\Seccion;
use Database\Factories\UsuarioFactory;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ParserAstTestCase;

uses(ParserAstTestCase::class);

it('muestra las actividades del profesor con las entregas que puede revisar', function (): void {
    $profesor = UsuarioFactory::new()->profesor()->create();
    $otroProfesor = UsuarioFactory::new()->profesor()->create();
    $estudiante = UsuarioFactory::new()->estudiante()->create();
    $otroEstudiante = UsuarioFactory::new()->estudiante()->create();
    $seccion = Seccion::forceCreate(['id_usuario' => $profesor->getKey(), 'nombre_seccion' => 'Programación 1']);
    $taller = Seccion::forceCreate(['id_usuario' => $profesor->getKey(), 'nombre_seccion' => 'Taller']);
    $ajena = Seccion::forceCreate(['id_usuario' => $otroProfesor->getKey(), 'nombre_seccion' => 'Curso externo']);
    $seccion->estudiantes()->attach($estudiante);
    $taller->estudiantes()->attach($estudiante);
    $ajena->estudiantes()->attach($otroEstudiante);

    $compartida = Actividad::forceCreate(['nombre_actividad' => 'For', 'fecha_creacion_actividad' => '2026-09-21']);
    $sinEntregas = Actividad::forceCreate(['nombre_actividad' => 'Primer While', 'fecha_creacion_actividad' => '2026-11-27']);
    $privada = Actividad::forceCreate(['nombre_actividad' => 'Actividad ajena', 'fecha_creacion_actividad' => '2026-11-28']);
    $seccion->actividades()->attach([$compartida->getKey(), $sinEntregas->getKey()]);
    $taller->actividades()->attach($compartida);
    $ajena->actividades()->attach([$compartida->getKey(), $privada->getKey()]);

    $datosCodigo = [
        'id_actividad' => $compartida->getKey(),
        'nombre_codigo' => 'Entrega For',
        'nombre_archivo' => 'programa.py',
        'formato' => 'py',
        'contenido_codigo' => 'print(1)',
        'fecha_creacion_codigo' => '2026-11-28',
    ];
    Codigo::forceCreate($datosCodigo + ['id_usuario' => $estudiante->getKey(), 'evaluacion' => ['aciertos' => 10, 'total' => 12]]);
    Codigo::forceCreate($datosCodigo + ['id_usuario' => $estudiante->getKey()]);
    Codigo::forceCreate($datosCodigo + ['id_usuario' => $otroEstudiante->getKey(), 'evaluacion' => ['aciertos' => 1, 'total' => 1]]);
    Codigo::forceCreate($datosCodigo + ['id_usuario' => $profesor->getKey()]);

    $this->actingAs($profesor)->get(route('actividades'))->assertInertia(fn (Assert $pagina) => $pagina
        ->component('Actividades')
        ->has('secciones', 2)
        ->where('secciones.0.id_seccion', $seccion->getKey())
        ->where('secciones.1.id_seccion', $taller->getKey())
        ->has('actividades.data', 2)
        ->where('actividades.data.0.id_actividad', $sinEntregas->getKey())
        ->where('actividades.data.0.entregas_count', 0)
        ->where('actividades.data.1.id_actividad', $compartida->getKey())
        ->where('actividades.data.1.entregas_count', 2)
        ->where('actividades.data.1.entregas_con_puntaje_count', 1)
        ->has('actividades.data.1.secciones', 2));

    $this->get(route('actividades', ['q' => 'taller']))->assertInertia(fn (Assert $pagina) => $pagina
        ->where('actividades.total', 1)->where('actividades.data.0.id_actividad', $compartida->getKey()));
    $this->get(route('actividades', ['q' => 'externo']))->assertInertia(fn (Assert $pagina) => $pagina
        ->where('actividades.total', 0));
});

it('crea una actividad desde el listado en la sección elegida y conserva los permisos', function (): void {
    $profesor = UsuarioFactory::new()->profesor()->create();
    $otroProfesor = UsuarioFactory::new()->profesor()->create();
    $seccion = Seccion::forceCreate(['id_usuario' => $profesor->getKey(), 'nombre_seccion' => 'Programación']);
    $ajena = Seccion::forceCreate(['id_usuario' => $otroProfesor->getKey(), 'nombre_seccion' => 'Curso externo']);
    $datos = [
        'nombre_actividad' => 'Recorrido de arreglos',
        'descripcion_actividad' => 'Investiga el contenido del arreglo.',
        'instrucciones' => 'Explica cuándo termina el recorrido.',
    ];

    $this->actingAs($profesor)->post(route('aula.actividades.store', ['seccion' => $ajena, 'volver' => 'actividades']), $datos)
        ->assertForbidden();
    $this->assertDatabaseCount('actividad', 0);
    $this->post(route('aula.actividades.store', ['seccion' => $seccion, 'volver' => 'actividades']), $datos)
        ->assertRedirect(route('actividades'));

    $actividad = Actividad::query()->sole();
    $this->assertDatabaseHas('seccion_actividad', ['id_seccion' => $seccion->getKey(), 'id_actividad' => $actividad->getKey()]);
    $this->assertDatabaseHas('actividad', $datos);
    $this->get(route('actividades'))->assertInertia(fn (Assert $pagina) => $pagina
        ->where('actividades.data.0.id_actividad', $actividad->getKey()));

    $this->post(route('aula.actividades.store', $seccion), ['nombre_actividad' => 'Otra actividad'])
        ->assertRedirect(route('aula.secciones.show', $seccion));
});
