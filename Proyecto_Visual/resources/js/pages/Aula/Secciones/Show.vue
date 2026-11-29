<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { nextTick, ref } from 'vue';
import { destroy as eliminarActividad, desvincular } from '@/routes/aula/actividades';
import { create as nuevoCodigo, index as listaCodigos } from '@/routes/aula/codigos';
import { destroy as eliminarMatricula } from '@/routes/aula/estudiantes';
import { destroy as borrarSeccion, index as listaSecciones, show } from '@/routes/aula/secciones';
import AulaLayout from '../../../layouts/AulaLayout.vue';
import FormularioSeccion from '../../../components/aula/FormularioSeccion.vue';
import FormularioActividad from '../../../components/aula/FormularioActividad.vue';
import FormularioEstudiante from '../../../components/aula/FormularioEstudiante.vue';
import MenuAcciones from '../../../components/aula/MenuAcciones.vue';
import Paginador from '../../../components/aula/Paginador.vue';
import type { Actividad, Estudiante, Pagina, Seccion } from '../../../types/aula';

const props = defineProps<{
    seccion: Seccion;
    profesor: string;
    actividades: Pagina<Actividad>;
    estudiantes: Pagina<Estudiante> | null;
    estudiantesDisponibles: Pagina<Pick<Estudiante, 'id_usuario' | 'nombre_usuario' | 'email'>> | null;
    busquedaEstudiante: string;
    filtros: { q: string };
    permisos: { gestionar: boolean };
}>();
const editandoSeccion = ref(false);
const creandoActividad = ref(false);
const editandoId = ref<number | null>(null);
const agregandoEstudiantes = ref(!!props.busquedaEstudiante || (props.estudiantesDisponibles?.current_page ?? 1) > 1);
const accion = useForm({});
const accionEstudiante = useForm({});
const buscar = useForm({ q: props.filtros.q });
const fechaActividad = new Intl.DateTimeFormat('es-CL', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });
const fechaInscripcion = new Intl.DateTimeFormat('es-CL', { day: 'numeric', month: 'short', timeZone: 'UTC' });

function fechaCorta(fecha: string, formato: Intl.DateTimeFormat) {
    return formato.format(new Date(fecha.slice(0, 10) + 'T00:00:00Z'));
}

function iniciales(nombre: string) {
    return nombre.trim().split(/\s+/).slice(0, 2).map(parte => parte.charAt(0)).join('').toUpperCase();
}

async function enfocarCampo(id: string) {
    await nextTick();
    document.getElementById(id)?.querySelector('input')?.focus();
}

function editarActividad(id: number) {
    editandoId.value = editandoId.value === id ? null : id;
    if (editandoId.value !== null) void enfocarCampo(`editar-actividad-${id}`);
}

function eliminarSeccion() {
    if (!window.confirm('¿Eliminar esta sección? Esta acción no se puede deshacer.')) return;
    accion.clearErrors();
    accion.delete(borrarSeccion.url(props.seccion.id_seccion));
}

function quitarActividad(actividad: Actividad, soloVinculo = false) {
    const nombre = actividad.nombre_actividad || `Actividad #${actividad.id_actividad}`;
    const mensaje = soloVinculo
        ? `¿Retirar «${nombre}» de esta sección? Se conservará en sus otras secciones y sus códigos seguirán guardados.`
        : `¿Eliminar «${nombre}»? Las demás actividades de la sección se conservarán.`;
    if (!window.confirm(mensaje)) return;
    accion.clearErrors();
    const ruta = soloVinculo ? desvincular : eliminarActividad;
    accion.delete(ruta.url([props.seccion.id_seccion, actividad.id_actividad]), {
        preserveScroll: true,
        onSuccess: () => { editandoId.value = null; },
    });
}

function retirarEstudiante(estudiante: Estudiante) {
    if (!window.confirm(`¿Retirar a ${estudiante.nombre_usuario} de esta sección? Sus códigos no se eliminarán.`)) return;
    accionEstudiante.clearErrors();
    accionEstudiante.delete(eliminarMatricula.url([props.seccion.id_seccion, estudiante.id_usuario]), { preserveScroll: true });
}

