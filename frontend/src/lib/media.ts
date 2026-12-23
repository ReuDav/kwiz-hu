// Kérdéskép megjelenítési stílusai (magyar felirattal).
export type MediaStyle = 'contain' | 'cover' | 'fill' | 'scale-down';

export const MEDIA_STYLES: { value: MediaStyle; label: string; hint: string }[] = [
	{ value: 'contain', label: 'Teljes kép', hint: 'A kép teljes egészében látszik, aránytartással.' },
	{ value: 'cover', label: 'Kitöltés', hint: 'A kép kitölti a keretet, a széle levágódhat.' },
	{ value: 'fill', label: 'Nyújtás', hint: 'A kép a kerethez nyúlik, az aránya torzulhat.' },
	{ value: 'scale-down', label: 'Természetes méret', hint: 'A kép nem nagyítódik; ha nem fér el, kicsinyítjük.' }
];

export function normalizeMediaStyle(value: unknown): MediaStyle {
	const v = typeof value === 'string' ? value.trim().toLowerCase() : '';
	return MEDIA_STYLES.some((s) => s.value === v) ? (v as MediaStyle) : 'contain';
}

export function mediaStyleLabel(value: unknown): string {
	const style = normalizeMediaStyle(value);
	return MEDIA_STYLES.find((s) => s.value === style)?.label ?? 'Teljes kép';
}
