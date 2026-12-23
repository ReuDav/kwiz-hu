<script lang="ts">
	import { LoaderCircle } from 'lucide-svelte';

	let {
		title = 'A következő kérdésre várunk…',
		hint = 'Készülj fel! A kérdés hamarosan megjelenik.'
	}: { title?: string; hint?: string } = $props();
</script>

<div class="mx-auto flex max-w-md flex-col items-center rounded-3xl bg-slate-950/80 px-6 py-10 text-center text-white ring-1 ring-white/10" role="status" aria-live="polite">
	<div class="relative flex h-24 w-24 items-center justify-center">
		<span class="absolute inset-0 animate-ping rounded-full bg-violet-500/20 motion-reduce:animate-none"></span>
		<span class="absolute inset-2 rounded-full bg-violet-500/20 ring-1 ring-violet-300/30"></span>
		<LoaderCircle class="relative animate-spin text-amber-300 motion-reduce:animate-none" size={42} />
	</div>
	<p class="mt-6 text-xl font-extrabold">{title}</p>
	<p class="mt-1 text-sm text-violet-200">{hint}</p>
	<div class="mt-5 flex items-center gap-2" aria-hidden="true">
		{#each [0, 1, 2] as i}
			<span class="h-2.5 w-2.5 animate-bounce rounded-full bg-amber-300 motion-reduce:animate-none" style="animation-delay: {i * 140}ms"></span>
		{/each}
	</div>
</div>
