<script lang="ts">
	import { onMount } from 'svelte';
	import { goto } from '$app/navigation';
	import { api, ApiError } from '$lib/api';
	import { auth } from '$lib/stores/auth.svelte';
	import type { Quiz, QuizSummary } from '$lib/types';
	import { QUESTION_TYPE_LABELS } from '$lib/types';
	import QuestionImage from '$components/QuestionImage.svelte';
	import {
		ArrowLeft,
		BookOpen,
		Copy,
		Eye,
		LoaderCircle,
		Pencil,
		Search,
		X
	} from 'lucide-svelte';

	let quizzes = $state<QuizSummary[]>([]);
	let loading = $state(true);
	let error = $state('');
	let search = $state('');
	let category = $state('');
	let cloningId = $state<number | null>(null);
	let preview = $state<Quiz | null>(null);
	let previewLoading = $state(false);

	onMount(async () => {
		auth.init();
		if (!auth.token) {
			goto('/login');
			return;
		}
		await load();
	});

	async function load() {
		loading = true;
		error = '';
		try {
			const data = await api<{ quizzes: QuizSummary[] }>('/quizzes/index.php?scope=public');
			quizzes = data.quizzes;
		} catch (e) {
			error = e instanceof ApiError ? e.message : 'Nem sikerült betölteni a könyvtárat.';
		} finally {
			loading = false;
		}
	}

	const categories = $derived(
		Array.from(
			new Set(quizzes.map((q) => q.category).filter((c): c is string => !!c && c.trim() !== ''))
		).sort((a, b) => a.localeCompare(b, 'hu'))
	);

	const filtered = $derived(
		quizzes.filter((q) => {
			const term = search.trim().toLowerCase();
			if (term) {
				const hay = `${q.title} ${q.description ?? ''} ${q.creator_name ?? ''} ${q.category ?? ''}`.toLowerCase();
				if (!hay.includes(term)) return false;
			}
			if (category && q.category !== category) return false;
			return true;
		})
	);

	function isMine(q: { creator_id?: number }): boolean {
		return auth.user !== null && q.creator_id === auth.user.id;
	}

	async function openPreview(q: QuizSummary) {
		previewLoading = true;
		error = '';
		try {
			const data = await api<{ quiz: Quiz }>(`/quizzes/show.php?id=${q.id}`);
			preview = data.quiz;
		} catch (e) {
			error = e instanceof ApiError ? e.message : 'Nem sikerült betölteni az előnézetet.';
		} finally {
			previewLoading = false;
		}
	}

	async function cloneQuiz(q: { id: number }) {
		if (cloningId !== null) return;
		cloningId = q.id;
		error = '';
		try {
			const data = await api<{ quiz: Quiz }>('/quizzes/clone.php', {
				method: 'POST',
				auth: true,
				body: { id: q.id }
			});
			goto(`/dashboard/quizzes/${data.quiz.id}`);
		} catch (e) {
			error = e instanceof ApiError ? e.message : 'Nem sikerült másolni a kvízt.';
			cloningId = null;
		}
	}
</script>

<svelte:head>
	<title>Kvízkönyvtár – kwiz.hu</title>
</svelte:head>


