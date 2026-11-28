<?php

namespace App\Http\Controllers;

use App\Models\Aula\Actividad;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Muestra el panel de control principal de la aplicación.
     */
    public function index(Request $request): Response
    {
        $usuario = $request->user();
        $actividadesRecientes = Actividad::query()->visiblesPara($usuario)
            ->orderByDesc('fecha_creacion_actividad')
            ->orderByDesc('id_actividad')
            ->limit(5)
            ->get(['id_actividad', 'nombre_actividad', 'fecha_creacion_actividad'])
            ->map(fn (Actividad $actividad): array => [
                'id_actividad' => $actividad->id_actividad,
                'nombre_actividad' => $actividad->nombre_actividad,
                'fecha_creacion_actividad' => $actividad->fecha_creacion_actividad?->toDateString(),
            ]);

        return Inertia::render('Dashboard', [
            'usuario' => $usuario,
            'actividadesRecientes' => $actividadesRecientes,
        ]);
    }
}
