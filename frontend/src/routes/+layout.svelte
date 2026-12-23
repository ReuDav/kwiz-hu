<script lang="ts">
	import '../app.css';
	import { onMount } from 'svelte';
	import { goto } from '$app/navigation';
	import { page } from '$app/state';
	import { auth } from '$lib/stores/auth.svelte';
	import { Sparkles, LayoutDashboard, LogIn, LogOut, DoorOpen, Settings, BookOpen } from 'lucide-svelte';

	let { children } = $props();

	onMount(() => {
		auth.init();
	});

	const path = $derived(page.url.pathname);
	const showChrome = $derived(
		!path.startsWith('/play') && !path.startsWith('/host') && !path.startsWith('/join')
	);
	// Sötét tónusú pacás háttér a játékos- és hosztnézeten
	const darkScreen = $derived(path.startsWith('/play') || path.startsWith('/host'));
	const dashboardActive = $derived(
		path.startsWith('/dashboard') && !path.startsWith('/dashboard/settings')
	);
	const settingsActive = $derived(path.startsWith('/dashboard/settings'));
	const libraryActive = $derived(path.startsWith('/dashboard/library'));

	function logout() {
		auth.logout();
		goto('/');
	}
</script>

<div class="relative isolate flex min-h-screen flex-col overflow-x-clip">
	<!-- Pacás háttér minden nézeten (játékos és hoszt: sötét tónus) -->
	<div class="blob-layer {darkScreen ? 'blob-layer--dark' : ''}" aria-hidden="true">
		<span class="blob blob-1"></span>
		<span class="blob blob-2"></span>
		<span class="blob blob-3"></span>
		<span class="blob blob-4"></span>
	</div>

	{#if showChrome}
		<header class="sticky top-0 z-40 border-b-2 border-slate-900/15 bg-slate-50/85 backdrop-blur-md">
			<div class="mx-auto flex h-16 max-w-6xl items-center justify-between gap-2 px-3 sm:gap-4 sm:px-4">
				<a href="/" class="flex min-h-11 shrink-0 items-center gap-1.5 py-1" aria-label="kwiz.hu – főoldal">
					<span class="logo-word text-[1.7rem] leading-none">kwiz<span class="logo-accent">.hu</span></span>
				</a>

				<nav class="site-nav flex min-w-0 items-center gap-0.5 sm:gap-1">
					<a href="/join" class="btn-ghost !px-2 sm:!px-3" aria-label="Csatlakozás">
						<DoorOpen size={18} />
						<span class="hidden lg:inline">Csatlakozás</span>
					</a>

					{#if auth.token}
						<a
							href="/dashboard"
							class="btn-ghost !px-2 sm:!px-3 {dashboardActive ? 'bg-white text-slate-900 shadow-[inset_0_0_0_1.5px_var(--line)] hover:bg-white hover:text-slate-900' : ''}"
							aria-label="Irányítópult"
						>
							<LayoutDashboard size={18} />
							<span class="hidden lg:inline">Irányítópult</span>
						</a>
						<a
							href="/dashboard/library"
							class="btn-ghost !px-2 sm:!px-3 {libraryActive ? 'bg-white text-slate-900 shadow-[inset_0_0_0_1.5px_var(--line)] hover:bg-white hover:text-slate-900' : ''}"
							aria-label="Könyvtár"
						>
							<BookOpen size={18} />
							<span class="hidden lg:inline">Könyvtár</span>
						</a>
						<a
							href="/dashboard/settings"
							class="btn-ghost !px-2 sm:!px-3 {settingsActive ? 'bg-white text-slate-900 shadow-[inset_0_0_0_1.5px_var(--line)] hover:bg-white hover:text-slate-900' : ''}"
							aria-label="Beállítások"
						>
							<Settings size={18} />
							<span class="hidden lg:inline">Beállítások</span>
						</a>
						<span
							class="mx-1 hidden h-9 w-9 items-center justify-center rounded-full border-2 border-slate-900 bg-violet-300 text-sm font-bold text-slate-900 md:inline-flex"
							title={auth.user?.name ?? ''}
						>
							{(auth.user?.name ?? '?').trim().charAt(0).toUpperCase() || '?'}
						</span>
						<button type="button" class="btn-ghost !px-2 sm:!px-3" onclick={logout} aria-label="Kilépés">
							<LogOut size={18} />
							<span class="hidden lg:inline">Kilépés</span>
						</button>
					{:else}
						<a href="/login" class="btn-ghost !px-2 sm:!px-3" aria-label="Belépés">
							<LogIn size={18} />
							<span class="hidden lg:inline">Belépés</span>
						</a>
						<a href="/register" class="btn-primary !min-h-11 !px-4 !text-sm sm:!min-h-12 sm:!px-5">
							<Sparkles size={16} />
							Regisztráció
						</a>
					{/if}
				</nav>
			</div>
		</header>
	{/if}

	<main class="flex-1">
		{#key path}
			<div class="page-enter">
				{@render children()}
			</div>
		{/key}
	</main>

	{#if showChrome}
		<footer class="mt-8 border-t-2 border-slate-900/10 px-4 py-6 text-center text-sm text-slate-600">
			kwiz.hu – kvízkészítő és hosztoló platform · {new Date().getFullYear()}
		</footer>
	{/if}
</div>
