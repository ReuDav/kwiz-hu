import type { User } from '$lib/types';

class AuthStore {
	token = $state<string | null>(null);
	user = $state<User | null>(null);
	ready = $state(false);

	init(): void {
		if (this.ready) return;
		if (typeof localStorage !== 'undefined') {
			const token = localStorage.getItem('wg_token');
			const userRaw = localStorage.getItem('wg_user');
			if (token && userRaw) {
				try {
					this.user = JSON.parse(userRaw) as User;
					this.token = token;
				} catch {
					localStorage.removeItem('wg_token');
					localStorage.removeItem('wg_user');
				}
			}
		}
		this.ready = true;
	}

	set(token: string, user: User): void {
		this.token = token;
		this.user = user;
		if (typeof localStorage !== 'undefined') {
			localStorage.setItem('wg_token', token);
			localStorage.setItem('wg_user', JSON.stringify(user));
		}
	}

	logout(): void {
		this.token = null;
		this.user = null;
		if (typeof localStorage !== 'undefined') {
			localStorage.removeItem('wg_token');
			localStorage.removeItem('wg_user');
		}
	}
}

export const auth = new AuthStore();
