export type QuestionType =
	| 'multiple_choice'
	| 'multiple_select'
	| 'true_false'
	| 'fill_in_the_blank'
	| 'open_ended'
	| 'poll'
	| 'reorder'
	| 'match'
	| 'drag_and_drop'
	| 'hotspot'
	| 'draw'
	| 'slide'
	| 'math_response'
	| 'graphing'
	| 'hot_text'
	| 'categorize'
	| 'drop_down'
	| 'labeling'
	| 'discussion_board'
	| 'multi_part';

/** Bármilyen válaszérték, amit a játékos küldhet. */
export type AnswerValue =
	| number
	| number[]
	| string
	| string[]
	| AnswerValue[]
	| { x: number; y: number }
	| { points: { x: number; y: number }[] }
	| { media: string }
	| null;

export interface MultiPartQuestion {
	type: 'multiple_choice' | 'multiple_select' | 'true_false' | 'fill_in_the_blank' | 'math_response';
	question_text: string;
	options: string[];
	correct_answers?: (number | string)[];
	metadata?: QuestionMetadata;
}

export interface DiscussionComment {
	id: number;
	nickname: string;
	avatar: string;
	body: string;
	created_at: string;
}

export interface DiscussionPost {
	id: number;
	nickname: string;
	avatar: string;
	body: string;
	created_at: string;
	likes: number;
	liked_by_me: boolean;
	is_mine: boolean;
	comments: DiscussionComment[];
}

export interface DiscussionBoard {
	allow_comments: boolean;
	allow_multiple_posts: boolean;
	can_post: boolean;
	my_post_count: number;
	total_posts: number;
	posts: DiscussionPost[];
}

export interface QuestionMetadata {
	[key: string]: unknown;
	partial_scoring?: boolean;
	accepted_answers?: string[];
	case_sensitive?: boolean;
	trim_whitespace?: boolean;
	correct_order?: string[];
	pairs?: { left: string; right: string }[];
	template?: string;
	blanks?: string[][];
	choices?: string[];
	image_url?: string;
	target_zone?: { x: number; y: number; radius: number };
	width?: number;
	height?: number;
	lefts?: string[];
	rights?: string[];
	blank_count?: number;
	equivalence?: boolean;
	graph_type?: 'point' | 'linear' | 'quadratic' | 'exponential';
	range?: number;
	correct_points?: { x: number; y: number }[];
	required_points?: number;
	groups?: string[];
	items?: (string | { text: string; group?: number })[];
	dropdown_blanks?: { options?: string[]; accepted?: string[] }[];
	labels?: { text: string; x: number; y: number }[];
	extra_choices?: string[];
	pins?: { x: number; y: number }[];
	pin_count?: number;
	allow_comments?: boolean;
	allow_multiple_posts?: boolean;
	scoring?: 'separate' | 'sequential' | 'all_or_nothing';
	part_count?: number;
	parts?: MultiPartQuestion[];
}

export interface User {
	id: number;
	email: string;
	name: string;
	two_factor_enabled?: boolean;
}

export interface Question {
	id?: number;
	quiz_id?: number;
	order_index?: number;
	type: QuestionType;
	question_type?: QuestionType;
	question_text: string;
	media_url: string | null;
	options: string[];
	correct_answers: (number | string)[];
	metadata: QuestionMetadata;
	time_limit: number;
	points: number;
	explanation: string | null;
}

/** AI generátor / import által visszaadott (még nem mentett) kérdés. */
export interface NewQuestion {
	type: QuestionType;
	question_text: string;
	media_url?: string | null;
	options: string[];
	correct_answers: (number | string)[];
	metadata: QuestionMetadata;
	time_limit: number;
	points: number;
	explanation?: string | null;
}

export interface QuizSummary {
	id: number;
	creator_id?: number;
	creator_name?: string;
	title: string;
	description: string | null;
	category: string | null;
	is_public: boolean;
	question_count?: number;
	created_at?: string;
	updated_at?: string;
}

export interface Quiz extends QuizSummary {
	questions: Question[];
}

export type SessionMode = 'live' | 'assigned';
export type SessionPace = 'player' | 'instructor';
export type SessionStatus = 'waiting' | 'active' | 'finished';
export type GameStyle = 'classic' | 'test';

