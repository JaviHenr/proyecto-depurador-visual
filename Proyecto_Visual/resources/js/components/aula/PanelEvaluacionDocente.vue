<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { nextTick, ref, watch } from 'vue';
import { evaluar } from '@/routes/aula/codigos';
import type { EvaluacionDocente } from '@/types/aula';

const props = defineProps<{
    idCodigo: number;
    huella: string;
    evaluacion: EvaluacionDocente | null;
    puedeEvaluar: boolean;
    abrir: boolean;
}>();

const abierta = ref(props.abrir);
const campoNota = ref<HTMLInputElement | null>(null);
const botonEdicion = ref<HTMLButtonElement | null>(null);
const formatoNota = new Intl.NumberFormat('es-CL', { minimumFractionDigits: 1, maximumFractionDigits: 1 });

function datosFormulario() {
    return {
        calificacion: props.evaluacion?.calificacion.replace('.', ',') ?? '',
        comentarios_generales: props.evaluacion?.comentarios_generales ?? '',
        observaciones_codigo: props.evaluacion?.observaciones_codigo ?? '',
        revision: props.evaluacion?.revision ?? 0,
        huella: props.huella,
    };
}

const form = useForm(datosFormulario());

watch([() => props.evaluacion?.revision, () => props.huella], () => {
    form.defaults(datosFormulario()).reset();
});

async function abrirFormulario() {
    abierta.value = true;
    await nextTick();
    campoNota.value?.focus();
}

async function cerrarFormulario() {
    abierta.value = false;
    form.resetAndClearErrors();
    await nextTick();
    botonEdicion.value?.focus();
}

function guardar() {
    form.transform(datos => ({ ...datos, calificacion: datos.calificacion.trim().replace(',', '.') }))
        .put(evaluar.url(props.idCodigo), {
            errorBag: 'evaluacionDocente',
            preserveScroll: true,
            onSuccess: cerrarFormulario,
        });
}
</script>

<template>
    <section id="evaluacion-docente" class="dv-panel evaluacion-docente" aria-labelledby="titulo-evaluacion-docente">
        <header class="dv-panel-cabecera">
            <div class="evaluacion-docente-estado">
                <h2 id="titulo-evaluacion-docente">Evaluación docente</h2>
                <span v-if="evaluacion" class="dv-etiqueta">Entrega evaluada</span>
                <span v-else class="dv-etiqueta">Pendiente de evaluación</span>
            </div>
            <button
                v-if="puedeEvaluar && !abierta"
                ref="botonEdicion"
                type="button"
                class="dv-boton"
                aria-controls="formulario-evaluacion-docente"
                :aria-expanded="abierta"
                @click="abrirFormulario"
            >
                {{ evaluacion ? 'Editar evaluación' : 'Registrar evaluación' }}
            </button>
        </header>

        <div v-if="evaluacion && !abierta" class="contenido-evaluacion">
            <p class="nota-docente">Calificación <strong>{{ formatoNota.format(Number(evaluacion.calificacion)) }}</strong><span class="meta-docente"> de 7,0</span></p>
            <p v-if="evaluacion.codigo_modificado" class="evaluacion-anterior">El código cambió después de esta evaluación. La nota y la retroalimentación corresponden a la versión anterior.</p>
            <dl class="retroalimentacion-docente">
                <div>
                    <dt>Comentarios generales</dt>
                    <dd>{{ evaluacion.comentarios_generales || 'Sin comentarios registrados.' }}</dd>
                </div>
                <div>
                    <dt>Observaciones sobre el código</dt>
                    <dd>{{ evaluacion.observaciones_codigo || 'Sin observaciones registradas.' }}</dd>
                </div>
            </dl>
        </div>

        <div v-if="puedeEvaluar" id="formulario-evaluacion-docente">
            <form v-if="abierta" class="contenido-evaluacion" @submit.prevent="guardar">
                <div v-if="Object.keys(form.errors).length" class="dv-aviso error" role="alert">
                    <p v-for="(error, clave) in form.errors" :key="clave">{{ error }}</p>
                </div>
                <p v-if="evaluacion?.codigo_modificado" class="evaluacion-anterior">El código cambió después de la evaluación anterior. Revisa el código actual antes de actualizar la nota.</p>
                <label class="campo-evaluacion campo-nota">
                    Calificación
                    <input ref="campoNota" v-model="form.calificacion" inputmode="decimal" maxlength="3" required aria-describedby="escala-evaluacion-docente" :aria-invalid="!!form.errors.calificacion" />
                    <span id="escala-evaluacion-docente" class="meta-docente">De 1,0 a 7,0</span>
                </label>

                <div class="retroalimentacion-docente">
                    <label class="campo-evaluacion">
                        <span>Comentarios generales <span class="meta-docente">(opcional)</span></span>
                        <textarea v-model="form.comentarios_generales" rows="3" maxlength="3000" :aria-invalid="!!form.errors.comentarios_generales" />
                    </label>
                    <label class="campo-evaluacion">
                        <span>Observaciones sobre el código <span class="meta-docente">(opcional)</span></span>
                        <textarea v-model="form.observaciones_codigo" rows="3" maxlength="3000" :aria-invalid="!!form.errors.observaciones_codigo" />
                    </label>
                </div>

                <div class="acciones-evaluacion">
                    <button type="submit" class="dv-boton dv-primario" :disabled="form.processing">
                        {{ form.processing ? 'Guardando…' : 'Guardar evaluación' }}
                    </button>
                    <button type="button" class="dv-boton" :disabled="form.processing" @click="cerrarFormulario">Cancelar</button>
                </div>
            </form>
        </div>
    </section>
</template>

<style scoped>
.evaluacion-docente {
    background: var(--rec-superficie);
    color: var(--rec-texto);
    scroll-margin-top: 16px;
}

.evaluacion-docente-estado,
.acciones-evaluacion {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
}

.contenido-evaluacion {
    display: grid;
    gap: 16px;
    padding: 16px;
}

.retroalimentacion-docente {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 240px), 1fr));
    gap: 16px;
    margin: 0;
}

.retroalimentacion-docente dt,
.campo-evaluacion {
    font-size: .85rem;
    font-weight: 650;
}

.retroalimentacion-docente dd {
    margin: 4px 0 0;
    overflow-wrap: anywhere;
    white-space: pre-wrap;
}

.nota-docente strong {
    margin-inline-start: 4px;
    color: var(--rec-acento);
    font-size: 1.3rem;
}

.meta-docente {
    color: var(--rec-secundario);
    font-size: .8rem;
    font-weight: 400;
}

.evaluacion-anterior {
    color: var(--rec-alerta);
}

.campo-evaluacion {
    display: grid;
    align-content: start;
    gap: 8px;
    min-width: 0;
}

.campo-nota {
    width: 128px;
    max-width: 100%;
}

.campo-evaluacion input,
.campo-evaluacion textarea {
    width: 100%;
    padding: 8px 12px;
    border: 1px solid var(--rec-borde);
    border-radius: 8px;
    background: var(--rec-fondo);
    color: var(--rec-texto);
}

.campo-evaluacion textarea {
    resize: vertical;
    font-weight: 400;
}
</style>
