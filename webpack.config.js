const webpackConfig = require('@nextcloud/webpack-vue-config')
const webpackRules = require('@nextcloud/webpack-vue-config/rules')
const path = require('path')

webpackConfig.entry.viewer = path.resolve(path.join('src', 'viewer.js'))
webpackConfig.entry.public = path.resolve(path.join('src', 'public.js'))
webpackConfig.entry.settings = path.resolve(path.join('src', 'settings.js'))

// Allow importing SVG files as raw strings (`import icon from './icon.svg?raw'`),
// e.g. for the `iconSvgInline` property of the Files app's new file menu entries.
// The rule objects are shared with `webpackConfig.module.rules`.
webpackRules.RULE_ASSETS.resourceQuery = { not: [/raw/] }
webpackConfig.module.rules.push({
	resourceQuery: /raw/,
	type: 'asset/source',
})

module.exports = webpackConfig
