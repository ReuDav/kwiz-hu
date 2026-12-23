<script lang="ts">
	import { normalizeMediaStyle } from '$lib/media';

	let {
		src,
		alt = 'Kérdés képe',
		style = 'contain',
		size = 'md',
		class: className = ''
	}: {
		src: string;
		alt?: string;
		style?: unknown;
		size?: 'sm' | 'md' | 'lg';
		class?: string;
	} = $props();

	const fit = $derived(normalizeMediaStyle(style));
</script>

{#if fit === 'contain'}
	<span class="qmedia qmedia-contain qmedia-{size} {className}">
		<img {src} {alt} decoding="async" />
	</span>
{:else}
	<span class="qmedia qmedia-frame qmedia-{fit} qmedia-{size} {className}">
		<img {src} {alt} decoding="async" />
	</span>
{/if}
