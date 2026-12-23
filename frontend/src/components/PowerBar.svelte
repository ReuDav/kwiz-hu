<script lang="ts">
	import { Sparkles, Scissors, Clock, Zap, Gift, LoaderCircle, Check } from 'lucide-svelte';
	import PlayerAvatar from '$components/PlayerAvatar.svelte';
	import { POWERUP_LABELS, POWERUP_DESCRIPTIONS, type BonusPlayer } from '$lib/types';

	interface Props {
		powers: string[];
		players: BonusPlayer[];
		canUseQuestion: boolean;
		canGift: boolean;
		questionType: string;
		busy: boolean;
		error: string;
		message: string;
		onUse: (power: string, targetId?: number) => void;
	}

	let { powers, players, canUseQuestion, canGift, questionType, busy, error, message, onUse }: Props = $props();

	let giftOpen = $state(false);

	const others = $derived(players.filter((p) => !p.is_me));
	const icons: Record<string, typeof Zap> = {
		double_points: Sparkles,
		fifty_fifty: Scissors,
		time_freeze: Clock,
		supersonic: Zap,
		gift: Gift
	};

	$effect(() => {
		if (giftOpen && (others.length === 0 || !powers.includes('gift'))) {
			giftOpen = false;
		}
	});

	function fiftyFiftyAllowed(): boolean {
		return questionType === 'multiple_choice' || questionType === 'true_false';
	}

	function disabledFor(power: string): boolean {
		if (busy) return true;
		if (power === 'gift') return !canGift || others.length === 0;
		if (power === 'fifty_fifty' && !fiftyFiftyAllowed()) return true;
		return !canUseQuestion;
	}

	function titleFor(power: string): string {
		if (power === 'fifty_fifty' && !fiftyFiftyAllowed()) {
			return 'A felező csak feleletválasztós kérdésnél használható.';
		}
		return POWERUP_DESCRIPTIONS[power] ?? '';
	}
</script>

{#if powers.length > 0 || giftOpen}
	<div class="mx-auto mt-4 w-full max-w-xl rounded-2xl bg-slate-950/80 px-3 py-3 ring-1 ring-white/10">
		<p class="text-center text-xs font-bold uppercase tracking-wide text-violet-200">Szuper képességeid ({powers.length}/3)</p>
		{#if powers.length > 0}
			<div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-3">
				{#each powers as power (power)}
					{@const Icon = icons[power] ?? Sparkles}
					<button
						type="button"
						class="flex min-h-14 flex-col items-center justify-center gap-0.5 rounded-xl bg-white/10 px-2.5 py-2 text-center text-white ring-1 ring-white/15 transition hover:bg-white/20 disabled:cursor-not-allowed disabled:opacity-45"
						disabled={disabledFor(power)}
						title={titleFor(power)}
						onclick={() => {
							if (power === 'gift') {
								giftOpen = true;
							} else {
								onUse(power);
							}
						}}
					>
						<span class="inline-flex items-center gap-1.5 text-sm font-extrabold">
							{#if busy && giftOpen && power === 'gift'}<LoaderCircle class="animate-spin motion-reduce:animate-none" size={15} />{:else}<Icon size={16} class="text-amber-300" />{/if}
							{POWERUP_LABELS[power] ?? power}
						</span>
						<span class="text-[11px] leading-tight text-violet-200">{POWERUP_DESCRIPTIONS[power] ?? ''}</span>
					</button>
				{/each}
			</div>
		{/if}

		{#if message}
			<p class="mt-2 text-center text-xs font-semibold text-emerald-200" role="status">{message}</p>
		{/if}
		{#if error}
			<p class="mt-2 text-center text-xs font-semibold text-rose-200" role="alert">{error}</p>
		{/if}

		{#if giftOpen && powers.includes('gift')}
			<div class="mt-3 rounded-xl bg-white/10 p-2.5 ring-1 ring-white/15">
				<p class="text-center text-sm font-bold text-amber-200">Kinek ajándékozol +300 pontot?</p>
				{#if others.length === 0}
					<p class="mt-1 text-center text-xs text-violet-200">Nincs másik játékos, akinek ajándékozhatnál.</p>
				{:else}
					<div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2">
						{#each others as p (p.id)}
							<button
								type="button"
								class="flex min-h-11 items-center gap-2 rounded-xl bg-white/10 px-3 py-2 text-left text-sm font-semibold text-white ring-1 ring-white/15 transition hover:bg-white/20 disabled:opacity-50"
								disabled={busy || !canGift}
								onclick={() => {
									giftOpen = false;
									onUse('gift', p.id);
								}}
							>
								<PlayerAvatar avatar={p.avatar} size={24} headOnly />
								<span class="min-w-0 flex-1 truncate">{p.nickname}</span>
								{#if busy}<LoaderCircle class="animate-spin" size={14} />{:else}<Check size={14} class="text-amber-200" />{/if}
							</button>
						{/each}
					</div>
				{/if}
				<div class="mt-2 text-center">
					<button type="button" class="text-xs font-semibold text-violet-200 underline underline-offset-2" onclick={() => (giftOpen = false)}>Mégse</button>
				</div>
			</div>
		{/if}
	</div>
{/if}
