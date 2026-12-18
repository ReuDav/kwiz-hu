const API_BASE = (import.meta.env.VITE_API_BASE ?? 'http://127.0.0.1:8000/api').replace(/\/+$/, '');

export { API_BASE };

/** Az SSE (valós idejű értesítő) kiszolgáló alap címe. */
export const SSE_BASE = (import.meta.env.VITE_SSE_BASE ?? 'http://127.0.0.1:8001').replace(/\/+$/, '');

export class ApiError extends Error {
	status: number;
	data: unknown;

	constructor(message: string, status: number, data: unknown = null) {
		super(message);
		this.name = 'ApiError';
		this.status = status;
		this.data = data;
	}
}

interface ApiEnvelope<T> {
	success: boolean;
	data: T;
	error: string | null;
}

interface ApiOptions {
	method?: 'GET' | 'POST' | 'PUT' | 'DELETE';
	body?: unknown;
	auth?: boolean;
}

export function getStoredToken(): string | null {
	if (typeof localStorage === 'undefined') return null;
	return localStorage.getItem('wg_token');
}

export async function api<T>(path: string, options: ApiOptions = {}): Promise<T> {
	const headers: Record<string, string> = { Accept: 'application/json' };
	const init: RequestInit = { method: options.method ?? 'GET', headers };

	if (options.body !== undefined) {
		headers['Content-Type'] = 'application/json';
		init.body = JSON.stringify(options.body);
	}

	if (options.auth) {
		const token = getStoredToken();
		if (token) headers.Authorization = `Bearer ${token}`;
	}

	let response: Response;
	try {
		response = await fetch(`${API_BASE}${path}`, init);
	} catch {
		throw new ApiError('Nem érhető el az API szerver. Fut a backend?', 0);
	}

	let payload: ApiEnvelope<T> | null = null;
	try {
		payload = (await response.json()) as ApiEnvelope<T>;
	} catch {
		payload = null;
	}

	if (!response.ok || !payload || !payload.success) {
		throw new ApiError(payload?.error ?? `Szerverhiba (${response.status}).`, response.status, payload?.data ?? null);
	}

	return payload.data;
}

/** Fájl feltöltése multipart/form-data-val, Authorization fejléccel. */
export async function apiUpload<T>(path: string, formData: FormData): Promise<T> {
	const headers: Record<string, string> = { Accept: 'application/json' };
	const token = getStoredToken();
	if (token) headers.Authorization = `Bearer ${token}`;

	let response: Response;
	try {
		response = await fetch(`${API_BASE}${path}`, { method: 'POST', headers, body: formData });
	} catch {
		throw new ApiError('Nem érhető el az API szerver. Fut a backend?', 0);
	}

	let payload: ApiEnvelope<T> | null = null;
	try {
		payload = (await response.json()) as ApiEnvelope<T>;
	} catch {
		payload = null;
	}

	if (!response.ok || !payload || !payload.success) {
		throw new ApiError(payload?.error ?? `Szerverhiba (${response.status}).`, response.status, payload?.data ?? null);
	}

	return payload.data;
}

/** Fájl letöltése (blob) Authorization fejléccel, majd mentés a böngészőben. */
export async function downloadWithAuth(path: string, fallbackName: string): Promise<void> {
	const headers: Record<string, string> = {};
	const token = getStoredToken();
	if (token) headers.Authorization = `Bearer ${token}`;

	let response: Response;
	try {
		response = await fetch(`${API_BASE}${path}`, { headers });
	} catch {
		throw new ApiError('Nem érhető el az API szerver. Fut a backend?', 0);
	}

	if (!response.ok) {
		let message = `Szerverhiba (${response.status}).`;
		try {
			const payload = (await response.json()) as ApiEnvelope<unknown>;
			if (payload?.error) message = payload.error;
		} catch {
			// nem JSON válasz
		}
		throw new ApiError(message, response.status);
	}

	const disposition = response.headers.get('Content-Disposition') ?? '';
	const match = /filename="?([^";]+)"?/i.exec(disposition);
	const filename = match?.[1] ?? fallbackName;
	const blob = await response.blob();
	const url = URL.createObjectURL(blob);
	const a = document.createElement('a');
	a.href = url;
	a.download = filename;
	document.body.appendChild(a);
	a.click();
	a.remove();
	setTimeout(() => URL.revokeObjectURL(url), 1000);
}
