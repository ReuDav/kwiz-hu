<script lang="ts">
	import { onMount } from 'svelte';
	import { goto } from '$app/navigation';
	import { page } from '$app/state';
	import { api, ApiError, downloadWithAuth } from '$lib/api';
	import { auth } from '$lib/stores/auth.svelte';
	import type { AnswerValue, Report, ReportQuestion, ReportPlayer } from '$lib/types';
	import { MANUAL_TYPES } from '$lib/questions';
	import PlayerAvatar from '$components/PlayerAvatar.svelte';
	import {
		ArrowLeft,
		Download,
		LoaderCircle,
		Users,
		Target,
		TrendingDown,
		Check,
		X,
		Minus,
		RefreshCw
	} from 'lucide-svelte';

	const sessionId = page.params.sessionId ?? '';

	let report = $state<Report | null>(null);
	let loading = $state(true);
	let error = $state('');
	let gradeValues = $state<Record<string, number>>({});
	let gradingKey = $state('');
	let gradeMsg = $state('');
	let exportBusy = $state('');
	let exportMsg = $state('');

	onMount(async () => {
		auth.init();
		if (!auth.token) {
			goto('/login');
			return;
		}
		await load();
		loading = false;
	});

	async function load() {
		error = '';
		try {
			report = await api<Report>(`/reports/show.php?session_id=${sessionId}`, { auth: true });
		} catch (e) {
			if (e instanceof ApiError && e.status === 401) {
				auth.logout();
				goto('/login');
				return;
			}
			error = e instanceof ApiError ? e.message : 'Nem sikerült betölteni a riportot.';
		}
	}

	async function exportExcel(participantId?: number) {
		if (exportBusy) return;
		exportBusy = participantId ? `p${participantId}` : 'all';
		exportMsg = '';
		try {
			const suffix = participantId ? `&participant_id=${participantId}` : '';
			const name = participantId
				? `riport_session_${sessionId}_jatekos_${participantId}.xlsx`
				: `riport_session_${sessionId}_osszes.xlsx`;
			await downloadWithAuth(`/reports/export.php?session_id=${sessionId}${suffix}`, name);
		} catch (e) {
			exportMsg = e instanceof ApiError ? e.message : 'Nem sikerült az Excel export.';
		} finally {
			exportBusy = '';
		}
	}

	function sec(ms: number | null | undefined): string {
		if (ms === null || ms === undefined) return '–';
		return (ms / 1000).toFixed(2).replace('.', ',') + ' mp';
	}

	function cellOf(player: ReportPlayer, question: ReportQuestion) {
		return player.cells[`q${question.id}`] ?? null;
	}

	function selectedText(question: ReportQuestion, selected: AnswerValue): string {
		if (selected === null || selected === undefined) return '';
		if (question.type === 'fill_in_the_blank' || question.type === 'open_ended' || question.type === 'math_response') return String(selected);
		if (question.type === 'hot_text' && Array.isArray(selected)) return (selected as number[]).map((i) => question.options[i] ?? '').join(', ');
		if (question.type === 'graphing') {
			const pts = selected && typeof selected === 'object' && 'points' in selected ? (selected as { points: { x: number; y: number }[] }).points : [];
			return pts.map((p) => `(${p.x}; ${p.y})`).join(', ');
		}
		if (question.type === 'categorize' && Array.isArray(selected)) {
			const meta = question.metadata ?? {};
			const items = Array.isArray(meta.items) ? meta.items : [];
			const groups = Array.isArray(meta.groups) ? meta.groups : [];
			return (selected as number[]).map((g, i) => {
				const it = items[i];
				const text = typeof it === 'string' ? it : it && typeof it === 'object' && 'text' in it ? String((it as { text?: string }).text ?? '') : '';
				return `${text} → ${groups[g] ?? '?'}`;
			}).join('; ');
		}
		if (question.type === 'drop_down' && Array.isArray(selected)) return (selected as string[]).join(' | ');
		if (question.type === 'labeling' && Array.isArray(selected)) return (selected as string[]).join('; ');
		if (question.type === 'discussion_board') return 'Beszélgetőtábla';
		if (question.type === 'multi_part' && Array.isArray(selected)) {
			const parts = Array.isArray(question.metadata?.parts) ? question.metadata!.parts! : [];
			return parts.map((p, i) => {
				const a = (selected as AnswerValue[])[i];
				const text = p.type === 'multiple_choice' || p.type === 'true_false'
					? (p.options[Number(a)] ?? '')
					: p.type === 'multiple_select'
						? (Array.isArray(a) ? (a as number[]).map((n) => p.options[n] ?? '').join(', ') : '')
						: String(a ?? '');
				return `${String.fromCharCode(65 + i)}: ${text}`;
			}).join(' | ');
		}
		if (question.type === 'draw') return 'Rajz elküldve';
		if (question.type === 'slide') return 'Dia megtekintve';
		if (question.type === 'reorder' && Array.isArray(selected)) return (selected as string[]).join(' → ');
		if (question.type === 'drag_and_drop' && Array.isArray(selected)) return (selected as string[]).join(' | ');
		if (question.type === 'match' && Array.isArray(selected)) return (selected as string[]).join('; ');
		if (question.type === 'hotspot' && typeof selected === 'object') {
			const p = selected as { x: number; y: number };
			return `${Math.round(p.x)}%, ${Math.round(p.y)}%`;
		}
		if (Array.isArray(selected)) return (selected as number[]).map((i) => question.options[i] ?? '').join(', ');
		if (typeof selected === 'number') return question.options[selected] ?? '';
		return String(selected);
	}

	function mediaOf(value: AnswerValue): string | null {
		if (value && typeof value === 'object' && 'media' in value) return String((value as { media: string }).media);
		return null;
	}

	function cellLabel(question: ReportQuestion): string {
		if (question.type === 'poll') return 'Szavazat';
		if (question.type === 'slide') return 'Dia';
		if (question.type === 'discussion_board') return 'Beszélgetőtábla';
		return 'Nincs értékelve';
	}

	async function grade(question: ReportQuestion, participantId: number) {
		if (!report) return;
		const key = `${participantId}-${question.id}`;
		const value = Number(gradeValues[key] ?? 0);
		if (!Number.isFinite(value) || value < 0 || value > question.points) {
			gradeMsg = `A pontszám 0 és ${question.points} között legyen.`;
			return;
		}
		gradingKey = key;
		gradeMsg = '';
		try {
			await api('/sessions/grade.php', {
				auth: true,
				method: 'POST',
				body: { session_id: Number(sessionId), participant_id: participantId, question_id: question.id, points: value }
			});
			await load();
		} catch (e) {
			gradeMsg = e instanceof ApiError ? e.message : 'Nem sikerült a pontozás.';
		} finally {
			gradingKey = '';
		}
	}

	const podiumOrder = $derived.by((): ReportPlayer[] => {
		if (!report) return [];
		const p = report.podium;
		// 2. hely, 1. hely, 3. hely sorrend a dobogóhoz
		return [p[1], p[0], p[2]].filter((x): x is ReportPlayer => Boolean(x));
	});

	function medal(rank: number): string {
		return rank === 1 ? '🥇' : rank === 2 ? '🥈' : '🥉';
	}
