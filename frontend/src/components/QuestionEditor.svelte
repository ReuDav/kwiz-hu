<script lang="ts">
	import type { Question, QuestionType } from '$lib/types';
	import { QUESTION_TYPE_LABELS } from '$lib/types';
	import { defaultMetadata, isManualType } from '$lib/questions';
	import { Trash2, ArrowUp, ArrowDown, Plus, X, Check } from 'lucide-svelte';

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
	const hasTimer = $derived(question.type !== 'slide');

	function changeType(event: Event) {
		const t = (event.currentTarget as HTMLSelectElement).value as QuestionType;
		question.type = t;
		question.metadata = defaultMetadata(t);
		if (t === 'true_false') {
			question.options = ['Igaz', 'Hamis'];
			question.correct_answers = [0];
			question.points = 1000;
		} else if (t === 'multiple_choice' || t === 'multiple_select') {
			if (question.options.length < 2) question.options = ['', '', '', ''];
			question.correct_answers = [Math.min(correctIndexes[0] ?? 0, question.options.length - 1)];
			if (question.points === 0) question.points = 1000;
		} else if (t === 'poll') {
			if (question.options.length < 2) question.options = ['', '', '', ''];
			question.correct_answers = [];
			question.points = 0;
		} else if (t === 'fill_in_the_blank') {
			question.options = [];
			question.correct_answers = [''];
			question.points = 1000;
		} else if (t === 'reorder') {
			question.options = ['', '', ''];
			question.correct_answers = [];
			question.points = 1000;
		} else if (t === 'slide') {
			question.options = [];
			question.correct_answers = [];
			question.points = 0;
		} else if (t === 'open_ended' || t === 'drag_and_drop') {
			question.options = [];
			question.correct_answers = [];
			if (question.points === 0) question.points = 1000;
		} else if (t === 'match') {
			question.options = [];
			question.correct_answers = [];
			if (question.points === 0) question.points = 1000;
		} else {
			// hotspot, draw, audio_response, video_response
			question.options = [];
			question.correct_answers = [];
			if (question.points === 0) question.points = 1000;
		}
	}

	function addOption() {
		if (question.options.length < 6) question.options.push('');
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
	<textarea class="input min-h-20" rows="2" placeholder={question.type === 'slide' ? 'Írd ide a dia címét...' : 'Írd ide a kérdést...'} bind:value={question.question_text}></textarea>

	{#if question.type === 'slide'}
		<div class="mt-3">
			<span class="label">Dia szövege</span>
			<textarea class="input min-h-20" rows="3" placeholder="Magyarázó szöveg a diához..." bind:value={question.explanation}></textarea>
		</div>
	{/if}

	{#if question.type === 'hotspot'}
		<div class="mt-3">
			<span class="label">Kép URL (a hotspot kép)</span>
			<input
				class="input"
				type="url"
				placeholder="https://..."
				value={question.metadata.image_url ?? ''}
				oninput={(e) => (question.metadata.image_url = e.currentTarget.value)}
			/>
		</div>
	{:else}
		<div class="mt-3">
			<span class="label">{question.type === 'slide' ? 'Kép vagy videó URL (opcionális)' : 'Kép URL (opcionális)'}</span>
			<input class="input" type="url" placeholder="https://..." bind:value={question.media_url} />
		</div>
	{/if}

	<!-- Válaszlehetőségek -->
	{#if question.type === 'multiple_choice' || question.type === 'multiple_select' || question.type === 'poll'}
		<div class="mt-4">
			<span class="label">
				Válaszopciók
				{#if question.type !== 'poll'}
					<span class="font-normal text-slate-400">— jelöld a helyes választ</span>
				{/if}
			</span>
			<div class="space-y-2">
				{#each question.options as _, i}
					<div class="flex items-center gap-2">
						{#if question.type === 'multiple_choice'}
							<input
								type="radio"
								class="h-5 w-5 accent-emerald-600"
								name={`correct-${index}`}
								checked={correctIndexes.includes(i)}
								onchange={() => setSingle(i)}
								aria-label={`${i + 1}. opció helyes`}
							/>
						{:else if question.type === 'multiple_select'}
							<input
								type="checkbox"
								class="h-5 w-5 accent-emerald-600"
								checked={correctIndexes.includes(i)}
								onchange={() => toggleMultiple(i)}
								aria-label={`${i + 1}. opció helyes`}
							/>
						{:else}
							<span class="flex h-8 w-8 items-center justify-center rounded-lg bg-slate-100 text-sm font-semibold text-slate-500">{i + 1}</span>
						{/if}

						<input
							class="input {question.type !== 'poll' && !optionWrong(i) ? '!border-emerald-400 !bg-emerald-50/50' : ''}"
							placeholder="Válaszopció"
							bind:value={question.options[i]}
						/>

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
			{#if question.options.length < 6}
				<button type="button" class="btn-secondary mt-2 !py-1.5 !text-xs" onclick={addOption}>
					<Plus size={14} /> Opció hozzáadása
				</button>
			{/if}
			{#if question.type === 'multiple_select'}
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
							class="input"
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
						<input class="input min-w-0 flex-1 basis-28" placeholder="Elem szövege" bind:value={question.options[i]} />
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
								class="input"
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
				disabled={question.type === 'poll' || question.type === 'slide'}
				bind:value={question.points}
			/>
			{#if isManual}
				<p class="mt-1 text-xs text-slate-500">Kézi pontozás a riportban.</p>
			{/if}
		</div>
	</div>

	{#if question.type !== 'slide'}
		<div class="mt-3">
			<span class="label">Válaszmagyarázat (opcionális)</span>
			<input class="input" placeholder="Miért ez a helyes válasz?" bind:value={question.explanation} />
		</div>
	{/if}
</div>
