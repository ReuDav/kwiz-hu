<script lang="ts">
	import { tick } from 'svelte';

	let {
		value = $bindable(''),
		length = 5,
		label = 'Belépőkód',
		onenter
	}: {
		value?: string;
		length?: number;
		label?: string;
		onenter?: () => void;
	} = $props();

	let inputs: HTMLInputElement[] = [];
	let digits = $state<string[]>([]);

	function onlyDigits(raw: string): string {
		return raw.replace(/\D/g, '').slice(0, length);
	}

	function syncValue() {
		const next = digits.join('').slice(0, length);
		if (value !== next) value = next;
	}

	$effect(() => {
		const incoming = onlyDigits(value ?? '');
		if (incoming !== digits.join('')) {
			digits = Array.from({ length }, (_, i) => incoming[i] ?? '');
		}
	});

	function focusBox(index: number) {
		void tick().then(() => {
			const el = inputs[Math.max(0, Math.min(length - 1, index))];
			el?.focus();
			el?.select();
		});
	}

	function applyDigits(startIndex: number, raw: string) {
		const nums = onlyDigits(raw);
		if (nums === '') return;
		const from = nums.length >= length ? 0 : startIndex;
		const next = [...digits];
		for (let i = 0; i < nums.length && from + i < length; i++) {
			next[from + i] = nums[i];
		}
		digits = next;
		syncValue();
		focusBox(from + nums.length);
	}

	function handleInput(index: number, event: Event) {
		const input = event.currentTarget as HTMLInputElement;
		const raw = onlyDigits(input.value);
		if (raw === '') {
			// Nem számjegyet írt be: állítsuk vissza az előző értéket.
			if (input.value !== '') {
				input.value = digits[index] ?? '';
				return;
			}
			const next = [...digits];
			next[index] = '';
			digits = next;
			syncValue();
			return;
		}
		if (raw.length > 1) {
			applyDigits(index, raw);
			return;
		}
		const next = [...digits];
		next[index] = raw;
		digits = next;
		syncValue();
		if (index < length - 1) focusBox(index + 1);
	}

	function handleKeydown(index: number, event: KeyboardEvent) {
		const input = event.currentTarget as HTMLInputElement;
		if (event.key === 'Backspace' && input.value === '' && index > 0) {
			event.preventDefault();
			const next = [...digits];
			next[index - 1] = '';
			digits = next;
			syncValue();
			focusBox(index - 1);
		} else if (event.key === 'ArrowLeft' && index > 0) {
			event.preventDefault();
			focusBox(index - 1);
		} else if (event.key === 'ArrowRight' && index < length - 1) {
			event.preventDefault();
			focusBox(index + 1);
		} else if (event.key === 'Enter' && onenter) {
			event.preventDefault();
			onenter();
		}
	}

	function handlePaste(index: number, event: ClipboardEvent) {
		const raw = onlyDigits(event.clipboardData?.getData('text') ?? '');
		if (raw === '') return;
		event.preventDefault();
		applyDigits(index, raw);
	}
</script>

<div class="flex w-full justify-center gap-1.5 min-[360px]:gap-2 sm:gap-3" role="group" aria-label={label}>
	{#each Array.from({ length }) as _, i}
		<input
			bind:this={inputs[i]}
			class="h-12 min-w-0 max-w-14 flex-1 basis-0 rounded-xl border-2 border-slate-200 bg-white text-center text-xl font-extrabold text-slate-900 shadow-sm transition focus:border-violet-500 focus:outline-none focus:ring-4 focus:ring-violet-100 min-[360px]:h-14 min-[360px]:text-2xl sm:h-16 sm:max-w-16 sm:text-3xl"
			type="text"
			inputmode="numeric"
			pattern="[0-9]*"
			maxlength="1"
			autocomplete="off"
			aria-label={`${label} ${i + 1}. számjegye`}
			value={digits[i] ?? ''}
			oninput={(e) => handleInput(i, e)}
			onkeydown={(e) => handleKeydown(i, e)}
			onpaste={(e) => handlePaste(i, e)}
			onfocus={(e) => e.currentTarget.select()}
		/>
	{/each}
</div>
