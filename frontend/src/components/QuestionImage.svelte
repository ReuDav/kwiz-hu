<script lang="ts">
	import { normalizeMediaStyle } from '$lib/media';

	let {
		src,
		alt = 'Kérdés képe',
		style = 'contain',
		size = 'md',
		loading = 'eager',
		priority = false,
		class: className = ''
	}: {
		src: string;
		alt?: string;
		style?: unknown;
		size?: 'sm' | 'md' | 'lg';
		loading?: 'lazy' | 'eager';
		priority?: boolean;
		class?: string;
	} = $props();

	const fit = $derived(normalizeMediaStyle(style));
</script>

{#if fit === 'contain'}
	<span class="qmedia qmedia-contain qmedia-{size} {className}">
		<img {src} {alt} {loading} decoding="async" fetchpriority={priority ? 'high' : undefined} />
	</span>
{:else}
	<span class="qmedia qmedia-frame qmedia-{fit} qmedia-{size} {className}">
		<img {src} {alt} {loading} decoding="async" fetchpriority={priority ? 'high' : undefined} />
	</span>
{/if}
