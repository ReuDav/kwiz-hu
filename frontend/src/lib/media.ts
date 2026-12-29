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

/** A kérdés fő képének címe (hotspot/feliratozás képe vagy a média URL). */
export function questionPrimaryImage(question: {
	media_url?: unknown;
	metadata?: Record<string, unknown> | null;
} | null | undefined): string {
	if (!question) return '';
	const metaImage = question.metadata?.image_url;
	if (typeof metaImage === 'string' && metaImage.trim() !== '') return metaImage.trim();
	return typeof question.media_url === 'string' ? question.media_url.trim() : '';
}

const preloadedImages = new Set<string>();

/** Következő kép előtöltése a böngésző kép-gyorsítótárába (nem blokkolja a rajzolást). */
export function preloadImage(url: unknown): void {
	if (typeof url !== 'string') return;
	const src = url.trim();
	if (src === '' || preloadedImages.has(src)) return;
	if (typeof window === 'undefined' || typeof Image === 'undefined') return;
	preloadedImages.add(src);
	const img = new Image();
	img.decoding = 'async';
	img.src = src;
}
