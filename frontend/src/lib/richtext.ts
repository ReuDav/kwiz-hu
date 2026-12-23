// Kódrészletek és nyers szöveg feldolgozása.
// A HTML-t soha nem értelmezi: minden karakter szövegként jelenik meg.
//
// Támogatott jelölés:
//   ```nyelv
//   kód sorai
//   ```
// és soron belül: `inline kód`

export type RichSegment =
	| { type: 'text'; value: string }
	| { type: 'inline'; value: string }
	| { type: 'code'; value: string; lang: string };

const OPEN_RE = /^\s{0,3}(`{3,})[ \t]*([^`]*)$/;
const CLOSE_RE = /^\s{0,3}(`{3,})\s*$/;
const INLINE_RE = /`([^`\n]+)`/g;

function pushInline(out: RichSegment[], chunk: string): void {
	let last = 0;
	let m: RegExpExecArray | null;
	INLINE_RE.lastIndex = 0;
	while ((m = INLINE_RE.exec(chunk)) !== null) {
		if (m.index > last) out.push({ type: 'text', value: chunk.slice(last, m.index) });
		out.push({ type: 'inline', value: m[1] });
		last = m.index + m[0].length;
	}
	if (last < chunk.length) out.push({ type: 'text', value: chunk.slice(last) });
}

export function parseRichText(input: string | null | undefined): RichSegment[] {
	const src = String(input ?? '').replace(/\r\n?/g, '\n');
	if (src === '') return [];
	const lines = src.split('\n');
	const out: RichSegment[] = [];
	let textBuf: string[] = [];

	const flushText = () => {
		if (textBuf.length === 0) return;
		pushInline(out, textBuf.join('\n'));
		textBuf = [];
	};

	let i = 0;
	while (i < lines.length) {
		const open = OPEN_RE.exec(lines[i]);
		if (open) {
			flushText();
			const fenceLen = open[1].length;
			const lang = (open[2] ?? '').trim().split(/\s+/)[0] ?? '';
			const codeLines: string[] = [];
			i += 1;
			while (i < lines.length) {
				const close = CLOSE_RE.exec(lines[i]);
				if (close && close[1].length >= fenceLen) {
					i += 1;
					break;
				}
				codeLines.push(lines[i]);
				i += 1;
			}
			out.push({ type: 'code', value: codeLines.join('\n'), lang });
			continue;
		}
		textBuf.push(lines[i]);
		i += 1;
	}
	flushText();
	return out;
}

/** A nyers szöveg kódkerítés nélkül (pl. Excel exporthoz). */
export function stripRichText(input: string | null | undefined): string {
	return parseRichText(input)
		.map((s) => s.value)
		.join('');
}
