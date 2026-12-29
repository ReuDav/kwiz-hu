<script lang="ts">
	import { onMount } from 'svelte';
	import { goto } from '$app/navigation';
	import { api, ApiError } from '$lib/api';
	import { auth } from '$lib/stores/auth.svelte';
	import GroupModal from '$components/GroupModal.svelte';
	import SendHomeworkModal from '$components/SendHomeworkModal.svelte';
	import type { GameStyle, ParticipantGroup, QuizSummary, Session, SessionMode, SessionPace } from '$lib/types';
	import {
		Plus,
		Pencil,
		Trash2,
		Play,
		BarChart3,
		Clock,
		Users,
		Radio,
		CalendarClock,
		X,
		LoaderCircle,
		CheckCircle2,
		Globe,
		Lock,
		Link2,
		Copy,
		Check,
		Layers,
		BookOpen,
		Search,
		Mail,
		RefreshCw
	} from 'lucide-svelte';

	let quizzes = $state<QuizSummary[]>([]);
	let sessions = $state<Session[]>([]);
	let loading = $state(true);
	let error = $state('');

	let hostingQuiz = $state<QuizSummary | null>(null);
	let mode = $state<SessionMode>('live');
	let pace = $state<SessionPace>('instructor');
	let gameStyle = $state<GameStyle>('classic');
	let opensAt = $state('');
	let expiresAt = $state('');
	let retryCount = $state(1);
	let creating = $state(false);
	let hostError = $state('');
	let copiedSessionId = $state<number | null>(null);
	let groups = $state<ParticipantGroup[]>([]);
	let groupModalOpen = $state(false);
	let editingGroup = $state<ParticipantGroup | null>(null);
	let mailingSession = $state<Session | null>(null);
	let ownClass = $state(false);
	let shuffleQuestions = $state(false);
	let editingSession = $state<Session | null>(null);
	let editOpensAt = $state('');
	let editExpiresAt = $state('');
	let editRetryCount = $state(1);
	let savingSession = $state(false);
	let editError = $state('');

	const activeSessions = $derived(sessions.filter((s) => s.status === 'active').length);
	const totalPlayers = $derived(sessions.reduce((sum, s) => sum + (s.participant_count ?? 0), 0));

	let sessionSearch = $state('');
	const filteredSessions = $derived.by(() => {
		const needle = sessionSearch.trim().toLowerCase();
		if (!needle) return sessions;
		return sessions.filter((s) => {
			const date = s.created_at ? new Date(s.created_at).toLocaleString('hu-HU') : '';
			const haystack = [
				s.quiz_title ?? '',
				s.join_code,
				statusLabel(s.status),
				date,
				s.mode === 'assigned' ? 'kiadott' : 'élő',
				s.pace_type === 'instructor' ? 'hoszt vezérelt' : 'játékos tempójú',
				s.settings?.game_style === 'test' ? 'vizsga' : 'klasszikus'
			];
			return haystack.some((v) => v.toLowerCase().includes(needle));
		});
	});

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
			const [q, s] = await Promise.all([
				api<{ quizzes: QuizSummary[] }>('/quizzes/index.php?scope=mine', { auth: true }),
				api<{ sessions: Session[] }>('/sessions/list.php', { auth: true })
			]);
			quizzes = q.quizzes;
			sessions = s.sessions;
			// A csoportok hibája (pl. hiányzó tábla) ne törje el az irányítópultot.
			groups = await api<{ groups: ParticipantGroup[] }>('/groups/list.php', { auth: true })
				.then((g) => g.groups)
				.catch(() => []);
		} catch (e) {
			if (e instanceof ApiError && e.status === 401) {
				auth.logout();
				goto('/login');
				return;
			}
			error = e instanceof ApiError ? e.message : 'Nem sikerült betölteni az adatokat.';
		} finally {
			loading = false;
		}
	}

	function toLocalInput(iso: string | null | undefined): string {
		if (!iso) return '';
		const d = new Date(iso);
		if (Number.isNaN(d.getTime())) return '';
		const pad = (n: number) => String(n).padStart(2, '0');
		return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
	}

	function setDefaultWindow() {
		const start = new Date();
		start.setSeconds(0, 0);
		const end = new Date(start.getTime() + 24 * 60 * 60 * 1000);
		opensAt = toLocalInput(start.toISOString());
		expiresAt = toLocalInput(end.toISOString());
	}

	function openHost(quiz: QuizSummary) {
		hostingQuiz = quiz;
		mode = 'live';
		pace = 'instructor';
		gameStyle = 'classic';
		setDefaultWindow();
		retryCount = 1;
		ownClass = false;
		shuffleQuestions = false;
		hostError = '';
	}

	function openSessionEdit(session: Session) {
		editingSession = session;
		editOpensAt = toLocalInput(session.opens_at ?? session.created_at ?? null);
		editExpiresAt = toLocalInput(session.expires_at);
		editRetryCount = session.settings?.retry_count ?? 0;
		editError = '';
	}

	async function saveSessionEdit() {
		if (!editingSession || savingSession) return;
		editError = '';
		if (!editOpensAt || !editExpiresAt) {
			editError = 'Add meg a kezdést és a határidőt.';
			return;
		}
		savingSession = true;
		try {
			await api('/sessions/update.php', {
				method: 'POST',
				auth: true,
				body: {
					session_id: editingSession.id,
					opens_at: new Date(editOpensAt).toISOString(),
					expires_at: new Date(editExpiresAt).toISOString(),
					retry_count: Number(editRetryCount) || 0
				}
			});
			editingSession = null;
			await load();
		} catch (e) {
			editError = e instanceof ApiError ? e.message : 'Nem sikerült menteni a beállításokat.';
		} finally {
			savingSession = false;
		}
	}

	async function createSession() {
		if (!hostingQuiz) return;
		hostError = '';
		if (mode === 'assigned') {
			if (!opensAt || !expiresAt) {
				hostError = 'Add meg a kitölthető időszak kezdetét és végét.';
				return;
			}
			if (new Date(expiresAt).getTime() <= new Date(opensAt).getTime()) {
				hostError = 'A határidő későbbi legyen, mint a kezdés.';
				return;
			}
		}
		creating = true;
		try {
			const data = await api<{ session: Session }>('/sessions/create.php', {
				method: 'POST',
				auth: true,
				body: {
					quiz_id: hostingQuiz.id,
					mode,
					pace_type: pace,
					game_style: gameStyle,
					opens_at: mode === 'assigned' ? new Date(opensAt).toISOString() : null,
					expires_at: mode === 'assigned' ? new Date(expiresAt).toISOString() : null,
					retry_count: Number(retryCount) || 0,
					shuffle_questions: shuffleQuestions,
					own_class: mode === 'assigned' ? ownClass : false
				}
			});
			goto(`/host/${data.session.id}`);
		} catch (e) {
			hostError = e instanceof ApiError ? e.message : 'Nem sikerült létrehozni a munkamenetet.';
		} finally {
			creating = false;
		}
	}

	async function deleteQuiz(quiz: QuizSummary) {
		if (!confirm(`Biztosan törlöd a(z) „${quiz.title}” kvízt? A hozzá tartozó munkamenetek is törlődnek.`)) return;
		try {
			await api(`/quizzes/delete.php?id=${quiz.id}`, { method: 'DELETE', auth: true });
			await load();
		} catch (e) {
			error = e instanceof ApiError ? e.message : 'Nem sikerült törölni a kvízt.';
		}
	}

	async function deleteSession(session: Session) {
		if (!confirm(`Biztosan törlöd a(z) „${session.quiz_title}” munkamenetet? A játékosok, a válaszok és a riport is törlődnek.`)) return;
		try {
			await api(`/sessions/delete.php?id=${session.id}`, { method: 'DELETE', auth: true });
			await load();
		} catch (e) {
			error = e instanceof ApiError ? e.message : 'Nem sikerült törölni a munkamenetet.';
		}
	}

	function openGroup(group: ParticipantGroup | null) {
		editingGroup = group;
		groupModalOpen = true;
	}

	async function deleteGroup(group: ParticipantGroup) {
		if (!confirm(`Biztosan törlöd a(z) „${group.name}” csoportot? A tagok listája is törlődik.`)) return;
		try {
			await api(`/groups/delete.php?id=${group.id}`, { method: 'DELETE', auth: true });
			await load();
		} catch (e) {
			error = e instanceof ApiError ? e.message : 'Nem sikerült törölni a csoportot.';
		}
	}

	function statusLabel(status: string): string {
		return status === 'waiting' ? 'Várakozik' : status === 'active' ? 'Aktív' : 'Befejezve';
	}

	function shareLink(session: Session): string {
		return `${window.location.origin}/join?code=${session.join_code}`;
	}

	async function copyShareLink(session: Session) {
		try {
			await navigator.clipboard.writeText(shareLink(session));
			copiedSessionId = session.id;
			setTimeout(() => {
				if (copiedSessionId === session.id) copiedSessionId = null;
			}, 1800);
		} catch {
			copiedSessionId = null;
		}
	}
