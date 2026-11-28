<?php

namespace App\Http\Controllers\Aula;

use App\Models\Aula\Actividad;
use App\Models\Aula\Seccion;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Inertia\Response;

class ActividadesController extends AulaController
{
    public function __invoke(Request $request): Response
    {
        $usuario = $request->user();
        abort_unless(in_array($usuario->rol, ['estudiante', 'profesor'], true), 403);

        $filtros = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $q = $filtros['q'] ?? '';
        $patron = '%'.mb_strtolower($q).'%';
        $consulta = Actividad::query()
            ->visiblesPara($usuario)
            ->when($q !== '', fn (Builder $consulta) => $consulta->where(fn (Builder $busqueda) => $busqueda
                ->whereRaw('LOWER(nombre_actividad) LIKE ?', [$patron])
                ->orWhereHas('secciones', fn (Builder $secciones) => $secciones->visiblesPara($usuario)
                    ->whereRaw('LOWER(nombre_seccion) LIKE ?', [$patron]))))
            ->with(['secciones' => fn (BelongsToMany $secciones) => $secciones->visiblesPara($usuario)
                ->select(['seccion.id_seccion', 'seccion.nombre_seccion'])->orderBy('seccion.nombre_seccion')->orderBy('seccion.id_seccion')])
            ->orderByDesc('fecha_creacion_actividad')->orderByDesc('id_actividad');

        return $usuario->rol === 'profesor'
            ? $this->paraProfesor($usuario, $consulta, $q)
            : $this->paraEstudiante($usuario, $consulta, $q);
    }

    private function paraProfesor(Authenticatable $profesor, Builder $consulta, string $q): Response
    {
        $actividades = $consulta->withCount([
            'codigos as entregas_count' => fn (Builder $codigos) => $codigos->deEstudiantesVisiblesPara($profesor),
            'codigos as entregas_con_puntaje_count' => fn (Builder $codigos) => $codigos
                ->deEstudiantesVisiblesPara($profesor)->whereNotNull('codigo.evaluacion'),
        ])->paginate(12)->withQueryString()
            ->through(fn (Actividad $actividad) => $this->datosActividad($actividad)
                + $actividad->only(['entregas_count', 'entregas_con_puntaje_count']));

        return $this->pagina('Actividades', [
            'actividades' => $actividades,
            'filtros' => ['q' => $q],
            'secciones' => Seccion::query()->visiblesPara($profesor)
                ->orderBy('nombre_seccion')->orderBy('id_seccion')->get(['id_seccion', 'nombre_seccion']),
        ]);
    }

    private function paraEstudiante(Authenticatable $estudiante, Builder $consulta, string $q): Response
    {
        $idEstudiante = $estudiante->getAuthIdentifier();
        $actividades = $consulta
            ->withCount(['codigos as codigos_propios_count' => fn (Builder $codigos) => $codigos->where('id_usuario', $idEstudiante)])
            ->with(['codigos' => fn (HasMany $codigos) => $codigos->where('id_usuario', $idEstudiante)
                ->select(['id_codigo', 'id_actividad', 'evaluacion'])
                ->with('evaluacionDocente:id_codigo,calificacion')
                ->orderByDesc('fecha_creacion_codigo')->orderByDesc('id_codigo')->limit(1)])
            ->paginate(12)->withQueryString();

        $actividades->through(function (Actividad $actividad): array {
            $codigoReciente = $actividad->codigos->first();

            return $this->datosActividad($actividad) + [
                'codigos_propios_count' => $actividad->codigos_propios_count,
                'codigo_reciente' => $codigoReciente ? [
                    'id_codigo' => $codigoReciente->id_codigo,
                    'evaluacion' => $codigoReciente->resumenEvaluacion(),
                    'calificacion_docente' => $codigoReciente->evaluacionDocente?->calificacion,
                ] : null,
            ];
        });

        return $this->pagina('Aula/ActividadesEstudiante', [
            'actividades' => $actividades,
            'filtros' => ['q' => $q],
        ]);
    }

    private function datosActividad(Actividad $actividad): array
    {
        return $actividad->only(['id_actividad', 'nombre_actividad', 'descripcion_actividad', 'instrucciones']) + [
            'fecha_creacion_actividad' => $actividad->fecha_creacion_actividad?->toDateString(),
            'secciones' => $actividad->secciones->map->only(['id_seccion', 'nombre_seccion']),
        ];
    }
}
