import type { Question, QuestionMetadata, QuestionType } from './types';

/** Opciókkal működő típusok (a true_false is opciós, de saját szerkesztője van). */
export const OPTION_TYPES: QuestionType[] = ['multiple_choice', 'multiple_select', 'true_false', 'poll'];

/** Kézi pontozású típusok (a hoszt értékeli utólag). */
export const MANUAL_TYPES: QuestionType[] = ['open_ended', 'draw', 'audio_response', 'video_response'];

/** Típusok, amelyeknél nincs automatikus jó/rossz értékelés. */
export const UNSCORED_TYPES: QuestionType[] = ['poll', ...MANUAL_TYPES, 'slide', 'discussion_board'];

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
	if (type === 'math_response') return { equivalence: true };
	if (type === 'graphing') return { graph_type: 'point', range: 10, correct_points: [{ x: 1, y: 1 }] };
	if (type === 'hot_text') return { partial_scoring: true };
	if (type === 'categorize') {
		return {
			groups: ['Első csoport', 'Második csoport'],
			items: [
				{ text: '', group: 0 },
				{ text: '', group: 1 }
			],
			partial_scoring: true
		};
	}
	if (type === 'drop_down') {
		return {
			template: 'A ___ és a ___ egymás mellett van.',
			dropdown_blanks: [
				{ options: ['', ''], accepted: [''] },
				{ options: ['', ''], accepted: [''] }
			]
		};
	}
	if (type === 'labeling') return { image_url: '', labels: [{ text: '', x: 50, y: 50 }, { text: '', x: 50, y: 50 }], extra_choices: [] };
	if (type === 'discussion_board') return { allow_comments: true, allow_multiple_posts: true };
	if (type === 'multi_part') {
		return {
			scoring: 'separate',
			parts: [
				{ type: 'multiple_choice', question_text: '', options: ['', '', '', ''], correct_answers: [0], metadata: {} },
				{ type: 'multiple_choice', question_text: '', options: ['', '', '', ''], correct_answers: [0], metadata: {} }
			]
		};
	}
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
	switch (type) {
		case 'true_false':
			return { ...base, options: ['Igaz', 'Hamis'] };
		case 'fill_in_the_blank':
		case 'math_response':
			return { ...base, options: [], correct_answers: [''] };
		case 'poll':
			return { ...base, correct_answers: [], points: 0 };
		case 'reorder':
			return { ...base, options: ['', '', ''], correct_answers: [] };
		case 'slide':
		case 'discussion_board':
			return { ...base, options: [], correct_answers: [], points: 0 };
		case 'hot_text':
			return { ...base, correct_answers: [] };
		case 'multiple_choice':
		case 'multiple_select':
			return base;
		default:
			return { ...base, options: [], correct_answers: [] };
	}
}
