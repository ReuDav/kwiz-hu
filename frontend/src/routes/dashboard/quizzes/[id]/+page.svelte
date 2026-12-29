<script lang="ts">
	import { onMount } from 'svelte';
	import { goto } from '$app/navigation';
	import { page } from '$app/state';
	import { api, ApiError } from '$lib/api';
	import { auth } from '$lib/stores/auth.svelte';
	import type { NewQuestion, Question, QuestionType, Quiz } from '$lib/types';
	import { QUESTION_TYPE_LABELS } from '$lib/types';
	import { blankQuestion, defaultMetadata } from '$lib/questions';
	import QuestionEditor from '$components/QuestionEditor.svelte';
	import AiModal from '$components/AiModal.svelte';
	import ImportModal from '$components/ImportModal.svelte';
	import { ArrowLeft, Plus, Save, Sparkles, Upload, LoaderCircle, CheckCircle2 } from 'lucide-svelte';

	let quiz = $state<Quiz>({
		id: 0,
		title: '',
		description: '',
		category: '',
		is_public: false,
		questions: []
	});
	let loading = $state(true);
	let error = $state('');
	let saving = $state(false);
	let saveError = $state('');
	let savedMessage = $state('');
	let showAi = $state(false);
	let showImport = $state(false);
	let addMenuOpen = $state(false);
	let addMenuUp = $state(false);
	let addMenuWrap = $state<HTMLDivElement | null>(null);
	let bulkTime = $state(30);

	function closeAddMenuOnOutside(event: MouseEvent) {
		if (addMenuOpen && addMenuWrap && !addMenuWrap.contains(event.target as Node)) {
			addMenuOpen = false;
		}
	}

	function toggleAddMenu(event: MouseEvent) {
		if (addMenuOpen) {
			addMenuOpen = false;
			return;
		}
		const rect = (event.currentTarget as HTMLElement).getBoundingClientRect();
		const spaceBelow = window.innerHeight - rect.bottom;
		const spaceAbove = rect.top;
		addMenuUp = spaceBelow < 460 && spaceAbove > spaceBelow;
		addMenuOpen = true;
	}

	const routeId = $derived(page.params.id);
	const isNew = $derived(routeId === 'new');

	function normalizeLoaded(q: Question): Question {
		return {
			id: q.id,
			type: q.type,
			question_text: q.question_text,
			media_url: q.media_url ?? '',
			options: q.options ?? [],
			correct_answers: q.correct_answers ?? [],
			metadata: { ...defaultMetadata(q.type), ...(q.metadata ?? {}) },
			time_limit: q.time_limit,
			points: q.points,
			explanation: q.explanation ?? ''
		};
	}

	onMount(async () => {
		auth.init();
		if (!auth.token) {
			goto('/login');
			return;
		}
		if (!isNew) {
			try {
				const data = await api<{ quiz: Quiz }>(`/quizzes/show.php?id=${routeId}`, { auth: true });
				quiz = {
					...data.quiz,
					description: data.quiz.description ?? '',
					category: data.quiz.category ?? '',
					questions: data.quiz.questions.map(normalizeLoaded)
				};
			} catch (e) {
				error = e instanceof ApiError ? e.message : 'Nem sikerült betölteni a kvízt.';
			}
		} else {
			quiz.questions = [blankQuestion('multiple_choice')];
		}
		loading = false;
	});

	function applyBulkTime() {
		saveError = '';
		savedMessage = '';
		const value = Math.round(Number(bulkTime));
		if (!Number.isFinite(value) || value < 5 || value > 900) {
			saveError = 'Az időlimit 5 és 900 másodperc között legyen.';
			return;
		}
		bulkTime = value;
		for (const q of quiz.questions) {
			if (q.type === 'slide' || q.type === 'discussion_board') continue;
			q.time_limit = value;
		}
		savedMessage = 'Időlimitek frissítve – a mentéshez nyomd meg a Mentés gombot.';
	}

	const bulkTimerCount = $derived(
		quiz.questions.filter((q) => q.type !== 'slide' && q.type !== 'discussion_board').length
	);

	function addQuestion(type: QuestionType) {
		quiz.questions.push(blankQuestion(type));
		addMenuOpen = false;
		savedMessage = '';
	}

	function removeQuestion(index: number) {
		quiz.questions.splice(index, 1);
		savedMessage = '';
	}

	function moveQuestion(index: number, dir: -1 | 1) {
		const target = index + dir;
		if (target < 0 || target >= quiz.questions.length) return;
		const [item] = quiz.questions.splice(index, 1);
		quiz.questions.splice(target, 0, item);
		savedMessage = '';
	}

	function addQuestions(questions: NewQuestion[]) {
		for (const q of questions) {
			quiz.questions.push({
				type: q.type,
				question_text: q.question_text,
				media_url: q.media_url ?? '',
				options: q.options,
				correct_answers: q.correct_answers,
				metadata: { ...defaultMetadata(q.type), ...(q.metadata ?? {}) },
				time_limit: q.time_limit,
				points: q.points,
				explanation: q.explanation ?? ''
			});
		}
		savedMessage = '';
	}

	function onGenerated(questions: NewQuestion[]) {
		addQuestions(questions);
		showAi = false;
	}

	function onImported(questions: NewQuestion[]) {
		addQuestions(questions);
		showImport = false;
	}

	async function save() {
		saveError = '';
		savedMessage = '';
		if (quiz.title.trim().length < 3) {
			saveError = 'A cím legalább 3 karakter legyen.';
			return;
		}
		saving = true;
		const payload = {
			title: quiz.title.trim(),
			description: quiz.description ?? '',
			category: quiz.category ?? '',
			is_public: quiz.is_public,
			questions: quiz.questions.map((q) => ({
				id: q.id,
				type: q.type,
				question_text: q.question_text,
				media_url: q.media_url || null,
				options: q.options,
				correct_answers: q.correct_answers,
				metadata: q.metadata ?? {},
				time_limit: q.time_limit,
				points: q.points,
				explanation: q.explanation || null
			}))
		};
		try {
			const wasNew = quiz.id === 0;
			const data = quiz.id === 0
				? await api<{ quiz: Quiz }>('/quizzes/index.php', { method: 'POST', auth: true, body: payload })
				: await api<{ quiz: Quiz }>(`/quizzes/update.php?id=${quiz.id}`, { method: 'PUT', auth: true, body: payload });
			quiz = {
				...data.quiz,
				description: data.quiz.description ?? '',
				category: data.quiz.category ?? '',
				questions: data.quiz.questions.map(normalizeLoaded)
			};
			savedMessage = 'Kvíz mentve.';
			if (wasNew) {
				goto(`/dashboard/quizzes/${quiz.id}`, { replaceState: true, noScroll: true });
			}
		} catch (e) {
			saveError = e instanceof ApiError ? e.message : 'Nem sikerült menteni a kvízt.';
		} finally {
			saving = false;
		}
	}

	const typeMenu = Object.entries(QUESTION_TYPE_LABELS) as [QuestionType, string][];
