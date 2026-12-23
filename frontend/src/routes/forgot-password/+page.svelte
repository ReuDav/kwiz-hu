<script lang="ts">
	import { api, ApiError } from '$lib/api';
	import { KeyRound, LoaderCircle, ArrowLeft, MailCheck } from 'lucide-svelte';

	let email = $state('');
	let loading = $state(false);
	let error = $state('');
	let sentMessage = $state('');

	async function submit(event: SubmitEvent) {
		event.preventDefault();
		error = '';
		loading = true;
		try {
			const data = await api<{ message: string }>('/auth/forgot-password.php', {
				method: 'POST',
				body: { email }
			});
			sentMessage = data.message;
		} catch (e) {
			error = e instanceof ApiError ? e.message : 'Váratlan hiba történt.';
		} finally {
			loading = false;
		}
	}
</script>

<svelte:head>
	<title>Elfelejtett jelszó – kwiz.hu</title>
</svelte:head>


<div class="mx-auto flex max-w-md flex-col px-3 py-10 sm:px-4 sm:py-14">
	<div class="card p-5 sm:p-8">
		{#if sentMessage}
			<div class="text-center">
				<span class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-emerald-100 text-emerald-600">
					<MailCheck size={26} />
				</span>
				<h1 class="mt-4 text-[1.75rem] font-extrabold tracking-[-0.02em] text-slate-900 sm:text-3xl">Nézd meg a postafiókodat</h1>
				<p class="mt-2 text-sm text-slate-500">{sentMessage}</p>
				<p class="mt-4 rounded-xl bg-slate-50 px-4 py-3 text-xs text-slate-500">
					A link 1 óráig érvényes. Ha nem érkezik meg, ellenőrizd a spam mappát is.
				</p>
				<a href="/login" class="btn-primary mt-6 w-full">
					<ArrowLeft size={18} /> Vissza a belépéshez
				</a>
			</div>
		{:else}
			<h1 class="flex items-center gap-2 text-[1.75rem] font-extrabold tracking-[-0.02em] text-slate-900 sm:text-3xl">
				<KeyRound class="shrink-0 text-violet-600" size={24} /> Elfelejtett jelszó
			</h1>
			<p class="mt-1 text-sm text-slate-500">
				Írd be az e-mail címedet, és elküldünk egy linket, amivel új jelszót állíthatsz be.
			</p>

			<form class="mt-6 space-y-4" onsubmit={submit}>
				<div>
					<label class="label" for="forgot-email">E-mail cím</label>
					<input
						id="forgot-email"
						class="input"
						type="email"
						required
						autocomplete="email"
						placeholder="te@pelda.hu"
						bind:value={email}
					/>
				</div>

				{#if error}
					<p class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-base font-semibold text-rose-700">{error}</p>
				{/if}

				<button type="submit" class="btn-primary w-full" disabled={loading}>
					{#if loading}<LoaderCircle class="animate-spin" size={18} />{:else}<MailCheck size={18} />{/if}
					Visszaállító link kérése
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
