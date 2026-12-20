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

namespace OCA\Ownpad\Migration;

use OCA\Ownpad\Service\ConfigService;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;

class MigrateSettings implements IRepairStep {
	public function __construct(
		private ConfigService $config,
	) {
	}

	public function getName(): string {
		return '0.5.2 introduces a new checkbox to enable/disable Etherpad/Ethercalc.';
	}

	public function run(IOutput $output): void {
		$installedVersion = $this->config->getString('installed_version', '0.0.0');
		if (version_compare($installedVersion, '0.5.2', '<')) {
			$this->config->setBool('ownpad_etherpad_enable', $this->config->getEtherpadHost() !== '');
			$this->config->setBool('ownpad_ethercalc_enable', $this->config->getEthercalcHost() !== '');
		}
	}
}
