import { createRouter, createWebHistory } from 'vue-router';
import { fetchCurrentUser } from './api/auth';
import { auth } from './stores/auth';

/**
 * Mappa URL → pagina. `() => import(...)` carica il codice di una pagina
 * solo quando serve (code splitting): il primo caricamento resta leggero.
 */
const routes = [
    { path: '/', redirect: { name: 'invoices.index' } },
    { path: '/login', name: 'login', component: () => import('./pages/LoginPage.vue'), meta: { guestOnly: true } },
    { path: '/invoices', name: 'invoices.index', component: () => import('./pages/InvoiceListPage.vue') },
    { path: '/invoices/new', name: 'invoices.create', component: () => import('./pages/InvoiceFormPage.vue') },
    { path: '/invoices/:id', name: 'invoices.show', component: () => import('./pages/InvoiceDetailPage.vue'), props: true },
    { path: '/invoices/:id/edit', name: 'invoices.edit', component: () => import('./pages/InvoiceFormPage.vue'), props: true },
    { path: '/customers', name: 'customers.index', component: () => import('./pages/CustomerListPage.vue') },
    { path: '/customers/new', name: 'customers.create', component: () => import('./pages/CustomerFormPage.vue') },
    { path: '/customers/:id', name: 'customers.edit', component: () => import('./pages/CustomerFormPage.vue'), props: true },
    { path: '/:pathMatch(.*)*', name: 'not-found', component: () => import('./pages/NotFoundPage.vue') },
];

export const router = createRouter({
    history: createWebHistory(),
    routes,
    scrollBehavior: () => ({ top: 0 }),
});

/**
 * "Guardia" eseguita prima di ogni cambio pagina: tutte le pagine richiedono il login
 * tranne quelle marcate `guestOnly`.
 */
router.beforeEach(async (to) => {
    if (to.meta.guestOnly) {
        return auth.isAuthenticated ? { name: 'invoices.index' } : true;
    }

    if (!auth.isAuthenticated) {
        return { name: 'login', query: { redirect: to.fullPath } };
    }

    if (!auth.user) {
        try {
            await fetchCurrentUser();
        } catch {
            auth.clear();

            return { name: 'login', query: { redirect: to.fullPath } };
        }
    }

    return true;
});
