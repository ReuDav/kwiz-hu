<script lang="ts">
	import { onMount } from 'svelte';
	import { goto } from '$app/navigation';
	import QRCode from 'qrcode';
	import { api, ApiError } from '$lib/api';
	import { auth } from '$lib/stores/auth.svelte';
	import {
		ArrowLeft,
		ShieldCheck,
		ShieldOff,
		LoaderCircle,
		Copy,
		Check,
		KeyRound
	} from 'lucide-svelte';

	interface Status {
		two_factor_enabled: boolean;
		pending_setup: boolean;
		backup_codes_remaining: number;
	}

	let loading = $state(true);
	let busy = $state(false);
	let error = $state('');
	let success = $state('');

	let enabled = $state(false);
	let pendingSetup = $state(false);
	let backupRemaining = $state(0);

	// Beállítás folyamat
	let secret = $state('');
	let otpauthUri = $state('');
	let qrDataUrl = $state('');
	let setupCode = $state('');
	let backupCodes = $state<string[]>([]);
	let copiedField = $state('');

	// Kikapcsolás
	let disablePassword = $state('');

	onMount(async () => {
		auth.init();
		if (!auth.token) {
			goto('/login');
			return;
		}
		await loadStatus();
		loading = false;
	});

	async function loadStatus() {
		try {
			const st = await api<Status>('/auth/2fa/status.php', { auth: true });
			enabled = st.two_factor_enabled;
			pendingSetup = st.pending_setup;
			backupRemaining = st.backup_codes_remaining;
		} catch (e) {
			if (e instanceof ApiError && e.status === 401) {
				auth.logout();
				goto('/login');
				return;
			}
			error = e instanceof ApiError ? e.message : 'Nem sikerült betölteni a 2FA állapotát.';
		}
	}

	async function startSetup() {
		error = '';
		success = '';
		busy = true;
		backupCodes = [];
		try {
			const data = await api<{ secret: string; otpauth_uri: string }>('/auth/2fa/setup.php', {
				method: 'POST',
				auth: true
			});
			secret = data.secret;
			pendingSetup = true;
			otpauthUri = data.otpauth_uri;
			qrDataUrl = await QRCode.toDataURL(data.otpauth_uri, { width: 220, margin: 1 });
			setupCode = '';
		} catch (e) {
			error = e instanceof ApiError ? e.message : 'Nem sikerült elindítani a 2FA beállítását.';
		} finally {
			busy = false;
		}
	}

	async function cancelSetup() {
		if (busy) return;
		secret = '';
		pendingSetup = false;
		otpauthUri = '';
		qrDataUrl = '';
		setupCode = '';
		error = '';
	}

	async function enable2fa() {
		error = '';
		success = '';
		if (setupCode.trim() === '') {
			error = 'Add meg a 6 jegyű kódot.';
			return;
		}
		busy = true;
		try {
			const data = await api<{ two_factor_enabled: boolean; backup_codes: string[] }>(
				'/auth/2fa/enable.php',
				{ method: 'POST', auth: true, body: { code: setupCode.trim() } }
			);
			backupCodes = data.backup_codes;
			enabled = true;
			pendingSetup = false;
			secret = '';
			otpauthUri = '';
			qrDataUrl = '';
			setupCode = '';
			success = 'A kétfaktoros hitelesítés be van kapcsolva.';
			if (auth.user) auth.user = { ...auth.user, two_factor_enabled: true };
			await loadStatus();
		} catch (e) {
			error = e instanceof ApiError ? e.message : 'Nem sikerült bekapcsolni a 2FA-t.';
		} finally {
			busy = false;
		}
	}

	async function disable2fa(event: SubmitEvent) {
		event.preventDefault();
		error = '';
		success = '';
		if (disablePassword === '') {
			error = 'Add meg a jelszavadat.';
			return;
		}
		busy = true;
		try {
			await api('/auth/2fa/disable.php', {
				method: 'POST',
				auth: true,
				body: { password: disablePassword }
			});
			disablePassword = '';
			backupCodes = [];
			enabled = false;
			success = 'A kétfaktoros hitelesítés ki van kapcsolva.';
			if (auth.user) auth.user = { ...auth.user, two_factor_enabled: false };
			await loadStatus();
		} catch (e) {
			error = e instanceof ApiError ? e.message : 'Nem sikerült kikapcsolni a 2FA-t.';
		} finally {
			busy = false;
		}
	}

	async function copy(text: string, field: string) {
		try {
			await navigator.clipboard.writeText(text);
			copiedField = field;
			setTimeout(() => {
				if (copiedField === field) copiedField = '';
			}, 1500);
		} catch {
			// vágólap nem érhető el
		}
	}
