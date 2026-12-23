<script lang="ts">
	import { onMount, onDestroy, untrack } from 'svelte';
	import { goto } from '$app/navigation';
	import { page } from '$app/state';
	import { api, apiUpload, ApiError, SSE_BASE } from '$lib/api';
	import { getParticipantToken, clearParticipantToken } from '$lib/participant';
	import PlayerAvatar from '$components/PlayerAvatar.svelte';
	import PowerBar from '$components/PowerBar.svelte';
	import QuestionLoader from '$components/QuestionLoader.svelte';
	import StartCountdown from '$components/StartCountdown.svelte';
	import RichText from '$components/RichText.svelte';
	import QuestionImage from '$components/QuestionImage.svelte';
	import { POWERUP_LABELS, POWERUP_DESCRIPTIONS } from '$lib/types';
	import type { AnswerFeedback, AnswerValue, BonusNotice, BonusState, DiscussionBoard, MultiPartQuestion, PlayState, QuestionType, QuestionMetadata } from '$lib/types';
	import BonusBar from '$components/BonusBar.svelte';
	import { isManualType, isOptionType, isRevealableType } from '$lib/questions';
	import {
		LoaderCircle,
		Check,
		X,
		Clock,
		Trophy,
		Send,
		ArrowRight,
		Flame,
		Zap,
		DoorOpen,
		Hourglass,
		Pause,
		Eye,
		Mic,
		Video,
		Eraser,
		ThumbsUp,
		MessageCircle,
		Shield,
		ShieldCheck,
		Gift,
		ShieldAlert,
		RotateCcw
	} from 'lucide-svelte';

	const sessionId = page.params.sessionId ?? '';
	const optionLetters = ['A', 'B', 'C', 'D', 'E', 'F'];

	let token = $state('');
	let game = $state<PlayState | null>(null);
	let loading = $state(true);
	let fatal = $state('');
	let kicked = $state(false);
	let error = $state('');
	let countdown = $state<number | null>(null);
	let countdownTimer: ReturnType<typeof setInterval> | undefined;
	let countdownShownFor = -1;

	// Válasz UI
	let selectedSingle = $state<number | null>(null);
	let selectedMulti = $state<number[]>([]);
	let fillText = $state('');
	let openText = $state('');
	let selectedMatch = $state<string[]>([]);
	let reorderOrder = $state<number[]>([]);
	let dndSelections = $state<string[]>([]);
	let activeChip = $state<string | null>(null);
	let dragReorderIndex = $state<number | null>(null);
	let hotspotPick = $state<{ x: number; y: number } | null>(null);
	let hasDrawn = $state(false);
	let canvasEl = $state<HTMLCanvasElement | null>(null);
	let drawing = false;
	let lastPoint = { x: 0, y: 0 };
	let recording = $state(false);
	let recordSec = $state(0);
	let recordedBlob = $state<Blob | null>(null);
	let recordedPreviewUrl = $state('');
	let recordError = $state('');
	let recorder: MediaRecorder | null = null;
	let recordChunks: BlobPart[] = [];
	let recordTimer: ReturnType<typeof setInterval> | undefined;
	let mediaStream: MediaStream | null = null;
	let submitting = $state(false);
	let answerError = $state('');

	// Visszajelzés a saját válaszról
	let feedback = $state<AnswerFeedback | null>(null);
	// A megválaszolt kérdés pillanatképe (a visszajelzés a saját opcióit használja)
	let answeredQuestion = $state<{ type: QuestionType; options: string[]; question_text: string; metadata: QuestionMetadata } | null>(null);

	// Új prémium típusok állapota
	let mathText = $state('');
	let graphPoints = $state<{ x: number; y: number }[]>([]);
	let catAssign = $state<number[]>([]);
	let activeCatItem = $state<number | null>(null);
	let ddChoice = $state<string[]>([]);
	let labelAssign = $state<string[]>([]);
	let activeLabel = $state<string | null>(null);
	let board = $state<DiscussionBoard | null>(null);
	let boardPost = $state('');
	let boardComment = $state<Record<number, string>>({});
	let boardBusy = $state(false);
	let boardError = $state('');
	let mpSingle = $state<number[]>([]);
	let mpMulti = $state<number[][]>([]);
	let mpText = $state<string[]>([]);

	// Bónuszok (strike / pajzs) és a régi 50-50 állapot
	let hiddenOptions = $state<number[]>([]);
	let doubleActive = $state(false);
	let bonusBusy = $state(false);
	let bonusError = $state('');
	let bonusResult = $state<{ title: string; lines: string[] } | null>(null);
	let noticeSeen = '';
	let noticeToast = $state<BonusNotice | null>(null);
	let noticeTimer: ReturnType<typeof setTimeout> | undefined;

	// Szuper képességek és a következő kérdésre váró töltő képernyő
	let powerBusy = $state(false);
	let powerError = $state('');
	let powerMessage = $state('');
	let powerTimer: ReturnType<typeof setTimeout> | undefined;
	let waitingNext = $state(false);

	// Időzítő
	let now = $state(Date.now());
	let deadline = $state(0);
	let currentQuestionId = $state<number | null>(null);
	let timedOutFor = $state<number | null>(null);
	let armed = $state(true);
	let paused = $state(false);
	let pausedRemainingMs = $state(0);

	let pollTimer: ReturnType<typeof setTimeout> | undefined;
	let tickTimer: ReturnType<typeof setInterval> | undefined;
	let destroyed = false;

	// Teljes képernyő és vizsgálat elleni védelem
	let playRoot: HTMLDivElement | null = $state(null);
	let guardKind = $state<'fullscreen_exit' | 'devtools' | 'need_fullscreen' | null>(null);
	let guardFrozenRemaining = $state(0);
	let guardReported = false;
	let guardWasBlocked = false;
	let guardHeartbeat: ReturnType<typeof setInterval> | undefined;
	let guardObserver: MutationObserver | null = null;
	let guardStyleEl: HTMLStyleElement | null = null;
	const fsSupported = typeof document !== 'undefined' && typeof document.documentElement.requestFullscreen === 'function';
	const GUARD_STYLE_ID = 'kwiz-player-guard';
	const GUARD_CSS =
		'.play-root, .play-root * { -webkit-user-select: none !important; user-select: none !important; -webkit-touch-callout: none !important; } .play-root input, .play-root textarea { -webkit-user-select: text !important; user-select: text !important; } .play-root img { -webkit-user-drag: none; }';

	// Valós idejű frissítés SSE-vel, lassított polling biztonsági hálóval
	let sse: EventSource | null = null;
	let sseConnected = $state(false);
	let refreshScheduled = false;

	const question = $derived(game?.question ?? null);
	const baseRemainingMs = $derived(paused ? pausedRemainingMs : Math.max(0, deadline - now));
	const remainingMs = $derived(guardKind !== null ? guardFrozenRemaining : baseRemainingMs);

	// Szabályszegéskor a játékos időzítője megáll, amíg vissza nem tér a teljes képernyőbe.
	$effect(() => {
		const blocked = guardKind !== null;
		if (blocked && !guardWasBlocked) {
			guardFrozenRemaining = untrack(() => baseRemainingMs);
		}
		guardWasBlocked = blocked;
	});
	const remainingSec = $derived(Math.ceil(remainingMs / 1000));
	const isHostPaced = $derived(
		game ? game.session.mode === 'live' && game.session.pace_type === 'instructor' : false
	);
	const completed = $derived(game !== null && game.review !== null);
	const bonusEnabled = $derived(game?.session.powerups_enabled ?? false);
	const myBonus = $derived(
		game?.participant.bonus ?? ({ progress: 0, choices: 0, strikes: 0, shield: 0, notice: null, powers: [] } as BonusState)
	);
	const bonusFilled = $derived(myBonus.choices > 0 ? 3 : myBonus.progress);
	const myPowers = $derived<string[]>(Array.isArray(myBonus.powers) ? myBonus.powers : []);
	const activePower = $derived<string | null>(question?.active_power ?? (question?.double_points ? 'double_points' : null));
	const canUseQuestionPower = $derived(
		game !== null &&
			game.session.status === 'active' &&
			question !== null &&
			!question.already_answered &&
			!question.revealed &&
			!paused &&
			!submitting &&
			question.type !== 'slide' &&
			question.type !== 'discussion_board' &&
			question.type !== 'poll' &&
			!isManualType(question.type)
	);
	const canGift = $derived(game !== null && game.session.status === 'active');

	// Értesítés, ha a játékost megtámadták (a szerver legutóbbi bónusz eseménye).
	$effect(() => {
		const n = game?.participant.bonus?.notice ?? null;
		if (!n || !n.id || n.id === noticeSeen) return;
		noticeSeen = n.id;
		const serverNow = game?.server_time ? Date.parse(game.server_time) : Date.now();
		if (n.at && serverNow - n.at > 30000) return;
		noticeToast = n;
		if (noticeTimer) clearTimeout(noticeTimer);
		noticeTimer = setTimeout(() => {
			noticeToast = null;
		}, 8000);
	});

	onMount(async () => {
		installGuard();
		const t = getParticipantToken(sessionId);
		if (!t) {
			fatal = 'Ehhez a játékhoz nincs mentett belépésed. Csatlakozz az 5 jegyű kóddal!';
			loading = false;
			return;
		}
		token = t;
		await load(true);
		loading = false;
		evaluateGuard();
		if (!fatal) {
			connectSse();
			schedulePoll();
			tickTimer = setInterval(() => {
				now = Date.now();
			}, 100);
		}
	});

	onDestroy(() => {
		destroyed = true;
		if (pollTimer) clearTimeout(pollTimer);
		if (tickTimer) clearInterval(tickTimer);
		if (recordTimer) clearInterval(recordTimer);
		if (noticeTimer) clearTimeout(noticeTimer);
		if (powerTimer) clearTimeout(powerTimer);
		try {
			stopRecording();
		} catch {
			// csendben
		}
		mediaStream?.getTracks().forEach((t) => t.stop());
		if (recordedPreviewUrl) {
			URL.revokeObjectURL(recordedPreviewUrl);
			recordedPreviewUrl = '';
		}
		sse?.close();
		sse = null;
		document.removeEventListener('fullscreenchange', onFsChange);
		document.removeEventListener('contextmenu', onGuardContextMenu, true);
		document.removeEventListener('keydown', onGuardKeydown, true);
		document.removeEventListener('selectstart', onGuardSelectStart, true);
		document.removeEventListener('dragstart', onGuardDragStart, true);
		document.removeEventListener('resize', evaluateGuard);
		if (guardHeartbeat) clearInterval(guardHeartbeat);
		guardHeartbeat = undefined;
		guardObserver?.disconnect();
		guardObserver = null;
		guardStyleEl?.remove();
		guardStyleEl = null;
		if (typeof document !== 'undefined' && document.fullscreenElement && document.exitFullscreen) {
			void document.exitFullscreen().catch(() => {});
		}
	});

	function stopTimers() {
		if (pollTimer) clearTimeout(pollTimer);
		if (tickTimer) clearInterval(tickTimer);
		if (countdownTimer) clearInterval(countdownTimer);
		countdown = null;
		countdownTimer = undefined;
		pollTimer = undefined;
		tickTimer = undefined;
		closeSse();
	}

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

	function closeSse() {
		sseConnected = false;
		if (sse) {
			sse.close();
			sse = null;
		}
	}

	// A hoszt kitiltotta vagy eltávolította a játékost: tiszta üzenet, minden háttérfolyamat leáll.
	function setRemoved(message: string, isKick: boolean) {
		if (fatal) return;
		fatal = message;
		kicked = isKick;
		error = '';
		answerError = '';
		stopTimers();
		clearParticipantToken(sessionId);
		try {
			stopRecording();
		} catch {
			// csendben
		}
		mediaStream?.getTracks().forEach((t) => t.stop());
		mediaStream = null;
	}

	// Kitiltás hiba: az API 403-at ad vissza kicked jelöléssel (vagy a kitiltás szövegével).
	function isKickedError(e: unknown): boolean {
		if (!(e instanceof ApiError) || e.status !== 403) return false;
		const d = e.data as { kicked?: unknown } | null;
		if (d !== null && typeof d === 'object' && d.kicked === true) return true;
		const m = e.message.toLowerCase();
		return m.includes('kitiltott') || m.includes('eltávolítottak');
	}

	function schedulePoll() {
		if (destroyed || fatal) return;
		if (pollTimer) clearTimeout(pollTimer);
		pollTimer = setTimeout(async () => {
			await load(armed && !feedback);
			schedulePoll();
		}, sseConnected ? 8000 : 1200);
	}

	function requestRefresh() {
		if (destroyed || refreshScheduled) return;
		refreshScheduled = true;
		setTimeout(() => {
			refreshScheduled = false;
			void load(armed && !feedback);
		}, 80);
	}

	function connectSse() {
		if (destroyed || !token || typeof EventSource === 'undefined') return;
		closeSse();
		const es = new EventSource(`${SSE_BASE}/stream?role=player&token=${encodeURIComponent(token)}`);
		sse = es;
		es.onopen = () => {
			if (sse !== es) return;
			sseConnected = true;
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
			}
			schedulePoll();
		};
	}

	function guardDevtoolsOpen(): boolean {
		const dw = window.outerWidth - window.innerWidth;
		const dh = window.outerHeight - window.innerHeight;
		return dw > 160 || dh > 200;
	}

	async function reportGuardViolation(kind: 'fullscreen_exit' | 'devtools') {
		if (!token) return;
		try {
			await api('/play/violation.php', {
				method: 'POST',
				body: { token, kind, occurred_at: new Date().toISOString() }
			});
		} catch {
			// nem blokkoló: a tiltás és a figyelmeztetés ettől még él
		}
	}

	function evaluateGuard() {
		if (typeof document === 'undefined') return;
		if (!fsSupported) {
			guardKind = null;
			return;
		}
		if (fatal || !game || game.session.status === 'finished') {
			guardKind = null;
			guardReported = false;
			return;
		}
		const inFs = !!document.fullscreenElement;
		const active = game.session.status === 'active';
		if (!inFs) {
			if (active) {
				if (guardKind !== 'fullscreen_exit') {
					guardKind = 'fullscreen_exit';
					guardReported = false;
				}
				if (!guardReported) {
					guardReported = true;
					void reportGuardViolation('fullscreen_exit');
				}
			} else if (guardKind !== 'need_fullscreen') {
				guardKind = 'need_fullscreen';
				guardReported = false;
			}
			return;
		}
		if (active && guardDevtoolsOpen()) {
			if (guardKind !== 'devtools') {
				guardKind = 'devtools';
				guardReported = false;
			}
			if (!guardReported) {
				guardReported = true;
				void reportGuardViolation('devtools');
			}
			return;
		}
		if (guardKind === 'devtools' || guardKind === 'need_fullscreen' || guardKind === 'fullscreen_exit') {
			guardKind = null;
			guardReported = false;
		}
	}

	async function enterGuardFullscreen() {
		if (!fsSupported) {
			guardKind = null;
			return;
		}
		try {
			if (!document.fullscreenElement) {
				await document.documentElement.requestFullscreen({ navigationUI: 'hide' });
			}
		} catch {
			// a böngésző megtagadta; az overlay marad
		}
		evaluateGuard();
	}

	function onGuardContextMenu(e: Event) {
		e.preventDefault();
	}

	function onGuardKeydown(e: KeyboardEvent) {
		const key = e.key.toLowerCase();
		const ctrl = e.ctrlKey || e.metaKey;
		const blocked =
			e.key === 'F12' ||
			(ctrl && e.shiftKey && ['i', 'j', 'c'].includes(key)) ||
			(ctrl && key === 'u') ||
			(ctrl && key === 's') ||
			(e.key === 'Escape' && document.fullscreenElement !== null);
		if (blocked) {
			e.preventDefault();
			e.stopPropagation();
		}
	}

	function onGuardSelectStart(e: Event) {
		const t = e.target as HTMLElement | null;
		if (t && (t.tagName === 'INPUT' || t.tagName === 'TEXTAREA' || t.isContentEditable)) return;
		e.preventDefault();
	}

	function onGuardDragStart(e: Event) {
		if (e.target instanceof HTMLInputElement || e.target instanceof HTMLTextAreaElement) return;
		e.preventDefault();
	}

	function onFsChange() {
		evaluateGuard();
	}

	function applySelectGuard() {
		const root = playRoot;
		if (root) {
			if (root.style.getPropertyValue('user-select') !== 'none') {
				root.style.setProperty('-webkit-user-select', 'none', 'important');
				root.style.setProperty('user-select', 'none', 'important');
			}
			if (root.style.getPropertyValue('-webkit-touch-callout') !== 'none') {
				root.style.setProperty('-webkit-touch-callout', 'none', 'important');
			}
			for (const el of root.querySelectorAll<HTMLElement>('h2, .rich-text, .rich-pre, .rich-inline, .qmedia, .select-guard, img')) {
				if (el.style.getPropertyValue('user-select') !== 'none') {
					el.style.setProperty('user-select', 'none', 'important');
					el.style.setProperty('-webkit-user-select', 'none', 'important');
				}
			}
		}
		let styleEl = document.getElementById(GUARD_STYLE_ID) as HTMLStyleElement | null;
		if (!styleEl) {
			styleEl = document.createElement('style');
			styleEl.id = GUARD_STYLE_ID;
			document.head.appendChild(styleEl);
		}
		if (styleEl.textContent !== GUARD_CSS) styleEl.textContent = GUARD_CSS;
		guardStyleEl = styleEl;
	}

	function installGuard() {
		applySelectGuard();
		evaluateGuard();
		document.addEventListener('fullscreenchange', onFsChange);
		document.addEventListener('contextmenu', onGuardContextMenu, true);
		document.addEventListener('keydown', onGuardKeydown, true);
		document.addEventListener('selectstart', onGuardSelectStart, true);
		document.addEventListener('dragstart', onGuardDragStart, true);
		document.addEventListener('resize', evaluateGuard);
		if (typeof MutationObserver !== 'undefined') {
			guardObserver = new MutationObserver(() => {
				applySelectGuard();
			});
			guardObserver.observe(document.head, { childList: true, subtree: true, characterData: true });
			if (playRoot) {
				guardObserver.observe(playRoot, { attributes: true, attributeFilter: ['style', 'class'] });
			}
		}
		// Ha a CSS-ből törlik a szabályt, fél másodpercen belül visszakerül.
		guardHeartbeat = setInterval(() => {
			applySelectGuard();
			evaluateGuard();
		}, 500);
	}

	async function load(armParam: boolean) {
		if (destroyed || !token) return;
		try {
			const data = await api<PlayState>(
				`/play/state.php?token=${encodeURIComponent(token)}&arm=${armParam ? 1 : 0}`
			);
			applyState(data);
		} catch (e) {
			if (isKickedError(e)) {
				setRemoved('A hoszt kitiltott ebből a játékból.', true);
			} else if (e instanceof ApiError && e.status === 404) {
				setRemoved(e.message, false);
			} else if (!game) {
				error = e instanceof ApiError ? e.message : 'Kapcsolódási hiba. Újrapróbálom...';
			}
		}
	}

	function applyState(data: PlayState) {
		const hostPaced = data.session.mode === 'live' && data.session.pace_type === 'instructor';
		const q = data.question;
		game = data;
		evaluateGuard();

		// Indításkori 3-2-1 visszaszámlálás: a kérdés kezdete a jövőben van.
		if (q && q.id !== countdownShownFor && !q.already_answered && data.session.status === 'active' && q.started_at) {
			const delay = Date.parse(q.started_at) - Date.parse(data.server_time);
			if (Number.isFinite(delay) && delay > 150) {
				countdownShownFor = q.id;
				startCountdown(Math.min(3, Math.ceil(delay / 1000)));
			}
		}

		if (q && q.type === 'discussion_board' && q.board) {
			board = q.board;
		}

		if (data.review !== null) {
			feedback = null;
			answeredQuestion = null;
			deadline = 0;
			currentQuestionId = null;
			hiddenOptions = [];
			doubleActive = false;
			paused = false;
			pausedRemainingMs = 0;
			return;
		}

		if (feedback !== null) {
			if (q && q.id === feedback.question_id && q.type === 'poll' && q.poll_counts) {
				feedback.poll_counts = q.poll_counts;
				feedback.poll_total = q.poll_total ?? 0;
			}
			// Hoszt vezérelte mód: a hoszt továbblépett, új kérdés érkezett
			if (hostPaced && (q === null || q.id !== feedback.question_id)) {
				feedback = null;
				answeredQuestion = null;
			} else {
				// A hoszt felfedte a helyes választ: pótoljuk a visszajelzésbe
				if (hostPaced && q !== null && q.id === feedback.question_id && q.revealed) {
					feedback.correct_answers = q.correct_answers ?? [];
					feedback.metadata = q.metadata ?? feedback.metadata;
					feedback.explanation = q.explanation ?? feedback.explanation;
				}
				// Játékos tempójú mód: a visszajelzés látható, amíg tovább nem lép
				return;
			}
		}

		if (!q) {
			currentQuestionId = null;
			deadline = 0;
			hiddenOptions = [];
			doubleActive = false;
			paused = false;
			pausedRemainingMs = 0;
			return;
		}

		hiddenOptions = q.hidden_options ?? [];
		doubleActive = q.double_points ?? false;
		paused = q.paused === true && !q.revealed;
		pausedRemainingMs = q.remaining_ms;

		if (q.id !== currentQuestionId) {
			currentQuestionId = q.id;
			resetAnswerUi(q);
			answerError = '';
			powerError = '';
			timedOutFor = null;
			now = Date.now();
			deadline = now + q.remaining_ms;
			armed = true;
		} else if (!q.already_answered) {
			const newDeadline = Date.now() + q.remaining_ms;
			if (Math.abs(newDeadline - deadline) > 400) {
				deadline = newDeadline;
			}
		} else {
			deadline = 0;
		}
	}

	function resetAnswerUi(q: NonNullable<typeof question>) {
		const meta = q.metadata ?? {};
		const answer = q.already_answered ? q.my_answer : null;
		selectedSingle = typeof answer === 'number' ? answer : null;
		selectedMulti = Array.isArray(answer) && (q.type === 'multiple_select' || q.type === 'hot_text') ? [...(answer as number[])] : [];
		fillText = typeof answer === 'string' && q.type === 'fill_in_the_blank' ? answer : '';
		openText = typeof answer === 'string' && q.type === 'open_ended' ? answer : '';
		const lefts = Array.isArray(meta.lefts) ? meta.lefts : [];
		selectedMatch = Array.isArray(answer) && q.type === 'match' ? [...(answer as string[])] : lefts.map(() => '');
		if (q.type === 'reorder') {
			reorderOrder = Array.isArray(answer)
				? (answer as string[]).map((txt) => q.options.indexOf(txt)).filter((i) => i >= 0)
				: q.options.map((_, i) => i);
			if (reorderOrder.length !== q.options.length) reorderOrder = q.options.map((_, i) => i);
		} else {
			reorderOrder = [];
		}
		const blankCount = Number(meta.blank_count ?? 0);
		dndSelections = Array.isArray(answer) && q.type === 'drag_and_drop' ? [...(answer as string[])] : Array(blankCount).fill('');
		activeChip = null;
		hotspotPick = answer && typeof answer === 'object' && 'x' in answer && 'y' in answer ? { x: Number((answer as { x: number }).x), y: Number((answer as { y: number }).y) } : null;
		clearRecordingPreview();
		hasDrawn = false;
		recordError = '';
		recordSec = 0;

		mathText = typeof answer === 'string' && q.type === 'math_response' ? answer : '';
		const gAns = answer && typeof answer === 'object' && 'points' in answer ? (answer as { points: { x: number; y: number }[] }).points : [];
		graphPoints = q.type === 'graphing' && Array.isArray(gAns) ? gAns.map((p) => ({ x: Number(p.x), y: Number(p.y) })) : [];
		const catItems = Array.isArray(meta.items) ? meta.items : [];
		catAssign = Array.isArray(answer) && q.type === 'categorize' ? (answer as number[]).map(Number) : Array(catItems.length).fill(-1);
		activeCatItem = null;
		const ddCount = Number(meta.blank_count ?? 0);
		ddChoice = Array.from({ length: ddCount }, () => '');
		if (q.type === 'drop_down' && Array.isArray(answer)) {
			(answer as string[]).forEach((v, i) => {
				if (i < ddCount) ddChoice[i] = String(v);
			});
		}
		const pinCount = Number(meta.pin_count ?? 0);
		labelAssign = Array.isArray(answer) && q.type === 'labeling' ? [...(answer as string[])] : Array(pinCount).fill('');
		activeLabel = null;
		const parts = Array.isArray(meta.parts) ? (meta.parts as MultiPartQuestion[]) : [];
		const mpAns = Array.isArray(answer) && q.type === 'multi_part' ? (answer as AnswerValue[]) : [];
		mpSingle = parts.map((p, i) => (p.type === 'multiple_choice' || p.type === 'true_false') && typeof mpAns[i] === 'number' ? (mpAns[i] as number) : -1);
		mpMulti = parts.map((p, i) => p.type === 'multiple_select' && Array.isArray(mpAns[i]) ? [...(mpAns[i] as number[])] : []);
		mpText = parts.map((p, i) => (p.type === 'fill_in_the_blank' || p.type === 'math_response') && typeof mpAns[i] === 'string' ? (mpAns[i] as string) : '');
		bonusResult = null;
		bonusError = '';
		powerError = '';
		powerMessage = '';
	}

	// Időtúllépés kezelése: automatikus beküldés válasz nélkül
	$effect(() => {
		const q = question;
		if (!game || game.session.status !== 'active' || !q || feedback !== null || submitting) return;
		if (q.type === 'slide' || q.type === 'discussion_board') return;
		if (q.already_answered) return;
		if (paused || q.revealed) return;
		if (guardKind !== null) return;
		// Csak a ténylegesen betöltött, aktív időzítővel rendelkező kérdésre fusson le
		if (currentQuestionId !== q.id) return;
		if (deadline <= 0) return;
		if (remainingMs > 0) return;
		if (timedOutFor === q.id) return;
		timedOutFor = q.id;
		void submit(null);
	});

	async function submit(answer: AnswerValue, media?: { blob: Blob; filename: string }) {
		if (!game || !game.question || submitting || feedback !== null || guardKind !== null) return;
		const q = game.question;

		if (!media && answer !== null) {
			if (Array.isArray(answer) && answer.length === 0) {
				answerError = 'Válassz legalább egy választ!';
				return;
			}
			if (typeof answer === 'string' && answer.trim() === '') {
				answerError = 'Írj be egy választ!';
				return;
			}
		}

		submitting = true;
		answerError = '';
		try {
			let data: AnswerFeedback;
			if (media) {
				const form = new FormData();
				form.append('token', token);
				form.append('question_id', String(q.id));
				form.append('media', media.blob, media.filename);
				data = await apiUpload<AnswerFeedback>('/play/answer.php', form);
			} else {
				data = await api<AnswerFeedback>('/play/answer.php', {
					method: 'POST',
					body: { token, question_id: q.id, selected_answer: answer }
				});
			}
			feedback = data;
			answeredQuestion = {
				type: q.type,
				options: q.options,
				question_text: q.question_text,
				metadata: data.metadata ?? q.metadata ?? {}
			};
			deadline = 0;
			armed = false;
			if (game) {
				game.participant.score = data.score;
				game.participant.streak = data.streak;
				game.participant.powerups = data.powerups;
				if (data.bonus) game.participant.bonus = data.bonus;
				game.rank = data.rank;
			}
		} catch (e) {
			if (isKickedError(e)) {
				setRemoved('A hoszt kitiltott ebből a játékból.', true);
				return;
			}
			answerError = e instanceof ApiError ? e.message : 'Nem sikerült elküldeni a választ.';
			if (e instanceof ApiError && e.status === 409) {
				await load(false);
			}
		} finally {
			submitting = false;
		}
	}

	async function bonusAction(action: 'strike' | 'shield' | 'super_strike', payload: Record<string, unknown> = {}) {
		if (!game || bonusBusy) return;
		bonusBusy = true;
		bonusError = '';
		try {
			const data = await api<{ bonus: BonusState; score: number; messages: string[] }>(
				'/play/bonus.php',
				{ method: 'POST', body: { token, action, ...payload } }
			);
			game.participant.bonus = data.bonus;
			game.participant.score = data.score;
			const titles: Record<string, string> = {
				strike: 'Strike',
				shield: data.bonus.shield === 2 ? 'Visszapattanó pajzs' : 'Pajzs',
				super_strike: 'Super strike'
			};
			bonusResult = { title: titles[action] ?? 'Bónusz', lines: data.messages };
			await load(false);
		} catch (e) {
			if (isKickedError(e)) {
				setRemoved('A hoszt kitiltott ebből a játékból.', true);
				return;
			}
			bonusError = e instanceof ApiError ? e.message : 'Nem sikerült használni a bónuszt.';
			if (e instanceof ApiError && (e.status === 409 || e.status === 422)) {
				await load(false);
			}
		} finally {
			bonusBusy = false;
		}
	}

	function strikeTarget(targetId: number) {
		bonusResult = null;
		void bonusAction('strike', { target_id: targetId });
	}

	function chooseShield() {
		bonusResult = null;
		void bonusAction('shield');
	}

	function sendSuperStrike(targetIds: number[]) {
		bonusResult = null;
		void bonusAction('super_strike', { target_ids: targetIds });
	}

	async function usePower(power: string, targetId?: number) {
		if (!game || powerBusy) return;
		powerBusy = true;
		powerError = '';
		powerMessage = '';
		try {
			const data = await api<{
				bonus: BonusState;
				powers: string[];
				hidden_options: number[];
				double_points: boolean;
				active_power: string | null;
				message: string;
			}>('/play/powerup.php', {
				method: 'POST',
				body: { token, powerup: power, question_id: game.question?.id ?? 0, target_id: targetId ?? 0 }
			});
			game.participant.bonus = data.bonus;
			if (power === 'fifty_fifty') {
				hiddenOptions = [...(data.hidden_options ?? [])];
			}
			if (power === 'double_points') {
				doubleActive = true;
			}
			if (data.message) {
				powerMessage = data.message;
				if (powerTimer) clearTimeout(powerTimer);
				powerTimer = setTimeout(() => (powerMessage = ''), 6000);
			}
			await load(false);
		} catch (e) {
			if (isKickedError(e)) {
				setRemoved('A hoszt kitiltott ebből a játékból.', true);
				return;
			}
			powerError = e instanceof ApiError ? e.message : 'Nem sikerült használni a szuper képességet.';
		} finally {
			powerBusy = false;
		}
	}

	function chooseSingle(i: number) {
		if (submitting || hiddenOptions.includes(i)) return;
		selectedSingle = i;
		void submit(i);
	}

	function toggleMulti(i: number) {
		if (hiddenOptions.includes(i)) return;
		if (selectedMulti.includes(i)) {
			selectedMulti = selectedMulti.filter((x) => x !== i);
		} else {
			selectedMulti = [...selectedMulti, i].sort((a, b) => a - b);
		}
	}

	function submitMulti() {
		void submit([...selectedMulti]);
	}

	function submitFill(event: SubmitEvent) {
		event.preventDefault();
		void submit(fillText);
	}

	function submitOpen(event: SubmitEvent) {
		event.preventDefault();
		void submit(openText);
	}

	function submitReorder() {
		if (!game?.question) return;
		void submit(reorderOrder.map((i) => game!.question!.options[i]));
	}

	function moveReorder(i: number, dir: -1 | 1) {
		const j = i + dir;
		if (j < 0 || j >= reorderOrder.length) return;
		const arr = [...reorderOrder];
		[arr[i], arr[j]] = [arr[j], arr[i]];
		reorderOrder = arr;
	}

	function dropReorder(targetIndex: number) {
		if (dragReorderIndex === null || dragReorderIndex === targetIndex) return;
		const arr = [...reorderOrder];
		const [moved] = arr.splice(dragReorderIndex, 1);
		arr.splice(targetIndex, 0, moved);
		reorderOrder = arr;
		dragReorderIndex = null;
	}

	function setMatch(leftIndex: number, rightText: string) {
		const next = [...selectedMatch];
		// Ha ugyanazt a jobb elemet korábban máshova tettük, cseréljük ki
		const prev = next.indexOf(rightText);
		if (prev >= 0 && prev !== leftIndex) next[prev] = next[leftIndex] ?? '';
		next[leftIndex] = rightText;
		selectedMatch = next;
	}

	function submitMatch() {
		if (selectedMatch.some((v) => !v)) {
			answerError = 'Párosítsd össze az összes bal oldali elemet!';
			return;
		}
		void submit(selectedMatch);
	}

	function placeChipInBlank(blankIndex: number) {
		if (!activeChip) return;
		const next = [...dndSelections];
		const prev = next.indexOf(activeChip);
		if (prev >= 0 && prev !== blankIndex) next[prev] = next[blankIndex] ?? '';
		next[blankIndex] = activeChip;
		dndSelections = next;
		activeChip = null;
		answerError = '';
	}

	function onChipDrop(blankIndex: number, event: DragEvent) {
		event.preventDefault();
		const txt = event.dataTransfer?.getData('text/plain') ?? '';
		if (!txt) return;
		activeChip = txt;
		placeChipInBlank(blankIndex);
	}

	function submitDnd() {
		if (dndSelections.some((v) => !v)) {
			answerError = 'Töltsd ki az összes üres helyet!';
			return;
		}
		void submit(dndSelections);
	}

	function hotspotClick(event: MouseEvent) {
		const img = event.currentTarget as HTMLImageElement;
		const rect = img.getBoundingClientRect();
		if (rect.width <= 0 || rect.height <= 0) return;
		const x = Math.max(0, Math.min(100, ((event.clientX - rect.left) / rect.width) * 100));
		const y = Math.max(0, Math.min(100, ((event.clientY - rect.top) / rect.height) * 100));
		hotspotPick = { x: Math.round(x * 100) / 100, y: Math.round(y * 100) / 100 };
	}

	function submitHotspot() {
		if (!hotspotPick) {
			answerError = 'Kattints a kép egy pontjára!';
			return;
		}
		void submit(hotspotPick);
	}

	// ---- Rajztábla ----
	function initCanvas(node: HTMLCanvasElement) {
		canvasEl = node;
		const ctx = node.getContext('2d');
		if (!ctx) return;
		ctx.fillStyle = '#ffffff';
		ctx.fillRect(0, 0, node.width, node.height);
		ctx.lineWidth = 4;
		ctx.lineCap = 'round';
		ctx.lineJoin = 'round';
		ctx.strokeStyle = '#1e293b';
	}

	function canvasPoint(event: PointerEvent | MouseEvent) {
		const node = canvasEl;
		if (!node) return { x: 0, y: 0 };
		const rect = node.getBoundingClientRect();
		return {
			x: ((event.clientX - rect.left) / rect.width) * node.width,
			y: ((event.clientY - rect.top) / rect.height) * node.height
		};
	}

	function drawStart(event: PointerEvent) {
		const ctx = canvasEl?.getContext('2d');
		if (!ctx) return;
		drawing = true;
		lastPoint = canvasPoint(event);
		canvasEl?.setPointerCapture(event.pointerId);
	}

	function drawMove(event: PointerEvent) {
		if (!drawing) return;
		const ctx = canvasEl?.getContext('2d');
		if (!ctx) return;
		const p = canvasPoint(event);
		ctx.beginPath();
		ctx.moveTo(lastPoint.x, lastPoint.y);
		ctx.lineTo(p.x, p.y);
		ctx.stroke();
		lastPoint = p;
		hasDrawn = true;
	}

	function drawEnd() {
		drawing = false;
	}

	function clearCanvas() {
		const ctx = canvasEl?.getContext('2d');
		if (!ctx || !canvasEl) return;
		ctx.fillStyle = '#ffffff';
		ctx.fillRect(0, 0, canvasEl.width, canvasEl.height);
		hasDrawn = false;
	}

	async function submitDraw() {
		if (!canvasEl || !hasDrawn) {
			answerError = 'Előbb rajzolj a táblára!';
			return;
		}
		if (submitting) return;
		const canvas = canvasEl;
		const blob = await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, 'image/png'));
		if (!blob) {
			answerError = 'Nem sikerült elkészíteni a rajzot.';
			return;
		}
		await submit(null, { blob, filename: 'rajz.png' });
	}

	// ---- Hang / videó rögzítés ----
	function clearRecordingPreview() {
		if (recordedPreviewUrl) {
			URL.revokeObjectURL(recordedPreviewUrl);
			recordedPreviewUrl = '';
		}
		recordedBlob = null;
	}

	async function startRecording() {
		if (!game?.question) return;
		recordError = '';
		if (typeof MediaRecorder === 'undefined' || !navigator.mediaDevices?.getUserMedia) {
			recordError = 'A böngésződ nem támogatja a felvételt.';
			return;
		}
		try {
			const isVideo = game.question.type === 'video_response';
			mediaStream = await navigator.mediaDevices.getUserMedia(isVideo ? { audio: true, video: true } : { audio: true });
			const preferred = isVideo
				? ['video/webm;codecs=vp8,opus', 'video/webm;codecs=vp9,opus', 'video/webm', 'video/mp4']
				: ['audio/webm;codecs=opus', 'audio/webm', 'audio/ogg'];
			const mimeType = preferred.find((type) => MediaRecorder.isTypeSupported(type));
			recorder = mimeType ? new MediaRecorder(mediaStream, { mimeType }) : new MediaRecorder(mediaStream);
			recordChunks = [];
			recorder.ondataavailable = (ev: BlobEvent) => {
				if (ev.data && ev.data.size > 0) recordChunks.push(ev.data);
			};
			recorder.onstop = () => {
				const blob = new Blob(recordChunks, { type: recorder?.mimeType || (isVideo ? 'video/webm' : 'audio/webm') });
				if (recordedPreviewUrl) URL.revokeObjectURL(recordedPreviewUrl);
				recordedBlob = blob;
				recordedPreviewUrl = URL.createObjectURL(blob);
				mediaStream?.getTracks().forEach((t) => t.stop());
				mediaStream = null;
			};
			recorder.start();
			recording = true;
			recordSec = 0;
			if (recordTimer) clearInterval(recordTimer);
			recordTimer = setInterval(() => {
				recordSec += 1;
				const max = Number(game?.question?.metadata?.max_seconds ?? 30);
				if (recordSec >= max) stopRecording();
			}, 1000);
		} catch {
			recordError = 'Nem kaptunk engedélyt a mikrofon/kamera használatához.';
			recording = false;
		}
	}

	function stopRecording() {
		if (recordTimer) clearInterval(recordTimer);
		recordTimer = undefined;
		recording = false;
		if (recorder && recorder.state !== 'inactive') recorder.stop();
	}

	async function submitRecorded() {
		if (!recordedBlob || !game?.question) {
			answerError = 'Előbb készíts felvételt!';
			return;
		}
		const isVideo = game.question.type === 'video_response';
		const type = recordedBlob.type;
		const ext = type.includes('mp4') ? 'mp4' : type.includes('ogg') ? 'ogg' : 'webm';
		await submit(null, { blob: recordedBlob, filename: (isVideo ? 'video' : 'hang') + '.' + ext });
	}

	// ---- Matematikai válasz ----
	function submitMath(event: SubmitEvent) {
		event.preventDefault();
		void submit(mathText);
	}

	// ---- Grafikon ----
	function graphClick(event: MouseEvent) {
		const q = question;
		if (!q || submitting) return;
		const el = event.currentTarget as HTMLElement;
		const rect = el.getBoundingClientRect();
		if (rect.width <= 0 || rect.height <= 0) return;
		const meta = q.metadata ?? {};
		const range = Number(meta.range ?? 10);
		const type = meta.graph_type ?? 'point';
		const need = Number(meta.required_points ?? (type === 'linear' ? 2 : type === 'quadratic' ? 3 : type === 'exponential' ? 2 : 1));
		const rawX = ((event.clientX - rect.left) / rect.width) * 2 * range - range;
		const rawY = range - ((event.clientY - rect.top) / rect.height) * 2 * range;
		const snap = (v: number) => Math.round(Math.max(-range, Math.min(range, v)) * 2) / 2;
		const p = { x: snap(rawX), y: snap(rawY) };
		if (type === 'point') {
			graphPoints = [p];
		} else if (graphPoints.length < need) {
			graphPoints = [...graphPoints, p];
		}
		answerError = '';
	}

	function submitGraphing() {
		void submit({ points: graphPoints });
	}

	// ---- Kategorizálás ----
	function assignCat(itemIndex: number, groupIndex: number) {
		const next = [...catAssign];
		next[itemIndex] = groupIndex;
		catAssign = next;
		activeCatItem = null;
		answerError = '';
	}

	function submitCategorize() {
		if (catAssign.some((g) => g < 0)) {
			answerError = 'Sorolj be minden elemet valamelyik csoportba!';
			return;
		}
		void submit(catAssign);
	}

	// ---- Lenyíló választás ----
	function submitDropDown() {
		if (ddChoice.some((v) => !v)) {
			answerError = 'Válassz minden helyre egy opciót!';
			return;
		}
		void submit(ddChoice);
	}

	// ---- Kép feliratozása ----
	function placeLabel(pinIndex: number, text: string) {
		if (!text) return;
		const next = labelAssign.map((t) => (t === text ? '' : t));
		next[pinIndex] = text;
		labelAssign = next;
		activeLabel = null;
		answerError = '';
	}

	function pinClick(pinIndex: number) {
		if (activeLabel) {
			placeLabel(pinIndex, activeLabel);
			return;
		}
		const next = [...labelAssign];
		next[pinIndex] = '';
		labelAssign = next;
	}

	function onPinDrop(pinIndex: number, event: DragEvent) {
		event.preventDefault();
		const text = event.dataTransfer?.getData('text/plain') ?? '';
		if (text) placeLabel(pinIndex, text);
	}

	function submitLabeling() {
		if (labelAssign.some((t) => !t)) {
			answerError = 'Tegyél fel minden pontra címkét!';
			return;
		}
		void submit(labelAssign);
	}

	// ---- Beszélgetőtábla ----
	async function boardAction(action: string, payload: Record<string, unknown> = {}): Promise<boolean> {
		if (!game || !game.question || boardBusy) return false;
		boardBusy = true;
		boardError = '';
		try {
			const data = await api<{ board: DiscussionBoard }>('/play/discussion.php', {
				method: 'POST',
				body: { token, question_id: game.question.id, action, ...payload }
			});
			board = data.board;
			return true;
		} catch (e) {
			if (isKickedError(e)) {
				setRemoved('A hoszt kitiltott ebből a játékból.', true);
				return false;
			}
			boardError = e instanceof ApiError ? e.message : 'Nem sikerült a művelet.';
			return false;
		} finally {
			boardBusy = false;
		}
	}

	function submitPost(event: SubmitEvent) {
		event.preventDefault();
		const text = boardPost.trim();
		if (!text) return;
		void (async () => {
			if (await boardAction('post', { body: text })) boardPost = '';
		})();
	}

	function submitComment(event: SubmitEvent, postId: number) {
		event.preventDefault();
		const text = (boardComment[postId] ?? '').trim();
		if (!text) return;
		void (async () => {
			if (await boardAction('comment', { post_id: postId, body: text })) {
				boardComment = { ...boardComment, [postId]: '' };
			}
		})();
	}

	function toggleLike(postId: number) {
		void boardAction('like', { post_id: postId });
	}

	// ---- Többrészes kérdés ----
	function submitMultiPart() {
		const q = question;
		if (!q) return;
		const parts = Array.isArray(q.metadata?.parts) ? (q.metadata!.parts as MultiPartQuestion[]) : [];
		const answers: AnswerValue[] = parts.map((p, i) => {
			if (p.type === 'multiple_choice' || p.type === 'true_false') return mpSingle[i] ?? -1;
			if (p.type === 'multiple_select') return [...(mpMulti[i] ?? [])];
			return mpText[i] ?? '';
		});
		for (let i = 0; i < parts.length; i++) {
			const p = parts[i];
			const a = answers[i];
			if (p.type === 'multiple_choice' || p.type === 'true_false') {
				if (typeof a !== 'number' || a < 0) {
					answerError = `Válaszolj a(z) ${i + 1}. részre!`;
					return;
				}
			} else if (p.type === 'multiple_select') {
				if (!Array.isArray(a) || a.length === 0) {
					answerError = `Válaszolj a(z) ${i + 1}. részre!`;
					return;
				}
			} else if (typeof a !== 'string' || a.trim() === '') {
				answerError = `Válaszolj a(z) ${i + 1}. részre!`;
				return;
			}
		}
		void submit(answers);
	}

	function itemText(it: unknown): string {
		if (typeof it === 'string') return it;
		if (it && typeof it === 'object' && 'text' in it) return String((it as { text: unknown }).text ?? '');
		return '';
	}

	async function nextQuestion() {
		feedback = null;
		answeredQuestion = null;
		armed = true;
		currentQuestionId = null;
		deadline = 0;
		answerError = '';
		waitingNext = true;
		await load(true);
		waitingNext = false;
	}

	function leave() {
		stopRecording();
		clearParticipantToken(sessionId);
		goto('/');
	}

	function answerText(type: QuestionType, options: string[], value: AnswerValue, meta?: QuestionMetadata): string {
		if (value === null || value === undefined) return 'Nem érkezett válasz';
		if (type === 'fill_in_the_blank' || type === 'open_ended' || type === 'math_response') return String(value);
		if (type === 'hot_text') return (Array.isArray(value) ? (value as number[]) : []).map((i) => options[i] ?? '').join(', ');
		if (type === 'graphing') {
			const pts = value && typeof value === 'object' && 'points' in value ? (value as { points: { x: number; y: number }[] }).points : [];
			return pts.map((p) => `(${p.x}; ${p.y})`).join(', ');
		}
		if (type === 'categorize') {
			const items = Array.isArray(meta?.items) ? meta!.items : [];
			const groups = Array.isArray(meta?.groups) ? meta!.groups : [];
			return (Array.isArray(value) ? (value as number[]) : []).map((g, i) => `${itemText(items[i])} → ${groups[g] ?? '?'}`).join('; ');
		}
		if (type === 'drop_down') return Array.isArray(value) ? (value as string[]).join(' | ') : String(value);
		if (type === 'labeling') {
			if (!Array.isArray(value)) return String(value);
			return (value as string[]).map((t, i) => `${i + 1}. ${t || '–'}`).join('; ');
		}
		if (type === 'discussion_board') return 'Beszélgetőtábla';
		if (type === 'multi_part') {
			const parts = Array.isArray(meta?.parts) ? (meta!.parts as MultiPartQuestion[]) : [];
			if (!Array.isArray(value)) return '';
				return parts.map((p, i) => {
				const a = (value as AnswerValue[])[i];
				const text = p.type === 'multiple_choice' || p.type === 'true_false'
					? (p.options[Number(a)] ?? '')
					: answerText(p.type, p.options, a, p.metadata);
				return `${String.fromCharCode(65 + i)}: ${text}`;
			}).join(' | ');
		}
		if (type === 'draw') return 'Rajz elküldve';
		if (type === 'audio_response') return 'Hangfelvétel elküldve';
		if (type === 'video_response') return 'Videófelvétel elküldve';
		if (type === 'slide') return 'Dia megtekintve';
		if (type === 'reorder' && Array.isArray(value)) return (value as string[]).join(' → ');
		if (type === 'drag_and_drop' && Array.isArray(value)) return (value as string[]).join(' | ');
		if (type === 'hotspot' && typeof value === 'object') {
			const p = value as { x: number; y: number };
			return `Kattintás: ${Math.round(p.x)}%, ${Math.round(p.y)}%`;
		}
		if (type === 'match' && Array.isArray(value)) {
			const pairs = Array.isArray(meta?.pairs)
				? meta!.pairs
				: Array.isArray(meta?.lefts)
					? (meta!.lefts as string[]).map((left) => ({ left, right: '' }))
					: [];
			return (value as string[]).map((right, i) => `${pairs[i]?.left ?? i + 1} → ${right}`).join('; ');
		}
		if (Array.isArray(value)) {
			if (value.length === 0) return 'Nem érkezett válasz';
			return (value as number[]).map((i) => `${i + 1}. ${options[i] ?? ''}`).join(', ');
		}
		if (typeof value === 'number') return `${value + 1}. ${options[value] ?? ''}`;
		return String(value);
	}

	function correctText(type: QuestionType, options: string[], correct: (number | string)[], meta?: QuestionMetadata): string {
		if (type === 'poll') return 'Nincs helyes válasz (szavazás).';
		if (type === 'fill_in_the_blank' || type === 'math_response') return correct.join(' / ');
		if (type === 'hot_text') return correct.map((c) => options[Number(c)] ?? '').join(', ');
		if (type === 'open_ended') return 'Szabad szöveges válasz (kézi értékelés).';
		if (type === 'graphing') {
			const pts = Array.isArray(meta?.correct_points) ? meta!.correct_points : [];
			return pts.map((p) => `(${p.x}; ${p.y})`).join(', ');
		}
		if (type === 'categorize') {
			const items = Array.isArray(meta?.items) ? meta!.items : [];
			const groups = Array.isArray(meta?.groups) ? meta!.groups : [];
			return items.map((it, i) => `${itemText(it)} → ${groups[Number(correct[i])] ?? '?'}`).join('; ');
		}
		if (type === 'drop_down') {
			const blanks = Array.isArray(meta?.dropdown_blanks) ? meta!.dropdown_blanks : [];
			return blanks.map((b, i) => `${i + 1}. ${Array.isArray(b.accepted) ? b.accepted.join(' / ') : '?'}`).join(' | ');
		}
		if (type === 'labeling') {
			const labels = Array.isArray(meta?.labels) ? meta!.labels : [];
			return labels.map((l, i) => `${i + 1}. ${l.text}`).join('; ');
		}
		if (type === 'discussion_board') return 'Nincs helyes válasz.';
		if (type === 'multi_part') {
			const parts = Array.isArray(meta?.parts) ? (meta!.parts as MultiPartQuestion[]) : [];
			return parts.map((p, i) => `${String.fromCharCode(65 + i)}: ${correctText(p.type, p.options, p.correct_answers ?? [], p.metadata)}`).join(' | ');
		}
		if (type === 'draw' || type === 'audio_response' || type === 'video_response') return 'A hoszt értékeli.';
		if (type === 'slide') return '–';
		if (type === 'reorder') return correct.map((c) => String(c)).join(' → ');
		if (type === 'match') {
			const pairs = Array.isArray(meta?.pairs) ? meta!.pairs : [];
			return pairs.map((p) => `${p.left} → ${p.right}`).join('; ');
		}
		if (type === 'drag_and_drop') {
			const blanks = Array.isArray(meta?.blanks) ? meta!.blanks : [];
			return blanks.map((b, i) => `${i + 1}. ${Array.isArray(b) ? b.join(' / ') : b}`).join(' | ');
		}
		if (type === 'hotspot') {
			const z = meta?.target_zone;
			return z ? `Célzóna: x ${z.x}%, y ${z.y}%, sugár ${z.radius}%` : 'Célzóna';
		}
		return correct.map((c) => `${(Number(c) + 1)}. ${options[Number(c)] ?? ''}`).join(', ');
	}

	function isCorrectReviewOption(options: string[], correct: (number | string)[], i: number): boolean {
		return correct.some((c) => typeof c === 'number' && c === i);
	}

	function isMyReviewOption(my: AnswerValue, i: number): boolean {
		if (Array.isArray(my)) return (my as (number | string)[]).includes(i);
		return my === i;
	}
