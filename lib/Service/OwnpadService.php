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

namespace OCA\Ownpad\Service;

use Exception;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\GenericFileException;
use OCP\Files\IFilenameValidator;
use OCP\Files\InvalidPathException;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\Http\Client\IClientService;
use OCP\IL10N;
use OCP\IUserSession;
use OCP\L10N\IFactory;
use OCP\Lock\LockedException;
use OCP\Security\ISecureRandom;

class OwnpadService {
	private $eplHost;
	private $eplHostApi;

	private $eplApiKey = '';
	private $eplEnableOIDC = false;
	private $eplClientId = '';
	private $eplClientSecret = '';

	public const EPL_API_VERSION = '1.2.11';
	public const EPL_CODE_OK = 0;
	public const EPL_CODE_INVALID_PARAMETERS = 1;
	public const EPL_CODE_INTERNAL_ERROR = 2;
	public const EPL_CODE_INVALID_FUNCTION = 3;
	public const EPL_CODE_INVALID_API_KEY = 4;

	private IL10N $l10nFiles;

	public function __construct(
		private ConfigService $config,
		private IUserSession $userSession,
		private ISecureRandom $secureRandom,
		private IL10N $l10n,
		private IRootFolder $rootFolder,
		private IFilenameValidator $filenameValidator,
		private IClientService $clientService,
		IFactory $l10nFactory,
	) {
		$this->l10nFiles = $l10nFactory->get('files');

		if ($this->config->isEtherpadApiEnabled()) {
			$this->eplHost = rtrim($this->config->getEtherpadHost(), '/');
			$this->eplHostApi = $this->eplHost . '/api';

			if (!$this->config->isEtherpadOauthEnabled()) {
				$this->eplApiKey = $this->config->getString('ownpad_etherpad_apikey');
			} else {
				$this->eplEnableOIDC = true;
				$this->eplClientId = $this->config->getString('ownpad_etherpad_client_id');
				$this->eplClientSecret = $this->config->getString('ownpad_etherpad_client_secret');
			}
		}
	}

	/**
	 * Create a new pad (or calc) file in the given folder of the current user.
	 *
	 * @return array{id: int, name: string, path: string, mimetype: string, mtime: int, size: int, permissions: int}
	 * @throws OwnpadException
	 */
	public function create(string $dir, string $padname, string $type, bool $protected): array {
		$l10n = $this->l10n;
		$l10n_files = $this->l10nFiles;

		if ($type === 'ethercalc') {
			$ext = 'calc';
		} elseif ($type === 'etherpad') {
			$ext = 'pad';
		} else {
			throw new OwnpadException($l10n->t('Unsupported file type.'));
		}

		if ($padname === '' || $padname === '.' || $padname === '..') {
			throw new OwnpadException($l10n->t('Incorrect padname.'));
		}

		// Add the extension only if padname doesn’t contain it
		if (!str_ends_with($padname, ".$ext")) {
			$filename = "$padname.$ext";
		} else {
			$filename = $padname;
		}

		try {
			$this->filenameValidator->validateFilename($filename);
		} catch (InvalidPathException $e) {
			throw new OwnpadException($e->getMessage());
		}

		$folder = $this->getUserNode($dir);
		if (!$folder instanceof Folder) {
			throw new OwnpadException($l10n_files->t('The target folder has been moved or deleted.'));
		}

		if (!$folder->isCreatable()) {
			throw new OwnpadException($l10n->t('You are not allowed to create files in this folder.'));
		}

		if ($folder->nodeExists($filename)) {
			throw new OwnpadException($l10n_files->t('The name %1$s is already used in the folder %2$s. Please choose a different name.', [$filename, $dir]));
		}

		// Generate a random pad name
		$token = $this->secureRandom->generate(random_int(32, 50), ISecureRandom::CHAR_LOWER . ISecureRandom::CHAR_DIGITS);

		if ($type === 'ethercalc') {
			$host = $this->config->getEthercalcHost();

			/*
			 * Prepend the calc’s name with a `=` to enable multisheet
			 * support.
			 *
			 * More info:
			 *   – https://github.com/audreyt/ethercalc/issues/138
			 *   – https://github.com/otetard/ownpad/issues/26
			 */
			$url = sprintf('%s/=%s', rtrim($host, '/'), $token);
		} else {
			$padID = $token;

			if ($this->config->isEtherpadApiEnabled()) {
				try {
					if ($protected === true) {
						// Create a protected (group) pad via API
						$group = $this->etherpadCallApi('createGroup');
						$groupPad = $this->etherpadCallApi('createGroupPad', ['groupID' => $group->groupID, 'padName' => $token]);
						$padID = $groupPad->padID;
					} else {
						// Create a public pad via API
						$this->etherpadCallApi('createPad', ['padID' => $token]);
					}
				} catch (Exception $e) {
					throw new OwnpadException($l10n->t('Unable to communicate with Etherpad API due to the following error: “%s”.', [$e->getMessage()]));
				}
			}

			$host = $this->config->getEtherpadHost();
			$url = sprintf('%s/p/%s', rtrim($host, '/'), $padID);
		}

		$content = sprintf("[InternetShortcut]\nURL=%s", $url);

		try {
			$file = $folder->newFile($filename, $content);
		} catch (NotPermittedException|GenericFileException|InvalidPathException|LockedException $e) {
			throw new OwnpadException($l10n_files->t('Error when creating the file'));
		}

		return [
			'id' => $file->getId(),
			'name' => $file->getName(),
			'path' => $dir,
			'mimetype' => $file->getMimetype(),
			'mtime' => $file->getMTime(),
			'size' => $file->getSize(),
			'permissions' => $file->getPermissions(),
		];
	}

