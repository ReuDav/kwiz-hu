<script lang="ts">
	let {
		value,
		onchange,
		placeholder = '',
		disabled = false,
		ariaLabel = ''
	}: {
		value: string[];
		onchange: (items: string[]) => void;
		placeholder?: string;
		disabled?: boolean;
		ariaLabel?: string;
	} = $props();

	function listText(items: string[] | undefined): string {
		return (items ?? []).filter((s) => s !== '').join(', ');
	}

	let draft = $state('');
	let lastEmitted = $state('');

	$effect(() => {
		const incoming = listText(value);
		if (incoming !== lastEmitted) {
			lastEmitted = incoming;
			draft = incoming;
		}
	});

	function handleInput(event: Event) {
		const raw = (event.currentTarget as HTMLInputElement).value;
		draft = raw;
		const items = raw
			.split(',')
			.map((s) => s.trim())
			.filter((s) => s !== '');
		lastEmitted = items.join(', ');
		onchange(items);
	}
</script>

<input class="input" {placeholder} {disabled} aria-label={ariaLabel} value={draft} oninput={handleInput} />
