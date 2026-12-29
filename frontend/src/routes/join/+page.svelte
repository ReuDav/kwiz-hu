<script lang="ts">
	import { onMount, untrack } from 'svelte';
	import { goto } from '$app/navigation';
	import { page } from '$app/state';
	import { api, ApiError } from '$lib/api';
	import {
		AVATAR_CATEGORIES,
		DEFAULT_AVATAR,
		parseAvatar,
		encodeAvatar,
		randomAvatar,
		type AvatarConfig,
		type AvatarCategoryKey
	} from '$lib/avatars';
	import { saveParticipantToken, getDeviceId } from '$lib/participant';
	import type { Session } from '$lib/types';
	import { LoaderCircle, ArrowRight, Shuffle } from 'lucide-svelte';
	import CodeInput from '$components/CodeInput.svelte';
	import PlayerAvatar from '$components/PlayerAvatar.svelte';

	let joinCode = $state('');
	let nickname = $state('');
	let avatarCfg = $state<AvatarConfig>(parseAvatar(DEFAULT_AVATAR));
	let activeCategory = $state<AvatarCategoryKey>('hat');
	let loading = $state(false);
	let error = $state('');

	type SessionInfo = {
		join_code: string;
		quiz_title: string;
		mode: string;
		status: string;
		own_class: boolean;
		opens_at?: string | null;
		expires_at?: string | null;
		retry_count?: number;
	};
	let sessionInfo = $state<SessionInfo | null>(null);
	let infoLoading = $state(false);
	let lastInfoCode = '';
	let classGrade = $state('');
	let classTrack = $state('');

	const avatar = $derived(encodeAvatar(avatarCfg));
	const canJoinNow = $derived(
		!sessionInfo?.opens_at || new Date(sessionInfo.opens_at).getTime() <= Date.now()
	);

	// Ha a kód 5 jegyű, lekérjük a munkamenet adatait (kell-e osztályt választani).
	$effect(() => {
		const code = joinCode;
		if (!/^\d{5}$/.test(code)) {
			untrack(() => {
				sessionInfo = null;
				infoLoading = false;
				lastInfoCode = '';
			});
			return;
		}
		if (code === untrack(() => lastInfoCode)) return;
		untrack(() => {
			void loadSessionInfo(code);
		});
	});

	async function loadSessionInfo(code: string) {
		lastInfoCode = code;
		infoLoading = true;
		try {
			const info = await api<SessionInfo>(`/play/session-info.php?code=${code}`);
			if (lastInfoCode === code) sessionInfo = info;
		} catch {
			if (lastInfoCode === code) sessionInfo = null;
		} finally {
			if (lastInfoCode === code) infoLoading = false;
		}
	}

	function onGradeChange() {
		if (classGrade === '9') classTrack = 'E';
	}

	onMount(() => {
		const code = page.url.searchParams.get('code') ?? '';
		joinCode = code.replace(/\D/g, '').slice(0, 5);
		const savedName = localStorage.getItem('wg_nickname');
		if (savedName) nickname = savedName;
		const savedAvatar = localStorage.getItem('wg_avatar');
		avatarCfg = parseAvatar(savedAvatar || randomAvatar());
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
		if (sessionInfo && !canJoinNow) {
			error = `A kvíz csak ${new Date(sessionInfo.opens_at!).toLocaleString('hu-HU')}-tól tölthető ki.`;
			return;
		}
		if (sessionInfo?.own_class) {
			if (!classGrade || !classTrack) {
				error = 'Válaszd ki az osztályt és a tagozatot.';
				return;
			}
			if (classGrade === '9' && classTrack !== 'E') {
				error = '9. osztályhoz csak az E tagozat választható.';
				return;
			}
		}
		const canFullscreen = typeof document !== 'undefined' && typeof document.documentElement.requestFullscreen === 'function';
		if (canFullscreen && !document.fullscreenElement) {
			try {
				await document.documentElement.requestFullscreen({ navigationUI: 'hide' });
			} catch {
				error = 'A játékhoz teljes képernyő szükséges. Engedélyezd a teljes képernyőt, majd próbáld újra.';
				return;
			}
		}
		loading = true;
		try {
			const data = await api<{ participant_token: string; session: Session }>('/play/join.php', {
				method: 'POST',
				body: {
					join_code: code,
					nickname: nickname.trim(),
					avatar,
					device_id: getDeviceId(),
					class_grade: sessionInfo?.own_class ? classGrade : null,
					class_track: sessionInfo?.own_class ? classTrack : null
				}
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
			<p class="mt-2 text-center text-base text-slate-600">Írd be a kódot, válassz nevet és állítsd össze a figurádat.</p>

			<form class="mt-6 flex flex-col gap-5" onsubmit={submit}>
				<div>
					<span class="label">Belépőkód</span>
					<CodeInput bind:value={joinCode} label="Belépőkód" />
					{#if sessionInfo && !canJoinNow}
						<p class="mt-2 rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-800" role="status">
							A kvíz csak {new Date(sessionInfo.opens_at!).toLocaleString('hu-HU')}-tól tölthető ki.
						</p>
					{/if}
				</div>

				<div>
					<label class="label" for="nickname">Becenév</label>
					<input id="nickname" class="input" type="text" maxlength="20" minlength="2" required autocomplete="nickname" enterkeyhint="go" bind:value={nickname} placeholder="Padtárs Panni" />
				</div>

				{#if sessionInfo?.own_class}
					<div>
						<div class="grid grid-cols-2 gap-3">
							<div>
								<label class="label" for="class-grade">Osztály</label>
								<select id="class-grade" class="input" bind:value={classGrade} onchange={onGradeChange} required>
									<option value="">Válassz…</option>
									<option value="9">9. osztály</option>
									<option value="10">10. osztály</option>
									<option value="11">11. osztály</option>
									<option value="12">12. osztály</option>
									<option value="esti">Esti</option>
								</select>
							</div>
							<div>
								<label class="label" for="class-track">Tagozat</label>
								<select id="class-track" class="input" bind:value={classTrack} required>
									<option value="">Válassz…</option>
									<option value="E">E</option>
									<option value="I" disabled={classGrade === '9'}>I</option>
								</select>
							</div>
						</div>
						<p class="mt-1.5 text-xs text-slate-500">
							{#if classGrade === '9'}9. osztályban csak az E tagozat választható.{:else}Ez a házi feladat a saját osztályodnak szól.{/if}
						</p>
					</div>
				{/if}

				<div>
					<span class="label">Avatar választása</span>
					<div class="flex items-center gap-4 rounded-2xl bg-violet-50 p-4 ring-1 ring-violet-100">
						<div class="flex h-32 w-24 shrink-0 items-center justify-center rounded-2xl bg-white/70">
							<PlayerAvatar {avatar} size={112} />
						</div>
						<div class="min-w-0 flex-1">
							<p class="text-sm font-bold text-slate-900">Állítsd össze a figurádat!</p>
							<p class="mt-1 text-xs leading-relaxed text-slate-600">Válassz kalapot, felsőt, nadrágot, kesztyűt, cipőt, sálat és szemüveget.</p>
							<button
								type="button"
								class="btn-secondary mt-3 !min-h-11 !px-3 !py-1.5 !text-xs"
								onclick={() => (avatarCfg = parseAvatar(randomAvatar()))}
							>
								<Shuffle size={14} /> Véletlen
							</button>
						</div>
					</div>

					<div class="mt-3 flex flex-wrap gap-1.5" role="group" aria-label="Avatar kategóriák">
						{#each AVATAR_CATEGORIES as cat (cat.key)}
							<button
								type="button"
								class="min-h-11 rounded-full border-2 px-3 py-1.5 text-xs font-bold transition {activeCategory === cat.key ? 'border-violet-700 bg-violet-600 text-white' : 'border-slate-300 bg-white text-slate-700 hover:border-violet-400'}"
								aria-pressed={activeCategory === cat.key}
								onclick={() => (activeCategory = cat.key)}
							>
								{cat.label}
							</button>
						{/each}
					</div>

					{#each AVATAR_CATEGORIES as cat (cat.key)}
						{#if activeCategory === cat.key}
							<div class="mt-3 grid grid-cols-2 gap-2 min-[440px]:grid-cols-3" role="group" aria-label={cat.label}>
								{#each cat.options as opt (opt.id)}
									{@const selected = avatarCfg[cat.key] === opt.id}
									<button
										type="button"
										class="flex min-h-12 items-center gap-2 rounded-xl border-2 px-3 py-2 text-left text-sm font-semibold transition {selected ? 'border-violet-600 bg-violet-50 text-violet-900 ring-2 ring-violet-200' : 'border-slate-200 bg-white text-slate-700 hover:border-violet-300'}"
										aria-pressed={selected}
										onclick={() => (avatarCfg = { ...avatarCfg, [cat.key]: opt.id })}
									>
										<span class="h-4 w-4 shrink-0 rounded-full border border-black/10" style="background: {opt.color}"></span>
										<span class="min-w-0 flex-1">{opt.label}</span>
									</button>
								{/each}
							</div>
						{/if}
					{/each}
				</div>

				{#if error}
					<p class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-base font-semibold text-rose-700" role="alert">{error}</p>
				{/if}

				<button type="submit" class="btn-primary w-full !min-h-14 !text-lg" disabled={loading}>
					{#if loading}<LoaderCircle class="animate-spin" size={20} />{:else}<ArrowRight size={20} />{/if}
					Belépek
				</button>
				<p class="text-center text-xs text-slate-500">A játék teljes képernyőben indul.</p>
			</form>
		</div>
	</div>
</div>
