<script lang="ts">
	import { onMount } from 'svelte';
	import { goto } from '$app/navigation';
	import { page } from '$app/state';
	import { api, ApiError } from '$lib/api';
	import { AVATARS } from '$lib/avatars';
	import { saveParticipantToken, getDeviceId } from '$lib/participant';
	import type { Session } from '$lib/types';
	import { LoaderCircle, ArrowRight } from 'lucide-svelte';
	import CodeInput from '$components/CodeInput.svelte';

	let joinCode = $state('');
	let nickname = $state('');
	let avatar = $state('fox');
	let loading = $state(false);
	let error = $state('');

	onMount(() => {
		const code = page.url.searchParams.get('code') ?? '';
		joinCode = code.replace(/\D/g, '').slice(0, 5);
		const savedName = localStorage.getItem('wg_nickname');
		if (savedName) nickname = savedName;
		const savedAvatar = localStorage.getItem('wg_avatar');
		if (savedAvatar && AVATARS.some((a) => a.key === savedAvatar)) avatar = savedAvatar;
	});

	async function submit(event: SubmitEvent) {
		event.preventDefault();
		error = '';
		const code = joinCode;
		if (code.length !== 5) {
			error = 'Adj meg egy 5 jegyű belépőkódot.';
			return;
		}
		if (nickname.trim().length < 2) {
			error = 'A becenév legalább 2 karakter legyen.';
			return;
		}
		loading = true;
		try {
			const data = await api<{ participant_token: string; session: Session }>('/play/join.php', {
				method: 'POST',
				body: { join_code: code, nickname: nickname.trim(), avatar, device_id: getDeviceId() }
			});
			saveParticipantToken(data.session.id, data.participant_token);
			localStorage.setItem('wg_nickname', nickname.trim());
			localStorage.setItem('wg_avatar', avatar);
			goto(`/play/${data.session.id}`);
		} catch (e) {
			error = e instanceof ApiError ? e.message : 'Váratlan hiba történt.';
		} finally {
			loading = false;
		}
	}
</script>

<svelte:head>
	<title>Csatlakozás játékhoz – kwiz.hu</title>
</svelte:head>

<div class="flex min-h-screen flex-col px-3 pb-10 pt-4 sm:px-4">
	<a href="/" class="mx-auto mb-4 flex min-h-12 items-center justify-center px-3" aria-label="kwiz.hu – főoldal">
		<span class="logo-word text-[1.8rem] leading-none">kwiz<span class="logo-accent">.hu</span></span>
	</a>

	<div class="mx-auto w-full max-w-md">
		<div class="card p-5 sm:p-8">
			<h1 class="text-center text-[1.75rem] font-extrabold leading-tight tracking-[-0.02em] text-slate-900 sm:text-3xl">
				Csatlakozás játékhoz
			</h1>
			<p class="mt-2 text-center text-base text-slate-600">Írd be a kódot, válassz nevet és avatart.</p>

			<form class="mt-6 flex flex-col gap-5" onsubmit={submit}>
				<div>
					<span class="label">Belépőkód</span>
					<CodeInput bind:value={joinCode} label="Belépőkód" />
				</div>

				<div>
					<label class="label" for="nickname">Becenév</label>
					<input id="nickname" class="input" type="text" maxlength="20" minlength="2" required autocomplete="nickname" enterkeyhint="go" bind:value={nickname} placeholder="Padtárs Panni" />
				</div>

				<div>
					<span class="label">Avatar választása</span>
					<div class="grid grid-cols-6 gap-1.5 sm:gap-2" role="group" aria-label="Avatar választása">
						{#each AVATARS as option}
							<button
								type="button"
								class="btn-still flex aspect-square min-h-12 items-center justify-center rounded-2xl border-2 text-2xl transition {avatar === option.key ? 'border-violet-700 bg-violet-100 shadow-[0_0_0_3px_var(--accent)]' : 'border-slate-300 bg-white hover:border-slate-600'}"
								aria-label={option.key}
								aria-pressed={avatar === option.key}
								onclick={() => (avatar = option.key)}
							>
								{option.emoji}
							</button>
						{/each}
					</div>
				</div>

				{#if error}
					<p class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-base font-semibold text-rose-700" role="alert">{error}</p>
				{/if}

				<button type="submit" class="btn-primary w-full !min-h-14 !text-lg" disabled={loading}>
					{#if loading}<LoaderCircle class="animate-spin" size={20} />{:else}<ArrowRight size={20} />{/if}
					Belépek
				</button>
			</form>
		</div>
	</div>
</div>
