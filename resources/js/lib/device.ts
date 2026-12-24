const DEVICE_ID_KEY = 'paani_device_id';

export function getDeviceId(): string {
    if (typeof window === 'undefined') {
        return '';
    }

    const existing = window.localStorage.getItem(DEVICE_ID_KEY);
    if (existing && existing.length > 0) {
        return existing;
    }

    const generated =
        typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function'
            ? crypto.randomUUID()
            : `paani-${Date.now()}-${Math.random().toString(36).slice(2, 12)}`;

    window.localStorage.setItem(DEVICE_ID_KEY, generated);

    return generated;
}

export function getCsrfToken(): string | null {
    if (typeof document === 'undefined') {
        return null;
    }

    const match = document.cookie
        .split('; ')
        .find((row) => row.startsWith('XSRF-TOKEN='));

    return match ? decodeURIComponent(match.split('=')[1] ?? '') : null;
}
