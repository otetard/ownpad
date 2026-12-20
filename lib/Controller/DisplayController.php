<?php

/**
 * Nextcloud - Ownpad
 *
 * This file is licensed under the Affero General Public License
 * version 3 or later. See the COPYING file.
 *
 * @author Olivier Tétard <olivier.tetard@miskin.fr>
 * @copyright Olivier Tétard <olivier.tetard@miskin.fr>, 2017
 */

namespace OCA\Ownpad\Controller;

use OCA\Ownpad\Service\OwnpadException;
use OCA\Ownpad\Service\OwnpadService;
use OCP\App\IAppManager;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IRequest;
use OCP\IURLGenerator;

class DisplayController extends Controller {
	public function __construct(
		string $appName,
		IRequest $request,
		private IURLGenerator $urlGenerator,
		private IAppManager $appManager,
		private OwnpadService $ownpadService,
	) {
		parent::__construct($appName, $request);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function showPad(string $file = ''): TemplateResponse {
		$params = [
			'urlGenerator' => $this->urlGenerator,
			'ownpad_version' => $this->appManager->getAppVersion('ownpad'),
			'title' => $file,
		];

		try {
			/* Retrieve file content to find pad’s URL */
			$content = $this->ownpadService->getUserFileContent($file);
			$params['url'] = $this->ownpadService->parseOwnpadContent($file, $content);
			return new TemplateResponse($this->appName, 'viewer', $params, TemplateResponse::RENDER_AS_BLANK);
		} catch (OwnpadException $e) {
			$params['error'] = $e->getMessage();
			return new TemplateResponse($this->appName, 'noviewer', $params, TemplateResponse::RENDER_AS_BLANK);
		}
	}
}
