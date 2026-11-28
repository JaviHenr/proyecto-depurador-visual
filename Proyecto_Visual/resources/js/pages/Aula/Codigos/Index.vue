<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import { depurador } from '@/routes';
import { create, destroy, index } from '@/routes/aula/codigos';
import AulaLayout from '../../../layouts/AulaLayout.vue';
import MenuAcciones from '../../../components/aula/MenuAcciones.vue';
import Paginador from '../../../components/aula/Paginador.vue';
import type { ActividadOpcion, CodigoResumen, Pagina } from '../../../types/aula';

type Tipo = 'todos' | 'actividades' | 'personales';
type Vista = 'mios' | 'estudiantes';

const props = defineProps<{
    codigos: Pagina<CodigoResumen>;
    actividades: ActividadOpcion[];
    filtros: { q: string; actividad: number | null; vista: Vista; tipo: Tipo };
    conteoPropios: Record<Tipo, number> | null;
    totalEntregas: number | null;
    conPuntaje: number | null;
    vista: Vista;
    puedeVerEstudiantes: boolean;
}>();

const tipos: { valor: Tipo; etiqueta: string }[] = [
    { valor: 'todos', etiqueta: 'Todos' },
    { valor: 'actividades', etiqueta: 'De actividades' },
    { valor: 'personales', etiqueta: 'Personales' },
];
const viendoEntregas = computed(() => props.vista === 'estudiantes');
const actividadActiva = computed(() => props.actividades.find(actividad => actividad.id_actividad === props.filtros.actividad));
const nombreActividad = computed(() => actividadActiva.value?.nombre_actividad
    || props.codigos.data.find(codigo => codigo.id_actividad === props.filtros.actividad)?.actividad_nombre
    || `Actividad #${props.filtros.actividad}`);
const buscar = useForm({ ...props.filtros });
const borrado = useForm({});
const formatoFecha = new Intl.DateTimeFormat('es-CL', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });
const formatoNota = new Intl.NumberFormat('es-CL', { minimumFractionDigits: 1, maximumFractionDigits: 1 });

watch(() => props.filtros, ({ q, actividad, tipo, vista }) => {
    Object.assign(buscar, { q, actividad, tipo, vista });
});

function buscarCodigos() {
    buscar.get(index.url(), { preserveState: true, preserveScroll: true });
}

function iniciales(nombre: string) {
    return nombre.trim().split(/\s+/).slice(0, 2).map(parte => parte.charAt(0)).join('').toUpperCase();
}

function eliminar(codigo: CodigoResumen) {
    if (!window.confirm(`¿Eliminar «${codigo.nombre_codigo || 'Código sin nombre'}»? Esta acción no se puede deshacer.`)) return;
    borrado.clearErrors();
    borrado.delete(destroy.url(codigo.id_codigo), { preserveScroll: true });
}
</script>

