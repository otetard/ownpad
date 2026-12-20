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

use OCA\Ownpad\Service\ConfigService;
use OCA\Ownpad\Service\OwnpadException;
use OCA\Ownpad\Service\OwnpadService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

class AjaxController extends Controller {
	public function __construct(
		string $appName,
		IRequest $request,
		private OwnpadService $service,
		private ConfigService $config,
	) {
		parent::__construct($appName, $request);
	}

	#[NoAdminRequired]
	public function getconfig(): JSONResponse {
		$config = [
			'ownpad_etherpad_enable' => $this->config->getYesNo('ownpad_etherpad_enable'),
			'ownpad_etherpad_public_enable' => $this->config->getYesNo('ownpad_etherpad_public_enable'),
			'ownpad_etherpad_useapi' => $this->config->getYesNo('ownpad_etherpad_useapi'),
			'ownpad_ethercalc_enable' => $this->config->getYesNo('ownpad_ethercalc_enable'),
		];

		return new JSONResponse(['data' => $config]);
	}

	#[NoAdminRequired]
	public function newpad(string $dir = '', string $padname = '', string $type = '', bool $protected = false): JSONResponse {
		$dir = '/' . trim($dir, '/\\');
		$padname = trim($padname, '/\\');
		$type = trim($type, '/\\');

		try {
			$data = $this->service->create($dir, $padname, $type, $protected);
			return new JSONResponse([
				'data' => $data,
				'status' => 'success',
			]);
		} catch (OwnpadException $e) {
			$message = [
				'data' => ['message' => $e->getMessage()],
				'status' => 'error',
			];
			return new JSONResponse($message, Http::STATUS_NOT_FOUND);
		}
	}

	/**
	 * Only admins can test the Etherpad credentials (used by the admin
	 * settings form).
	 */
	public function testetherpadtoken(): JSONResponse {
		try {
			$this->service->testEtherpadToken();
			return new JSONResponse([
				'data' => null,
				'status' => 'success',
			]);
		} catch (OwnpadException $e) {
			$message = [
				'data' => ['message' => $e->getMessage()],
				'status' => 'error',
			];
			return new JSONResponse($message, Http::STATUS_FORBIDDEN);
		}
	}
}
