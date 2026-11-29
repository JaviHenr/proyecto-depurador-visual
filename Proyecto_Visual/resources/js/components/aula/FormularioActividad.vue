<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { store, update } from '@/routes/aula/actividades';
import type { Actividad, Seccion } from '../../types/aula';

const props = defineProps<{
    idSeccion?: number;
    secciones?: Pick<Seccion, 'id_seccion' | 'nombre_seccion'>[];
    actividad?: Actividad;
    plantilla?: Pick<Actividad, 'nombre_actividad' | 'descripcion_actividad' | 'instrucciones'>;
}>();
const emit = defineEmits<{ cerrar: [] }>();
const seccionSeleccionada = ref<number | ''>(props.secciones?.length === 1 ? props.secciones[0].id_seccion : '');
const inicial = props.actividad ?? props.plantilla;
const form = useForm({
    nombre_actividad: inicial?.nombre_actividad ?? '',
    descripcion_actividad: inicial?.descripcion_actividad ?? '',
    instrucciones: inicial?.instrucciones ?? '',
});

function guardar() {
    const idSeccion = props.idSeccion ?? seccionSeleccionada.value;
    if (idSeccion === '' || form.processing) return;

    const opciones = { preserveScroll: true, onSuccess: () => emit('cerrar') };
    if (props.actividad) {
        form.put(update.url([idSeccion, props.actividad.id_actividad]), opciones);
    } else {
        form.post(store.url(idSeccion, { query: { volver: props.secciones ? 'actividades' : undefined } }), opciones);
    }
}
</script>

<template>
    <form class="panel" @submit.prevent="guardar">
        <h2>{{ actividad ? 'Editar actividad' : 'Crear actividad' }}</h2>
        <div v-if="Object.keys(form.errors).length" class="errores" role="alert">
            <p v-for="(error, key) in form.errors" :key="key">{{ error }}</p>
        </div>
        <div class="campos">
            <label v-if="secciones" class="campo completo">Sección
                <select v-model="seccionSeleccionada" :disabled="form.processing" required>
                    <option value="" disabled>Elige una sección</option>
                    <option v-for="seccion in secciones" :key="seccion.id_seccion" :value="seccion.id_seccion">
                        {{ seccion.nombre_seccion || 'Sección sin nombre' }}
                    </option>
                </select>
            </label>
            <label class="campo completo">Nombre de la actividad
                <input v-model="form.nombre_actividad" required maxlength="150" placeholder="Ej.: Suma de un arreglo con for" />
            </label>
            <label class="campo completo">Descripción (opcional)
                <textarea v-model="form.descripcion_actividad" maxlength="200" rows="3" />
                <span class="muted">{{ form.descripcion_actividad.length }}/200 caracteres</span>
            </label>
            <label class="campo completo">Instrucciones (opcional)
                <textarea v-model="form.instrucciones" maxlength="200" rows="4" placeholder="Indica qué debe observar el estudiante durante la ejecución." />
                <span class="muted">{{ form.instrucciones.length }}/200 caracteres</span>
            </label>
        </div>
        <div class="acciones">
            <button type="submit" class="btn primary" :disabled="form.processing">{{ form.processing ? 'Guardando…' : 'Guardar actividad' }}</button>
            <button type="button" class="btn" :disabled="form.processing" @click="emit('cerrar')">Cancelar</button>
        </div>
    </form>
</template>
