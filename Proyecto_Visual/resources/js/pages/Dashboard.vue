<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { depurador, logout } from '@/routes';
import { index as misCodigos } from '@/routes/aula/codigos';
import { index as misSecciones } from '@/routes/aula/secciones';
import type { Auth, Usuario } from '@/types';
import type { Actividad } from '@/types/aula';
import BarraLateral from '../components/BarraLateral.vue';
import BotonModoOscuro from '../components/BotonModoOscuro.vue';

const props = defineProps<{
    auth?: Auth;
    usuario?: Usuario;
    actividadesRecientes: Pick<Actividad, 'id_actividad' | 'nombre_actividad' | 'fecha_creacion_actividad'>[];
}>();

const usuarioActual = computed(() => props.usuario ?? props.auth?.user ?? null);
const nombreUsuario = computed(() => usuarioActual.value?.nombre_usuario || 'Usuario');
const cerrandoSesion = ref(false);

function cerrarSesion() {
    if (cerrandoSesion.value) return;

    cerrandoSesion.value = true;
    router.post(logout.url(), {}, { onFinish: () => { cerrandoSesion.value = false; } });
}
</script>

<template>
    <div class="dashboard-app dashboard-inicio">
        <Head title="Inicio - Depurador Visual" />
        <BarraLateral pestana-activa="inicio" />

        <main class="contenido-principal inicio-contenido">
            <header class="encabezado-superior">
                <div class="saludo">
                    <h1>Hola, {{ nombreUsuario }}</h1>
                    <p>Elige dónde continuar tu práctica.</p>
                </div>
                <div class="acciones-encabezado">
                    <BotonModoOscuro />
                    <button type="button" class="boton-salir" :disabled="cerrandoSesion" @click="cerrarSesion">
                        {{ cerrandoSesion ? 'Cerrando sesión…' : 'Cerrar sesión' }}
                    </button>
                </div>
            </header>

            <div class="inicio-tareas">
                <section class="tarjeta-hero" aria-labelledby="hero-title">
                    <div class="hero-info">
                        <h2 id="hero-title">Contador y acumulador</h2>
                        <p class="hero-temas">Ejemplo guiado · Bucles y condiciones</p>
                        <p class="hero-descripcion">Predice cómo cambia el contador y cuándo termina el ciclo.</p>
                        <Link :href="depurador.url()" class="inicio-enlace btn-hero">
                            Abrir depurador <span aria-hidden="true">→</span>
                        </Link>
                    </div>

                    <svg class="hero-watermark" viewBox="0 0 320 220" fill="none" aria-hidden="true">
                        <path d="M20 180 H90 V110 H170 V50 H270" stroke="white" stroke-width="18" stroke-linecap="round" stroke-linejoin="round" />
                        <circle cx="170" cy="110" r="38" fill="white" opacity=".4" />
                        <circle cx="170" cy="110" r="20" fill="#D7C4FF" />
                    </svg>
                </section>

                <div class="inicio-modulos">
                    <section class="tarjeta-modulo" aria-labelledby="mis-secciones-titulo">
                        <h2 id="mis-secciones-titulo">Mis secciones</h2>
                        <p>Consulta las actividades de tus secciones.</p>
                        <Link :href="misSecciones.url()" class="inicio-enlace">Ver secciones</Link>
                    </section>

                    <section class="tarjeta-modulo" aria-labelledby="mis-codigos-titulo">
                        <h2 id="mis-codigos-titulo">Mis códigos</h2>
                        <p>Retoma un programa guardado.</p>
                        <Link :href="misCodigos.url()" class="inicio-enlace">Ver mis códigos</Link>
                    </section>
                </div>

                <section class="seccion-reciente" aria-labelledby="actividad-reciente-titulo">
                    <h2 id="actividad-reciente-titulo">Actividad reciente</h2>
                    <ul v-if="actividadesRecientes.length" class="lista-reciente">
                        <li v-for="actividad in actividadesRecientes" :key="actividad.id_actividad" class="fila-actividad-reciente">
                            <div>
                                <h3>{{ actividad.nombre_actividad || 'Actividad sin nombre' }}</h3>
                                <time v-if="actividad.fecha_creacion_actividad" :datetime="actividad.fecha_creacion_actividad">
                                    {{ actividad.fecha_creacion_actividad }}
                                </time>
                            </div>
                            <Link
                                :href="misCodigos.url({ query: { actividad: actividad.id_actividad } })"
                                :aria-label="`Ver mis códigos de ${actividad.nombre_actividad || 'la actividad sin nombre'}`"
                                class="inicio-enlace"
                            >
                                Ver mis códigos
                            </Link>
                        </li>
                    </ul>
                    <p v-else>Todavía no hay actividad reciente.</p>
                </section>
            </div>
        </main>
    </div>
</template>
