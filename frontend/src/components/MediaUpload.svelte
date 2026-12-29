<script lang="ts">
	import { apiUpload, ApiError } from '$lib/api';
	import { Upload, LoaderCircle, X, Image as ImageIcon, Film } from 'lucide-svelte';
	import QuestionImage from '$components/QuestionImage.svelte';

	let {
		value = '',
		onchange,
		kind = 'image',
		label = 'Kép feltöltése',
		fit = 'contain'
	}: {
		value?: string;
		onchange?: (url: string) => void;
		kind?: 'image' | 'video' | 'any';
		label?: string;
		fit?: string;
	} = $props();

	let fileInput = $state<HTMLInputElement | undefined>();
	let uploading = $state(false);
	let error = $state('');

	const accept = $derived(
		kind === 'image'
			? 'image/jpeg,image/png,image/webp'
			: kind === 'video'
				? 'video/webm,video/mp4,video/quicktime,video/ogg'
				: 'image/jpeg,image/png,image/webp,video/webm,video/mp4,video/quicktime,video/ogg'
	);
	const isVideo = $derived(
		kind === 'video' || /\.(webm|mp4|mov|ogv)(\?.*)?$/i.test(value) || value.includes('/video/')
	);
	const hint = $derived(
		kind === 'video'
			? 'WebM, MP4, MOV vagy OGG, max. 30 MB.'
			: kind === 'any'
				? 'Kép (max. 10 MB) vagy videó (max. 30 MB). A kép WebP lesz.'
				: 'JPG, PNG vagy WebP, max. 10 MB. Feltöltéskor WebP-re konvertáljuk.'
	);

	function pickFile() {
		if (!uploading) fileInput?.click();
	}

	async function handleFile(event: Event) {
		const input = event.currentTarget as HTMLInputElement;
		const file = input.files?.[0];
		if (!file) return;
		error = '';
		uploading = true;
		try {
			const uploadKind = kind === 'any' ? (file.type.startsWith('video/') ? 'video' : 'image') : kind;
			const form = new FormData();
			form.append('kind', uploadKind);
			form.append('file', file);
			const data = await apiUpload<{ url: string }>('/media/upload.php', form);
			onchange?.(data.url);
		} catch (e) {
			error = e instanceof ApiError ? e.message : 'A feltöltés nem sikerült.';
		} finally {
			uploading = false;
			if (fileInput) fileInput.value = '';
		}
	}

	function clearFile() {
		error = '';
		onchange?.('');
	}
</script>

<div>
	<input bind:this={fileInput} type="file" class="hidden" accept={accept} onchange={handleFile} />

	{#if value}
		<div class="rounded-xl border border-slate-200 bg-slate-50/80 p-2.5">
			{#if isVideo}
				<video controls src={value} class="max-h-56 w-full rounded-lg bg-black">
					<track kind="captions" />
				</video>
			{:else}
				<QuestionImage src={value} alt="Feltöltött kép" style={fit} size="sm" loading="lazy" class="w-full" />
			{/if}
			<div class="mt-2 flex flex-wrap items-center gap-2">
				<button type="button" class="btn-secondary !px-3 !py-1.5 !text-xs" onclick={pickFile} disabled={uploading}>
					{#if uploading}<LoaderCircle class="animate-spin" size={14} />{:else}<Upload size={14} />{/if}
					Csere
				</button>
				<button
					type="button"
					class="btn-ghost !px-2 !py-1.5 !text-xs text-rose-500 hover:!bg-rose-50 hover:!text-rose-600"
					onclick={clearFile}
					disabled={uploading}
				>
					<X size={14} /> Törlés
				</button>
				<span class="ml-auto text-[11px] text-slate-500">{isVideo ? 'WebM' : 'WebP'}</span>
			</div>
		</div>
	{:else}
		<button
			type="button"
			class="flex w-full items-center justify-center gap-2 rounded-xl border-2 border-dashed border-slate-200 bg-white/70 px-4 py-4 text-sm font-semibold text-slate-600 transition hover:border-violet-300 hover:bg-violet-50/40 disabled:cursor-not-allowed disabled:opacity-50"
			onclick={pickFile}
			disabled={uploading}
		>
			{#if uploading}
				<LoaderCircle class="animate-spin" size={18} /> Feltöltés...
			{:else}
				{#if kind === 'image'}<ImageIcon size={18} />{:else if kind === 'video'}<Film size={18} />{:else}<Upload size={18} />{/if}
				{label}
			{/if}
		</button>
	{/if}

	{#if error}
		<p class="mt-2 rounded-xl bg-rose-50 px-3 py-2 text-xs text-rose-700">{error}</p>
	{/if}
	<p class="mt-1.5 text-xs text-slate-500">{hint}</p>
</div>
