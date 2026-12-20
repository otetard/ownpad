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

namespace OCA\Ownpad\Listeners;

use OCA\Ownpad\Service\ConfigService;
use OCP\AppFramework\Http\ContentSecurityPolicy;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Security\CSP\AddContentSecurityPolicyEvent;

/**
 * @template-implements IEventListener<AddContentSecurityPolicyEvent>
 */
class CSPListener implements IEventListener {
	public function __construct(
		private ConfigService $config,
	) {
	}

	public function handle(Event $event): void {
		if (!$event instanceof AddContentSecurityPolicyEvent) {
			return;
		}

		$policy = new ContentSecurityPolicy();

		if ($this->config->isEtherpadEnabled() && $this->config->getEtherpadHost() !== '') {
			$policy->addAllowedFrameDomain($this->config->getEtherpadHost());
			$policy->addAllowedChildSrcDomain($this->config->getEtherpadHost());
		}

		if ($this->config->isEthercalcEnabled() && $this->config->getEthercalcHost() !== '') {
			$policy->addAllowedFrameDomain($this->config->getEthercalcHost());
			$policy->addAllowedChildSrcDomain($this->config->getEthercalcHost());
		}

		$event->addPolicy($policy);
	}
}
