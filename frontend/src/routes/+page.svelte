<script lang="ts">
	import { goto } from '$app/navigation';
	import { Sparkles, Play, PencilRuler, Bot, Trophy, ArrowRight, DoorOpen } from 'lucide-svelte';
	import CodeInput from '$components/CodeInput.svelte';

	let joinCode = $state('');

	function goJoin() {
		goto(joinCode ? `/join?code=${joinCode}` : '/join');
	}

	const steps = [
		{ n: '1', title: 'Írd meg a kérdéseket', text: '14 típussal, saját idővel és pontszámmal. Az AI generátor is segít.' },
		{ n: '2', title: 'Oszd meg a kódot', text: 'A játékosok névvel és avatarral lépnek be. Regisztráció nincs.' },
		{ n: '3', title: 'Játsszatok le', text: 'Élőben hosztolva vagy házi feladatként. A riport és az Excel export a végén.' }
	];

	const features = [
		{ icon: PencilRuler, title: 'Kvíz szerkesztő', text: '14 kérdéstípus, saját időlimit és pontszám.' },
		{ icon: Bot, title: 'AI generátor', text: 'Téma vagy bemásolt szöveg: az AI összeállítja a kérdéseket.' },
		{ icon: Play, title: 'Élő és kiadott játék', text: 'Hosztold élőben saját tempóban, vagy add fel házi feladatként.' },
		{ icon: Trophy, title: 'Riportok', text: 'Dobogó, pontosság és játékos-kérdés mátrix, Excel exporttal.' }
	];
</script>

<svelte:head>
	<title>kwiz.hu – kvízkészítő és hosztoló platform</title>
</svelte:head>

<div class="home-page">
<section class="mx-auto max-w-6xl px-4 pb-4 pt-10 sm:pt-14 lg:pt-20">
	<div class="grid gap-8 lg:grid-cols-[1.05fr_0.95fr] lg:items-center lg:gap-12">
		<div class="min-w-0">
			<p class="eyebrow">Kvízkészítő és élő játék</p>
			<h1 class="break-words text-[2.5rem] font-extrabold leading-[1.04] tracking-[-0.02em] text-slate-900 sm:text-6xl">
				Kvíz, ami<br />azonnal megy.
			</h1>
			<p class="mt-5 max-w-[46ch] text-lg leading-relaxed text-slate-600">
				Tanároknak, edzőknek, csapatoknak. A játékosok 5 jegyű kóddal, regisztráció nélkül lépnek be.
				14 kérdéstípus, riport és dobogó a játék végén.
			</p>
			<a href="/dashboard" class="mt-7 inline-flex min-h-12 items-center gap-2 text-base font-bold text-slate-900 underline decoration-2 decoration-violet-600 underline-offset-4 hover:decoration-slate-900">
				Kvízt szeretnék hosztolni <ArrowRight size={18} />
			</a>
		</div>

		<div class="card min-w-0 p-5 sm:p-7">
			<p class="text-base font-bold text-slate-900">Van belépőkódod?</p>
			<form class="mt-4" onsubmit={(e) => { e.preventDefault(); goJoin(); }}>
				<div class="min-w-0">
					<CodeInput bind:value={joinCode} label="Belépőkód" onenter={goJoin} />
				</div>
				<button type="submit" class="btn-primary mt-5 w-full !min-h-14 !text-lg">
					Belépek <ArrowRight size={20} />
				</button>
			</form>
			<p class="mt-4 text-center text-sm text-slate-600">
				A hosztól kapott 5 jegyű kód kell. Regisztráció nem.
			</p>
			<a href="/join" class="mt-3 flex min-h-11 items-center justify-center gap-2 text-sm font-semibold text-slate-700 underline underline-offset-4 hover:text-slate-900">
				<DoorOpen size={16} /> Csatlakozás névvel és avatarral
			</a>
		</div>
	</div>
</section>

<section class="mx-auto max-w-6xl px-4 py-10 sm:py-14">
	<h2 class="text-[1.75rem] font-extrabold tracking-[-0.015em] text-slate-900 sm:text-3xl">Hogyan megy?</h2>
	<div class="mt-5 grid gap-4 md:grid-cols-3">
		{#each steps as step}
			<div class="card p-6">
				<span class="big-num block text-[3.25rem] leading-none text-violet-600">{step.n}</span>
				<h3 class="mt-2 text-xl font-bold text-slate-900">{step.title}</h3>
				<p class="mt-1.5 text-base leading-relaxed text-slate-600">{step.text}</p>
			</div>
		{/each}
	</div>
</section>

<section class="mx-auto max-w-6xl px-4 pb-14">
	<div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
		{#each features as feature}
			<div class="card !rounded-3xl p-5">
				<div class="flex items-center gap-3">
					<span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl border-2 border-slate-900 bg-violet-100 text-slate-900">
						<feature.icon size={20} />
					</span>
					<h3 class="text-2xl font-extrabold tracking-[-0.015em] text-slate-900">{feature.title}</h3>
				</div>
				<p class="mt-2 text-sm leading-relaxed text-slate-600">{feature.text}</p>
			</div>
		{/each}
	</div>
</section>
</div>
