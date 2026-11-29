<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { nextTick, ref, watch } from 'vue';
import { actividades as rutaActividades } from '@/routes';
import { create as crearCodigo, index as listarCodigos } from '@/routes/aula/codigos';
import { index as listarSecciones, show as verSeccion } from '@/routes/aula/secciones';
import FormularioActividad from '../components/aula/FormularioActividad.vue';
import Paginador from '../components/aula/Paginador.vue';
import AulaLayout from '../layouts/AulaLayout.vue';
import type { Actividad, Pagina, Seccion } from '../types/aula';

type SeccionOpcion = Pick<Seccion, 'id_seccion' | 'nombre_seccion'>;
interface PlantillaActividad {
    nombre_actividad: string;
    descripcion_actividad: string;
    instrucciones: string;
    tema: string;
}

interface ActividadProfesor extends Pick<Actividad, 'id_actividad' | 'nombre_actividad' | 'descripcion_actividad' | 'instrucciones' | 'fecha_creacion_actividad'> {
    secciones: SeccionOpcion[];
    entregas_count: number;
    entregas_con_puntaje_count: number;
}

const props = defineProps<{
    actividades: Pagina<ActividadProfesor>;
    filtros: { q: string };
    secciones: SeccionOpcion[];
}>();

const ideas: PlantillaActividad[] = [
    {
        nombre_actividad: 'Primeros pasos con for',
        tema: 'Ciclos for',
        descripcion_actividad: 'Observa cómo cambia el contador en cada iteración de un ciclo for.',
        instrucciones: 'Identifica el valor inicial del contador. Predice qué valor tomará en cada iteración y comprueba tu respuesta con el depurador.',
    },
    {
        nombre_actividad: 'Recorrido de arreglos',
        tema: 'Arreglos',
        descripcion_actividad: 'Relaciona cada índice con el elemento del arreglo que se está recorriendo.',
        instrucciones: 'Anota el índice y el valor visitado en cada paso. Explica por qué el recorrido termina antes de alcanzar el tamaño del arreglo.',
    },
];

const buscar = useForm({ q: props.filtros.q });
const selectorActividad = ref<HTMLDialogElement | null>(null);
const opcionSeleccionada = ref<PlantillaActividad | null>(ideas[0]);
const creando = ref(false);
const plantilla = ref<PlantillaActividad>();
const zonaFormulario = ref<HTMLElement | null>(null);
const botonCrear = ref<HTMLButtonElement | null>(null);
const formatoFecha = new Intl.DateTimeFormat('es-CL', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });

watch(() => props.filtros.q, q => { buscar.q = q; });

function buscarActividades() {
    buscar.get(rutaActividades.url(), { preserveState: true, preserveScroll: true });
}

function abrirSelector() {
    opcionSeleccionada.value = ideas[0];
    selectorActividad.value?.showModal();
}

async function continuarCreacion() {
    selectorActividad.value?.close();
    plantilla.value = opcionSeleccionada.value ?? undefined;
    creando.value = true;
    await nextTick();
    const campo = zonaFormulario.value?.querySelector<HTMLElement>('select:invalid')
        ?? zonaFormulario.value?.querySelector('input');
    campo?.focus();
}

async function cerrarFormulario() {
    creando.value = false;
    await nextTick();
    botonCrear.value?.focus();
}
</script>