function buscarActividades() {
    editandoId.value = null;
    buscar.get(show.url(props.seccion.id_seccion), { preserveState: true, preserveScroll: true });
}
</script>

<template>
    <AulaLayout
        :titulo="seccion.nombre_seccion || 'Sección sin nombre'"
        :descripcion="`Profesor: ${profesor} · ${seccion.actividades_count} ${seccion.actividades_count === 1 ? 'actividad' : 'actividades'} · ${seccion.estudiantes_count} ${seccion.estudiantes_count === 1 ? 'estudiante' : 'estudiantes'}`"
        activo="secciones"
    >
        <template #antes-titulo>
            <Link :href="listaSecciones.url()" class="detalle-volver">← Mis secciones</Link>
        </template>
        <template #acciones>
            <div v-if="permisos.gestionar" class="detalle-acciones">
                <button type="button" class="btn" aria-controls="edicion-seccion" :aria-expanded="editandoSeccion" @click="editandoSeccion = !editandoSeccion; editandoSeccion && enfocarCampo('edicion-seccion')">
                    {{ editandoSeccion ? 'Cerrar edición' : 'Editar sección' }}
                </button>
                <MenuAcciones etiqueta="Más acciones de la sección">
                    <button type="button" class="opcion-destructiva" :disabled="accion.processing" @click="eliminarSeccion">Eliminar sección</button>
                </MenuAcciones>
                <button type="button" class="btn primary" aria-controls="creacion-actividad" :aria-expanded="creandoActividad" @click="creandoActividad = !creandoActividad; creandoActividad && enfocarCampo('creacion-actividad')">
                    {{ creandoActividad ? 'Cerrar formulario' : 'Crear actividad' }}
                </button>
            </div>
        </template>

        <div class="detalle-seccion">
            <div v-if="Object.keys(accion.errors).length" class="errores" role="alert">
                <p v-for="(error, key) in accion.errors" :key="key">{{ error }}</p>
            </div>
            <div v-if="permisos.gestionar" id="edicion-seccion">
                <FormularioSeccion v-if="editandoSeccion" :key="seccion.id_seccion" :seccion="seccion" @cerrar="editandoSeccion = false" />
            </div>
            <p v-if="seccion.descripcion_seccion" class="descripcion-seccion texto-largo">{{ seccion.descripcion_seccion }}</p>

            <div class="columnas-detalle">
                <section class="seccion-actividades" aria-labelledby="titulo-actividades">
                    <div class="cabecera-detalle">
                        <div class="titulo-grupo">
                            <h2 id="titulo-actividades">Actividades</h2>
                            <span>{{ seccion.actividades_count }} en total</span>
                        </div>
                        <form class="busqueda" role="search" aria-label="Buscar actividades" @submit.prevent="buscarActividades">
                            <input v-model="buscar.q" type="search" maxlength="100" placeholder="Buscar actividad" aria-label="Buscar actividad" />
                            <button type="submit" class="btn" :disabled="buscar.processing">Buscar</button>
                        </form>
                    </div>
                    <p v-if="buscar.errors.q" class="errores" role="alert">{{ buscar.errors.q }}</p>
                    <div v-if="permisos.gestionar" id="creacion-actividad">
                        <FormularioActividad v-if="creandoActividad" :id-seccion="seccion.id_seccion" @cerrar="creandoActividad = false" />
                    </div>

                    <div v-if="actividades.data.length" class="lista-actividades">
                        <article v-for="actividad in actividades.data" :key="actividad.id_actividad" class="tarjeta-actividad" :aria-labelledby="`titulo-actividad-${actividad.id_actividad}`">
                            <header class="cabecera-actividad">
                                <h3 :id="`titulo-actividad-${actividad.id_actividad}`">{{ actividad.nombre_actividad || 'Actividad sin nombre' }}</h3>
                                <time v-if="actividad.fecha_creacion_actividad" :datetime="actividad.fecha_creacion_actividad.slice(0, 10)">
                                    {{ fechaCorta(actividad.fecha_creacion_actividad, fechaActividad) }}
                                </time>
                            </header>
                            <p class="detalle-meta">{{ actividad.codigos_count }} {{ actividad.codigos_count === 1 ? 'código asociado' : 'códigos asociados' }}</p>
                            <p v-if="actividad.descripcion_actividad" class="texto-largo descripcion-actividad">{{ actividad.descripcion_actividad }}</p>
                            <div v-if="actividad.instrucciones" class="instrucciones">
                                <h4>Instrucciones</h4>
                                <p class="texto-largo">{{ actividad.instrucciones }}</p>
                            </div>
                            <p v-if="actividad.secciones_count > 1" class="detalle-meta detalle-compartido">
                                Actividad compartida con otras secciones. Disponible en modo de lectura.
                            </p>

                            <div class="pie-actividad">
                                <Link v-if="permisos.gestionar && actividad.codigos_count > 0" :href="listaCodigos.url({ query: { actividad: actividad.id_actividad, vista: 'estudiantes' } })" class="btn primary">Códigos de estudiantes</Link>
                                <Link v-else :href="nuevoCodigo.url({ query: { actividad: actividad.id_actividad } })" class="btn primary">Crear código</Link>
                                <MenuAcciones :etiqueta="`Más acciones de ${actividad.nombre_actividad || 'la actividad'}`">
                                    <Link v-if="permisos.gestionar && actividad.codigos_count > 0" :href="nuevoCodigo.url({ query: { actividad: actividad.id_actividad } })">Crear código</Link>
                                    <Link :href="listaCodigos.url({ query: { actividad: actividad.id_actividad } })">Mis códigos de esta actividad</Link>
                                    <Link v-if="permisos.gestionar && actividad.codigos_count === 0" :href="listaCodigos.url({ query: { actividad: actividad.id_actividad, vista: 'estudiantes' } })">Códigos de estudiantes</Link>
                                    <button v-if="actividad.permisos.editar" type="button" @click="editarActividad(actividad.id_actividad)">{{ editandoId === actividad.id_actividad ? 'Cerrar edición' : 'Editar actividad' }}</button>
                                    <button v-if="actividad.permisos.editar" type="button" class="opcion-destructiva" :disabled="accion.processing" @click="quitarActividad(actividad)">Eliminar actividad</button>
                                    <button v-if="actividad.permisos.desvincular" type="button" class="opcion-destructiva" :disabled="accion.processing" @click="quitarActividad(actividad, true)">Retirar de esta sección</button>
                                </MenuAcciones>
                            </div>

                            <FormularioActividad
                                v-if="editandoId === actividad.id_actividad && actividad.permisos.editar"
                                :id="`editar-actividad-${actividad.id_actividad}`"
                                class="edicion-actividad"
                                :id-seccion="seccion.id_seccion"
                                :actividad="actividad"
                                @cerrar="editandoId = null"
                            />
                        </article>
                    </div>
                    <div v-else class="vacio">
                        {{ filtros.q ? 'No hay actividades que coincidan con la búsqueda.' : 'Esta sección todavía no tiene actividades.' }}
                    </div>
                    <Paginador :pagina="actividades" />
                </section>

                <aside class="seccion-estudiantes" aria-labelledby="titulo-estudiantes">
                    <div class="cabecera-detalle cabecera-estudiantes">
                        <h2 id="titulo-estudiantes">Estudiantes</h2>
                        <span class="detalle-meta">{{ seccion.estudiantes_count }} {{ seccion.estudiantes_count === 1 ? 'inscrito' : 'inscritos' }}</span>
                    </div>
                    <template v-if="permisos.gestionar && estudiantes">
                        <div v-if="Object.keys(accionEstudiante.errors).length" class="errores" role="alert">
                            <p v-for="(error, key) in accionEstudiante.errors" :key="key">{{ error }}</p>
                        </div>
                        <ul v-if="estudiantes.data.length" class="lista-estudiantes" role="list">
                            <li v-for="estudiante in estudiantes.data" :key="estudiante.id_usuario" class="detalle-fila-estudiante">
                                <span class="inicial-estudiante" aria-hidden="true">{{ iniciales(estudiante.nombre_usuario) }}</span>
                                <div class="datos-estudiante">
                                    <h3>{{ estudiante.nombre_usuario }}</h3>
                                    <p class="detalle-meta">{{ estudiante.email }}</p>
                                    <p v-if="estudiante.fecha_inscripcion" class="detalle-meta">Inscrito el <time :datetime="estudiante.fecha_inscripcion.slice(0, 10)">{{ fechaCorta(estudiante.fecha_inscripcion, fechaInscripcion) }}</time></p>
                                </div>
                                <MenuAcciones :etiqueta="`Más acciones de ${estudiante.nombre_usuario}`">
                                    <button type="button" class="opcion-destructiva" :disabled="accionEstudiante.processing" @click="retirarEstudiante(estudiante)">Retirar estudiante</button>
                                </MenuAcciones>
                            </li>
                        </ul>
                        <p v-else class="detalle-meta sin-estudiantes">Aún no hay estudiantes inscritos.</p>
                        <Paginador :pagina="estudiantes" />
                        <template v-if="estudiantesDisponibles">
                            <button type="button" class="btn agregar-estudiantes" aria-controls="agregar-estudiantes" :aria-expanded="agregandoEstudiantes" @click="agregandoEstudiantes = !agregandoEstudiantes; agregandoEstudiantes && enfocarCampo('agregar-estudiantes')">
                                {{ agregandoEstudiantes ? 'Ocultar formulario' : 'Agregar estudiantes' }}
                            </button>
                            <div v-show="agregandoEstudiantes" id="agregar-estudiantes">
                                <FormularioEstudiante :id-seccion="seccion.id_seccion" :disponibles="estudiantesDisponibles" :busqueda="busquedaEstudiante" :filtro-actividad="filtros.q" />
                            </div>
                        </template>
                    </template>
                    <p v-else class="detalle-meta sin-estudiantes">Estás inscrito en esta sección y puedes consultar sus actividades.</p>
                </aside>
            </div>
        </div>
    </AulaLayout>
