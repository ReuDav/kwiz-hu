<script lang="ts">
	import { tick } from 'svelte';
	import type { MultiPartQuestion, Question, QuestionType } from '$lib/types';
	import { QUESTION_TYPE_LABELS } from '$lib/types';
	import { defaultMetadata, isManualType } from '$lib/questions';
	import { Trash2, ArrowUp, ArrowDown, Plus, X, Check, Code2 } from 'lucide-svelte';
	import ListInput from '$components/ListInput.svelte';
	import MediaUpload from '$components/MediaUpload.svelte';
	import { MEDIA_STYLES, normalizeMediaStyle } from '$lib/media';

	let {
		question = $bindable(),
		index,
		total,
		onRemove,
		onMove
	}: {
		question: Question;
		index: number;
		total: number;
		onRemove: () => void;
		onMove: (dir: -1 | 1) => void;
	} = $props();

	const types = Object.entries(QUESTION_TYPE_LABELS) as [QuestionType, string][];
	const timeOptions = [10, 20, 30, 60, 120];

	const correctIndexes = $derived(
		question.correct_answers.filter((v): v is number => typeof v === 'number')
	);

	const isManual = $derived(isManualType(question.type));
	const hasTimer = $derived(question.type !== 'slide' && question.type !== 'discussion_board');

	/* ---- kódrészlet ---- */
	let questionTextarea: HTMLTextAreaElement | null = $state(null);
	const CODE_PLACEHOLDER = 'ide jön a kód';

	function insertQuestionCode() {
		const current = question.question_text ?? '';
		const start = questionTextarea?.selectionStart ?? current.length;
		const end = questionTextarea?.selectionEnd ?? current.length;
		const selected = current.slice(start, end);
		const before = current.slice(0, start);
		const after = current.slice(end);
		const prefix = before !== '' && !before.endsWith('\n') ? '\n' : '';
		const body = selected || CODE_PLACEHOLDER;
		const block = '```\n' + body + '\n```\n';
		question.question_text = before + prefix + block + after;
		const blockStart = (before + prefix).length;
		const selStart = selected ? blockStart + block.length : blockStart + 4;
		const selEnd = selected ? selStart : selStart + CODE_PLACEHOLDER.length;
		tick().then(() => {
			if (!questionTextarea) return;
			questionTextarea.focus();
			questionTextarea.setSelectionRange(selStart, selEnd);
		});
	}

	function toggleOptionCode(i: number) {
		const raw = (question.options[i] ?? '').replace(/\r\n?/g, '\n');
		const trimmed = raw.trim();
		const open = /^`{3,}[ \t]*[^`\n]*\n?/.exec(trimmed);
		const closed = /`{3}\s*$/.test(trimmed);
		if (open && closed && trimmed.length >= open[0].length + 3) {
			const inner = trimmed.slice(open[0].length).replace(/\n?`{3,}\s*$/, '');
			question.options[i] = inner;
		} else {
			question.options[i] = '```\n' + raw + '\n```';
		}
	}

	type PartType = MultiPartQuestion['type'];
	const partTypes: [PartType, string][] = [
		['multiple_choice', 'Egyszeres választás'],
		['multiple_select', 'Többszörös választás'],
		['true_false', 'Igaz / Hamis'],
		['fill_in_the_blank', 'Lyukas szöveg'],
		['math_response', 'Matematikai válasz']
	];

	function changeType(event: Event) {
		const t = (event.currentTarget as HTMLSelectElement).value as QuestionType;
		question.type = t;
		question.metadata = defaultMetadata(t);
		const scoredPoints = question.points === 0 ? 1000 : question.points;
		switch (t) {
			case 'true_false':
				question.options = ['Igaz', 'Hamis'];
				question.correct_answers = [0];
				question.points = 1000;
				break;
			case 'multiple_choice':
			case 'multiple_select':
				if (question.options.length < 2) question.options = ['', '', '', ''];
				question.correct_answers = [Math.max(0, Math.min(correctIndexes[0] ?? 0, question.options.length - 1))];
				question.points = scoredPoints;
				break;
			case 'poll':
				if (question.options.length < 2) question.options = ['', '', '', ''];
				question.correct_answers = [];
				question.points = 0;
				break;
			case 'fill_in_the_blank':
			case 'math_response':
				question.options = [];
				question.correct_answers = [''];
				question.points = 1000;
				break;
			case 'reorder':
				question.options = ['', '', ''];
				question.correct_answers = [];
				question.points = 1000;
				break;
			case 'slide':
			case 'discussion_board':
				question.options = [];
				question.correct_answers = [];
				question.points = 0;
				break;
			case 'hot_text':
				question.options = ['', '', '', ''];
				question.correct_answers = [];
				question.points = scoredPoints;
				break;
			default:
				question.options = [];
				question.correct_answers = [];
				question.points = scoredPoints;
		}
	}

	function addOption() {
		if (question.options.length < (question.type === 'hot_text' ? 20 : 6)) question.options.push('');
	}

	function removeOption(i: number) {
		if (question.options.length <= 2) return;
		question.options.splice(i, 1);
		question.correct_answers = correctIndexes
			.filter((c) => c !== i)
			.map((c) => (c > i ? c - 1 : c));
	}

	function setSingle(i: number) {
		question.correct_answers = [i];
	}

	function toggleMultiple(i: number) {
		const set = new Set(correctIndexes);
		if (set.has(i)) set.delete(i);
		else set.add(i);
		question.correct_answers = [...set].sort((a, b) => a - b);
	}

	function setTrueFalse(i: number) {
		question.correct_answers = [i];
	}

	function addBlankAnswer() {
		if (question.correct_answers.length < 10) question.correct_answers.push('');
	}

	function removeBlankAnswer(i: number) {
		if (question.correct_answers.length <= 1) return;
		question.correct_answers.splice(i, 1);
	}

	function blankValue(i: number): string {
		const v = question.correct_answers[i];
		return typeof v === 'string' ? v : '';
	}

	function optionWrong(i: number): boolean {
		return !correctIndexes.includes(i);
	}

	/* ---- reorder ---- */
	function addReorderItem() {
		if (question.options.length < 8) question.options.push('');
	}

	function removeReorderItem(i: number) {
		if (question.options.length <= 2) return;
		question.options.splice(i, 1);
	}

	function moveReorderItem(i: number, dir: -1 | 1) {
		const j = i + dir;
		if (j < 0 || j >= question.options.length) return;
		const arr = [...question.options];
		[arr[i], arr[j]] = [arr[j], arr[i]];
		question.options = arr;
	}

	/* ---- match ---- */
	function pairs() {
		if (!Array.isArray(question.metadata.pairs)) question.metadata.pairs = [];
		return question.metadata.pairs;
	}

	function addPair() {
		const p = pairs();
		if (p.length < 8) p.push({ left: '', right: '' });
	}

	function removePair(i: number) {
		const p = pairs();
		if (p.length <= 2) return;
		p.splice(i, 1);
	}

	/* ---- drag and drop ---- */
	function template(): string {
		return typeof question.metadata.template === 'string' ? question.metadata.template : '';
	}

	function syncBlanks() {
		const tpl = template();
		const count = Math.max(1, Math.min(10, (tpl.match(/___/g) ?? []).length));
		const blanks = Array.isArray(question.metadata.blanks) ? question.metadata.blanks : [];
		const next: string[][] = [];
		for (let i = 0; i < count; i++) {
			const prev = blanks[i];
			next.push(Array.isArray(prev) ? prev : typeof prev === 'string' && prev ? [prev] : ['']);
		}
		question.metadata.blanks = next;
	}

	function blanks(): string[][] {
		if (!Array.isArray(question.metadata.blanks)) question.metadata.blanks = [['']];
		return question.metadata.blanks;
	}

	function setBlankAnswer(i: number, raw: string) {
		const b = blanks();
		b[i] = raw
			.split(',')
			.map((s) => s.trim())
			.filter((s) => s !== '');
		if (b[i].length === 0) b[i] = [''];
	}

	function setChoices(raw: string) {
		question.metadata.choices = raw
			.split(',')
			.map((s) => s.trim())
			.filter((s) => s !== '');
		question.options = [...(question.metadata.choices as string[])];
	}

	function zone() {
		if (!question.metadata.target_zone) question.metadata.target_zone = { x: 50, y: 50, radius: 10 };
		return question.metadata.target_zone;
	}

	/* ---- graphing ---- */
	function graphType(): 'point' | 'linear' | 'quadratic' | 'exponential' {
		const t = question.metadata.graph_type;
		return t === 'linear' || t === 'quadratic' || t === 'exponential' ? t : 'point';
	}
	function graphPoints(): { x: number; y: number }[] {
		if (!Array.isArray(question.metadata.correct_points)) question.metadata.correct_points = [{ x: 1, y: 1 }];
		return question.metadata.correct_points;
	}
	function graphNeed(t: string): number {
		return t === 'linear' ? 2 : t === 'quadratic' ? 3 : t === 'exponential' ? 2 : 1;
	}
	function setGraphType(t: 'point' | 'linear' | 'quadratic' | 'exponential') {
		question.metadata.graph_type = t;
		const pts = graphPoints();
		const need = graphNeed(t);
		while (pts.length < need) pts.push({ x: pts.length, y: 1 });
		if (pts.length > need) pts.length = need;
	}
	function addGraphPoint() {
		const pts = graphPoints();
		if (pts.length < 5) pts.push({ x: 0, y: 0 });
	}
	function removeGraphPoint(i: number) {
		const pts = graphPoints();
		if (pts.length > 1) pts.splice(i, 1);
	}

	/* ---- categorize ---- */
	function catGroups(): string[] {
		if (!Array.isArray(question.metadata.groups) || question.metadata.groups.length < 2) question.metadata.groups = ['Első csoport', 'Második csoport'];
		return question.metadata.groups;
	}
	function catItems(): { text: string; group: number }[] {
		if (!Array.isArray(question.metadata.items)) question.metadata.items = [{ text: '', group: 0 }, { text: '', group: 1 }];
		return question.metadata.items as { text: string; group: number }[];
	}
	function addCatGroup() {
		const g = catGroups();
		if (g.length < 4) g.push('Csoport ' + (g.length + 1));
	}
	function removeCatGroup(i: number) {
		const g = catGroups();
		if (g.length <= 2) return;
		g.splice(i, 1);
		catItems().forEach((it) => {
			if (it.group === i) it.group = 0;
			else if (it.group > i) it.group--;
		});
	}
	function addCatItem() {
		const items = catItems();
		if (items.length < 20) items.push({ text: '', group: 0 });
	}
	function removeCatItem(i: number) {
		const items = catItems();
		if (items.length > 2) items.splice(i, 1);
	}

	/* ---- drop_down ---- */
	function ddTemplate(): string {
		return typeof question.metadata.template === 'string' ? question.metadata.template : '';
	}
	function ddBlanks(): { options?: string[]; accepted?: string[] }[] {
		if (!Array.isArray(question.metadata.dropdown_blanks)) question.metadata.dropdown_blanks = [];
		return question.metadata.dropdown_blanks;
	}
	function syncDdBlanks() {
		const count = Math.max(0, Math.min(10, (ddTemplate().match(/___/g) ?? []).length));
		const b = ddBlanks();
		while (b.length < count) b.push({ options: ['', ''], accepted: [] });
		if (b.length > count) b.length = count;
	}

	/* ---- labeling ---- */
	function labLabels(): { text: string; x: number; y: number }[] {
		if (!Array.isArray(question.metadata.labels)) question.metadata.labels = [];
		return question.metadata.labels;
	}
	function addLabLabel() {
		const l = labLabels();
		if (l.length < 10) l.push({ text: '', x: 50, y: 50 });
	}
	function removeLabLabel(i: number) {
		const l = labLabels();
		if (l.length > 2) l.splice(i, 1);
	}

	/* ---- multi_part ---- */
	function mpParts(): MultiPartQuestion[] {
		if (!Array.isArray(question.metadata.parts)) question.metadata.parts = [];
		return question.metadata.parts;
	}
	function addMpPart() {
		const p = mpParts();
		if (p.length < 5) p.push({ type: 'multiple_choice', question_text: '', options: ['', '', '', ''], correct_answers: [0], metadata: {} });
	}
	function removeMpPart(i: number) {
		const p = mpParts();
		if (p.length > 2) p.splice(i, 1);
	}
	function setMpPartType(i: number, t: PartType) {
		const part = mpParts()[i];
		part.type = t;
		part.metadata = {};
		if (t === 'true_false') {
			part.options = ['Igaz', 'Hamis'];
			part.correct_answers = [0];
		} else if (t === 'multiple_choice' || t === 'multiple_select') {
			part.options = part.options.length >= 2 ? part.options : ['', '', '', ''];
			part.correct_answers = t === 'multiple_choice' ? [0] : [];
		} else {
			part.options = [];
			part.correct_answers = [''];
		}
	}
	function setMpOptions(i: number, items: string[]) {
		mpParts()[i].options = items;
	}
	function mpCorrectIndexes(part: MultiPartQuestion): number[] {
		return (part.correct_answers ?? []).filter((v): v is number => typeof v === 'number');
	}
	function toggleMpCorrect(partIndex: number, optionIndex: number) {
		const part = mpParts()[partIndex];
		const set = new Set(mpCorrectIndexes(part));
		if (set.has(optionIndex)) set.delete(optionIndex);
		else set.add(optionIndex);
		part.correct_answers = [...set].sort((a, b) => a - b);
	}