</script>

<svelte:head>
	<title>Irányítópult – kwiz.hu</title>
</svelte:head>


<div class="mx-auto max-w-6xl px-3 py-8 sm:px-4 sm:py-10 md:py-12">
	<div class="flex flex-wrap items-end justify-between gap-4">
		<div>
			<p class="eyebrow">Irányítópult</p>
			<h1 class="mt-1 break-words text-[2rem] font-extrabold tracking-[-0.02em] text-slate-900 sm:text-4xl">Üdv, {auth.user?.name ?? 'hoszt'}!</h1>
			<p class="mt-2 text-sm text-slate-500">Itt kezeled a kvízeidet és a munkameneteidet.</p>
		</div>
		<div class="flex flex-wrap gap-2">
			<a href="/dashboard/library" class="btn-secondary">
				<BookOpen size={18} /> Kvízkönyvtár
			</a>
			<a href="/dashboard/quizzes/new" class="btn-primary">
				<Plus size={18} /> Új kvíz
			</a>
		</div>
	</div>

	{#if error}
		<p class="mt-4 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-base font-semibold text-rose-700">{error}</p>
	{/if}

	{#if loading}
		<div class="flex justify-center py-16 text-violet-600"><LoaderCircle class="animate-spin" size={32} /></div>
	{:else}
		<div class="mt-8 grid grid-cols-1 gap-3 sm:grid-cols-3">
			<div class="card flex items-center gap-4 p-4">
				<span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-violet-100 text-violet-700"><Layers size={20} /></span>
				<div>
					<p class="display-num text-4xl text-slate-900">{quizzes.length}</p>
					<p class="text-sm font-medium text-slate-600">Kvíz</p>
				</div>
			</div>
			<div class="card flex items-center gap-4 p-4">
				<span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-sky-100 text-sky-700"><Radio size={20} /></span>
				<div>
					<p class="display-num text-4xl text-slate-900">{sessions.length}</p>
					<p class="text-sm font-medium text-slate-600">Munkamenet{activeSessions > 0 ? ` · ${activeSessions} aktív` : ''}</p>
				</div>
			</div>
			<div class="card flex items-center gap-4 p-4">
				<span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-emerald-100 text-emerald-700"><Users size={20} /></span>
				<div>
					<p class="display-num text-4xl text-slate-900">{totalPlayers}</p>
					<p class="text-sm font-medium text-slate-600">Játékos</p>
				</div>
			</div>
		</div>

		<section class="mt-10">
			<div class="mb-4 flex items-center gap-2">
				<h2 class="text-2xl font-extrabold tracking-[-0.015em] text-slate-900">Saját kvízek</h2>
				<span class="rounded-full bg-white/70 px-2.5 py-0.5 text-xs font-semibold text-slate-500 ring-1 ring-slate-200/70">{quizzes.length}</span>
			</div>

			{#if quizzes.length === 0}
				<div class="card flex flex-col items-center justify-center gap-3 px-6 py-12 text-center">
					<p class="text-slate-500">Még nincs kvízed.</p>
					<a href="/dashboard/quizzes/new" class="btn-primary"><Plus size={18} /> Első kvíz létrehozása</a>
				</div>
			{:else}
				<div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
					{#each quizzes as quiz (quiz.id)}
						<div class="card flex min-w-0 flex-col p-4 transition duration-200 hover:-translate-y-0.5 hover:shadow-[0_6px_0_-1px_var(--accent)] sm:p-5">
							<div class="flex items-start gap-3">
								<span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-violet-100 text-violet-700">
									<Layers size={18} />
								</span>
								<div class="min-w-0 flex-1">
									<h3 class="line-clamp-2 font-bold tracking-tight text-slate-900">{quiz.title}</h3>
									<p class="mt-1 line-clamp-2 min-h-10 text-sm text-slate-500">{quiz.description || 'Nincs leírás.'}</p>
								</div>
								<span class="flex shrink-0 items-center gap-1 rounded-full bg-white/80 px-2 py-0.5 text-[11px] font-medium text-slate-500 ring-1 ring-slate-200/70">
									{#if quiz.is_public}<Globe size={12} /> Nyilvános{:else}<Lock size={12} /> Privát{/if}
								</span>
							</div>
							<div class="mt-3 flex flex-wrap gap-2 text-xs">
								<span class="rounded-full bg-violet-50 px-2.5 py-1 font-semibold text-violet-700">{quiz.question_count} kérdés</span>
								{#if quiz.category}<span class="rounded-full bg-slate-100 px-2.5 py-1 text-slate-600">{quiz.category}</span>{/if}
							</div>

							<div class="mt-4 flex flex-wrap items-center gap-2 border-t border-slate-100/80 pt-4">
								<button type="button" class="btn-primary !px-3.5 !py-2 !text-xs" onclick={() => openHost(quiz)}>
									<Play size={14} /> Hosztolás
								</button>
								<a href={`/dashboard/quizzes/${quiz.id}`} class="btn-secondary !px-3.5 !py-2 !text-xs">
									<Pencil size={14} /> Szerkesztés
								</a>
								<button type="button" class="btn-ghost !ml-auto !px-2 text-rose-500 hover:!bg-rose-50 hover:!text-rose-600" onclick={() => deleteQuiz(quiz)} aria-label="Törlés">
									<Trash2 size={16} />
								</button>
							</div>
						</div>
					{/each}
				</div>
			{/if}
		</section>

		<section class="mt-12" id="groups">
			<div class="mb-4 flex flex-wrap items-center gap-2">
				<h2 class="text-2xl font-extrabold tracking-[-0.015em] text-slate-900">Csoportok és osztályok</h2>
				<span class="rounded-full bg-white/70 px-2.5 py-0.5 text-xs font-semibold text-slate-500 ring-1 ring-slate-200/70">{groups.length}</span>
				<button type="button" class="btn-primary ml-auto !px-3 !py-2 !text-xs" onclick={() => openGroup(null)}>
					<Plus size={14} /> Új csoport / osztály
				</button>
			</div>

			{#if groups.length === 0}
				<div class="card px-6 py-8 text-center text-slate-500">
					Még nincs csoportod vagy osztályod. Hozz létre egyet, hogy a házi feladatot egy kattintással elküldhesd a résztvevőknek.
				</div>
			{:else}
				<div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
					{#each groups as group (group.id)}
						<div class="card flex min-w-0 flex-col p-4 sm:p-5">
							<div class="flex items-start gap-3">
								<span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-violet-100 text-violet-700"><Users size={18} /></span>
								<div class="min-w-0 flex-1">
									<h3 class="truncate font-bold tracking-tight text-slate-900">{group.name}</h3>
									<p class="mt-0.5 text-xs text-slate-500">{group.member_count} tag</p>
								</div>
							</div>
							<ul class="mt-3 space-y-1 text-sm text-slate-600">
								{#each group.members.slice(0, 3) as m}
									<li class="truncate">{m.name} · {m.email}</li>
								{/each}
								{#if group.member_count > 3}<li class="text-xs text-slate-400">és további {group.member_count - 3} tag…</li>{/if}
							</ul>
							<div class="mt-4 flex flex-wrap items-center gap-2 border-t border-slate-100/80 pt-4">
								<button type="button" class="btn-secondary !px-3.5 !py-2 !text-xs" onclick={() => openGroup(group)}>
									<Pencil size={14} /> Szerkesztés
								</button>
								<button type="button" class="btn-ghost !ml-auto !px-2 text-rose-500 hover:!bg-rose-50 hover:!text-rose-600" onclick={() => deleteGroup(group)} aria-label="Csoport törlése" title="Csoport törlése">
									<Trash2 size={16} />
								</button>
							</div>
						</div>
					{/each}
				</div>
			{/if}
		</section>

		<section class="mt-12">
			<div class="mb-4 flex flex-wrap items-center gap-2">
				<h2 class="text-2xl font-extrabold tracking-[-0.015em] text-slate-900">Munkamenetek</h2>
				<span class="rounded-full bg-white/70 px-2.5 py-0.5 text-xs font-semibold text-slate-500 ring-1 ring-slate-200/70">
					{sessionSearch.trim() ? `${filteredSessions.length} / ${sessions.length}` : sessions.length}
				</span>
			</div>

			{#if sessions.length > 0}
				<div class="mb-4">
					<label class="sr-only" for="session-search">Munkamenet keresése</label>
					<div class="relative max-w-md">
						<span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400"><Search size={17} /></span>
						<input
							id="session-search"
							class="input !py-2.5 !pl-10 !pr-10"
							type="search"
							placeholder="Keresés cím, belépőkód vagy dátum alapján…"
							autocomplete="off"
							bind:value={sessionSearch}
						/>
						{#if sessionSearch}
							<button type="button" class="absolute right-2 top-1/2 flex h-9 w-9 -translate-y-1/2 items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-700" aria-label="Keresés törlése" onclick={() => (sessionSearch = '')}>
								<X size={16} />
							</button>
						{/if}
					</div>
				</div>
			{/if}

			{#if sessions.length === 0}
				<div class="card px-6 py-10 text-center text-slate-500">
					Még nem indítottál munkamenetet. Nyomd meg egy kvíznél a „Hosztolás” gombot.
				</div>
			{:else if filteredSessions.length === 0}
				<div class="card flex flex-col items-center gap-3 px-6 py-10 text-center text-slate-500">
					<p>Nincs a keresésre találat.</p>
					<button type="button" class="btn-secondary !px-3 !py-1.5 !text-xs" onclick={() => (sessionSearch = '')}>Keresés törlése</button>
				</div>
			{:else}
				<div class="space-y-3">
					{#each filteredSessions as session (session.id)}
						<div class="card flex min-w-0 flex-col gap-3 p-4 transition duration-200 hover:-translate-y-0.5 hover:shadow-[0_6px_0_-1px_var(--accent)] sm:flex-row sm:flex-wrap sm:items-center sm:gap-4 sm:p-5">
							<div class="min-w-0 w-full sm:flex-1">
								<div class="flex flex-wrap items-center gap-2">
									<h3 class="min-w-0 max-w-full truncate font-bold text-slate-900">{session.quiz_title}</h3>
									<span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold {session.status === 'active' ? 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200/70' : session.status === 'waiting' ? 'bg-amber-50 text-amber-700 ring-1 ring-amber-200/70' : 'bg-slate-100 text-slate-600 ring-1 ring-slate-200/70'}">
										<span class="h-1.5 w-1.5 rounded-full {session.status === 'active' ? 'bg-emerald-500' : session.status === 'waiting' ? 'bg-amber-500' : 'bg-slate-400'}"></span>
										{statusLabel(session.status)}
									</span>
								</div>
								<div class="mt-1.5 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-500">
									<span class="rounded-lg bg-violet-50/80 px-2 py-0.5 font-mono text-sm font-bold tracking-widest text-violet-700 ring-1 ring-violet-100">{session.join_code}</span>
									<span class="flex items-center gap-1">
										{#if session.mode === 'assigned'}<CalendarClock size={13} /> Kiadott{:else}<Radio size={13} /> Élő{/if}
										· {session.pace_type === 'instructor' ? 'Hoszt vezérelt' : 'Játékos tempójú'}
										· {session.settings.game_style === 'test' ? 'Vizsga mód' : 'Klasszikus'}
									</span>
									<span class="flex items-center gap-1"><Users size={13} /> {session.participant_count ?? 0} játékos</span>
									{#if session.opens_at || session.expires_at}
										<span class="flex items-center gap-1">
											<Clock size={13} />
											{#if session.opens_at}
												{new Date(session.opens_at).toLocaleString('hu-HU')}{#if session.expires_at} – {new Date(session.expires_at).toLocaleString('hu-HU')}{/if}
											{:else}
												Határidő: {new Date(session.expires_at!).toLocaleString('hu-HU')}
											{/if}
										</span>
									{/if}
									{#if session.mode === 'assigned' && (session.settings?.retry_count ?? 0) > 0}
										<span class="flex items-center gap-1"><RefreshCw size={13} /> Újrapróbálkozás: {session.settings.retry_count}</span>
									{/if}
								</div>
								{#if session.mode === 'assigned' && session.status !== 'finished'}
									<div class="mt-2 flex flex-wrap items-center gap-2">
										<span class="flex min-w-0 items-center gap-1 text-xs text-slate-400">
											<Link2 size={13} /> <span class="truncate">{shareLink(session)}</span>
										</span>
										<button type="button" class="btn-secondary !px-2.5 !py-1 !text-xs" onclick={() => copyShareLink(session)}>
											{#if copiedSessionId === session.id}<Check size={13} class="text-emerald-600" /> Link másolva{:else}<Copy size={13} /> Link másolása{/if}
										</button>
										<button type="button" class="btn-secondary !px-2.5 !py-1 !text-xs" onclick={() => (mailingSession = session)}>
											<Mail size={13} /> E-mail küldése
										</button>
										<button type="button" class="btn-secondary !px-2.5 !py-1 !text-xs" onclick={() => openSessionEdit(session)}>
											<CalendarClock size={13} /> Időpontok
										</button>
									</div>
								{/if}
							</div>
							<div class="flex flex-wrap gap-2">
								{#if session.status !== 'finished'}
									<a href={`/host/${session.id}`} class="btn-primary !px-3 !py-2 !text-xs">
										<Play size={14} /> Hoszt felület
									</a>
								{/if}
								<a href={`/dashboard/reports/${session.id}`} class="btn-secondary !px-3 !py-2 !text-xs">
									<BarChart3 size={14} /> Riport
								</a>
								<button
									type="button"
									class="btn-ghost !px-2 text-rose-500 hover:!bg-rose-50 hover:!text-rose-600"
									onclick={() => deleteSession(session)}
									aria-label="Munkamenet törlése"
									title="Munkamenet törlése"
								>
									<Trash2 size={16} />
								</button>
							</div>
						</div>
					{/each}
				</div>
			{/if}
		</section>
	{/if}
</div>

{#if hostingQuiz}
	<div class="modal-overlay fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-3 backdrop-blur-sm sm:p-4">
		<div class="modal-panel card max-h-[92vh] w-full max-w-lg overflow-y-auto p-4 shadow-2xl sm:p-6" role="dialog" aria-modal="true" aria-label="Hosztolási beállítások">
			<div class="flex items-start justify-between gap-4">
				<div>
					<h2 class="text-2xl font-extrabold tracking-[-0.015em] text-slate-900">Hosztolás</h2>
					<p class="mt-1 text-sm text-slate-500">{hostingQuiz.title}</p>
				</div>
				<button type="button" class="btn-ghost !px-2" onclick={() => (hostingQuiz = null)} disabled={creating} aria-label="Bezárás">
					<X size={18} />
				</button>
			</div>

			<div class="mt-5 space-y-4">
				<div>
					<span class="label">Munkamenet típusa</span>
					<div class="grid grid-cols-1 gap-2 min-[420px]:grid-cols-2">
						<button
							type="button"
							class="rounded-2xl border-2 p-3.5 text-left transition {mode === 'live' ? 'border-violet-400 bg-violet-50/80 ring-4 ring-violet-500/10' : 'border-slate-200/80 bg-white/60 hover:border-violet-200'}"
							onclick={() => (mode = 'live')}
						>
							<span class="flex items-center gap-1.5 text-sm font-semibold text-slate-800"><Radio size={15} /> Élő játék</span>
							<span class="mt-1 block text-xs text-slate-500">Most, közösen a jelenlévőkkel.</span>
						</button>
						<button
							type="button"
							class="rounded-2xl border-2 p-3.5 text-left transition {mode === 'assigned' ? 'border-violet-400 bg-violet-50/80 ring-4 ring-violet-500/10' : 'border-slate-200/80 bg-white/60 hover:border-violet-200'}"
							onclick={() => {
								mode = 'assigned';
								pace = 'player';
							}}
						>
							<span class="flex items-center gap-1.5 text-sm font-semibold text-slate-800"><CalendarClock size={15} /> Kiadott (házi)</span>
							<span class="mt-1 block text-xs text-slate-500">Bármikor kitölthető a határidőig. A résztvevő azonnal látja az eredményt és a magyarázatot.</span>
						</button>
					</div>
				</div>

				{#if mode === 'live'}
					<div>
						<label class="label" for="pace">Tempó</label>
						<select id="pace" class="input" bind:value={pace}>
							<option value="instructor">Hoszt vezérelt – mindenki ugyanazt a kérdést látja</option>
							<option value="player">Játékos tempójú – mindenki a saját tempójában halad</option>
						</select>
					</div>
				{:else}
					<div class="grid grid-cols-1 gap-3 min-[480px]:grid-cols-2">
						<div>
							<label class="label" for="opens-at">Kitölthető ettől</label>
							<input id="opens-at" class="input" type="datetime-local" bind:value={opensAt} />
						</div>
						<div>
							<label class="label" for="expires-at">Kitölthető eddig</label>
							<input id="expires-at" class="input" type="datetime-local" bind:value={expiresAt} />
						</div>
					</div>
					<div class="mt-3">
						<label class="label" for="retry-count">Újrapróbálkozások száma</label>
						<input id="retry-count" class="input" type="number" min="0" max="20" step="1" bind:value={retryCount} />
						<p class="mt-1 text-xs text-slate-500">Játékos tempójú módban minden 5 rossz válasz után 1, legrégebben elhibázott kérdés újrapróbálható. 0 = nincs újrapróbálkozás.</p>
					</div>
					<label class="mt-4 flex cursor-pointer items-start gap-3 rounded-2xl border-2 border-slate-200/80 bg-white/60 p-3.5">
						<input type="checkbox" class="mt-0.5 h-5 w-5 shrink-0 accent-[var(--accent-line)]" bind:checked={ownClass} />
						<span class="min-w-0">
							<span class="block text-sm font-semibold text-slate-800">Saját osztály részére</span>
							<span class="mt-0.5 block text-xs text-slate-500">A belépők a nevük alatt kiválasztják az osztályt (9–12 vagy Esti) és a tagozatot (E vagy I). 9. osztálynál csak E.</span>
						</span>
					</label>
				{/if}

				<div>
					<span class="label">Játékstílus</span>
					<div class="grid grid-cols-1 gap-2 min-[420px]:grid-cols-2">
						<button
							type="button"
							class="rounded-2xl border-2 p-3.5 text-left transition {gameStyle === 'classic' ? 'border-violet-400 bg-violet-50/80 ring-4 ring-violet-500/10' : 'border-slate-200/80 bg-white/60 hover:border-violet-200'}"
							onclick={() => (gameStyle = 'classic')}
						>
							<span class="block text-sm font-semibold text-slate-800">Klasszikus</span>
							<span class="mt-1 block text-xs text-slate-500">Gyorsasági bónusz, sorozat és power-upok.</span>
						</button>
						<button
							type="button"
							class="rounded-2xl border-2 p-3.5 text-left transition {gameStyle === 'test' ? 'border-violet-400 bg-violet-50/80 ring-4 ring-violet-500/10' : 'border-slate-200/80 bg-white/60 hover:border-violet-200'}"
							onclick={() => (gameStyle = 'test')}
						>
							<span class="block text-sm font-semibold text-slate-800">Vizsga mód</span>
							<span class="mt-1 block text-xs text-slate-500">Gamifikáció nélkül, komoly felméréshez.</span>
						</button>
					</div>
				</div>

				<label class="flex cursor-pointer items-start gap-3 rounded-2xl border-2 border-slate-200/80 bg-white/60 p-3.5">
					<input type="checkbox" class="mt-0.5 h-5 w-5 shrink-0 accent-[var(--accent-line)]" bind:checked={shuffleQuestions} />
					<span class="min-w-0">
						<span class="block text-sm font-semibold text-slate-800">Kérdések keverése</span>
						<span class="mt-0.5 block text-xs text-slate-500">A kérdések véletlen sorrendben jönnek, mindenki ugyanabban a sorrendben. A válaszok sorrendje eddig is keveredett.</span>
					</span>
				</label>

				{#if hostError}
					<p class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-base font-semibold text-rose-700">{hostError}</p>
				{/if}

				<div class="flex flex-wrap justify-end gap-2">
					<button type="button" class="btn-secondary" onclick={() => (hostingQuiz = null)} disabled={creating}>Mégse</button>
					<button type="button" class="btn-primary" onclick={createSession} disabled={creating}>
						{#if creating}<LoaderCircle class="animate-spin" size={18} />{:else}<CheckCircle2 size={18} />{/if}
						Munkamenet indítása
					</button>
				</div>
			</div>
		</div>
	</div>
{/if}

{#if editingSession}
	<div class="modal-overlay fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-3 backdrop-blur-sm sm:p-4">
		<div class="modal-panel card max-h-[92vh] w-full max-w-md overflow-y-auto p-4 shadow-2xl sm:p-6" role="dialog" aria-modal="true" aria-label="Kiadott munkamenet időpontjai">
			<div class="flex items-start justify-between gap-4">
				<div class="min-w-0">
					<h2 class="text-2xl font-extrabold tracking-[-0.015em] text-slate-900">Kitölthető időszak</h2>
					<p class="mt-1 truncate text-sm text-slate-500">{editingSession.quiz_title || 'Kvíz'}</p>
				</div>
				<button type="button" class="btn-ghost !px-2" onclick={() => (editingSession = null)} disabled={savingSession} aria-label="Bezárás">
					<X size={18} />
				</button>
			</div>
			<div class="mt-5 space-y-4">
				<div>
					<label class="label" for="edit-opens-at">Kitölthető ettől</label>
					<input id="edit-opens-at" class="input" type="datetime-local" bind:value={editOpensAt} disabled={savingSession} />
				</div>
				<div>
					<label class="label" for="edit-expires-at">Kitölthető eddig</label>
					<input id="edit-expires-at" class="input" type="datetime-local" bind:value={editExpiresAt} disabled={savingSession} />
				</div>
				<div>
					<label class="label" for="edit-retry-count">Újrapróbálkozások száma</label>
					<input id="edit-retry-count" class="input" type="number" min="0" max="20" step="1" bind:value={editRetryCount} disabled={savingSession} />
					<p class="mt-1 text-xs text-slate-500">Minden 5 rossz válasz után 1 kérdés újrapróbálható, legfeljebb ennyi alkalommal.</p>
				</div>
				{#if editError}
					<p class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-700" role="alert">{editError}</p>
				{/if}
				<div class="flex flex-wrap justify-end gap-2">
					<button type="button" class="btn-secondary" onclick={() => (editingSession = null)} disabled={savingSession}>Mégse</button>
					<button type="button" class="btn-primary" onclick={saveSessionEdit} disabled={savingSession}>
						{#if savingSession}<LoaderCircle class="animate-spin" size={18} />{:else}<CheckCircle2 size={18} />{/if}
						Mentés
					</button>
				</div>
			</div>
		</div>
	</div>
{/if}

{#if groupModalOpen}
	<GroupModal group={editingGroup} onclose={() => (groupModalOpen = false)} onsaved={async () => { groupModalOpen = false; await load(); }} />
{/if}

{#if mailingSession}
	<SendHomeworkModal session={mailingSession} onclose={() => (mailingSession = null)} />
{/if}