</template>

<style>
.aula-app:has(.detalle-seccion) {
    --detalle-texto: #1E1B38;
    --detalle-secundario: #6B627F;
    --detalle-borde: #DED5EF;
    --detalle-superficie: #FFFFFF;
    --detalle-resalte: #F1EDFB;
    --detalle-enlace: #4F26C6;
    --detalle-peligro: #A12F4B;
}

html.dark .aula-app:has(.detalle-seccion) {
    --detalle-texto: #F5F1FF;
    --detalle-secundario: #B7ADCC;
    --detalle-borde: #392F57;
    --detalle-superficie: #1C1833;
    --detalle-resalte: #2B2149;
    --detalle-enlace: #CBB8FF;
    --detalle-peligro: #FFA7B5;
}

.aula-app:has(.detalle-seccion) .aula-encabezado {
    flex-wrap: wrap;
    gap: 16px;
    margin-bottom: 24px;
}

.aula-app:has(.detalle-seccion) .aula-encabezado > div {
    min-width: 0;
}

.aula-app:has(.detalle-seccion) .aula-encabezado h1 {
    color: var(--detalle-texto);
    font-weight: 800;
}

.aula-app:has(.detalle-seccion) .aula-encabezado .muted {
    color: var(--detalle-secundario);
}

.aula-app:has(.detalle-seccion) .aula-acciones-encabezado,
.detalle-acciones {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
}