</script>

<svelte:head>
	<title>Kvíz szerkesztése – kwiz.hu</title>
</svelte:head>


<svelte:window onclick={closeAddMenuOnOutside} onkeydown={(e) => e.key === 'Escape' && (addMenuOpen = false)} />

<div class="mx-auto max-w-4xl px-3 py-6 sm:px-4 sm:py-8">
	<div class="flex flex-wrap items-center justify-between gap-3">
		<a href="/dashboard" class="btn-ghost !px-2">
			<ArrowLeft size={16} /> Vissza
		</a>
		<div class="flex flex-wrap items-center gap-2">
			<button type="button" class="btn-secondary" onclick={() => (showImport = true)} disabled={loading}>
				<Upload size={16} /> Importálás
			</button>
			<button type="button" class="btn-secondary" onclick={() => (showAi = true)} disabled={loading}>
				<Sparkles size={16} /> AI generátor
			</button>
			<button type="button" class="btn-primary" onclick={save} disabled={saving || loading}>
				{#if saving}<LoaderCircle class="animate-spin" size={16} />{:else}<Save size={16} />{/if}
				Mentés
			</button>
		</div>
	</div>

	{#if loading}
		<div class="flex justify-center py-20 text-violet-600"><LoaderCircle class="animate-spin" size={32} /></div>
	{:else if error}
		<p class="mt-6 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-base font-semibold text-rose-700">{error}</p>
	{:else}
		<h1 class="mt-6 break-words text-[2rem] font-extrabold tracking-[-0.02em] text-slate-900 sm:text-4xl">
			{isNew ? 'Új kvíz készítése' : 'Kvíz szerkesztése'}
		</h1>

		<div class="card mt-6 space-y-4 p-4 sm:p-6">
			<div>
				<label class="label" for="title">Kvíz címe</label>
				<input id="title" class="input" placeholder="Pl. Európa országai" bind:value={quiz.title} />
			</div>
			<div>
				<label class="label" for="description">Leírás</label>
				<textarea id="description" class="input min-h-20" rows="2" placeholder="Rövid leírás a kvízről..." bind:value={quiz.description}></textarea>
			</div>
			<div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
				<div>
					<label class="label" for="category">Kategória</label>
					<input id="category" class="input" placeholder="Pl. Földrajz" bind:value={quiz.category} />
				</div>
				<div>
					<span class="label">Láthatóság</span>
					<div class="grid grid-cols-2 gap-2">
						<button
							type="button"
							class="min-h-11 rounded-xl border-2 px-3 py-2 text-sm font-semibold transition {!quiz.is_public ? 'border-violet-500 bg-violet-50 text-violet-700' : 'border-slate-200 text-slate-600'}"
							onclick={() => (quiz.is_public = false)}
						>Privát</button>
						<button
							type="button"
							class="min-h-11 rounded-xl border-2 px-3 py-2 text-sm font-semibold transition {quiz.is_public ? 'border-violet-500 bg-violet-50 text-violet-700' : 'border-slate-200 text-slate-600'}"
							onclick={() => (quiz.is_public = true)}
						>Nyilvános</button>
					</div>
				</div>
			</div>
		</div>

		<div class="mt-8 flex flex-wrap items-center justify-between gap-2">
			<h2 class="text-2xl font-extrabold tracking-[-0.015em] text-slate-900">Kérdések ({quiz.questions.length})</h2>
		</div>

		{#if bulkTimerCount > 0}
			<div class="card mt-4 flex flex-wrap items-end gap-3 p-4">
				<div class="min-w-0 flex-1">
					<label class="label" for="bulk-time">Kérdések ideje bulk módban</label>
					<div class="flex flex-wrap items-center gap-2">
						<input id="bulk-time" class="input !w-24" type="number" min="5" max="900" step="5" bind:value={bulkTime} />
						<span class="text-sm text-slate-500">másodperc</span>
					</div>
					<p class="mt-1 text-xs text-slate-500">Minden időzítős kérdés ({bulkTimerCount}) idejét átírja. A diák és a beszélgetőtábla ideje nem változik.</p>
				</div>
				<button type="button" class="btn-secondary !px-3.5 !py-2 !text-sm" onclick={applyBulkTime}>
					Beállítás minden kérdésre
				</button>
			</div>
		{/if}

		<div class="mt-4 space-y-4">
			{#each quiz.questions as _, index}
				<QuestionEditor
					bind:question={quiz.questions[index]}
					{index}
					total={quiz.questions.length}
					onRemove={() => removeQuestion(index)}
					onMove={(dir: -1 | 1) => moveQuestion(index, dir)}
				/>
			{/each}
		</div>

		<div class="relative mt-4" bind:this={addMenuWrap}>
			<button type="button" class="btn-secondary w-full !border-dashed !py-4" onclick={toggleAddMenu}>
				<Plus size={18} /> Új kérdés hozzáadása
			</button>
			{#if addMenuOpen}
				<div
					class="menu-pop card absolute left-0 right-0 z-20 grid max-h-[60vh] gap-1 overflow-y-auto p-2 sm:grid-cols-2 {addMenuUp ? 'bottom-full mb-2' : 'top-full mt-2'}"
					style="transform-origin: {addMenuUp ? 'bottom center' : 'top center'}"
				>
					{#each typeMenu as [type, label]}
						<button
							type="button"
							class="rounded-lg px-3 py-2 text-left text-sm font-medium text-slate-700 transition hover:bg-violet-50 hover:text-violet-700"
							onclick={() => addQuestion(type)}
						>
							{label}
						</button>
					{/each}
				</div>
			{/if}
		</div>

		{#if saveError}
			<p class="mt-4 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-base font-semibold text-rose-700">{saveError}</p>
		{/if}
		{#if savedMessage}
			<p class="mt-4 flex items-center gap-2 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-700">
				<CheckCircle2 size={16} /> {savedMessage}
			</p>
		{/if}

		<div class="mt-6 flex justify-end">
			<button type="button" class="btn-primary" onclick={save} disabled={saving}>
				{#if saving}<LoaderCircle class="animate-spin" size={16} />{:else}<Save size={16} />{/if}
				Kvíz mentése
			</button>
		</div>
	{/if}
</div>

{#if showAi}
	<AiModal onClose={() => (showAi = false)} onGenerated={onGenerated} />
{/if}

{#if showImport}
	<ImportModal onClose={() => (showImport = false)} onImported={onImported} />
{/if}
