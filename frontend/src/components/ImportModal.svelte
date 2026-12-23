<script lang="ts">
	import { apiUpload, downloadWithAuth, ApiError } from '$lib/api';
	import type { NewQuestion } from '$lib/types';
	import { X, Upload, FileText, FileSpreadsheet, FileType, LoaderCircle, Download, CheckCircle2 } from 'lucide-svelte';

	let {
		onClose,
		onImported
	}: {
		onClose: () => void;
		onImported: (questions: NewQuestion[]) => void;
	} = $props();

	let file = $state<File | null>(null);
	let loading = $state(false);
	let downloading = $state('');
	let error = $state('');
	let warnings = $state<string[]>([]);
	let resultCount = $state(0);
	let done = $state(false);

	const templates = [
		{ format: 'txt', label: 'TXT sablon', icon: FileText },
		{ format: 'xlsx', label: 'Excel sablon', icon: FileSpreadsheet },
		{ format: 'docx', label: 'Word sablon', icon: FileType }
	] as const;

	async function downloadTemplate(format: string) {
		error = '';
		downloading = format;
		try {
			await downloadWithAuth(`/templates/download.php?format=${format}`, `sablon_kviz.${format}`);
		} catch (e) {
			error = e instanceof ApiError ? e.message : 'Nem sikerült letölteni a sablont.';
		} finally {
			downloading = '';
		}
	}

	function onFileChange(event: Event) {
		const input = event.currentTarget as HTMLInputElement;
		file = input.files && input.files.length > 0 ? input.files[0] : null;
		error = '';
		warnings = [];
	}

	async function importFile() {
		error = '';
		warnings = [];
		if (!file) {
			error = 'Válassz ki egy .txt, .xlsx vagy .docx fájlt.';
			return;
		}
		loading = true;
		try {
			const form = new FormData();
			form.append('file', file);
			const data = await apiUpload<{ questions: NewQuestion[]; count: number; errors: string[] }>(
				'/quizzes/import.php',
				form
			);
			onImported(data.questions);
			resultCount = data.count;
			warnings = data.errors ?? [];
			if (warnings.length === 0) {
				onClose();
			} else {
				done = true;
			}
		} catch (e) {
			error = e instanceof ApiError ? e.message : 'Nem sikerült importálni a fájlt.';
		} finally {
			loading = false;
		}
	}
</script>

<svelte:window onkeydown={(e) => e.key === 'Escape' && !loading && onClose()} />

<div class="modal-overlay fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-3 sm:p-4">
	<div class="modal-panel card max-h-[90vh] w-full max-w-xl overflow-y-auto p-4 sm:p-6" role="dialog" aria-modal="true" aria-label="Kérdések importálása">
		<div class="flex items-start justify-between gap-3 sm:gap-4">
			<div class="min-w-0">
				<h2 class="flex items-center gap-2 text-lg font-bold text-slate-900 sm:text-xl">
					<Upload class="shrink-0 text-violet-600" size={20} /> Kérdések importálása
				</h2>
				<p class="mt-1 text-sm text-slate-500">
					Egy TXT, XLSX vagy DOCX fájlból. Kezdd a mintasablon letöltésével, töltsd ki, majd töltsd fel.
				</p>
			</div>
			<button type="button" class="btn-ghost shrink-0 !px-2" onclick={onClose} disabled={loading} aria-label="Bezárás">
				<X size={18} />
			</button>
		</div>

		{#if done}
			<div class="mt-6 space-y-4">
				<p class="flex items-center gap-2 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-700">
					<CheckCircle2 size={16} /> {resultCount} kérdés hozzáadva a kvízhez.
				</p>
				{#if warnings.length > 0}
					<div class="rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-800">
						<p class="font-semibold">Néhány sort kihagytunk:</p>
						<ul class="mt-1 list-disc space-y-0.5 pl-5">
							{#each warnings as w}
								<li>{w}</li>
							{/each}
						</ul>
					</div>
				{/if}
				<div class="flex justify-end">
					<button type="button" class="btn-primary" onclick={onClose}>Bezárás</button>
				</div>
			</div>
		{:else}
			<div class="mt-5 space-y-5">
				<div>
					<span class="label">Mintasablonok letöltése</span>
					<div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
						{#each templates as t}
							{@const Icon = t.icon}
							<button
								type="button"
								class="btn-secondary !justify-center !py-2.5 !text-xs"
								onclick={() => downloadTemplate(t.format)}
								disabled={downloading !== '' || loading}
							>
								{#if downloading === t.format}<LoaderCircle class="animate-spin" size={15} />{:else}<Download size={15} />{/if}
								<Icon size={15} /> {t.label}
							</button>
						{/each}
					</div>
				</div>

				<div class="rounded-xl bg-slate-50 px-4 py-3 text-xs leading-relaxed text-slate-600">
					<p class="font-semibold text-slate-700">Formátumok:</p>
					<p><b>TXT / DOCX:</b> számozott kérdések (<code>1. Kérdés</code>) és <code>A)</code> válaszok. A helyes válasz végére <code>(Correct)</code> kerül. Több (Correct) esetén többszörös választás lesz.</p>
					<p class="mt-1"><b>XLSX:</b> 1 sor = 1 kérdés. Oszlopok: kérdés, típus (single/multiple/true_false), A–D válaszok, helyes betűjel(ek) pl. <code>B</code> vagy <code>A,C</code>, időlimit, magyarázat. Wordben ugyanez táblázatként is működik.</p>
				</div>

				<div>
					<label class="label" for="import-file">Fájl kiválasztása</label>
					<input
						id="import-file"
						class="input !py-2.5 file:mr-3 file:rounded-lg file:border-0 file:bg-violet-100 file:px-3 file:py-1.5 file:text-sm file:font-semibold file:text-violet-700"
						type="file"
						accept=".txt,.xlsx,.docx"
						onchange={onFileChange}
						disabled={loading}
					/>
				</div>

				{#if error}
					<p class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-base font-semibold text-rose-700">{error}</p>
				{/if}

				<div class="flex flex-wrap justify-end gap-2">
					<button type="button" class="btn-secondary" onclick={onClose} disabled={loading}>Mégse</button>
					<button type="button" class="btn-primary" onclick={importFile} disabled={loading || !file}>
						{#if loading}<LoaderCircle class="animate-spin" size={18} />{:else}<Upload size={18} />{/if}
						{loading ? 'Importálás...' : 'Importálás'}
					</button>
				</div>
			</div>
		{/if}
	</div>
</div>
