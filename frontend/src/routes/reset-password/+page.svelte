<script lang="ts">
	import { page } from '$app/state';
	import { api, ApiError } from '$lib/api';
	import { KeyRound, LoaderCircle, CheckCircle2, ArrowLeft } from 'lucide-svelte';

	const token = $derived(page.url.searchParams.get('token') ?? '');

	let password = $state('');
	let password2 = $state('');
	let loading = $state(false);
	let error = $state('');
	let success = $state('');

	async function submit(event: SubmitEvent) {
		event.preventDefault();
		error = '';
		if (password.length < 8) {
			error = 'A jelszó legalább 8 karakter legyen.';
			return;
		}
		if (password !== password2) {
			error = 'A két jelszó nem egyezik.';
			return;
		}
		loading = true;
		try {
			const data = await api<{ message: string }>('/auth/reset-password.php', {
				method: 'POST',
				body: { token, password }
			});
			success = data.message;
		} catch (e) {
			error = e instanceof ApiError ? e.message : 'Váratlan hiba történt.';
		} finally {
			loading = false;
		}
	}
</script>

<div class="mx-auto flex max-w-md flex-col px-4 py-14">
	<div class="card p-8">
		{#if success}
			<div class="text-center">
				<span class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-emerald-100 text-emerald-600">
					<CheckCircle2 size={26} />
				</span>
				<h1 class="mt-4 text-2xl font-extrabold text-slate-900">Jelszó megváltoztatva</h1>
				<p class="mt-2 text-sm text-slate-500">{success}</p>
				<a href="/login" class="btn-primary mt-6 w-full">Belépés</a>
			</div>
		{:else if token === ''}
			<div class="text-center">
				<h1 class="text-2xl font-extrabold text-slate-900">Hiányzó token</h1>
				<p class="mt-2 text-sm text-slate-500">
					A visszaállító link hiányos vagy érvénytelen. Kérj egy újat!
				</p>
				<a href="/forgot-password" class="btn-primary mt-6 w-full">Új link kérése</a>
			</div>
		{:else}
			<h1 class="flex items-center gap-2 text-2xl font-extrabold text-slate-900">
				<KeyRound class="text-violet-600" size={24} /> Új jelszó beállítása
			</h1>
			<p class="mt-1 text-sm text-slate-500">Adj meg egy új jelszót a fiókodhoz.</p>

			<form class="mt-6 space-y-4" onsubmit={submit}>
				<div>
					<label class="label" for="new-password">Új jelszó</label>
					<input
						id="new-password"
						class="input"
						type="password"
						required
						minlength="8"
						autocomplete="new-password"
						placeholder="Legalább 8 karakter"
						bind:value={password}
					/>
				</div>
				<div>
					<label class="label" for="new-password2">Új jelszó ismét</label>
					<input
						id="new-password2"
						class="input"
						type="password"
						required
						minlength="8"
						autocomplete="new-password"
						placeholder="Írd be újra a jelszót"
						bind:value={password2}
					/>
				</div>

				{#if error}
					<p class="rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-700">{error}</p>
				{/if}

				<button type="submit" class="btn-primary w-full" disabled={loading}>
					{#if loading}<LoaderCircle class="animate-spin" size={18} />{:else}<KeyRound size={18} />{/if}
					Jelszó megváltoztatása
				</button>
			</form>

			<p class="mt-6 text-center text-sm text-slate-500">
				<a class="inline-flex items-center gap-1 font-semibold text-violet-700 hover:underline" href="/login">
					<ArrowLeft size={14} /> Vissza a belépéshez
				</a>
			</p>
		{/if}
	</div>
</div>
