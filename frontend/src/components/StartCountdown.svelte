<script lang="ts">
	let { value }: { value: number | null } = $props();
</script>

{#if value !== null}
	<div
		class="fixed inset-0 z-[100] flex items-center justify-center bg-slate-950/75 backdrop-blur-sm"
		role="status"
		aria-live="assertive"
		aria-label={`A játék ${value} másodperc múlva indul`}
	>
		{#key value}
			<span
				class="countdown-number select-none text-[10rem] font-extrabold leading-none text-white drop-shadow-[0_8px_40px_rgba(139,92,246,0.75)] sm:text-[14rem]"
			>
				{value}
			</span>
		{/key}
	</div>
{/if}
