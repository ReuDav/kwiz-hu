<script lang="ts">
	import { onMount } from 'svelte';
	import { goto } from '$app/navigation';
	import { page } from '$app/state';
	import { api, ApiError } from '$lib/api';
	import { AVATARS } from '$lib/avatars';
	import { saveParticipantToken, getDeviceId } from '$lib/participant';
	import type { Session } from '$lib/types';
	import { LoaderCircle, ArrowRight, Sparkles } from 'lucide-svelte';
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

<div class="flex min-h-screen items-center justify-center bg-gradient-to-br from-violet-600 via-indigo-600 to-sky-500 px-3 py-8 sm:px-4 sm:py-10">
	<div class="w-full max-w-md rounded-3xl bg-white p-5 shadow-2xl sm:p-8">
		<a href="/" class="mb-6 flex items-center justify-center gap-2.5" aria-label="kwiz.hu – főoldal">
			<span class="flex h-8 w-8 -rotate-6 items-center justify-center rounded-xl bg-gradient-to-br from-violet-600 via-indigo-600 to-fuchsia-500 text-white shadow-lg shadow-violet-500/25 sm:h-9 sm:w-9"><Sparkles size={18} /></span>
			<span class="logo-word text-[1.4rem] sm:text-[1.55rem]">kwiz<span class="logo-accent">.hu</span></span>
		</a>
		<h1 class="text-center text-xl font-extrabold text-slate-900 sm:text-2xl">Csatlakozás játékhoz</h1>
		<p class="mt-1 text-center text-sm text-slate-500">Írd be a kódot, válassz nevet és avatart.</p>

		<form class="mt-6 space-y-5" onsubmit={submit}>
			<div>
				<span class="label">Belépőkód</span>
				<CodeInput bind:value={joinCode} label="Belépőkód" />
			</div>

			<div>
				<label class="label" for="nickname">Becenév</label>
				<input id="nickname" class="input" type="text" maxlength="20" minlength="2" required bind:value={nickname} placeholder="Padtárs Panni" />
			</div>

			<div>
				<span class="label">Avatar választása</span>
				<div class="grid grid-cols-6 gap-1.5 sm:gap-2">
					{#each AVATARS as option}
						<button
							type="button"
							class="btn-still flex aspect-square items-center justify-center rounded-xl border-2 text-xl transition min-[360px]:text-2xl {avatar === option.key ? 'border-violet-500 bg-violet-50 scale-105' : 'border-slate-200 bg-white hover:border-violet-300'}"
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
				<p class="rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-700">{error}</p>
			{/if}

			<button type="submit" class="btn-primary w-full !py-3" disabled={loading}>
				{#if loading}<LoaderCircle class="animate-spin" size={18} />{:else}<ArrowRight size={18} />{/if}
				Belépek
			</button>
		</form>
	</div>
</div>
