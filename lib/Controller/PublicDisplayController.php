<?php

/**
 * Nextcloud - Ownpad
 *
 * This file is licensed under the Affero General Public License
 * version 3 or later. See the COPYING file.
 *
 * @author Olivier Tétard <olivier.tetard@miskin.fr>
 * @copyright Olivier Tétard <olivier.tetard@miskin.fr>, 2023
 */

namespace OCA\Ownpad\Controller;

use OCA\Ownpad\Service\OwnpadException;
use OCA\Ownpad\Service\OwnpadService;
use OCP\App\IAppManager;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\PublicShareController;
use OCP\Constants;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\IL10N;
use OCP\IRequest;
use OCP\ISession;
use OCP\IURLGenerator;
use OCP\Share\Exceptions\ShareNotFound;
use OCP\Share\IManager;
use OCP\Share\IShare;

/**
 * Display pads shared through a public link.
 *
 * Extending `PublicShareController` lets Nextcloud validate the share
 * token and, for password protected shares, check that the visitor
 * already authenticated on the share page.
 */
class PublicDisplayController extends PublicShareController {
	private ?IShare $share = null;

	public function __construct(
		string $appName,
		IRequest $request,
		ISession $session,
		private IURLGenerator $urlGenerator,
		private IAppManager $appManager,
		private IManager $shareManager,
		private OwnpadService $ownpadService,
		private IL10N $l10n,
	) {
		parent::__construct($appName, $request, $session);
	}

	protected function getPasswordHash(): ?string {
		return $this->share?->getPassword();
	}

	public function isValidToken(): bool {
		try {
			$this->share = $this->shareManager->getShareByToken($this->getToken());
		} catch (ShareNotFound) {
			return false;
		}

		return true;
	}

	protected function isPasswordProtected(): bool {
		return $this->share?->getPassword() !== null;
	}

	/**
	 * @param string $file Path of the pad, relative to the shared folder (ignored when a single file is shared)
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	public function showPad(string $file = ''): TemplateResponse {
		$params = [
			'urlGenerator' => $this->urlGenerator,
			'ownpad_version' => $this->appManager->getAppVersion('ownpad'),
			'title' => basename($file),
		];

		try {
			$node = $this->getSharedFile($file);
			$params['title'] = $node->getName();
			$params['url'] = $this->ownpadService->parseOwnpadContent($node->getName(), $node->getContent(), true);
			return new TemplateResponse($this->appName, 'viewer', $params, TemplateResponse::RENDER_AS_BLANK);
		} catch (OwnpadException $e) {
			$params['error'] = $e->getMessage();
			return new TemplateResponse($this->appName, 'noviewer', $params, TemplateResponse::RENDER_AS_BLANK, Http::STATUS_NOT_FOUND);
		}
	}

	/**
	 * @throws OwnpadException
	 */
	private function getSharedFile(string $file): File {
		$notFound = new OwnpadException($this->l10n->t('Share not found'));

		if ($this->share === null || ($this->share->getPermissions() & Constants::PERMISSION_READ) === 0) {
			throw $notFound;
		}

		try {
			$node = $this->share->getNode();

			if ($node instanceof Folder) {
				$file = trim($file, '/');
				if ($file === '' || in_array('..', explode('/', $file), true)) {
					throw $notFound;
				}
				$node = $node->get($file);
			}
		} catch (NotFoundException|NotPermittedException) {
			throw $notFound;
		}

		if (!$node instanceof File
			|| !in_array(pathinfo($node->getName(), PATHINFO_EXTENSION), ['pad', 'calc'], true)) {
			throw $notFound;
		}

		return $node;
	}
}