<template>
    <AulaLayout titulo="Actividades" descripcion="Las actividades de tus secciones." activo="actividades">
        <template #acciones>
            <button
                v-if="secciones.length"
                ref="botonCrear"
                type="button"
                class="btn primary"
                aria-haspopup="dialog"
                aria-controls="selector-actividad"
                @click="abrirSelector"
            >
                Crear actividad
            </button>
            <Link v-else :href="listarSecciones.url()" class="btn primary">Ir a mis secciones</Link>
        </template>

        <div class="actividades-profesor">
            <dialog
                v-if="secciones.length"
                id="selector-actividad"
                ref="selectorActividad"
                class="selector-actividad"
                aria-labelledby="titulo-selector-actividad"
                aria-describedby="ayuda-selector-actividad"
            >
                <h2 id="titulo-selector-actividad">Crear actividad</h2>
                <p id="ayuda-selector-actividad" class="meta-actividad-profesor">Parte de un ejemplo editable o empieza con el formulario en blanco.</p>

                <form class="formulario-selector-actividad" @submit.prevent="continuarCreacion">
                    <fieldset>
                        <legend class="sr-only">Punto de partida</legend>
                        <label v-for="(idea, indice) in ideas" :key="idea.nombre_actividad" class="opcion-selector-actividad">
                            <input v-model="opcionSeleccionada" type="radio" name="plantilla-actividad" :value="idea" :autofocus="indice === 0" />
                            <span>
                                <strong>{{ idea.nombre_actividad }}</strong>
                                <span class="tema-selector-actividad meta-actividad-profesor">{{ idea.tema }}</span>
                                <span class="descripcion-selector-actividad meta-actividad-profesor">{{ idea.descripcion_actividad }}</span>
                            </span>
                        </label>
                        <label class="opcion-selector-actividad">
                            <input v-model="opcionSeleccionada" type="radio" name="plantilla-actividad" :value="null" />
                            <span>
                                <strong>Empezar desde cero</strong>
                                <span class="descripcion-selector-actividad meta-actividad-profesor">Escribe tu propio título, descripción e instrucciones.</span>
                            </span>
                        </label>
                    </fieldset>
                    <div class="acciones-selector-actividad">
                        <button type="button" class="btn" @click="selectorActividad?.close()">Cancelar</button>
                        <button type="submit" class="btn primary">Continuar</button>
                    </div>
                </form>
            </dialog>

            <div v-if="secciones.length" id="formulario-profesor-actividad" ref="zonaFormulario">
                <FormularioActividad
                    v-if="creando"
                    :key="plantilla?.nombre_actividad ?? 'nueva'"
                    :secciones="secciones"
                    :plantilla="plantilla"
                    @cerrar="cerrarFormulario"
                />
            </div>

            <div class="barra-actividades-profesor">
                <form class="busqueda" role="search" aria-label="Buscar actividades" @submit.prevent="buscarActividades">
                    <input v-model="buscar.q" type="search" maxlength="100" placeholder="Buscar actividad o sección" aria-label="Buscar actividad o sección" />
                    <button type="submit" class="btn" :disabled="buscar.processing">Buscar</button>
                </form>
                <Link v-if="filtros.q" :href="rutaActividades.url()" class="enlace-actividad-profesor" preserve-scroll>Limpiar búsqueda</Link>
            </div>
            <p v-if="buscar.errors.q" class="errores" role="alert">{{ buscar.errors.q }}</p>

            <ul v-if="actividades.data.length" class="lista-actividades-profesor" role="list">
                <li v-for="actividad in actividades.data" :key="actividad.id_actividad" class="fila-actividad-profesor">
                    <div class="identidad-actividad-profesor">
                        <h2>{{ actividad.nombre_actividad || 'Actividad sin nombre' }}</h2>
                        <div class="secciones-actividad-profesor meta-actividad-profesor">
                            <Link v-for="seccion in actividad.secciones" :key="seccion.id_seccion" :href="verSeccion.url(seccion.id_seccion)" class="enlace-actividad-profesor">
                                {{ seccion.nombre_seccion || 'Sección sin nombre' }}
                            </Link>
                            <span v-if="actividad.secciones.length" aria-hidden="true">·</span>
                            <time v-if="actividad.fecha_creacion_actividad" :datetime="actividad.fecha_creacion_actividad">
                                {{ formatoFecha.format(new Date(actividad.fecha_creacion_actividad + 'T00:00:00Z')) }}
                            </time>
                            <span v-else>Sin fecha</span>
                        </div>
                    </div>
                    <p class="meta-actividad-profesor">
                        {{ actividad.entregas_count }} {{ actividad.entregas_count === 1 ? 'código' : 'códigos' }} de estudiantes
                        <span v-if="actividad.entregas_con_puntaje_count"> · {{ actividad.entregas_con_puntaje_count }} con puntaje</span>
                    </p>
                    <div class="accion-actividad-profesor">
                        <Link v-if="actividad.entregas_count" :href="listarCodigos.url({ query: { actividad: actividad.id_actividad, vista: 'estudiantes' } })" class="btn">
                            Códigos de estudiantes
                        </Link>
                        <Link v-else :href="crearCodigo.url({ query: { actividad: actividad.id_actividad } })" class="btn">Crear código</Link>
                    </div>
                    <details v-if="actividad.descripcion_actividad || actividad.instrucciones" class="detalle-actividad-profesor">
                        <summary>{{ actividad.instrucciones ? 'Ver instrucciones' : 'Ver descripción' }}</summary>
                        <div>
                            <p v-if="actividad.descripcion_actividad">{{ actividad.descripcion_actividad }}</p>
                            <p v-if="actividad.instrucciones">{{ actividad.instrucciones }}</p>
                        </div>
                    </details>
                </li>
            </ul>
            <p v-else class="vacio">
                {{ filtros.q ? 'No hay actividades que coincidan con la búsqueda.' : (secciones.length ? 'Todavía no has creado actividades en tus secciones.' : 'Crea una sección para publicar tu primera actividad.') }}
            </p>
            <Paginador :pagina="actividades" />

            <p v-if="secciones.length && !creando" class="ayuda-actividades-profesor meta-actividad-profesor">
                Puedes partir de un ejemplo al crear una actividad.
            </p>
        </div>
    </AulaLayout>
