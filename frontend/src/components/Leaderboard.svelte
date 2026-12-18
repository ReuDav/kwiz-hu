<script lang="ts">
	import type { LeaderboardEntry } from '$lib/types';
	import { avatarEmoji } from '$lib/avatars';
	import { flip } from 'svelte/animate';
	import { fade } from 'svelte/transition';

	let { entries, title = 'Ranglista' }: { entries: LeaderboardEntry[]; title?: string } = $props();

	const medals = ['🥇', '🥈', '🥉'];
</script>

<div>
	{#if title}
		<h3 class="mb-3 text-sm font-bold uppercase tracking-wide text-slate-500">{title}</h3>
	{/if}

	{#if entries.length === 0}
		<p class="text-sm text-slate-400">Még nincs játékos.</p>
	{:else}
		<ol class="space-y-2">
			{#each entries as entry (entry.participant_id ?? entry.nickname)}
				<li
					animate:flip={{ duration: 300 }}
					transition:fade={{ duration: 150 }}
					class="flex items-center gap-3 rounded-xl border px-3 py-2.5 {entry.is_me ? 'border-violet-300 bg-violet-50' : 'border-slate-200 bg-white'}"
				>
					<span class="w-7 text-center text-sm font-bold text-slate-500">
						{entry.rank <= 3 ? medals[entry.rank - 1] : entry.rank}
					</span>
					<span class="text-xl">{avatarEmoji(entry.avatar)}</span>
					<span class="min-w-0 flex-1 truncate font-semibold text-slate-800">{entry.nickname}</span>
					<span class="tabular-nums font-bold text-violet-700">{entry.score}</span>
				</li>
			{/each}
		</ol>
	{/if}
</div>
