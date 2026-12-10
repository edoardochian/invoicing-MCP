<script setup>
import { computed } from 'vue';
import { THEMES, cycleTheme, theme } from '../stores/theme';

const nextPreference = computed(() => {
    const preferences = Object.keys(THEMES);

    return preferences[(preferences.indexOf(theme.preference) + 1) % preferences.length];
});
</script>

<template>
    <button
        type="button"
        class="btn-secondary px-3"
        :title="`${THEMES[theme.preference]} (clic: ${THEMES[nextPreference].toLowerCase()})`"
        :aria-label="THEMES[theme.preference]"
        @click="cycleTheme"
    >
        <svg v-if="theme.preference === 'light'" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="12" cy="12" r="4" />
            <path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41" />
        </svg>
        <svg v-else-if="theme.preference === 'dark'" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z" />
        </svg>
        <svg v-else class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <rect x="2" y="3" width="20" height="14" rx="2" />
            <path d="M8 21h8M12 17v4" />
        </svg>
    </button>
</template>
