<script lang="ts">
	import { WifiOff, Wifi } from 'lucide-svelte';

	let { lost, restored }: { lost: boolean; restored: boolean } = $props();
</script>

{#if lost}
	<div
		class="sticky top-0 z-[70] flex items-center justify-center gap-2 bg-amber-400 px-3 py-2 text-center text-sm font-bold text-slate-950 shadow-md"
		role="status"
		aria-live="polite"
	>
		<WifiOff size={16} class="shrink-0" /> A kapcsolat megszakadt. Újracsatlakozás…
	</div>
{:else if restored}
	<div
		class="sticky top-0 z-[70] flex items-center justify-center gap-2 bg-emerald-500 px-3 py-2 text-center text-sm font-bold text-white shadow-md"
		role="status"
		aria-live="polite"
	>
		<Wifi size={16} class="shrink-0" /> A kapcsolat helyreállt.
	</div>
{/if}
