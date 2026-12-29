<script lang="ts">
	import { untrack } from 'svelte';
	import { api, ApiError } from '$lib/api';
	import type { GroupMember, ParticipantGroup } from '$lib/types';
	import { X, Plus, Trash2, Save, LoaderCircle } from 'lucide-svelte';

	let {
		group,
		onclose,
		onsaved
	}: {
		group: ParticipantGroup | null;
		onclose: () => void;
		onsaved: () => void | Promise<void>;
	} = $props();

	// A felugró ablak minden megnyitáskor újra létrejön, ezért az induló érték a megnyitott csoportból jön.
	let name = $state(untrack(() => group?.name ?? ''));
	let members = $state<GroupMember[]>(
		untrack(() =>
			group?.members?.length ? group.members.map((m) => ({ name: m.name, email: m.email })) : [{ name: '', email: '' }]
		)
	);
	let saving = $state(false);
	let error = $state('');

	function addRow() {
		members = [...members, { name: '', email: '' }];
	}

	function removeRow(index: number) {
		if (members.length <= 1) {
			members = [{ name: '', email: '' }];
			return;
		}
		members = members.filter((_, i) => i !== index);
	}

	async function save() {
		error = '';
		if (!name.trim()) {
			error = 'Add meg a csoport nevét.';
			return;
		}
		const cleaned = members
			.map((m) => ({ name: m.name.trim(), email: m.email.trim() }))
			.filter((m) => m.name !== '' || m.email !== '');
		if (cleaned.length === 0) {
			error = 'Adj meg legalább egy tagot (név és e-mail cím).';
			return;
		}
		for (let i = 0; i < cleaned.length; i++) {
			if (!cleaned[i].name) {
				error = `Tag #${i + 1}: add meg a nevet.`;
				return;
			}
			if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(cleaned[i].email)) {
				error = `Tag #${i + 1}: érvényes e-mail címet adj meg.`;
				return;
			}
		}
		saving = true;
		try {
			await api('/groups/save.php', {
				method: 'POST',
				auth: true,
				body: { id: group?.id ?? 0, name: name.trim(), members: cleaned }
			});
			await onsaved();
		} catch (e) {
			error = e instanceof ApiError ? e.message : 'Nem sikerült menteni a csoportot.';
		} finally {
			saving = false;
		}
	}
</script>

<div class="modal-overlay fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-3 backdrop-blur-sm sm:p-4">
	<div class="modal-panel card max-h-[92vh] w-full max-w-xl overflow-y-auto p-4 shadow-2xl sm:p-6" role="dialog" aria-modal="true" aria-label="Csoport szerkesztése">
		<div class="flex items-start justify-between gap-4">
			<div>
				<h2 class="text-2xl font-extrabold tracking-[-0.015em] text-slate-900">{group ? 'Csoport / osztály szerkesztése' : 'Új csoport / osztály'}</h2>
				<p class="mt-1 text-sm text-slate-500">A tagok nevét és e-mail címét egyszer rögzíted, utána a házi feladatot egy kattintással elküldheted nekik.</p>
			</div>
			<button type="button" class="btn-ghost !px-2" onclick={onclose} disabled={saving} aria-label="Bezárás">
				<X size={18} />
			</button>
		</div>

		<div class="mt-5 space-y-4">
			<div>
				<label class="label" for="group-name">Csoport / osztály neve</label>
				<input id="group-name" class="input" type="text" maxlength="120" bind:value={name} placeholder="Pl. 10. E osztály" autocomplete="off" />
			</div>

			<div>
				<div class="flex items-center justify-between gap-3">
					<span class="label !mb-0">Tagok ({members.length})</span>
					<button type="button" class="btn-secondary !min-h-10 !px-3 !py-1.5 !text-xs" onclick={addRow} disabled={saving || members.length >= 300}>
						<Plus size={14} /> Tag hozzáadása
					</button>
				</div>
				<div class="mt-2 space-y-2">
					{#each members as member, i (i)}
						<div class="grid grid-cols-1 gap-2 min-[480px]:grid-cols-[1fr_1fr_auto]">
							<input
								class="input !py-2 !text-sm"
								type="text"
								maxlength="100"
								bind:value={member.name}
								placeholder={`${i + 1}. tag neve`}
								aria-label={`${i + 1}. tag neve`}
								autocomplete="off"
							/>
							<input
								class="input !py-2 !text-sm"
								type="email"
								maxlength="190"
								bind:value={member.email}
								placeholder="pelda@iskola.hu"
								aria-label={`${i + 1}. tag e-mail címe`}
								autocomplete="off"
							/>
							<button
								type="button"
								class="flex min-h-11 items-center justify-center rounded-xl px-2 text-slate-400 transition hover:bg-rose-50 hover:text-rose-600"
								onclick={() => removeRow(i)}
								disabled={saving}
								aria-label={`${i + 1}. tag törlése`}
								title="Tag törlése"
							>
								<Trash2 size={16} />
							</button>
						</div>
					{/each}
				</div>
				<p class="mt-2 text-xs text-slate-500">Az üres sorokat mentéskor kihagyjuk. Ugyanaz az e-mail cím csak egyszer kerül be.</p>
			</div>

			{#if error}
				<p class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-700" role="alert">{error}</p>
			{/if}

			<div class="flex flex-wrap justify-end gap-2">
				<button type="button" class="btn-secondary" onclick={onclose} disabled={saving}>Mégse</button>
				<button type="button" class="btn-primary" onclick={save} disabled={saving}>
					{#if saving}<LoaderCircle class="animate-spin" size={18} />{:else}<Save size={18} />{/if}
					Csoport mentése
				</button>
			</div>
		</div>
	</div>
</div>