export interface Session {
	id: number;
	quiz_id: number;
	host_id?: number;
	join_code: string;
	mode: SessionMode;
	pace_type: SessionPace;
	status: SessionStatus;
	current_question_index: number;
	question_started_at: string | null;
	paused_at?: string | null;
	revealed_at?: string | null;
	settings: {
		game_style: GameStyle;
		show_correct_after: boolean;
		powerups: boolean;
		shuffle_questions?: boolean;
		retry_count?: number;
		own_class?: boolean;
	};
	opens_at?: string | null;
	expires_at: string | null;
	created_at: string | null;
	quiz_title?: string;
	participant_count?: number;
}

export interface GroupMember {
	id?: number;
	name: string;
	email: string;
}

export interface ParticipantGroup {
	id: number;
	name: string;
	member_count: number;
	members: GroupMember[];
	created_at?: string | null;
	updated_at?: string | null;
}

export interface HostParticipant {
	id: number;
	nickname: string;
	avatar: string;
	class_grade?: string | null;
	class_track?: string | null;
	class_label?: string;
	score: number;
	streak: number;
	current_question_index: number;
	powerups: string[];
	is_kicked: boolean;
	kicked_at: string | null;
	kick_reason: string | null;
	last_seen_at: string | null;
}

export interface ParticipantViolation {
	id: number;
	participant_id: number;
	nickname: string;
	avatar: string;
	kind: string;
	occurred_at: string | null;
}

export interface HostState {
	session: Session;
	quiz: {
		id: number;
		title: string;
		questions: Question[];
	};
	participants: HostParticipant[];
	violations?: ParticipantViolation[];
	stats: {
		question_index: number;
		answered: number;
		total: number;
		option_counts: Record<string, number>;
	};
	server_time?: string;
}

export interface PlayerQuestion {
	id: number;
	index: number;
	type: QuestionType;
	question_text: string;
	media_url: string | null;
	options: string[];
	metadata?: QuestionMetadata;
	time_limit: number;
	points: number;
	started_at: string | null;
	remaining_ms: number;
	already_answered: boolean;
	my_answer: AnswerValue;
	my_is_correct: boolean | null;
	my_points: number | null;
	hidden_options: number[];
	double_points: boolean;
	active_power?: string | null;
	paused: boolean;
	revealed: boolean;
	correct_answers?: (number | string)[];
	explanation?: string | null;
	poll_counts?: Record<string, number>;
	poll_total?: number;
	board?: DiscussionBoard;
	is_retry?: boolean;
	next_media_url?: string | null;
}

export interface LeaderboardEntry {
	participant_id?: number;
	rank: number;
	nickname: string;
	avatar: string;
	score: number;
	is_me?: boolean;
}

export interface ReviewItem {
	id: number;
	index: number;
	type: QuestionType;
	question_text: string;
	media_url: string | null;
	options: string[];
	metadata?: QuestionMetadata;
	correct_answers: (number | string)[];
	explanation: string | null;
	points: number;
	answered: boolean;
	my_answer: AnswerValue;
	my_is_correct: boolean | null;
	my_points: number;
	my_time_ms: number | null;
	attempt_count?: number;
	first_try_failed?: boolean;
}

export interface BonusNotice {
	id: string;
	kind: 'hit' | 'blocked' | 'bounced' | string;
	from: string;
	amount: number;
	at?: number;
}

export interface BonusState {
	progress: number;
	choices: number;
	strikes: number;
	shield: number;
	notice: BonusNotice | null;
	powers: string[];
}

export interface BonusPlayer {
	id: number;
	rank: number;
	nickname: string;
	avatar: string;
	score: number;
	is_me: boolean;
}

export interface PlayState {
	participant: {
		id: number;
		nickname: string;
		avatar: string;
		score: number;
		streak: number;
		powerups: string[];
		bonus: BonusState;
		current_question_index: number;
	};
	session: {
		id: number;
		join_code: string;
		status: SessionStatus;
		mode: SessionMode;
		pace_type: SessionPace;
		game_style: GameStyle;
		powerups_enabled: boolean;
		show_correct_after: boolean;
		question_index: number;
		question_count: number;
		paused: boolean;
		revealed: boolean;
		opens_at?: string | null;
		not_open?: boolean;
		retry_count?: number;
		expires_at: string | null;
	};
	quiz: { id: number; title: string };
	question: PlayerQuestion | null;
	leaderboard: LeaderboardEntry[];
	players: BonusPlayer[];
	rank: number;
	total_participants: number;
	review: ReviewItem[] | null;
	server_time: string;
}