</script>

<svelte:head>
	<title>Játék – kwiz.hu</title>
</svelte:head>

<div bind:this={playRoot} class="play-root relative min-h-screen overflow-x-clip text-white">
	{#if guardKind}
		<div class="fixed inset-0 z-[300] flex items-center justify-center bg-slate-950/95 p-4 text-center" role="alertdialog" aria-modal="true" aria-label="Figyelmeztetés">
			<div class="w-full max-w-md rounded-3xl border border-amber-400/40 bg-slate-900/95 p-5 text-white shadow-2xl sm:p-7">
				<div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-amber-400/20 text-amber-300">
					<ShieldAlert size={28} />
				</div>
				{#if guardKind === 'need_fullscreen'}
					<h2 class="mt-4 text-xl font-extrabold sm:text-2xl">Teljes képernyő szükséges</h2>
					<p class="mt-2 text-sm text-violet-100">
						A játék csak teljes képernyőben indul el és fut. Nyomd meg a gombot a folytatáshoz.
					</p>
				{:else}
					<h2 class="mt-4 text-xl font-extrabold text-amber-200 sm:text-2xl">Nem megengedett művelet</h2>
					<p class="mt-2 text-sm text-violet-100">
						Nem megengedett kilépni a teljes képernyőből vagy a vizsgálatot megnyitni.
					</p>
					<p class="mt-1 text-sm text-violet-100">A játék megállt. A folytatáshoz térj vissza a teljes képernyőbe.</p>
				{/if}
				<button type="button" class="btn-primary mt-5 w-full !py-3.5 !text-base" onclick={enterGuardFullscreen}>
					Vissza a teljes képernyőbe
				</button>
			</div>
		</div>
	{/if}

	<StartCountdown value={countdown} />

	{#if noticeToast}
		<div class="fixed left-1/2 top-3 z-50 w-[calc(100%-1.5rem)] max-w-md -translate-x-1/2" role="status" aria-live="polite">
			<div class="flex items-start gap-3 rounded-2xl bg-slate-950/95 px-4 py-3 text-sm text-white shadow-2xl ring-1 ring-amber-300/40">
				<span class="mt-0.5 shrink-0 text-amber-300">
					{#if noticeToast.kind === 'bounced'}<RotateCcw size={18} />{:else if noticeToast.kind === 'blocked'}<ShieldCheck size={18} />{:else if noticeToast.kind === 'gift'}<Gift size={18} />{:else}<Zap size={18} />{/if}
				</span>
				<div class="min-w-0 flex-1">
					<p class="font-bold text-amber-200">
						{#if noticeToast.kind === 'blocked'}A pajzsod kivédte a strike-ot!{:else if noticeToast.kind === 'bounced'}Visszapattant a pajzs!{:else if noticeToast.kind === 'gift'}Ajándékot kaptál!{:else if noticeToast.amount === 0}Strike ért, de nem veszítettél pontot.{:else}−{Math.abs(noticeToast.amount)} pont!{/if}
					</p>
					<p class="mt-0.5 text-xs text-violet-100">
						{#if noticeToast.kind === 'hit'}{noticeToast.from} strike-olt téged.{:else if noticeToast.kind === 'blocked'}{noticeToast.from} strike-ját nem kaptad meg.{:else if noticeToast.kind === 'bounced'}{noticeToast.from} −500 pontot veszített, te +{noticeToast.amount} pontot kapsz. A pajzs eltűnt.{:else if noticeToast.kind === 'gift'}{noticeToast.from} +{noticeToast.amount} pontot ajándékozott neked.{/if}
					</p>
				</div>
				<button type="button" class="shrink-0 rounded-full px-2 text-violet-200 hover:text-white" aria-label="Értesítés bezárása" onclick={() => (noticeToast = null)}>×</button>
			</div>
		</div>
	{/if}

	<!-- Felső sáv -->
	{#if game && !fatal}
		<header class="border-b border-white/10 bg-black/20">
			<div class="mx-auto flex max-w-4xl flex-wrap items-center justify-between gap-2 px-3 py-3 sm:gap-3 sm:px-4">
				<div class="flex min-w-0 items-center gap-3">
					<PlayerAvatar avatar={game.participant.avatar} size={40} />
					<div class="min-w-0">
						<p class="truncate text-sm font-bold">{game.participant.nickname}</p>
						<p class="truncate text-xs text-violet-200">{game.quiz.title}</p>
					</div>
				</div>
				<div class="flex flex-wrap items-center gap-2 text-sm">
					{#if bonusEnabled}
						<span class="flex items-center gap-0.5 rounded-full bg-white/10 px-3 py-1.5" title="Bónusz: {bonusFilled}/3 helyes válasz" aria-label="Bónusz: {bonusFilled}/3 helyes válasz">
							{#each [0, 1, 2] as i}
								<Zap size={15} class={i < bonusFilled ? 'text-amber-300' : 'text-white/25'} fill={i < bonusFilled ? 'currentColor' : 'none'} />
							{/each}
						</span>
						{#if myBonus.shield > 0}
							<span class="flex items-center gap-1 rounded-full bg-sky-500/30 px-3 py-1.5 font-semibold text-sky-100">
								{#if myBonus.shield === 2}<ShieldCheck size={14} /> Visszapattanó pajzs{:else}<Shield size={14} /> Pajzs{/if}
							</span>
						{/if}
					{/if}
					<span class="flex items-center gap-1 rounded-full bg-white/10 px-3 py-1.5 font-semibold">
						<Trophy size={14} class="text-amber-300" /> {game.rank}. / {game.total_participants}
					</span>
					{#if game.participant.streak >= 2}
						<span class="flex items-center gap-1 rounded-full bg-orange-500/25 px-3 py-1.5 font-semibold text-orange-200">
							<Flame size={14} /> {game.participant.streak}
						</span>
					{/if}
					<span class="rounded-full bg-violet-500/40 px-3 py-1.5 font-bold tabular-nums">
						{game.participant.score} pont
					</span>
				</div>
			</div>
		</header>
	{/if}

	<main class="mx-auto max-w-4xl px-3 py-5 sm:px-4 sm:py-10">
		{#if fatal}
			<div class="mx-auto max-w-md rounded-3xl bg-white p-5 text-center text-slate-900 shadow-xl sm:p-8">
				{#if kicked}
					<span class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-rose-100 text-rose-600"><X size={28} /></span>
					<p class="mt-3 text-lg font-bold">Kitiltottak a játékból</p>
				{:else}
					<p class="text-lg font-bold">Nem tudod folytatni a játékot</p>
				{/if}
				<p class="mt-2 text-sm text-slate-500">{fatal}</p>
				{#if kicked}
					<a href="/" class="btn-primary mt-6">Vissza a főoldalra</a>
				{:else}
					<a href="/join" class="btn-primary mt-6"><DoorOpen size={18} /> Belépés kóddal</a>
				{/if}
			</div>
		{:else if loading}
			<div class="flex justify-center py-24 text-white"><LoaderCircle class="animate-spin" size={40} /></div>
		{:else if waitingNext}
			<div class="py-16"><QuestionLoader /></div>
		{:else if !game}
			<div class="mx-auto max-w-md rounded-3xl bg-white p-5 text-center text-slate-900 shadow-xl sm:p-8">
				<p class="text-lg font-bold">Kapcsolódási hiba</p>
				<p class="mt-2 text-sm text-slate-500">{error || 'Nem sikerült elérni a szervert.'}</p>
				<button type="button" class="btn-primary mt-6" onclick={() => load(true)}>Újrapróbálom</button>
			</div>
		{:else if completed && game.review}
			<!-- EREDMÉNYEK ÉS ÁTTEKINTÉS -->
			{@const review = game.review}
			{@const scored = review.filter((r) => isRevealableType(r.type) && r.my_is_correct !== null)}
			{@const correctCount = scored.filter((r) => r.my_is_correct === true).length}
			{@const accuracy = scored.length > 0 ? Math.round((correctCount / scored.length) * 100) : 0}
			<div class="text-center">
				<div class="mx-auto flex h-28 w-20 items-center justify-center rounded-2xl bg-white/15">
					<PlayerAvatar avatar={game.participant.avatar} size={96} />
				</div>
				<h1 class="mt-4 break-words text-2xl font-extrabold sm:text-3xl">
					{game.session.status === 'finished' ? 'Vége a játéknak!' : 'Minden kérdésre válaszoltál!'}
				</h1>
				<p class="mt-1 text-violet-200">{game.participant.nickname}</p>
				{#if game.session.status !== 'finished'}
					<p class="mt-2 text-xs text-violet-200">A helyezésed még változhat, amíg a hoszt le nem zárja a játékot.</p>
				{/if}

				<div class="mt-6 grid grid-cols-1 gap-3 min-[400px]:grid-cols-3">
					<div class="rounded-2xl bg-white/10 p-3 sm:p-4">
						<p class="text-sm font-semibold text-violet-200">Helyezés</p>
						<p class="mt-1 text-2xl font-extrabold">{game.rank}. <span class="text-sm font-medium text-violet-200">/ {game.total_participants}</span></p>
					</div>
					<div class="rounded-2xl bg-white/10 p-3 sm:p-4">
						<p class="text-sm font-semibold text-violet-200">Pontszám</p>
						<p class="mt-1 text-2xl font-extrabold">{game.participant.score}</p>
					</div>
					<div class="rounded-2xl bg-white/10 p-3 sm:p-4">
						<p class="text-sm font-semibold text-violet-200">Pontosság</p>
						<p class="mt-1 text-2xl font-extrabold">{accuracy}%</p>
					</div>
				</div>

				<div class="mt-6 flex flex-wrap justify-center gap-3">
					<button type="button" class="inline-flex items-center gap-2 rounded-full bg-white px-5 py-2.5 text-sm font-semibold text-violet-700 transition hover:bg-violet-50 sm:px-6 sm:py-3 sm:text-base" onclick={leave}>
						Kilépés
					</button>
				</div>
			</div>

			<h2 class="mt-10 mb-4 text-lg font-bold">Kérdések áttekintése</h2>
			<div class="space-y-4">
				{#each review as r (r.id)}
					<div class="rounded-2xl bg-white p-4 text-slate-900 shadow-lg sm:p-5">
						<div class="flex flex-wrap items-start gap-3">
							<span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-sm font-bold text-white {r.my_is_correct === true ? 'bg-emerald-500' : r.my_is_correct === false ? 'bg-rose-500' : 'bg-slate-400'}">
								{r.index + 1}
							</span>
							<div class="select-guard min-w-0 flex-1 basis-48">
								<div class="break-words font-bold"><RichText text={r.question_text} /></div>
								{#if r.media_url}
									<QuestionImage src={r.media_url} alt="Kérdés képe" style={r.metadata?.media_style} size="sm" class="mt-2" />
								{/if}
							</div>
							{#if r.my_is_correct === true}
								<span class="flex shrink-0 items-center gap-1 rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-bold text-emerald-700"><Check size={14} /> +{r.my_points} pont</span>
							{:else if r.my_is_correct === false}
								<span class="flex shrink-0 items-center gap-1 rounded-full bg-rose-100 px-2.5 py-1 text-xs font-bold text-rose-700"><X size={14} /> 0 pont</span>
							{:else}
								<span class="shrink-0 rounded-full bg-slate-100 px-2.5 py-1 text-xs font-bold text-slate-500">
									{r.type === 'poll' ? 'Szavazat' : r.type === 'slide' ? 'Dia' : r.my_is_correct === null ? 'Nincs értékelve' : 'Válasz'}
								</span>
							{/if}
						</div>

													{#if isOptionType(r.type)}
							<ul class="mt-3 space-y-1.5">
								{#each r.options as option, i}
									{@const isCorrect = isCorrectReviewOption(r.options, r.correct_answers, i)}
									{@const isMine = isMyReviewOption(r.my_answer, i)}
									<li class="flex items-center gap-2 rounded-lg px-3 py-2 text-sm {isCorrect ? 'bg-emerald-50 font-semibold text-emerald-800' : isMine ? 'bg-rose-50 text-rose-800' : 'bg-slate-50 text-slate-600'}">
										{#if isCorrect}<Check size={15} class="shrink-0 text-emerald-600" />{:else if isMine}<X size={15} class="shrink-0 text-rose-600" />{:else}<span class="h-4 w-4 shrink-0"></span>{/if}
										<RichText text={option} class="min-w-0 flex-1" />
										{#if isMine}<span class="shrink-0 text-[11px] font-semibold uppercase opacity-70">A te válaszod</span>{/if}
									</li>
								{/each}
							</ul>
						{:else if r.type !== 'slide'}
							<div class="mt-3 grid grid-cols-1 gap-2 text-sm sm:grid-cols-2">
								<div class="rounded-lg bg-slate-50 px-3 py-2">
									<p class="text-xs text-slate-400">A te válaszod</p>
									<div class="font-semibold {r.my_is_correct ? 'text-emerald-700' : 'text-rose-700'}"><RichText text={answerText(r.type, r.options, r.my_answer, r.metadata)} /></div>
								</div>
								{#if r.my_answer && typeof r.my_answer === 'object' && 'media' in r.my_answer}
									<div class="rounded-lg bg-slate-50 px-3 py-2 sm:col-span-2">
										<p class="text-xs text-slate-400">A te válaszod</p>
										{#if r.type === 'draw'}
											<img src={(r.my_answer as { media: string }).media} alt="Rajzolt válasz" class="mt-1 max-h-64 max-w-full rounded-lg border border-slate-200 bg-white" />
										{:else if r.type === 'audio_response'}
											<audio controls src={(r.my_answer as { media: string }).media} class="mt-1 w-full"></audio>
										{:else}
											<video controls src={(r.my_answer as { media: string }).media} class="mt-1 max-h-64 w-full max-w-full rounded-lg"><track kind="captions" /></video>
										{/if}
									</div>
								{/if}
								<div class="rounded-lg bg-emerald-50 px-3 py-2">
									<p class="text-xs text-emerald-600">{isManualType(r.type) ? 'Értékelés' : 'Helyes válasz'}</p>
									<div class="font-semibold text-emerald-800"><RichText text={correctText(r.type, r.options, r.correct_answers, r.metadata)} /></div>
								</div>
							</div>
						{/if}

						{#if r.explanation}
							<div class="mt-3 rounded-lg bg-violet-50 px-3 py-2 text-sm text-violet-800"><span class="font-semibold">Magyarázat:</span> <RichText text={r.explanation} /></div>
						{/if}
					</div>
				{/each}
			</div>

			{#if game.session.status !== 'finished'}
				<div class="mt-8 rounded-2xl bg-white/10 p-5 text-center text-sm text-violet-100">
					<Hourglass class="mx-auto mb-2" size={20} />
					Várunk a hosztra, hogy lezárja a játékot...
				</div>
			{/if}

		{:else if game.session.status === 'waiting'}
			<!-- VÁRÓTEREM -->
			<div class="mx-auto max-w-md rounded-3xl bg-white p-5 text-center text-slate-900 shadow-xl sm:p-8">
				<div class="mx-auto flex h-32 w-24 items-center justify-center rounded-3xl bg-violet-100">
					<PlayerAvatar avatar={game.participant.avatar} size={112} />
				</div>
				<h1 class="mt-4 text-2xl font-extrabold">Bent vagy a váróteremben!</h1>
				<p class="mt-1 text-slate-500">
					Szia, <b>{game.participant.nickname}</b>! A hoszt hamarosan elindítja a játékot.
				</p>
				<div class="mt-6 animate-pulse rounded-2xl bg-violet-50 px-4 py-3 text-sm font-semibold text-violet-700">
					Várakozás a játék kezdetére...
				</div>
				<p class="mt-4 text-xs text-slate-400">Belépőkód: <span class="font-mono font-bold tracking-widest">{game.session.join_code}</span></p>
			</div>

		{:else if feedback}
			<!-- VISSZAJELZÉS A VÁLASZRA -->
			<div class="mx-auto max-w-2xl">
				<div class="rounded-3xl bg-white p-5 text-center text-slate-900 shadow-xl sm:p-8">
					{#if feedback.is_correct === null}
						<div class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-violet-100 text-violet-600">
							<Check size={34} />
						</div>
						{#if answeredQuestion?.type === 'slide'}
							<h2 class="mt-4 text-2xl font-extrabold">Dia megtekintve</h2>
						{:else if answeredQuestion?.type === 'poll'}
							<h2 class="mt-4 text-2xl font-extrabold">Köszönjük a szavazatodat!</h2>
						{:else if answeredQuestion?.type === 'discussion_board'}
							<h2 class="mt-4 text-2xl font-extrabold">Beszélgetőtábla kész</h2>
							<p class="mt-1 text-sm text-slate-500">Köszönjük a részvételt!</p>
						{:else if feedback.selected_answer === null && answeredQuestion && isManualType(answeredQuestion.type)}
							<h2 class="mt-4 text-2xl font-extrabold">Nem érkezett válasz</h2>
							<p class="mt-1 text-sm text-slate-500">Az idő lejárt, a hoszt értékeli a válaszokat.</p>
						{:else}
							<h2 class="mt-4 text-2xl font-extrabold">Válasz elküldve!</h2>
							<p class="mt-1 text-sm text-slate-500">A válaszodat a hoszt értékeli.</p>
						{/if}
					{:else if feedback.is_correct}
						<div class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-emerald-100 text-emerald-600">
							<Check size={34} />
						</div>
						<h2 class="mt-4 text-2xl font-extrabold text-emerald-600">Helyes válasz!</h2>
						<p class="mt-1 text-3xl font-extrabold text-emerald-600">+{feedback.points_earned} pont</p>
						{#if feedback.applied_power === 'double_points'}
							<p class="mt-1 text-xs font-bold text-amber-600">2× pont szuper képesség érvényesült!</p>
						{:else if feedback.applied_power === 'supersonic'}
							<p class="mt-1 text-xs font-bold text-amber-600">Szuperhang érvényesült: 1,5× pont!</p>
						{:else if feedback.double_points_applied}
							<p class="mt-1 text-xs font-bold text-amber-600">2× pont szuper képesség érvényesült!</p>
						{/if}
					{:else}
						<div class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-rose-100 text-rose-600">
							<X size={34} />
						</div>
						<h2 class="mt-4 text-2xl font-extrabold text-rose-600">Sajnos nem talált!</h2>
						<p class="mt-1 text-sm text-slate-500">Ezúttal nem jár pont.</p>
					{/if}

					{#if answeredQuestion}
						<div class="select-guard mt-4 text-sm font-semibold text-slate-600"><RichText text={answeredQuestion.question_text} /></div>
					{/if}

					{#if feedback.is_correct === null}
						<div class="mt-5 rounded-2xl bg-slate-50 px-4 py-3 text-sm">
							<p class="text-xs font-semibold uppercase tracking-wide text-slate-400">{answeredQuestion?.type === 'poll' ? 'A szavazatod' : 'A válaszod'}</p>
							<div class="mt-0.5 font-bold text-slate-800"><RichText text={answerText(answeredQuestion?.type ?? 'poll', answeredQuestion?.options ?? [], feedback.selected_answer, answeredQuestion?.metadata)} /></div>
						</div>
						{#if answeredQuestion?.type === 'poll' && feedback.poll_counts}
							{@const totalVotes = feedback.poll_total ?? 0}
							<div class="mt-4 space-y-2 text-left text-sm">
								{#each answeredQuestion.options as option, i}
									{@const cnt = Number(feedback.poll_counts?.[String(i)] ?? 0)}
									{@const pct = totalVotes > 0 ? Math.round((cnt / totalVotes) * 100) : 0}
									<div>
										<div class="flex items-center justify-between gap-2">
											<RichText text={option} class="font-semibold text-slate-700" />
											<span class="text-xs font-bold text-slate-600">{pct}% ({cnt})</span>
										</div>
										<div class="mt-1 h-2.5 overflow-hidden rounded-full bg-slate-100">
											<div class="h-full rounded-full bg-violet-500 transition-all duration-500" style="width: {pct}%"></div>
										</div>
									</div>
								{/each}
								<p class="text-center text-xs text-slate-400">{totalVotes} szavazat</p>
							</div>
						{/if}
					{:else}
						{@const fbMeta = feedback.metadata ?? answeredQuestion?.metadata}
						<div class="mt-5 grid grid-cols-1 gap-2 text-left text-sm sm:grid-cols-2">
							<div class="rounded-2xl bg-slate-50 px-4 py-3">
								<p class="text-xs font-semibold uppercase tracking-wide text-slate-400">A te válaszod</p>
								<div class="mt-0.5 font-bold {feedback.is_correct ? 'text-emerald-700' : 'text-rose-700'}"><RichText text={answerText(answeredQuestion?.type ?? 'multiple_choice', answeredQuestion?.options ?? [], feedback.selected_answer, fbMeta)} /></div>
							</div>
							{#if feedback.correct_answers.length > 0 || (feedback.metadata && answeredQuestion && ['match', 'drag_and_drop', 'hotspot', 'drop_down', 'labeling', 'graphing', 'multi_part'].includes(answeredQuestion.type))}
								<div class="rounded-2xl bg-emerald-50 px-4 py-3">
									<p class="text-xs font-semibold uppercase tracking-wide text-emerald-600">Helyes válasz</p>
									<div class="mt-0.5 font-bold text-emerald-800"><RichText text={correctText(answeredQuestion?.type ?? 'multiple_choice', answeredQuestion?.options ?? [], feedback.correct_answers, fbMeta)} /></div>
								</div>
							{/if}
						</div>
					{/if}

					{#if feedback.explanation}
						<div class="mt-4 rounded-2xl bg-violet-50 px-4 py-3 text-sm text-violet-800"><span class="font-semibold">Magyarázat:</span> <RichText text={feedback.explanation} /></div>
					{/if}

					{#if feedback.bonus_awarded || myBonus.choices > 0}
						<div class="mt-4 flex flex-wrap justify-center gap-2">
							<span class="inline-flex items-center gap-1.5 rounded-full bg-amber-100 px-3 py-1.5 text-xs font-bold text-amber-800">
								<Zap size={14} /> 3 jó válasz! Válassz bónuszt: Strike vagy Pajzs
							</span>
						</div>
					{/if}

					<div class="mt-5 flex flex-wrap justify-center gap-2 text-sm text-slate-500">
						<span class="rounded-full bg-slate-100 px-3 py-1">Pontszám: <b class="text-slate-800">{feedback.score}</b></span>
						<span class="rounded-full bg-slate-100 px-3 py-1">Helyezés: <b class="text-slate-800">{feedback.rank}. / {feedback.total_participants}</b></span>
						{#if feedback.streak >= 2}
							<span class="inline-flex items-center gap-1 rounded-full bg-orange-100 px-3 py-1 font-semibold text-orange-700"><Flame size={13} /> {feedback.streak} sorozat</span>
						{/if}
					</div>

					{#if !isHostPaced}
						<button type="button" class="btn-primary mt-6 w-full !py-3.5 !text-base" onclick={nextQuestion}>
							{feedback.finished_all_questions ? 'Eredmények megtekintése' : 'Következő kérdés'}
							<ArrowRight size={18} />
						</button>
					{:else}
						<div class="mt-6 flex flex-col items-center gap-2 rounded-2xl bg-violet-50 px-4 py-5 text-center" role="status" aria-live="polite">
							<LoaderCircle class="animate-spin text-violet-600 motion-reduce:animate-none" size={26} />
							<p class="text-sm font-bold text-violet-800">A következő kérdésre várunk…</p>
							<p class="text-xs text-violet-500">A hoszt hamarosan továbblép.</p>
							<div class="mt-1 flex items-center gap-1.5" aria-hidden="true">
								{#each [0, 1, 2] as i}
									<span class="h-2 w-2 animate-bounce rounded-full bg-violet-400 motion-reduce:animate-none" style="animation-delay: {i * 140}ms"></span>
								{/each}
							</div>
						</div>
					{/if}
				</div>
				{#if bonusEnabled}
					<BonusBar bonus={myBonus} players={game.players} busy={bonusBusy} error={bonusError} result={bonusResult} onStrike={strikeTarget} onShield={chooseShield} onSuperStrike={sendSuperStrike} />
				{/if}
			</div>

		{:else if question}
			<!-- AKTÍV KÉRDÉS -->
			{#if question.type === 'slide'}
				<!-- INFORMÁCIÓS DIA -->
				<div class="rounded-3xl bg-white p-4 text-slate-900 shadow-xl sm:p-8">
					<p class="text-xs font-bold uppercase tracking-wide text-violet-600">Információs dia</p>
					<h2 class="select-guard mt-2 break-words text-xl font-extrabold leading-snug sm:text-3xl"><RichText text={question.question_text} /></h2>
					{#if question.media_url}
						{#if /\.(mp4|webm|ogg)(\?.*)?$/i.test(question.media_url) || question.media_url.includes('video')}
							<video controls src={question.media_url} class="mt-4 max-h-72 w-full max-w-full rounded-xl bg-black"><track kind="captions" /></video>
						{:else}
							<QuestionImage src={question.media_url} alt="Dia képe" style={question.metadata?.media_style} size="lg" class="select-guard mt-4" />
						{/if}
					{/if}
					{#if typeof question.metadata?.body === 'string' && question.metadata.body}
						<div class="select-guard mt-4 text-lg leading-relaxed text-slate-700"><RichText text={String(question.metadata.body)} /></div>
					{/if}
					{#if isHostPaced}
						<p class="mt-6 flex items-center justify-center gap-2 text-sm text-slate-400">
							<LoaderCircle class="animate-spin" size={16} /> A hoszt lépteti tovább...
						</p>
					{:else}
						<button type="button" class="btn-primary mt-6 w-full !py-3.5 !text-base" disabled={submitting} onclick={() => submit('seen')}>
							{#if submitting}<LoaderCircle class="animate-spin" size={18} />{:else}<ArrowRight size={18} />{/if}
							Tovább
						</button>
					{/if}
				</div>
			{:else if question.type === 'discussion_board'}
				<!-- BESZÉLGETŐTÁBLA -->
				<div class="rounded-3xl bg-white p-4 text-slate-900 shadow-xl sm:p-8">
					<div class="flex flex-wrap items-center justify-between gap-2 text-sm text-slate-500">
						<span class="rounded-full bg-violet-100 px-3 py-1 text-xs font-bold text-violet-700">
							Beszélgetőtábla · Kérdés {(question.index ?? 0) + 1} / {game.session.question_count}
						</span>
						<span>{board?.total_posts ?? 0} bejegyzés</span>
					</div>
					<h2 class="select-guard mt-4 break-words text-xl font-extrabold leading-snug sm:text-3xl"><RichText text={question.question_text} /></h2>
					{#if question.media_url}
						<QuestionImage src={question.media_url} alt="Kérdés képe" style={question.metadata?.media_style} size="md" class="select-guard mt-4" />
					{/if}

					{#if boardError}
						<p class="mt-4 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-base font-semibold text-rose-700">{boardError}</p>
					{/if}

					{#if board}
						{#if board.can_post && !question.already_answered}
							<form class="mt-5" onsubmit={submitPost}>
								<div class="flex flex-col gap-2 sm:flex-row">
									<input class="input !py-3" maxlength="500" placeholder="Írd meg a véleményed..." bind:value={boardPost} disabled={boardBusy} />
									<button type="submit" class="btn-primary shrink-0 !py-3" disabled={boardBusy || !boardPost.trim()}>
										{#if boardBusy}<LoaderCircle class="animate-spin" size={16} />{:else}<Send size={16} />{/if}
										Bejegyzés
									</button>
								</div>
							</form>
						{/if}

						{#if board.posts.length === 0}
							<p class="mt-6 rounded-2xl bg-slate-50 px-4 py-6 text-center text-sm text-slate-500">Még nincs bejegyzés. Legyél te az első!</p>
						{:else}
							<ul class="mt-5 space-y-3">
								{#each board.posts as post (post.id)}
									<li class="rounded-2xl border border-slate-100 bg-slate-50/70 p-3 sm:p-4">
										<div class="flex items-start gap-3">
											<PlayerAvatar avatar={post.avatar} size={30} headOnly />
											<div class="min-w-0 flex-1">
												<p class="text-sm font-bold text-slate-800">{post.nickname}</p>
												<p class="mt-0.5 break-words whitespace-pre-line text-sm text-slate-700">{post.body}</p>
											</div>
										</div>
										<div class="mt-2 flex flex-wrap items-center gap-2">
											<button type="button" class="inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-semibold transition {post.liked_by_me ? 'bg-violet-600 text-white' : 'bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-violet-50'}" disabled={boardBusy} onclick={() => toggleLike(post.id)}>
												<ThumbsUp size={13} /> {post.likes}
											</button>
											{#if board.allow_comments}
												<span class="text-xs text-slate-400"><MessageCircle size={13} class="inline" /> {post.comments.length} hozzászólás</span>
											{/if}
										</div>
										{#if board.allow_comments}
											{#if post.comments.length > 0}
												<ul class="mt-2 space-y-1.5 border-l-2 border-slate-200 pl-3">
													{#each post.comments as c (c.id)}
														<li class="text-sm text-slate-600"><span class="font-semibold text-slate-800">{c.nickname}:</span> {c.body}</li>
													{/each}
												</ul>
											{/if}
											{#if !question.already_answered}
												<form class="mt-2 flex gap-2" onsubmit={(e) => submitComment(e, post.id)}>
													<input class="input !py-1.5 !text-xs" maxlength="300" placeholder="Hozzászólás..." value={boardComment[post.id] ?? ''} oninput={(e) => (boardComment = { ...boardComment, [post.id]: e.currentTarget.value })} disabled={boardBusy} />
													<button type="submit" class="btn-secondary shrink-0 !px-3 !py-1.5 !text-xs" disabled={boardBusy || !(boardComment[post.id] ?? '').trim()}>Küldés</button>
												</form>
											{/if}
										{/if}
									</li>
								{/each}
							</ul>
						{/if}
					{/if}

					{#if isHostPaced}
						<p class="mt-5 flex items-center justify-center gap-2 text-sm text-slate-400">
							<LoaderCircle class="animate-spin" size={16} /> A hoszt lépteti tovább...
						</p>
					{:else if !question.already_answered}
						<button type="button" class="btn-primary mt-6 w-full !py-3.5 !text-base" disabled={submitting} onclick={() => submit('seen')}>
							{#if submitting}<LoaderCircle class="animate-spin" size={18} />{:else}<ArrowRight size={18} />{/if}
							Befejezés
						</button>
					{/if}
				</div>
			{:else if question.revealed}
				<!-- HELYES VÁLASZ FELFEDVE -->
				<div class="mx-auto max-w-2xl">
					<div class="rounded-3xl bg-white p-5 text-center text-slate-900 shadow-xl sm:p-8">
						{#if question.already_answered && question.my_is_correct === true}
							<div class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-emerald-100 text-emerald-600">
								<Check size={34} />
							</div>
							<h2 class="mt-4 text-2xl font-extrabold text-emerald-600">Helyes válasz!</h2>
							<p class="mt-1 text-3xl font-extrabold text-emerald-600">+{question.my_points ?? 0} pont</p>
						{:else if question.already_answered && question.my_is_correct === false}
							<div class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-rose-100 text-rose-600">
								<X size={34} />
							</div>
							<h2 class="mt-4 text-2xl font-extrabold text-rose-600">Sajnos nem talált!</h2>
						{:else}
							<div class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-violet-100 text-violet-600">
								<Eye size={30} />
							</div>
							<h2 class="mt-4 text-2xl font-extrabold">A hoszt felfedte a helyes választ</h2>
							{#if !question.already_answered}
								<p class="mt-1 text-sm text-slate-500">Erre a kérdésre nem adtál választ.</p>
							{/if}
						{/if}

						{#if isRevealableType(question.type)}
							<div class="mt-5 rounded-2xl bg-emerald-50 px-4 py-3 text-sm">
								<p class="text-xs font-semibold uppercase tracking-wide text-emerald-600">Helyes válasz</p>
								<div class="mt-0.5 font-bold text-emerald-800"><RichText text={correctText(question.type, question.options, question.correct_answers ?? [], question.metadata)} /></div>
							</div>
						{/if}
						{#if question.explanation}
							<div class="mt-4 rounded-2xl bg-violet-50 px-4 py-3 text-sm text-violet-800"><span class="font-semibold">Magyarázat:</span> <RichText text={question.explanation} /></div>
						{/if}

						<div class="mt-6 flex flex-col items-center gap-2 rounded-2xl bg-violet-50 px-4 py-5 text-center" role="status" aria-live="polite">
							<LoaderCircle class="animate-spin text-violet-600 motion-reduce:animate-none" size={26} />
							<p class="text-sm font-bold text-violet-800">A következő kérdésre várunk…</p>
							<p class="text-xs text-violet-500">A hoszt hamarosan továbblép.</p>
							<div class="mt-1 flex items-center gap-1.5" aria-hidden="true">
								{#each [0, 1, 2] as i}
									<span class="h-2 w-2 animate-bounce rounded-full bg-violet-400 motion-reduce:animate-none" style="animation-delay: {i * 140}ms"></span>
								{/each}
							</div>
						</div>
					</div>
				</div>
			{:else if paused && !question.already_answered}
				<!-- SZÜNETELTETVE -->
				<div class="mx-auto max-w-md rounded-3xl bg-white p-5 text-center text-slate-900 shadow-xl sm:p-8">
					<div class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-amber-100 text-amber-600">
						<Pause size={32} />
					</div>
					<h2 class="mt-4 text-2xl font-extrabold">Az időzítő szünetel</h2>
					<p class="mt-1 text-slate-500">A hoszt szüneteltette a kérdést. Hamarosan folytatjuk.</p>
					<p class="mt-4 inline-flex items-center gap-2 rounded-full bg-slate-100 px-4 py-1.5 text-sm font-bold text-slate-700">
						<Clock size={15} /> {remainingSec} mp van hátra
					</p>
				</div>
			{:else if question.already_answered}
				<div class="mx-auto max-w-md rounded-3xl bg-white p-5 text-center text-slate-900 shadow-xl sm:p-8">
					<div class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-emerald-100 text-emerald-600">
						<Check size={34} />
					</div>
					<h2 class="mt-4 text-2xl font-extrabold">Válasz elküldve!</h2>
					{#if question.type === 'poll'}
						<p class="mt-1 text-slate-500">Köszönjük a szavazatodat.</p>
					{:else}
						<p class="mt-1 text-sm font-bold text-violet-700">A következő kérdésre várunk…</p>
						<p class="mt-1 text-xs text-slate-500">A hoszt hamarosan továbblép.</p>
					{/if}
					<LoaderCircle class="mx-auto mt-4 animate-spin text-violet-500 motion-reduce:animate-none" size={22} />
				</div>
			{:else}
				<div class="rounded-3xl bg-white p-4 text-slate-900 shadow-xl sm:p-8">
					<div class="flex flex-wrap items-center justify-between gap-2 text-sm text-slate-500">
						<span class="rounded-full bg-violet-100 px-3 py-1 text-xs font-bold text-violet-700">
							Kérdés {(question.index ?? 0) + 1} / {game.session.question_count}
						</span>
						<span class="flex items-center gap-1 font-bold {remainingSec <= 5 ? 'text-rose-600' : 'text-slate-600'}">
							<Clock size={16} /> {remainingSec} mp
						</span>
					</div>

					<!-- Időzítő sáv -->
					<div class="mt-3 h-3 overflow-hidden rounded-full bg-slate-100">
						<div
							class="h-full rounded-full transition-all duration-100 {remainingSec <= 5 ? 'bg-rose-500' : 'bg-violet-500'}"
							style="width: {Math.min(100, (remainingMs / Math.max(1, question.time_limit * 1000)) * 100)}%"
						></div>
					</div>

					{#if activePower}
						<p class="mt-3 inline-flex flex-wrap items-center gap-1.5 rounded-full bg-amber-100 px-3 py-1 text-xs font-bold text-amber-800">
							<Zap size={13} /> {POWERUP_LABELS[activePower] ?? activePower} aktív
							<span class="font-medium text-amber-700">· {POWERUP_DESCRIPTIONS[activePower] ?? ''}</span>
						</p>
					{/if}

					<h2 class="select-guard mt-5 break-words text-xl font-extrabold leading-snug sm:text-3xl"><RichText text={question.question_text} /></h2>
					{#if question.media_url}
						<QuestionImage src={question.media_url} alt="Kérdés képe" style={question.metadata?.media_style} size="md" class="select-guard mt-4" />
					{/if}

					{#if answerError}
						<p class="mt-4 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-base font-semibold text-rose-700">{answerError}</p>
					{/if}

					<div class="mt-6">
						{#if question.type === 'fill_in_the_blank'}
							<form class="flex flex-col gap-3 sm:flex-row" onsubmit={submitFill}>
								<input
									class="input !py-3.5 !text-lg"
									placeholder="Írd be a választ..."
									maxlength="300"
									autocomplete="off"
									disabled={submitting}
									bind:value={fillText}
								/>
								<button type="submit" class="btn-primary !py-3.5" disabled={submitting}>
									{#if submitting}<LoaderCircle class="animate-spin" size={18} />{:else}<Send size={18} />{/if}
									Beküldés
								</button>
							</form>
						{:else if question.type === 'open_ended'}
							<form class="space-y-3" onsubmit={submitOpen}>
								<textarea
									class="input min-h-32 !py-3.5 !text-base"
									placeholder="Írd ide a válaszod..."
									maxlength="5000"
									disabled={submitting}
									bind:value={openText}
								></textarea>
								<button type="submit" class="btn-primary w-full !py-3.5" disabled={submitting}>
									{#if submitting}<LoaderCircle class="animate-spin" size={18} />{:else}<Send size={18} />{/if}
									Válasz beküldése
								</button>
							</form>
						{:else if question.type === 'reorder'}
							<p class="mb-3 text-sm text-slate-500">Húzd a elemeket a helyes sorrendbe, vagy használd a nyilakat.</p>
							<ul class="space-y-2">
								{#each reorderOrder as originalIndex, pos (originalIndex)}
									<li
										class="flex items-center gap-2 rounded-2xl border-2 border-slate-200 bg-white px-3 py-3 text-slate-900 {dragReorderIndex === pos ? 'opacity-50' : ''}"
										draggable={!submitting}
										ondragstart={() => (dragReorderIndex = pos)}
										ondragover={(e) => e.preventDefault()}
										ondrop={() => dropReorder(pos)}
										ondragend={() => (dragReorderIndex = null)}
									>
										<span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-violet-100 text-sm font-bold text-violet-700">{pos + 1}</span>
										<RichText text={question.options[originalIndex]} class="min-w-0 flex-1 font-semibold" />
										<button type="button" class="btn-ghost !px-2" disabled={pos === 0 || submitting} onclick={() => moveReorder(pos, -1)} aria-label="Feljebb">↑</button>
										<button type="button" class="btn-ghost !px-2" disabled={pos === reorderOrder.length - 1 || submitting} onclick={() => moveReorder(pos, 1)} aria-label="Lejjebb">↓</button>
									</li>
								{/each}
							</ul>
							<button type="button" class="btn-primary mt-4 w-full !py-3.5 !text-base" disabled={submitting} onclick={submitReorder}>
								{#if submitting}<LoaderCircle class="animate-spin" size={18} />{:else}<Send size={18} />{/if}
								Sorrend beküldése
							</button>
						{:else if question.type === 'match'}
							<p class="mb-3 text-sm text-slate-500">Válaszd ki minden bal oldali elemhez a hozzá tartozó jobb oldali elemet.</p>
							<div class="space-y-3">
								{#each (question.metadata?.lefts ?? []) as left, i}
									<div class="flex flex-col gap-2 rounded-2xl border-2 border-slate-200 p-3 sm:flex-row sm:items-center">
										<RichText text={left} class="min-w-0 flex-1 font-semibold text-slate-800" />
										<select
											class="input !w-full sm:!w-56"
											value={selectedMatch[i] ?? ''}
											disabled={submitting}
											onchange={(e) => setMatch(i, e.currentTarget.value)}
											aria-label={`${left} párja`}
										>
											<option value="">Válassz...</option>
											{#each (question.metadata?.rights ?? []) as right}
												<option value={right}>{right}</option>
											{/each}
										</select>
									</div>
								{/each}
							</div>
							<button type="button" class="btn-primary mt-4 w-full !py-3.5 !text-base" disabled={submitting} onclick={submitMatch}>
								{#if submitting}<LoaderCircle class="animate-spin" size={18} />{:else}<Send size={18} />{/if}
								Párosítás beküldése
							</button>
						{:else if question.type === 'drag_and_drop'}
							<p class="mb-3 text-sm text-slate-500">Húzd a szavakat a helyükre, vagy kattints egy szóra, majd egy üres helyre.</p>
							<div class="mb-4 flex flex-wrap gap-2">
								{#each question.options as chip}
									<button
										type="button"
										class="btn-still rounded-xl border-2 px-3 py-2 font-semibold transition {activeChip === chip ? 'border-violet-600 bg-violet-600 text-white' : dndSelections.includes(chip) ? 'border-slate-200 bg-slate-100 text-slate-400' : 'border-slate-300 bg-white text-slate-800 hover:border-violet-400'}"
										draggable={!submitting}
										ondragstart={(e) => e.dataTransfer?.setData('text/plain', chip)}
										disabled={submitting}
										onclick={() => (activeChip = activeChip === chip ? null : chip)}
									>
										<RichText text={chip} />
									</button>
								{/each}
							</div>
							<div class="flex flex-wrap items-center gap-x-2 gap-y-3 rounded-2xl bg-slate-50 p-4 text-lg font-semibold leading-relaxed text-slate-800">
								{#each (question.metadata?.template ?? '').split('___') as part, i}
									<RichText text={part} />
									{#if i < (question.metadata?.blank_count ?? 0)}
										<button
											type="button"
											class="btn-still inline-flex min-w-24 items-center justify-center rounded-xl border-2 border-dashed px-3 py-1.5 text-base font-bold transition {dndSelections[i] ? 'border-violet-500 bg-violet-100 text-violet-800' : activeChip ? 'border-violet-400 bg-white text-violet-600' : 'border-slate-300 bg-white text-slate-400'}"
											disabled={submitting}
											ondragover={(e) => e.preventDefault()}
											ondrop={(e) => onChipDrop(i, e)}
											onclick={() => placeChipInBlank(i)}
										>
											{dndSelections[i] || '___'}
										</button>
									{/if}
								{/each}
							</div>
							<button type="button" class="btn-primary mt-4 w-full !py-3.5 !text-base" disabled={submitting} onclick={submitDnd}>
								{#if submitting}<LoaderCircle class="animate-spin" size={18} />{:else}<Send size={18} />{/if}
								Válasz beküldése
							</button>
						{:else if question.type === 'hotspot'}
							<p class="mb-3 text-sm text-slate-500">Kattints a képen arra a pontra, amelyre a kérdés vonatkozik.</p>
							<div class="relative overflow-hidden rounded-2xl border-2 border-slate-200 bg-slate-50">
								<button
									type="button"
									class="btn-still block w-full cursor-crosshair border-0 bg-transparent p-0"
									onclick={hotspotClick}
									aria-label="Válassz pontot a képen"
								>
									<img
										src={String(question.metadata?.image_url ?? question.media_url ?? '')}
										alt="Hotspot kép"
										class="block w-full select-none"
										draggable="false"
									/>
								</button>
								{#if hotspotPick}
									<span
										class="pointer-events-none absolute h-6 w-6 -translate-x-1/2 -translate-y-1/2 rounded-full border-4 border-rose-500 bg-rose-500/30"
										style="left: {hotspotPick.x}%; top: {hotspotPick.y}%"
									></span>
								{/if}
							</div>
							{#if hotspotPick}
								<p class="mt-2 text-xs text-slate-500">Kijelölt pont: {hotspotPick.x}%, {hotspotPick.y}%</p>
							{/if}
							<button type="button" class="btn-primary mt-4 w-full !py-3.5 !text-base" disabled={submitting} onclick={submitHotspot}>
								{#if submitting}<LoaderCircle class="animate-spin" size={18} />{:else}<Send size={18} />{/if}
								Válasz beküldése
							</button>
						{:else if question.type === 'draw'}
							<p class="mb-3 text-sm text-slate-500">Rajzolj a táblára az egérrel vagy az ujjaddal.</p>
							<canvas
								class="block w-full touch-none rounded-2xl border-2 border-slate-200 bg-white"
								width={Number(question.metadata?.width ?? 800)}
								height={Number(question.metadata?.height ?? 500)}
								style="aspect-ratio: {Number(question.metadata?.width ?? 800)} / {Number(question.metadata?.height ?? 500)}"
								use:initCanvas
								onpointerdown={drawStart}
								onpointermove={drawMove}
								onpointerup={drawEnd}
								onpointerleave={drawEnd}
							></canvas>
							<div class="mt-3 flex flex-wrap gap-2">
								<button type="button" class="btn-secondary !py-2" disabled={submitting} onclick={clearCanvas}><Eraser size={16} /> Törlés</button>
								<button type="button" class="btn-primary !py-2" disabled={submitting || !hasDrawn} onclick={submitDraw}>
									{#if submitting}<LoaderCircle class="animate-spin" size={18} />{:else}<Send size={18} />{/if}
									Rajz beküldése
								</button>
							</div>
						{:else if question.type === 'audio_response' || question.type === 'video_response'}
							<p class="mb-3 text-sm text-slate-500">
								{question.type === 'audio_response' ? 'Készíts hangfelvételt' : 'Készíts videófelvételt'} (max. {Number(question.metadata?.max_seconds ?? 30)} mp).
							</p>
							{#if recordError}<p class="mb-3 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-base font-semibold text-rose-700">{recordError}</p>{/if}
							<div class="flex flex-wrap items-center gap-3">
								{#if !recording}
									<button type="button" class="btn-primary !py-3" disabled={submitting} onclick={startRecording}>
										{#if question.type === 'video_response'}<Video size={18} />{:else}<Mic size={18} />{/if}
										{recordedBlob ? 'Újrafelvétel' : 'Felvétel indítása'}
									</button>
								{:else}
									<button type="button" class="rounded-xl bg-rose-600 px-5 py-3 font-bold text-white" onclick={stopRecording}>
										■ Leállítás ({recordSec} mp)
									</button>
								{/if}
								{#if recordedBlob && !recording}
									<button type="button" class="btn-secondary !py-3" disabled={submitting} onclick={submitRecorded}>
										{#if submitting}<LoaderCircle class="animate-spin" size={18} />{:else}<Send size={18} />{/if}
										Felvétel beküldése
									</button>
								{/if}
							</div>
							{#if recordedPreviewUrl && !recording}
								<div class="mt-4">
									{#if question.type === 'video_response'}
										<video controls src={recordedPreviewUrl} class="max-h-64 w-full rounded-xl bg-black"><track kind="captions" /></video>
									{:else}
										<audio controls src={recordedPreviewUrl} class="w-full"></audio>
									{/if}
								</div>
							{/if}
						{:else if question.type === 'hot_text'}
							<p class="mb-3 text-sm text-slate-500">Kattints a szöveg azon részeire, amelyekre a kérdés vonatkozik{question.metadata?.partial_scoring !== false ? ' (részpontszám is jár)' : ''}.</p>
							<div class="flex flex-wrap items-center gap-2 rounded-2xl bg-slate-50 p-4 text-lg font-semibold leading-relaxed text-slate-800">
								{#each question.options as option, i}
									{@const active = selectedMulti.includes(i)}
									<button
										type="button"
										class="btn-still inline-flex items-center gap-1.5 rounded-xl border-2 px-3 py-1.5 text-base font-semibold transition {active ? 'border-violet-600 bg-violet-600 text-white' : 'border-slate-200 bg-white text-slate-800 hover:border-violet-300'}"
										disabled={submitting}
										onclick={() => toggleMulti(i)}
									>
										<span class="text-[11px] font-bold opacity-60">{i + 1}.</span>
										<RichText text={option} />
									</button>
								{/each}
							</div>
							<button type="button" class="btn-primary mt-4 w-full !py-3.5 !text-base" disabled={submitting} onclick={submitMulti}>
								{#if submitting}<LoaderCircle class="animate-spin" size={18} />{:else}<Send size={18} />{/if}
								Kijelölés beküldése
							</button>
						{:else if question.type === 'math_response'}
							<p class="mb-3 text-sm text-slate-500">Írd be a választ számként, törtként vagy kifejezésként (pl. <b>3/2</b>, <b>1.5</b>, <b>x^2-1</b>).{question.metadata?.equivalence !== false ? ' Az egyenértékű alak is elfogadható.' : ''}</p>
							<form class="flex flex-col gap-3 sm:flex-row" onsubmit={submitMath}>
								<input class="input !py-3.5 !text-lg" placeholder="Pl. 3/2" maxlength="200" autocomplete="off" disabled={submitting} bind:value={mathText} />
								<button type="submit" class="btn-primary !py-3.5" disabled={submitting}>
									{#if submitting}<LoaderCircle class="animate-spin" size={18} />{:else}<Send size={18} />{/if}
									Beküldés
								</button>
							</form>
						{:else if question.type === 'graphing'}
							{@const gmeta = question.metadata ?? {}}
							{@const grange = Number(gmeta.range ?? 10)}
							{@const gtype = gmeta.graph_type ?? 'point'}
							{@const gneed = Number(gmeta.required_points ?? (gtype === 'linear' ? 2 : gtype === 'quadratic' ? 3 : gtype === 'exponential' ? 2 : 1))}
							{@const gstep = grange >= 20 ? 2 : 1}
							<p class="mb-3 text-sm text-slate-500">
								{gtype === 'point' ? 'Kattints a grafikon azon pontjára, ahová a megoldás esik.' : gtype === 'linear' ? 'Jelölj meg 2 pontot az egyenesen.' : gtype === 'quadratic' ? 'Jelölj meg 3 pontot a parabolán.' : 'Jelölj meg 2 pontot a görbén.'}
								({graphPoints.length} / {gneed} pont)
							</p>
							<button type="button" class="block aspect-square w-full max-w-md cursor-crosshair touch-none overflow-hidden rounded-2xl border-2 border-slate-200 bg-white p-0" onclick={graphClick} aria-label="Grafikon – kattints a pont megjelöléséhez">
							<svg viewBox="0 0 100 100" class="pointer-events-none block h-full w-full select-none" aria-hidden="true">
								{#each Array.from({ length: Math.round((2 * grange) / gstep) + 1 }) as _, gi}
									{@const val = -grange + gi * gstep}
									{@const pos = ((val + grange) / (2 * grange)) * 100}
									<line x1={pos} y1="0" x2={pos} y2="100" stroke={val === 0 ? '#94a3b8' : '#e2e8f0'} stroke-width={val === 0 ? 0.7 : 0.3} />
									<line x1="0" y1={100 - pos} x2="100" y2={100 - pos} stroke={val === 0 ? '#94a3b8' : '#e2e8f0'} stroke-width={val === 0 ? 0.7 : 0.3} />
								{/each}
								{#each graphPoints as gp}
									<circle cx={((gp.x + grange) / (2 * grange)) * 100} cy={((grange - gp.y) / (2 * grange)) * 100} r="1.7" fill="#7c3aed" />
								{/each}
							</svg>
							</button>
							<p class="mt-1 text-xs text-slate-400">Tartomány: -{grange} … +{grange} (x és y tengely)</p>
							<div class="mt-3 flex flex-wrap gap-2">
								<button type="button" class="btn-secondary !py-2" disabled={submitting || graphPoints.length === 0} onclick={() => (graphPoints = [])}>Törlés</button>
								<button type="button" class="btn-primary !py-2" disabled={submitting || graphPoints.length !== gneed} onclick={submitGraphing}>
									{#if submitting}<LoaderCircle class="animate-spin" size={18} />{:else}<Send size={18} />{/if}
									Grafikon beküldése
								</button>
							</div>
						{:else if question.type === 'categorize'}
							{@const cgroups = Array.isArray(question.metadata?.groups) ? question.metadata!.groups! : []}
							{@const citems = Array.isArray(question.metadata?.items) ? question.metadata!.items! : []}
							<p class="mb-3 text-sm text-slate-500">Kattints egy elemre, majd arra a csoportra, ahová tartozik. Kattints újra egy csoportra, ha át szeretnéd tenni.</p>
							<div class="space-y-1">
								{#each citems as it, i}
									{@const assigned = catAssign[i] ?? -1}
									<button
										type="button"
										class="btn-still mr-2 mb-2 inline-flex items-center gap-2 rounded-xl border-2 px-3 py-2 text-sm font-semibold transition {activeCatItem === i ? 'border-violet-600 bg-violet-600 text-white' : assigned >= 0 ? 'border-emerald-300 bg-emerald-50 text-emerald-800' : 'border-slate-300 bg-white text-slate-800 hover:border-violet-300'}"
										draggable={!submitting}
										ondragstart={(e) => e.dataTransfer?.setData('text/plain', String(i))}
										disabled={submitting}
										onclick={() => (activeCatItem = activeCatItem === i ? null : i)}
									>
										<RichText text={itemText(it)} />
										{#if assigned >= 0 && activeCatItem !== i}<span class="rounded-full bg-white/70 px-2 py-0.5 text-[11px] font-bold text-emerald-700"><RichText text={cgroups[assigned]} /></span>{/if}
									</button>
								{/each}
							</div>
							<div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
								{#each cgroups as groupName, gi}
									<button
										type="button"
										class="btn-still rounded-2xl border-2 border-dashed p-3 text-left transition {activeCatItem !== null ? 'border-violet-400 bg-violet-50/60 hover:bg-violet-50' : 'border-slate-200 bg-slate-50'}"
										disabled={submitting}
										ondragover={(e) => e.preventDefault()}
										ondrop={(e) => { e.preventDefault(); const raw = e.dataTransfer?.getData('text/plain') ?? ''; const idx = parseInt(raw, 10); if (Number.isFinite(idx)) assignCat(idx, gi); }}
										onclick={() => { if (activeCatItem !== null) assignCat(activeCatItem, gi); }}
									>
										<div class="text-sm font-bold text-slate-800"><RichText text={groupName} /></div>
										{#if activeCatItem !== null}
											<p class="mt-1 text-xs text-slate-500">Kattints ide a(z) „{itemText(citems[activeCatItem])}” elemhez</p>
										{/if}
									</button>
								{/each}
							</div>
							<button type="button" class="btn-primary mt-4 w-full !py-3.5 !text-base" disabled={submitting} onclick={submitCategorize}>
								{#if submitting}<LoaderCircle class="animate-spin" size={18} />{:else}<Send size={18} />{/if}
								Kategorizálás beküldése
							</button>
						{:else if question.type === 'drop_down'}
							{@const dmeta = question.metadata ?? {}}
							{@const dtemplate = String(dmeta.template ?? '')}
							{@const dcount = Number(dmeta.blank_count ?? 0)}
							{@const dblanks = Array.isArray(dmeta.dropdown_blanks) ? dmeta.dropdown_blanks : []}
							<div class="flex flex-wrap items-center gap-x-2 gap-y-3 rounded-2xl bg-slate-50 p-4 text-lg font-semibold leading-relaxed text-slate-800">
								{#each dtemplate.split('___') as part, i}
									<RichText text={part} />
									{#if i < dcount}
										<select
											class="input !w-auto !py-1.5 !text-base"
											value={ddChoice[i] ?? ''}
											disabled={submitting}
											onchange={(e) => { const next = [...ddChoice]; next[i] = e.currentTarget.value; ddChoice = next; }}
											aria-label={`${i + 1}. hely`}
										>
											<option value="" disabled>Válassz...</option>
											{#each (Array.isArray(dblanks[i]?.options) ? dblanks[i]!.options! : []) as opt}
												<option value={opt}>{opt}</option>
											{/each}
										</select>
									{/if}
								{/each}
							</div>
							<button type="button" class="btn-primary mt-4 w-full !py-3.5 !text-base" disabled={submitting} onclick={submitDropDown}>
								{#if submitting}<LoaderCircle class="animate-spin" size={18} />{:else}<Send size={18} />{/if}
								Válaszok beküldése
							</button>
						{:else if question.type === 'labeling'}
							{@const lmeta = question.metadata ?? {}}
							{@const lpins = Array.isArray(lmeta.pins) ? lmeta.pins : []}
							<p class="mb-3 text-sm text-slate-500">Húzd a címkét a megfelelő pontra, vagy kattints egy címkére, majd egy pontra.</p>
							<div class="relative overflow-hidden rounded-2xl border-2 border-slate-200 bg-slate-50">
								<img src={String(lmeta.image_url ?? question.media_url ?? '')} alt="Feliratozandó kép" class="block w-full select-none" draggable="false" />
								{#each lpins as pin, pi}
									<button
										type="button"
										class="btn-still absolute flex min-w-8 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full border-2 px-2 py-1 text-xs font-bold shadow-md transition {labelAssign[pi] ? 'border-emerald-600 bg-emerald-500 text-white' : 'border-violet-500 bg-white text-violet-700 hover:bg-violet-50'}"
										style="left: {pin.x}%; top: {pin.y}%;"
										disabled={submitting}
										ondragover={(e) => e.preventDefault()}
										ondrop={(e) => onPinDrop(pi, e)}
										onclick={() => pinClick(pi)}
										aria-label={`${pi + 1}. pont`}
									>
										{labelAssign[pi] || pi + 1}
									</button>
								{/each}
							</div>
							<div class="mt-4 flex flex-wrap gap-2">
								{#each question.options as option}
									{@const used = labelAssign.includes(option)}
									<button
										type="button"
										class="btn-still rounded-xl border-2 px-3 py-2 text-sm font-semibold transition {activeLabel === option ? 'border-violet-600 bg-violet-600 text-white' : used ? 'border-slate-200 bg-slate-100 text-slate-400' : 'border-slate-300 bg-white text-slate-800 hover:border-violet-400'}"
										draggable={!submitting && !used}
										ondragstart={(e) => e.dataTransfer?.setData('text/plain', option)}
										disabled={submitting || used}
										onclick={() => (activeLabel = activeLabel === option ? null : option)}
									>
										<RichText text={option} />
									</button>
								{/each}
							</div>
							<button type="button" class="btn-primary mt-4 w-full !py-3.5 !text-base" disabled={submitting} onclick={submitLabeling}>
								{#if submitting}<LoaderCircle class="animate-spin" size={18} />{:else}<Send size={18} />{/if}
								Feliratok beküldése
							</button>
						{:else if question.type === 'multi_part'}
							{@const mpMeta = question.metadata ?? {}}
							{@const mpList = Array.isArray(mpMeta.parts) ? (mpMeta.parts as MultiPartQuestion[]) : []}
							<div class="space-y-4">
								{#each mpList as part, pi}
									<div class="rounded-2xl border border-slate-200 bg-slate-50/60 p-3 text-left sm:p-4">
										<p class="flex items-start gap-2 text-sm font-bold text-slate-800">
											<span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-violet-600 text-xs text-white">{String.fromCharCode(65 + pi)}</span>
											<RichText text={part.question_text} class="min-w-0 flex-1" />
										</p>
										{#if part.type === 'multiple_choice' || part.type === 'true_false'}
											<div class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2">
												{#each part.options as opt, oi}
													<button
														type="button"
														class="btn-still rounded-xl border-2 px-3 py-2 text-left text-sm font-semibold transition {mpSingle[pi] === oi ? 'border-violet-600 bg-violet-600 text-white' : 'border-slate-200 bg-white text-slate-800 hover:border-violet-300'}"
														disabled={submitting}
														onclick={() => { const next = [...mpSingle]; next[pi] = oi; mpSingle = next; }}
													>
														{oi + 1}. <RichText text={opt} />
													</button>
												{/each}
											</div>
										{:else if part.type === 'multiple_select'}
											<div class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2">
												{#each part.options as opt, oi}
													{@const active = (mpMulti[pi] ?? []).includes(oi)}
													<button
														type="button"
														class="btn-still rounded-xl border-2 px-3 py-2 text-left text-sm font-semibold transition {active ? 'border-violet-600 bg-violet-600 text-white' : 'border-slate-200 bg-white text-slate-800 hover:border-violet-300'}"
														disabled={submitting}
														onclick={() => { const cur = mpMulti[pi] ?? []; const next = [...mpMulti]; next[pi] = cur.includes(oi) ? cur.filter((x) => x !== oi) : [...cur, oi].sort((a, b) => a - b); mpMulti = next; }}
													>
														{oi + 1}. <RichText text={opt} />
													</button>
												{/each}
											</div>
										{:else}
											<input
												class="input mt-3 !py-2.5"
												placeholder={part.type === 'math_response' ? 'Pl. 3/2' : 'Írd be a választ...'}
												maxlength={part.type === 'math_response' ? 200 : 300}
												disabled={submitting}
												value={mpText[pi] ?? ''}
												oninput={(e) => { const next = [...mpText]; next[pi] = e.currentTarget.value; mpText = next; }}
											/>
										{/if}
									</div>
								{/each}
							</div>
							<button type="button" class="btn-primary mt-4 w-full !py-3.5 !text-base" disabled={submitting} onclick={submitMultiPart}>
								{#if submitting}<LoaderCircle class="animate-spin" size={18} />{:else}<Send size={18} />{/if}
								Válaszok beküldése
							</button>
						{:else}
							<div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
								{#each question.options as option, i}
									{#if hiddenOptions.includes(i)}
										<div class="flex items-center gap-3 rounded-2xl bg-slate-200 px-4 py-4 text-left font-semibold text-slate-400">
											<span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-white/60 text-sm font-bold">–</span>
											<span class="min-w-0 flex-1 line-through">Kivéve (50-50)</span>
										</div>
									{:else if question.type === 'multiple_select'}
										{@const active = selectedMulti.includes(i)}
										<button
											type="button"
											class="btn-still flex min-h-[68px] items-center gap-3 rounded-[18px] border-2 px-3 py-3.5 text-left text-base font-semibold transition active:scale-[0.98] {active ? 'border-violet-400 bg-violet-100 text-slate-900 shadow-[0_0_0_3px_var(--accent)]' : 'border-white/50 bg-slate-50 text-slate-900 hover:border-violet-400'}"
											disabled={submitting}
											onclick={() => toggleMulti(i)}
										>
											<span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-slate-900 text-lg font-extrabold text-violet-300">{optionLetters[i % optionLetters.length]}</span>
											<RichText text={option} class="min-w-0 flex-1" />
											{#if active}<Check size={20} class="shrink-0" />{/if}
										</button>
									{:else}
										<button
											type="button"
											class="btn-still flex min-h-[68px] items-center gap-3 rounded-[18px] border-2 px-3 py-3.5 text-left text-base font-semibold transition active:scale-[0.98] {selectedSingle === i ? 'border-violet-400 bg-violet-100 text-slate-900 shadow-[0_0_0_3px_var(--accent)]' : 'border-white/50 bg-slate-50 text-slate-900 hover:border-violet-400'}"
											disabled={submitting}
											onclick={() => chooseSingle(i)}
										>
											<span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-slate-900 text-lg font-extrabold text-violet-300">{optionLetters[i % optionLetters.length]}</span>
											<RichText text={option} class="min-w-0 flex-1" />
										</button>
									{/if}
								{/each}
							</div>

							{#if question.type === 'multiple_select'}
								<button type="button" class="btn-primary mt-4 w-full !py-3.5 !text-base" disabled={submitting} onclick={submitMulti}>
									{#if submitting}<LoaderCircle class="animate-spin" size={18} />{:else}<Send size={18} />{/if}
									Válaszok beküldése
								</button>
								<p class="mt-2 text-center text-xs text-slate-400">Több helyes válasz is lehetséges.</p>
							{:else if question.type === 'poll'}
								<p class="mt-3 text-center text-xs text-slate-400">Szavazás: nincs rossz válasz, csak a véleményed számít.</p>
							{/if}
						{/if}
					</div>
				</div>

				{#if bonusEnabled && myPowers.length > 0 && !question.revealed}
					<PowerBar
						powers={myPowers}
						players={game.players}
						canUseQuestion={canUseQuestionPower}
						canGift={canGift}
						questionType={question.type}
						busy={powerBusy}
						error={powerError}
						message={powerMessage}
						onUse={usePower}
					/>
				{/if}
				{#if bonusEnabled}
					<BonusBar bonus={myBonus} players={game.players} busy={bonusBusy} error={bonusError} result={bonusResult} onStrike={strikeTarget} onShield={chooseShield} onSuperStrike={sendSuperStrike} />
				{/if}
			{/if}
		{:else}
			<!-- Nincs aktuális kérdés: a következő kérdésre várunk -->
			<div class="py-12">
				<QuestionLoader title="A következő kérdésre várunk…" hint="A hoszt éppen a következő kérdést készíti elő, vagy a játékot zárja le." />
			</div>
		{/if}
	</main>
</div>