.aula-app:has(.detalle-seccion) .detalle-volver {
    display: inline-block;
    margin-bottom: 8px;
    color: var(--detalle-enlace);
    font-size: .85rem;
}

.detalle-volver:hover {
    text-decoration: underline;
}

.detalle-acciones .menu-opciones {
    inset-inline-start: 0;
    inset-inline-end: auto;
    width: max-content;
    max-width: min(200px, 45vw);
}

.detalle-seccion {
    container-type: inline-size;
}

.aula-app .descripcion-seccion {
    max-width: 75ch;
    margin-bottom: 24px;
    color: var(--detalle-secundario);
}

.columnas-detalle {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    align-items: start;
    gap: 24px;
}

@container (min-width: 680px) {
    .columnas-detalle {
        grid-template-columns: minmax(0, 2fr) minmax(220px, 1fr);
    }
}

.cabecera-detalle,
.titulo-grupo,
.cabecera-actividad,
.pie-actividad {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
}

.cabecera-detalle,
.cabecera-actividad,
.pie-actividad {
    justify-content: space-between;
}

.cabecera-detalle {
    gap: 8px 16px;
    margin-bottom: 12px;
}

.aula-app .detalle-seccion .cabecera-detalle h2,
.aula-app .detalle-seccion .tarjeta-actividad h3,
.aula-app .detalle-seccion .datos-estudiante h3 {
    color: var(--detalle-texto);
    font-weight: 750;
    line-height: 1.25;
}