</template>

<style scoped>
.actividades-profesor {
    --actividades-texto: #1E1B38;
    --actividades-secundario: #6B627F;
    --actividades-borde: #DED5EF;
    --actividades-resalte: #F1EDFB;
    --actividades-panel: #FFFFFF;
    --actividades-enlace: #4F26C6;
    --actividades-seleccion: #7455EF;
    container-type: inline-size;
}

html.dark .actividades-profesor {
    --actividades-texto: #F5F1FF;
    --actividades-secundario: #B7ADCC;
    --actividades-borde: #362C50;
    --actividades-resalte: #282044;
    --actividades-panel: #1C1833;
    --actividades-enlace: #CBB8FF;
    --actividades-seleccion: #A78BFA;
}

.barra-actividades-profesor,
.secciones-actividad-profesor,
.acciones-selector-actividad {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px 16px;
}

.barra-actividades-profesor {
    margin-bottom: 8px;
}

.barra-actividades-profesor .busqueda {
    flex: 1 1 240px;
    min-width: 0;
    max-width: 360px;
}

.lista-actividades-profesor {
    margin: 0;
    padding: 0;
    list-style: none;
    border-top: 1px solid var(--actividades-borde);
}

.fila-actividad-profesor {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(115px, .55fr) 10.5rem;
    align-items: center;
    gap: 8px 16px;
    min-height: 64px;
    padding: 12px 8px;
    border-bottom: 1px solid var(--actividades-borde);
    overflow-wrap: anywhere;
}

.aula-app .actividades-profesor h2 {
    color: var(--actividades-texto);
    font-weight: 750;
    line-height: 1.3;
}

.aula-app .identidad-actividad-profesor h2 {
    font-size: 1.1rem;
}

.secciones-actividad-profesor {
    gap: 2px 8px;
    margin-top: 2px;
}

.aula-app .actividades-profesor .enlace-actividad-profesor,
.aula-app .detalle-actividad-profesor summary {
    color: var(--actividades-enlace);
    font-size: .825rem;
}

