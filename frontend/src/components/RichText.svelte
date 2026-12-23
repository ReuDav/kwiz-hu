<script lang="ts">
	import { parseRichText } from '$lib/richtext';

	let { text, class: className = '' }: { text: string | null | undefined; class?: string } = $props();

	const segments = $derived(parseRichText(text));
</script>

<!-- Minden szegmens Svelte szöveginterpolációval jelenik meg: a HTML nem fut le. -->
<span class="rich-text {className}">
	{#each segments as seg, i (i)}
		{#if seg.type === 'code'}
			<span class="rich-block">
				<code class="rich-pre">{seg.value}</code>
			</span>
		{:else if seg.type === 'inline'}
			<code class="rich-inline">{seg.value}</code>
		{:else}
			<span class="rich-plain">{seg.value}</span>
		{/if}
	{/each}
</span>
