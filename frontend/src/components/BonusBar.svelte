<script lang="ts">
	import { Zap, Shield, ShieldCheck, Flame, LoaderCircle, Check } from 'lucide-svelte';
	import PlayerAvatar from '$components/PlayerAvatar.svelte';
	import type { BonusPlayer, BonusState } from '$lib/types';

	interface Props {
		bonus: BonusState;
		players: BonusPlayer[];
		busy: boolean;
		error: string;
		result: { title: string; lines: string[] } | null;
		onStrike: (targetId: number) => void;
		onShield: () => void;
		onSuperStrike: (targetIds: number[]) => void;
	}

	let { bonus, players, busy, error, result, onStrike, onShield, onSuperStrike }: Props = $props();

	let mode = $state<'none' | 'strike' | 'super'>('none');
	let selected = $state<number[]>([]);

	const others = $derived(players.filter((p) => !p.is_me));
	const superNeed = $derived(Math.min(3, others.length));
	const visible = $derived(
		bonus.choices > 0 || bonus.strikes >= 3 || bonus.shield > 0 || result !== null || error !== ''
	);

	// Ha elfogyott a választás vagy a super strike, a nyitott választó bezárul.
	$effect(() => {
		if (mode === 'strike' && bonus.choices < 1) mode = 'none';
		if (mode === 'super' && bonus.strikes < 3) mode = 'none';
	});

	function openStrike() {
		selected = [];
		mode = 'strike';
	}

	function openSuper() {
		selected = [];
		mode = 'super';
	}

	function toggleSuper(id: number) {
		if (busy) return;
		if (selected.includes(id)) {
			selected = selected.filter((x) => x !== id);
		} else if (selected.length < superNeed) {
			selected = [...selected, id];
		}
	}
</script>

