<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { watch } from 'vue';
import { actividades as rutaActividades, depurador } from '@/routes';
import { create as crearCodigo, index as listarCodigos } from '@/routes/aula/codigos';
import { show as verSeccion } from '@/routes/aula/secciones';
import AulaLayout from '../../layouts/AulaLayout.vue';
import Paginador from '../../components/aula/Paginador.vue';
import { ejemplosDepuracion } from '../../lib/ejemplosDepuracion';
import type { Actividad, Pagina, ResumenEvaluacion, Seccion } from '../../types/aula';

interface ActividadEstudiante extends Pick<Actividad, 'id_actividad' | 'nombre_actividad' | 'descripcion_actividad' | 'instrucciones' | 'fecha_creacion_actividad'> {
    secciones: Pick<Seccion, 'id_seccion' | 'nombre_seccion'>[];
    codigos_propios_count: number;
    codigo_reciente: {
        id_codigo: number;
        evaluacion: ResumenEvaluacion | null;
        calificacion_docente: string | null;
    } | null;
}

const props = defineProps<{
    actividades: Pagina<ActividadEstudiante>;
    filtros: { q: string };
}>();

const buscar = useForm({ q: props.filtros.q });
const formatoFecha = new Intl.DateTimeFormat('es-CL', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });
const formatoNota = new Intl.NumberFormat('es-CL', { minimumFractionDigits: 1, maximumFractionDigits: 1 });

watch(() => props.filtros.q, q => { buscar.q = q; });

function buscarActividades() {
    buscar.get(rutaActividades.url(), { preserveState: true, preserveScroll: true });
}
</script>

