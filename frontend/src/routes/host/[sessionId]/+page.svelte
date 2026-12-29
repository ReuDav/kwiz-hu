<script lang="ts">
	import { onMount, onDestroy } from 'svelte';
	import { goto } from '$app/navigation';
	import { page } from '$app/state';
	import { api, ApiError, SSE_BASE } from '$lib/api';
	import { auth } from '$lib/stores/auth.svelte';
	import type { HostParticipant, HostState, LeaderboardEntry, MultiPartQuestion, ParticipantViolation } from '$lib/types';
	import PlayerAvatar from '$components/PlayerAvatar.svelte';
	import SendHomeworkModal from '$components/SendHomeworkModal.svelte';
	import RichText from '$components/RichText.svelte';
	import QuestionImage from '$components/QuestionImage.svelte';
	import { preloadImage, questionPrimaryImage } from '$lib/media';
	import { isOptionType, isRevealableType } from '$lib/questions';
	import Leaderboard from '$components/Leaderboard.svelte';
	import StartCountdown from '$components/StartCountdown.svelte';
	import ConnectionStatus from '$components/ConnectionStatus.svelte';
	import QRCode from 'qrcode';
	import {
		Play,
		SkipForward,
		Square,
		Copy,
		Check,
		Users,
		LoaderCircle,
		ArrowLeft,
		BarChart3,
		UserX,
		MonitorOff,
		Undo2,
		Trophy,
		Clock,
		Pause,
		Eye,
		Mail,
		ShieldAlert
	} from 'lucide-svelte';

	const sessionId = page.params.sessionId ?? '';

	let hs = $state<HostState | null>(null);
	let loading = $state(true);
	let fatal = $state('');
	let actionError = $state('');
	let busy = $state(false);
	let mailingOpen = $state(false);
	let confirmKick = $state<{ id: number; nickname: string; device: boolean } | null>(null);
	let confirmUnban = $state<{ id: number; nickname: string } | null>(null);
	const KICK_REASONS = [
		'Zavarás a játékban',
		'Csalás',
		'Illetlen viselkedés',
		'Illetlen név',
		'Többszörös belépés',
		'Egyéb'
	];
	let kickReason = $state('');
	let countdown = $state<number | null>(null);
	let countdownTimer: ReturnType<typeof setInterval> | undefined;
	let countdownStarted = false;
	let autoNextTimer: ReturnType<typeof setTimeout> | undefined;
	let autoNextFor = -1;
	let nowTs = $state(Date.now());
	let nowTimer: ReturnType<typeof setInterval> | undefined;
	const INACTIVE_MS = 15000;
	let qrDataUrl = $state('');
	let copied = $state(false);
	let joinUrl = $state('');
	let lastCode = '';
	let pollTimer: ReturnType<typeof setTimeout> | undefined;
	let destroyed = false;
	let violations = $state<ParticipantViolation[]>([]);
	let violationToasts = $state<{ id: number; text: string; time: string }[]>([]);
	let seenViolationId = 0;

	// Valós idejű frissítés SSE-vel, lassított polling biztonsági hálóval
	let sse: EventSource | null = null;
	let sseConnected = $state(false);
	let loadInFlight = false;
	let loadQueued = false;
	let refreshScheduled = false;

	// Kapcsolatjelzés: valós idejű vagy API kiesés esetén kis sáv, helyreálláskor rövid visszajelzés.
	let sseEverConnected = false;
	let sseLost = $state(false);
	let apiLost = $state(false);
	let connectionRestored = $state(false);
	let connectionHadLoss = false;
	let connectionTimer: ReturnType<typeof setTimeout> | undefined;
	const connectionLost = $derived(sseLost || apiLost);

	$effect(() => {
		if (connectionLost) {
			connectionHadLoss = true;
			connectionRestored = false;
			if (connectionTimer) {
				clearTimeout(connectionTimer);
				connectionTimer = undefined;
			}
		} else if (connectionHadLoss) {
			connectionHadLoss = false;
			connectionRestored = true;
			if (connectionTimer) clearTimeout(connectionTimer);
			connectionTimer = setTimeout(() => {
				connectionRestored = false;
				connectionTimer = undefined;
			}, 3500);
		}
	});

	onMount(async () => {
		auth.init();
		if (!auth.token) {
			goto('/login');
			return;
		}
		nowTimer = setInterval(() => (nowTs = Date.now()), 3000);
		window.addEventListener('offline', onWindowOffline);
		window.addEventListener('online', onWindowOnline);
		await load();
		loading = false;
		if (!fatal) {
			connectSse();
			schedulePoll();
		}
	});

	onDestroy(() => {
		destroyed = true;
		if (pollTimer) clearTimeout(pollTimer);
		if (nowTimer) clearInterval(nowTimer);
		if (countdownTimer) clearInterval(countdownTimer);
		if (autoNextTimer) clearTimeout(autoNextTimer);
		if (connectionTimer) clearTimeout(connectionTimer);
		window.removeEventListener('offline', onWindowOffline);
		window.removeEventListener('online', onWindowOnline);
		closeSse();
	});

	function startCountdown(seconds: number) {
		if (countdownTimer) clearInterval(countdownTimer);
		countdown = Math.max(1, seconds);
		countdownTimer = setInterval(() => {
			if (countdown === null || countdown <= 1) {
				countdown = null;
				if (countdownTimer) clearInterval(countdownTimer);
				countdownTimer = undefined;
				return;
			}
			countdown -= 1;
		}, 1000);
	}

	function cancelAutoNext() {
		if (autoNextTimer) {
			clearTimeout(autoNextTimer);
			autoNextTimer = undefined;
		}
	}

	function closeSse() {
		sseConnected = false;
		sseEverConnected = false;
		sseLost = false;
		if (sse) {
			sse.close();
			sse = null;
		}
	}

	function onWindowOffline() {
		apiLost = true;
	}

	function onWindowOnline() {
		if (destroyed) return;
		void load();
	}

	function schedulePoll() {
		if (destroyed) return;
		if (pollTimer) clearTimeout(pollTimer);
		pollTimer = setTimeout(async () => {
			await load();
			schedulePoll();
		}, sseConnected ? 8000 : 1500);
	}

	function requestRefresh() {
		if (destroyed || refreshScheduled) return;
		refreshScheduled = true;
		setTimeout(() => {
			refreshScheduled = false;
			void load();
		}, 60);
	}

	function connectSse() {
		if (destroyed || typeof EventSource === 'undefined') return;
		const token = auth.token ?? '';
		if (token === '') return;
		closeSse();
		const es = new EventSource(
			`${SSE_BASE}/stream?role=host&id=${encodeURIComponent(sessionId)}&token=${encodeURIComponent(token)}`
		);
		sse = es;
		es.onopen = () => {
			if (sse !== es) return;
			sseConnected = true;
			sseEverConnected = true;
			sseLost = false;
			schedulePoll();
		};
		es.addEventListener('update', () => {
			if (sse !== es) return;
			requestRefresh();
		});
		es.onerror = () => {
			if (sse !== es) return;
			sseConnected = false;
			if (es.readyState === EventSource.CLOSED) {
				// Az SSE kiszolgáló nincs bekapcsolva vagy elutasította: marad a polling
				es.close();
				sse = null;
				sseEverConnected = false;
				sseLost = false;
			} else if (sseEverConnected) {
				// A valós idejű kapcsolat kiesett, a böngésző újrapróbálkozik.
				sseLost = true;
			}
			schedulePoll();
		};
	}

	async function load() {
		if (destroyed) return;
		if (loadInFlight) {
			loadQueued = true;
			return;
		}
		loadInFlight = true;
		try {
			const data = await api<HostState>(`/sessions/show.php?id=${sessionId}`, { auth: true });
			apiLost = false;
			hs = data;
			// A következő kérdés képének előtöltése, hogy kérdésváltáskor azonnal látszódjon.
			if (data.session.status === 'active') {
				const nextIndex = (data.session.current_question_index ?? 0) + 1;
				const nextQuestion = data.quiz.questions[nextIndex];
				if (nextQuestion) preloadImage(questionPrimaryImage(nextQuestion));
			}
			syncViolations(data.violations ?? []);
			// Indításkori 3-2-1 visszaszámlálás: a játék kezdete a jövőben van.
			if (data.session.status === 'active' && data.session.current_question_index === 0 && !countdownStarted && data.session.question_started_at) {
				const delay = Date.parse(data.session.question_started_at) - Date.parse(data.server_time ?? '');
				if (Number.isFinite(delay) && delay > 150) {
					countdownStarted = true;
					startCountdown(Math.min(3, Math.ceil(delay / 1000)));
				}
			}
			if (data.session.join_code !== lastCode && typeof window !== 'undefined') {
				lastCode = data.session.join_code;
				joinUrl = `${window.location.origin}/join?code=${data.session.join_code}`;
				try {
					qrDataUrl = await QRCode.toDataURL(joinUrl, { width: 220, margin: 1 });
				} catch {
					qrDataUrl = '';
				}
			}
		} catch (e) {
			if (e instanceof ApiError && e.status === 0) {
				apiLost = true;
			}
			if (e instanceof ApiError && e.status === 401) {
				auth.logout();
				goto('/login');
				return;
			}
			if (e instanceof ApiError && (e.status === 403 || e.status === 404)) {
				fatal = e.message;
			} else if (!hs && e instanceof ApiError) {
				actionError = e.message;
			}
		} finally {
			loadInFlight = false;
			if (loadQueued && !destroyed) {
				loadQueued = false;
				void load();
			}
		}
	}

	async function action(path: string, body: Record<string, unknown> = {}) {
		actionError = '';
		busy = true;
		try {
			await api(path, { method: 'POST', auth: true, body: { session_id: Number(sessionId), ...body } });
			await load();
		} catch (e) {
			actionError = e instanceof ApiError ? e.message : 'A művelet nem sikerült.';
		} finally {
			busy = false;
		}
	}

	function isInactive(p: HostParticipant): boolean {
		if (!p.last_seen_at) return true;
		const seen = Date.parse(p.last_seen_at);
		if (!Number.isFinite(seen)) return false;
		return nowTs - seen > INACTIVE_MS;
	}

	// Hány másodperce nem adott életjelet a játékos (null, ha aktív vagy nincs adat).
	function inactiveSeconds(p: HostParticipant): number | null {
		if (!p.last_seen_at) return null;
		const seen = Date.parse(p.last_seen_at);
		if (!Number.isFinite(seen)) return null;
		const diff = nowTs - seen;
		if (diff <= INACTIVE_MS) return null;
		return Math.floor(diff / 1000);
	}

	function inactiveLabel(p: HostParticipant): string {
		const sec = inactiveSeconds(p);
		if (sec === null) return 'Inaktív';
		if (sec < 60) return `Inaktív ${sec} mp`;
		const min = Math.floor(sec / 60);
		if (min < 60) return `Inaktív ${min} perc`;
		return `Inaktív ${Math.floor(min / 60)} óra ${min % 60} perc`;
	}

	function askKick(p: HostParticipant, device: boolean) {
		actionError = '';
		kickReason = '';
		confirmKick = { id: p.id, nickname: p.nickname, device };
	}

	function cancelKick() {
		confirmKick = null;
		kickReason = '';
	}

	function kickTime(iso: string | null): string {
		if (!iso) return '';
		const d = new Date(iso);
		if (!Number.isFinite(d.getTime())) return '';
		return d.toLocaleTimeString('hu-HU', { hour: '2-digit', minute: '2-digit' });
	}

	async function doKick() {
		if (!confirmKick) return;
		const target = confirmKick;
		const reason = kickReason.trim().slice(0, 100);
		confirmKick = null;
		kickReason = '';
		await action('/sessions/kick.php', {
			participant_id: target.id,
			...(target.device ? { ban_device: true } : {}),
			...(reason !== '' ? { reason } : {})
		});
	}

	function askUnban(p: HostParticipant) {
		actionError = '';
		confirmUnban = { id: p.id, nickname: p.nickname };
	}

	function cancelUnban() {
		confirmUnban = null;
	}

	async function doUnban() {
		if (!confirmUnban) return;
		const target = confirmUnban;
		confirmUnban = null;
		await action('/sessions/unban.php', { participant_id: target.id });
	}

	async function copyLink() {
		try {
			await navigator.clipboard.writeText(joinUrl);
			copied = true;
			setTimeout(() => (copied = false), 1800);
		} catch {
			copied = false;
		}
	}

	const activeParticipants = $derived(
		hs ? hs.participants.filter((p) => !p.is_kicked) : []
	);

	const kickedParticipants = $derived(
		hs ? hs.participants.filter((p) => p.is_kicked) : []
	);

	// A listákban az inaktív játékosok elöl állnak (a ranglista sorrendje nem változik).
	const listedParticipants = $derived(
		[...activeParticipants].sort((a, b) => Number(isInactive(b)) - Number(isInactive(a)))
	);

	const leaderboard = $derived<LeaderboardEntry[]>(
		activeParticipants.slice(0, 10).map((p, i) => ({
			participant_id: p.id,
			rank: i + 1,
			nickname: p.nickname,
			avatar: p.avatar,
			score: p.score
		}))
	);

	const currentQuestion = $derived(
		hs && hs.session.status === 'active'
			? (hs.quiz.questions[hs.session.current_question_index] ?? null)
			: null
	);

	// Hoszt vezérelt játék: automatikus továbblépés, ha minden aktív játékos válaszolt,
	// vagy ha az aktuális kérdés ideje lejárt. 3 mp késleltetés, hogy látszódjon a visszajelzés.
	$effect(() => {
		const s = hs?.session;
		const q = currentQuestion;
		if (!hs || !s || s.status !== 'active' || s.mode !== 'live' || s.pace_type !== 'instructor') return;
		if (s.paused_at || s.revealed_at || busy) {
			cancelAutoNext();
			return;
		}
		if (!q || q.type === 'slide' || q.type === 'discussion_board') return;
		const idx = s.current_question_index ?? 0;
		if (autoNextFor === idx) return;
		const allAnswered = hs.stats.total > 0 && hs.stats.answered >= hs.stats.total;
		const startedMs = s.question_started_at ? Date.parse(s.question_started_at) : NaN;
		const expired = Number.isFinite(startedMs) && q.time_limit > 0 && nowTs - startedMs > q.time_limit * 1000;
		if (!allAnswered && !expired) {
			cancelAutoNext();
			return;
		}
		if (autoNextTimer) return;
		autoNextTimer = setTimeout(() => {
			autoNextTimer = undefined;
			autoNextFor = idx;
			void action('/sessions/next-question.php');
		}, 3000);
	});

	function formatViolationTime(iso: string | null | undefined): string {
		const d = iso ? new Date(iso) : new Date();
		if (Number.isNaN(d.getTime())) return '--:--:--';
		return d.toLocaleTimeString('hu-HU', { hour12: false });
	}

	function violationKindLabel(kind: string): string {
		if (kind === 'devtools') return 'megnyitotta a vizsgálati eszközt (fejlesztői eszközök)';
		return 'kilépett a teljes képernyőből';
	}

	function syncViolations(list: ParticipantViolation[]) {
		const maxId = list.reduce((m, v) => Math.max(m, v.id), 0);
		if (seenViolationId === 0) seenViolationId = maxId;
		const fresh = list.filter((v) => v.id > seenViolationId).sort((a, b) => a.id - b.id);
		if (fresh.length > 0) {
			seenViolationId = Math.max(seenViolationId, maxId);
			for (const v of fresh) {
				violationToasts = [
					...violationToasts,
					{
						id: v.id,
						text: `${v.nickname} ${violationKindLabel(v.kind)}`,
						time: formatViolationTime(v.occurred_at)
					}
				];
			}
		}
		violations = list;
	}

	function dismissViolation(id: number) {
		violationToasts = violationToasts.filter((t) => t.id !== id);
	}

	function countFor(index: number): number {
		if (!hs) return 0;
		return hs.stats.option_counts[String(index)] ?? 0;
	}

	function percentFor(index: number): number {
		if (!hs || hs.stats.answered === 0) return 0;
		return Math.round((countFor(index) / hs.stats.answered) * 100);
	}

	function isCorrectOption(index: number): boolean {
		if (!currentQuestion || currentQuestion.type === 'poll') return false;
		return currentQuestion.correct_answers.some((c) => typeof c === 'number' && c === index);
	}

	function itemLabel(it: unknown): string {
		if (typeof it === 'string') return it;
		if (it && typeof it === 'object' && 'text' in it) return String((it as { text: unknown }).text ?? '');
		return '';
	}

	function partAnswer(p: MultiPartQuestion): string {
		if (p.type === 'multiple_choice' || p.type === 'true_false') return p.options[Number(p.correct_answers?.[0])] ?? '?';
		if (p.type === 'multiple_select') return (p.correct_answers ?? []).map((c) => p.options[Number(c)] ?? '').join(', ');
		return (p.correct_answers ?? []).map(String).join(' / ');
	}
