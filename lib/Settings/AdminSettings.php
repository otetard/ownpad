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

namespace OCA\Ownpad\Settings;

use OCA\Ownpad\Service\ConfigService;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\Files\IMimeTypeDetector;
use OCP\Settings\ISettings;

class AdminSettings implements ISettings {
	public function __construct(
		private string $appName,
		private ConfigService $config,
		private IInitialState $initialState,
		private IMimeTypeDetector $mimeTypeDetector,
	) {
	}

	/**
	 * @return TemplateResponse
	 */
	public function getForm() {
		$parameters = [
			'etherpadEnable' => $this->config->getBool('ownpad_etherpad_enable'),
			'etherpadHost' => $this->config->getString('ownpad_etherpad_host'),
			'etherpadUseApi' => $this->config->getBool('ownpad_etherpad_useapi'),
			'etherpadPublicEnable' => $this->config->getBool('ownpad_etherpad_public_enable'),
			'etherpadVersion' => $this->config->getString('ownpad_etherpad_version', '1'),
			'etherpadEnableOauth' => $this->config->getBool('ownpad_etherpad_enable_oauth'),
			'etherpadApiKey' => $this->config->getString('ownpad_etherpad_apikey'),
			'etherpadClientId' => $this->config->getString('ownpad_etherpad_client_id'),
			'etherpadClientSecret' => $this->config->getString('ownpad_etherpad_client_secret'),
			'etherpadCookieDomain' => $this->config->getString('ownpad_etherpad_cookie_domain'),
			'ethercalcEnable' => $this->config->getBool('ownpad_ethercalc_enable'),
			'ethercalcHost' => $this->config->getString('ownpad_ethercalc_host'),
			'mimetypeEpConfigured' => $this->mimeTypeDetector->detectPath('test.pad') === 'application/x-ownpad',
			'mimetypeEcConfigured' => $this->mimeTypeDetector->detectPath('test.calc') === 'application/x-ownpad-calc',
		];
		$this->initialState->provideInitialState('settings', $parameters);

		\OCP\Util::addScript($this->appName, 'ownpad-settings');
		return new TemplateResponse($this->appName, 'settings', [], '');
	}

	/**
	 * @return string the section ID, e.g. 'sharing'
	 */
	public function getSection() {
		return 'additional';
	}

	/**
	 * @return int whether the form should be rather on the top or bottom of
	 *             the admin section. The forms are arranged in ascending order of the
	 *             priority values. It is required to return a value between 0 and 100.
	 *
	 * E.g.: 70
	 */
	public function getPriority() {
		return 30;
	}
}
