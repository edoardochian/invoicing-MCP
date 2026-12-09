<script setup>
import { computed } from 'vue';
import { STATUSES } from '../utils/invoice';

const props = defineProps({
    status: { type: String, required: true },
});

const config = computed(() => STATUSES[props.status] ?? { label: props.status, tone: 'bg-slate-100 text-slate-700 ring-slate-500/20' });
</script>

<template>
    <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset" :class="config.tone">
        <span class="size-1.5 rounded-full bg-current opacity-70" />
        {{ config.label }}
    </span>
</template>
