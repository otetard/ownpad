<?php

/**
 * Nextcloud - Ownpad
 *
 * This file is licensed under the Affero General Public License
 * version 3 or later. See the COPYING file.
 *
 * @author Olivier Tétard <olivier.tetard@miskin.fr>
 * @copyright Olivier Tétard <olivier.tetard@miskin.fr>, 2026
 */

namespace OCA\Ownpad\Service;

use OCA\Ownpad\AppInfo\Application;
use OCP\IAppConfig;

/**
 * Typed access to Ownpad's application settings.
 *
 * Boolean settings are historically stored as the strings 'yes' / 'no'
 * (they are written by the admin settings form through
 * `OCP.AppConfig.setValue`), so they are read as strings and converted
 * here.
 */
class ConfigService {
	public function __construct(
		private IAppConfig $appConfig,
	) {
	}

	public function getString(string $key, string $default = ''): string {
		return $this->appConfig->getValueString(Application::APP_ID, $key, $default);
	}

	public function setString(string $key, string $value): void {
		$this->appConfig->setValueString(Application::APP_ID, $key, $value);
	}

	public function deleteKey(string $key): void {
		$this->appConfig->deleteKey(Application::APP_ID, $key);
	}

	public function hasKey(string $key): bool {
		return $this->appConfig->hasKey(Application::APP_ID, $key);
	}

	/**
	 * Read a boolean setting stored as 'yes' / 'no'.
	 */
	public function getBool(string $key, bool $default = false): bool {
		return $this->getString($key, $default ? 'yes' : 'no') === 'yes';
	}

	/**
	 * Raw 'yes' / 'no' value of a boolean setting.
	 */
	public function getYesNo(string $key, bool $default = false): string {
		return $this->getBool($key, $default) ? 'yes' : 'no';
	}

	public function setBool(string $key, bool $value): void {
		$this->setString($key, $value ? 'yes' : 'no');
	}

	public function isEtherpadEnabled(): bool {
		return $this->getBool('ownpad_etherpad_enable');
	}

	public function isEtherpadApiEnabled(): bool {
		return $this->isEtherpadEnabled() && $this->getBool('ownpad_etherpad_useapi');
	}

	public function isEtherpadOauthEnabled(): bool {
		return $this->getBool('ownpad_etherpad_enable_oauth');
	}

	public function isEthercalcEnabled(): bool {
		return $this->getBool('ownpad_ethercalc_enable');
	}

	public function getEtherpadHost(): string {
		return $this->getString('ownpad_etherpad_host');
	}

	public function getEthercalcHost(): string {
		return $this->getString('ownpad_ethercalc_host');
	}
}
