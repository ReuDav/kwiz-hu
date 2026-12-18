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

	const showChrome = $derived(
		!page.url.pathname.startsWith('/play') &&
			!page.url.pathname.startsWith('/host') &&
			!page.url.pathname.startsWith('/join')
	);

	function logout() {
		auth.logout();
		goto('/');
	}
</script>

<div class="flex min-h-screen flex-col">
	{#if showChrome}
		<header class="sticky top-0 z-40 border-b border-slate-200 bg-white/85 backdrop-blur">
			<div class="mx-auto flex h-16 max-w-6xl items-center justify-between gap-4 px-4">
				<a href="/" class="flex items-center gap-2 text-lg font-extrabold tracking-tight text-violet-700">
					<span class="flex h-9 w-9 items-center justify-center rounded-xl bg-violet-600 text-white">
						<Sparkles size={18} />
					</span>
					Kvízpad
				</a>

				<nav class="flex items-center gap-1 sm:gap-2">
					<a href="/join" class="btn-ghost">
						<DoorOpen size={16} />
						<span class="hidden sm:inline">Csatlakozás</span>
					</a>

					{#if auth.token}
						<a href="/dashboard" class="btn-ghost">
							<LayoutDashboard size={16} />
							<span class="hidden sm:inline">Irányítópult</span>
						</a>
						<a href="/dashboard/settings" class="btn-ghost">
							<Settings size={16} />
							<span class="hidden sm:inline">Beállítások</span>
						</a>
						<span class="hidden text-sm text-slate-500 md:inline">{auth.user?.name ?? ''}</span>
						<button type="button" class="btn-ghost" onclick={logout}>
							<LogOut size={16} />
							<span class="hidden sm:inline">Kilépés</span>
						</button>
					{:else}
						<a href="/login" class="btn-ghost">
							<LogIn size={16} />
							Belépés
						</a>
						<a href="/register" class="btn-primary !px-4 !py-2">Regisztráció</a>
					{/if}
				</nav>
			</div>
		</header>
	{/if}

	<main class="flex-1">
		{@render children()}
	</main>

	{#if showChrome}
		<footer class="border-t border-slate-200 bg-white py-6 text-center text-xs text-slate-400">
			Kvízpad – kvízkészítő és hosztoló platform
		</footer>
	{/if}
</div>