<template>
    <AulaLayout
        :titulo="viendoEntregas ? 'Códigos' : 'Mis códigos'"
        :descripcion="viendoEntregas ? 'Consulta las entregas asociadas a las actividades de tus secciones.' : 'Guarda tus programas y ábrelos en el depurador visual.'"
        activo="codigos"
    >
        <template #acciones>
            <Link :href="create.url()" class="btn primary crear-codigo-listado">Crear código</Link>
        </template>

        <div class="catalogo-codigos" :class="{ 'vista-entregas': viendoEntregas }">
            <nav v-if="puedeVerEstudiantes" class="vistas-codigos" aria-label="Vistas de códigos">
                <Link :href="index.url()" :aria-current="!viendoEntregas ? 'page' : undefined">Mis códigos</Link>
                <Link :href="index.url({ query: { vista: 'estudiantes' } })" :aria-current="viendoEntregas ? 'page' : undefined">
                    Códigos de estudiantes <span>{{ totalEntregas }}</span>
                </Link>
            </nav>

            <div class="controles-codigos">
                <nav v-if="!viendoEntregas" class="tipos-codigo" aria-label="Filtrar por tipo de código">
                    <Link
                        v-for="tipo in tipos"
                        :key="tipo.valor"
                        :href="index.url({ query: { tipo: tipo.valor === 'todos' ? undefined : tipo.valor, q: filtros.q || undefined } })"
                        :aria-current="filtros.actividad === null && filtros.tipo === tipo.valor ? 'page' : undefined"
                        preserve-scroll
                    >
                        {{ tipo.etiqueta }} <span>{{ conteoPropios?.[tipo.valor] ?? 0 }}</span>
                    </Link>
                </nav>

                <form
                    class="filtros-codigo"
                    :class="{ 'filtros-entregas': viendoEntregas }"
                    role="search"
                    aria-label="Buscar códigos"
                    @submit.prevent="buscarCodigos"
                >
                    <label v-if="viendoEntregas" class="filtro-actividad-codigo">
                        Actividad
                        <select v-model="buscar.actividad" :disabled="buscar.processing" @change="buscarCodigos">
                            <option :value="null">Todas las actividades</option>
                            <option v-if="filtros.actividad !== null && !actividadActiva" :value="filtros.actividad">Actividad no disponible</option>
                            <option v-for="actividad in actividades" :key="actividad.id_actividad" :value="actividad.id_actividad">
                                {{ actividad.nombre_actividad || `Actividad #${actividad.id_actividad}` }}
                            </option>
                        </select>
                    </label>
                    <div class="busqueda">
                        <input v-model="buscar.q" type="search" maxlength="100" placeholder="Buscar por nombre o archivo" aria-label="Buscar por nombre o archivo" />
                        <button type="submit" class="btn" :disabled="buscar.processing">Buscar</button>
                    </div>
                </form>
            </div>
            <p v-if="buscar.errors.q" class="errores" role="alert">{{ buscar.errors.q }}</p>

            <div v-if="!viendoEntregas && filtros.actividad !== null" class="actividad-codigo-activa">
                <span>Actividad: <strong>{{ nombreActividad }}</strong></span>
                <Link :href="index.url({ query: { q: filtros.q || undefined } })" preserve-scroll>Quitar filtro de actividad</Link>
            </div>
            <div v-if="Object.keys(borrado.errors).length" class="errores" role="alert">
                <p v-for="(error, key) in borrado.errors" :key="key">{{ error }}</p>
            </div>

            <p class="resumen-codigos" aria-live="polite">
                {{ codigos.total }} {{ codigos.total === 1 ? 'código' : 'códigos' }}
                <template v-if="viendoEntregas"> de estudiantes<span v-if="actividadActiva"> en {{ nombreActividad }}</span> · {{ conPuntaje }} con puntaje</template>
                <template v-else-if="codigos.total"> · los más recientes primero</template>
            </p>

            <template v-if="codigos.data.length">
                <div class="cabecera-codigos columnas-codigo" aria-hidden="true">
                    <span v-if="viendoEntregas">Estudiante</span>
                    <span>Código</span>
                    <span v-if="!viendoEntregas">Actividad</span>
                    <span>Último puntaje</span>
                    <span>Fecha</span>
                </div>
                <ul class="filas-codigos" role="list">
                    <li v-for="codigo in codigos.data" :key="codigo.id_codigo" class="fila-codigo columnas-codigo">
                        <div v-if="viendoEntregas" class="autor-codigo">
                            <span class="inicial-codigo" aria-hidden="true">{{ iniciales(codigo.autor_nombre) }}</span>
                            <div>
                                <span class="sr-only">Estudiante:</span>
                                <strong>{{ codigo.autor_nombre }}</strong>
                                <p v-if="codigo.autor_email" class="meta-codigo">{{ codigo.autor_email }}</p>
                            </div>
                        </div>
                        <div class="identidad-codigo">
                            <h2>{{ codigo.nombre_codigo || 'Código sin nombre' }}</h2>
                            <p class="meta-codigo">{{ codigo.nombre_archivo || 'Sin nombre de archivo' }}</p>
                            <p v-if="viendoEntregas && filtros.actividad === null && codigo.actividad_nombre" class="meta-codigo">{{ codigo.actividad_nombre }}</p>
                        </div>
                        <p v-if="!viendoEntregas" class="meta-codigo actividad-fila-codigo">
                            <span class="sr-only">Actividad:</span>
                            {{ codigo.id_actividad ? (codigo.actividad_nombre || `Actividad #${codigo.id_actividad}`) : 'Personal' }}
                        </p>
                        <div class="puntaje-codigo meta-codigo">
                            <span class="sr-only">Último puntaje:</span>
                            <span v-if="codigo.evaluacion && codigo.evaluacion.total > 0">
                                {{ codigo.evaluacion.aciertos }}/{{ codigo.evaluacion.total }} · {{ Math.round(codigo.evaluacion.aciertos * 100 / codigo.evaluacion.total) }} %
                            </span>
                            <span v-else-if="viendoEntregas" class="sin-intento">Sin intento</span>
                            <span v-else><span aria-hidden="true">—</span><span class="sr-only">Sin intento</span></span>
                            <div v-if="codigo.estado_entrega" class="estado-entrega-codigo">
                                <span :class="{ 'entrega-evaluada': codigo.estado_entrega === 'evaluada' }">
                                    {{ codigo.estado_entrega === 'evaluada' ? 'Evaluada' : 'Pendiente de evaluación' }}
                                </span>
                                <strong v-if="codigo.calificacion_docente != null">
                                    Nota {{ formatoNota.format(Number(codigo.calificacion_docente)) }}
                                </strong>
                            </div>
                        </div>
                        <div class="fecha-fila-codigo meta-codigo">
                            <span class="sr-only">Fecha:</span>
                            <time v-if="codigo.fecha_creacion_codigo" :datetime="codigo.fecha_creacion_codigo">
                                {{ formatoFecha.format(new Date(codigo.fecha_creacion_codigo.slice(0, 10) + 'T00:00:00Z')) }}
                            </time>
                            <span v-else>Sin fecha</span>
                        </div>
                        <div class="acciones-fila-codigo">
                            <Link :href="depurador.url(codigo.id_codigo)" class="btn abrir-codigo-listado">
                                {{ viendoEntregas ? 'Ver en depurador' : 'Abrir en depurador' }}
                            </Link>
                            <MenuAcciones v-if="!viendoEntregas && codigo.permisos.editar" :etiqueta="`Más acciones de ${codigo.nombre_codigo || 'este código'}`">
                                <Link :href="depurador.url(codigo.id_codigo, { query: { editar: 1 } })">Editar código</Link>
                                <button type="button" class="opcion-destructiva" :disabled="borrado.processing" @click="eliminar(codigo)">Eliminar código</button>
                            </MenuAcciones>
                            <Link
                                v-if="viendoEntregas || codigo.estado_entrega === 'evaluada'"
                                :href="depurador.url(codigo.id_codigo, { query: { evaluar: viendoEntregas ? 1 : undefined } }) + '#evaluacion-docente'"
                                class="enlace-evaluacion-codigo"
                            >
                                {{ viendoEntregas ? (codigo.estado_entrega === 'evaluada' ? 'Editar evaluación' : 'Evaluar entrega') : 'Ver evaluación' }}
                            </Link>
                        </div>
                    </li>
                </ul>
            </template>
            <div v-else class="vacio">
                {{ filtros.q || filtros.actividad !== null || filtros.tipo !== 'todos'
                    ? 'No hay códigos que coincidan con los filtros.'
                    : (viendoEntregas ? 'Todavía no hay códigos de estudiantes disponibles en tus secciones.' : 'Todavía no has guardado códigos. Crea el primero para comenzar.') }}
            </div>
            <Paginador :pagina="codigos" />
        </div>
    </AulaLayout>
