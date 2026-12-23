<script lang="ts">
	import { onMount } from 'svelte';
	import { api, ApiError } from '$lib/api';
	import type { ParticipantGroup, Session } from '$lib/types';
	import { X, Send, LoaderCircle, CheckCircle2, AlertTriangle, Users } from 'lucide-svelte';

	let { session, quizTitle, onclose }: { session: Session; quizTitle?: string; onclose: () => void } = $props();

	let groups = $state<ParticipantGroup[]>([]);
	let loading = $state(true);
	let loadError = $state('');
	let selected = $state<number[]>([]);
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

	const recipients = $derived.by(() => {
		const seen = new Set<string>();
		for (const g of groups) {
			if (!selected.includes(g.id)) continue;
			for (const m of g.members) seen.add(m.email.toLowerCase());
		}
		return seen.size;
	});

	function toggle(id: number) {
		if (result) return;
		selected = selected.includes(id) ? selected.filter((x) => x !== id) : [...selected, id];
	}

	async function send() {
		if (sending || selected.length === 0) return;
		sending = true;
		error = '';
		try {
			result = await api<{ sent: number; failed: number; total: number; message: string }>('/sessions/send-homework.php', {
				method: 'POST',
				auth: true,
				body: { session_id: session.id, group_ids: selected }
			});
		} catch (e) {
			error = e instanceof ApiError ? e.message : 'Nem sikerült elküldeni az e-maileket.';
		} finally {
			sending = false;
		}
	}

	const deadline = $derived(
		session.expires_at ? new Date(session.expires_at).toLocaleString('hu-HU') : null
	);
</script>

<div class="modal-overlay fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-3 backdrop-blur-sm sm:p-4">
	<div class="mail-modal modal-panel card max-h-[92vh] w-full max-w-lg overflow-y-auto p-4 shadow-2xl sm:p-6" role="dialog" aria-modal="true" aria-label="Házi feladat küldése e-mailben">
		<div class="flex items-start justify-between gap-4">
			<div class="min-w-0">
				<h2 class="text-2xl font-extrabold tracking-[-0.015em] text-slate-900">Házi feladat e-mailben</h2>
				<p class="mt-1 truncate text-sm text-slate-500">{quizTitle || session.quiz_title || 'Kvíz'}{#if deadline} · Határidő: {deadline}{/if}</p>
			</div>
			<button type="button" class="btn-ghost !px-2" onclick={onclose} disabled={sending} aria-label="Bezárás">
				<X size={18} />
			</button>
		</div>

		<p class="mt-4 text-sm leading-relaxed text-slate-600">
			Válaszd ki, kiknek küldjük ki a házi feladatot. Mindenki a mostani kwiz.hu stílusú e-mailt kapja, benne a belépőkóddal, a határidővel és a közvetlen linkkel.
		</p>

		{#if loading}
			<div class="flex justify-center py-10 text-violet-600"><LoaderCircle class="animate-spin" size={28} /></div>
		{:else if loadError}
			<p class="mt-4 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-700" role="alert">{loadError}</p>
		{:else if groups.length === 0}
			<div class="mt-4 rounded-2xl border border-slate-200 bg-slate-50 px-4 py-5 text-center">
				<p class="text-sm text-slate-600">Még nincs csoportod. Előbb hozz létre egy csoportot a tagok nevével és e-mail címével.</p>
				<a href="/dashboard#groups" class="btn-primary mt-3 !px-4 !py-2 !text-sm" onclick={onclose}>Csoportok létrehozása</a>
			</div>
		{:else}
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
					<span class="mr-auto text-xs text-slate-500">{recipients > 0 ? `${recipients} címzett` : 'Válassz legalább egy csoportot'}</span>
					<button type="button" class="btn-secondary" onclick={onclose} disabled={sending}>Mégse</button>
					<button type="button" class="btn-primary" onclick={send} disabled={sending || selected.length === 0}>
						{#if sending}<LoaderCircle class="animate-spin" size={18} />{:else}<Send size={18} />{/if}
						Küldés{recipients > 0 ? ` (${recipients})` : ''}
					</button>
				{/if}
			</div>
		{/if}
	</div>
</div>
