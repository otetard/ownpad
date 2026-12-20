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

namespace OCA\Ownpad\Migration;

use OCA\Ownpad\Service\ConfigService;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;

/**
 * Since 0.11.0, the admin settings form stored two settings under
 * keys that the backend never read. Move them to the right keys.
 */
class FixSettingsKeys implements IRepairStep {
	private const KEYS = [
		'ownpad_etherpad_use_api' => 'ownpad_etherpad_useapi',
		'ownpad_etherpad_api_key' => 'ownpad_etherpad_apikey',
	];

	public function __construct(
		private ConfigService $config,
	) {
	}

	public function getName(): string {
		return 'Fix the keys of settings stored by the admin settings form.';
	}

	public function run(IOutput $output): void {
		foreach (self::KEYS as $wrongKey => $rightKey) {
			if (!$this->config->hasKey($wrongKey)) {
				continue;
			}

			$this->config->setString($rightKey, $this->config->getString($wrongKey));
			$this->config->deleteKey($wrongKey);
			$output->info("Moved setting $wrongKey to $rightKey.");
		}
	}
}