</script>

<svelte:head>
	<title>Riport – kwiz.hu</title>
</svelte:head>


<div class="mx-auto max-w-6xl px-3 py-6 sm:px-4 sm:py-8">
	<div class="flex flex-wrap items-center justify-between gap-3">
		<a href="/dashboard" class="btn-ghost !px-2"><ArrowLeft size={16} /> Irányítópult</a>
		<div class="flex flex-wrap items-center gap-2">
			<button type="button" class="btn-secondary" onclick={load}><RefreshCw size={16} /> Frissítés</button>
			{#if report}
				<button type="button" class="btn-primary" onclick={() => exportExcel()} disabled={exportBusy === 'all'}>
					{#if exportBusy === 'all'}<LoaderCircle class="animate-spin" size={16} />{:else}<Download size={16} />{/if}
					Excel export (összes)
				</button>
			{/if}
		</div>
	</div>

	{#if exportMsg}
		<p class="mt-4 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-700" role="alert">{exportMsg}</p>
	{/if}

	{#if loading}
		<div class="flex justify-center py-20 text-violet-600"><LoaderCircle class="animate-spin" size={32} /></div>
	{:else if error}
		<p class="mt-6 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-base font-semibold text-rose-700">{error}</p>
	{:else if report}
		<div class="mt-6">
			<h1 class="break-words text-[2rem] font-extrabold tracking-[-0.02em] text-slate-900 sm:text-4xl">{report.quiz.title}</h1>
			<p class="mt-1 text-sm text-slate-500">
				Riport · Kód: <span class="font-mono font-bold tracking-widest text-violet-700">{report.session.join_code}</span>
				· {report.session.mode === 'assigned' ? 'Kiadott munkamenet' : 'Élő játék'}
				· {report.session.status === 'finished' ? 'Befejezve' : report.session.status === 'active' ? 'Aktív' : 'Várakozik'}
			</p>
		</div>

		<!-- Dobogó -->
		{#if report.podium.length > 0}
			<div class="mt-8 grid grid-cols-1 items-end gap-4 sm:grid-cols-3">
				{#each podiumOrder as player (player.participant_id)}
					<div class="card flex flex-col items-center p-5 text-center {player.rank === 1 ? 'sm:order-2 sm:pb-8 ring-2 ring-amber-300' : player.rank === 2 ? 'sm:order-1' : 'sm:order-3'}">
						<p class="text-4xl">{medal(player.rank)}</p>
						<div class="mt-2 flex justify-center"><PlayerAvatar avatar={player.avatar} size={72} headOnly /></div>
						<p class="mt-2 w-full truncate text-lg font-bold text-slate-900">{player.nickname}</p>
						<p class="text-2xl font-extrabold text-violet-700">{player.score}</p>
						<p class="text-xs text-slate-500">pont · {player.accuracy}% pontosság</p>
					</div>
				{/each}
			</div>
		{/if}

		<!-- Metrikák -->
		<div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
			<div class="card flex items-center gap-4 p-4 sm:p-5">
				<div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-violet-100 text-violet-700"><Users size={22} /></div>
				<div class="min-w-0">
					<p class="text-xs font-semibold tracking-wide text-slate-400">Résztvevők</p>
					<p class="text-2xl font-extrabold text-slate-900">{report.metrics.participant_count}</p>
				</div>
			</div>
			<div class="card flex items-center gap-4 p-4 sm:p-5">
				<div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-emerald-100 text-emerald-700"><Target size={22} /></div>
				<div class="min-w-0">
					<p class="text-xs font-semibold tracking-wide text-slate-400">Átlagos pontosság</p>
					<p class="text-2xl font-extrabold text-slate-900">{report.metrics.avg_accuracy}%</p>
				</div>
			</div>
			<div class="card flex items-center gap-4 p-4 sm:p-5">
				<div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-rose-100 text-rose-700"><TrendingDown size={22} /></div>
				<div class="min-w-0">
					<p class="text-xs font-semibold tracking-wide text-slate-400">Legnehezebb kérdés</p>
					{#if report.metrics.hardest_question}
						<p class="truncate text-sm font-bold text-slate-900">
							K{report.metrics.hardest_question.index + 1}. {report.metrics.hardest_question.question_text}
						</p>
						<p class="text-xs text-slate-500">{report.metrics.hardest_question.accuracy}% pontosság</p>
					{:else}
						<p class="text-sm font-bold text-slate-400">Nincs adat</p>
					{/if}
				</div>
			</div>
		</div>

		<!-- Mátrix táblázat -->
		<div class="card mt-6 overflow-hidden">
			<div class="border-b border-slate-100 px-5 py-4">
				<h2 class="text-xl font-extrabold tracking-[-0.015em] text-slate-900">Részletes eredménytábla</h2>
				<p class="text-xs text-slate-500">Játékosok soronként, kérdések oszloponként. Zöld pipa = helyes, piros X = rossz, „–” = nincs válasz. A „Nem 1.” jelzés azt jelenti, hogy a kérdés nem sikerült elsőre. Mobilon játékos-kártyák.</p>
			</div>
			<div class="hidden overflow-x-auto sm:block">
				<table class="w-full min-w-[640px] text-sm">
					<thead>
						<tr class="border-b border-slate-200 bg-slate-50 text-left text-xs font-semibold tracking-wide text-slate-500">
							<th class="sticky left-0 z-10 bg-slate-50 px-4 py-3">Játékos</th>
							<th class="px-3 py-3 text-right">Pont</th>
							<th class="px-3 py-3 text-right">Pontosság</th>
							<th class="px-3 py-3 text-right">Átlag idő</th>
							{#each report.questions as q, i}
								<th class="px-3 py-3 text-center" title={q.question_text}>
									K{i + 1}
								</th>
							{/each}
						</tr>
					</thead>
					<tbody>
						{#if report.players.length === 0}
							<tr>
								<td colspan={4 + report.questions.length} class="px-4 py-10 text-center text-slate-400">Nincs résztvevő.</td>
							</tr>
						{/if}
						{#each report.players as player (player.participant_id)}
							<tr class="border-b border-slate-100 last:border-0 hover:bg-slate-50/60">
								<td class="sticky left-0 z-10 bg-white px-4 py-3 hover:bg-slate-50">
									<div class="flex items-center gap-2">
										<span class="w-5 text-center text-xs font-bold text-slate-400">{player.rank}.</span>
										<PlayerAvatar avatar={player.avatar} size={28} headOnly />
										<span class="font-semibold text-slate-800">{player.nickname}</span>{#if player.class_label}<span class="ml-1 rounded-full bg-violet-50 px-2 py-0.5 text-[11px] font-bold text-violet-700 ring-1 ring-violet-200/70">{player.class_label}</span>{/if}
									</div>
								</td>
								<td class="px-3 py-3 text-right font-bold tabular-nums text-violet-700">{player.score}</td>
								<td class="px-3 py-3 text-right tabular-nums text-slate-600">{player.accuracy}%</td>
								<td class="px-3 py-3 text-right tabular-nums text-slate-600">{sec(player.avg_time_ms)}</td>
								{#each report.questions as q}
									{@const cell = cellOf(player, q)}
									<td class="px-3 py-2 text-center" title={cell ? `${selectedText(q, cell.selected)} (${cell.points} pont, ${sec(cell.time_ms)})` : 'Nincs válasz'}>
										{#if cell === null}
											<span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-slate-100 text-slate-400"><Minus size={14} /></span>
										{:else if cell.is_correct === null}
											<span class="inline-flex rounded-lg bg-violet-100 px-2 py-1 text-xs font-bold text-violet-700">{cellLabel(q)}</span>
										{:else if cell.is_correct}
											<span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-emerald-100 text-emerald-700"><Check size={16} /></span>
										{:else}
											<span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-rose-100 text-rose-700"><X size={16} /></span>
										{/if}
										{#if cell !== null}
											{#if cell.first_try_failed}
												<span class="mt-0.5 block text-[9px] font-bold leading-tight text-amber-700" title="Nem sikerült elsőre">Nem 1.</span>
											{/if}
											<span class="mt-0.5 block text-[10px] font-semibold tabular-nums text-slate-500">{sec(cell.time_ms)}</span>
										{/if}
									</td>
								{/each}
							</tr>
						{/each}
					</tbody>
				</table>
			</div>

			<!-- Mobil (640 px alatt): játékos-kártyák -->
			<div class="p-4 sm:hidden">
				{#if report.players.length === 0}
					<p class="rounded-2xl bg-slate-50 px-4 py-8 text-center text-sm text-slate-500">Nincs résztvevő.</p>
				{:else}
					<ul class="flex flex-col gap-3">
						{#each report.players as player (player.participant_id)}
							<li class="rounded-2xl border border-slate-200 bg-slate-50 p-4">
								<div class="flex items-center gap-2.5">
									<span class="w-6 shrink-0 text-center text-sm font-bold tabular-nums text-slate-500">{player.rank}.</span>
									<PlayerAvatar avatar={player.avatar} size={32} headOnly />
									<span class="min-w-0 flex-1 break-words text-base font-bold text-slate-900">{player.nickname}{#if player.class_label} <span class="ml-1 inline-block rounded-full bg-violet-50 px-2 py-0.5 align-middle text-[11px] font-bold text-violet-700 ring-1 ring-violet-200/70">{player.class_label}</span>{/if}</span>
									<span class="shrink-0 text-xl font-extrabold tabular-nums text-violet-700">{player.score} <span class="text-xs font-semibold text-slate-500">pont</span></span>
								</div>
								<p class="mt-1.5 text-sm text-slate-600">Pontosság: <span class="font-semibold tabular-nums text-slate-900">{player.accuracy}%</span> · Átlag idő: <span class="font-semibold tabular-nums text-slate-900">{sec(player.avg_time_ms)}</span></p>
								{#if report.questions.length > 0}
									<ul class="mt-3 flex flex-wrap gap-1.5">
										{#each report.questions as q, i}
											{@const cell = cellOf(player, q)}
											<li
												class="inline-flex items-center gap-1.5 rounded-xl border bg-white px-2.5 py-1.5 text-xs font-semibold {cell === null ? 'border-slate-200 text-slate-500' : cell.is_correct === null ? 'border-slate-200 text-violet-700' : cell.is_correct ? 'border-emerald-200 text-emerald-700' : 'border-rose-200 text-rose-700'}"
												title={cell ? `${selectedText(q, cell.selected)} (${cell.points} pont, ${sec(cell.time_ms)})` : 'Nincs válasz'}
											>
												<span class="tabular-nums">K{i + 1}</span>
												{#if cell === null}
													<Minus size={14} aria-label="Nincs válasz" />
												{:else if cell.is_correct === null}
													<span>{cellLabel(q)}</span>
												{:else if cell.is_correct}
													<Check size={14} aria-label="Helyes" />
												{:else}
													<X size={14} aria-label="Rossz" />
												{/if}
												{#if cell !== null}
													<span class="tabular-nums text-[10px] opacity-80">{sec(cell.time_ms)}</span>
												{/if}
												{#if cell?.first_try_failed}
													<span class="text-[10px] font-bold text-amber-700" title="Nem sikerült elsőre">Nem 1.</span>
												{/if}
											</li>
										{/each}
									</ul>
								{/if}
							</li>
						{/each}
					</ul>
				{/if}
			</div>
		</div>

		<!-- Részletes válaszidők -->
		{#if report.players.length > 0}
			<div class="card mt-6 p-4 sm:p-5">
				<h2 class="text-xl font-extrabold tracking-[-0.015em] text-slate-900">Részletes válaszidők</h2>
				<p class="mt-1 text-xs text-slate-500">Kinek hány másodperc kellett egy kérdés megválaszolásához (2 tizedes pontosság). A „–” azt jelenti, hogy nem válaszolt.</p>
				<div class="mt-4 space-y-4">
					{#each report.players as player (player.participant_id)}
						<div class="rounded-2xl border border-slate-200 bg-slate-50/70 p-3 sm:p-4">
							<div class="flex flex-wrap items-center gap-2.5">
								<PlayerAvatar avatar={player.avatar} size={28} headOnly />
								<span class="min-w-0 flex-1 truncate font-bold text-slate-900">{player.rank}. {player.nickname}{#if player.class_label} <span class="ml-1 inline-block rounded-full bg-violet-50 px-2 py-0.5 align-middle text-[11px] font-bold text-violet-700 ring-1 ring-violet-200/70">{player.class_label}</span>{/if}</span>
								<span class="text-xs font-semibold text-slate-500">Átlag: <span class="tabular-nums text-slate-800">{sec(player.avg_time_ms)}</span></span>
								<button type="button" class="btn-secondary !px-2.5 !py-1.5 !text-xs" disabled={exportBusy === `p${player.participant_id}`} onclick={() => exportExcel(player.participant_id)}>
									{#if exportBusy === `p${player.participant_id}`}<LoaderCircle class="animate-spin" size={13} />{:else}<Download size={13} />{/if}
									Excel
								</button>
							</div>
							{#if report.questions.length > 0}
								<ul class="mt-3 flex flex-wrap gap-1.5">
									{#each report.questions as q, i}
										{@const cell = cellOf(player, q)}
										<li class="inline-flex items-center gap-1.5 rounded-lg bg-white px-2 py-1 text-xs ring-1 ring-slate-200" title={q.question_text}>
											<span class="font-bold text-violet-700">K{i + 1}</span>
											<span class="tabular-nums text-slate-700">{cell === null ? '–' : sec(cell.time_ms)}</span>
										</li>
									{/each}
								</ul>
							{/if}
						</div>
					{/each}
				</div>
			</div>
		{/if}

		<!-- Kézi pontozás -->
		{@const manualQuestions = report.questions.filter((q) => MANUAL_TYPES.includes(q.type))}
		{#if manualQuestions.length > 0}
			<div class="card mt-6 p-4 sm:p-5">
				<h2 class="text-xl font-extrabold tracking-[-0.015em] text-slate-900">Kézi pontozás</h2>
				<p class="mt-1 text-xs text-slate-500">Nyitott és rajzolós válaszok értékelése. A pontszám 0 és a kérdés maximális pontszáma között lehet.</p>
				{#if gradeMsg}<p class="mt-3 rounded-xl bg-rose-50 px-3 py-2 text-sm text-rose-700">{gradeMsg}</p>{/if}
				<div class="mt-4 space-y-6">
					{#each manualQuestions as q, qi}
						<div>
							<h3 class="text-sm font-bold text-slate-800">K{report.questions.findIndex((x) => x.id === q.id) + 1}. {q.question_text} <span class="font-normal text-slate-400">(max. {q.points} pont)</span></h3>
							<div class="mt-2 space-y-2">
								{#each report.players as player (player.participant_id)}
									{@const cell = cellOf(player, q)}
									{@const key = `${player.participant_id}-${q.id}`}
									{#if cell}
										{@const media = mediaOf(cell.selected)}
										<div class="flex flex-col gap-3 rounded-xl border border-slate-200 p-3 sm:flex-row sm:items-start">
											<PlayerAvatar avatar={player.avatar} size={28} headOnly />
											<div class="min-w-0 flex-1">
												<p class="text-sm font-semibold text-slate-800">{player.nickname}</p>
												{#if q.type === 'open_ended' || q.type === 'fill_in_the_blank'}
													<p class="mt-1 whitespace-pre-line text-sm text-slate-600">{selectedText(q, cell.selected)}</p>
												{:else if media}
													<img src={media} alt="Rajzolt válasz" loading="lazy" decoding="async" class="mt-1 max-h-52 max-w-full rounded-lg border border-slate-200 bg-white" />
												{:else}
													<p class="mt-1 text-sm text-slate-600">{selectedText(q, cell.selected)}</p>
												{/if}
												<p class="mt-1 text-xs text-slate-400">Jelenlegi pont: {cell.points} / {q.points}</p>
											</div>
											<div class="flex items-center gap-2">
												<input
													class="input !w-24 !py-1.5"
													type="number"
													min="0"
													max={q.points}
													step="50"
													placeholder={String(cell.points)}
													value={gradeValues[key] ?? cell.points}
													oninput={(e) => (gradeValues[key] = Number(e.currentTarget.value))}
													aria-label={`${player.nickname} pontszáma`}
												/>
												<button
													type="button"
													class="btn-primary !px-3 !py-1.5 !text-xs"
													disabled={gradingKey === key}
													onclick={() => grade(q, player.participant_id)}
												>
													{#if gradingKey === key}<LoaderCircle class="animate-spin" size={14} />{:else}<Check size={14} />{/if}
													Pontozás
												</button>
											</div>
										</div>
									{/if}
								{/each}
							</div>
						</div>
					{/each}
				</div>
			</div>
		{/if}

		<!-- Kérdésenkénti pontosság -->
		{#if report.questions.length > 0}
			<div class="card mt-6 p-4 sm:p-5">
				<h2 class="mb-4 text-xl font-extrabold tracking-[-0.015em] text-slate-900">Kérdések pontossága</h2>
				<div class="space-y-3">
					{#each report.questions as q, i}
						<div>
							<div class="flex items-center justify-between gap-3 text-sm">
								<p class="min-w-0 flex-1 truncate text-slate-700"><b>K{i + 1}.</b> {q.question_text}</p>
								<span class="shrink-0 text-right font-semibold text-slate-600">
									{q.accuracy === null ? '–' : `${q.accuracy}%`}
									<span class="ml-1 text-xs font-normal text-slate-400">({q.correct}/{q.answered} helyes)</span>
									{#if (q.first_try_failed ?? 0) > 0}
										<span class="block text-xs font-semibold text-amber-700">{q.first_try_failed} nem elsőre</span>
									{/if}
								</span>
							</div>
							<div class="mt-1.5 h-2 overflow-hidden rounded-full bg-slate-100">
								<div class="h-full rounded-full bg-violet-500" style="width: {q.accuracy ?? 0}%"></div>
							</div>
						</div>
					{/each}
				</div>
			</div>
		{/if}
	{/if}
</div>