<template>
    <AulaLayout titulo="Actividades" descripcion="Las actividades de tus secciones." activo="actividades">
        <div class="actividades-estudiante">
            <div class="barra-actividades-estudiante">
                <form class="busqueda" role="search" aria-label="Buscar actividades" @submit.prevent="buscarActividades">
                    <input v-model="buscar.q" type="search" maxlength="100" placeholder="Buscar actividad o sección" aria-label="Buscar actividad o sección" />
                    <button type="submit" class="btn" :disabled="buscar.processing">Buscar</button>
                </form>
                <Link v-if="filtros.q" :href="rutaActividades.url()" class="enlace-actividad" preserve-scroll>Limpiar búsqueda</Link>
            </div>
            <p v-if="buscar.errors.q" class="errores" role="alert">{{ buscar.errors.q }}</p>

            <ul v-if="actividades.data.length" class="listado-actividades-estudiante" role="list">
                <li v-for="actividad in actividades.data" :key="actividad.id_actividad" class="fila-actividad-estudiante">
                    <div class="identidad-actividad-estudiante">
                        <h2>{{ actividad.nombre_actividad || 'Actividad sin nombre' }}</h2>
                        <div class="secciones-actividad-estudiante">
                            <Link v-for="seccion in actividad.secciones" :key="seccion.id_seccion" :href="verSeccion.url(seccion.id_seccion)" class="enlace-actividad">
                                {{ seccion.nombre_seccion || 'Sección sin nombre' }}
                            </Link>
                        </div>
                    </div>

                    <p class="fecha-actividad-estudiante">
                        <time v-if="actividad.fecha_creacion_actividad" :datetime="actividad.fecha_creacion_actividad">
                            {{ formatoFecha.format(new Date(actividad.fecha_creacion_actividad + 'T00:00:00Z')) }}
                        </time>
                        <span v-else>Sin fecha</span>
                    </p>

                    <div class="progreso-actividad-estudiante">
                        <span v-if="!actividad.codigo_reciente" class="estado-actividad-estudiante estado-sin-codigo">Sin código</span>
                        <template v-else>
                            <span v-if="actividad.codigo_reciente.evaluacion && actividad.codigo_reciente.evaluacion.total > 0" class="estado-actividad-estudiante estado-con-puntaje">
                                <span class="sr-only">Puntaje del depurador:</span>
                                {{ actividad.codigo_reciente.evaluacion.aciertos }}/{{ actividad.codigo_reciente.evaluacion.total }}
                                · {{ Math.round(actividad.codigo_reciente.evaluacion.aciertos * 100 / actividad.codigo_reciente.evaluacion.total) }} %
                            </span>
                            <span v-else class="estado-actividad-estudiante">Código guardado</span>
                            <Link
                                v-if="actividad.codigo_reciente.calificacion_docente !== null"
                                :href="depurador.url(actividad.codigo_reciente.id_codigo) + '#evaluacion-docente'"
                                class="enlace-actividad"
                            >
                                Nota docente {{ formatoNota.format(Number(actividad.codigo_reciente.calificacion_docente)) }}
                            </Link>
                        </template>
                    </div>

                    <div class="acciones-actividad-estudiante">
                        <Link v-if="actividad.codigo_reciente" :href="depurador.url(actividad.codigo_reciente.id_codigo)" class="btn">
                            Abrir en depurador
                        </Link>
                        <Link v-else :href="crearCodigo.url({ query: { actividad: actividad.id_actividad } })" class="btn">
                            Crear código
                        </Link>
                        <Link
                            v-if="actividad.codigos_propios_count > 1"
                            :href="listarCodigos.url({ query: { actividad: actividad.id_actividad } })"
                            class="enlace-actividad"
                        >
                            Ver {{ actividad.codigos_propios_count }} códigos
                        </Link>
                    </div>

                    <details v-if="actividad.descripcion_actividad || actividad.instrucciones" class="actividad-instrucciones">
                        <summary>{{ actividad.instrucciones ? 'Ver instrucciones' : 'Ver descripción' }}</summary>
                        <div>
                            <p v-if="actividad.descripcion_actividad">{{ actividad.descripcion_actividad }}</p>
                            <p v-if="actividad.instrucciones">{{ actividad.instrucciones }}</p>
                        </div>
                    </details>
                </li>
            </ul>
            <p v-else class="vacio">
                {{ filtros.q ? 'No hay actividades que coincidan con la búsqueda.' : 'Todavía no tienes actividades en tus secciones.' }}
            </p>
            <Paginador :pagina="actividades" />

            <section class="practica-actividades-estudiante" aria-labelledby="practica-actividades-titulo">
                <div>
                    <h2 id="practica-actividades-titulo">Ejemplos para practicar</h2>
                    <p>{{ ejemplosDepuracion.length }} ejemplos guiados · Práctica libre</p>
                </div>
                <Link :href="depurador.url()" class="enlace-actividad">Ver ejemplos <span aria-hidden="true">→</span></Link>
            </section>
        </div>
    </AulaLayout>
</template>

<style scoped>
.actividades-estudiante {
    --actividad-texto: #1E1B38;
    --actividad-secundario: #6B627F;
    --actividad-borde: #DED5EF;
    --actividad-resalte: #F1EDFB;
    --actividad-enlace: #4F26C6;
    --actividad-pendiente: #805010;
    --actividad-puntaje: #206248;
    container-type: inline-size;
}

html.dark .actividades-estudiante {
    --actividad-texto: #F5F1FF;
    --actividad-secundario: #B7ADCC;
    --actividad-borde: #362C50;
    --actividad-resalte: #1C1833;
    --actividad-enlace: #CBB8FF;
    --actividad-pendiente: #FFCC76;
    --actividad-puntaje: #77E1B4;
}

.barra-actividades-estudiante,
.secciones-actividad-estudiante,
.practica-actividades-estudiante {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px 16px;
}

.barra-actividades-estudiante {
    margin-bottom: 8px;
}

.barra-actividades-estudiante .busqueda {
    flex: 1 1 240px;
    min-width: 0;
    max-width: 360px;
}

.listado-actividades-estudiante {
    margin: 0;
    padding: 0;
    list-style: none;
    border-top: 1px solid var(--actividad-borde);
}