{#if visible}
	<div class="mx-auto mt-4 flex w-full max-w-xl flex-col items-center gap-3 rounded-2xl bg-slate-950/80 px-4 py-4 text-center ring-1 ring-white/10">
		{#if bonus.shield > 0 || bonus.strikes > 0}
			<div class="flex flex-wrap items-center justify-center gap-2 text-xs">
				{#if bonus.shield > 0}
					<span class="inline-flex items-center gap-1.5 rounded-full bg-sky-500/25 px-3 py-1.5 font-bold text-sky-100 ring-1 ring-sky-300/30">
						{#if bonus.shield === 2}<ShieldCheck size={14} /> Visszapattanó pajzs aktív{:else}<Shield size={14} /> Pajzs aktív{/if}
					</span>
				{/if}
				{#if bonus.strikes > 0}
					<span class="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-1.5 font-semibold text-amber-200 ring-1 ring-white/15">
						Strike-ok: {bonus.strikes} / 3
						{#each [0, 1, 2] as i}
							{#if i < bonus.strikes}<Zap size={12} fill="currentColor" />{:else}<Zap size={12} class="text-white/25" />{/if}
						{/each}
					</span>
				{/if}
			</div>
		{/if}

		{#if result}
			<div class="w-full rounded-xl bg-amber-300/15 px-3 py-2 text-sm text-amber-50 ring-1 ring-amber-200/25">
				<p class="font-extrabold text-amber-200">{result.title}</p>
				{#each result.lines as line}
					<p class="mt-0.5">{line}</p>
				{/each}
			</div>
		{/if}
		{#if error}
			<p class="text-sm font-semibold text-rose-200">{error}</p>
		{/if}

		{#if mode === 'strike'}
			<p class="text-sm font-bold text-amber-200">Kit támadsz meg? (−500 pont)</p>
			{#if others.length === 0}
				<p class="text-sm text-violet-200">Nincs másik játékos, akit megtámadhatnál.</p>
			{:else}
				<div class="grid w-full grid-cols-1 gap-2 sm:grid-cols-2">
					{#each others as p (p.id)}
						<button
							type="button"
							class="flex items-center gap-2 rounded-xl bg-white/10 px-3 py-2 text-left text-sm font-semibold text-white ring-1 ring-white/15 transition hover:bg-white/20 disabled:opacity-50"
							disabled={busy}
							onclick={() => onStrike(p.id)}
						>
							<PlayerAvatar avatar={p.avatar} size={24} headOnly />
							<span class="min-w-0 flex-1 truncate">{p.nickname}</span>
							<span class="shrink-0 text-xs font-bold tabular-nums text-amber-200">{p.score} pont</span>
						</button>
					{/each}
				</div>
			{/if}
			<button type="button" class="text-xs font-semibold text-violet-200 underline underline-offset-2" onclick={() => (mode = 'none')}>Mégse</button>
		{:else if mode === 'super'}
			<p class="text-sm font-bold text-amber-200">Super strike: válassz {superNeed} játékost (−250 pont)</p>
			<div class="grid w-full grid-cols-1 gap-2 sm:grid-cols-2">
				{#each others as p (p.id)}
					{@const on = selected.includes(p.id)}
					<button
						type="button"
						class="flex items-center gap-2 rounded-xl px-3 py-2 text-left text-sm font-semibold text-white ring-1 transition {on ? 'bg-amber-300/25 ring-amber-300' : 'bg-white/10 ring-white/15 hover:bg-white/20'} disabled:opacity-50"
						aria-pressed={on}
						disabled={busy || (!on && selected.length >= superNeed)}
						onclick={() => toggleSuper(p.id)}
					>
						<PlayerAvatar avatar={p.avatar} size={24} headOnly />
						<span class="min-w-0 flex-1 truncate">{p.nickname}</span>
						{#if on}<Check size={16} class="shrink-0 text-amber-200" />{/if}
					</button>
				{/each}
			</div>
			<div class="flex flex-wrap items-center justify-center gap-2">
				<button
					type="button"
					class="inline-flex min-h-11 items-center gap-2 rounded-full bg-amber-300 px-5 py-2.5 text-sm font-extrabold text-slate-900 ring-1 ring-amber-100 transition hover:bg-amber-200 disabled:opacity-50"
					disabled={busy || selected.length !== superNeed}
					onclick={() => onSuperStrike([...selected])}
				>
					{#if busy}<LoaderCircle class="animate-spin" size={16} />{:else}<Flame size={16} />{/if}
					Super strike indítása ({selected.length}/{superNeed})
				</button>
				<button type="button" class="text-xs font-semibold text-violet-200 underline underline-offset-2" onclick={() => (mode = 'none')}>Mégse</button>
			</div>
		{:else}
			{#if bonus.choices > 0}
				<p class="text-sm font-bold text-amber-200">Bónuszod van! Válassz:</p>
				<div class="grid w-full grid-cols-1 gap-2 sm:grid-cols-2">
					<button
						type="button"
						class="flex min-h-16 flex-col items-center justify-center gap-1 rounded-xl bg-white/10 px-4 py-3 font-bold text-white ring-1 ring-white/15 transition hover:bg-white/20 disabled:opacity-50"
						disabled={busy || others.length === 0}
						onclick={openStrike}
					>
						<span class="inline-flex items-center gap-1.5 text-base"><Zap size={18} class="text-amber-300" /> Strike</span>
						<span class="text-xs font-medium text-violet-200">−500 pont egy általad választott játékosnak</span>
					</button>
					<button
						type="button"
						class="flex min-h-16 flex-col items-center justify-center gap-1 rounded-xl bg-white/10 px-4 py-3 font-bold text-white ring-1 ring-white/15 transition hover:bg-white/20 disabled:opacity-50"
						disabled={busy || bonus.shield >= 2}
						onclick={onShield}
					>
						<span class="inline-flex items-center gap-1.5 text-base">
							{#if bonus.shield === 1}<ShieldCheck size={18} class="text-sky-300" />{:else}<Shield size={18} class="text-sky-300" />{/if}
							{bonus.shield === 1 ? 'Visszapattanó pajzs' : 'Pajzs'}
						</span>
						<span class="text-xs font-medium text-violet-200">
							{#if bonus.shield === 1}Támadó −500, te +250; utána eltűnik{:else if bonus.shield === 2}Már van visszapattanó pajzsod{:else}Kivédi a következő strike-ot, nem veszítesz pontot{/if}
						</span>
					</button>
				</div>
				{#if others.length === 0}<p class="text-xs text-violet-200">Strike-hoz legalább egy másik játékos kell.</p>{/if}
			{/if}
			{#if bonus.strikes >= 3}
				<button
					type="button"
					class="inline-flex min-h-11 items-center gap-2 rounded-full bg-amber-300/90 px-4 py-2 text-sm font-extrabold text-slate-900 ring-1 ring-amber-100 transition hover:bg-amber-200 disabled:opacity-50"
					disabled={busy || others.length === 0}
					onclick={openSuper}
				>
					<Flame size={16} /> Super strike kész! (−250 pont {superNeed} játékosnak)
				</button>
			{/if}
			{#if busy}<LoaderCircle class="animate-spin text-amber-200" size={18} />{/if}
		{/if}
	</div>
{/if}
