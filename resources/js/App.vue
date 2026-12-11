<script setup>
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import AppLayout from './components/AppLayout.vue';

const route = useRoute();

/** Il login ha una grafica a tutto schermo; le altre pagine stanno dentro il layout con la navbar. */
const usesLayout = computed(() => !route.meta.guestOnly);
</script>

<template>
    <!--
        :key="route.path" forza Vue a ricreare la pagina quando cambia l'indirizzo
        (es. da /invoices/1/edit a /invoices/new, che usano lo stesso componente).
    -->
    <AppLayout v-if="usesLayout">
        <RouterView v-slot="{ Component, route: currentRoute }">
            <component :is="Component" :key="currentRoute.path" />
        </RouterView>
    </AppLayout>
    <RouterView v-else />
</template>
