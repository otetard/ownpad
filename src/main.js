/**
 * Nextcloud - Ownpad
 *
 * This file is licensed under the Affero General Public License
 * version 3 or later. See the COPYING file.
 *
 * @author Olivier Tétard <olivier.tetard@miskin.fr>
 * @copyright Olivier Tétard <olivier.tetard@miskin.fr>, 2017
 */

import { getCurrentUser } from '@nextcloud/auth'
import { generateUrl } from '@nextcloud/router'
import axios from '@nextcloud/axios'
import { addNewFileMenuEntry, Permission, File } from '@nextcloud/files'
import { t } from '@nextcloud/l10n'
import { getUniqueName } from './utils/fileUtils.js'
import { showSuccess, showError } from '@nextcloud/dialogs'
import { logger } from './logger.js'
import { emit } from '@nextcloud/event-bus'

import padSvg from '../img/pad.svg?raw'
import calcSvg from '../img/calc.svg?raw'

/**
 * Keep only the `<svg>` element (drop XML prolog, doctype and comments)
 * so that the icon can be inlined in the page.
 *
 * @param {string} svg The SVG file content
 * @return {string}
 */
const inlineSvg = (svg) => svg.slice(svg.indexOf('<svg'))

let etherpadEnabled = false
let etherpadPublicEnabled = false
let etherpadAPIEnabled = false
let ethercalcEnabled = false

if (getCurrentUser() !== null) {
	try {
		const result = await axios.get(generateUrl('/apps/ownpad/ajax/v1.0/getconfig'))
		const data = result.data.data
		etherpadEnabled = data.ownpad_etherpad_enable === 'yes'
		ethercalcEnabled = data.ownpad_ethercalc_enable === 'yes'
		etherpadPublicEnabled = data.ownpad_etherpad_public_enable === 'yes'
		etherpadAPIEnabled = data.ownpad_etherpad_useapi === 'yes'
	} catch (error) {
		logger.error('Unable to load Ownpad configuration', { error })
	}
}

const canCreate = (context) => Boolean(context.permissions & Permission.CREATE)

const createNewOwnpadDocument = async (context, filename, type, isProtected) => {
	const response = await axios.post(generateUrl('/apps/ownpad/ajax/v1.0/newpad'), {
		dir: context.path,
		padname: filename,
		type,
		protected: isProtected,
	})

	const data = response.data.data
	return {
		fileid: parseInt(data.id),
		source: context.source + '/' + encodeURIComponent(data.name),
		mtime: new Date(data.mtime * 1000),
		size: data.size,
		permissions: data.permissions,
	}
}

const addNewOwnpadDocumentHandler = async (context, content, defaultName, type, isProtected) => {
	const contentNames = content.map((node) => node.basename)
	const name = getUniqueName(defaultName, contentNames)

	try {
		const { fileid, source, mtime, size, permissions } = await createNewOwnpadDocument(context, name, type, isProtected)

		const file = new File({
			source,
			id: fileid,
			mime: type === 'ethercalc' ? 'application/x-ownpad-calc' : 'application/x-ownpad',
			mtime,
			size,
			owner: context.owner ?? getCurrentUser()?.uid ?? null,
			permissions: permissions ?? Permission.ALL,
			root: context.root ?? '/files/' + getCurrentUser()?.uid,
		})

		showSuccess(t('ownpad', 'Created new Etherpad document “{name}”', { name: file.basename }))
		logger.debug('Created new Etherpad document', { file, source })
		emit('files:node:created', file)
		emit('files:node:rename', file)
	} catch (error) {
		logger.error('Unable to create Etherpad document', { error })
		const message = error.response?.data?.data?.message ?? error.message
		showError(t('ownpad', 'Error: {error}', { error: message }))
	}
}

addNewFileMenuEntry({
	id: 'etherpad',
	displayName: t('ownpad', 'Pad'),
	iconSvgInline: inlineSvg(padSvg),
	order: 97,
	enabled: (context) => canCreate(context) && etherpadEnabled && (etherpadPublicEnabled || !etherpadAPIEnabled),
	async handler(context, content) {
		await addNewOwnpadDocumentHandler(context, content, t('ownpad', 'New pad.pad'), 'etherpad', false)
	},
})

addNewFileMenuEntry({
	id: 'etherpad-api',
	displayName: t('ownpad', 'Protected Pad'),
	iconSvgInline: inlineSvg(padSvg),
	order: 98,
	enabled: (context) => canCreate(context) && etherpadEnabled && etherpadAPIEnabled,
	async handler(context, content) {
		await addNewOwnpadDocumentHandler(context, content, t('ownpad', 'New protected pad.pad'), 'etherpad', true)
	},
})

addNewFileMenuEntry({
	id: 'ethercalc',
	displayName: t('ownpad', 'Calc'),
	iconSvgInline: inlineSvg(calcSvg),
	order: 99,
	enabled: (context) => canCreate(context) && ethercalcEnabled,
	async handler(context, content) {
		await addNewOwnpadDocumentHandler(context, content, t('ownpad', 'New calc.calc'), 'ethercalc', false)
	},
})