.enlace-actividad-profesor:hover {
    text-decoration: underline;
    text-underline-offset: 3px;
}

.meta-actividad-profesor {
    color: var(--actividades-secundario);
    font-size: .825rem;
    font-variant-numeric: tabular-nums;
}

.accion-actividad-profesor {
    justify-self: end;
}

.aula-app .actividades-profesor .btn {
    font-weight: 650;
}

.aula-app .detalle-actividad-profesor {
    grid-column: 1 / -1;
    margin: 0;
}

.detalle-actividad-profesor summary {
    width: fit-content;
}

.detalle-actividad-profesor > div {
    display: grid;
    gap: 8px;
    max-width: 75ch;
    margin-top: 8px;
    padding: 12px 16px;
    border-radius: 8px;
    background: var(--actividades-resalte);
    color: var(--actividades-texto);
    white-space: pre-wrap;
}

.aula-app .ayuda-actividades-profesor {
    margin-top: 16px;
}

.selector-actividad {
    position: fixed;
    inset: 0;
    width: min(480px, calc(100% - 32px));
    max-height: calc(100dvh - 32px);
    margin: auto;
    padding: clamp(16px, 4vw, 24px);
    overflow: auto;
    border: 1px solid var(--actividades-borde);
    border-radius: 14px;
    background: var(--actividades-panel);
    color: var(--actividades-texto);
    box-shadow: 0 16px 48px #10091C45;
}

.selector-actividad::backdrop {
    background: #0E0A1B99;
}

.aula-app .selector-actividad h2 {
    margin-bottom: 8px;
}

.formulario-selector-actividad {
    margin-top: 16px;
}

.formulario-selector-actividad fieldset {
    display: grid;
    gap: 6px;
    min-width: 0;
    padding: 0;
    border: 0;
}

.opcion-selector-actividad {
    display: grid;
    grid-template-columns: auto minmax(0, 1fr);
    align-items: start;
    gap: 10px;
    padding: 10px 12px;
    border: 1px solid var(--actividades-borde);
    border-radius: 8px;
    cursor: pointer;
}

.opcion-selector-actividad:has(input:checked) {
    border-color: var(--actividades-seleccion);
    background: var(--actividades-resalte);
}

.opcion-selector-actividad input {
    margin-top: 4px;
    accent-color: var(--actividades-seleccion);
}

.tema-selector-actividad {
    margin-inline-start: 6px;
}

.descripcion-selector-actividad {
    display: block;
    margin-top: 2px;
}

.acciones-selector-actividad {
    justify-content: flex-end;
    margin-top: 16px;
}

.aula-app .actividades-profesor :focus-visible {
    outline-color: var(--actividades-enlace);
}

@container (max-width: 620px) {
    .fila-actividad-profesor {
        grid-template-columns: minmax(0, 1fr) auto;
        padding-inline: 0;
    }

    .identidad-actividad-profesor {
        grid-column: 1 / -1;
    }

    .accion-actividad-profesor {
        max-width: 100%;
    }
}

@container (max-width: 350px) {
    .fila-actividad-profesor {
        grid-template-columns: 1fr;
    }

    .accion-actividad-profesor {
        justify-self: start;
    }
}
</style>

<style>
.aula-app:has(.actividades-profesor) .aula-encabezado {
    flex-wrap: wrap;
    gap: 16px;
}

.aula-app:has(.actividades-profesor) .aula-encabezado h1 {
    font-weight: 800;
}

@media (max-width: 820px) {
    .aula-app:has(.actividades-profesor) {
        grid-template-columns: minmax(0, 1fr);
    }

    .aula-app:has(.actividades-profesor) .menu-navegacion {
        flex-wrap: wrap;
        gap: 8px;
        overflow: visible;
    }

    .aula-app:has(.actividades-profesor) .aula-acciones-encabezado {
        flex-wrap: wrap;
        gap: 8px;
    }
}
</style>
