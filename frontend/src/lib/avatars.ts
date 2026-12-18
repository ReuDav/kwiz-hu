export interface AvatarOption {
	key: string;
	emoji: string;
}

export const AVATARS: AvatarOption[] = [
	{ key: 'fox', emoji: '🦊' },
	{ key: 'owl', emoji: '🦉' },
	{ key: 'panda', emoji: '🐼' },
	{ key: 'tiger', emoji: '🐯' },
	{ key: 'frog', emoji: '🐸' },
	{ key: 'cat', emoji: '🐱' },
	{ key: 'dog', emoji: '🐶' },
	{ key: 'lion', emoji: '🦁' },
	{ key: 'unicorn', emoji: '🦄' },
	{ key: 'robot', emoji: '🤖' },
	{ key: 'rocket', emoji: '🚀' },
	{ key: 'alien', emoji: '👽' }
];

export function avatarEmoji(key: string): string {
	return AVATARS.find((a) => a.key === key)?.emoji ?? '🦊';
}
