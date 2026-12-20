module.exports = {
	globals: {
	},
	extends: [
		'@nextcloud',
	],
	rules: {
		// Raw imports (`?raw`) are resolved by webpack
		'import/no-unresolved': ['error', { ignore: ['\\?raw$'] }],
	},
}
