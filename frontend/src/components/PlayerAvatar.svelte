<script lang="ts">
	import { parseAvatar } from '$lib/avatars';

	let {
		avatar,
		size = 40,
		headOnly = false,
		class: className = ''
	}: { avatar: string; size?: number; headOnly?: boolean; class?: string } = $props();

	const skin = '#f5c9a5';
	const skinDark = '#e6b28c';
	const hair = '#3f2a20';

	const cfg = $derived(parseAvatar(avatar));
	const topColor = $derived(['', '#7c3aed', '#059669', '#f59e0b', '#0284c7', '#e11d48'][cfg.top] ?? '#7c3aed');
	const topDark = $derived(['', '#5b21b6', '#047857', '#d97706', '#0369a1', '#be123c'][cfg.top] ?? '#5b21b6');
	const pantsColor = $derived(['', '#2563eb', '#a16207', '#475569', '#78350f'][cfg.pants] ?? '#2563eb');
	const longSleeves = $derived(cfg.top === 2 || cfg.top === 4);
	const viewBox = $derived(headOnly ? '22 0 56 60' : '0 0 100 150');
	const width = $derived(Math.round(size * (headOnly ? 56 / 60 : 0.667)));
</script>

<svg
	xmlns="http://www.w3.org/2000/svg"
	viewBox={viewBox}
	width={width}
	height={size}
	class="shrink-0 {className}"
	aria-hidden="true"
	focusable="false"