</template>

<style scoped>
.catalogo-codigos {
    --detalle-texto: #1E1B38;
    --detalle-borde: #DED5EF;
    --detalle-superficie: #FFFFFF;
    --detalle-resalte: #F1EDFB;
    --detalle-peligro: #A12F4B;
    --codigos-secundario: #6B627F;
    --codigos-acento: #4F26C6;
    --codigos-pendiente: #805010;
    container-type: inline-size;
}

html.dark .catalogo-codigos {
    --detalle-texto: #F5F1FF;
    --detalle-borde: #392F57;
    --detalle-superficie: #231C43;
    --detalle-resalte: #2C2250;
    --detalle-peligro: #FFA7B5;
    --codigos-secundario: #B7ADCC;
    --codigos-acento: #CBB8FF;
    --codigos-pendiente: #FFCC76;
}

.aula-app .catalogo-codigos :focus-visible {
    outline-color: var(--codigos-acento);
}

.vistas-codigos,
.tipos-codigo,
.controles-codigos,
.filtros-codigo,
.filtro-actividad-codigo,
.actividad-codigo-activa,
.acciones-fila-codigo {
    display: flex;
    align-items: center;
    gap: 8px;
}

.vistas-codigos {
    flex-wrap: wrap;
    gap: 8px 20px;
    margin-bottom: 16px;
    border-bottom: 1px solid var(--detalle-borde);
}

