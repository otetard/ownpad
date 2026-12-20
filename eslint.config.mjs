import { recommendedVue2Javascript } from '@nextcloud/eslint-config'

export default [
	...recommendedVue2Javascript,
	{
		ignores: ['js/', 'vendor/', 'build/'],
	},
]
