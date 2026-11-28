<?php

namespace App\Http\Controllers\Aula;

use App\Http\EvaluacionCodigo;
use App\Http\MotorSemantico;
use App\Http\ParserAst;
use App\Models\Aula\Actividad;
use App\Models\Aula\Codigo;
use App\Models\Aula\EvaluacionDocente;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Response;

class CodigoController extends AulaController
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Codigo::class);
        $filtros = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'actividad' => ['nullable', 'integer', 'min:1'],
            'vista' => ['nullable', Rule::in(['mios', 'estudiantes'])],
            'tipo' => ['nullable', Rule::in(['todos', 'actividades', 'personales'])],
        ]);
        $q = $filtros['q'] ?? '';
        $actividadId = isset($filtros['actividad']) ? (int) $filtros['actividad'] : null;
        $usuario = $request->user();
        $puedeVerEstudiantes = $usuario->rol === 'profesor';
        $vista = $puedeVerEstudiantes ? ($filtros['vista'] ?? 'mios') : 'mios';
        $tipo = $vista === 'mios' && $actividadId === null ? ($filtros['tipo'] ?? 'todos') : 'todos';

        $propios = Codigo::query()->where('codigo.id_usuario', $usuario->getAuthIdentifier());
        $entregas = Codigo::query()->deEstudiantesVisiblesPara($usuario);
        $conteoPropios = $vista === 'mios' ? $propios->clone()->toBase()->selectRaw(
            'COUNT(*) AS todos, COUNT(id_actividad) AS actividades, COUNT(*) - COUNT(id_actividad) AS personales'
        )->first() : null;

        $consulta = ($vista === 'estudiantes' ? $entregas : $propios)->clone()
            ->select(['id_codigo', 'id_actividad', 'id_usuario', 'nombre_codigo', 'nombre_archivo', 'formato', 'fecha_creacion_codigo', 'evaluacion'])
            ->when($q !== '', fn (Builder $query) => $query->where(fn (Builder $busqueda) => $busqueda
                ->whereRaw('LOWER(nombre_codigo) LIKE ?', ['%'.mb_strtolower($q).'%'])
                ->orWhereRaw('LOWER(nombre_archivo) LIKE ?', ['%'.mb_strtolower($q).'%'])
                ->when($vista === 'estudiantes', fn (Builder $porAutor) => $porAutor
                    ->orWhereHas('autor', fn (Builder $autor) => $autor
                        ->whereRaw('LOWER(nombre_usuario) LIKE ?', ['%'.mb_strtolower($q).'%'])
                        ->orWhereRaw('LOWER(email) LIKE ?', ['%'.mb_strtolower($q).'%'])))))
            ->when($actividadId !== null, fn (Builder $query) => $query->where('id_actividad', $actividadId))
            ->when($tipo === 'actividades', fn (Builder $query) => $query->whereNotNull('id_actividad'))
            ->when($tipo === 'personales', fn (Builder $query) => $query->whereNull('id_actividad'));

        $conPuntaje = $vista === 'estudiantes' ? $consulta->clone()->whereNotNull('evaluacion')->count() : null;
        $codigos = $consulta->with([
            'autor' => fn ($autor) => $autor->select(['id_usuario', 'nombre_usuario', 'email']),
            'actividad' => fn ($actividad) => $actividad->select(['id_actividad', 'nombre_actividad']),
            'evaluacionDocente:id_codigo,calificacion',
        ])->orderByDesc('fecha_creacion_codigo')->orderByDesc('id_codigo')->paginate(15)->withQueryString();
        $codigos->through(fn (Codigo $codigo) => $codigo->only([
            'id_codigo', 'id_actividad', 'id_usuario', 'nombre_codigo', 'nombre_archivo',
            'formato', 'fecha_creacion_codigo',
        ]) + [
            'evaluacion' => $codigo->resumenEvaluacion(),
            'autor_nombre' => $codigo->autor?->nombre_usuario ?? 'Usuario',
            'autor_email' => $codigo->autor?->email,
            'actividad_nombre' => $codigo->actividad?->nombre_actividad,
            'calificacion_docente' => $codigo->evaluacionDocente?->calificacion,
            'estado_entrega' => match (true) {
                $codigo->evaluacionDocente !== null => 'evaluada',
                $codigo->id_actividad !== null && ($vista === 'estudiantes' || $usuario->rol === 'estudiante') => 'pendiente',
                default => null,
            },
            'permisos' => ['editar' => Gate::allows('update', $codigo)],
        ]);

        return $this->pagina('Aula/Codigos/Index', [
            'codigos' => $codigos,
            'actividades' => $vista === 'estudiantes' || $actividadId !== null
                ? Actividad::query()->visiblesPara($usuario)
                    ->when($vista === 'mios', fn (Builder $query) => $query->whereKey($actividadId))
                    ->orderBy('nombre_actividad')->orderBy('id_actividad')->get(['id_actividad', 'nombre_actividad'])
                : [],
            'filtros' => ['q' => $q, 'actividad' => $actividadId, 'vista' => $vista, 'tipo' => $tipo],
            'conteoPropios' => $conteoPropios,
            'totalEntregas' => $puedeVerEstudiantes ? $entregas->count() : null,
            'conPuntaje' => $conPuntaje,
            'vista' => $vista,
            'puedeVerEstudiantes' => $puedeVerEstudiantes,
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', Codigo::class);
        $datos = $request->validate(['actividad' => ['nullable', 'integer', Rule::exists('actividad', 'id_actividad')]]);
        $actividadId = isset($datos['actividad']) ? (int) $datos['actividad'] : null;
        $this->autorizarAsociacion($actividadId);

        return $this->editor($request, null, $actividadId);
    }

    public function store(Request $request, ParserAst $parser): RedirectResponse
    {
        Gate::authorize('create', Codigo::class);
        $datos = $this->datos($request);
        $this->autorizarAsociacion(isset($datos['id_actividad']) ? (int) $datos['id_actividad'] : null);
        $traza = $parser->generar($datos['contenido_codigo']);
        $codigo = DB::transaction(function () use ($request, $datos, $traza) {
            $actividadId = isset($datos['id_actividad']) ? (int) $datos['id_actividad'] : null;
            $this->autorizarAsociacion($actividadId, bloquear: true);
            $codigo = new Codigo(Arr::except($datos, ['id_actividad']));
            $codigo->id_usuario = $request->user()->getAuthIdentifier();
            $codigo->id_actividad = $actividadId;
            $codigo->fecha_creacion_codigo = now()->toDateString();
            $codigo->traza_json = $traza;
            $codigo->save();

            return $codigo;
        });

        return to_route('depurador', ['codigo' => $codigo])
            ->with('aula_status', 'Código y traza guardados. Ya puedes iniciar el recorrido.');
    }

    public function edit(Codigo $codigo): RedirectResponse
    {
        Gate::authorize('view', $codigo);

        return to_route('depurador', ['codigo' => $codigo]);
    }

    public function depurador(Request $request, ?Codigo $codigo = null): Response
    {
        Gate::authorize('viewAny', Codigo::class);
        if ($codigo) {
            Gate::authorize('view', $codigo);
            $codigo->load(['autor', 'actividad', 'evaluacionDocente']);
        }
        $puedeEditar = $codigo !== null && Gate::allows('update', $codigo);
        $puedeEvaluar = $codigo !== null && Gate::allows('evaluar', $codigo);
        $evaluacion = $codigo?->evaluacionDocente;

        return $this->pagina('DepuradorVisual', [
            'codigo' => $codigo ? $codigo->only([
                'id_codigo', 'id_actividad', 'id_usuario', 'nombre_codigo', 'nombre_archivo',
                'formato', 'contenido_codigo', 'fecha_creacion_codigo', 'traza_json',
            ]) + [
                'evaluacion' => $codigo->resumenEvaluacion(),
                'huella' => $codigo->huella(),
                'huella_traza' => is_array($codigo->traza_json) ? MotorSemantico::huellaTraza($codigo->traza_json) : null,
            ] : null,
            'autorCodigo' => $codigo ? [
                'nombre' => $codigo->autor?->nombre_usuario ?? 'Usuario',
                'email' => $codigo->autor?->email,
            ] : null,
            'actividadCodigo' => $codigo?->actividad?->nombre_actividad,
            'permisosCodigo' => ['editar' => $puedeEditar],
            'abrirEditor' => $puedeEditar && $request->boolean('editar'),
            'puedeEvaluar' => $puedeEvaluar,
            'abrirEvaluacion' => $puedeEvaluar && $request->boolean('evaluar'),
            'evaluacionDocente' => $evaluacion ? $evaluacion->only([
                'calificacion', 'comentarios_generales', 'observaciones_codigo', 'revision',
            ]) + [
                'codigo_modificado' => ! hash_equals($evaluacion->huella_contenido, $codigo->huellaContenido()),
            ] : null,
        ]);
    }

    public function evaluar(Request $request, Codigo $codigo): RedirectResponse
    {
        Gate::authorize('evaluar', $codigo);
        $datos = $request->validateWithBag('evaluacionDocente', [
            'calificacion' => ['required', 'numeric', 'between:1,7', 'decimal:0,1'],
            'comentarios_generales' => ['nullable', 'string', 'max:3000'],
            'observaciones_codigo' => ['nullable', 'string', 'max:3000'],
            'huella' => ['required', 'string', 'size:64', 'regex:/^[a-f0-9]+$/'],
            'revision' => ['required', 'integer', 'min:0'],
        ], [
            'calificacion.required' => 'Ingresa una calificación.',
            'calificacion.numeric' => 'Ingresa una calificación numérica.',
            'calificacion.between' => 'La calificación debe estar entre 1,0 y 7,0.',
            'calificacion.decimal' => 'Ingresa la calificación con un decimal como máximo.',
        ]);

        DB::transaction(function () use ($codigo, $datos, $request): void {
            $entrega = Codigo::query()->lockForUpdate()->findOrFail($codigo->getKey());
            Gate::authorize('evaluar', $entrega);
            if (! hash_equals($entrega->huella(), $datos['huella'])) {
                throw ValidationException::withMessages([
                    'huella' => 'La entrega cambió. Recarga la página para revisar su versión actual antes de guardar.',
                ])->errorBag('evaluacionDocente');
            }

            $evaluacion = $entrega->evaluacionDocente()->first() ?? new EvaluacionDocente;
            if (($evaluacion->revision ?? 0) !== (int) $datos['revision']) {
                throw ValidationException::withMessages([
                    'revision' => 'La evaluación cambió. Recarga la página para consultar la versión guardada.',
                ])->errorBag('evaluacionDocente');
            }

            $evaluacion->forceFill([
                'calificacion' => $datos['calificacion'],
                'comentarios_generales' => $datos['comentarios_generales'] ?? null,
                'observaciones_codigo' => $datos['observaciones_codigo'] ?? null,
                'id_codigo' => $entrega->getKey(),
                'id_actividad' => $entrega->id_actividad,
                'id_profesor' => $request->user()->getAuthIdentifier(),
                'huella_contenido' => $entrega->huellaContenido(),
                'revision' => (int) $datos['revision'] + 1,
            ])->save();
        });

        return to_route('depurador', $codigo)->with('aula_status', 'Evaluación docente guardada. La entrega está evaluada.');
    }

    public function update(Request $request, Codigo $codigo, ParserAst $parser): RedirectResponse
    {
        Gate::authorize('update', $codigo);
        $datos = $this->datos($request);
        $request->validate(['huella' => ['required', 'string', 'size:64', 'regex:/^[a-f0-9]+$/']]);
        $actividadId = isset($datos['id_actividad']) ? (int) $datos['id_actividad'] : null;
        if (! hash_equals($codigo->huella(), (string) $request->input('huella'))) {
            throw ValidationException::withMessages(['huella' => 'Este código cambió en otra pestaña. Vuelve a abrirlo antes de guardar.']);
        }
        if ($actividadId !== $codigo->id_actividad) {
            $this->autorizarAsociacion($actividadId);
        }
        $traza = $parser->generar($datos['contenido_codigo']);
        DB::transaction(function () use ($request, $codigo, $datos, $actividadId, $traza) {
            // Orden de bloqueos compartido con ActividadController: actividad, luego código.
            $destino = $actividadId === null ? null
                : Actividad::query()->lockForUpdate()->findOrFail($actividadId);
            $actual = Codigo::query()->lockForUpdate()->findOrFail($codigo->getKey());
            Gate::authorize('update', $actual);
            if (! hash_equals($actual->huella(), (string) $request->input('huella'))) {
                throw ValidationException::withMessages(['huella' => 'Este código cambió en otra pestaña. Copia tus cambios y vuelve a abrirlo antes de guardar.']);
            }
            // Se puede conservar una asociación existente, incluso si ya no es seleccionable.
            if ($actividadId !== $actual->id_actividad && $destino !== null) {
                Gate::authorize('view', $destino);
            }
            $versionEvaluada = EvaluacionCodigo::version($actual);
            $actual->fill(Arr::except($datos, ['id_actividad']));
            $actual->id_actividad = $actividadId;
            $actual->traza_json = $traza;
            if (! hash_equals($versionEvaluada, EvaluacionCodigo::version($actual))) {
                $actual->evaluacion = null;
            }
            $actual->save();
        });

        return to_route('depurador', ['codigo' => $codigo])->with('aula_status', 'Código y traza actualizados.');
    }

    public function destroy(Codigo $codigo): RedirectResponse
    {
        Gate::authorize('delete', $codigo);
        $this->eliminarRegistro($codigo, 'No se puede eliminar: otros registros utilizan este código.');

        return to_route('aula.codigos.index')->with('aula_status', 'Código eliminado.');
    }

    private function datos(Request $request): array
    {
        return $request->validate([
            'nombre_codigo' => ['required', 'string', 'max:150'],
            'nombre_archivo' => ['required', 'string', 'max:200', 'ends_with:.py'],
            'formato' => ['required', Rule::in(['py'])],
            'contenido_codigo' => ['required', 'string', 'max:5000'],
            'id_actividad' => ['present', 'nullable', 'integer', Rule::exists('actividad', 'id_actividad')],
        ]);
    }

    private function autorizarAsociacion(?int $actividadId, bool $bloquear = false): void
    {
        if ($actividadId === null) {
            return;
        }
        $query = Actividad::query();
        if ($bloquear) {
            $query->lockForUpdate();
        }
        Gate::authorize('view', $query->findOrFail($actividadId));
    }

    private function editor(Request $request, ?Codigo $codigo, ?int $actividadId): Response
    {
        return $this->pagina('Aula/Codigos/Edit', [
            'codigo' => $codigo ? $codigo->toArray() + ['huella' => $codigo->huella()] : null,
            'actividades' => Actividad::query()->visiblesPara($request->user())
                ->orderBy('nombre_actividad')->get(['id_actividad', 'nombre_actividad']),
            'inicial' => ['id_actividad' => $actividadId],
        ]);
    }
}