.aula-app .vistas-codigos a {
    padding: 8px 2px;
    border-bottom: 2px solid transparent;
    color: var(--codigos-secundario);
    font-size: .875rem;
    font-weight: 650;
}

.aula-app .vistas-codigos a[aria-current] {
    border-color: var(--codigos-acento);
    color: var(--detalle-texto);
}

.vistas-codigos span,
.tipos-codigo span {
    color: var(--codigos-secundario);
    font-variant-numeric: tabular-nums;
}

.controles-codigos {
    flex-wrap: wrap;
    justify-content: space-between;
    gap: 16px;
    margin-bottom: 16px;
}

.tipos-codigo {
    display: grid;
    grid-template-columns: repeat(3, auto);
    gap: 0;
    align-items: stretch;
    max-width: 100%;
    border: 1px solid var(--detalle-borde);
    border-radius: 9px;
}

.aula-app .tipos-codigo a {
    display: grid;
    grid-auto-flow: column;
    align-items: center;
    justify-content: center;
    gap: 4px;
    padding: 8px clamp(6px, 1.3cqi, 14px);
    color: var(--detalle-texto);
    font-size: .825rem;
    line-height: 1.35;
    text-align: center;
}

.tipos-codigo a:first-child {
    border-radius: 8px 0 0 8px;
}

.tipos-codigo a:last-child {
    border-radius: 0 8px 8px 0;
}

.aula-app .tipos-codigo a[aria-current],
.tipos-codigo a:hover {
    background: var(--detalle-resalte);
}

.aula-app .tipos-codigo a[aria-current] {
    color: var(--codigos-acento);
    font-weight: 750;
}

.filtros-codigo {
    flex: 1 1 295px;
    flex-wrap: wrap;
    justify-content: flex-end;
    gap: 8px 16px;
    min-width: 0;
}

.filtros-entregas {
    justify-content: space-between;
}

.filtros-codigo .busqueda {
    flex: 1 1 265px;
    max-width: 350px;
}

.filtro-actividad-codigo {
    max-width: 100%;
    color: var(--codigos-secundario);
    font-size: .825rem;
}

.filtro-actividad-codigo select {
    width: min(235px, 55cqi);
    text-overflow: ellipsis;
}

.actividad-codigo-activa {
    flex-wrap: wrap;
    justify-content: space-between;
    gap: 8px 16px;
    margin-bottom: 16px;
    padding: 8px 12px;
    border: 1px solid var(--detalle-borde);
    border-radius: 8px;
    background: var(--detalle-resalte);
    color: var(--detalle-texto);
    font-size: .85rem;
}

.aula-app .catalogo-codigos .actividad-codigo-activa a {
    color: var(--codigos-acento);
}

.aula-app .resumen-codigos {
    margin-bottom: 8px;
    color: var(--codigos-secundario);
    font-size: .85rem;
    font-variant-numeric: tabular-nums;
}

.columnas-codigo {
    display: grid;
    grid-template-columns: minmax(0, 1.35fr) minmax(0, 1fr) minmax(94px, .8fr) minmax(80px, .6fr) 11.75rem;
    align-items: center;
    gap: 16px;
    padding-inline: 8px;
}

.vista-entregas .columnas-codigo {
    grid-template-columns: minmax(0, 1.35fr) minmax(0, 1fr) minmax(94px, .8fr) minmax(80px, .6fr) 9.5rem;
}