</script>

<svelte:head>
	<title>Beállítások – kwiz.hu</title>
</svelte:head>


<div class="mx-auto max-w-3xl px-3 py-6 sm:px-4 sm:py-8">
	<a href="/dashboard" class="btn-ghost !px-2">
		<ArrowLeft size={16} /> Vissza az irányítópultra
	</a>

	<h1 class="mt-4 break-words text-[2rem] font-extrabold tracking-[-0.02em] text-slate-900 sm:text-4xl">Beállítások</h1>
	<p class="mt-1 text-sm text-slate-500">Fiókod biztonsági beállításai.</p>

	{#if error}
		<p class="mt-4 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-base font-semibold text-rose-700">{error}</p>
	{/if}
	{#if success}
		<p class="mt-4 flex items-center gap-2 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-700">
			<Check size={16} /> {success}
		</p>
	{/if}

	{#if loading}
		<div class="flex justify-center py-20 text-violet-600"><LoaderCircle class="animate-spin" size={32} /></div>
	{:else}
		<div class="card mt-6 p-4 sm:p-6">
			<div class="flex flex-wrap items-start justify-between gap-4">
				<div class="flex min-w-0 items-start gap-3">
					<span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl {enabled ? 'bg-emerald-100 text-emerald-600' : 'bg-slate-100 text-slate-500'}">
						{#if enabled}<ShieldCheck size={22} />{:else}<ShieldOff size={22} />{/if}
					</span>
					<div class="min-w-0">
						<h2 class="break-words text-2xl font-extrabold tracking-[-0.015em] text-slate-900">Kétfaktoros hitelesítés (2FA)</h2>
						<p class="mt-1 text-sm text-slate-500">
							{#if enabled}
								Aktív. Bejelentkezéskor egy 6 jegyű kódot kérünk az authenticator alkalmazásból.
							{:else}
								Inaktív. Kapcsold be, hogy bejelentkezéskor egy 6 jegyű kódot is kérjünk.
							{/if}
						</p>
						{#if enabled}
							<p class="mt-1 text-xs text-slate-400">Felhasználható tartalék kódok: {backupRemaining} db</p>
						{/if}
					</div>
				</div>
				{#if !enabled && secret === '' && !pendingSetup}
					<button type="button" class="btn-primary" onclick={startSetup} disabled={busy}>
						{#if busy}<LoaderCircle class="animate-spin" size={16} />{:else}<ShieldCheck size={16} />{/if}
						Beállítás
					</button>
				{/if}
			</div>

			{#if backupCodes.length > 0}
				<div class="mt-5 rounded-2xl border border-amber-200 bg-amber-50 p-4">
					<p class="flex items-center gap-2 text-sm font-bold text-amber-900">
						<KeyRound size={16} /> Tartalék kódok – csak most láthatók egyszer!
					</p>
					<p class="mt-1 text-xs text-amber-800">
						Írd le vagy mentsd el őket biztonságos helyre. Ha nincs nálad az authenticator, ezekkel tudsz belépni. Mindegyik kód csak egyszer használható.
					</p>
					<div class="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-4">
						{#each backupCodes as c}
							<span class="rounded-lg bg-white px-3 py-2 text-center font-mono text-sm font-bold tracking-wider text-slate-800">{c}</span>
						{/each}
					</div>
					<button type="button" class="btn-secondary mt-3 !py-2 !text-xs" onclick={() => copy(backupCodes.join('\n'), 'backup')}>
						{#if copiedField === 'backup'}<Check size={14} /> Másolva{:else}<Copy size={14} /> Összes másolása{/if}
					</button>
				</div>
			{/if}

			{#if !enabled && (secret !== '' || pendingSetup)}
				{#if secret === ''}
					<div class="mt-5 rounded-2xl bg-slate-50 p-4 text-sm text-slate-600">
						<p>Egy korábbi beállítás félbeszakadt. Indítsd újra a beállítást egy új kulcsért.</p>
						<button type="button" class="btn-primary mt-3" onclick={startSetup} disabled={busy}>
							<ShieldCheck size={16} /> Új kulcs generálása
						</button>
					</div>
				{:else}
					<div class="mt-5 space-y-4 rounded-2xl bg-slate-50 p-4 sm:p-5">
						<ol class="list-decimal space-y-1 pl-5 text-sm text-slate-600">
							<li>Telepíts egy authenticator alkalmazást (pl. Google Authenticator, Microsoft Authenticator, Authy).</li>
							<li>Olvasd be az alábbi QR-kódot, vagy írd be kézzel a kulcsot.</li>
							<li>Írd be az alkalmazásban megjelenő 6 jegyű kódot, majd erősítsd meg.</li>
						</ol>

						<div class="flex flex-col items-center gap-5 sm:flex-row sm:items-start">
							{#if qrDataUrl}
								<img src={qrDataUrl} alt="2FA QR-kód" decoding="async" class="h-44 w-44 shrink-0 rounded-xl border border-slate-200 bg-white p-2 sm:h-56 sm:w-56" />
							{/if}
							<div class="w-full min-w-0 space-y-3 sm:flex-1">
								<div>
									<p class="label">Kézi kulcs</p>
									<div class="flex items-center gap-2">
										<code class="min-w-0 flex-1 break-all rounded-lg bg-white px-3 py-2 font-mono text-sm font-semibold text-slate-800">{secret}</code>
										<button type="button" class="btn-secondary !px-2.5 !py-2" onclick={() => copy(secret, 'secret')} aria-label="Kulcs másolása">
											{#if copiedField === 'secret'}<Check size={15} />{:else}<Copy size={15} />{/if}
										</button>
									</div>
								</div>
								<div>
									<label class="label" for="setup-code">6 jegyű kód az alkalmazásból</label>
									<input
										id="setup-code"
										class="input text-center font-mono !text-xl tracking-[0.3em]"
										inputmode="numeric"
										maxlength="6"
										placeholder="000000"
										bind:value={setupCode}
									/>
								</div>
								<div class="flex flex-wrap gap-2">
									<button type="button" class="btn-primary" onclick={enable2fa} disabled={busy}>
										{#if busy}<LoaderCircle class="animate-spin" size={16} />{:else}<ShieldCheck size={16} />{/if}
										2FA bekapcsolása
									</button>
									<button type="button" class="btn-secondary" onclick={cancelSetup} disabled={busy}>Mégse</button>
								</div>
							</div>
						</div>
					</div>
				{/if}
			{/if}

			{#if enabled}
				<form class="mt-5 space-y-3 rounded-2xl bg-slate-50 p-4 sm:p-5" onsubmit={disable2fa}>
					<p class="text-sm font-semibold text-slate-700">2FA kikapcsolása</p>
					<p class="text-xs text-slate-500">A kikapcsoláshoz add meg a jelszavadat.</p>
					<div class="flex flex-wrap items-end gap-2">
						<div class="w-full min-w-0 flex-1 sm:w-auto sm:min-w-56">
							<label class="label" for="disable-password">Jelszó</label>
							<input id="disable-password" class="input" type="password" autocomplete="current-password" bind:value={disablePassword} />
						</div>
						<button type="submit" class="btn-secondary !text-rose-600 hover:!bg-rose-50" disabled={busy}>
							{#if busy}<LoaderCircle class="animate-spin" size={16} />{:else}<ShieldOff size={16} />{/if}
							2FA kikapcsolása
						</button>
					</div>
				</form>
			{/if}
		</div>
	{/if}
</div>
