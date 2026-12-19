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
	{#if showChrome}
		<div class="pointer-events-none fixed inset-0 -z-10 overflow-hidden" aria-hidden="true">
			<span class="blob blob-1"></span>
			<span class="blob blob-2"></span>
			<span class="blob blob-3"></span>
			<span class="blob blob-4"></span>
		</div>

		<header class="sticky top-0 z-40 border-b border-slate-200/70 bg-white">
			<div class="mx-auto flex h-14 max-w-6xl items-center justify-between gap-2 px-3 sm:h-16 sm:gap-4 sm:px-4">
				<a href="/" class="group flex shrink-0 items-center gap-2 sm:gap-2.5" aria-label="kwiz.hu – főoldal">
					<span class="hidden h-9 w-9 -rotate-6 items-center justify-center rounded-xl bg-gradient-to-br from-violet-600 via-indigo-600 to-fuchsia-500 text-white shadow-lg shadow-violet-500/25 transition duration-200 group-hover:rotate-0 min-[360px]:flex">
						<Sparkles size={18} />
					</span>
					<span class="logo-word text-[1.4rem] min-[360px]:text-[1.65rem]">kwiz<span class="logo-accent">.hu</span></span>
				</a>

				<nav class="flex min-w-0 items-center gap-0.5 sm:gap-1">
					<a href="/join" class="btn-ghost !px-2 sm:!px-3" aria-label="Csatlakozás">
						<DoorOpen size={16} />
						<span class="hidden lg:inline">Csatlakozás</span>
					</a>

					{#if auth.token}
						<a
							href="/dashboard"
							class="btn-ghost !px-2 sm:!px-3 {dashboardActive ? 'bg-white text-violet-700 shadow-sm hover:bg-white hover:text-violet-700' : ''}"
							aria-label="Irányítópult"
						>
							<LayoutDashboard size={16} />
							<span class="hidden lg:inline">Irányítópult</span>
						</a>
						<a
							href="/dashboard/library"
							class="btn-ghost !px-2 sm:!px-3 {libraryActive ? 'bg-white text-violet-700 shadow-sm hover:bg-white hover:text-violet-700' : ''}"
							aria-label="Könyvtár"
						>
							<BookOpen size={16} />
							<span class="hidden lg:inline">Könyvtár</span>
						</a>
						<a
							href="/dashboard/settings"
							class="btn-ghost !px-2 sm:!px-3 {settingsActive ? 'bg-white text-violet-700 shadow-sm hover:bg-white hover:text-violet-700' : ''}"
							aria-label="Beállítások"
						>
							<Settings size={16} />
							<span class="hidden lg:inline">Beállítások</span>
						</a>
						<span
							class="mx-1 hidden h-8 w-8 items-center justify-center rounded-full bg-gradient-to-br from-violet-500 to-fuchsia-500 text-xs font-bold text-white shadow-sm md:inline-flex"
							title={auth.user?.name ?? ''}
						>
							{(auth.user?.name ?? '?').trim().charAt(0).toUpperCase() || '?'}
						</span>
						<button type="button" class="btn-ghost !px-2 sm:!px-3" onclick={logout} aria-label="Kilépés">
							<LogOut size={16} />
							<span class="hidden lg:inline">Kilépés</span>
						</button>
					{:else}
						<a href="/login" class="btn-ghost !px-2 sm:!px-3" aria-label="Belépés">
							<LogIn size={16} />
							<span class="hidden lg:inline">Belépés</span>
						</a>
						<a href="/register" class="btn-primary !px-2.5 !py-2 !text-xs sm:!px-4 sm:!py-2.5 sm:!text-sm">Regisztráció</a>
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
		<footer class="border-t border-white/60 bg-white/60 px-4 py-6 text-center text-xs text-slate-600">
			kwiz.hu – kvízkészítő és hosztoló platform
		</footer>
	{/if}
</div>