.cabecera-codigos {
    padding-block: 8px;
    color: var(--codigos-secundario);
    font-size: .7rem;
    font-weight: 650;
    letter-spacing: .065em;
    text-transform: uppercase;
}

.filas-codigos {
    margin: 0;
    padding: 0;
    list-style: none;
    border-top: 1px solid var(--detalle-borde);
}

.fila-codigo {
    min-height: 76px;
    padding-block: 14px;
    border-bottom: 1px solid var(--detalle-borde);
    overflow-wrap: anywhere;
}

.fila-codigo:focus-within {
    background: var(--detalle-resalte);
}

.aula-app .catalogo-codigos .identidad-codigo h2 {
    color: var(--detalle-texto);
    font-size: .95rem;
    font-weight: 750;
    line-height: 1.3;
}

.meta-codigo {
    color: var(--codigos-secundario);
    font-size: .8rem;
    font-variant-numeric: tabular-nums;
}

.autor-codigo {
    display: grid;
    grid-template-columns: auto minmax(0, 1fr);
    align-items: center;
    gap: 8px;
    color: var(--detalle-texto);
    font-size: .875rem;
}

.inicial-codigo {
    display: grid;
    place-items: center;
    width: 34px;
    height: 34px;
    border-radius: 8px;
    background: var(--detalle-resalte);
    color: var(--codigos-acento);
    font-size: .75rem;
    font-weight: 750;
}

.sin-intento {
    color: var(--codigos-pendiente);
}

.sin-intento::before {
    display: inline-block;
    width: 6px;
    height: 6px;
    margin-inline-end: 6px;
    border-radius: 50%;
    background: currentColor;
    content: '';
    vertical-align: .1em;
}

.acciones-fila-codigo {
    justify-content: flex-end;
    flex-wrap: wrap;
}

.estado-entrega-codigo {
    display: flex;
    flex-wrap: wrap;
    gap: 2px 6px;
    margin-top: 4px;
    color: var(--codigos-pendiente);
}

.estado-entrega-codigo .entrega-evaluada,
.estado-entrega-codigo strong {
    color: var(--codigos-acento);
}

.aula-app .catalogo-codigos .enlace-evaluacion-codigo {
    flex-basis: 100%;
    color: var(--codigos-acento);
    font-size: .825rem;
    font-weight: 650;
    text-align: end;
}

.enlace-evaluacion-codigo:hover {
    text-decoration: underline;
    text-underline-offset: 3px;
}

.aula-app .abrir-codigo-listado,
.aula-app .crear-codigo-listado {
    font-weight: 650;
}

@container (max-width: 680px) {
    .cabecera-codigos {
        display: none;
    }

    .columnas-codigo,
    .vista-entregas .columnas-codigo {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 8px 16px;
    }

    .identidad-codigo,
    .autor-codigo,
    .acciones-fila-codigo {
        grid-column: 1 / -1;
    }

    .acciones-fila-codigo {
        justify-content: space-between;
        flex-wrap: wrap;
    }

    .vista-entregas .acciones-fila-codigo {
        justify-content: flex-start;
    }

    .aula-app .catalogo-codigos .enlace-evaluacion-codigo {
        text-align: start;
    }
}

@container (max-width: 440px) {
    .filtros-codigo,
    .filtros-codigo .busqueda {
        max-width: none;
        justify-content: flex-start;
    }
}
</style>

<style>
.aula-app:has(.catalogo-codigos) .aula-encabezado,
.aula-app:has(.catalogo-codigos) .aula-acciones-encabezado {
    flex-wrap: wrap;
    gap: 8px;
}

.aula-app:has(.catalogo-codigos) .aula-encabezado h1 {
    font-weight: 800;
}

@media (max-width: 820px) {
    .aula-app:has(.catalogo-codigos) {
        grid-template-columns: minmax(0, 1fr);
    }

    .aula-app:has(.catalogo-codigos) .menu-navegacion {
        flex-wrap: wrap;
        gap: 8px;
        overflow: visible;
    }
}
</style>
