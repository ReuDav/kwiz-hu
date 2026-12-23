<script lang="ts">
	import { goto } from '$app/navigation';
	import { api, ApiError } from '$lib/api';
	import { auth } from '$lib/stores/auth.svelte';
	import type { User } from '$lib/types';
	import { LogIn, LoaderCircle, ShieldCheck, ArrowLeft } from 'lucide-svelte';

	let email = $state('');
	let password = $state('');
	let loading = $state(false);
	let error = $state('');

	let step = $state<'credentials' | '2fa'>('credentials');
	let tempToken = $state('');
	let code = $state('');

	interface LoginResponse {
		requires_2fa?: boolean;
		temp_2fa_token?: string;
		token?: string;
		user?: User;
	}

	async function submit(event: SubmitEvent) {
		event.preventDefault();
		error = '';
		loading = true;
		try {
			const data = await api<LoginResponse>('/auth/login.php', {
				method: 'POST',
				body: { email, password }
			});
			if (data.requires_2fa && data.temp_2fa_token) {
				tempToken = data.temp_2fa_token;
				step = '2fa';
				code = '';
				return;
			}
			if (data.token && data.user) {
				auth.set(data.token, data.user);
				goto('/dashboard');
			}
		} catch (e) {
			error = e instanceof ApiError ? e.message : 'Váratlan hiba történt.';
		} finally {
			loading = false;
		}
	}

	async function verify2fa(event: SubmitEvent) {
		event.preventDefault();
		error = '';
		loading = true;
		try {
			const data = await api<{ token: string; user: User }>('/auth/verify-2fa.php', {
				method: 'POST',
				body: { temp_2fa_token: tempToken, code: code.trim() }
			});
			auth.set(data.token, data.user);
			goto('/dashboard');
		} catch (e) {
			error = e instanceof ApiError ? e.message : 'Váratlan hiba történt.';
		} finally {
			loading = false;
		}
	}

	function back() {
		step = 'credentials';
		code = '';
		error = '';
		tempToken = '';
	}
</script>

<svelte:head>
	<title>Belépés hosztként – kwiz.hu</title>
</svelte:head>


<div class="mx-auto flex max-w-md flex-col px-3 py-10 sm:px-4 sm:py-14">
	<div class="card p-5 sm:p-8">
		{#if step === 'credentials'}
			<h1 class="text-[1.75rem] font-extrabold tracking-[-0.02em] text-slate-900 sm:text-3xl">Belépés hosztként</h1>
			<p class="mt-1 text-sm text-slate-500">Jelentkezz be a kvízeid és munkameneteid kezeléséhez.</p>

			<form class="mt-6 space-y-4" onsubmit={submit}>
				<div>
					<label class="label" for="email">E-mail cím</label>
					<input id="email" class="input" type="email" required autocomplete="email" bind:value={email} placeholder="te@pelda.hu" />
				</div>
				<div>
					<div class="flex flex-wrap items-center justify-between gap-x-2">
						<label class="label" for="password">Jelszó</label>
						<a href="/forgot-password" class="mb-1.5 inline-flex min-h-11 items-center text-xs font-semibold text-violet-700 hover:underline">Elfelejtettem a jelszavam?</a>
					</div>
					<input id="password" class="input" type="password" required autocomplete="current-password" bind:value={password} placeholder="••••••••" />
				</div>

				{#if error}
					<p class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-base font-semibold text-rose-700">{error}</p>
				{/if}

				<button type="submit" class="btn-primary w-full" disabled={loading}>
					{#if loading}<LoaderCircle class="animate-spin" size={18} />{:else}<LogIn size={18} />{/if}
					Belépés
				</button>
			</form>
		{:else}
			<h1 class="flex items-center gap-2 text-[1.75rem] font-extrabold tracking-[-0.02em] text-slate-900 sm:text-3xl">
				<ShieldCheck class="shrink-0 text-violet-600" size={24} /> Kétfaktoros megerősítés
			</h1>
			<p class="mt-1 text-sm text-slate-500">
				Írd be a 6 jegyű kódot az authenticator alkalmazásból, vagy használj egy tartalék kódot.
			</p>

			<form class="mt-6 space-y-4" onsubmit={verify2fa}>
				<div>
					<label class="label" for="otp-code">Kód</label>
					<input
						id="otp-code"
						class="input text-center !text-2xl font-bold tracking-[0.35em]"
						inputmode="text"
						autocomplete="one-time-code"
						maxlength="20"
						required
						placeholder="000000"
						bind:value={code}
					/>
				</div>

				{#if error}
					<p class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-base font-semibold text-rose-700">{error}</p>
				{/if}

				<button type="submit" class="btn-primary w-full" disabled={loading}>
					{#if loading}<LoaderCircle class="animate-spin" size={18} />{:else}<ShieldCheck size={18} />{/if}
					Ellenőrzés és belépés
				</button>
				<button type="button" class="btn-ghost w-full" onclick={back} disabled={loading}>
					<ArrowLeft size={16} /> Vissza
				</button>
			</form>
		{/if}

		<p class="mt-6 text-center text-sm text-slate-500">
			Még nincs fiókod? <a class="font-semibold text-violet-700 hover:underline" href="/register">Regisztrálj</a>
		</p>
	</div>
</div>
