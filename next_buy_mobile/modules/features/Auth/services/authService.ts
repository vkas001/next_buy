import { apiRequest } from '@/src/lib/api/client';

export async function loginUser(email: string, password: string) {
    try {
        const session = await apiRequest<any>('/auth/login', { method: 'POST', body: { email, password }, auth: false });
        return session;
    } catch (error: any) {
        throw new Error(error.message || 'Failed to sign in.');
    }
}

export async function signUpUser(email: string, password: string, name: string) {
    try {
        await apiRequest('/auth/register', { method: 'POST', body: { email, password, name }, auth: false });
        const session = await apiRequest<any>('/auth/login', { method: 'POST', body: { email, password }, auth: false });
        return session;
    } catch (error: any) {
        throw new Error(error.message || 'Registration failed');
    }
}

export async function logoutUser() {
    try {
        await apiRequest('/auth/logout', { method: 'POST' });
        return true;
    } catch (error: any) {
        throw new Error(error.message || 'Failed to log out.');
    }
}

export async function getCurrentUser() {
    try {
        const currentUser = await apiRequest<any>('/auth/me');
        return currentUser;
    } catch (error: any) {
        return null;
    }
}