.titulo-grupo > span,
.cabecera-actividad time,
.detalle-meta {
    color: var(--detalle-secundario);
    font-size: .8rem;
}

.cabecera-detalle > .busqueda {
    flex: 1 1 220px;
    min-width: 0;
    max-width: 300px;
}

.lista-actividades {
    display: grid;
    gap: 12px;
}

.tarjeta-actividad {
    display: grid;
    gap: 8px;
    padding: 20px;
    border: 1px solid var(--detalle-borde);
    border-radius: 12px;
    background: var(--detalle-superficie);
    color: var(--detalle-texto);
}

.cabecera-actividad {
    align-items: baseline;
}

.cabecera-actividad time {
    flex-shrink: 0;
    font-variant-numeric: tabular-nums;
}

.texto-largo {
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}

.descripcion-actividad,
.detalle-seccion .instrucciones {
    font-size: .9rem;
}

.aula-app .detalle-seccion .instrucciones {
    padding: 12px 14px;
    border: 1px solid var(--detalle-borde);
    border-radius: 8px;
    background: var(--detalle-resalte);
    color: var(--detalle-texto);
}

.detalle-seccion .instrucciones h4 {
    margin-bottom: 4px;
    font-weight: 700;
}

.pie-actividad {
    margin-top: 8px;
}

.detalle-acciones .btn,
.pie-actividad .btn,
.agregar-estudiantes {
    font-weight: 650;
}

.aula-app .edicion-actividad {
    margin: 8px 0 0;
}

.cabecera-estudiantes {
    margin-bottom: 0;
    padding-bottom: 10px;
    border-bottom: 1px solid var(--detalle-borde);
}

.lista-estudiantes {
    margin: 0;
    padding: 0;
    list-style: none;
}

.detalle-fila-estudiante {
    display: grid;
    grid-template-columns: auto minmax(0, 1fr) auto;
    align-items: center;
    gap: 8px;
    padding: 12px 0;
    border-bottom: 1px solid var(--detalle-borde);
}

.inicial-estudiante {
    display: grid;
    place-items: center;
    width: 34px;
    height: 34px;
    border-radius: 8px;
    background: var(--detalle-resalte);
    color: var(--detalle-enlace);
    font-size: .75rem;
    font-weight: 750;
}

.aula-app .detalle-seccion .datos-estudiante h3 {
    font-size: .9rem;
}

.aula-app .detalle-fila-estudiante .menu-acciones summary {
    min-width: 32px;
    min-height: 32px;
    padding: 4px 6px;
}

.aula-app .sin-estudiantes {
    margin-top: 12px;
}

.agregar-estudiantes {
    width: 100%;
    margin-top: 12px;
}

.aula-app .detalle-seccion :focus-visible,
.aula-app .detalle-acciones :focus-visible,
.aula-app .detalle-volver:focus-visible {
    outline-color: var(--detalle-enlace);
}

@media (max-width: 820px) {
    .aula-app:has(.detalle-seccion) {
        grid-template-columns: minmax(0, 1fr);
    }

    .aula-app:has(.detalle-seccion) .menu-navegacion {
        flex-wrap: wrap;
        gap: 8px;
        overflow: visible;
    }
}

@media (max-width: 480px) {
    .tarjeta-actividad {
        padding: 16px;
    }

    .cabecera-detalle > .busqueda {
        max-width: none;
    }
}
</style>
