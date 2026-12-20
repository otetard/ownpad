/*!
 * Nextcloud - Ownpad
 *
 * This file is licensed under the Affero General Public License
 * version 3 or later. See the COPYING file.
 *
 * @author Olivier Tétard <olivier.tetard@miskin.fr>
 * @copyright Olivier Tétard <olivier.tetard@miskin.fr>, 2017
 */

import { getCurrentUser } from '@nextcloud/auth'
import axios from '@nextcloud/axios'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { emit } from '@nextcloud/event-bus'
import { addNewFileMenuEntry, File, Permission } from '@nextcloud/files'
import { t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import calcSvg from '../img/calc.svg?raw'
import padSvg from '../img/pad.svg?raw'
import { logger } from './logger.js'
import { getUniqueName } from './utils/fileUtils.js'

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

/**
 * Ask the server to create a new pad (or calc) file.
 *
 * @param {import('@nextcloud/files').IFolder} context The folder in which to create the file
 * @param {string} filename The name of the file to create
 * @param {'etherpad'|'ethercalc'} type The type of document
 * @param {boolean} isProtected Whether to create a protected (group) pad
 */
async function createNewOwnpadDocument(context, filename, type, isProtected) {
	const response = await axios.post(generateUrl('/apps/ownpad/ajax/v1.0/newpad'), {
		dir: context.path,
		padname: filename,
		type,
		protected: isProtected,
	})

	const data = response.data.data
	return {
		fileid: parseInt(data.id),
		// `source` must not be encoded: @nextcloud/files encodes it when needed (`encodedSource`)
		source: context.source + '/' + data.name,
		mtime: new Date(data.mtime * 1000),
		size: data.size,
		permissions: data.permissions,
	}
}

/**
 * Handler of the new file menu entries.
 *
 * @param {import('@nextcloud/files').IFolder} context The current folder
 * @param {import('@nextcloud/files').INode[]} content The current folder's content
 * @param {string} defaultName The default name of the new file
 * @param {'etherpad'|'ethercalc'} type The type of document
 * @param {boolean} isProtected Whether to create a protected (group) pad
 */
async function addNewOwnpadDocumentHandler(context, content, defaultName, type, isProtected) {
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
