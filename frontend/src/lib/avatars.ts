export type AvatarCategoryKey = 'hat' | 'top' | 'pants' | 'gloves' | 'shoes' | 'scarf' | 'glasses';

export interface AvatarOption {
	id: number;
	label: string;
	color: string;
}

export interface AvatarConfig {
	hat: number;
	top: number;
	pants: number;
	gloves: number;
	shoes: number;
	scarf: number;
	glasses: number;
}

export interface AvatarCategory {
	key: AvatarCategoryKey;
	label: string;
	options: AvatarOption[];
}

export const AVATAR_CATEGORIES: AvatarCategory[] = [
	{
		key: 'hat',
		label: 'Kalap',
		options: [
			{ id: 0, label: 'Nincs', color: '#cbd5e1' },
			{ id: 1, label: 'Baseball sapka', color: '#7c3aed' },
			{ id: 2, label: 'Cilinder', color: '#1e293b' },
			{ id: 3, label: 'Korona', color: '#f59e0b' },
			{ id: 4, label: 'Varázsló kalap', color: '#6d28d9' },
			{ id: 5, label: 'Kötött sapka', color: '#14b8a6' }
		]
	},
	{
		key: 'top',
		label: 'Felső',
		options: [
			{ id: 1, label: 'Póló', color: '#7c3aed' },
			{ id: 2, label: 'Kapucnis pulóver', color: '#059669' },
			{ id: 3, label: 'Csíkos póló', color: '#f59e0b' },
			{ id: 4, label: 'Kabát', color: '#0284c7' },
			{ id: 5, label: 'Melegítő felső', color: '#e11d48' }
		]
	},
	{
		key: 'pants',
		label: 'Nadrág',
		options: [
			{ id: 1, label: 'Farmer', color: '#2563eb' },
			{ id: 2, label: 'Rövidnadrág', color: '#a16207' },
			{ id: 3, label: 'Melegítőnadrág', color: '#475569' },
			{ id: 4, label: 'Kockás nadrág', color: '#78350f' }
		]
	},
	{
		key: 'gloves',
		label: 'Kesztyű',
		options: [
			{ id: 0, label: 'Nincs', color: '#cbd5e1' },
			{ id: 1, label: 'Kesztyű', color: '#f1f5f9' },
			{ id: 2, label: 'Bokszkesztyű', color: '#dc2626' },
			{ id: 3, label: 'Téli kesztyű', color: '#38bdf8' }
		]
	},
	{
		key: 'shoes',
		label: 'Cipő',
		options: [
			{ id: 1, label: 'Tornacipő', color: '#f8fafc' },
			{ id: 2, label: 'Csizma', color: '#92400e' },
			{ id: 3, label: 'Magas szárú cipő', color: '#e11d48' },
			{ id: 4, label: 'Fekete cipő', color: '#1e293b' }
		]
	},
	{
		key: 'scarf',
		label: 'Sál / nyaklánc',
		options: [
			{ id: 0, label: 'Nincs', color: '#cbd5e1' },
			{ id: 1, label: 'Sál', color: '#dc2626' },
			{ id: 2, label: 'Arany nyaklánc', color: '#f59e0b' },
			{ id: 3, label: 'Csíkos sál', color: '#0d9488' }
		]
	},
	{
		key: 'glasses',
		label: 'Szemüveg',
		options: [
			{ id: 0, label: 'Nincs', color: '#cbd5e1' },
			{ id: 1, label: 'Kerek szemüveg', color: '#1e293b' },
			{ id: 2, label: 'Napszemüveg', color: '#0f172a' },
			{ id: 3, label: 'Sportszemüveg', color: '#7c3aed' }
		]
	}
];

export const DEFAULT_AVATAR = 'v1-h1-t1-p1-g0-s1-n0-e0';

function clamp(value: number, min: number, max: number): number {
	return Math.max(min, Math.min(max, value));
}

function legacyAvatar(code: string): AvatarConfig {
	let h = 7;
	for (let i = 0; i < code.length; i++) {
		h = (h * 31 + code.charCodeAt(i)) % 1000003;
	}
	return {
		hat: h % 6,
		top: 1 + ((h >> 3) % 5),
		pants: 1 + ((h >> 5) % 4),
		gloves: (h >> 7) % 4,
		shoes: 1 + ((h >> 9) % 4),
		scarf: (h >> 11) % 4,
		glasses: (h >> 13) % 4
	};
}

/** Avatar kód vagy régi emoji kulcs feloldása figurává. */
export function parseAvatar(code: string): AvatarConfig {
	const m = /^v1-h(\d)-t(\d)-p(\d)-g(\d)-s(\d)-n(\d)-e(\d)$/.exec((code ?? '').trim());
	if (!m) {
		return legacyAvatar(code ?? '');
	}
	return {
		hat: clamp(Number(m[1]), 0, 5),
		top: clamp(Number(m[2]), 1, 5),
		pants: clamp(Number(m[3]), 1, 4),
		gloves: clamp(Number(m[4]), 0, 3),
		shoes: clamp(Number(m[5]), 1, 4),
		scarf: clamp(Number(m[6]), 0, 3),
		glasses: clamp(Number(m[7]), 0, 3)
	};
}

export function encodeAvatar(cfg: AvatarConfig): string {
	return `v1-h${clamp(cfg.hat, 0, 5)}-t${clamp(cfg.top, 1, 5)}-p${clamp(cfg.pants, 1, 4)}-g${clamp(cfg.gloves, 0, 3)}-s${clamp(cfg.shoes, 1, 4)}-n${clamp(cfg.scarf, 0, 3)}-e${clamp(cfg.glasses, 0, 3)}`;
}

export function randomAvatar(): string {
	const pick = (max: number, min = 0) => min + Math.floor(Math.random() * (max - min + 1));
	return encodeAvatar({
		hat: pick(5),
		top: pick(5, 1),
		pants: pick(4, 1),
		gloves: pick(3),
		shoes: pick(4, 1),
		scarf: pick(3),
		glasses: pick(3)
	});
}
