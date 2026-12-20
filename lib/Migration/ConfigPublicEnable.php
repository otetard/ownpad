<?php

/**
 * Nextcloud - Ownpad
 *
 * This file is licensed under the Affero General Public License
 * version 3 or later. See the COPYING file.
 *
 * @author Ole Reglitzki <frissdiegurke@protonmail.com>
 * @copyright Ole Reglitzki <frissdiegurke@protonmail.com>, 2018
 */

namespace OCA\Ownpad\Migration;

use OCA\Ownpad\Service\ConfigService;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;

class ConfigPublicEnable implements IRepairStep {
	public function __construct(
		private ConfigService $config,
	) {
	}

	public function getName(): string {
		return '0.6.6 introduces a new checkbox to enable/disable public pads if protected pads are enabled.';
	}

	public function run(IOutput $output): void {
		$installedVersion = $this->config->getString('installed_version', '0.0.0');
		if (version_compare($installedVersion, '0.6.6', '<') && $installedVersion !== '0.0.0') {
			$enabled = $this->config->getString('ownpad_etherpad_public_enable') === '';
			$this->config->setBool('ownpad_etherpad_public_enable', $enabled);
		}
	}
}
