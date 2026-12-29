<?php

declare(strict_types=1);

namespace OCA\FormVox\Tests\Unit\AppInfo;

use OCA\FormVox\AppInfo\Application;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\IAppContainer;
use OCP\IServerContainer;
use OCP\Security\IContentSecurityPolicyManager;
use PHPUnit\Framework\TestCase;

/**
 * Booting FormVox leaves Nextcloud's default Content Security Policy alone: it once added `img-src https:` there,
 * which opened every page of the instance to outside images (#170).
 */
class ApplicationBootTest extends TestCase {
	public function testBootDoesNotTouchTheDefaultPolicy(): void {
		$policies = $this->createMock(IContentSecurityPolicyManager::class);
		$policies->expects($this->never())->method('addDefaultPolicy');
		$lookup = static fn (string $id) => $id === IContentSecurityPolicyManager::class ? $policies : null;

		$server = $this->createMock(IServerContainer::class);
		$server->method('get')->willReturnCallback($lookup);
		$server->method('query')->willReturnCallback($lookup);
		$app = $this->createMock(IAppContainer::class);
		$app->method('get')->willReturnCallback($lookup);
		$app->method('query')->willReturnCallback($lookup);
		$context = $this->createMock(IBootContext::class);
		$context->method('getServerContainer')->willReturn($server);
		$context->method('getAppContainer')->willReturn($app);

		// OCP\Server::get() reads OC::$server, so a lookup that way is caught too.
		$own = \OC::$server;
		\OC::$server = new class($own, $lookup) {
			public function __construct(
				private object $own,
				private \Closure $lookup,
			) {
			}

			public function get(string $id) {
				return ($this->lookup)($id) ?? $this->own->get($id);
			}

			public function query(string $id) {
				return $this->get($id);
			}
		};
		try {
			// The constructor builds a real DI container; boot() needs none of it.
			$application = (new \ReflectionClass(Application::class))->newInstanceWithoutConstructor();
			$application->boot($context);
		} finally {
			\OC::$server = $own;
		}
	}
}
