<?php

use App\Models\Aula\Actividad;
use App\Models\Aula\Codigo;
use App\Models\Aula\Seccion;
use Database\Factories\UsuarioFactory;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ParserAstTestCase;

uses(ParserAstTestCase::class);

function codigoDelCatalogo(int $autor, string $nombre, string $fecha, ?int $actividad = null, ?array $puntaje = null): Codigo
{
    return Codigo::forceCreate([
        'id_usuario' => $autor,
        'id_actividad' => $actividad,
        'nombre_codigo' => $nombre,
        'nombre_archivo' => 'programa.py',
        'formato' => 'py',
        'contenido_codigo' => 'print(1)',
        'fecha_creacion_codigo' => $fecha,
        'evaluacion' => $puntaje,
    ]);
}

it('filtra los códigos propios y cuenta los tipos sin exponer la vista de entregas al estudiante', function (string $tipo, string $esperado): void {
    $estudiante = UsuarioFactory::new()->estudiante()->create();
    $otro = UsuarioFactory::new()->estudiante()->create();
    $actividad = Actividad::forceCreate(['nombre_actividad' => 'Ciclo For']);

    codigoDelCatalogo($estudiante->getKey(), 'Práctica', '2026-11-24', $actividad->getKey());
    codigoDelCatalogo($estudiante->getKey(), 'Personal', '2026-11-15');
    codigoDelCatalogo($otro->getKey(), 'Código ajeno', '2026-11-27', $actividad->getKey());

    $this->actingAs($estudiante)->get(route('aula.codigos.index', ['tipo' => $tipo, 'vista' => 'estudiantes']))
        ->assertInertia(fn (Assert $page) => $page
            ->component('Aula/Codigos/Index')
            ->where('vista', 'mios')
            ->where('puedeVerEstudiantes', false)
            ->where('totalEntregas', null)
            ->where('conteoPropios', ['todos' => 2, 'actividades' => 1, 'personales' => 1])
            ->where('codigos.total', 1)
            ->where('codigos.data.0.nombre_codigo', $esperado)
            ->where('codigos.data.0.permisos.editar', true));
})->with([
    'de actividades' => ['actividades', 'Práctica'],
    'personales' => ['personales', 'Personal'],
]);

it('limita las entregas, actividades y puntajes a las secciones del profesor y aplica búsqueda y fechas', function (): void {
    $profesor = UsuarioFactory::new()->profesor()->create();
    $otroProfesor = UsuarioFactory::new()->profesor()->create();
    $estudiante = UsuarioFactory::new()->estudiante()->create(['nombre_usuario' => 'Ana Prueba']);
    $otroEstudiante = UsuarioFactory::new()->estudiante()->create(['nombre_usuario' => 'Luis Prueba']);
    $seccion = Seccion::forceCreate(['id_usuario' => $profesor->getKey(), 'nombre_seccion' => 'Programación']);
    $ajena = Seccion::forceCreate(['id_usuario' => $otroProfesor->getKey(), 'nombre_seccion' => 'Taller']);
    $actividad = Actividad::forceCreate(['nombre_actividad' => 'For']);
    $otraActividad = Actividad::forceCreate(['nombre_actividad' => 'While']);
    $privada = Actividad::forceCreate(['nombre_actividad' => 'Actividad ajena']);
    $seccion->actividades()->attach([$actividad->getKey(), $otraActividad->getKey()]);
    $ajena->actividades()->attach([$actividad->getKey(), $privada->getKey()]);
    $seccion->estudiantes()->attach($estudiante);
    $ajena->estudiantes()->attach($otroEstudiante);

    codigoDelCatalogo($estudiante->getKey(), 'Reciente', '2026-11-24', $actividad->getKey(), ['aciertos' => 10, 'total' => 12]);
    codigoDelCatalogo($estudiante->getKey(), 'Anterior', '2026-11-15', $actividad->getKey());
    codigoDelCatalogo($estudiante->getKey(), 'Otra entrega', '2026-11-25', $otraActividad->getKey(), ['aciertos' => 1, 'total' => 1]);
    codigoDelCatalogo($otroEstudiante->getKey(), 'Entrega ajena', '2026-11-27', $actividad->getKey(), ['aciertos' => 12, 'total' => 12]);
    codigoDelCatalogo($profesor->getKey(), 'Código del profesor', '2026-11-26', $actividad->getKey());

    $this->actingAs($profesor)->get(route('aula.codigos.index', ['vista' => 'estudiantes', 'actividad' => $actividad->getKey(), 'q' => 'Prueba']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('vista', 'estudiantes')
            ->where('puedeVerEstudiantes', true)
            ->where('totalEntregas', 3)
            ->where('conPuntaje', 1)
            ->has('actividades', 2)
            ->where('actividades.0.id_actividad', $actividad->getKey())
            ->where('actividades.1.id_actividad', $otraActividad->getKey())
            ->where('codigos.total', 2)
            ->where('codigos.data.0.nombre_codigo', 'Reciente')
            ->where('codigos.data.0.evaluacion', ['aciertos' => 10, 'total' => 12])
            ->where('codigos.data.0.permisos.editar', false)
            ->where('codigos.data.1.nombre_codigo', 'Anterior')
            ->where('codigos.data.1.evaluacion', null));
});

it('abre el editor cuando el autor lo solicita desde el listado', function (): void {
    $estudiante = UsuarioFactory::new()->estudiante()->create();
    $codigo = codigoDelCatalogo($estudiante->getKey(), 'Práctica', '2026-11-24');

    $this->actingAs($estudiante)->get(route('depurador', ['codigo' => $codigo, 'editar' => 1]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('DepuradorVisual')
            ->where('permisosCodigo.editar', true)
            ->where('abrirEditor', true));
});
