/** Játékos token tárolása localStorage-ban munkamenetenként. */
export function saveParticipantToken(sessionId: string | number, token: string): void {
	if (typeof localStorage === 'undefined') return;
	localStorage.setItem(`wg_pt_${sessionId}`, token);
}

export function getParticipantToken(sessionId: string | number): string | null {
	if (typeof localStorage === 'undefined') return null;
	return localStorage.getItem(`wg_pt_${sessionId}`);
}

export function clearParticipantToken(sessionId: string | number): void {
	if (typeof localStorage === 'undefined') return;
	localStorage.removeItem(`wg_pt_${sessionId}`);
}

/** Eszköz-azonosító: a böngészőben egyszer létrehozott véletlen kulcs. */
export function getDeviceId(): string {
	if (typeof localStorage === 'undefined') return '';
	let id = localStorage.getItem('wg_device_id');
	if (id && /^[A-Za-z0-9_-]{8,64}$/.test(id)) return id;
	try {
		id = crypto.randomUUID();
	} catch {
		id = 'dev-' + Math.random().toString(36).slice(2) + Date.now().toString(36);
	}
	id = id.replace(/[^A-Za-z0-9_-]/g, '').slice(0, 64);
	localStorage.setItem('wg_device_id', id);
	return id;
}