	/**
	 * Read a pad (or calc) file from the current user’s files.
	 *
	 * @throws OwnpadException
	 */
	public function getUserFileContent(string $path): string {
		$file = $this->getUserNode($path, $this->l10n->t('File not found.'));
		if (!$file instanceof File) {
			throw new OwnpadException($this->l10n->t('File not found.'));
		}

		try {
			return $file->getContent();
		} catch (NotPermittedException|GenericFileException|LockedException $e) {
			throw new OwnpadException($this->l10n->t('Unable to read the file.'));
		}
	}

	/**
	 * @throws OwnpadException
	 */
	private function getUserNode(string $path, ?string $notFoundMessage = null): Node {
		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new OwnpadException($this->l10n->t('You must be logged in.'));
		}

		try {
			$userFolder = $this->rootFolder->getUserFolder($user->getUID());
			$path = trim($path, '/');
			return $path === '' ? $userFolder : $userFolder->get($path);
		} catch (NotFoundException|NotPermittedException $e) {
			throw new OwnpadException($notFoundMessage ?? $this->l10nFiles->t('The target folder has been moved or deleted.'));
		}
	}

	public function parseOwnpadContent($file, $content, bool $publicMode = false) {
		$l10n = $this->l10n;

		preg_match('/URL=(.*)$/', $content, $matches);
		$url = $matches[1];

		$eplHostApi = $this->config->getEtherpadHost();
		$eplHostApi = rtrim($eplHostApi, '/');
		$protectedPadRegex = sprintf('/%s\/p\/(g\.\w{16})\\$(.*)$/', preg_quote($eplHostApi, '/'));
		$match = preg_match($protectedPadRegex, $url, $matches);

		/*
		 * We are facing a “protected” pad. Call for Etherpad API to
		 * create the session and then properly configure the cookie.
		 */
		if ($match) {
			if ($publicMode === true) {
				throw new OwnpadException($l10n->t('You are not allowed to open this pad.'));
			}

			$groupID = $matches[1];

			$username = $this->userSession->getUser()->getUID();
			$displayName = $this->userSession->getUser()->getDisplayName();
			try {
				$author = $this->etherpadCallApi('createAuthorIfNotExistsFor', ['authorMapper' => $username, 'name' => $displayName]);
				$session = $this->etherpadCallApi('createSession', ['groupID' => $groupID, 'authorID' => $author->authorID, 'validUntil' => time() + 3600]);
			} catch (Exception $e) {
				throw new OwnpadException($l10n->t('Unable to communicate with Etherpad API due to the following error: “%s”.', [$e->getMessage()]));
			}

			$cookieDomain = $this->config->getString('ownpad_etherpad_cookie_domain');
			setcookie('sessionID', $session->sessionID, 0, '/', $cookieDomain, true, false);
		}

		/*
		 * Not totally sure that this is the right way to proceed…
		 *
		 * First we decode the URL (to avoid double encode), then we
		 * replace spaces with underscore (as they are converted as
		 * such by Etherpad), then we encode the URL properly (and we
		 * avoid to urlencode() the protocol scheme).
		 *
		 * Magic urlencode() function was stolen from this answer on
		 * StackOverflow: <http://stackoverflow.com/a/7974253>.
		 */
		$url = urldecode($url);
		$url = str_replace(' ', '_', $url);
		$url = preg_replace_callback('#://([^/]+)/(=)?([^?]+)#', function ($match) {
			return '://' . $match[1] . '/' . $match[2] . join('/', array_map('rawurlencode', explode('/', $match[3])));
		}, $url);

		// Check for valid URL
		// Get File-Ending
		$split = explode('.', $file);
		$fileending = $split[count($split) - 1];

		// Get Host-URL
		if ($fileending === 'calc') {
			$host = $this->config->getEthercalcHost();
		} elseif ($fileending === 'pad') {
			$host = $this->config->getEtherpadHost();
		} else {
			throw new OwnpadException($l10n->t('Unsupported file type.'));
		}

		if (substr($host, -1, 1) !== '/') {
			$host .= '/';
		}

		// Escape all RegEx-Characters
		$hostreg = preg_quote($host);
		// Escape all Slashes in URL to use in RegEx
		$hostreg = preg_replace("/\//", "\/", $host);

		// Final Regex-String
		if ($fileending === 'calc') {
			/*
			 * Ethercalc documents with “multisheet” support starts
			 * with a `=`.
			 */
			$regex = '/^' . $hostreg . "=?[^\/]+$/";
		} elseif ($fileending === 'pad') {
			/*
			 * Etherpad documents can contain special characters, for
			 * “protected pads” for example.
			 */
			$regex = '/^' . $hostreg . "p\/[^\/]+$/";
		}

		if (preg_match($regex, $url) !== 1) {
			throw new OwnpadException($l10n->t('URL in your Etherpad/Ethercalc document does not match the allowed server'));
		}

		return $url;
	}

	public function testEtherpadToken() {
		try {
			return $this->etherpadCallApi('checkToken');
		} catch (Exception) {
			throw new OwnpadException($this->l10n->t('Invalid authentication credentials'));
		}
	}

	/**
	 * Main entrypoint to call Etherpad API.
	 *
	 * This code is heavily inspired from tomnomnom’s PHP Etherpad
	 * client. Original source code is available here:
	 * https://github.com/tomnomnom/etherpad-lite-client
	 */
	private function etherpadCallApi(string $function, array $arguments = [], string $method = 'GET'): mixed {
		$options = [
			'http_errors' => false,
			'timeout' => 30,
			'headers' => [],
			// The Etherpad server is configured by the admin and is
			// commonly hosted on the local network.
			'nextcloud' => ['allow_local_address' => true],
		];

		if ($this->eplEnableOIDC) {
			$options['headers']['Authorization'] = 'Bearer ' . $this->getBearerToken();
		} else {
			$arguments['apikey'] = $this->eplApiKey;
		}

		$arguments = array_map([$this, 'etherpadConvertBools'], $arguments);
		$url = $this->eplHostApi . '/' . self::EPL_API_VERSION . '/' . $function;

		if ($method === 'POST') {
			$options['body'] = $arguments;
		} else {
			$options['query'] = $arguments;
		}

		$client = $this->clientService->newClient();
		$response = $method === 'POST' ? $client->post($url, $options) : $client->get($url, $options);
		$result = (string)$response->getBody();

		if ($result === '') {
			throw new \UnexpectedValueException('Empty or No Response from the server');
		}

		$result = json_decode($result);

		if ($result === null) {
			throw new \UnexpectedValueException('JSON response could not be decoded');
		}

		if (!isset($result->code)) {
			throw new \RuntimeException('API response has no code');
		}
		if (!isset($result->message)) {
			throw new \RuntimeException('API response has no message');
		}
		if (!isset($result->data)) {
			$result->data = null;
		}

		switch ($result->code) {
			case self::EPL_CODE_OK:
				return $result->data;
			case self::EPL_CODE_INVALID_PARAMETERS:
			case self::EPL_CODE_INVALID_API_KEY:
				throw new \InvalidArgumentException($result->message);
			case self::EPL_CODE_INTERNAL_ERROR:
				throw new \RuntimeException($result->message);
			case self::EPL_CODE_INVALID_FUNCTION:
				throw new \BadFunctionCallException($result->message);
			default:
				throw new \RuntimeException('An unexpected error occurred whilst handling the response');
		}
	}

	protected function etherpadConvertBools($candidate) {
		if (is_bool($candidate)) {
			return $candidate? 'true' : 'false';
		}
		return $candidate;
	}

	private function getBearerToken(): string {
		try {
			$response = $this->clientService->newClient()->post($this->eplHost . '/oidc/token', [
				'timeout' => 30,
				'nextcloud' => ['allow_local_address' => true],
				'body' => [
					'resource' => $this->eplHost . '/oidc/resource',
					'grant_type' => 'client_credentials',
					'client_id' => $this->eplClientId,
					'client_secret' => $this->eplClientSecret,
				],
			]);
			$result = json_decode((string)$response->getBody());
		} catch (Exception $e) {
			throw new OwnpadException($this->l10n->t('Unable to authenticate to Etherpad API'), 0, $e);
		}

		if (!isset($result->access_token) || !is_string($result->access_token)) {
			throw new OwnpadException($this->l10n->t('Unable to authenticate to Etherpad API'));
		}

		return $result->access_token;
	}
}
