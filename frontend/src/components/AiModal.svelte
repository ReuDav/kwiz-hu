<script lang="ts">
	import { api, ApiError } from '$lib/api';
	import type { NewQuestion } from '$lib/types';
	import { X, Sparkles, LoaderCircle } from 'lucide-svelte';

	let {
		onClose,
		onGenerated
	}: {
		onClose: () => void;
		onGenerated: (questions: NewQuestion[]) => void;
	} = $props();

	let topic = $state('');
	let text = $state('');
	let count = $state(5);
	let difficulty = $state<'easy' | 'medium' | 'hard'>('medium');
	let language = $state('magyar');
	let loading = $state(false);
	let error = $state('');

	async function generate() {
		error = '';
		if (topic.trim() === '' && text.trim() === '') {
			error = 'Adj meg egy témát vagy másolj be szöveget.';
			return;
		}
		loading = true;
		try {
			const data = await api<{ questions: NewQuestion[] }>('/ai/generate.php', {
				method: 'POST',
				body: { topic: topic.trim(), text, count, language, difficulty },
				auth: true
			});
			onGenerated(data.questions);
		} catch (e) {
			error = e instanceof ApiError ? e.message : 'Váratlan hiba történt.';
		} finally {
			loading = false;
		}
	}
</script>

<svelte:window onkeydown={(e) => e.key === 'Escape' && !loading && onClose()} />

<div class="modal-overlay fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-3 sm:p-4">
	<div class="modal-panel card max-h-[90vh] w-full max-w-xl overflow-y-auto p-4 sm:p-6" role="dialog" aria-modal="true" aria-label="AI kvízgenerátor">
		<div class="flex items-start justify-between gap-3 sm:gap-4">
			<div class="min-w-0">
				<h2 class="flex items-center gap-2 text-lg font-bold text-slate-900 sm:text-xl">
					<Sparkles class="shrink-0 text-violet-600" size={20} /> AI kvízgenerátor
				</h2>
				<p class="mt-1 text-sm text-slate-500">Helyi Ollama (Qwen) modell. Adj meg egy témát és/vagy másolj be forrásszöveget.</p>
			</div>
			<button type="button" class="btn-ghost shrink-0 !px-2" onclick={onClose} disabled={loading} aria-label="Bezárás">
				<X size={18} />
			</button>
		</div>

		<div class="mt-5 space-y-4">
			<div>
				<label class="label" for="ai-topic">Téma</label>
				<input id="ai-topic" class="input" placeholder="Pl. Naprendszer, 5. osztály" bind:value={topic} />
			</div>
			<div>
				<label class="label" for="ai-text">Forrásszöveg (opcionális)</label>
				<textarea id="ai-text" class="input min-h-32" rows="5" placeholder="Másolj be ide egy szöveget, amiből kérdések készüljenek..." bind:value={text}></textarea>
			</div>
			<div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
				<div>
					<label class="label" for="ai-count">Kérdések száma</label>
					<select id="ai-count" class="input" bind:value={count}>
						{#each [3, 5, 8, 10, 15] as n}
							<option value={n}>{n} kérdés</option>
						{/each}
					</select>
				</div>
				<div>
					<label class="label" for="ai-difficulty">Nehézség</label>
					<select id="ai-difficulty" class="input" bind:value={difficulty}>
						<option value="easy">Könnyű</option>
						<option value="medium">Közepes</option>
						<option value="hard">Nehéz</option>
					</select>
				</div>
				<div>
					<label class="label" for="ai-language">Nyelv</label>
					<select id="ai-language" class="input" bind:value={language}>
						<option value="magyar">Magyar</option>
						<option value="angol">Angol</option>
						<option value="német">Német</option>
					</select>
				</div>
			</div>

			{#if error}
				<p class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-base font-semibold text-rose-700">{error}</p>
			{/if}

			<div class="flex flex-wrap justify-end gap-2">
				<button type="button" class="btn-secondary" onclick={onClose} disabled={loading}>Mégse</button>
				<button type="button" class="btn-primary" onclick={generate} disabled={loading}>
					{#if loading}<LoaderCircle class="animate-spin" size={18} />{:else}<Sparkles size={18} />{/if}
					{loading ? 'Generálás...' : 'Kérdések generálása'}
				</button>
			</div>
		</div>
	</div>
</div>
