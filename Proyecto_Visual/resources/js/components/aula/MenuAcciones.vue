<script setup lang="ts">
import { onUnmounted, ref } from 'vue';

defineProps<{ etiqueta: string }>();
const menu = ref<HTMLDetailsElement | null>(null);
const control = ref<HTMLElement | null>(null);

function alternar(evento: KeyboardEvent) {
    if (menu.value && !evento.repeat) menu.value.open = !menu.value.open;
}

function cerrar(devolverFoco = false) {
    if (!menu.value?.open) return;
    menu.value.open = false;
    if (devolverFoco) control.value?.focus();
}

function cerrarAlSalir(evento: Event) {
    const destino = evento instanceof FocusEvent ? evento.relatedTarget : evento.target;
    if (!(destino instanceof Node) || !menu.value?.contains(destino)) cerrar();
}

function sincronizar() {
    if (menu.value?.open) document.addEventListener('pointerdown', cerrarAlSalir);
    else document.removeEventListener('pointerdown', cerrarAlSalir);
}

function seleccionar(evento: MouseEvent) {
    if (evento.target instanceof Element && evento.target.closest('a, button:not(:disabled)')) cerrar(true);
}

onUnmounted(() => document.removeEventListener('pointerdown', cerrarAlSalir));
</script>

<template>
    <details ref="menu" class="menu-acciones" @toggle="sincronizar" @focusout="cerrarAlSalir" @keydown.esc.stop.prevent="cerrar(true)">
        <summary
            ref="control"
            class="btn"
            :aria-label="etiqueta"
            :title="etiqueta"
            @keydown.enter.prevent="alternar"
            @keydown.space.prevent="alternar"
        >
            <span aria-hidden="true">···</span>
        </summary>
        <div class="menu-opciones" @click="seleccionar">
            <slot />
        </div>
    </details>
</template>

<style scoped>
.aula-app .menu-acciones {
    position: relative;
    flex: none;
    margin: 0;
}

.aula-app .menu-acciones summary {
    min-width: 40px;
    padding-inline: 8px;
    list-style: none;
    font-size: 1.1rem;
    font-weight: 750;
    line-height: 1;
}

.menu-acciones summary::-webkit-details-marker {
    display: none;
}

.menu-opciones {
    position: absolute;
    inset-block-start: calc(100% + 6px);
    inset-inline-end: 0;
    z-index: 12;
    display: grid;
    width: min(230px, 70vw);
    padding: 4px;
    border: 1px solid var(--detalle-borde, #DED5EF);
    border-radius: 10px;
    background: var(--detalle-superficie, #FFFFFF);
    box-shadow: 0 8px 24px #160F3926;
}

.aula-app .menu-opciones :slotted(a),
.aula-app .menu-opciones :slotted(button) {
    display: block;
    width: 100%;
    padding: 8px 10px;
    border-radius: 6px;
    color: var(--detalle-texto, #1E1B38);
    font-size: .85rem;
    text-align: start;
}

.aula-app .menu-opciones :slotted(a:hover),
.aula-app .menu-opciones :slotted(button:hover:not(:disabled)) {
    background: var(--detalle-resalte, #F1EDFB);
}

.aula-app .menu-opciones :slotted(.opcion-destructiva) {
    border-top: 1px solid var(--detalle-borde, #DED5EF);
    color: var(--detalle-peligro, #A12F4B);
}
</style>
