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
