<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { computed, nextTick, ref } from 'vue';
import { index, show } from '@/routes/aula/secciones';
import AulaLayout from '../../../layouts/AulaLayout.vue';
import FormularioSeccion from '../../../components/aula/FormularioSeccion.vue';
import Paginador from '../../../components/aula/Paginador.vue';
import type { Pagina, Seccion } from '../../../types/aula';

const props = defineProps<{
    secciones: Pagina<Seccion>;
    filtros: { q: string };
    puedeCrear: boolean;
}>();
const creando = ref(false);
const botonCrear = ref<HTMLButtonElement | null>(null);
const formulario = ref<HTMLElement | null>(null);
const buscar = useForm({ q: props.filtros.q });

const resumen = computed(() => {
    const filas = props.secciones.data;
    const actividades = filas.reduce((total, seccion) => total + seccion.actividades_count, 0);
    const estudiantes = filas.reduce((total, seccion) => total + seccion.estudiantes_count, 0);

    return [
        `${filas.length} ${filas.length === 1 ? 'sección' : 'secciones'}`,
        `${actividades} ${actividades === 1 ? 'actividad' : 'actividades'}`,
        `${estudiantes} ${estudiantes === 1 ? 'estudiante' : 'estudiantes'}`,
    ].join(' · ');
});

async function abrirFormulario() {
    creando.value = true;
    await nextTick();
    formulario.value?.querySelector('input')?.focus();
}

async function cerrarFormulario() {
    creando.value = false;
    await nextTick();
    botonCrear.value?.focus();
}
</script>

<template>
    <AulaLayout titulo="Mis secciones" descripcion="Organiza tus secciones y consulta las actividades de cada una." activo="secciones">
        <template #acciones>
            <button
                v-if="puedeCrear"
                ref="botonCrear"
                type="button"
                class="btn primary crear-seccion"
                aria-controls="formulario-seccion"
                :aria-expanded="creando"
                @click="creando ? cerrarFormulario() : abrirFormulario()"
            >
                {{ creando ? 'Cerrar formulario' : 'Crear sección' }}
            </button>
        </template>

        <div class="listado-secciones">
            <div class="barra-secciones">
                <p class="resumen-secciones" aria-live="polite">
                    {{ secciones.last_page > 1 ? 'En esta página · ' : '' }}{{ resumen }}
                </p>
                <form class="busqueda" role="search" aria-label="Buscar secciones" @submit.prevent="buscar.get(index.url(), { preserveState: true })">
                    <input v-model="buscar.q" type="search" maxlength="100" aria-label="Buscar sección" placeholder="Buscar por nombre" />
                    <button type="submit" class="btn" :disabled="buscar.processing">Buscar</button>
                </form>
            </div>

            <div v-if="puedeCrear" v-show="creando" id="formulario-seccion" ref="formulario">
                <FormularioSeccion v-if="creando" @cerrar="cerrarFormulario" />
            </div>

            <template v-if="secciones.data.length">
                <div class="cabecera-secciones columnas-seccion" aria-hidden="true">
                    <span>Sección</span>
                    <span>Actividades</span>
                    <span>Estudiantes</span>
                </div>
                <ul class="filas-secciones" role="list">
                    <li v-for="seccion in secciones.data" :key="seccion.id_seccion" class="fila-seccion columnas-seccion">
                        <div class="identidad-seccion">
                            <h2>{{ seccion.nombre_seccion || 'Sección sin nombre' }}</h2>
                            <p v-if="seccion.descripcion_seccion">{{ seccion.descripcion_seccion }}</p>
                        </div>
                        <span class="conteo-seccion">
                            {{ seccion.actividades_count }} {{ seccion.actividades_count === 1 ? 'actividad' : 'actividades' }}
                        </span>
                        <span class="conteo-seccion">
                            {{ seccion.estudiantes_count }} {{ seccion.estudiantes_count === 1 ? 'estudiante' : 'estudiantes' }}
                        </span>
                        <Link
                            :href="show.url(seccion.id_seccion)"
                            class="btn abrir-seccion"
                            :aria-label="`Abrir sección: ${seccion.nombre_seccion || 'Sección sin nombre'}`"
                        >
                            Abrir sección
                        </Link>
                    </li>
                </ul>
            </template>

            <div v-else class="vacio">
                {{ filtros.q ? 'No hay secciones que coincidan con la búsqueda.' : (puedeCrear ? 'Crea tu primera sección para comenzar.' : 'No tienes secciones disponibles.') }}
            </div>

            <Paginador :pagina="secciones" />
        </div>
    </AulaLayout>
