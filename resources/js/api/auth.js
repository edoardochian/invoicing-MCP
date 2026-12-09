import { auth } from '../stores/auth';
import { apiRequest } from './client';

/**
 * POST /api/v1/login → salva token e utente.
 */
export async function login(email, password) {
    const response = await apiRequest('/login', {
        method: 'POST',
        body: { email, password, device_name: 'Web app' },
    });

    auth.setSession(response.token, response.user);
}

/**
 * GET /api/v1/me → carica l'utente proprietario del token salvato.
 */
export async function fetchCurrentUser() {
    const response = await apiRequest('/me');

    auth.user = response.data;
}

/**
 * POST /api/v1/logout → revoca il token sul server, poi lo dimentica anche nel browser.
 */
export async function logout() {
    try {
        await apiRequest('/logout', { method: 'POST' });
    } finally {
        auth.clear();
    }
}
