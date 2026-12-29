<?php

declare(strict_types=1);

namespace OCA\FormVox\Tests\Integration\Controller;

use OCA\FormVox\Controller\PublicController;
use OCA\FormVox\Service\BrandingPalette;
use OCA\FormVox\Service\BrandingService;
use OCA\FormVox\Service\FormRepository;
use OCA\FormVox\Tests\Integration\IntegrationTestCase;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IConfig;
use OCP\Server;

/**
 * The password page of a protected form, rendered by the real controller and template: the form's colours,
 * nothing else of its branding, and none under a high-contrast theme.
 *
 * @group DB
 */
class PasswordPageIntegrationTest extends IntegrationTestCase {
	private const TOKEN = 'fvit-password-page-token';

	private ?string $instanceStyles = null;

	protected function setUp(): void {
		parent::setUp();
		$this->instanceStyles = Server::get(IConfig::class)->getAppValue('formvox', 'branding_globalStyles', '') ?: null;
		Server::get(IConfig::class)->deleteAppValue('formvox', 'branding_globalStyles');
	}

	protected function tearDown(): void {
		$config = Server::get(IConfig::class);
		if ($this->instanceStyles === null) {
			$config->deleteAppValue('formvox', 'branding_globalStyles');
		} else {
			$config->setAppValue('formvox', 'branding_globalStyles', $this->instanceStyles);
		}
		parent::tearDown();
	}

	/** A protected form, opened by a visitor who has not given the password. */
	private function passwordPage(?array $branding): string {
		$repository = Server::get(FormRepository::class);
		$created = $repository->create('Protected ' . uniqid());
		$settings = ['public_token' => self::TOKEN, 'share_password' => 'Geheim-1234!'] + $created['form']['settings'];
		$repository->update((int)$created['fileId'], ['settings' => $settings, 'branding' => $branding]);
		$this->logout();

		$response = Server::get(PublicController::class)->showForm((int)$created['fileId'], self::TOKEN);

		$this->assertInstanceOf(TemplateResponse::class, $response);
		$this->assertSame('public/password', $response->getTemplateName());
		return $response->renderAs(TemplateResponse::RENDER_AS_BLANK)->render();
	}

	public function testThePageWearsTheFormsColoursUnlessTheVisitorReadsInHighContrast(): void {
		$html = $this->passwordPage([
			'layout' => ['header' => [['id' => 'h', 'type' => 'heading', 'alignment' => 'center', 'settings' => ['level' => 'h1', 'text' => 'Secret campaign']]], 'footer' => [], 'thankYou' => []],
			'globalStyles' => ['primaryColor' => '#ffeb3b', 'backgroundColor' => '#0b1f3a', 'fontFamily' => 'default'],
		]);

		$this->assertStringContainsString('--formvox-bg-primary: #0b1f3a;', $html);
		$this->assertStringContainsString('--formvox-accent: #ffeb3b;', $html);
		$this->assertStringContainsString('--formvox-accent-text: #000000;', $html);
		$this->assertStringContainsString('@media not all and (prefers-contrast: more)', $html);
		$this->assertSame(2, substr_count($html, ':not([data-themes*="highcontrast"]) {'), 'the system theme and a chosen one');
		$this->assertStringNotContainsString('Secret campaign', $html);
	}

	public function testTheFieldAndTheErrorAreOutlinedInTheFormsDerivedColours(): void {
		// The fixed error red measured 2.74:1 on a navy card.
		$html = $this->passwordPage(['globalStyles' => ['primaryColor' => '#1e3a8a', 'backgroundColor' => '#0b1f3a']]);
		$tokens = BrandingPalette::tokens(['primaryColor' => '#1e3a8a', 'backgroundColor' => '#0b1f3a']);

		$this->assertStringContainsString('--formvox-required: ' . $tokens['--formvox-required'] . ';', $html);
		$this->assertStringContainsString('--formvox-border-strong: ' . $tokens['--formvox-border-strong'] . ';', $html);
		$this->assertMatchesRegularExpression('/\.error \{[^}]*border: 2px solid var\(--formvox-required\);/', $html);
		$this->assertMatchesRegularExpression('/input\[type="password"\] \{[^}]*border: 2px solid var\(--formvox-border-strong\);/', $html);
		$this->assertGreaterThanOrEqual(3.0, BrandingPalette::contrast($tokens['--formvox-required'], '#0b1f3a'));
	}

	public function testWithoutColoursThePageFollowsTheVisitorsTheme(): void {
		$html = $this->passwordPage(null);

		$this->assertStringContainsString('class="password-container"', $html);
		$this->assertStringNotContainsString('--formvox-bg-primary:', $html);
	}

	public function testTheInstancesColoursReachAFormWithoutItsOwn(): void {
		Server::get(BrandingService::class)->saveGlobalStyles(['primaryColor' => '#e07a5f', 'backgroundColor' => '#fff8f0', 'fontFamily' => 'default']);

		$html = $this->passwordPage(null);

		$this->assertStringContainsString('--formvox-bg-primary: #fff8f0;', $html);
	}

	public function testWhatIsNoColourNeverReachesThePage(): void {
		$html = $this->passwordPage(['globalStyles' => [
			'primaryColor' => '#fff;background:url(https://example.org/x)',
			'backgroundColor' => '#fff}</style><script>alert(1)</script>',
		]]);

		$this->assertStringNotContainsString('example.org', $html);
		$this->assertStringNotContainsString('alert(1)', $html);
		$this->assertStringNotContainsString('--formvox-accent:', $html);
	}
}