</template>

<style scoped>
.listado-secciones {
    --secciones-texto: #1E1B38;
    --secciones-secundario: #6B627F;
    --secciones-borde: #DED5EF;
    --secciones-enlace: #4F26C6;
    --secciones-hover: #F1EDFB;
    container-type: inline-size;
}

html.dark .listado-secciones {
    --secciones-texto: #F5F1FF;
    --secciones-secundario: #B7ADCC;
    --secciones-borde: #392F57;
    --secciones-enlace: #CBB8FF;
    --secciones-hover: #2C2250;
}

.aula-app:has(.listado-secciones) .crear-seccion {
    flex-shrink: 0;
    font-weight: 650;
}

.barra-secciones {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    margin-bottom: 16px;
}

.resumen-secciones,
.conteo-seccion {
    font-variant-numeric: tabular-nums;
}

.resumen-secciones {
    color: var(--secciones-secundario);
    font-size: .85rem;
}

.barra-secciones .busqueda {
    flex: 1 1 280px;
    min-width: 0;
    max-width: 350px;
}

.filas-secciones {
    margin: 0;
    padding: 0;
    list-style: none;
    border-top: 1px solid var(--secciones-borde);
}

.columnas-seccion {
    display: grid;
    grid-template-columns: minmax(0, 1.35fr) minmax(6.75rem, .65fr) minmax(6.75rem, .65fr) 9.5rem;
    gap: 16px;
    align-items: center;
    padding-inline: 8px;
}

.cabecera-secciones {
    padding-block: 8px;
    color: var(--secciones-secundario);
    font-size: .7rem;
    font-weight: 650;
    letter-spacing: .065em;
    text-transform: uppercase;
}

.fila-seccion {
    min-height: 76px;
    padding-block: 14px;
    border-bottom: 1px solid var(--secciones-borde);
    overflow-wrap: anywhere;
}

.fila-seccion:focus-within {
    background: var(--secciones-hover);
}

.aula-app .listado-secciones .identidad-seccion h2 {
    color: var(--secciones-texto);
    font-size: .95rem;
    font-weight: 750;
    line-height: 1.3;
}

.identidad-seccion p,
.conteo-seccion {
    color: var(--secciones-secundario);
    font-size: .8rem;
}

.aula-app .listado-secciones .abrir-seccion {
    font-weight: 650;
    justify-self: end;
}

.aula-app .listado-secciones :focus-visible {
    outline-color: var(--secciones-enlace);
}

@container (max-width: 680px) {
    .cabecera-secciones {
        display: none;
    }

    .barra-secciones .busqueda {
        max-width: none;
    }

    .fila-seccion {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 8px 16px;
    }

    .identidad-seccion,
    .abrir-seccion {
        grid-column: 1 / -1;
    }

    .aula-app .listado-secciones .abrir-seccion {
        justify-self: start;
    }
}
</style>

<style>
.aula-app:has(.listado-secciones) .aula-acciones-encabezado {
    flex-wrap: wrap;
    gap: 8px;
}

.aula-app:has(.listado-secciones) .aula-encabezado {
    flex-wrap: wrap;
}

.aula-app:has(.listado-secciones) .aula-encabezado h1 {
    font-weight: 800;
}

@media (max-width: 820px) {
    .aula-app:has(.listado-secciones) {
        grid-template-columns: minmax(0, 1fr);
    }

    .aula-app:has(.listado-secciones) .menu-navegacion {
        flex-wrap: wrap;
        gap: 8px;
        overflow: visible;
    }
}
</style>
