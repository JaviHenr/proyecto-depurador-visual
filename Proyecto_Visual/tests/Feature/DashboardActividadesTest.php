<?php

use App\Models\Aula\Actividad;
use App\Models\Aula\Seccion;
use Database\Factories\UsuarioFactory;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ParserAstTestCase;

uses(ParserAstTestCase::class);

it('muestra las actividades visibles por fecha y sin duplicados', function (string $rol): void {
    $profesor = UsuarioFactory::new()->profesor()->create();
    $otroProfesor = UsuarioFactory::new()->profesor()->create();
    $estudiante = UsuarioFactory::new()->estudiante()->create();

    $seccion = Seccion::forceCreate(['id_usuario' => $profesor->getKey(), 'nombre_seccion' => 'Programación']);
    $otraSeccion = Seccion::forceCreate(['id_usuario' => $profesor->getKey(), 'nombre_seccion' => 'Práctica']);
    $seccionAjena = Seccion::forceCreate(['id_usuario' => $otroProfesor->getKey(), 'nombre_seccion' => 'Otra clase']);
    $seccion->estudiantes()->attach($estudiante);
    $otraSeccion->estudiantes()->attach($estudiante);

    $reciente = Actividad::forceCreate(['nombre_actividad' => 'Primer While', 'fecha_creacion_actividad' => '2026-11-27']);
    $anterior = Actividad::forceCreate(['nombre_actividad' => 'For', 'fecha_creacion_actividad' => '2026-09-21']);
    $privada = Actividad::forceCreate(['nombre_actividad' => 'Otra actividad', 'fecha_creacion_actividad' => '2026-11-28']);
    $seccion->actividades()->attach([$reciente->getKey(), $anterior->getKey()]);
    $otraSeccion->actividades()->attach($reciente);
    $seccionAjena->actividades()->attach($privada);

    $this->actingAs($rol === 'profesor' ? $profesor : $estudiante)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->has('actividadesRecientes', 2)
            ->where('actividadesRecientes.0.id_actividad', $reciente->getKey())
            ->where('actividadesRecientes.0.nombre_actividad', 'Primer While')
            ->where('actividadesRecientes.0.fecha_creacion_actividad', '2026-11-27')
            ->where('actividadesRecientes.1.id_actividad', $anterior->getKey()));
})->with(['profesor', 'estudiante']);

it('envía una lista vacía cuando la cuenta no tiene actividades visibles', function (): void {
    $estudiante = UsuarioFactory::new()->estudiante()->create();

    $this->actingAs($estudiante)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->has('actividadesRecientes', 0));
});
