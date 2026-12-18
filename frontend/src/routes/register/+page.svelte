<script lang="ts">
	import { goto } from '$app/navigation';
	import { api, ApiError } from '$lib/api';
	import { auth } from '$lib/stores/auth.svelte';
	import type { User } from '$lib/types';
	import { UserPlus, LoaderCircle } from 'lucide-svelte';

	let name = $state('');
	let email = $state('');
	let password = $state('');
	let loading = $state(false);
	let error = $state('');

	async function submit(event: SubmitEvent) {
		event.preventDefault();
		error = '';
		if (password.length < 8) {
			error = 'A jelszó legalább 8 karakter legyen.';
			return;
		}
		loading = true;
		try {
			const data = await api<{ token: string; user: User }>('/auth/register.php', {
				method: 'POST',
				body: { name, email, password }
			});
			auth.set(data.token, data.user);
			goto('/dashboard');
		} catch (e) {
			error = e instanceof ApiError ? e.message : 'Váratlan hiba történt.';
		} finally {
			loading = false;
		}
	}
</script>

<div class="mx-auto flex max-w-md flex-col px-3 py-10 sm:px-4 sm:py-14">
	<div class="card p-5 sm:p-8">
		<h1 class="text-xl font-extrabold text-slate-900 sm:text-2xl">Hoszt fiók létrehozása</h1>
		<p class="mt-1 text-sm text-slate-500">A kvízek készítéséhez és hosztolásához hoszt fiók kell.</p>

		<form class="mt-6 space-y-4" onsubmit={submit}>
			<div>
				<label class="label" for="name">Név</label>
				<input id="name" class="input" type="text" required minlength="2" bind:value={name} placeholder="Tanár Anna" />
			</div>
			<div>
				<label class="label" for="email">E-mail cím</label>
				<input id="email" class="input" type="email" required bind:value={email} placeholder="te@pelda.hu" />
			</div>
			<div>
				<label class="label" for="password">Jelszó (legalább 8 karakter)</label>
				<input id="password" class="input" type="password" required minlength="8" autocomplete="new-password" bind:value={password} placeholder="••••••••" />
			</div>

			{#if error}
				<p class="rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-700">{error}</p>
			{/if}

			<button type="submit" class="btn-primary w-full" disabled={loading}>
				{#if loading}<LoaderCircle class="animate-spin" size={18} />{:else}<UserPlus size={18} />{/if}
				Regisztráció
			</button>
		</form>

		<p class="mt-6 text-center text-sm text-slate-500">
			Van már fiókod? <a class="font-semibold text-violet-700 hover:underline" href="/login">Lépj be</a>
		</p>
	</div>
</div>