</script>

<div class="card p-4 sm:p-5">
	<div class="mb-4 flex flex-wrap items-center justify-between gap-2">
		<div class="flex min-w-0 flex-1 items-center gap-2 sm:flex-none">
			<span class="flex h-8 w-8 items-center justify-center rounded-lg bg-violet-600 text-sm font-bold text-white">
				{index + 1}
			</span>
			<select class="input min-w-0 flex-1 !py-1.5 sm:flex-none sm:!w-auto" value={question.type} onchange={changeType} aria-label="Kérdés típusa">
				{#each types as [value, label]}
					<option {value}>{label}</option>
				{/each}
			</select>
		</div>

		<div class="flex items-center gap-1">
			<button type="button" class="btn-ghost !px-2" disabled={index === 0} onclick={() => onMove(-1)} aria-label="Feljebb">
				<ArrowUp size={16} />
			</button>
			<button type="button" class="btn-ghost !px-2" disabled={index === total - 1} onclick={() => onMove(1)} aria-label="Lejjebb">
				<ArrowDown size={16} />
			</button>
			<button type="button" class="btn-ghost !px-2 text-rose-600 hover:!bg-rose-50" onclick={onRemove} aria-label="Kérdés törlése">
				<Trash2 size={16} />
			</button>
		</div>
	</div>

	<span class="label">{question.type === 'slide' ? 'Dia címe' : 'Kérdés szövege'}</span>
	<textarea
		bind:this={questionTextarea}
		class="input min-h-20"
		rows="2"
		placeholder={question.type === 'slide' ? 'Írd ide a dia címét...' : 'Írd ide a kérdést...'}
		bind:value={question.question_text}
	></textarea>
	<div class="mt-1 flex flex-wrap items-center justify-between gap-2">
		<p class="text-xs text-slate-500">
			Kódrészlet a kérdésbe vagy a válaszokba: tedd <code class="rich-inline">```</code> és <code class="rich-inline">```</code> közé, vagy jelöld ki a szöveget és nyomd meg a gombot. A HTML nem fut le, szövegként jelenik meg.
		</p>
		<button type="button" class="btn-secondary !min-h-9 !shrink-0 !px-2.5 !py-1 !text-xs" onclick={insertQuestionCode}>
			<Code2 size={14} /> Kód beszúrása
		</button>
	</div>

	{#if question.type === 'slide'}
		<div class="mt-3">
			<span class="label">Dia szövege</span>
			<textarea class="input min-h-20" rows="3" placeholder="Magyarázó szöveg a diához..." bind:value={question.explanation}></textarea>
		</div>
	{/if}

	{#if question.type === 'hotspot'}
		<div class="mt-3">
			<span class="label">Hotspot kép</span>
			<MediaUpload
				value={String(question.metadata.image_url ?? '')}
				onchange={(url) => (question.metadata.image_url = url)}
				kind="image"
				label="Hotspot kép feltöltése"
			/>
		</div>
	{:else if question.type !== 'labeling'}
		<div class="mt-3">
			<span class="label">{question.type === 'slide' ? 'Kép vagy videó feltöltése (opcionális)' : 'Kép feltöltése (opcionális)'}</span>
			<MediaUpload
				value={question.media_url ?? ''}
				onchange={(url) => (question.media_url = url)}
				kind={question.type === 'slide' ? 'any' : 'image'}
				label={question.type === 'slide' ? 'Kép vagy videó feltöltése' : 'Kép feltöltése'}
				fit={normalizeMediaStyle(question.metadata.media_style)}
			/>
			{#if question.media_url && !/\.(webm|mp4|mov|ogv)(\?.*)?$/i.test(question.media_url) && !question.media_url.includes('/video/')}
				<div class="mt-3">
					<label class="label" for={`media-style-${index}`}>Kép megjelenítése</label>
					<select
						id={`media-style-${index}`}
						class="input"
						value={normalizeMediaStyle(question.metadata.media_style)}
						onchange={(e) => (question.metadata.media_style = e.currentTarget.value)}
					>
						{#each MEDIA_STYLES as opt (opt.value)}
							<option value={opt.value}>{opt.label}</option>
						{/each}
					</select>
					<p class="mt-1 text-xs text-slate-500">
						{MEDIA_STYLES.find((o) => o.value === normalizeMediaStyle(question.metadata.media_style))?.hint ?? ''}
					</p>
				</div>
			{/if}
		</div>
	{/if}

	<!-- Válaszlehetőségek -->
	{#if question.type === 'multiple_choice' || question.type === 'multiple_select' || question.type === 'poll' || question.type === 'hot_text'}
		<div class="mt-4">
			<span class="label">
				{question.type === 'hot_text' ? 'Szövegrészek (a játékos ezeket jelölheti ki)' : 'Válaszopciók'}
				{#if question.type !== 'poll'}
					<span class="font-normal text-slate-400">— jelöld a helyes választ</span>
				{/if}
			</span>
			<div class="space-y-2">
				{#each question.options as _, i}
					<div class="flex items-center gap-2">
						{#if question.type === 'multiple_choice'}
							<label class="flex h-11 w-11 shrink-0 cursor-pointer items-center justify-center rounded-xl hover:bg-slate-100">
								<input
									type="radio"
									class="h-6 w-6 accent-emerald-600"
									name={`correct-${index}`}
									checked={correctIndexes.includes(i)}
									onchange={() => setSingle(i)}
									aria-label={`${i + 1}. opció helyes`}
								/>
							</label>
						{:else if question.type === 'multiple_select' || question.type === 'hot_text'}
							<label class="flex h-11 w-11 shrink-0 cursor-pointer items-center justify-center rounded-xl hover:bg-slate-100">
								<input
									type="checkbox"
									class="h-6 w-6 accent-emerald-600"
									checked={correctIndexes.includes(i)}
									onchange={() => toggleMultiple(i)}
									aria-label={`${i + 1}. opció helyes`}
								/>
							</label>
						{:else}
							<span class="flex h-8 w-8 items-center justify-center rounded-lg bg-slate-100 text-sm font-semibold text-slate-500">{i + 1}</span>
						{/if}

<textarea
							class="input !h-auto min-w-0 flex-1 resize-y !py-2.5 [field-sizing:content] {question.type !== 'poll' && !optionWrong(i) ? '!border-emerald-400 !bg-emerald-50/50' : ''}"
							rows="1"
							placeholder={question.type === 'hot_text' ? 'Szövegrész' : 'Válaszopció'}
							bind:value={question.options[i]}
						></textarea>

						<button
							type="button"
							class="btn-ghost !shrink-0 !px-2"
							onclick={() => toggleOptionCode(i)}
							aria-label={`${i + 1}. opció kódként jelenik meg`}
							title="Kódként jelenik meg"
						>
							<Code2 size={16} />
						</button>

						<button
							type="button"
							class="btn-ghost !px-2"
							disabled={question.options.length <= 2}
							onclick={() => removeOption(i)}
							aria-label="Opció törlése"
						>
							<X size={16} />
						</button>
					</div>
				{/each}
			</div>
			{#if question.options.length < (question.type === 'hot_text' ? 20 : 6)}
				<button type="button" class="btn-secondary mt-2 !py-1.5 !text-xs" onclick={addOption}>
					<Plus size={14} /> {question.type === 'hot_text' ? 'Szövegrész hozzáadása' : 'Opció hozzáadása'}
				</button>
			{/if}
			{#if question.type === 'multiple_select' || question.type === 'hot_text'}
				<label class="mt-3 flex items-center gap-2 text-sm text-slate-700">
					<input
						type="checkbox"
						class="h-4 w-4 accent-violet-600"
						checked={question.metadata.partial_scoring === true}
						onchange={(e) => (question.metadata.partial_scoring = e.currentTarget.checked)}
					/>
					Részpontszám a helyes elemekért (különben csak teljes találat ér pontot)
				</label>
			{/if}
		</div>
	{:else if question.type === 'true_false'}
		<div class="mt-4">
			<span class="label">Helyes válasz</span>
			<div class="grid grid-cols-2 gap-3">
				{#each ['Igaz', 'Hamis'] as label, i}
					<button
						type="button"
						class="rounded-xl border-2 px-4 py-3 font-semibold transition {correctIndexes.includes(i) ? 'border-emerald-500 bg-emerald-50 text-emerald-700' : 'border-slate-200 bg-white text-slate-600 hover:border-slate-300'}"
						onclick={() => setTrueFalse(i)}
					>
						{label}
					</button>
				{/each}
			</div>
		</div>
	{:else if question.type === 'fill_in_the_blank'}
		<div class="mt-4">
			<span class="label">Elfogadott helyes válaszok</span>
			<div class="space-y-2">
				{#each question.correct_answers as _, i}
					<div class="flex items-center gap-2">
						<span class="flex h-8 w-8 items-center justify-center rounded-lg bg-emerald-100 text-emerald-700"><Check size={16} /></span>
						<input
							class="input min-w-0 flex-1"
							placeholder="Helyes válasz"
							value={blankValue(i)}
							oninput={(e) => {
								question.correct_answers[i] = e.currentTarget.value;
							}}
						/>
						<button type="button" class="btn-ghost !px-2" onclick={() => removeBlankAnswer(i)} aria-label="Válasz törlése">
							<X size={16} />
						</button>
					</div>
				{/each}
			</div>
			<button type="button" class="btn-secondary mt-2 !py-1.5 !text-xs" onclick={addBlankAnswer}>
				<Plus size={14} /> További helyes válasz
			</button>
			<div class="mt-3 flex flex-wrap gap-4 text-sm text-slate-700">
				<label class="flex items-center gap-2">
					<input
						type="checkbox"
						class="h-4 w-4 accent-violet-600"
						checked={question.metadata.case_sensitive === true}
						onchange={(e) => (question.metadata.case_sensitive = e.currentTarget.checked)}
					/>
					Kis-nagybetű számít
				</label>
				<label class="flex items-center gap-2">
					<input
						type="checkbox"
						class="h-4 w-4 accent-violet-600"
						checked={question.metadata.trim_whitespace !== false}
						onchange={(e) => (question.metadata.trim_whitespace = e.currentTarget.checked)}
					/>
					Gépközi szóközök levágása
				</label>
			</div>
		</div>
	{:else if question.type === 'open_ended'}
		<p class="mt-4 rounded-xl bg-slate-50 px-4 py-3 text-sm text-slate-600">
			A játékos szabad szöveges választ ír. Automatikus pont nincs; a hoszt a játék után a riportban pontozza.
		</p>
	{:else if question.type === 'reorder'}
		<div class="mt-4">
			<span class="label">Elemek a helyes sorrendben (a játékos összekeverve kapja)</span>
			<div class="space-y-2">
				{#each question.options as _, i}
					<div class="flex flex-wrap items-center gap-2">
						<span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-violet-100 text-sm font-bold text-violet-700">{i + 1}</span>
						<textarea
							class="input !h-auto min-w-0 flex-1 basis-28 resize-y !py-2.5 [field-sizing:content]"
							rows="1"
							placeholder="Elem szövege"
							bind:value={question.options[i]}
						></textarea>
						<div class="flex shrink-0 items-center gap-0.5">
							<button type="button" class="btn-ghost !px-2" disabled={i === 0} onclick={() => moveReorderItem(i, -1)} aria-label="Feljebb">
								<ArrowUp size={16} />
							</button>
							<button type="button" class="btn-ghost !px-2" disabled={i === question.options.length - 1} onclick={() => moveReorderItem(i, 1)} aria-label="Lejjebb">
								<ArrowDown size={16} />
							</button>
							<button type="button" class="btn-ghost !px-2" disabled={question.options.length <= 2} onclick={() => removeReorderItem(i)} aria-label="Elem törlése">
								<X size={16} />
							</button>
						</div>
					</div>
				{/each}
			</div>
			{#if question.options.length < 8}
				<button type="button" class="btn-secondary mt-2 !py-1.5 !text-xs" onclick={addReorderItem}>
					<Plus size={14} /> Elem hozzáadása
				</button>
			{/if}
		</div>
	{:else if question.type === 'match'}
		<div class="mt-4">
			<span class="label">Párok (bal oldal → jobb oldal)</span>
			<div class="space-y-2">
				{#each pairs() as pair, i}
					<div class="flex flex-wrap items-center gap-2 rounded-xl border border-slate-100 p-2 sm:border-0 sm:p-0">
						<div class="flex min-w-0 flex-1 basis-56 flex-col items-stretch gap-2 min-[520px]:basis-auto min-[520px]:flex-row min-[520px]:items-center">
							<input class="input min-w-0 flex-1" placeholder="Bal elem" bind:value={pair.left} />
							<span class="hidden text-slate-400 min-[520px]:inline">→</span>
							<input class="input min-w-0 flex-1" placeholder="Jobb elem" bind:value={pair.right} />
						</div>
						<button type="button" class="btn-ghost !px-2" disabled={pairs().length <= 2} onclick={() => removePair(i)} aria-label="Pár törlése">
							<X size={16} />
						</button>
					</div>
				{/each}
			</div>
			{#if pairs().length < 8}
				<button type="button" class="btn-secondary mt-2 !py-1.5 !text-xs" onclick={addPair}>
					<Plus size={14} /> Pár hozzáadása
				</button>
			{/if}
		</div>
	{:else if question.type === 'drag_and_drop'}
		<div class="mt-4 space-y-3">
			<div>
				<span class="label">Mondat / szöveg ___ helyekkel</span>
				<textarea
					class="input min-h-16"
					rows="2"
					placeholder="Pl. A ___ Magyarország fővárosa."
					value={template()}
					oninput={(e) => {
						question.metadata.template = e.currentTarget.value;
						syncBlanks();
					}}
				></textarea>
			</div>
			<div>
				<span class="label">Elfogadott válaszok helyenként (vesszővel elválasztva)</span>
				<div class="space-y-2">
					{#each blanks() as _, i}
						<div class="flex items-center gap-2">
							<span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-violet-100 text-sm font-bold text-violet-700">{i + 1}.</span>
							<input
								class="input min-w-0 flex-1"
								placeholder="Pl. Budapest, Bp"
								value={blanks()[i]?.join(', ') ?? ''}
								onchange={(e) => setBlankAnswer(i, e.currentTarget.value)}
							/>
						</div>
					{/each}
				</div>
			</div>
			<div>
				<span class="label">További kevert elemek (opcionális, vesszővel elválasztva)</span>
				<input
					class="input"
					placeholder="Pl. Bécs, Prága"
					value={(Array.isArray(question.metadata.choices) ? (question.metadata.choices as string[]) : []).join(', ')}
					onchange={(e) => setChoices(e.currentTarget.value)}
				/>
			</div>
		</div>
	{:else if question.type === 'hotspot'}
		<div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-3">
			<div>
				<span class="label">Célpont X (%)</span>
				<input class="input" type="number" min="0" max="100" step="0.5" value={zone().x} oninput={(e) => (zone().x = Number(e.currentTarget.value))} />
			</div>
			<div>
				<span class="label">Célpont Y (%)</span>
				<input class="input" type="number" min="0" max="100" step="0.5" value={zone().y} oninput={(e) => (zone().y = Number(e.currentTarget.value))} />
			</div>
			<div>
				<span class="label">Sugár (%)</span>
				<input class="input" type="number" min="1" max="100" step="0.5" value={zone().radius} oninput={(e) => (zone().radius = Number(e.currentTarget.value))} />
			</div>
			<p class="text-xs text-slate-500 sm:col-span-3">
				A koordináták a kép százalékában értendők (x: balról jobbra, y: felülről lefelé). A játékosnak a körön belülre kell kattintania.
			</p>
		</div>
	{:else if question.type === 'draw'}
		<p class="mt-4 rounded-xl bg-slate-50 px-4 py-3 text-sm text-slate-600">
			A játékos rajztáblán (canvas) rajzol választ, ami képként kerül a riportba. Automatikus pont nincs; a hoszt pontozza.
		</p>
	{:else if question.type === 'audio_response' || question.type === 'video_response'}
		<div class="mt-4 max-w-xs">
			<span class="label">Maximális hossz (másodperc)</span>
			<input
				class="input"
				type="number"
				min="5"
				max="120"
				value={question.metadata.max_seconds ?? 30}
				oninput={(e) => (question.metadata.max_seconds = Number(e.currentTarget.value))}
			/>
			<p class="mt-1 text-xs text-slate-500">
				A játékos a böngészőjében rögzít {question.type === 'audio_response' ? 'hangfelvételt' : 'videófelvételt'} (mikrofon/kamera engedéllyel). A hoszt pontozza.
			</p>
		</div>
	{:else if question.type === 'math_response'}
		<div class="mt-4">
			<span class="label">Elfogadott helyes válaszok (szám, tört vagy kifejezés)</span>
			<div class="space-y-2">
				{#each question.correct_answers as _, i}
					<div class="flex items-center gap-2">
						<span class="flex h-8 w-8 items-center justify-center rounded-lg bg-emerald-100 text-emerald-700"><Check size={16} /></span>
						<input
							class="input min-w-0 flex-1"
							placeholder="Pl. 3/2 vagy 1.5"
							value={blankValue(i)}
							oninput={(e) => {
								question.correct_answers[i] = e.currentTarget.value;
							}}
						/>
						<button type="button" class="btn-ghost !px-2" onclick={() => removeBlankAnswer(i)} aria-label="Válasz törlése">
							<X size={16} />
						</button>
					</div>
				{/each}
			</div>
			<button type="button" class="btn-secondary mt-2 !py-1.5 !text-xs" onclick={addBlankAnswer}>
				<Plus size={14} /> További helyes válasz
			</button>
			<label class="mt-3 flex items-center gap-2 text-sm text-slate-700">
				<input
					type="checkbox"
					class="h-4 w-4 accent-violet-600"
					checked={question.metadata.equivalence !== false}
					onchange={(e) => (question.metadata.equivalence = e.currentTarget.checked)}
				/>
				Matematikailag egyenértékű alak is elfogadható (pl. 3/2 = 1,5)
			</label>
		</div>
	{:else if question.type === 'graphing'}
		<div class="mt-4 space-y-3">
			<div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
				<div>
					<span class="label">Grafikon típusa</span>
					<select class="input" value={graphType()} onchange={(e) => setGraphType(e.currentTarget.value as 'point' | 'linear' | 'quadratic' | 'exponential')}>
						<option value="point">Pont megjelölése</option>
						<option value="linear">Lineáris (2 pont az egyenesen)</option>
						<option value="quadratic">Másodfokú (3 pont a parabolán)</option>
						<option value="exponential">Exponenciális (2 pont a görbén)</option>
					</select>
				</div>
				<div>
					<span class="label">Tartomány (±)</span>
					<select class="input" value={Number(question.metadata.range ?? 10)} onchange={(e) => (question.metadata.range = Number(e.currentTarget.value))}>
						<option value={10}>10 egység</option>
						<option value={20}>20 egység</option>
					</select>
				</div>
			</div>
			<div>
				<span class="label">Helyes pontok (x, y) – {graphNeed(graphType())} pont kell</span>
				<div class="space-y-2">
					{#each graphPoints() as pt, i}
						<div class="flex items-center gap-2">
							<span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-violet-100 text-sm font-bold text-violet-700">{i + 1}.</span>
							<input class="input min-w-0 flex-1" type="number" step="0.5" placeholder="x" bind:value={pt.x} aria-label={`${i + 1}. pont x`} />
							<input class="input min-w-0 flex-1" type="number" step="0.5" placeholder="y" bind:value={pt.y} aria-label={`${i + 1}. pont y`} />
							{#if graphType() === 'point' && graphPoints().length > 1}
								<button type="button" class="btn-ghost !px-2" onclick={() => removeGraphPoint(i)} aria-label="Pont törlése">
									<X size={16} />
								</button>
							{/if}
						</div>
					{/each}
				</div>
				{#if graphType() === 'point'}
					<button type="button" class="btn-secondary mt-2 !py-1.5 !text-xs" onclick={addGraphPoint} disabled={graphPoints().length >= 5}>
						<Plus size={14} /> További helyes pont
					</button>
					<p class="mt-2 text-xs text-slate-500">Bármelyik megadott pont elfogadott.</p>
				{/if}
			</div>
		</div>
	{:else if question.type === 'categorize'}
		<div class="mt-4 space-y-3">
			<div>
				<span class="label">Csoportok (2–4)</span>
				<div class="space-y-2">
					{#each catGroups() as _, gi}
						<div class="flex items-center gap-2">
							<input class="input min-w-0 flex-1" placeholder="Csoport neve" value={catGroups()[gi]} oninput={(e) => (catGroups()[gi] = e.currentTarget.value)} />
							<button type="button" class="btn-ghost !px-2" disabled={catGroups().length <= 2} onclick={() => removeCatGroup(gi)} aria-label="Csoport törlése">
								<X size={16} />
							</button>
						</div>
					{/each}
				</div>
				{#if catGroups().length < 4}
					<button type="button" class="btn-secondary mt-2 !py-1.5 !text-xs" onclick={addCatGroup}><Plus size={14} /> Csoport hozzáadása</button>
				{/if}
			</div>
			<div>
				<span class="label">Elemek és a hozzájuk tartozó csoport</span>
				<div class="space-y-2">
					{#each catItems() as item, i}
						<div class="flex flex-wrap items-center gap-2">
							<input class="input min-w-0 flex-1 basis-40" placeholder="Elem szövege" bind:value={item.text} />
							<select class="input max-w-full !w-auto min-w-0" bind:value={item.group}>
								{#each catGroups() as g, gi}
									<option value={gi}>{g}</option>
								{/each}
							</select>
							<button type="button" class="btn-ghost !px-2" disabled={catItems().length <= 2} onclick={() => removeCatItem(i)} aria-label="Elem törlése">
								<X size={16} />
							</button>
						</div>
					{/each}
				</div>
				{#if catItems().length < 20}
					<button type="button" class="btn-secondary mt-2 !py-1.5 !text-xs" onclick={addCatItem}><Plus size={14} /> Elem hozzáadása</button>
				{/if}
			</div>
			<label class="flex items-center gap-2 text-sm text-slate-700">
				<input type="checkbox" class="h-4 w-4 accent-violet-600" checked={question.metadata.partial_scoring !== false} onchange={(e) => (question.metadata.partial_scoring = e.currentTarget.checked)} />
				Részpontszám a helyesen csoportosított elemekért
			</label>
		</div>
	{:else if question.type === 'drop_down'}
		<div class="mt-4 space-y-3">
			<div>
				<span class="label">Mondat / szöveg ___ helyekkel</span>
				<textarea
					class="input min-h-16"
					rows="2"
					placeholder="Pl. A ___ Magyarország fővárosa."
					value={ddTemplate()}
					oninput={(e) => {
						question.metadata.template = e.currentTarget.value;
						syncDdBlanks();
					}}
				></textarea>
			</div>
			{#each ddBlanks() as _, i}
				<div class="rounded-xl border border-slate-100 p-3">
					<p class="text-sm font-semibold text-slate-700">{i + 1}. hely</p>
					<div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2">
						<div>
							<span class="label">Opciók (vesszővel)</span>
							<ListInput
								value={ddBlanks()[i].options ?? []}
								onchange={(items) => (ddBlanks()[i].options = items)}
								placeholder="Pl. fővárosa, megyéje"
							/>
						</div>
						<div>
							<span class="label">Helyes válasz(ok) (vesszővel)</span>
							<ListInput
								value={ddBlanks()[i].accepted ?? []}
								onchange={(items) => (ddBlanks()[i].accepted = items)}
								placeholder="Pl. fővárosa"
							/>
						</div>
					</div>
				</div>
			{/each}
		</div>
	{:else if question.type === 'labeling'}
		<div class="mt-4 space-y-3">
			<div>
				<span class="label">Feliratozandó kép</span>
				<MediaUpload
					value={String(question.metadata.image_url ?? '')}
					onchange={(url) => (question.metadata.image_url = url)}
					kind="image"
					label="Feliratozandó kép feltöltése"
				/>
			</div>
			<div>
				<span class="label">Címkék és helyük a képen (2–10)</span>
				<div class="space-y-2">
					{#each labLabels() as _, i}
						<div class="flex flex-wrap items-center gap-2">
							<input class="input min-w-0 flex-1 basis-32" placeholder="Címke szövege" value={labLabels()[i].text} oninput={(e) => (labLabels()[i].text = e.currentTarget.value)} />
							<input class="input !w-20" type="number" min="0" max="100" step="0.5" value={labLabels()[i].x} oninput={(e) => (labLabels()[i].x = Number(e.currentTarget.value))} aria-label={`${i + 1}. címke X %`} />
							<input class="input !w-20" type="number" min="0" max="100" step="0.5" value={labLabels()[i].y} oninput={(e) => (labLabels()[i].y = Number(e.currentTarget.value))} aria-label={`${i + 1}. címke Y %`} />
							<button type="button" class="btn-ghost !px-2" disabled={labLabels().length <= 2} onclick={() => removeLabLabel(i)} aria-label="Címke törlése">
								<X size={16} />
							</button>
						</div>
					{/each}
				</div>
				{#if labLabels().length < 10}
					<button type="button" class="btn-secondary mt-2 !py-1.5 !text-xs" onclick={addLabLabel}><Plus size={14} /> Címke hozzáadása</button>
				{/if}
				<p class="mt-2 text-xs text-slate-500">X: balról jobbra, Y: felülről lefelé, a kép százalékában.</p>
			</div>
			<div>
				<span class="label">További zavaró címkék (opcionális, vesszővel)</span>
				<ListInput
					value={Array.isArray(question.metadata.extra_choices) ? (question.metadata.extra_choices as string[]) : []}
					onchange={(items) => (question.metadata.extra_choices = items)}
					placeholder="Pl. Fül, Szem"
				/>
			</div>
		</div>
	{:else if question.type === 'discussion_board'}
		<div class="mt-4 space-y-3">
			<p class="rounded-xl bg-slate-50 px-4 py-3 text-sm text-slate-600">
				A játékosok szöveges bejegyzést írnak a táblára, lájkolhatják és hozzászólhatnak egymás bejegyzéseihez. Nincs automatikus pontozás.
			</p>
			<label class="flex items-center gap-2 text-sm text-slate-700">
				<input type="checkbox" class="h-4 w-4 accent-violet-600" checked={question.metadata.allow_multiple_posts !== false} onchange={(e) => (question.metadata.allow_multiple_posts = e.currentTarget.checked)} />
				Egy játékos több bejegyzést is írhat
			</label>
			<label class="flex items-center gap-2 text-sm text-slate-700">
				<input type="checkbox" class="h-4 w-4 accent-violet-600" checked={question.metadata.allow_comments !== false} onchange={(e) => (question.metadata.allow_comments = e.currentTarget.checked)} />
				Hozzászólások engedélyezése
			</label>
		</div>
	{:else if question.type === 'multi_part'}
		<div class="mt-4 space-y-3">
			<div>
				<span class="label">Pontozás</span>
				<select class="input" value={question.metadata.scoring ?? 'separate'} onchange={(e) => (question.metadata.scoring = e.currentTarget.value as 'separate' | 'sequential' | 'all_or_nothing')}>
					<option value="separate">Részenként külön (arányos pont)</option>
					<option value="sequential">Sorban (csak ha az előző rész jó)</option>
					<option value="all_or_nothing">Mindent vagy semmit</option>
				</select>
			</div>
			{#each mpParts() as part, i}
				<div class="rounded-xl border border-slate-100 p-3">
					<div class="flex flex-wrap items-center gap-2">
						<span class="flex h-7 w-7 items-center justify-center rounded-lg bg-violet-600 text-xs font-bold text-white">{String.fromCharCode(65 + i)}</span>
						<select class="input max-w-full !w-auto min-w-0" value={part.type} onchange={(e) => setMpPartType(i, e.currentTarget.value as PartType)}>
							{#each partTypes as [value, label]}
								<option value={value}>{label}</option>
							{/each}
						</select>
						<button type="button" class="btn-ghost !ml-auto !px-2" disabled={mpParts().length <= 2} onclick={() => removeMpPart(i)} aria-label="Rész törlése">
							<X size={16} />
						</button>
					</div>
					<textarea
						class="input !h-auto mt-2 resize-y !py-2.5 [field-sizing:content]"
						rows="1"
						placeholder="A rész kérdése"
						bind:value={part.question_text}
					></textarea>
					{#if part.type === 'multiple_choice' || part.type === 'multiple_select' || part.type === 'true_false'}
						<div class="mt-2 space-y-2">
							<ListInput
								value={part.options}
								onchange={(items) => setMpOptions(i, items)}
								placeholder="Opciók vesszővel (pl. Igaz, Hamis)"
								disabled={part.type === 'true_false'}
							/>
							{#if part.type === 'true_false' || part.type === 'multiple_choice'}
								<select
									class="input"
									value={typeof part.correct_answers?.[0] === 'number' ? Number(part.correct_answers[0]) : 0}
									onchange={(e) => (part.correct_answers = [Number(e.currentTarget.value)])}
									aria-label={`${String.fromCharCode(65 + i)}. rész helyes válasza`}
								>
									{#if part.type === 'true_false'}
										<option value={0}>Igaz</option>
										<option value={1}>Hamis</option>
									{:else}
										{#each part.options as opt, oi}
											<option value={oi}>{oi + 1}. {opt || `Opció ${oi + 1}`}</option>
										{/each}
									{/if}
								</select>
							{:else}
								<div class="flex flex-wrap gap-2">
									{#each part.options as opt, oi}
										<label class="flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700">
											<input type="checkbox" class="h-4 w-4 accent-violet-600" checked={mpCorrectIndexes(part).includes(oi)} onchange={() => toggleMpCorrect(i, oi)} />
											{oi + 1}. {opt || `Opció ${oi + 1}`}
										</label>
									{/each}
								</div>
							{/if}
						</div>
					{:else}
						<ListInput
							value={(part.correct_answers ?? []).map(String)}
							onchange={(items) => (part.correct_answers = items)}
							placeholder={part.type === 'math_response' ? 'Elfogadott válaszok vesszővel (pl. 3/2, 1.5)' : 'Elfogadott válaszok vesszővel'}
						/>
					{/if}
				</div>
			{/each}
			{#if mpParts().length < 5}
				<button type="button" class="btn-secondary !py-1.5 !text-xs" onclick={addMpPart}><Plus size={14} /> Rész hozzáadása</button>
			{/if}
		</div>
	{/if}

	<!-- Beállítások -->
	<div class="mt-4 grid grid-cols-1 gap-3 border-t border-slate-100 pt-4 sm:grid-cols-2">
		{#if hasTimer}
			<div>
				<span class="label">Időlimit</span>
				<select class="input" bind:value={question.time_limit}>
					{#each timeOptions as option}
						<option value={option}>{option} mp</option>
					{/each}
					{#if !timeOptions.includes(question.time_limit)}
						<option value={question.time_limit}>{question.time_limit} mp</option>
					{/if}
				</select>
			</div>
		{/if}
		<div>
			<span class="label">Alappontszám</span>
			<input
				class="input"
				type="number"
				min="0"
				max="10000"
				step="100"
				disabled={question.type === 'poll' || question.type === 'slide' || question.type === 'discussion_board'}
				bind:value={question.points}
			/>
			{#if isManual}
				<p class="mt-1 text-xs text-slate-500">Kézi pontozás a riportban.</p>
			{/if}
		</div>
	</div>

	{#if question.type !== 'slide' && question.type !== 'discussion_board'}
		<div class="mt-3">
			<span class="label">Válaszmagyarázat (opcionális)</span>
			<textarea
				class="input !h-auto resize-y !py-2.5 [field-sizing:content]"
				rows="1"
				placeholder="Miért ez a helyes válasz? (kód: ``` és ``` közé)"
				bind:value={question.explanation}
			></textarea>
		</div>
	{/if}
</div>
