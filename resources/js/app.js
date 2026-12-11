import { createApp } from 'vue';
import { onUnauthorized } from './api/client';
import App from './App.vue';
import { router } from './router';
import { applyTheme } from './stores/theme';

/**
 * Se il token scade o viene revocato mentre si usa l'app, si torna al login
 * e, dopo l'accesso, alla pagina in cui si era.
 */
onUnauthorized(() => {
    router.push({ name: 'login', query: { redirect: router.currentRoute.value.fullPath } });
});

applyTheme();

const app = createApp(App).use(router);

router.isReady().then(() => app.mount('#app'));
