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

use \OCP\AppFramework\Controller;
use \OCP\AppFramework\Http;
use \OCP\AppFramework\Http\JSONResponse;
use \OCP\IRequest;

use OCA\Ownpad\Service\ConfigService;
use OCA\Ownpad\Service\OwnpadException;
use OCA\Ownpad\Service\OwnpadService;

class AjaxController extends Controller {

	/** @var OwnpadService */
	private $service;

	/** @var ConfigService */
	private $config;

	public function __construct($appName, IRequest $request, OwnpadService $service, ConfigService $config) {
		parent::__construct($appName, $request);
		$this->service = $service;
		$this->config = $config;
	}

	/**
	 * @NoAdminRequired
	 */
	public function getconfig() {
		$config = [
			'ownpad_etherpad_enable' => $this->config->getYesNo('ownpad_etherpad_enable'),
			'ownpad_etherpad_public_enable' => $this->config->getYesNo('ownpad_etherpad_public_enable'),
			'ownpad_etherpad_useapi' => $this->config->getYesNo('ownpad_etherpad_useapi'),
			'ownpad_ethercalc_enable' => $this->config->getYesNo('ownpad_ethercalc_enable'),
		];

		return new JSONResponse(["data" => $config]);
	}

	/**
	 * @NoAdminRequired
	 */
	public function newpad($dir, $padname, $type, $protected) {
		\OC_Util::setupFS();

		$dir = isset($dir) ? '/'.trim($dir, '/\\') : '';
		$padname = isset($padname) ? trim($padname, '/\\') : '';
		$type = isset($type) ? trim($type, '/\\') : '';

		try {
			$data = $this->service->create($dir, $padname, $type, $protected);
			return new JSONResponse([
				'data' => $data,
				'status' => 'success',
			]);
		} catch(OwnpadException $e) {
			$message = [
				'data' => ['message' => $e->getMessage()],
				'status' => 'error',
			];
			return new JSONResponse($message, Http::STATUS_NOT_FOUND);
		}
	}

	/**
	 * @NoAdminRequired
	 */
	public function testetherpadtoken() {
		try {
			$this->service->testEtherpadToken();
			return new JSONResponse([
				'data' => null,
				'status' => 'success',
			]);
		} catch(OwnpadException $e) {
			$message = [
				'data' => ['message' => $e->getMessage()],
				'status' => 'error',
			];
			return new JSONResponse($message, Http::STATUS_FORBIDDEN);
		}
	}
}