<div class="mx-auto max-w-6xl px-3 py-8 sm:px-4 sm:py-10 md:py-12">
	<div class="flex flex-wrap items-end justify-between gap-4">
		<div>
			<p class="eyebrow">Kvízkönyvtár</p>
			<h1 class="mt-1 break-words text-[2rem] font-extrabold tracking-[-0.02em] text-slate-900 sm:text-4xl">
				Nyilvános kvízek
			</h1>
			<p class="mt-2 text-sm text-slate-500">
				Böngéssz a nyilvános kvízek között, nézd meg őket, vagy másolj egyet a sajátjaid közé.
			</p>
		</div>
		<a href="/dashboard" class="btn-ghost !px-2">
			<ArrowLeft size={16} /> Vissza
		</a>
	</div>

	<div class="card mt-6 grid grid-cols-1 gap-3 p-4 sm:grid-cols-3 sm:p-5">
		<div class="relative sm:col-span-2">
			<span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400">
				<Search size={16} />
			</span>
			<input
				class="input !pl-9"
				placeholder="Keresés címre, leírásra, készítőre..."
				bind:value={search}
				aria-label="Keresés a könyvtárban"
			/>
		</div>
		<select class="input" bind:value={category} aria-label="Kategória szűrő">
			<option value="">Minden kategória</option>
			{#each categories as cat}
				<option value={cat}>{cat}</option>
			{/each}
		</select>
	</div>

	{#if error}
		<p class="mt-4 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-base font-semibold text-rose-700">{error}</p>
	{/if}

	{#if loading}
		<div class="flex justify-center py-16 text-violet-600">
			<LoaderCircle class="animate-spin" size={32} />
		</div>
	{:else if filtered.length === 0}
		<div class="card mt-8 flex flex-col items-center justify-center gap-3 px-6 py-12 text-center">
			<BookOpen class="text-violet-400" size={36} />
			<p class="text-slate-500">
				{quizzes.length === 0
					? 'Még nincs nyilvános kvíz a könyvtárban.'
					: 'A keresésre nincs találat.'}
			</p>
		</div>
	{:else}
		<div class="mt-8 grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
			{#each filtered as quiz (quiz.id)}
				<div class="card flex min-w-0 flex-col p-4 transition duration-200 hover:-translate-y-0.5 hover:shadow-[0_6px_0_-1px_var(--accent)] sm:p-5">
					<div class="flex items-start gap-3">
						<span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-violet-100 text-violet-700">
							<BookOpen size={18} />
						</span>
						<div class="min-w-0 flex-1">
							<h2 class="line-clamp-2 font-bold tracking-tight text-slate-900">{quiz.title}</h2>
							<p class="mt-1 line-clamp-2 min-h-10 text-sm text-slate-500">
								{quiz.description || 'Nincs leírás.'}
							</p>
						</div>
					</div>
					<div class="mt-3 flex flex-wrap gap-2 text-xs">
						<span class="rounded-full bg-violet-50 px-2.5 py-1 font-semibold text-violet-700">
							{quiz.question_count} kérdés
						</span>
						{#if quiz.category}
							<span class="rounded-full bg-slate-100 px-2.5 py-1 text-slate-600">{quiz.category}</span>
						{/if}
						{#if quiz.creator_name}
							<span class="rounded-full bg-slate-100 px-2.5 py-1 text-slate-500">{quiz.creator_name}</span>
						{/if}
					</div>

					<div class="mt-4 flex flex-wrap items-center gap-2 border-t border-slate-100/80 pt-4">
						<button
							type="button"
							class="btn-secondary !px-3.5 !py-2 !text-xs"
							disabled={previewLoading}
							onclick={() => openPreview(quiz)}
						>
							<Eye size={14} /> Előnézet
						</button>
						{#if isMine(quiz)}
							<a href={`/dashboard/quizzes/${quiz.id}`} class="btn-primary !px-3.5 !py-2 !text-xs">
								<Pencil size={14} /> Szerkesztés
							</a>
						{:else}
							<button
								type="button"
								class="btn-primary !px-3.5 !py-2 !text-xs"
								disabled={cloningId !== null}
								onclick={() => cloneQuiz(quiz)}
							>
								{#if cloningId === quiz.id}
									<LoaderCircle class="animate-spin" size={14} /> Másolás...
								{:else}
									<Copy size={14} /> Másolás
								{/if}
							</button>
						{/if}
					</div>
				</div>
			{/each}
		</div>
	{/if}
</div>

{#if preview}
	<div class="modal-overlay fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-3 backdrop-blur-sm sm:p-4">
		<div
			class="modal-panel card max-h-[92vh] w-full max-w-2xl overflow-y-auto p-4 shadow-2xl sm:p-6"
			role="dialog"
			aria-modal="true"
			aria-label="Kvíz előnézete"
		>
			<div class="flex items-start justify-between gap-4">
				<div class="min-w-0">
					<h2 class="break-words text-xl font-bold text-slate-900">{preview.title}</h2>
					{#if preview.creator_name}
						<p class="mt-1 text-sm text-slate-500">Készítő: {preview.creator_name}</p>
					{/if}
				</div>
				<button
					type="button"
					class="btn-ghost !px-2"
					onclick={() => (preview = null)}
					aria-label="Bezárás"
				>
					<X size={18} />
				</button>
			</div>

			{#if preview.description}
				<p class="mt-3 text-sm text-slate-600">{preview.description}</p>
			{/if}

			<div class="mt-5 space-y-3">
				{#each preview.questions as q, i (q.id ?? i)}
					<div class="rounded-2xl border border-slate-100 bg-slate-50/60 p-3 sm:p-4">
						<div class="flex items-center gap-2 text-xs font-semibold text-violet-700">
							<span class="flex h-6 w-6 items-center justify-center rounded-lg bg-violet-600 text-white">
								{i + 1}
							</span>
							{QUESTION_TYPE_LABELS[q.type]}
						</div>
						<p class="mt-2 break-words font-semibold text-slate-900">{q.question_text}</p>
						{#if q.media_url}
							<QuestionImage src={q.media_url} alt="Kérdés képe" style={q.metadata?.media_style} size="sm" loading="lazy" class="mt-2" />
						{/if}
						{#if q.options.length > 0 && (q.type === 'multiple_choice' || q.type === 'multiple_select' || q.type === 'true_false' || q.type === 'poll')}
							<ul class="mt-2 space-y-1 text-sm text-slate-600">
								{#each q.options as option, oi}
									<li>{oi + 1}. {option}</li>
								{/each}
							</ul>
						{/if}
					</div>
				{/each}
			</div>

			<div class="mt-5 flex flex-wrap justify-end gap-2">
				<button type="button" class="btn-secondary" onclick={() => (preview = null)}>Bezárás</button>
				{#if !isMine(preview)}
					<button type="button" class="btn-primary" disabled={cloningId !== null} onclick={() => preview && cloneQuiz(preview)}>
						{#if cloningId === preview.id}
							<LoaderCircle class="animate-spin" size={16} /> Másolás...
						{:else}
							<Copy size={16} /> Másolás a sajátjaimba
						{/if}
					</button>
				{/if}
			</div>
		</div>
	</div>
{/if}
