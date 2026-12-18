<script lang="ts">
	import { goto } from '$app/navigation';
	import { Sparkles, Play, PencilRuler, Bot, Trophy, Zap, ArrowRight, DoorOpen } from 'lucide-svelte';

	let joinCode = $state('');

	function goJoin() {
		const code = joinCode.replace(/\D/g, '').slice(0, 6);
		goto(code ? `/join?code=${code}` : '/join');
	}

	const features = [
		{ icon: PencilRuler, title: 'Kvíz szerkesztő', text: 'Hozz létre kérdéseket 5 típussal, saját időlimittel és pontszámmal.' },
		{ icon: Bot, title: 'AI generátor', text: 'Adj meg egy témát vagy másolj be szöveget, az AI összeállítja a kérdéseket.' },
		{ icon: Play, title: 'Élő és kiadott játék', text: 'Hosztold élőben saját tempóban vagy tanári vezérléssel, vagy add fel házi feladatként.' },
		{ icon: Trophy, title: 'Riportok', text: 'Dobogó, pontossági mutatók és játékos-kérdés mátrix, CSV exporttal.' }
	];
</script>

<section class="relative overflow-hidden bg-gradient-to-br from-violet-600 via-indigo-600 to-sky-500 text-white">
	<div class="mx-auto grid max-w-6xl gap-8 px-4 py-12 sm:gap-10 sm:py-16 md:grid-cols-2 md:py-24">
		<div class="flex flex-col justify-center">
			<span class="mb-4 inline-flex w-fit max-w-full items-center gap-2 rounded-full bg-white/15 px-3 py-1 text-xs font-semibold leading-snug">
				<Zap size={14} /> Valós idejű játék, regisztráció nélküli játékosoknak
			</span>
			<h1 class="break-words text-3xl font-extrabold leading-tight sm:text-4xl md:text-5xl">
				Készíts kvízt, hosztold élőben, és lásd az eredményeket.
			</h1>
			<p class="mt-4 max-w-lg text-violet-100">
				Egyszerű kvízkészítő és hosztoló platform tanároknak, edzőknek és csapatoknak. A játékosok egy 6 jegyű kóddal,
				név és avatar megadásával azonnal bekapcsolódnak.
			</p>
							<div class="mt-8 flex flex-wrap gap-3">
					<a href="/dashboard" class="inline-flex items-center gap-2 rounded-full bg-white px-5 py-3 text-sm font-semibold text-violet-700 shadow-lg transition hover:bg-violet-50 sm:px-6 sm:text-base">
						<Sparkles size={18} /> Kvíz készítése
					</a>
					<a href="/join" class="inline-flex items-center gap-2 rounded-full border border-white/40 px-5 py-3 text-sm font-semibold text-white transition hover:bg-white/10 sm:px-6 sm:text-base">
						<DoorOpen size={18} /> Csatlakozás kóddal
					</a>
				</div>
		</div>

		<div class="flex items-center">
			<div class="w-full rounded-3xl bg-white/10 p-4 shadow-2xl ring-1 ring-white/20 backdrop-blur sm:p-6">
				<p class="mb-3 text-sm font-semibold text-violet-100">Van már belépőkódod?</p>
				<div class="flex flex-col gap-3 sm:flex-row">
					<input
						class="input !border-transparent !bg-white/95 min-w-0 text-center !text-2xl !font-bold tracking-[0.3em] !text-violet-700 sm:tracking-[0.4em]"
						maxlength="6"
						inputmode="numeric"
						placeholder="000000"
						aria-label="Belépőkód"
						bind:value={joinCode}
						onkeydown={(e) => e.key === 'Enter' && goJoin()}
					/>
					<button type="button" class="inline-flex items-center justify-center gap-2 rounded-xl bg-violet-900 px-5 py-3 font-semibold text-white transition hover:bg-violet-950" onclick={goJoin}>
						Belépek <ArrowRight size={18} />
					</button>
				</div>
				<p class="mt-3 text-xs text-violet-100">Nincs szükség regisztrációra. Csak egy becenév és egy avatar kell.</p>
			</div>
		</div>
	</div>
</section>

<section class="mx-auto max-w-6xl px-4 py-12 sm:py-14">
	<div class="grid grid-cols-1 gap-4 sm:grid-cols-2 sm:gap-5 lg:grid-cols-4">
		{#each features as feature}
			<div class="card p-5 sm:p-6">
				<div class="mb-4 flex h-11 w-11 items-center justify-center rounded-xl bg-violet-100 text-violet-700">
					<feature.icon size={22} />
				</div>
				<h3 class="font-bold text-slate-900">{feature.title}</h3>
				<p class="mt-1.5 text-sm leading-relaxed text-slate-500">{feature.text}</p>
			</div>
		{/each}
	</div>
</section>
