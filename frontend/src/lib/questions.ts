import type { Question, QuestionMetadata, QuestionType } from './types';

/** Opciókkal működő típusok (a true_false is opciós, de saját szerkesztője van). */
export const OPTION_TYPES: QuestionType[] = ['multiple_choice', 'multiple_select', 'true_false', 'poll'];

/** Kézi pontozású típusok (a hoszt értékeli utólag). */
export const MANUAL_TYPES: QuestionType[] = ['open_ended', 'draw', 'audio_response', 'video_response'];

/** Típusok, amelyeknél nincs automatikus jó/rossz értékelés. */
export const UNSCORED_TYPES: QuestionType[] = ['poll', ...MANUAL_TYPES, 'slide'];

export function isOptionType(type: QuestionType): boolean {
	return OPTION_TYPES.includes(type);
}

export function isManualType(type: QuestionType): boolean {
	return MANUAL_TYPES.includes(type);
}

/** Van-e felfedhető helyes válasz (automatikusan értékelt típus). */
export function isRevealableType(type: QuestionType): boolean {
	return !UNSCORED_TYPES.includes(type);
}

/** Típusonkénti alap metadata az új és betöltött kérdésekhez. */
export function defaultMetadata(type: QuestionType): QuestionMetadata {
	if (type === 'multiple_select') return { partial_scoring: false };
	if (type === 'fill_in_the_blank') {
		return { accepted_answers: [], case_sensitive: false, trim_whitespace: true };
	}
	if (type === 'reorder') return { correct_order: [] };
	if (type === 'match') return { pairs: [{ left: '', right: '' }, { left: '', right: '' }] };
	if (type === 'drag_and_drop') {
		return { template: 'A ___ és a ___ egymás mellett van.', blanks: [[''], ['']], choices: [] };
	}
	if (type === 'hotspot') return { image_url: '', target_zone: { x: 50, y: 50, radius: 10 } };
	if (type === 'draw') return { width: 800, height: 500 };
	if (type === 'audio_response' || type === 'video_response') return { max_seconds: 30 };
	return {};
}

/** Üres kérdés a szerkesztőhöz, típusonkénti alapértékekkel. */
export function blankQuestion(type: QuestionType): Question {
	const base: Question = {
		type,
		question_text: '',
		media_url: '',
		options: ['', '', '', ''],
		correct_answers: [0],
		metadata: defaultMetadata(type),
		time_limit: 20,
		points: 1000,
		explanation: ''
	};
	if (type === 'true_false') return { ...base, options: ['Igaz', 'Hamis'], correct_answers: [0] };
	if (type === 'fill_in_the_blank') return { ...base, options: [], correct_answers: [''] };
	if (type === 'poll') return { ...base, correct_answers: [], points: 0 };
	if (type === 'multiple_select') return base;
	if (type === 'reorder') return { ...base, options: ['', '', ''], correct_answers: [] };
	if (type === 'slide') return { ...base, options: [], correct_answers: [], points: 0 };
	return { ...base, options: [], correct_answers: [] };
}
