<?php

declare(strict_types=1);

namespace OCA\FormVox\Tests\Integration\Controller;

use OC\AppFramework\Middleware\Security\CSPMiddleware;
use OC\Security\CSP\ContentSecurityPolicyManager;
use OC\Security\CSP\ContentSecurityPolicyNonceManager;
use OCA\FormVox\Controller\PageController;
use OCA\FormVox\Controller\PublicController;
use OCA\FormVox\Service\FormRepository;
use OCA\FormVox\Tests\Integration\IntegrationTestCase;
use OCP\IConfig;
use OCP\Security\IContentSecurityPolicyManager;
use OCP\Server;

/**
 * Outside images in descriptions (#170): the Content-Security-Policy header Nextcloud sends, default policy merged in,
 * lets them in on the editor and the form page only while the admin allows it, and not on the results page.
 *
 * @group DB
 */
class ExternalImagesIntegrationTest extends IntegrationTestCase {
	private const TOKEN = 'fvit-external-images-token';

	private int $fileId = 0;
	private ?string $stored = null;

	protected function setUp(): void {
		parent::setUp();
		$config = Server::get(IConfig::class);
		$this->stored = $config->getAppValue('formvox', 'allow_external_images', '') ?: null;
		$repository = Server::get(FormRepository::class);
		$created = $repository->create('External images ' . uniqid());
		$this->fileId = (int)$created['fileId'];
		$repository->update($this->fileId, ['settings' => ['public_token' => self::TOKEN] + $created['form']['settings']]);
	}

	protected function tearDown(): void {
		$config = Server::get(IConfig::class);
		if ($this->stored === null) {
			$config->deleteAppValue('formvox', 'allow_external_images');
		} else {
			$config->setAppValue('formvox', 'allow_external_images', $this->stored);
		}
		parent::tearDown();
	}

	/**
	 * The page's header as Nextcloud sends it: CSPMiddleware merges the default policy into the controller's own. Not
	 * through the dispatcher, which renders the signed-in layout and leaves theming files behind for later tests.
	 */
	private function imgSrc(string $controller, string $method, mixed ...$args): string {
		$instance = Server::get($controller);
		$response = $instance->$method(...$args);
		$middleware = new CSPMiddleware(Server::get(IContentSecurityPolicyManager::class), Server::get(ContentSecurityPolicyNonceManager::class));
		$response = $middleware->afterController($instance, $method, $response);

		$this->assertSame(200, $response->getStatus());
		$header = $response->getHeaders()['Content-Security-Policy'] ?? '';
		$this->assertSame(1, preg_match('/img-src [^;]*/', $header, $match), $header);
		return $match[0];
	}

	private function allow(bool $allowed): void {
		Server::get(IConfig::class)->setAppValue('formvox', 'allow_external_images', $allowed ? 'true' : 'false');
	}

	public function testNextcloudsDefaultPolicyLetsNoOutsideImagesIn(): void {
		$this->allow(true);

		// The shared instance that apps add to while they boot, not a fresh one.
		$manager = Server::get(IContentSecurityPolicyManager::class);
		$this->assertInstanceOf(ContentSecurityPolicyManager::class, $manager);
		$policy = $manager->getDefaultPolicy()->buildPolicy();

		$this->assertSame(1, preg_match('/img-src [^;]*/', $policy, $match), $policy);
		$this->assertStringNotContainsString(' https:', $match[0]);
	}

	public function testTheEditorLoadsOutsideImagesOnlyWhileAllowed(): void {
		$this->allow(false);
		$this->assertStringNotContainsString(' https:', $this->imgSrc(PageController::class, 'editor', $this->fileId));

		$this->allow(true);
		$this->assertStringContainsString(' https:', $this->imgSrc(PageController::class, 'editor', $this->fileId));
	}

	public function testTheFormPageAndItsEmbedLoadOutsideImagesOnlyWhileAllowed(): void {
		$this->logout();

		$this->allow(false);
		$this->assertStringNotContainsString(' https:', $this->imgSrc(PublicController::class, 'showForm', $this->fileId, self::TOKEN));
		$this->assertStringNotContainsString(' https:', $this->imgSrc(PublicController::class, 'embedForm', $this->fileId, self::TOKEN));

		$this->allow(true);
		$this->assertStringContainsString(' https:', $this->imgSrc(PublicController::class, 'showForm', $this->fileId, self::TOKEN));
		$this->assertStringContainsString(' https:', $this->imgSrc(PublicController::class, 'embedForm', $this->fileId, self::TOKEN));
	}

	public function testTheResultsPageStaysClosedWhileAllowed(): void {
		$this->allow(true);

		$this->assertStringNotContainsString(' https:', $this->imgSrc(PageController::class, 'results', $this->fileId));
	}
}
