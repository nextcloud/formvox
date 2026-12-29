<?php

declare(strict_types=1);

namespace OCA\FormVox\Controller;

use OCA\FormVox\AppInfo\Application;
use OCA\FormVox\AuditLog\AuditLogger;
use OCA\FormVox\Security\FormAccessDeniedException;
use OCA\FormVox\Security\FormPermission;
use OCA\FormVox\Security\RequireFormPermission;
use OCA\FormVox\Service\ApiKeyService;
use OCA\FormVox\Service\FormAccessService;
use OCA\FormVox\Service\FormRepository;
use OCA\FormVox\Service\WebhookService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * API keys and webhooks. Both reach outside Nextcloud, so they need full rights on the form; a webhook also sends
 * the responses out, so whoever points it somewhere must be allowed to download them.
 */
class IntegrationController extends Controller {
	public function __construct(
		IRequest $request,
		private FormRepository $formRepository,
		private ApiKeyService $apiKeyService,
		private WebhookService $webhookService,
		private IUserSession $userSession,
		private FormAccessService $access,
		private AuditLogger $auditLogger,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[RequireFormPermission(FormPermission::MANAGE_SHARING)]
	public function createApiKey(int $fileId, string $name, array $permissions): DataResponse {
		$keyData = $this->apiKeyService->generateKey();
		$key = [
			'id' => $keyData['id'],
			'name' => $name,
			'hash' => $keyData['hash'],
			'permissions' => $permissions,
			'created_at' => (new \DateTime())->format(\DateTime::ATOM),
			'created_by' => $this->userSession->getUser()?->getUID() ?? '',
		];
		$this->formRepository->mutateSettings($fileId, function (array $settings) use ($key): array {
			$settings['api_keys'] = array_merge($settings['api_keys'] ?? [], [$key]);
			return $settings;
		});
		$this->auditLogger->log('formvox.api_key.created', 'API key %s (%s) with permissions %s was created for form %s', [
			'keyId' => $keyData['id'],
			'name' => $name,
			'permissions' => implode(',', $permissions),
			'fileId' => $fileId,
		]);

		// The plain key is only ever shown in this response.
		return new DataResponse([
			'id' => $keyData['id'],
			'name' => $name,
			'key' => $keyData['key'],
			'permissions' => $permissions,
			'message' => 'Save this key now - it will not be shown again!',
		], Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	#[RequireFormPermission(FormPermission::MANAGE_SHARING)]
	public function deleteApiKey(int $fileId, string $keyId): DataResponse {
		if (!$this->removeById($fileId, 'api_keys', $keyId)) {
			return new DataResponse(['error' => 'API key not found'], Http::STATUS_NOT_FOUND);
		}
		$this->auditLogger->log('formvox.api_key.deleted', 'API key %s of form %s was deleted', [
			'keyId' => $keyId,
			'fileId' => $fileId,
		]);
		return new DataResponse(['success' => true]);
	}

	#[NoAdminRequired]
	#[RequireFormPermission(FormPermission::MANAGE_SHARING)]
	public function createWebhook(int $fileId): DataResponse {
		$this->requireDownload($fileId);
		$url = $this->request->getParam('url', '');
		$name = $this->request->getParam('name', 'Webhook');
		$events = $this->request->getParam('events', []);
		if (!is_array($events)) {
			$events = [];
		}
		if (!is_string($url) || !WebhookService::isAllowedUrl($url)) {
			return new DataResponse(['error' => 'Invalid URL: use an http or https address'], Http::STATUS_BAD_REQUEST);
		}

		$webhookId = $this->webhookService->generateId();
		$secret = $this->webhookService->generateSecret();

		$webhook = [
			'id' => $webhookId,
			'name' => $name ?: 'Webhook',
			'url' => $url,
			'secret' => $secret,
			'events' => $events,
			'enabled' => true,
			'created_at' => (new \DateTime())->format(\DateTime::ATOM),
			'created_by' => $this->userSession->getUser()?->getUID() ?? '',
		];
		$this->formRepository->mutateSettings($fileId, function (array $settings) use ($webhook): array {
			$settings['webhooks'] = array_merge($settings['webhooks'] ?? [], [$webhook]);
			return $settings;
		});
		$this->auditLogger->log('formvox.webhook.created', 'Webhook %s to host %s was created for form %s', [
			'webhookId' => $webhookId,
			'urlHost' => self::host($url),
			'fileId' => $fileId,
		]);

		// The secret is only ever shown in this response.
		return new DataResponse([
			'id' => $webhookId,
			'name' => $name ?: 'Webhook',
			'url' => $url,
			'secret' => $secret,
			'events' => $events,
			'message' => 'Save this secret now - it will not be shown again!',
		], Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	#[RequireFormPermission(FormPermission::MANAGE_SHARING)]
	public function updateWebhook(
		int $fileId,
		string $webhookId,
		?string $url = null,
		?string $name = null,
		?array $events = null,
		?bool $enabled = null,
	): DataResponse {
		if ($url !== null && !WebhookService::isAllowedUrl($url)) {
			return new DataResponse(['error' => 'Invalid URL: use an http or https address'], Http::STATUS_BAD_REQUEST);
		}

		$uid = $this->userSession->getUser()?->getUID() ?? '';
		$changes = array_filter(['url' => $url, 'name' => $name, 'events' => $events, 'enabled' => $enabled], fn ($v) => $v !== null);
		$newSecret = null;
		$updated = null;
		$previousUrl = null;
		$found = $this->formRepository->mutateSettings($fileId, function (array $settings) use ($fileId, $webhookId, $changes, $uid, &$newSecret, &$updated, &$previousUrl): ?array {
			foreach ($settings['webhooks'] ?? [] as $i => $webhook) {
				if (($webhook['id'] ?? '') !== $webhookId) {
					continue;
				}
				$changes['updated_at'] = (new \DateTime())->format(\DateTime::ATOM);
				$changes['updated_by'] = $uid;
				if (isset($changes['url']) && $changes['url'] !== ($webhook['url'] ?? null)) {
					// A new destination is the changer's webhook: it leans on their access, with a secret only they get (PO).
					$this->requireDownload($fileId);
					$newSecret = $this->webhookService->generateSecret();
					$changes['secret'] = $newSecret;
					$changes['created_by'] = $uid;
					$previousUrl = (string)($webhook['url'] ?? '');
				}
				$settings['webhooks'][$i] = array_merge($webhook, $changes);
				if ($newSecret !== null || (isset($changes['enabled']) && $changes['enabled'] !== ($webhook['enabled'] ?? true))) {
					$updated = $settings['webhooks'][$i];
				}
				return $settings;
			}
			return null;
		});
		if (!$found) {
			return new DataResponse(['error' => 'Webhook not found'], Http::STATUS_NOT_FOUND);
		}
		if ($updated !== null && $previousUrl !== null) {
			$enabledNow = (bool)($updated['enabled'] ?? true);
			// Where the responses went before matters as much as where they go now.
			$this->auditLogger->log('formvox.webhook.updated', $enabledNow
				? 'Webhook %s of form %s was moved from host %s to host %s and is enabled'
				: 'Webhook %s of form %s was moved from host %s to host %s and is disabled', [
					'webhookId' => $webhookId,
					'fileId' => $fileId,
					'previousHost' => self::host($previousUrl),
					'host' => self::host((string)($updated['url'] ?? '')),
					'enabled' => $enabledNow,
				]);
		} elseif ($updated !== null) {
			$enabledNow = (bool)($updated['enabled'] ?? true);
			$this->auditLogger->log('formvox.webhook.updated', $enabledNow
				? 'Webhook %s of form %s to host %s was changed and is enabled'
				: 'Webhook %s of form %s to host %s was changed and is disabled', [
					'webhookId' => $webhookId,
					'fileId' => $fileId,
					'urlHost' => self::host((string)($updated['url'] ?? '')),
					'enabled' => $enabledNow,
				]);
		}
		if ($newSecret === null) {
			return new DataResponse(['success' => true]);
		}
		// The new secret is only ever shown in this response.
		return new DataResponse([
			'success' => true,
			'secret' => $newSecret,
			'message' => 'The URL changed, so this webhook now has a new secret: save it now - it will not be shown again!',
		]);
	}

	#[NoAdminRequired]
	#[RequireFormPermission(FormPermission::MANAGE_SHARING)]
	public function deleteWebhook(int $fileId, string $webhookId): DataResponse {
		if (!$this->removeById($fileId, 'webhooks', $webhookId)) {
			return new DataResponse(['error' => 'Webhook not found'], Http::STATUS_NOT_FOUND);
		}
		$this->auditLogger->log('formvox.webhook.deleted', 'Webhook %s of form %s was deleted', [
			'webhookId' => $webhookId,
			'fileId' => $fileId,
		]);
		return new DataResponse(['success' => true]);
	}

	/**
	 * The host of a webhook URL, or '' when it has none.
	 */
	private static function host(string $url): string {
		$host = parse_url($url, PHP_URL_HOST);
		return is_string($host) ? $host : '';
	}

	/**
	 * @throws FormAccessDeniedException
	 */
	private function requireDownload(int $fileId): void {
		if (!$this->access->allows($this->access->getFile($fileId), FormPermission::DOWNLOAD)) {
			throw new FormAccessDeniedException();
		}
	}

	private function removeById(int $fileId, string $list, string $id): bool {
		return $this->formRepository->mutateSettings($fileId, function (array $settings) use ($list, $id): ?array {
			/** @var list<array<string, mixed>> $items */
			$items = is_array($settings[$list] ?? null) ? array_values($settings[$list]) : [];
			$kept = array_values(array_filter($items, fn (array $item) => ($item['id'] ?? '') !== $id));
			if (count($kept) === count($items)) {
				return null;
			}
			$settings[$list] = $kept;
			return $settings;
		});
	}

	#[NoAdminRequired]
	public function getWebhookEvents(): DataResponse {
		return new DataResponse(WebhookService::getAvailableEvents());
	}

	#[NoAdminRequired]
	public function getApiPermissions(): DataResponse {
		return new DataResponse([
			'read_form' => 'Read form definition (questions, settings)',
			'read_responses' => 'Read all responses',
			'write_responses' => 'Create and update responses',
			'delete_responses' => 'Delete responses',
		]);
	}
}