</script>

<svelte:head>
	<title>Hosztolás – kwiz.hu</title>
</svelte:head>

<svelte:window onkeydown={(e) => { if (e.key === 'Escape') { cancelKick(); cancelUnban(); } }} />

<div class="host-root relative min-h-screen overflow-x-clip text-white">
	{#if violationToasts.length > 0}
		<div class="fixed right-3 top-3 z-[80] flex w-[calc(100%-1.5rem)] max-w-sm flex-col gap-2">
			{#each violationToasts as t (t.id)}
				<div class="rounded-2xl border border-amber-400/50 bg-slate-950/95 px-4 py-3 text-sm text-white shadow-2xl" role="alert">
					<div class="flex items-start gap-2">
						<ShieldAlert size={18} class="mt-0.5 shrink-0 text-amber-300" />
						<div class="min-w-0 flex-1">
							<p class="font-bold text-amber-200">Szabályszegés · {t.time}</p>
							<p class="mt-0.5 text-xs text-amber-100">{t.text}</p>
						</div>
						<button type="button" class="shrink-0 px-2 text-white/70 hover:text-white" aria-label="Értesítés bezárása" onclick={() => dismissViolation(t.id)}>×</button>
					</div>
				</div>
			{/each}
		</div>
	{/if}
	<StartCountdown value={countdown} />
	{#if confirmUnban}
		<div
			class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/70 p-4"
			role="dialog"
			aria-modal="true"
			aria-label="Kitiltás feloldásának megerősítése"
			onclick={(e) => { if (e.target === e.currentTarget) cancelUnban(); }}
		>
			<div class="w-full max-w-sm rounded-2xl bg-slate-800 p-5 text-white shadow-2xl ring-1 ring-white/10">
				<p class="flex items-center gap-2 text-base font-bold">
					<Undo2 size={18} class="text-emerald-300" /> Kitiltás feloldása
				</p>
				<p class="mt-3 text-sm text-slate-200">
					Biztosan feloldod <b>{confirmUnban.nickname}</b> kitiltását?
				</p>
				<p class="mt-1 text-xs text-slate-400">
					A játékos újra beléphet a játékba.
				</p>
				<div class="mt-5 flex justify-end gap-2">
					<button
						type="button"
						class="rounded-xl bg-white/10 px-4 py-2 text-sm font-semibold text-white transition hover:bg-white/20"
						onclick={cancelUnban}
					>
						Mégse
					</button>
					<button
						type="button"
						class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-emerald-700 disabled:opacity-50"
						disabled={busy}
						onclick={doUnban}
					>
						<Undo2 size={15} /> Feloldás
					</button>
				</div>
			</div>
		</div>
	{/if}
	{#if confirmKick}
		<div
			class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/70 p-4"
			role="dialog"
			aria-modal="true"
			aria-label="Kitiltás megerősítése"
			onclick={(e) => { if (e.target === e.currentTarget) cancelKick(); }}
		>
			<div class="w-full max-w-sm rounded-2xl bg-slate-800 p-5 text-white shadow-2xl ring-1 ring-white/10">
				<p class="flex items-center gap-2 text-base font-bold">
					{#if confirmKick.device}
						<MonitorOff size={18} class="text-amber-300" /> Eszköz tiltása
					{:else}
						<UserX size={18} class="text-rose-300" /> Kitiltás
					{/if}
				</p>
				<p class="mt-3 text-sm text-slate-200">
					Biztosan kitiltod <b>{confirmKick.nickname}</b> játékost?
				</p>
				<p class="mt-1 text-xs text-slate-400">
					{#if confirmKick.device}
						A játékos kikerül a játékból, és erről az eszközről sem léphet vissza.
					{:else}
						A játékos kikerül a játékból. A nevét később a kitiltottak között feloldhatod.
					{/if}
				</p>
				<label class="mt-4 block">
					<span class="text-xs font-semibold text-slate-300">Ok (nem kötelező)</span>
					<select class="input mt-1 w-full" bind:value={kickReason}>
						<option value="">Nincs ok megadása</option>
						{#each KICK_REASONS as r (r)}
							<option value={r}>{r}</option>
						{/each}
					</select>
				</label>
				<div class="mt-5 flex justify-end gap-2">
					<button
						type="button"
						class="rounded-xl bg-white/10 px-4 py-2 text-sm font-semibold text-white transition hover:bg-white/20"
						onclick={cancelKick}
					>
						Mégse
					</button>
					<button
						type="button"
						class="inline-flex items-center gap-2 rounded-xl bg-rose-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-rose-700 disabled:opacity-50"
						disabled={busy}
						onclick={doKick}
					>
						{#if confirmKick.device}<MonitorOff size={15} />{:else}<UserX size={15} />{/if}
						Kitiltás
					</button>
				</div>
			</div>
		</div>
	{/if}
	<header class="border-b border-white/10 bg-slate-950/60">
		<div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-2 px-3 py-3 sm:gap-3 sm:px-4 sm:py-4">
			<div class="flex min-w-0 items-center gap-3">
				<a href="/dashboard" class="flex h-11 w-11 items-center justify-center rounded-xl bg-white/10 text-white transition hover:bg-white/20" aria-label="Vissza">
					<ArrowLeft size={18} />
				</a>
				<div class="min-w-0">
					<h1 class="truncate text-lg font-bold">{hs?.quiz.title ?? 'Munkamenet'}</h1>
					{#if hs}
						<p class="text-xs text-slate-400">
							{hs.session.mode === 'assigned' ? 'Kiadott munkamenet' : 'Élő játék'} ·
							{hs.session.pace_type === 'instructor' ? 'Hoszt vezérelt' : 'Játékos tempójú'} ·
							{hs.session.settings.game_style === 'test' ? 'Vizsga mód' : 'Klasszikus'}
						</p>
					{/if}
				</div>
			</div>
			<div class="flex items-center gap-2">
				{#if hs && hs.session.status !== 'finished'}
					<button
						type="button"
						class="inline-flex items-center gap-2 rounded-xl bg-rose-600 px-3 py-2 text-xs font-semibold text-white transition hover:bg-rose-700 disabled:opacity-50 sm:px-4 sm:text-sm"
						disabled={busy}
						onclick={() => action('/sessions/end.php')}
					>
						<Square size={15} /> Játék lezárása
					</button>
				{/if}
				{#if hs && hs.session.status === 'finished'}
					<a href={`/dashboard/reports/${hs.session.id}`} class="inline-flex items-center gap-2 rounded-xl bg-violet-500 px-3 py-2 text-xs font-semibold text-slate-950 transition hover:bg-violet-400 sm:px-4 sm:text-sm">
						<BarChart3 size={15} /> Riport megnyitása
					</a>
				{/if}
			</div>
		</div>
	</header>

	{#if !fatal}
		<ConnectionStatus lost={connectionLost} restored={connectionRestored} />
	{/if}

	<main class="mx-auto max-w-6xl px-3 py-6 sm:px-4 sm:py-8">
		{#if fatal}
			<div class="rounded-2xl border border-rose-500/30 bg-rose-500/10 p-5 text-center sm:p-8">
				<p class="text-rose-200">{fatal}</p>
				<a href="/dashboard" class="mt-4 inline-flex items-center gap-2 rounded-xl bg-white px-4 py-2 text-sm font-semibold text-slate-900">
					Vissza az irányítópultra
				</a>
			</div>
		{:else if loading || !hs}
			<div class="flex justify-center py-24 text-violet-400"><LoaderCircle class="animate-spin" size={36} /></div>
		{:else}
			{#if actionError}
				<p class="mb-4 rounded-xl bg-rose-500/20 px-4 py-3 text-sm text-rose-200">{actionError}</p>
			{/if}

			{#if violations.length > 0}
				<div class="mb-4 rounded-2xl border border-amber-400/40 bg-amber-400/10 p-3 text-sm">
					<p class="font-bold text-amber-200">Szabályszegések ({violations.length})</p>
					<ul class="mt-2 max-h-40 space-y-1 overflow-y-auto text-xs text-amber-100">
						{#each violations as v (v.id)}
							<li class="flex items-start gap-2">
								<span class="shrink-0 font-mono font-bold text-amber-300">{formatViolationTime(v.occurred_at)}</span>
								<span><b>{v.nickname}</b> {violationKindLabel(v.kind)}</span>
							</li>
						{/each}
					</ul>
				</div>
			{/if}

			<!-- VÁRAKOZÓ TEREM -->
			{#if hs.session.status === 'waiting'}
				<div class="grid grid-cols-1 gap-6 lg:grid-cols-5">
					<div class="space-y-6 lg:col-span-3">
						<div class="host-card host-card--light rounded-3xl bg-white p-4 text-center text-slate-900 shadow-xl sm:p-8">
							<p class="text-sm font-semibold uppercase tracking-wide text-slate-400">Belépőkód</p>
							<p class="mt-2 font-mono text-3xl font-extrabold tracking-[0.15em] text-violet-700 min-[400px]:text-5xl min-[400px]:tracking-[0.25em] sm:text-6xl">
								{hs.session.join_code}
							</p>

							<div class="mt-6 flex flex-col items-center gap-4 sm:flex-row sm:justify-center">
								{#if qrDataUrl}
									<img src={qrDataUrl} alt="QR kód a csatlakozási linkkel" decoding="async" class="h-40 w-40 rounded-xl border border-slate-200" />
								{/if}
								<div class="w-full max-w-xs text-left">
									<p class="label">Csatlakozási link</p>
									<div class="flex gap-2">
										<input class="input min-w-0 flex-1 !text-xs" readonly value={joinUrl} onfocus={(e) => e.currentTarget.select()} />
										<button type="button" class="btn-secondary !px-3" onclick={copyLink} aria-label="Link másolása">
											{#if copied}<Check size={16} class="text-emerald-600" />{:else}<Copy size={16} />{/if}
										</button>
									</div>
									<p class="mt-2 text-xs text-slate-500">A játékosok a <b>/join</b> oldalon a kóddal lépnek be.</p>
								</div>
							</div>

							<button
								type="button"
								class="btn-primary mt-8 w-full !min-h-14 !px-8 sm:w-auto sm:!text-lg"
								disabled={busy || activeParticipants.length === 0}
								onclick={() => action('/sessions/start.php')}
							>
								{#if busy}<LoaderCircle class="animate-spin" size={22} />{:else}<Play size={22} />{/if}
								Játék indítása
							</button>
							{#if activeParticipants.length === 0}
								<p class="mt-3 text-xs text-slate-400">Várj legalább egy csatlakozó játékosra.</p>
							{/if}
						</div>
					</div>

					<div class="lg:col-span-2">
						<div class="host-card rounded-3xl bg-white/5 p-4 ring-1 ring-white/10 sm:p-6">
							<h2 class="flex items-center gap-2 text-lg font-bold">
								<Users size={20} /> Játékosok ({activeParticipants.length})
							</h2>
							{#if activeParticipants.length === 0}
								<p class="mt-4 text-sm text-slate-400">Még senki nem csatlakozott. Oszd meg a kódot vagy a QR-t!</p>
							{:else}
								<ul class="mt-4 grid grid-cols-1 gap-2">
									{#each listedParticipants as p (p.id)}
										<li class="flex flex-wrap items-center gap-x-3 gap-y-2 rounded-xl px-3 py-2.5 {isInactive(p) ? 'bg-white/5 ring-1 ring-white/10' : 'bg-white/10'}">
											<PlayerAvatar avatar={p.avatar} size={36} headOnly class={isInactive(p) ? 'opacity-50 grayscale' : ''} />
											<span class="min-w-0 flex-1">
												<span class="block truncate font-semibold {isInactive(p) ? 'text-slate-400' : ''}">{p.nickname}</span>
												{#if p.class_label}<span class="mt-0.5 block text-[10px] font-semibold uppercase tracking-wide text-violet-200">{p.class_label}</span>{/if}
												{#if isInactive(p)}
													<span class="mt-0.5 flex items-center gap-1 text-[10px] font-semibold uppercase tracking-wide text-slate-400" title="A játékos régóta nem adott életjelet">
														<Clock size={10} /> {inactiveLabel(p)}
													</span>
												{/if}
											</span>
											<span class="flex shrink-0 flex-wrap items-center gap-1.5">
												<button
													type="button"
													class="flex items-center gap-1.5 rounded-lg bg-rose-500/20 px-2 py-1.5 text-xs font-semibold text-rose-200 transition hover:bg-rose-500/40 hover:text-white disabled:opacity-50 sm:px-2.5"
													disabled={busy}
													onclick={() => askKick(p, false)}
													title="Kitiltás név szerint"
													aria-label={`${p.nickname} kitiltása`}
												>
													<UserX size={14} /> <span class="hidden sm:inline">Kitiltás</span>
												</button>
												<button
													type="button"
													class="flex items-center gap-1.5 rounded-lg bg-amber-500/20 px-2 py-1.5 text-xs font-semibold text-amber-200 transition hover:bg-amber-500/40 hover:text-white disabled:opacity-50 sm:px-2.5"
													disabled={busy}
													onclick={() => askKick(p, true)}
													title="Eszköz tiltása ebből a játékból"
													aria-label={`${p.nickname} eszközének tiltása`}
												>
													<MonitorOff size={14} /> <span class="hidden sm:inline">Eszköz tiltása</span>
												</button>
											</span>
										</li>
									{/each}
								</ul>
							{/if}
							{#if kickedParticipants.length > 0}
								<div class="mt-4 rounded-2xl border border-rose-500/30 bg-rose-500/10 p-3">
									<p class="flex items-center gap-1.5 text-xs font-bold uppercase tracking-wide text-rose-200">
										<UserX size={14} /> Kitiltott játékosok ({kickedParticipants.length})
									</p>
									<ul class="mt-2 flex flex-wrap gap-2">
										{#each kickedParticipants as p (p.id)}
											<li class="flex max-w-full flex-wrap items-center gap-2 rounded-xl bg-rose-500/15 px-2.5 py-1.5 text-xs text-rose-100 ring-1 ring-rose-400/25">
												<PlayerAvatar avatar={p.avatar} size={24} headOnly class="opacity-60 grayscale" />
												<span class="min-w-0">
													<span class="block font-semibold line-through decoration-rose-300/80 decoration-2">{p.nickname}</span>
													{#if p.kicked_at || p.kick_reason}
														<span class="mt-0.5 block break-words text-[10px] text-rose-200/90">
															{#if p.kicked_at}kitiltva {kickTime(p.kicked_at)}-kor{/if}{#if p.kick_reason}{#if p.kicked_at}{' · '}{/if}{p.kick_reason}{/if}
														</span>
													{/if}
												</span>
												<button
													type="button"
													class="flex items-center gap-1 rounded-lg bg-emerald-500/20 px-2 py-1 text-[11px] font-semibold text-emerald-200 transition hover:bg-emerald-500/40 hover:text-white disabled:opacity-50"
													disabled={busy}
													onclick={() => askUnban(p)}
													title="Kitiltás feloldása"
													aria-label={`${p.nickname} kitiltásának feloldása`}
												>
													<Undo2 size={12} /> Feloldás
												</button>
											</li>
										{/each}
									</ul>
								</div>
							{/if}
						</div>
					</div>
				</div>

			<!-- AKTÍV JÁTÉK -->
			{:else if hs.session.status === 'active'}
				{#if hs.session.mode === 'assigned'}
					<div class="host-card mb-6 rounded-3xl bg-white/5 p-4 ring-1 ring-white/10 sm:p-5">
						<div class="flex flex-wrap items-center justify-between gap-4">
							<div class="min-w-0 flex-1">
								<h2 class="text-base font-bold">Megosztható link a résztvevőknek</h2>
								<p class="mt-1 text-xs text-slate-400">
									A linket megnyitva a játékosok név és avatar megadása után kitölthetik a kvízt.
									{#if hs.session.opens_at}
										Kitölthető: {new Date(hs.session.opens_at).toLocaleString('hu-HU')}{#if hs.session.expires_at} – {new Date(hs.session.expires_at).toLocaleString('hu-HU')}{/if}.
									{:else if hs.session.expires_at}
										Határidő: {new Date(hs.session.expires_at).toLocaleString('hu-HU')}.
									{/if}
									{#if (hs.session.settings?.retry_count ?? 0) > 0}
										Újrapróbálkozás: {hs.session.settings.retry_count}.
									{/if}
								</p>
								<div class="mt-3 flex flex-wrap items-center gap-2">
									<input class="input w-full min-w-0 !text-xs sm:w-auto sm:max-w-md sm:flex-1" readonly value={joinUrl} onfocus={(e) => e.currentTarget.select()} aria-label="Megosztható link" />
									<button type="button" class="btn-secondary !px-3 !py-2 !text-xs" onclick={copyLink} aria-label="Link másolása">
										{#if copied}<Check size={15} class="text-emerald-600" /> Másolva{:else}<Copy size={15} /> Link másolása{/if}
									</button>
									<button type="button" class="btn-secondary !px-3 !py-2 !text-xs" onclick={() => (mailingOpen = true)}>
										<Mail size={15} /> E-mail küldése
									</button>
								</div>
							</div>
							{#if qrDataUrl}
								<img src={qrDataUrl} alt="QR kód a megosztható linkkel" decoding="async" class="h-28 w-28 rounded-xl bg-white p-1.5" />
							{/if}
						</div>
					</div>
				{/if}
				<div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
					<div class="space-y-5 lg:col-span-2">
						{#if currentQuestion}
							<div class="rounded-3xl bg-white p-4 text-slate-900 shadow-xl sm:p-8">
								<div class="flex flex-wrap items-center justify-between gap-2">
									<span class="flex flex-wrap items-center gap-2">
										<span class="rounded-full bg-violet-100 px-3 py-1 text-xs font-bold text-violet-700">
											Kérdés {(hs.session.current_question_index ?? 0) + 1} / {hs.quiz.questions.length}
										</span>
										{#if hs.session.revealed_at}
											<span class="rounded-full bg-emerald-100 px-3 py-1 text-xs font-bold text-emerald-700">Helyes válasz felfedve</span>
										{:else if hs.session.paused_at}
											<span class="rounded-full bg-amber-100 px-3 py-1 text-xs font-bold text-amber-700">Szüneteltetve</span>
										{/if}
									</span>
									{#if currentQuestion.type !== 'slide' && currentQuestion.type !== 'discussion_board'}
										<span class="flex items-center gap-3 text-xs text-slate-500">
											<span class="flex items-center gap-1"><Clock size={13} /> {currentQuestion.time_limit} mp</span>
											<span class="flex items-center gap-1"><Users size={13} /> {hs.stats.answered} / {hs.stats.total} válaszolt</span>
										</span>
									{/if}
								</div>

								<h2 class="mt-4 break-words text-2xl font-extrabold leading-snug tracking-[-0.015em] sm:text-4xl"><RichText text={currentQuestion.question_text} /></h2>
								{#if currentQuestion.media_url}
									{#if /\.(mp4|webm|ogg)(\?.*)?$/i.test(currentQuestion.media_url) || currentQuestion.media_url.includes('/video/')}
										<video controls src={currentQuestion.media_url} class="mt-4 max-h-72 w-full rounded-xl bg-black"><track kind="captions" /></video>
									{:else}
										<QuestionImage src={currentQuestion.media_url} alt="Kérdés képe" style={currentQuestion.metadata?.media_style} size="md" priority class="mt-4" />
									{/if}
								{/if}

								{#if isOptionType(currentQuestion.type)}
									<div class="mt-6 space-y-3">
										{#each currentQuestion.options as option, i}
											<div class="rounded-2xl border-2 p-3 sm:p-4 {isCorrectOption(i) ? 'border-emerald-400 bg-emerald-50' : currentQuestion.type !== 'poll' ? 'border-rose-200 bg-rose-50/40' : 'border-slate-200'}">
												<div class="flex items-center justify-between gap-3">
													<div class="flex min-w-0 items-center gap-3">
														<span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-sm font-bold {['bg-rose-500', 'bg-sky-500', 'bg-amber-500', 'bg-emerald-500', 'bg-violet-500', 'bg-pink-500'][i % 6]} text-white">
															{i + 1}
														</span>
														<RichText text={option} class="min-w-0 break-words font-semibold text-slate-800" />
														{#if isCorrectOption(i)}<Check size={18} class="shrink-0 text-emerald-600" />{/if}
													</div>
													<span class="shrink-0 text-sm font-bold text-slate-600">{currentQuestion.type === 'poll' ? `${countFor(i)} szavazat` : `${countFor(i)} db`}</span>
												</div>
												<div class="mt-2 h-2 overflow-hidden rounded-full bg-white">
													<div class="h-full rounded-full bg-violet-500 transition-all duration-500" style="width: {percentFor(i)}%"></div>
												</div>
											</div>
										{/each}
									</div>
								{:else if currentQuestion.type === 'fill_in_the_blank'}
									<div class="mt-6 rounded-2xl border border-emerald-200 bg-emerald-50 p-4">
										<p class="text-xs font-bold uppercase tracking-wide text-emerald-700">Elfogadott helyes válaszok</p>
										<div class="mt-1 text-lg font-bold text-emerald-800"><RichText text={currentQuestion.correct_answers.map(String).join(' / ')} /></div>
									</div>
								{:else if currentQuestion.type === 'reorder'}
									<div class="mt-6 rounded-2xl border border-emerald-200 bg-emerald-50 p-4">
										<p class="text-xs font-bold uppercase tracking-wide text-emerald-700">Helyes sorrend</p>
										<ol class="mt-2 list-decimal space-y-1 pl-5 text-lg font-bold text-emerald-800">
											{#each currentQuestion.options as item}<li><RichText text={item} /></li>{/each}
										</ol>
									</div>
								{:else if currentQuestion.type === 'match'}
									<div class="mt-6 rounded-2xl border border-emerald-200 bg-emerald-50 p-4">
										<p class="text-xs font-bold uppercase tracking-wide text-emerald-700">Helyes párosítások</p>
										<ul class="mt-2 space-y-1 text-emerald-800">
											{#each (Array.isArray(currentQuestion.metadata?.pairs) ? currentQuestion.metadata.pairs : []) as pair}
												<li class="font-semibold"><RichText text={pair.left} /> → <RichText text={pair.right} /></li>
											{/each}
										</ul>
									</div>
								{:else if currentQuestion.type === 'drag_and_drop'}
									<div class="mt-6 rounded-2xl border border-emerald-200 bg-emerald-50 p-4">
										<p class="text-xs font-bold uppercase tracking-wide text-emerald-700">Megoldás</p>
										<div class="mt-1 text-lg font-bold text-emerald-800"><RichText text={String(currentQuestion.metadata?.template ?? '')} /></div>
										<ol class="mt-2 list-decimal space-y-1 pl-5 text-emerald-800">
											{#each (Array.isArray(currentQuestion.metadata?.blanks) ? currentQuestion.metadata.blanks : []) as b}
												<li class="font-semibold">{Array.isArray(b) ? b.join(' / ') : b}</li>
											{/each}
										</ol>
									</div>
								{:else if currentQuestion.type === 'hotspot'}
									<div class="relative mt-6 overflow-hidden rounded-2xl border border-slate-200 bg-slate-50">
										<img src={String(currentQuestion.metadata?.image_url ?? currentQuestion.media_url ?? '')} alt="Hotspot kép" class="block w-full" decoding="async" fetchpriority="high" />
										{#if currentQuestion.metadata?.target_zone}
											{@const z = currentQuestion.metadata.target_zone}
											<span
												class="pointer-events-none absolute -translate-x-1/2 -translate-y-1/2 rounded-full border-4 border-emerald-500 bg-emerald-500/25"
												style="left: {z.x}%; top: {z.y}%; width: {z.radius * 2}%; aspect-ratio: 1;"
											></span>
										{/if}
									</div>
								{:else if currentQuestion.type === 'hot_text'}
									<div class="mt-6 flex flex-wrap gap-2 rounded-2xl border border-emerald-200 bg-emerald-50 p-4">
										{#each currentQuestion.options as option, i}
											{@const ok = currentQuestion.correct_answers.some((c) => Number(c) === i)}
											<span class="rounded-xl border-2 px-3 py-1.5 text-sm font-semibold {ok ? 'border-emerald-500 bg-emerald-500 text-white' : 'border-slate-200 bg-white text-slate-500'}"><RichText text={option} /></span>
										{/each}
									</div>
								{:else if currentQuestion.type === 'math_response'}
									<div class="mt-6 rounded-2xl border border-emerald-200 bg-emerald-50 p-4">
										<p class="text-xs font-bold uppercase tracking-wide text-emerald-700">Elfogadott helyes válaszok</p>
										<div class="mt-1 text-lg font-bold text-emerald-800"><RichText text={currentQuestion.correct_answers.map(String).join(' / ')} /></div>
									</div>
								{:else if currentQuestion.type === 'graphing'}
									<div class="mt-6 rounded-2xl border border-emerald-200 bg-emerald-50 p-4">
										<p class="text-xs font-bold uppercase tracking-wide text-emerald-700">Helyes pontok</p>
										<p class="mt-1 text-lg font-bold text-emerald-800">
											{(Array.isArray(currentQuestion.metadata?.correct_points) ? currentQuestion.metadata.correct_points : []).map((p) => `(${p.x}; ${p.y})`).join(', ')}
										</p>
									</div>
								{:else if currentQuestion.type === 'categorize'}
									{@const cgroups = Array.isArray(currentQuestion.metadata?.groups) ? currentQuestion.metadata.groups : []}
									{@const citems = Array.isArray(currentQuestion.metadata?.items) ? currentQuestion.metadata.items : []}
									<div class="mt-6 rounded-2xl border border-emerald-200 bg-emerald-50 p-4">
										<p class="text-xs font-bold uppercase tracking-wide text-emerald-700">Helyes csoportosítás</p>
										<ul class="mt-2 space-y-1 text-emerald-800">
											{#each cgroups as g, gi}
												<li class="font-semibold">{g}: <span class="font-normal">{citems.filter((_, ii) => Number(currentQuestion.correct_answers[ii]) === gi).map(itemLabel).join(', ')}</span></li>
											{/each}
										</ul>
									</div>
								{:else if currentQuestion.type === 'drop_down'}
									<div class="mt-6 rounded-2xl border border-emerald-200 bg-emerald-50 p-4">
										<p class="text-xs font-bold uppercase tracking-wide text-emerald-700">Megoldás</p>
										<div class="mt-1 text-lg font-bold text-emerald-800"><RichText text={String(currentQuestion.metadata?.template ?? '')} /></div>
										<ol class="mt-2 list-decimal space-y-1 pl-5 text-emerald-800">
											{#each (Array.isArray(currentQuestion.metadata?.dropdown_blanks) ? currentQuestion.metadata.dropdown_blanks : []) as b}
												<li class="font-semibold">{Array.isArray(b.accepted) ? b.accepted.join(' / ') : ''}</li>
											{/each}
										</ol>
									</div>
								{:else if currentQuestion.type === 'labeling'}
									<div class="relative mt-6 overflow-hidden rounded-2xl border border-slate-200 bg-slate-50">
										<img src={String(currentQuestion.metadata?.image_url ?? currentQuestion.media_url ?? '')} alt="Feliratozandó kép" class="block w-full" decoding="async" fetchpriority="high" />
										{#each (Array.isArray(currentQuestion.metadata?.labels) ? currentQuestion.metadata.labels : []) as label, li}
											<span class="absolute -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-emerald-600 bg-emerald-500 px-2 py-1 text-xs font-bold text-white shadow" style="left: {label.x}%; top: {label.y}%;">{li + 1}. <RichText text={String(label.text ?? '')} /></span>
										{/each}
									</div>
								{:else if currentQuestion.type === 'discussion_board'}
									<div class="mt-6 rounded-2xl border border-violet-200 bg-violet-50 p-4 text-sm text-slate-700">
										<p class="font-bold text-violet-700">Beszélgetőtábla</p>
										<p class="mt-1">A játékosok bejegyzéseket írnak, lájkolhatnak és hozzászólhatnak. Automatikus pontozás nincs.</p>
									</div>
								{:else if currentQuestion.type === 'multi_part'}
									{@const mpParts = Array.isArray(currentQuestion.metadata?.parts) ? (currentQuestion.metadata.parts as MultiPartQuestion[]) : []}
									<div class="mt-6 rounded-2xl border border-emerald-200 bg-emerald-50 p-4">
										<p class="text-xs font-bold uppercase tracking-wide text-emerald-700">Részek és helyes válaszok</p>
										<ol class="mt-2 space-y-2 text-emerald-800">
											{#each mpParts as part, pi}
												<li><span class="font-bold">{String.fromCharCode(65 + pi)}.</span> <RichText text={part.question_text} /> <span class="font-semibold">→ <RichText text={partAnswer(part)} /></span></li>
											{/each}
										</ol>
									</div>
								{:else if currentQuestion.type === 'slide'}
									<div class="mt-6 rounded-2xl border border-violet-200 bg-violet-50 p-4">
										<p class="text-xs font-bold uppercase tracking-wide text-violet-700">Információs dia</p>
										<div class="mt-1 text-slate-700"><RichText text={currentQuestion.explanation ?? ''} /></div>
									</div>
								{:else}
									<div class="mt-6 rounded-2xl border border-violet-200 bg-violet-50 p-4 text-sm text-slate-700">
										<p class="font-bold text-violet-700">
											{currentQuestion.type === 'open_ended' ? 'Nyitott kérdés' : 'Rajzolós válasz'}
										</p>
										<p class="mt-1">Automatikus pontozás nincs. A válaszok a riportban pontozhatók kézzel.</p>
									</div>
								{/if}

								{#if currentQuestion.type === 'poll'}
									<p class="mt-4 text-xs text-slate-500">Szavazás: nincs helyes válasz, a pontszám 0.</p>
								{/if}
							</div>

							<div class="flex flex-wrap items-center gap-3">
								{#if hs.session.mode === 'live' && !hs.session.revealed_at}
									{#if hs.session.paused_at}
										<button
											type="button"
											class="inline-flex items-center gap-2 rounded-xl bg-amber-500 px-4 py-2.5 text-sm font-bold text-slate-900 shadow-lg transition hover:bg-amber-400 disabled:opacity-50 sm:px-6 sm:py-3 sm:text-base"
											disabled={busy}
											onclick={() => action('/sessions/resume.php')}
										>
											{#if busy}<LoaderCircle class="animate-spin" size={18} />{:else}<Play size={18} />{/if}
											Folytatás
										</button>
									{:else}
										<button
											type="button"
											class="inline-flex items-center gap-2 rounded-xl bg-white/10 px-4 py-2.5 text-sm font-bold text-white shadow-lg transition hover:bg-white/20 disabled:opacity-50 sm:px-6 sm:py-3 sm:text-base"
											disabled={busy}
											onclick={() => action('/sessions/pause.php')}
										>
											{#if busy}<LoaderCircle class="animate-spin" size={18} />{:else}<Pause size={18} />{/if}
											Szüneteltetés
										</button>
									{/if}
								{/if}
								{#if hs.session.mode === 'live' && hs.session.pace_type === 'instructor' && isRevealableType(currentQuestion.type)}
									<button
										type="button"
										class="inline-flex min-h-12 items-center gap-2 rounded-[14px] border-2 border-slate-900 bg-violet-500 px-4 py-2.5 text-sm font-bold text-slate-900 shadow-[0_4px_0_var(--ink)] transition hover:bg-violet-400 disabled:opacity-50 sm:px-6 sm:py-3 sm:text-base"
										disabled={busy || !!hs.session.revealed_at}
										onclick={() => action('/sessions/reveal.php')}
									>
										{#if busy}<LoaderCircle class="animate-spin" size={18} />{:else}<Eye size={18} />{/if}
										{hs.session.revealed_at ? 'Helyes válasz felfedve' : 'Helyes válasz felfedése'}
									</button>
								{/if}
								{#if hs.session.pace_type === 'instructor'}
									<button
										type="button"
										class="inline-flex min-h-12 items-center gap-2 rounded-[14px] border-2 border-white/40 bg-white/10 px-4 py-2.5 text-sm font-bold text-white transition hover:bg-white/20 disabled:opacity-50 sm:px-6 sm:py-3 sm:text-base"
										disabled={busy}
										onclick={() => action('/sessions/next-question.php')}
									>
										{#if busy}<LoaderCircle class="animate-spin" size={18} />{:else}<SkipForward size={18} />{/if}
										{hs.session.current_question_index + 1 >= hs.quiz.questions.length ? 'Befejezés' : hs.session.revealed_at ? 'Következő kérdés' : currentQuestion.type === 'slide' ? 'Tovább' : 'Kérdés átugrása'}
									</button>
								{/if}
							</div>
							<p class="text-sm text-slate-400">
								{#if currentQuestion.type === 'slide'}
									Ez egy információs dia. A játékosok nem válaszolnak rá, lépj tovább a következő kérdésre.
								{:else if hs.session.revealed_at}
									A helyes válasz látható a játékosoknak. Lépj tovább a következő kérdésre.
								{:else if hs.session.paused_at}
									Az időzítő áll. A játékosok most nem válaszolhatnak.
								{:else if hs.session.pace_type === 'instructor'}
									A játékosok most a kérdésre válaszolnak. Továbblépésnél mindenki a következő kérdést látja.
								{:else}
									A játékosok a saját tempójukban haladnak. A játékot a „Játék lezárása” gombbal fejezheted be.
								{/if}
							</p>
						{:else}
							<div class="host-card rounded-3xl bg-white/5 p-5 text-center ring-1 ring-white/10 sm:p-10">
								<p class="text-lg font-semibold">Minden kérdés elhangzott.</p>
								<p class="mt-1 text-sm text-slate-400">Zárd le a játékot a jobb felső gombbal, vagy lépj tovább.</p>
							</div>
						{/if}
					</div>

					<div class="space-y-5">
						<div class="host-card rounded-3xl bg-white/5 p-4 ring-1 ring-white/10 sm:p-6">
							<Leaderboard entries={leaderboard} title="Élő ranglista" />
						</div>
						<div class="host-card rounded-3xl bg-white/5 p-4 ring-1 ring-white/10 sm:p-6">
							<h3 class="mb-3 text-sm font-bold uppercase tracking-wide text-slate-400">Játékosok ({activeParticipants.length})</h3>
							{#if activeParticipants.length === 0}
								<p class="text-sm text-slate-400">Még nincs játékos.</p>
							{:else}
								<ul class="space-y-2">
									{#each listedParticipants as p (p.id)}
										<li class="flex items-center gap-2 rounded-xl bg-white/5 px-3 py-2 text-sm">
											<PlayerAvatar avatar={p.avatar} size={28} headOnly class={isInactive(p) ? 'opacity-50 grayscale' : ''} />
											<span class="min-w-0 flex-1">
												<span class="block truncate font-medium {isInactive(p) ? 'text-slate-400' : ''}">{p.nickname}</span>
												{#if p.class_label}<span class="mt-0.5 block text-[10px] font-semibold uppercase tracking-wide text-violet-200">{p.class_label}</span>{/if}
												{#if isInactive(p)}
													<span class="flex items-center gap-1 text-[9px] font-semibold uppercase tracking-wide text-slate-400" title="A játékos régóta nem adott életjelet">
														<Clock size={9} /> {inactiveLabel(p)}
													</span>
												{/if}
											</span>
											<span class="tabular-nums font-bold text-violet-300">{p.score}</span>
											{#if hs.session.pace_type !== 'instructor'}
												<span class="rounded-full bg-white/10 px-2 py-0.5 text-[11px] text-slate-300">
													{Math.min(p.current_question_index, hs.quiz.questions.length)}/{hs.quiz.questions.length}
												</span>
											{/if}
											<button
												type="button"
												class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg text-slate-300 transition hover:bg-rose-500/40 hover:text-white disabled:opacity-50"
												disabled={busy}
												onclick={() => askKick(p, false)}
												title="Kitiltás név szerint"
												aria-label={`${p.nickname} kitiltása`}
											>
												<UserX size={15} />
											</button>
											<button
												type="button"
												class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg text-amber-300 transition hover:bg-amber-500/40 hover:text-white disabled:opacity-50"
												disabled={busy}
												onclick={() => askKick(p, true)}
												title="Eszköz tiltása ebből a játékból"
												aria-label={`${p.nickname} eszközének tiltása`}
											>
												<MonitorOff size={15} />
											</button>
										</li>
									{/each}
								</ul>
							{/if}
							{#if kickedParticipants.length > 0}
								<div class="mt-3 rounded-2xl border border-rose-500/30 bg-rose-500/10 p-3">
									<p class="flex items-center gap-1.5 text-xs font-bold uppercase tracking-wide text-rose-200">
										<UserX size={14} /> Kitiltott játékosok ({kickedParticipants.length})
									</p>
									<ul class="mt-2 flex flex-wrap gap-2">
										{#each kickedParticipants as p (p.id)}
											<li class="flex max-w-full flex-wrap items-center gap-2 rounded-xl bg-rose-500/15 px-2.5 py-1.5 text-xs text-rose-100 ring-1 ring-rose-400/25">
												<PlayerAvatar avatar={p.avatar} size={24} headOnly class="opacity-60 grayscale" />
												<span class="min-w-0">
													<span class="block font-semibold line-through decoration-rose-300/80 decoration-2">{p.nickname}</span>
													{#if p.kicked_at || p.kick_reason}
														<span class="mt-0.5 block break-words text-[10px] text-rose-200/90">
															{#if p.kicked_at}kitiltva {kickTime(p.kicked_at)}-kor{/if}{#if p.kick_reason}{#if p.kicked_at}{' · '}{/if}{p.kick_reason}{/if}
														</span>
													{/if}
												</span>
												<button
													type="button"
													class="flex items-center gap-1 rounded-lg bg-emerald-500/20 px-2 py-1 text-[11px] font-semibold text-emerald-200 transition hover:bg-emerald-500/40 hover:text-white disabled:opacity-50"
													disabled={busy}
													onclick={() => askUnban(p)}
													title="Kitiltás feloldása"
													aria-label={`${p.nickname} kitiltásának feloldása`}
												>
													<Undo2 size={12} /> Feloldás
												</button>
											</li>
										{/each}
									</ul>
								</div>
							{/if}
						</div>
					</div>
				</div>

			<!-- BEFEJEZETT -->
			{:else}
				<div class="host-card rounded-3xl bg-white/5 p-5 text-center ring-1 ring-white/10 sm:p-8">
					<Trophy class="mx-auto text-amber-400" size={48} />
					<h2 class="mt-3 text-2xl font-extrabold sm:text-3xl">Vége a játéknak!</h2>
					<p class="mt-1 text-slate-400">Íme a legjobb {Math.min(3, activeParticipants.length)} játékos:</p>

					{#if activeParticipants.length > 0}
						<div class="mt-6 flex flex-wrap justify-center gap-3">
							{#each activeParticipants.slice(0, 3) as p, i}
								<div class="w-full rounded-2xl bg-white/10 p-5 sm:w-56">
									<p class="text-3xl">{['🥇', '🥈', '🥉'][i]}</p>
									<div class="mt-2 flex justify-center"><PlayerAvatar avatar={p.avatar} size={64} headOnly /></div>
									<p class="mt-1 truncate font-bold">{p.nickname}</p>
									<p class="text-violet-300 font-semibold">{p.score} pont</p>
								</div>
							{/each}
						</div>
					{:else}
						<p class="mt-6 text-slate-400">Nem indult játék.</p>
					{/if}

					<div class="mt-8 flex flex-wrap justify-center gap-3">
						<a href={`/dashboard/reports/${hs.session.id}`} class="inline-flex items-center gap-2 rounded-xl bg-violet-500 px-4 py-2.5 text-sm font-semibold text-slate-950 transition hover:bg-violet-400 sm:px-6 sm:py-3 sm:text-base">
							<BarChart3 size={18} /> Részletes riport
						</a>
						<a href="/dashboard" class="inline-flex items-center gap-2 rounded-xl bg-white/10 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-white/20 sm:px-6 sm:py-3 sm:text-base">
							Vissza az irányítópultra
						</a>
					</div>
				</div>
			{/if}
		{/if}
	</main>
	{#if mailingOpen && hs}
		<SendHomeworkModal session={hs.session} quizTitle={hs.quiz.title} onclose={() => (mailingOpen = false)} />
	{/if}
</div>
