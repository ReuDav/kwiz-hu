<script lang="ts">
	import { page } from '$app/state';
	import { DoorOpen, Home } from 'lucide-svelte';

	const is404 = $derived(page.status === 404);
</script>

<svelte:head>
	<title>{is404 ? 'Az oldal nem található' : 'Hiba történt'} – kwiz.hu</title>
</svelte:head>

<div class="mx-auto flex min-h-[70vh] max-w-lg flex-col items-center justify-center px-4 py-12 text-center">
	<p class="display-num text-[5.5rem] leading-none text-violet-600 sm:text-[7rem]">{page.status || 404}</p>
	<h1 class="mt-2 break-words text-[2rem] font-extrabold tracking-[-0.02em] text-slate-900 sm:text-4xl">
		{is404 ? 'Ezt az oldalt nem találtuk.' : 'Valami hiba történt.'}
	</h1>
	<p class="mt-3 max-w-[40ch] text-base text-slate-600">
		{is404
			? 'Lehet, hogy elírás van a címben, vagy az oldal már nem létezik. Indulj a főoldalról, vagy lépj be egy kóddal.'
			: 'Próbáld újra kicsit később. Ha a hiba marad, a főoldalról újra kezdheted.'}
	</p>
	<div class="mt-7 flex flex-wrap items-center justify-center gap-3">
		<a href="/" class="btn-primary"><Home size={18} /> Vissza a főoldalra</a>
		<a href="/join" class="btn-secondary"><DoorOpen size={18} /> Belépés kóddal</a>
	</div>
</div>