export interface AnswerFeedback {
	question_id: number;
	question_type?: QuestionType;
	is_correct: boolean | null;
	selected_answer: AnswerValue;
	correct_answers: (number | string)[];
	metadata?: QuestionMetadata | null;
	explanation: string | null;
	points_earned: number;
	double_points_applied?: boolean;
	applied_power?: string | null;
	score: number;
	streak: number;
	rank: number;
	total_participants: number;
	powerups: string[];
	powerups_gained: string[];
	bonus?: BonusState;
	bonus_awarded?: boolean;
	is_retry?: boolean;
	retry_pending?: boolean;
	finished_all_questions: boolean;
	poll_counts?: Record<string, number> | null;
	poll_total?: number;
}

export interface ReportQuestion {
	id: number;
	order_index: number;
	type: QuestionType;
	question_text: string;
	options: string[];
	correct_answers: (number | string)[];
	metadata?: QuestionMetadata;
	points: number;
	answered: number;
	correct: number;
	first_try_failed?: number;
	accuracy: number | null;
}

export interface ReportCell {
	selected: AnswerValue;
	is_correct: boolean | null;
	points: number;
	time_ms: number;
	first_try_correct?: boolean | null;
	first_try_failed?: boolean;
	attempt_count?: number;
}

export interface ReportPlayer {
	participant_id: number;
	rank: number;
	nickname: string;
	avatar: string;
	class_grade?: string | null;
	class_track?: string | null;
	class_label?: string;
	score: number;
	answered: number;
	correct: number;
	scored: number;
	accuracy: number;
	avg_time_ms: number | null;
	cells: Record<string, ReportCell | null>;
}

export interface Report {
	session: Session;
	quiz: { id: number; title: string };
	questions: ReportQuestion[];
	players: ReportPlayer[];
	podium: ReportPlayer[];
	metrics: {
		participant_count: number;
		avg_accuracy: number;
		hardest_question: {
			id: number;
			index: number;
			question_text: string;
			accuracy: number;
		} | null;
	};
}

export const QUESTION_TYPE_LABELS: Record<QuestionType, string> = {
	multiple_choice: 'Egyszeres választás',
	multiple_select: 'Többszörös választás',
	true_false: 'Igaz / Hamis',
	fill_in_the_blank: 'Lyukas szöveg / Kiegészítés',
	open_ended: 'Nyitott kérdés',
	poll: 'Szavazás',
	reorder: 'Sorba rendezés',
	match: 'Párosítás',
	drag_and_drop: 'Húzd és ejtsd',
	hotspot: 'Képre kattintás',
	draw: 'Rajzolós válasz',
	slide: 'Információs dia',
	math_response: 'Matematikai válasz',
	graphing: 'Grafikon rajzolása',
	hot_text: 'Szövegkiemelés (Hot text)',
	categorize: 'Kategorizálás',
	drop_down: 'Lenyíló választás',
	labeling: 'Kép feliratozása',
	discussion_board: 'Beszélgetőtábla',
	multi_part: 'Többrészes kérdés'
};

export const POWERUP_LABELS: Record<string, string> = {
	double_points: '2× pont',
	fifty_fifty: '50-50 felező',
	time_freeze: 'Időfagyasztó',
	supersonic: 'Szuperhang',
	gift: 'Ajándék'
};

export const POWERUP_DESCRIPTIONS: Record<string, string> = {
	double_points: 'A következő helyes válasz kétszeres pontot ér.',
	fifty_fifty: 'Két rossz válasz eltűnik a kérdésből.',
	time_freeze: '+15 másodperc a kérdésre.',
	supersonic: 'Ha 8 mp-en belül válaszolsz, 1,5× pont.',
	gift: '+300 pont egy általad választott játékosnak.'
};
