<script lang="ts">
	import { onMount } from 'svelte';
	import { api, ApiError } from '$lib/api';
	import type { ParticipantGroup, Session } from '$lib/types';
	import { X, Send, LoaderCircle, CheckCircle2, AlertTriangle, Users, Mail } from 'lucide-svelte';

	let { session, quizTitle, onclose }: { session: Session; quizTitle?: string; onclose: () => void } = $props();

	let groups = $state<ParticipantGroup[]>([]);
	let loading = $state(true);
	let loadError = $state('');
	let selected = $state<number[]>([]);
	let directEmails = $state('');
	let sending = $state(false);
	let error = $state('');
	let result = $state<{ sent: number; failed: number; total: number; message: string } | null>(null);

	onMount(async () => {
		try {
			const data = await api<{ groups: ParticipantGroup[] }>('/groups/list.php', { auth: true });
			groups = data.groups;
		} catch (e) {
			loadError = e instanceof ApiError ? e.message : 'Nem sikerült betölteni a csoportokat.';
		} finally {
			loading = false;
		}
	});

	// Közvetlen címzettek: soronként, vesszővel vagy pontosvesszővel elválasztva.
	// Forma: pelda@iskola.hu vagy Név <pelda@iskola.hu>
	const parsedDirect = $derived.by(() => {
		const out: { name: string; email: string }[] = [];
		const seen = new Set<string>();
		for (const raw of directEmails.split(/[\r\n,;]+/)) {
			const line = raw.trim();
			if (!line) continue;
			let name = '';
			let email = line;
			const m = /^(.*)<([^<>]+)>$/.exec(line);
			if (m) {
				name = m[1].trim().replace(/^["']|["']$/g, '');
				email = m[2].trim();
			}
			const lower = email.toLowerCase();
			if (!lower || seen.has(lower)) continue;
			seen.add(lower);
			out.push({ name, email: lower });
		}
		return out;
	});

	const directInvalid = $derived(
		parsedDirect.filter((x) => !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(x.email)).map((x) => x.email)
	);

	const groupRecipients = $derived.by(() => {
		const seen = new Set<string>();
		for (const g of groups) {
			if (!selected.includes(g.id)) continue;
			for (const m of g.members) {
				const email = m.email.toLowerCase();
				if (!seen.has(email) && !directInvalid.includes(email)) seen.add(email);
			}
		}
		return seen.size;
	});

	const recipients = $derived.by(() => {
		const all = new Set<string>();
		for (const g of groups) {
			if (!selected.includes(g.id)) continue;
			for (const m of g.members) all.add(m.email.toLowerCase());
		}
		for (const e of parsedDirect) all.add(e.email);
		return all.size;
	});

	const canSend = $derived(
		!sending && (selected.length > 0 || parsedDirect.length > 0) && directInvalid.length === 0
	);

	function toggle(id: number) {
		if (result) return;
		selected = selected.includes(id) ? selected.filter((x) => x !== id) : [...selected, id];
	}

	async function send() {
		if (!canSend) return;
		sending = true;
		error = '';
		try {
			result = await api<{ sent: number; failed: number; total: number; message: string }>('/sessions/send-homework.php', {
				method: 'POST',
				auth: true,
				body: { session_id: session.id, group_ids: selected, emails: parsedDirect }
			});
		} catch (e) {
			error = e instanceof ApiError ? e.message : 'Nem sikerült elküldeni az e-maileket.';
		} finally {
			sending = false;
		}
	}

	const opensLabel = $derived(
		session.opens_at ? new Date(session.opens_at).toLocaleString('hu-HU') : null
	);
	const deadline = $derived(
		session.expires_at ? new Date(session.expires_at).toLocaleString('hu-HU') : null
	);
	const retryCount = $derived(session.settings?.retry_count ?? 0);
</script>

<div class="modal-overlay fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-3 backdrop-blur-sm sm:p-4">
	<div class="mail-modal modal-panel card max-h-[92vh] w-full max-w-lg overflow-y-auto p-4 shadow-2xl sm:p-6" role="dialog" aria-modal="true" aria-label="Házi feladat küldése e-mailben">
		<div class="flex items-start justify-between gap-4">
			<div class="min-w-0">
				<h2 class="text-2xl font-extrabold tracking-[-0.015em] text-slate-900">Házi feladat e-mailben</h2>
				<p class="mt-1 truncate text-sm text-slate-500">{quizTitle || session.quiz_title || 'Kvíz'}</p>
				<p class="mt-1 text-xs text-slate-500">
					{#if opensLabel}Kitölthető: {opensLabel}{#if deadline} – {deadline}{/if}{:else if deadline}Határidő: {deadline}{/if}
					{#if retryCount > 0} · Újrapróbálkozás: {retryCount}{/if}
				</p>
			</div>
			<button type="button" class="btn-ghost !px-2" onclick={onclose} disabled={sending} aria-label="Bezárás">
				<X size={18} />
			</button>
		</div>

		<p class="mt-4 text-sm leading-relaxed text-slate-600">
			Válassz csoportot vagy osztályt, és/vagy írj be több e-mail címet. Mindenki ugyanazt a kwiz.hu stílusú meghívót kapja: belépőkód, kitölthető időszak és közvetlen link.
		</p>

		{#if loading}
			<div class="flex justify-center py-10 text-violet-600"><LoaderCircle class="animate-spin" size={28} /></div>
		{:else if loadError}
			<p class="mt-4 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-700" role="alert">{loadError}</p>
		{:else}
			{#if groups.length > 0}
				<div class="mt-4 space-y-2">
					{#each groups as group (group.id)}
						{@const checked = selected.includes(group.id)}
						<label class="flex cursor-pointer items-center gap-3 rounded-2xl border-2 p-3 transition {checked ? 'border-violet-400 bg-violet-50/80' : 'border-slate-200/80 bg-white/70 hover:border-violet-200'} {result ? 'cursor-default opacity-80' : ''}">
							<input
								type="checkbox"
								class="h-5 w-5 shrink-0 accent-[var(--accent-line)]"
								checked={checked}
								disabled={!!result}
								onchange={() => toggle(group.id)}
							/>
							<span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-violet-100 text-violet-700"><Users size={16} /></span>
							<span class="min-w-0 flex-1">
								<span class="block truncate text-sm font-semibold text-slate-800">{group.name}</span>
								<span class="block text-xs text-slate-500">{group.member_count} tag</span>
							</span>
						</label>
					{/each}
				</div>
			{:else}
				<div class="mt-4 rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3 text-xs text-slate-600">
					Még nincs csoportod vagy osztályod. Létrehozhatsz egyet az irányítópulton, vagy egyszerűen írd be a címzetteket lent.
					<a href="/dashboard#groups" class="font-semibold text-violet-700 underline" onclick={onclose}>Csoportok és osztályok</a>
				</div>
			{/if}

			<div class="mt-4">
				<label class="label" for="homework-emails">Címzettek e-mailben (opcionális, több is)</label>
				<textarea
					id="homework-emails"
					class="input min-h-24 resize-y !text-sm"
					rows="3"
					placeholder="pelda@iskola.hu&#10;Kovács Anna <anna@iskola.hu>"
					disabled={!!result}
					bind:value={directEmails}
				></textarea>
				<p class="mt-1 text-xs text-slate-500">Soronként, vesszővel vagy pontosvesszővel elválasztva. Forma: e-mail cím vagy Név &lt;e-mail cím&gt;.</p>
				{#if directInvalid.length > 0}
					<p class="mt-2 rounded-xl bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-700" role="alert">
						Érvénytelen e-mail cím: {directInvalid.join(', ')}
					</p>
				{/if}
			</div>

			{#if error}
				<p class="mt-4 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-700" role="alert">{error}</p>
			{/if}

			{#if result}
				<div class="mt-4 flex items-start gap-2 rounded-2xl border px-4 py-3 text-sm font-semibold {result.failed === 0 ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-amber-200 bg-amber-50 text-amber-800'}" role="status">
					{#if result.failed === 0}<CheckCircle2 size={18} class="mt-0.5 shrink-0" />{:else}<AlertTriangle size={18} class="mt-0.5 shrink-0" />{/if}
					<span>{result.message}{#if result.failed > 0}<span class="mt-1 block text-xs font-normal">Ellenőrizd az SMTP beállításokat, majd próbáld újra.</span>{/if}</span>
				</div>
			{/if}

			<div class="mt-5 flex flex-wrap items-center justify-end gap-2">
				{#if result}
					<button type="button" class="btn-primary" onclick={onclose}>Bezárás</button>
				{:else}
					<span class="mr-auto text-xs text-slate-500">
						{#if recipients > 0}
							{recipients} címzett
						{:else}
							Válassz csoportot vagy adj meg e-mail címet
						{/if}
					</span>
					<button type="button" class="btn-secondary" onclick={onclose} disabled={sending}>Mégse</button>
					<button type="button" class="btn-primary" onclick={send} disabled={!canSend}>
						{#if sending}<LoaderCircle class="animate-spin" size={18} />{:else}<Send size={18} />{/if}
						Küldés{recipients > 0 ? ` (${recipients})` : ''}
					</button>
				{/if}
			</div>
		{/if}
	</div>
</div>
