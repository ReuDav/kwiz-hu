<script lang="ts">
	import '../app.css';
	import { onMount } from 'svelte';
	import { goto } from '$app/navigation';
	import { page } from '$app/state';
	import { auth } from '$lib/stores/auth.svelte';
	import { Sparkles, LayoutDashboard, LogIn, LogOut, DoorOpen, Settings } from 'lucide-svelte';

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

		<header class="sticky top-0 z-40 border-b border-white/60 bg-white/65 backdrop-blur-xl">
			<div class="mx-auto flex h-14 max-w-6xl items-center justify-between gap-2 px-3 sm:h-16 sm:gap-4 sm:px-4">
				<a href="/" class="group flex shrink-0 items-center gap-2 sm:gap-2.5" aria-label="kwiz.hu – főoldal">
					<span class="hidden h-9 w-9 -rotate-6 items-center justify-center rounded-xl bg-gradient-to-br from-violet-600 via-indigo-600 to-fuchsia-500 text-white shadow-lg shadow-violet-500/25 transition duration-200 group-hover:rotate-0 min-[360px]:flex">
						<Sparkles size={18} />
					</span>
					<span class="logo-word text-[1.4rem] text-slate-900 min-[360px]:text-[1.65rem]">kwiz<span class="bg-gradient-to-r from-violet-600 to-fuchsia-500 bg-clip-text text-transparent">.hu</span></span>
				</a>

				<nav class="flex min-w-0 items-center gap-0.5 sm:gap-1">
					<a href="/join" class="btn-ghost !px-2 sm:!px-3">
						<DoorOpen size={16} />
						<span class="hidden sm:inline">Csatlakozás</span>
					</a>

					{#if auth.token}
						<a
							href="/dashboard"
							class="btn-ghost !px-2 sm:!px-3 {dashboardActive ? 'bg-white text-violet-700 shadow-sm hover:bg-white hover:text-violet-700' : ''}"
						>
							<LayoutDashboard size={16} />
							<span class="hidden sm:inline">Irányítópult</span>
						</a>
						<a
							href="/dashboard/settings"
							class="btn-ghost !px-2 sm:!px-3 {settingsActive ? 'bg-white text-violet-700 shadow-sm hover:bg-white hover:text-violet-700' : ''}"
						>
							<Settings size={16} />
							<span class="hidden sm:inline">Beállítások</span>
						</a>
						<span
							class="mx-1 hidden h-8 w-8 items-center justify-center rounded-full bg-gradient-to-br from-violet-500 to-fuchsia-500 text-xs font-bold text-white shadow-sm md:inline-flex"
							title={auth.user?.name ?? ''}
						>
							{(auth.user?.name ?? '?').trim().charAt(0).toUpperCase() || '?'}
						</span>
						<button type="button" class="btn-ghost !px-2 sm:!px-3" onclick={logout}>
							<LogOut size={16} />
							<span class="hidden sm:inline">Kilépés</span>
						</button>
					{:else}
						<a href="/login" class="btn-ghost !px-2 sm:!px-3">
							<LogIn size={16} />
							<span class="hidden sm:inline">Belépés</span>
						</a>
						<a href="/register" class="btn-primary !px-3 !py-2 !text-xs sm:!px-4 sm:!py-2.5 sm:!text-sm">Regisztráció</a>
					{/if}
				</nav>
			</div>
		</header>
	{/if}

	<main class="flex-1">
		{@render children()}
	</main>

	{#if showChrome}
		<footer class="border-t border-white/60 bg-white/40 px-4 py-6 text-center text-xs text-slate-400 backdrop-blur">
			kwiz.hu – kvízkészítő és hosztoló platform
		</footer>
	{/if}
</div>
