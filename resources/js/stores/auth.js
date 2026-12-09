import { reactive } from 'vue';

const TOKEN_STORAGE_KEY = 'invoicing.token';

/**
 * Stato di autenticazione condiviso da tutta l'app.
 *
 * `reactive` rende l'oggetto "osservato" da Vue: quando cambia `user`
 * o `token`, ogni componente che li mostra si aggiorna da solo.
 *
 * Il token è salvato in localStorage per sopravvivere al ricaricamento della pagina.
 */
export const auth = reactive({
    token: localStorage.getItem(TOKEN_STORAGE_KEY),
    user: null,

    get isAuthenticated() {
        return Boolean(this.token);
    },

    setSession(token, user) {
        this.token = token;
        this.user = user;
        localStorage.setItem(TOKEN_STORAGE_KEY, token);
    },

    clear() {
        this.token = null;
        this.user = null;
        localStorage.removeItem(TOKEN_STORAGE_KEY);
    },
});