.fila-actividad-estudiante {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(85px, .28fr) minmax(120px, .48fr) 10rem;
    align-items: center;
    gap: 8px 16px;
    min-height: 76px;
    padding: 14px 8px;
    border-bottom: 1px solid var(--actividad-borde);
    overflow-wrap: anywhere;
}

.aula-app .actividades-estudiante .identidad-actividad-estudiante h2 {
    color: var(--actividad-texto);
    font-size: 1.1rem;
    font-weight: 750;
    line-height: 1.3;
}

.secciones-actividad-estudiante {
    gap: 2px 12px;
    margin-top: 2px;
}

.aula-app .actividades-estudiante .enlace-actividad {
    color: var(--actividad-enlace);
    font-size: .825rem;
}

.aula-app .actividades-estudiante .enlace-actividad:hover {
    text-decoration: underline;
    text-underline-offset: 3px;
}

.fecha-actividad-estudiante,
.progreso-actividad-estudiante,
.practica-actividades-estudiante p {
    color: var(--actividad-secundario);
    font-size: .825rem;
    font-variant-numeric: tabular-nums;
}

.progreso-actividad-estudiante,
.acciones-actividad-estudiante {
    display: grid;
    gap: 4px;
    justify-items: start;
}

.estado-actividad-estudiante::before {
    display: inline-block;
    width: 5px;
    height: 5px;
    margin-inline-end: 6px;
    border-radius: 50%;
    background: currentColor;
    content: '';
    vertical-align: .15em;
}

.estado-sin-codigo {
    color: var(--actividad-pendiente);
}

.estado-con-puntaje {
    color: var(--actividad-puntaje);
}

.acciones-actividad-estudiante {
    justify-items: end;
    text-align: end;
}

.aula-app .acciones-actividad-estudiante .btn {
    font-weight: 650;
}

.aula-app .actividad-instrucciones {
    grid-column: 1 / -1;
    margin: 0;
}

.aula-app .actividad-instrucciones summary {
    width: fit-content;
    color: var(--actividad-enlace);
    font-size: .8rem;
}

.actividad-instrucciones > div {
    display: grid;
    gap: 8px;
    max-width: 75ch;
    margin-top: 8px;
    padding: 12px 16px;
    border-radius: 8px;
    background: var(--actividad-resalte);
    color: var(--actividad-texto);
    white-space: pre-wrap;
}

.practica-actividades-estudiante {
    justify-content: space-between;
    margin-top: 24px;
    padding: 12px 16px;
    border: 1px solid var(--actividad-borde);
    border-radius: 10px;
    background: var(--actividad-resalte);
}

.aula-app .actividades-estudiante .practica-actividades-estudiante h2 {
    color: var(--actividad-texto);
    font-size: .875rem;
    font-weight: 700;
}

.aula-app .actividades-estudiante :focus-visible {
    outline-color: var(--actividad-enlace);
}

@container (max-width: 620px) {
    .fila-actividad-estudiante {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        padding-inline: 0;
    }

    .identidad-actividad-estudiante,
    .acciones-actividad-estudiante {
        grid-column: 1 / -1;
    }

    .acciones-actividad-estudiante {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 8px 16px;
        text-align: start;
    }
}
</style>

<style>
.aula-app:has(.actividades-estudiante) .aula-encabezado {
    flex-wrap: wrap;
    gap: 16px;
}

.aula-app:has(.actividades-estudiante) .aula-encabezado h1 {
    font-weight: 800;
}

@media (max-width: 820px) {
    .aula-app:has(.actividades-estudiante) {
        grid-template-columns: minmax(0, 1fr);
    }

    .aula-app:has(.actividades-estudiante) .menu-navegacion {
        flex-wrap: wrap;
        gap: 8px;
        overflow: visible;
    }

    .aula-app:has(.actividades-estudiante) .aula-acciones-encabezado {
        flex-wrap: wrap;
        gap: 8px;
    }
}
</style>