>
	<!-- Nadrág / lábak -->
	{#if cfg.pants === 2}
		<rect x="37" y="104" width="10" height="30" rx="4" fill={skin} />
		<rect x="53" y="104" width="10" height="30" rx="4" fill={skin} />
		<rect x="33" y="94" width="34" height="20" rx="5" fill="#a16207" />
	{:else}
		<rect x="36" y="94" width="12" height="40" rx="5" fill={pantsColor} />
		<rect x="52" y="94" width="12" height="40" rx="5" fill={pantsColor} />
		{#if cfg.pants === 4}
			<rect x="36" y="104" width="28" height="3" fill="#fbbf24" opacity="0.65" />
			<rect x="36" y="114" width="28" height="3" fill="#fbbf24" opacity="0.65" />
			<rect x="36" y="124" width="28" height="3" fill="#fbbf24" opacity="0.65" />
		{:else if cfg.pants === 3}
			<rect x="44" y="104" width="2" height="28" fill="#ffffff" opacity="0.35" />
			<rect x="54" y="104" width="2" height="28" fill="#ffffff" opacity="0.35" />
		{/if}
	{/if}

	<!-- Cipő -->
	{#if cfg.shoes === 1}
		<rect x="31" y="130" width="19" height="11" rx="5" fill="#f8fafc" />
		<rect x="50" y="130" width="19" height="11" rx="5" fill="#f8fafc" />
		<rect x="31" y="138" width="19" height="3" rx="1.5" fill="#7c3aed" />
		<rect x="50" y="138" width="19" height="3" rx="1.5" fill="#7c3aed" />
	{:else if cfg.shoes === 2}
		<rect x="33" y="120" width="16" height="22" rx="5" fill="#92400e" />
		<rect x="51" y="120" width="16" height="22" rx="5" fill="#92400e" />
		<rect x="31" y="138" width="19" height="4" rx="2" fill="#451a03" />
		<rect x="50" y="138" width="19" height="4" rx="2" fill="#451a03" />
	{:else if cfg.shoes === 3}
		<rect x="33" y="124" width="17" height="18" rx="5" fill="#e11d48" />
		<rect x="50" y="124" width="17" height="18" rx="5" fill="#e11d48" />
		<rect x="31" y="138" width="19" height="4" rx="2" fill="#f8fafc" />
		<rect x="50" y="138" width="19" height="4" rx="2" fill="#f8fafc" />
	{:else}
		<rect x="32" y="131" width="18" height="11" rx="5" fill="#1e293b" />
		<rect x="50" y="131" width="18" height="11" rx="5" fill="#1e293b" />
		<rect x="32" y="139" width="18" height="3" rx="1.5" fill="#475569" />
		<rect x="50" y="139" width="18" height="3" rx="1.5" fill="#475569" />
	{/if}

	<!-- Karok -->
	{#if longSleeves}
		<rect x="18" y="64" width="12" height="36" rx="6" fill={topColor} />
		<rect x="70" y="64" width="12" height="36" rx="6" fill={topColor} />
	{:else}
		<rect x="21" y="70" width="9" height="20" rx="4.5" fill={skin} />
		<rect x="70" y="70" width="9" height="20" rx="4.5" fill={skin} />
		<rect x="18" y="62" width="13" height="18" rx="6" fill={topColor} />
		<rect x="69" y="62" width="13" height="18" rx="6" fill={topColor} />
	{/if}

	<!-- Nyak -->
	<rect x="44" y="53" width="12" height="11" rx="4" fill={skinDark} />

	<!-- Felső -->
	<rect x="28" y="60" width="44" height="42" rx="10" fill={topColor} />
	{#if cfg.top === 2}
		<path d="M37 62 Q50 74 63 62 L61 58 Q50 66 39 58 Z" fill={topDark} />
		<rect x="40" y="84" width="20" height="10" rx="4" fill={topDark} opacity="0.55" />
	{:else if cfg.top === 3}
		<rect x="28" y="70" width="44" height="5" fill="#ffffff" opacity="0.7" />
		<rect x="28" y="82" width="44" height="5" fill="#ffffff" opacity="0.7" />
		<rect x="28" y="94" width="44" height="5" fill="#ffffff" opacity="0.7" />
	{:else if cfg.top === 4}
		<rect x="28" y="60" width="44" height="50" rx="10" fill={topColor} />
		<line x1="50" y1="64" x2="50" y2="108" stroke={topDark} stroke-width="2" />
		<circle cx="50" cy="76" r="2" fill="#f8fafc" />
		<circle cx="50" cy="88" r="2" fill="#f8fafc" />
		<circle cx="50" cy="100" r="2" fill="#f8fafc" />
	{:else if cfg.top === 5}
		<line x1="50" y1="60" x2="50" y2="102" stroke="#f8fafc" stroke-width="2" />
		<rect x="18" y="78" width="13" height="4" fill="#f8fafc" opacity="0.8" />
		<rect x="69" y="78" width="13" height="4" fill="#f8fafc" opacity="0.8" />
	{:else}
		<path d="M43 60 Q50 68 57 60" fill="none" stroke={topDark} stroke-width="3" stroke-linecap="round" />
	{/if}

	<!-- Kesztyű / kezek -->
	{#if cfg.gloves === 2}
		<rect x="12" y="86" width="19" height="17" rx="7" fill="#dc2626" />
		<rect x="69" y="86" width="19" height="17" rx="7" fill="#dc2626" />
		<rect x="17" y="88" width="9" height="4" rx="2" fill="#fca5a5" opacity="0.8" />
		<rect x="74" y="88" width="9" height="4" rx="2" fill="#fca5a5" opacity="0.8" />
	{:else if cfg.gloves === 1}
		<circle cx="24" cy="96" r="6" fill="#f1f5f9" stroke="#cbd5e1" stroke-width="1" />
		<circle cx="76" cy="96" r="6" fill="#f1f5f9" stroke="#cbd5e1" stroke-width="1" />
	{:else if cfg.gloves === 3}
		<circle cx="24" cy="96" r="6.5" fill="#38bdf8" />
		<circle cx="20" cy="92" r="2.5" fill="#38bdf8" />
		<circle cx="76" cy="96" r="6.5" fill="#38bdf8" />
		<circle cx="80" cy="92" r="2.5" fill="#38bdf8" />
	{:else}
		<circle cx="24" cy="96" r="5.5" fill={skin} />
		<circle cx="76" cy="96" r="5.5" fill={skin} />
	{/if}

	<!-- Sál / nyaklánc -->
	{#if cfg.scarf === 1}
		<rect x="37" y="56" width="26" height="10" rx="5" fill="#dc2626" />
		<rect x="56" y="64" width="8" height="20" rx="4" fill="#dc2626" />
		<rect x="56" y="76" width="8" height="3" fill="#fca5a5" opacity="0.7" />
	{:else if cfg.scarf === 2}
		<path d="M40 60 Q50 69 60 60" fill="none" stroke="#f59e0b" stroke-width="2.5" stroke-linecap="round" />
		<circle cx="50" cy="68" r="3.5" fill="#fbbf24" stroke="#d97706" stroke-width="1" />
	{:else if cfg.scarf === 3}
		<rect x="37" y="56" width="26" height="10" rx="5" fill="#0d9488" />
		<rect x="40" y="56" width="4" height="10" fill="#ffffff" opacity="0.75" />
		<rect x="50" y="56" width="4" height="10" fill="#ffffff" opacity="0.75" />
		<rect x="56" y="64" width="8" height="19" rx="4" fill="#0d9488" />
		<rect x="56" y="72" width="8" height="3" fill="#ffffff" opacity="0.75" />
	{:else}
		<path d="M43 58 Q50 63 57 58" fill="none" stroke={skinDark} stroke-width="2" stroke-linecap="round" />
	{/if}

	<!-- Fej -->
	<circle cx="29" cy="37" r="4.5" fill={skinDark} />
	<circle cx="71" cy="37" r="4.5" fill={skinDark} />
	<circle cx="50" cy="36" r="21" fill={skin} />
	<path d="M30 35 Q30 14 50 14 Q70 14 70 35 Q62 23 50 23 Q38 23 30 35 Z" fill={hair} />

	<!-- Arc -->
	<circle cx="42" cy="37" r="2.4" fill="#1e293b" />
	<circle cx="58" cy="37" r="2.4" fill="#1e293b" />
	<path d="M38 31 Q42 29 46 31" fill="none" stroke={hair} stroke-width="1.8" stroke-linecap="round" />
	<path d="M54 31 Q58 29 62 31" fill="none" stroke={hair} stroke-width="1.8" stroke-linecap="round" />
	<path d="M44 45 Q50 50 56 45" fill="none" stroke="#1e293b" stroke-width="2.2" stroke-linecap="round" />

	<!-- Szemüveg -->
	{#if cfg.glasses === 1}
		<circle cx="42" cy="38" r="6" fill="#ffffff" fill-opacity="0.3" stroke="#1e293b" stroke-width="2" />
		<circle cx="58" cy="38" r="6" fill="#ffffff" fill-opacity="0.3" stroke="#1e293b" stroke-width="2" />
		<line x1="48" y1="38" x2="52" y2="38" stroke="#1e293b" stroke-width="2" />
		<line x1="30" y1="37" x2="36" y2="38" stroke="#1e293b" stroke-width="2" />
		<line x1="64" y1="38" x2="70" y2="37" stroke="#1e293b" stroke-width="2" />
	{:else if cfg.glasses === 2}
		<rect x="34" y="32" width="14" height="10" rx="4" fill="#0f172a" />
		<rect x="52" y="32" width="14" height="10" rx="4" fill="#0f172a" />
		<line x1="48" y1="36" x2="52" y2="36" stroke="#0f172a" stroke-width="2" />
		<line x1="30" y1="35" x2="36" y2="36" stroke="#0f172a" stroke-width="2" />
		<line x1="64" y1="36" x2="70" y2="35" stroke="#0f172a" stroke-width="2" />
	{:else if cfg.glasses === 3}
		<path d="M32 34 Q50 30 68 34 L67 43 Q50 40 33 43 Z" fill="#7c3aed" fill-opacity="0.85" stroke="#5b21b6" stroke-width="1.5" />
		<path d="M36 36 Q50 33 64 36" fill="none" stroke="#e9d5ff" stroke-width="1.5" />
	{/if}

	<!-- Kalap -->
	{#if cfg.hat === 1}
		<path d="M30 29 Q31 9 50 9 Q69 9 70 29 Z" fill="#7c3aed" />
		<path d="M62 27 Q80 26 79 34 Q74 38 62 33 Z" fill="#5b21b6" />
		<circle cx="50" cy="10" r="2.5" fill="#5b21b6" />
	{:else if cfg.hat === 2}
		<rect x="36" y="2" width="28" height="26" rx="2" fill="#1e293b" />
		<rect x="36" y="19" width="28" height="5" fill="#7c3aed" />
		<rect x="27" y="25" width="46" height="5" rx="2.5" fill="#1e293b" />
	{:else if cfg.hat === 3}
		<path d="M34 27 L34 11 L42 19 L50 7 L58 19 L66 11 L66 27 Z" fill="#f59e0b" stroke="#d97706" stroke-width="1.5" stroke-linejoin="round" />
		<circle cx="40" cy="23" r="2" fill="#ef4444" />
		<circle cx="50" cy="19" r="2" fill="#38bdf8" />
		<circle cx="60" cy="23" r="2" fill="#ef4444" />
	{:else if cfg.hat === 4}
		<path d="M50 0 L67 27 L33 27 Z" fill="#6d28d9" />
		<rect x="27" y="25" width="46" height="5" rx="2.5" fill="#4c1d95" />
		<circle cx="50" cy="17" r="2.4" fill="#fde047" />
	{:else if cfg.hat === 5}
		<path d="M31 27 Q31 10 50 10 Q69 10 69 27 Z" fill="#14b8a6" />
		<rect x="31" y="23" width="38" height="7" rx="3.5" fill="#0d9488" />
		<circle cx="50" cy="8" r="4.5" fill="#5eead4" />
	{/if}
</svg>
