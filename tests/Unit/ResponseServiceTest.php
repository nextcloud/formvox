<?php

declare(strict_types=1);

namespace OCA\FormVox\Tests\Unit;

use OCA\FormVox\AuditLog\AuditLogger;
use OCA\FormVox\Security\FormSanitizer;
use OCA\FormVox\Service\AnswerValidator;
use OCA\FormVox\Service\FormFileLocator;
use OCA\FormVox\Service\FormRepository;
use OCA\FormVox\Service\IndexService;
use OCA\FormVox\Service\InvalidAnswerException;
use OCA\FormVox\Service\ResponseOutbox;
use OCA\FormVox\Service\ResponsePersistenceService;
use OCA\FormVox\Service\ResponseRefusedException;
use OCA\FormVox\Service\ResponseRules;
use OCA\FormVox\Service\ResponseService;
use OCA\FormVox\Service\SubmissionIds;
use OCA\FormVox\Service\UploadService;
use OCA\FormVox\Tests\Unit\Support\AuditContract;
use OCA\FormVox\Tests\Unit\Support\EnglishL10N;
use OCA\FormVox\Tests\Unit\Support\ReversibleCrypto;
use OCP\Files\File;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Exhaustive characterization tests for ResponseService.
 *
 * Everything is mocked — no server, no filesystem (except exportXlsx, which
 * uses \ZipArchive + a real tempfile locally; that's exercised for real).
 * Pure/logic methods (calculateScore #118, validateAnswerType #113,
 * sanitizeCsvCell injection, buildExportData, xlsx helpers, evaluateCondition)
 * are pinned via reflection so we assert the exact current behaviour.
 */
class ResponseServiceTest extends TestCase {
	private FormRepository $formRepository;
	private FormFileLocator $fileLocator;
	private ResponsePersistenceService $responsePersistence;
	private IndexService $indexService;
	private IURLGenerator $urlGenerator;
	private IL10N $l;
	private LoggerInterface $logger;
	private AuditLogger $auditLogger;

	protected function setUp(): void {
		parent::setUp();
		$this->formRepository = $this->createMock(FormRepository::class);
		$this->fileLocator = $this->createMock(FormFileLocator::class);
		$this->responsePersistence = $this->createMock(ResponsePersistenceService::class);
		$this->indexService = $this->createMock(IndexService::class);
		$this->urlGenerator = $this->createMock(IURLGenerator::class);
		$this->l = $this->createMock(IL10N::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->auditLogger = $this->createMock(AuditLogger::class);

		// As for a form file: its responses, and what was submitted, are in the form as read.
		$this->formRepository->method('eachResponse')->willReturnCallback(fn (int $fileId, array $form) => array_values(array_filter($form['responses'] ?? [], 'is_array')));
		$this->formRepository->method('page')->willReturnCallback(fn (int $fileId, array $form) => ['responses' => array_values(array_filter($form['responses'] ?? [], 'is_array')), 'next' => null]);
		$this->responsePersistence->method('submitted')->willReturnCallback(fn (int $fileId, array $form, ?string $submission) => SubmissionIds::stored($form, $submission));

		// The respondent filled the form in Dutch.
		$this->l->method('getLanguageCode')->willReturn('nl');
		// IL10N::t echoes back a formatted string; mirror sprintf semantics.
		$this->l->method('t')->willReturnCallback(function (string $text, array $params = []): string {
			return $params === [] ? $text : vsprintf(str_replace('%s', '%s', $text), $params);
		});
		// IL10N::n as Nextcloud does: the count goes into %n, the parameters into sprintf.
		$this->l->method('n')->willReturnCallback(function (string $singular, string $plural, int $count, array $params = []): string {
			return vsprintf(str_replace('%n', (string)$count, $count === 1 ? $singular : $plural), $params);
		});
	}

	private function service(?UploadService $uploads = null): ResponseService {
		$uploads ??= $this->createMock(UploadService::class);
		return new ResponseService(
			$this->formRepository,
			$this->fileLocator,
			$this->responsePersistence,
			$this->indexService,
			$this->urlGenerator,
			$this->l,
			$this->logger,
			new AnswerValidator($uploads, new EnglishL10N()),
			new ReversibleCrypto(),
			new FormSanitizer(),
			new ResponseRules(new AnswerValidator($uploads, new EnglishL10N()), $this->indexService),
			$this->auditLogger
		);
	}

	/** The export table as the CSV and XLSX exports get it; null when there are no responses. */
	private function exportData(int $fileId): ?array {
		$rows = iterator_to_array($this->call('exportRows', [$fileId]), false);
		return $rows === [] ? null : ['headers' => $rows[0], 'rows' => array_slice($rows, 1)];
	}

	/** Invoke a private/protected method via reflection. */
	private function call(string $method, array $args) {
		// No setAccessible(): private methods are invocable via reflection
		// without it since PHP 8.1 (and it is deprecated in 8.5).
		$ref = new \ReflectionMethod(ResponseService::class, $method);
		return $ref->invokeArgs($this->service(), $args);
	}

	// =====================================================================
	// sanitizeCsvCell — formula-injection prefixing
	// =====================================================================

	public function testSanitizeCsvCellPrefixesEquals(): void {
		$this->assertSame("'=1+1", $this->call('sanitizeCsvCell', ['=1+1']));
	}

	public function testSanitizeCsvCellPrefixesPlus(): void {
		$this->assertSame("'+x", $this->call('sanitizeCsvCell', ['+x']));
	}

	public function testSanitizeCsvCellPrefixesMinus(): void {
		$this->assertSame("'-x", $this->call('sanitizeCsvCell', ['-x']));
	}

	public function testSanitizeCsvCellPrefixesAt(): void {
		$this->assertSame("'@SUM", $this->call('sanitizeCsvCell', ['@SUM']));
	}

	public function testSanitizeCsvCellPrefixesTab(): void {
		$this->assertSame("'\tx", $this->call('sanitizeCsvCell', ["\tx"]));
	}

	public function testSanitizeCsvCellPrefixesCarriageReturn(): void {
		$this->assertSame("'\rx", $this->call('sanitizeCsvCell', ["\rx"]));
	}

	public function testSanitizeCsvCellLeavesPlainText(): void {
		$this->assertSame('hello', $this->call('sanitizeCsvCell', ['hello']));
	}

	public function testSanitizeCsvCellLeavesEmptyString(): void {
		$this->assertSame('', $this->call('sanitizeCsvCell', ['']));
	}

	public function testSanitizeCsvCellPassesThroughNonString(): void {
		$this->assertSame(42, $this->call('sanitizeCsvCell', [42]));
		$this->assertSame(null, $this->call('sanitizeCsvCell', [null]));
		$this->assertSame(true, $this->call('sanitizeCsvCell', [true]));
	}

	// =====================================================================
	// xlsxColumnLetter
	// =====================================================================

	public function testXlsxColumnLetterFirst(): void {
		$this->assertSame('A', $this->call('xlsxColumnLetter', [0]));
	}

	public function testXlsxColumnLetterZ(): void {
		$this->assertSame('Z', $this->call('xlsxColumnLetter', [25]));
	}

	public function testXlsxColumnLetterAA(): void {
		$this->assertSame('AA', $this->call('xlsxColumnLetter', [26]));
	}

	public function testXlsxColumnLetterAB(): void {
		$this->assertSame('AB', $this->call('xlsxColumnLetter', [27]));
	}

	public function testXlsxColumnLetterAZ(): void {
		$this->assertSame('AZ', $this->call('xlsxColumnLetter', [51]));
	}

	public function testXlsxColumnLetterBA(): void {
		$this->assertSame('BA', $this->call('xlsxColumnLetter', [52]));
	}

	public function testXlsxColumnLetterAAA(): void {
		$this->assertSame('AAA', $this->call('xlsxColumnLetter', [702]));
	}

	// =====================================================================
	// xmlEscape
	// =====================================================================

	public function testXmlEscapeEscapesEntities(): void {
		$this->assertSame('&lt;a&gt; &amp; &quot;q&quot;', $this->call('xmlEscape', ['<a> & "q"']));
	}

	public function testXmlEscapeStripsControlChars(): void {
		// \x00-\x08, \x0B, \x0C, \x0E-\x1F removed; tab/newline (\x09/\x0A) kept.
		$in = "a\x00b\x08c\x1Fd";
		$this->assertSame('abcd', $this->call('xmlEscape', [$in]));
	}

	public function testXmlEscapeKeepsTabAndNewline(): void {
		$this->assertSame("a\tb\nc", $this->call('xmlEscape', ["a\tb\nc"]));
	}

	public function testXmlEscapeUnicodePreserved(): void {
		$this->assertSame('ö', $this->call('xmlEscape', ['ö']));
	}

	// =====================================================================
	// accountKey — keyed, per form, without the share token (M13, L5, M34, T40); nothing of the network (#176)
	// =====================================================================

	private function request(string $ip = '1.2.3.4', string $ua = 'UA'): IRequest {
		$req = $this->createMock(IRequest::class);
		$req->method('getRemoteAddress')->willReturn($ip);
		$req->method('getHeader')->willReturn($ua);
		return $req;
	}

	public function testTheAccountKeyIsKeyedAndBelongsToOneForm(): void {
		$key = $this->call('accountKey', [7, 'anna']);

		$this->assertStringStartsWith('v2:', $key);
		$this->assertSame($key, $this->call('accountKey', [7, 'anna']), 'the same account is recognised');
		$this->assertStringNotContainsString('anna', $key, 'the account is not stored');
		$this->assertNotSame($key, $this->call('accountKey', [8, 'anna']));
		$this->assertNotSame($key, $this->call('accountKey', [7, 'bob']));
	}

	/** The same input as the fingerprint of a signed-in respondent before: who answered then is still recognised. */
	public function testTheAccountKeyIsTheOneStoredBefore(): void {
		$this->assertSame('v2:' . bin2hex((new ReversibleCrypto())->calculateHMAC('7|account|anna')), $this->call('accountKey', [7, 'anna']));
	}

	/**
	 * Without login nothing of the network or browser is kept or checked: colleagues behind one address with the same
	 * browser all answer, also where the form takes one answer each (#176).
	 */
	public function testWithoutLoginTheSameNetworkAndBrowserAnswerAgain(): void {
		$form = ['settings' => ['allow_multiple' => false], 'questions' => [['id' => 'q1', 'type' => 'text', 'question' => 'Q']]];
		// Even an index that would recognise anything does not refuse them.
		$this->indexService->method('hasFingerprint')->willReturn(true);
		$stored = [];
		$this->responsePersistence->expects($this->exactly(2))->method('appendResponsePublic')
			->willReturnCallback(function (int $fileId, array $response, array $effects, string $language, ?string $submission, bool $signedIn, ?string $account, ?string $target, ?string $participant) use (&$stored): array {
				$stored[] = [$response['respondent'], $participant];
				return $response;
			});

		$this->service()->submitAnonymousWithForm(1, $form, ['q1' => 'Ann'], $this->request('192.0.2.1', 'Firefox'));
		$this->service()->submitAnonymousWithForm(1, $form, ['q1' => 'Bob'], $this->request('192.0.2.1', 'Firefox'));

		$this->assertSame([[['type' => 'anonymous'], null], [['type' => 'anonymous'], null]], $stored);
	}

	/** Signed in where the form asks: counted per account, by a key that goes apart from the response, never in it. */
	public function testASignedInRespondentIsCountedPerAccountApartFromTheResponse(): void {
		$form = ['settings' => ['allow_multiple' => false, 'require_login' => true], 'questions' => [['id' => 'q1', 'type' => 'text', 'question' => 'Q']]];
		$stored = [];
		$this->responsePersistence->method('appendResponsePublic')
			->willReturnCallback(function (int $fileId, array $response, array $effects, string $language, ?string $submission, bool $signedIn, ?string $account, ?string $target, ?string $participant) use (&$stored): array {
				$stored[] = [$response['respondent'], $participant, $account];
				return $response;
			});

		$this->service()->submitAnonymousWithForm(7, $form, ['q1' => 'Ann'], $this->request('192.0.2.1', 'Firefox'), 'anna');
		$this->service()->submitAnonymousWithForm(7, $form, ['q1' => 'Ann'], $this->request('198.51.100.9', 'Safari'), 'anna');

		$key = $this->call('accountKey', [7, 'anna']);
		$this->assertSame([[['type' => 'anonymous'], $key, null], [['type' => 'anonymous'], $key, null]], $stored, 'the same key wherever they are; no account queued');
	}

	// =====================================================================
	// isQuizMode
	// =====================================================================

	public function testIsQuizModeTrueWhenOptionHasScore(): void {
		$form = ['questions' => [['id' => 'q', 'options' => [['value' => 'a', 'score' => 5]]]]];
		$this->assertTrue($this->call('isQuizMode', [$form]));
	}

	public function testIsQuizModeFalseWhenNoScores(): void {
		$form = ['questions' => [['id' => 'q', 'options' => [['value' => 'a']]]]];
		$this->assertFalse($this->call('isQuizMode', [$form]));
	}

	public function testIsQuizModeFalseWhenNoOptions(): void {
		$form = ['questions' => [['id' => 'q', 'type' => 'text']]];
		$this->assertFalse($this->call('isQuizMode', [$form]));
	}

	public function testIsQuizModeFalseWhenNoQuestions(): void {
		$this->assertFalse($this->call('isQuizMode', [[]]));
	}

	// =====================================================================
	// calculateScore — #118 multiple-choice max = sum of positive scores
	// =====================================================================

	public function testCalculateScoreSingleChoice(): void {
		$form = ['questions' => [[
			'id' => 'q1', 'type' => 'choice',
			'options' => [
				['value' => 'a', 'score' => 2],
				['value' => 'b', 'score' => 5],
				['value' => 'c', 'score' => 0],
			],
		]]];
		$score = $this->call('calculateScore', [$form, ['q1' => 'a']]);
		// max = highest option (5), total = picked 'a' (2)
		$this->assertSame(2, $score['total']);
		$this->assertSame(5, $score['max']);
		$this->assertSame(40.0, $score['percentage']);
		$this->assertSame(['q1' => 2], $score['byQuestion']);
	}

	public function testCalculateScoreMultipleSumsPositiveForMax(): void {
		// #118: max is the SUM of positively-scored options, not the single max.
		$form = ['questions' => [[
			'id' => 'q1', 'type' => 'multiple',
			'options' => [
				['value' => 'a', 'score' => 3],
				['value' => 'b', 'score' => 2],
				['value' => 'c', 'score' => -1],
				['value' => 'd', 'score' => 0],
			],
		]]];
		$score = $this->call('calculateScore', [$form, ['q1' => ['a', 'c']]]);
		// max = 3 + 2 = 5 (negatives/zero excluded)
		$this->assertSame(5, $score['max']);
		// total = a(3) + c(-1) = 2
		$this->assertSame(2, $score['total']);
		$this->assertSame(40.0, $score['percentage']);
	}

	public function testCalculateScoreMultipleAllCorrect(): void {
		$form = ['questions' => [[
			'id' => 'q1', 'type' => 'multiple',
			'options' => [
				['value' => 'a', 'score' => 3],
				['value' => 'b', 'score' => 2],
			],
		]]];
		$score = $this->call('calculateScore', [$form, ['q1' => ['a', 'b']]]);
		$this->assertSame(5, $score['total']);
		$this->assertSame(5, $score['max']);
		$this->assertSame(100.0, $score['percentage']);
	}

	public function testCalculateScoreSkipsQuestionsWithoutOptions(): void {
		$form = ['questions' => [
			['id' => 'q1', 'type' => 'text'],
			['id' => 'q2', 'type' => 'choice', 'options' => [['value' => 'a', 'score' => 4]]],
		]];
		$score = $this->call('calculateScore', [$form, ['q1' => 'ignored', 'q2' => 'a']]);
		$this->assertSame(4, $score['total']);
		$this->assertSame(4, $score['max']);
		$this->assertArrayNotHasKey('q1', $score['byQuestion']);
	}

	public function testCalculateScoreZeroMaxGivesZeroPercentage(): void {
		// All options score 0 → max 0 → percentage 0 (avoid div by zero).
		$form = ['questions' => [[
			'id' => 'q1', 'type' => 'choice',
			'options' => [['value' => 'a', 'score' => 0]],
		]]];
		$score = $this->call('calculateScore', [$form, ['q1' => 'a']]);
		$this->assertSame(0, $score['max']);
		$this->assertSame(0, $score['percentage']);
	}

	public function testCalculateScoreMissingAnswerScoresZero(): void {
		$form = ['questions' => [[
			'id' => 'q1', 'type' => 'choice',
			'options' => [['value' => 'a', 'score' => 5]],
		]]];
		$score = $this->call('calculateScore', [$form, []]);
		$this->assertSame(0, $score['total']);
		$this->assertSame(5, $score['max']);
	}

	public function testCalculateScorePercentageRounding(): void {
		$form = ['questions' => [[
			'id' => 'q1', 'type' => 'choice',
			'options' => [['value' => 'a', 'score' => 1], ['value' => 'b', 'score' => 3]],
		]]];
		$score = $this->call('calculateScore', [$form, ['q1' => 'a']]);
		// 1/3 = 33.333 → round to 33.3
		$this->assertSame(33.3, $score['percentage']);
	}

	// =====================================================================
	// calculateNumericStats
	// =====================================================================

	public function testTheSummaryAveragesTheNumbersGiven(): void {
		$this->formRepository->method('loadForm')->willReturn([
			'questions' => [['id' => 'q1', 'type' => 'number', 'question' => 'N']],
			'responses' => [
				['answers' => ['q1' => '2']],
				['answers' => ['q1' => '4']],
				['answers' => ['q1' => 'notnum']],
				['answers' => []],
			],
		]);
		$question = $this->service()->getSummary(1)['questions'][0];
		$this->assertSame([3.0, 2.0, 4.0], [$question['average'], $question['min'], $question['max']]);
		$this->assertSame(3, $question['uniqueAnswers'], 'what is no number is a different answer too');
	}

	/** A '1e400' stored before numbers were checked for it must not take the whole results page down. */
	public function testTheSummaryLeavesOutANumberTooLargeToHold(): void {
		$this->formRepository->method('loadForm')->willReturn([
			'questions' => [['id' => 'q1', 'type' => 'number', 'question' => 'N']],
			'responses' => [
				['answers' => ['q1' => '2']],
				['answers' => ['q1' => '1e400']],
				['answers' => ['q1' => '4']],
			],
		]);
		$summary = $this->service()->getSummary(1);
		$question = $summary['questions'][0];
		$this->assertSame([3.0, 2.0, 4.0], [$question['average'], $question['min'], $question['max']]);
		$this->assertIsString(json_encode($summary, JSON_THROW_ON_ERROR));
	}

	public function testTheSummaryOfNoNumbersHasNoAverage(): void {
		$this->formRepository->method('loadForm')->willReturn(['questions' => [['id' => 'q1', 'type' => 'rating', 'question' => 'R']], 'responses' => []]);
		$question = $this->service()->getSummary(1)['questions'][0];
		$this->assertSame([null, null, null], [$question['average'], $question['min'], $question['max']]);
	}

	// =====================================================================
	// buildExportData
	// =====================================================================

	public function testBuildExportDataNullWhenNoResponses(): void {
		$this->formRepository->method('loadForm')->willReturn(['questions' => [], 'responses' => []]);
		$this->assertNull($this->exportData(1));
	}

	public function testBuildExportDataHeadersAndRows(): void {
		$this->formRepository->method('loadForm')->willReturn([
			'questions' => [
				['id' => 'q1', 'type' => 'text', 'question' => 'Name'],
				['id' => 'sec', 'type' => 'section', 'question' => 'Section'],
			],
			'responses' => [[
				'id' => 'r1', 'submitted_at' => '2020-01-01T00:00:00',
				'respondent' => ['type' => 'user', 'user_id' => 'bob'],
				'answers' => ['q1' => 'Alice'],
			]],
		]);
		$data = $this->exportData(1);
		// Section excluded from headers.
		$this->assertSame(['Response ID', 'Submitted at', 'Respondent type', 'Respondent ID', 'Name'], $data['headers']);
		$this->assertSame(['r1', '2020-01-01T00:00:00', 'user', 'bob', 'Alice'], $data['rows'][0]);
	}

	/** The fingerprint only tells the server about repeats; an export does not carry it (M13, T40). */
	public function testAnExportDoesNotCarryTheFingerprint(): void {
		$this->formRepository->method('loadForm')->willReturn([
			'title' => 'T',
			'questions' => [['id' => 'q1', 'type' => 'text', 'question' => 'Q']],
			'responses' => [[
				'id' => 'r1', 'submitted_at' => 't',
				'respondent' => ['type' => 'anonymous', 'fingerprint' => 'fp123'],
				'answers' => ['q1' => 'x'],
			]],
		]);

		$data = $this->exportData(1);

		$this->assertSame('', $data['rows'][0][3]);
		$this->assertStringNotContainsString('fp123', json_encode($data));
		$this->assertStringNotContainsString('fp123', $this->service()->exportJson(1));
		$this->assertStringNotContainsString('fp123', json_encode($this->service()->getResponses(1)));
	}

	/** An API response from before respondents were recorded has none; the export says so instead of failing (M30). */
	public function testAnExportNamesAnOldApiResponse(): void {
		$this->formRepository->method('loadForm')->willReturn([
			'questions' => [['id' => 'q1', 'type' => 'text', 'question' => 'Q']],
			'responses' => [['id' => 'r1', 'submitted_at' => 't', 'source' => 'api', 'answers' => ['q1' => 'x']]],
		]);

		$this->assertSame('api', $this->exportData(1)['rows'][0][2]);
	}

	public function testBuildExportDataConsentYesNo(): void {
		$this->formRepository->method('loadForm')->willReturn([
			'questions' => [['id' => 'q1', 'type' => 'consent', 'question' => 'Agree']],
			'responses' => [
				['id' => 'r1', 'submitted_at' => 't', 'respondent' => ['type' => 'anonymous', 'fingerprint' => 'f'], 'answers' => ['q1' => true]],
				['id' => 'r2', 'submitted_at' => 't', 'respondent' => ['type' => 'anonymous', 'fingerprint' => 'f'], 'answers' => ['q1' => false]],
				['id' => 'r3', 'submitted_at' => 't', 'respondent' => ['type' => 'anonymous', 'fingerprint' => 'f'], 'answers' => []],
			],
		]);
		$data = $this->exportData(1);
		$this->assertSame('Yes', $data['rows'][0][4]);
		$this->assertSame('No', $data['rows'][1][4]);
		$this->assertSame('', $data['rows'][2][4]);
	}

	public function testBuildExportDataMatrix(): void {
		$this->formRepository->method('loadForm')->willReturn([
			'questions' => [[
				'id' => 'q1', 'type' => 'matrix', 'question' => 'M',
				'rows' => [['id' => 'r1', 'label' => 'Row1']],
				'columns' => [['value' => 'c1', 'label' => 'Col1']],
			]],
			'responses' => [[
				'id' => 'x', 'submitted_at' => 't',
				'respondent' => ['type' => 'anonymous', 'fingerprint' => 'f'],
				'answers' => ['q1' => ['r1' => 'c1']],
			]],
		]);
		$data = $this->exportData(1);
		$this->assertSame('Row1: Col1', $data['rows'][0][4]);
	}

	public function testBuildExportDataTableJson(): void {
		$this->formRepository->method('loadForm')->willReturn([
			'questions' => [[
				'id' => 'q1', 'type' => 'table', 'question' => 'T',
				'columns' => [['id' => 'c1', 'label' => 'Price']],
			]],
			'responses' => [[
				'id' => 'x', 'submitted_at' => 't',
				'respondent' => ['type' => 'anonymous', 'fingerprint' => 'f'],
				'answers' => ['q1' => [['c1' => '10']]],
			]],
		]);
		$data = $this->exportData(1);
		// Column id relabelled to 'Price' and JSON-encoded.
		$this->assertSame(json_encode([['Price' => '10']], JSON_UNESCAPED_UNICODE), $data['rows'][0][4]);
	}

	public function testBuildExportDataChoiceOptionMapping(): void {
		$this->formRepository->method('loadForm')->willReturn([
			'questions' => [[
				'id' => 'q1', 'type' => 'choice', 'question' => 'C',
				'options' => [['value' => 'opt1', 'label' => 'Yes']],
			]],
			'responses' => [[
				'id' => 'x', 'submitted_at' => 't',
				'respondent' => ['type' => 'anonymous', 'fingerprint' => 'f'],
				'answers' => ['q1' => 'opt1'],
			]],
		]);
		$data = $this->exportData(1);
		$this->assertSame('Yes', $data['rows'][0][4]);
	}

	public function testBuildExportDataMultipleOptionMappingJoined(): void {
		$this->formRepository->method('loadForm')->willReturn([
			'questions' => [[
				'id' => 'q1', 'type' => 'multiple', 'question' => 'M',
				'options' => [
					['value' => 'o1', 'label' => 'A'],
					['value' => 'o2', 'label' => 'B'],
				],
			]],
			'responses' => [[
				'id' => 'x', 'submitted_at' => 't',
				'respondent' => ['type' => 'anonymous', 'fingerprint' => 'f'],
				'answers' => ['q1' => ['o1', 'o2']],
			]],
		]);
		$data = $this->exportData(1);
		$this->assertSame('A, B', $data['rows'][0][4]);
	}

	public function testBuildExportDataSanitizesInjectionInAnswerAndHeader(): void {
		$this->formRepository->method('loadForm')->willReturn([
			'questions' => [['id' => 'q1', 'type' => 'text', 'question' => '=DANGER']],
			'responses' => [[
				'id' => 'x', 'submitted_at' => 't',
				'respondent' => ['type' => 'anonymous', 'fingerprint' => 'f'],
				'answers' => ['q1' => '=HYPERLINK("evil")'],
			]],
		]);
		$data = $this->exportData(1);
		$this->assertSame("'=DANGER", $data['headers'][4]);
		$this->assertSame('\'=HYPERLINK("evil")', $data['rows'][0][4]);
	}

	// =====================================================================
	// exportCsv / exportXlsx / exportJson (public)
	// =====================================================================

	public function testExportCsvEmptyWhenNoResponses(): void {
		$this->formRepository->method('loadForm')->willReturn(['questions' => [], 'responses' => []]);
		$this->assertSame('', $this->service()->exportCsv(1));
	}

	public function testExportCsvHasBomAndSemicolons(): void {
		$this->formRepository->method('loadForm')->willReturn([
			'questions' => [['id' => 'q1', 'type' => 'text', 'question' => 'Name']],
			'responses' => [[
				'id' => 'r1', 'submitted_at' => 't',
				'respondent' => ['type' => 'anonymous', 'fingerprint' => 'f'],
				'answers' => ['q1' => 'Alice'],
			]],
		]);
		$csv = $this->service()->exportCsv(1);
		$this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
		// Semicolon delimiter present between quoted header cells.
		$this->assertStringContainsString('"Response ID";"Submitted at"', $csv);
		// Data row terminated with CRLF; Alice value present.
		$this->assertStringContainsString('Alice', $csv);
		$this->assertStringContainsString("\r\n", $csv);
	}

	public function testExportXlsxEmptyWhenNoResponses(): void {
		$this->formRepository->method('loadForm')->willReturn(['questions' => [], 'responses' => []]);
		$this->assertSame('', $this->service()->exportXlsx(1));
	}

	public function testExportXlsxProducesValidZipWithSheet(): void {
		if (!class_exists(\ZipArchive::class)) {
			$this->markTestSkipped('ZipArchive extension not available');
		}
		$this->formRepository->method('loadForm')->willReturn([
			'questions' => [['id' => 'q1', 'type' => 'text', 'question' => 'Name']],
			'responses' => [[
				'id' => 'r1', 'submitted_at' => 't',
				'respondent' => ['type' => 'anonymous', 'fingerprint' => 'f'],
				'answers' => ['q1' => 'Alice'],
			]],
		]);
		$bytes = $this->service()->exportXlsx(1);
		$this->assertNotSame('', $bytes);
		// PK zip magic
		$this->assertStringStartsWith('PK', $bytes);

		// Open the produced zip and check the worksheet contains the value.
		$tmp = tempnam(sys_get_temp_dir(), 'fvtest_');
		file_put_contents($tmp, $bytes);
		$zip = new \ZipArchive();
		$this->assertTrue($zip->open($tmp) === true);
		$sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
		$zip->close();
		unlink($tmp);
		$this->assertStringContainsString('Alice', $sheet);
		$this->assertStringContainsString('inlineStr', $sheet);
	}

	public function testExportXlsxNumericCellUsesValueTag(): void {
		if (!class_exists(\ZipArchive::class)) {
			$this->markTestSkipped('ZipArchive extension not available');
		}
		// number question keeps numeric answer as number in xlsx? Answer is stored
		// as string typically, but buildExportData leaves plain strings. Force an
		// int by using consent? No — use a response answer that is int.
		$this->formRepository->method('loadForm')->willReturn([
			'questions' => [['id' => 'q1', 'type' => 'number', 'question' => 'N']],
			'responses' => [[
				'id' => 'r1', 'submitted_at' => 't',
				'respondent' => ['type' => 'anonymous', 'fingerprint' => 'f'],
				'answers' => ['q1' => 5],
			]],
		]);
		$bytes = $this->service()->exportXlsx(1);
		$tmp = tempnam(sys_get_temp_dir(), 'fvtest_');
		file_put_contents($tmp, $bytes);
		$zip = new \ZipArchive();
		$zip->open($tmp);
		$sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
		$zip->close();
		unlink($tmp);
		// int value 5 rendered as <v>5</v>
		$this->assertStringContainsString('<v>5</v>', $sheet);
	}

	public function testExportJson(): void {
		$this->formRepository->method('loadForm')->willReturn([
			'title' => 'My Form',
			'questions' => [['id' => 'q1', 'type' => 'text', 'question' => 'Q']],
			'responses' => [['id' => 'r1']],
		]);
		$json = $this->service()->exportJson(1);
		$decoded = json_decode($json, true);
		$this->assertSame('My Form', $decoded['title']);
		$this->assertArrayHasKey('exportedAt', $decoded);
		$this->assertSame([['id' => 'r1']], $decoded['responses']);
	}

	/** Written a response at a time, it is laid out byte for byte as json_encode lays out the whole. */
	public function testTheJsonExportIsLaidOutAsTheWholeWouldBe(): void {
		$form = [
			'title' => 'Formulier ü',
			'questions' => [['id' => 'q1', 'type' => 'matrix', 'question' => 'Q', 'rows' => [['id' => 'r']], 'columns' => []]],
			'responses' => [
				['id' => 'r1', 'answers' => ['q1' => ['r' => 'c'], 'q2' => []], 'respondent' => ['type' => 'user', 'user_id' => 'bob']],
				['id' => 'r2', 'answers' => ['q1' => "two\nlines"], 'score' => ['total' => 1.5]],
			],
		];
		$this->formRepository->method('loadForm')->willReturn($form);

		$json = $this->service()->exportJson(1);

		$whole = json_encode([
			'title' => $form['title'],
			'exportedAt' => json_decode($json, true)['exportedAt'],
			'questions' => $form['questions'],
			'responses' => (new FormSanitizer())->responses($form['responses']),
		], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
		$this->assertSame($whole, $json);
	}

	public function testExportJsonNoResponsesKey(): void {
		$this->formRepository->method('loadForm')->willReturn([
			'title' => 'T', 'questions' => [],
		]);
		$decoded = json_decode($this->service()->exportJson(1), true);
		$this->assertSame([], $decoded['responses']);
	}

	// =====================================================================
	// getResponses / getSummary
	// =====================================================================

	public function testGetResponsesReturnsAll(): void {
		$this->formRepository->method('loadForm')->willReturn(['responses' => [['id' => 'r1']]]);
		$this->assertSame([['id' => 'r1']], $this->service()->getResponses(1));
	}

	public function testGetResponsesEmptyWhenNoKey(): void {
		$this->formRepository->method('loadForm')->willReturn([]);
		$this->assertSame([], $this->service()->getResponses(1));
	}

	public function testGetResponsesWithDateFilterKeepsThatDay(): void {
		$this->formRepository->method('loadForm')->willReturn(['responses' => [
			['id' => 'd1', 'submitted_at' => '2020-01-01T09:00:00+00:00'],
			['id' => 'd2', 'submitted_at' => '2020-01-02T09:00:00+00:00'],
		]]);
		$this->assertSame(['d1'], array_column($this->service()->getResponses(1, '2020-01-01'), 'id'));
	}

	public function testGetSummaryBuildsQuestions(): void {
		$this->formRepository->method('loadForm')->willReturn([
			'questions' => [
				['id' => 'q1', 'type' => 'choice', 'question' => 'C', 'options' => [['value' => 'a']]],
				['id' => 'sec', 'type' => 'section', 'question' => 'S'],
				['id' => 'q2', 'type' => 'number', 'question' => 'N'],
			],
			'responses' => [
				['submitted_at' => '2026-01-01T09:00:00+00:00', 'answers' => ['q1' => 'a']],
				['submitted_at' => '2026-01-02T09:00:00+00:00', 'answers' => ['q1' => 'a', 'q2' => 5]],
			],
		]);
		$this->indexService = new IndexService();
		$summary = $this->service()->getSummary(1);
		$this->assertSame(2, $summary['responseCount']);
		$this->assertSame('2026-01-02T09:00:00+00:00', $summary['lastResponseAt']);
		$this->assertSame(['a' => 2], $summary['questions'][0]['answerCounts']);
		// section excluded
		$this->assertCount(2, $summary['questions']);
		$this->assertSame('q1', $summary['questions'][0]['id']);
		// choice keeps options
		$this->assertArrayHasKey('options', $summary['questions'][0]);
		// number gets average/min/max keys
		$this->assertArrayHasKey('average', $summary['questions'][1]);
	}

	public function testGetSummaryMatrixKeepsRowsColumns(): void {
		$this->formRepository->method('loadForm')->willReturn([
			'questions' => [[
				'id' => 'q1', 'type' => 'matrix', 'question' => 'M',
				'rows' => [['id' => 'r']], 'columns' => [['value' => 'c']],
			]],
			'responses' => [],
		]);
		$summary = $this->service()->getSummary(1);
		$this->assertArrayHasKey('rows', $summary['questions'][0]);
		$this->assertArrayHasKey('columns', $summary['questions'][0]);
	}

	// =====================================================================
	// submitAnonymousWithForm / submitAuthenticated: one shared way in for the form page
	// =====================================================================

	public function testSubmitAnonymousHappyPath(): void {
		$form = [
			'title' => 'F',
			'settings' => ['allow_multiple' => true],
			'questions' => [['id' => 'q1', 'type' => 'text', 'question' => 'Q']],
		];
		// Stored with what it sets off, in the respondent's language; sent by a background job, not while they wait.
		$this->responsePersistence->expects($this->once())->method('appendResponsePublic')
			->with(1, $this->anything(), [ResponseOutbox::WEBHOOKS, ResponseOutbox::NOTIFY, ResponseOutbox::MAIL], 'nl')
			->willReturn(['ok' => true]);

		$req = $this->createMock(IRequest::class);
		$req->method('getRemoteAddress')->willReturn('ip');
		$req->method('getHeader')->willReturn('ua');

		$result = $this->service()->submitAnonymousWithForm(1, $form, ['q1' => 'answer'], $req);
		$this->assertSame(['ok' => true], $result);
	}

	/** A retry of a stored submission is answered as stored, also where only one answer is allowed (7a, 3a-5). */
	public function testARetryOfAStoredSubmissionIsAnsweredAsStored(): void {
		$stored = ['id' => 'r1', 'submitted_at' => 'then', 'score' => ['total' => 3]];
		$form = ['settings' => [], 'questions' => [], 'responses' => [$stored]];
		$form[SubmissionIds::KEY] = [SubmissionIds::of('sub-0000000000000001', []) => 'r1'];
		// The account answered: as a new submission it would be "already answered".
		$this->indexService->method('hasFingerprint')->willReturn(true);
		$this->responsePersistence->expects($this->never())->method('appendResponsePublic');
		$req = $this->createMock(IRequest::class);

		$this->assertSame($stored, $this->service()->submitAnonymousWithForm(1, $form, [], $req, 'anna', 'sub-0000000000000001'));
	}

	public function testSubmitAnonymousDuplicateThrows(): void {
		$form = ['settings' => ['require_login' => true], 'questions' => []];
		$key = $this->call('accountKey', [1, 'anna']);
		$this->indexService->method('hasFingerprint')->willReturnCallback(fn (array $form, string $seen) => $seen === $key);
		$this->responsePersistence->expects($this->never())->method('appendResponsePublic');
		$req = $this->createMock(IRequest::class);
		$req->method('getRemoteAddress')->willReturn('ip');
		$req->method('getHeader')->willReturn('ua');

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('You have already submitted');
		$this->service()->submitAnonymousWithForm(1, $form, [], $req, 'anna');
	}

	public function testSubmitAnonymousExpiredThrows(): void {
		$form = ['settings' => ['share_expires_at' => '2000-01-01T00:00:00Z'], 'questions' => []];
		$this->responsePersistence->expects($this->never())->method('appendResponsePublic');
		$req = $this->createMock(IRequest::class);
		$req->method('getRemoteAddress')->willReturn('ip');
		$req->method('getHeader')->willReturn('ua');
		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('This form has expired');
		$this->service()->submitAnonymousWithForm(1, $form, [], $req);
	}

	public function testSubmitAnonymousComputesScoreInQuizMode(): void {
		$form = [
			'title' => 'F',
			'settings' => ['allow_multiple' => true],
			'questions' => [[
				'id' => 'q1', 'type' => 'choice', 'question' => 'Q',
				'options' => [['value' => 'a', 'score' => 5]],
			]],
		];
		$captured = null;
		$this->responsePersistence->method('appendResponsePublic')
			->willReturnCallback(function ($id, $response) use (&$captured) {
				$captured = $response;
				return ['ok' => true];
			});

		$req = $this->createMock(IRequest::class);
		$req->method('getRemoteAddress')->willReturn('ip');
		$req->method('getHeader')->willReturn('ua');

		$this->service()->submitAnonymousWithForm(1, $form, ['q1' => 'a'], $req);
		$this->assertArrayHasKey('score', $captured);
		$this->assertSame(5, $captured['score']['total']);
		$this->assertSame('anonymous', $captured['respondent']['type']);
	}

	public function testSubmitAuthenticatedHappyPath(): void {
		$form = [
			'title' => 'F',
			'settings' => ['allow_multiple' => true],
			'questions' => [['id' => 'q1', 'type' => 'text', 'question' => 'Q']],
		];
		$captured = null;
		$this->responsePersistence->method('appendResponsePublic')
			->willReturnCallback(function ($id, $response) use (&$captured) {
				$captured = $response;
				return ['ok' => true];
			});

		$result = $this->service()->submitAuthenticated(1, $form, ['q1' => 'x'], 'bob', 'Bob');
		$this->assertSame(['ok' => true], $result);
		$this->assertSame('user', $captured['respondent']['type']);
		$this->assertSame('bob', $captured['respondent']['user_id']);
		$this->assertSame('Bob', $captured['respondent']['display_name']);
	}

	/** Only a form that records who answered sends by the account: what an anonymous one queues names none, signed in or not. */
	public function testOnlyAFormThatRecordsWhoAnsweredQueuesTheAccount(): void {
		$form = ['title' => 'F', 'settings' => ['allow_multiple' => true, 'anonymous' => true], 'questions' => [['id' => 'q1', 'type' => 'text', 'question' => 'Q']]];
		$queued = [];
		$this->responsePersistence->method('appendResponsePublic')->willReturnCallback(function ($id, $response, $effects, $language, $submission, $signedIn, $account) use (&$queued) {
			$queued[] = [$signedIn, $account];
			return $response;
		});
		$request = $this->createMock(\OCP\IRequest::class);

		$this->service()->submitAuthenticated(1, $form, ['q1' => 'x'], 'bob', 'Bob');
		$this->service()->submitAnonymousWithForm(1, $form, ['q1' => 'y'], $request, 'bob', null, null, 'own');
		$this->service()->submitAnonymousWithForm(1, $form, ['q1' => 'z'], $request);

		$this->assertSame([[true, 'bob'], [false, null], [false, null]], $queued);
	}

	/** Where the submit settled the confirmation goes rides along; on an anonymous form only that it was the account's own address. */
	public function testWhereTheConfirmationGoesGoesAlong(): void {
		$form = ['title' => 'F', 'settings' => ['allow_multiple' => true, 'anonymous' => true], 'questions' => [['id' => 'q1', 'type' => 'text', 'question' => 'Q']]];
		$targets = [];
		$this->responsePersistence->method('appendResponsePublic')->willReturnCallback(function ($id, $response, $effects, $language, $submission, $signedIn, $account, $target = null) use (&$targets) {
			$targets[] = [$account, $target];
			return $response;
		});
		$request = $this->createMock(IRequest::class);

		$this->service()->submitAuthenticated(1, $form, ['q1' => 'x'], 'bob', 'Bob', null, null, 'typed');
		$this->service()->submitAnonymousWithForm(1, $form, ['q1' => 'y'], $request, 'carol', null, null, 'own');
		$this->service()->submitAnonymousWithForm(1, $form, ['q1' => 'y'], $request, 'carol', null, null, 'typed');
		$this->service()->submitAnonymousWithForm(1, $form, ['q1' => 'y'], $request, null, null, null, 'account');
		$this->service()->submitAnonymousWithForm(1, $form, ['q1' => 'z'], $request);

		$this->assertSame([['bob', 'typed'], [null, 'own'], [null, null], [null, null], [null, null]], $targets);
	}

	/** On a form that stores answers anonymously the generated address question is asked and kept, whoever fills it in; nobody has to. */
	public function testTheAddressQuestionIsAskedOfEveryoneOnAnAnonymousForm(): void {
		$form = ['title' => 'F', 'settings' => ['allow_multiple' => true, 'anonymous' => true, 'require_login' => true, 'sendConfirmationEmail' => true], 'questions' => [
			['id' => 'q1', 'type' => 'text', 'question' => 'Name', 'required' => true],
			['id' => 'g1', 'type' => 'text', 'question' => 'Your email address', 'required' => true, 'autoGenerated' => true,
				'useAsRespondentEmail' => true, 'validation' => ['type' => 'email', 'pattern' => '^\S+@\S+$']],
		]];
		$stored = [];
		$this->responsePersistence->method('appendResponsePublic')->willReturnCallback(function ($id, $response) use (&$stored) {
			$stored[] = $response['answers'];
			return $response;
		});
		$request = $this->createMock(IRequest::class);

		$this->service()->submitAnonymousWithForm(1, $form, ['q1' => 'Ann', 'g1' => 'ann@example.org'], $request, 'ann', null, null, 'own');
		$this->service()->submitAnonymousWithForm(1, $form, ['q1' => 'Bob'], $request, 'bob');
		$this->assertSame([['q1' => 'Ann', 'g1' => 'ann@example.org'], ['q1' => 'Bob']], $stored);
		try {
			$this->service()->submitAnonymousWithForm(1, $form, ['q1' => 'Cleo', 'g1' => 'no address'], $request, 'cleo');
			$this->fail('taken with an address the form refuses');
		} catch (InvalidAnswerException $e) {
			$this->assertSame('g1', $e->questionId);
		}
		$this->assertCount(2, $stored);
	}

	/** The form's own question with the flag is asked of everyone, signed in or not: required and kept as the owner made it. */
	public function testTheFormsOwnAddressQuestionIsAskedOfEveryone(): void {
		$form = ['title' => 'F', 'settings' => ['allow_multiple' => true, 'anonymous' => true, 'sendConfirmationEmail' => true], 'questions' => [
			['id' => 'q1', 'type' => 'text', 'question' => 'Name', 'required' => true],
			['id' => 'own', 'type' => 'text', 'question' => 'Your e-mail', 'required' => true, 'useAsRespondentEmail' => true,
				'validation' => ['type' => 'email', 'pattern' => '^\S+@\S+$']],
		]];
		$stored = [];
		$this->responsePersistence->method('appendResponsePublic')->willReturnCallback(function ($id, $response) use (&$stored) {
			$stored[] = $response['answers'];
			return $response;
		});
		$request = $this->createMock(IRequest::class);

		$this->service()->submitAnonymousWithForm(1, $form, ['q1' => 'Ann', 'own' => 'ann@example.org'], $request, null, null, null, 'own');
		$this->assertSame([['q1' => 'Ann', 'own' => 'ann@example.org']], $stored);
		try {
			$this->service()->submitAnonymousWithForm(1, $form, ['q1' => 'Bob'], $request, null, null, null, 'typed');
			$this->fail('taken without the form\'s own address question');
		} catch (InvalidAnswerException $e) {
			$this->assertSame('own', $e->questionId);
		}
	}

	/** The respondent's language and, where their browser named a real one, time zone: for the PDF of the response. */
	public function testAResponseKeepsItsLanguageAndARealTimeZone(): void {
		$form = ['title' => 'F', 'settings' => ['allow_multiple' => true], 'questions' => [['id' => 'q1', 'type' => 'text', 'question' => 'Q']]];
		$captured = [];
		$this->responsePersistence->method('appendResponsePublic')->willReturnCallback(function ($id, $response) use (&$captured) {
			$captured[] = $response;
			return $response;
		});

		$this->service()->submitAuthenticated(1, $form, ['q1' => 'x'], 'bob', 'Bob', null, 'Europe/Berlin');
		$this->service()->submitAuthenticated(1, $form, ['q1' => 'y'], 'bob', 'Bob', null, '<script>');

		$this->assertSame('Europe/Berlin', $captured[0]['timezone']);
		$this->assertArrayNotHasKey('timezone', $captured[1]);
		$this->assertSame('nl', $captured[0]['language']);
	}

	public function testSubmitAuthenticatedDuplicateThrows(): void {
		$form = ['settings' => [], 'questions' => []];
		$this->indexService->method('hasUserResponse')->willReturn(true);
		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('You have already submitted');
		$this->service()->submitAuthenticated(1, $form, [], 'bob', 'Bob');
	}

	public function testSubmitAuthenticatedValidationErrorBubbles(): void {
		$form = [
			'settings' => ['allow_multiple' => true],
			'questions' => [['id' => 'q1', 'type' => 'text', 'question' => 'Q', 'required' => true]],
		];
		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage("Question 'Q' is required");
		$this->service()->submitAuthenticated(1, $form, [], 'bob', 'Bob');
	}

	// =====================================================================
	// The external API's writes: the public form's checks, one response under the lock (H8, M16, Q7, M30)
	// =====================================================================

	private function apiForm(array $settings = []): array {
		return ['settings' => $settings, 'questions' => [['id' => 'c', 'type' => 'choice', 'question' => 'Colour', 'options' => [['value' => 'red']]]]];
	}

	/** The persistence layer holds it to the form's rules under the lock (ResponsePersistenceServiceTest). */
	public function testAnApiResponseIsCheckedAndAddedThroughTheSharedRules(): void {
		$file = $this->createMock(File::class);
		$this->responsePersistence->expects($this->once())->method('append')
			->with($file, $this->callback(function (array $response) {
				return $response['answers'] === ['c' => 'red']
					&& $response['respondent'] === ['type' => 'api', 'key_id' => 'k1', 'display_name' => 'CRM']
					&& $response['source'] === 'api'
					&& preg_match('/^[0-9a-f]{32}$/', $response['id']) === 1;
			}), [ResponseOutbox::WEBHOOKS, ResponseOutbox::NOTIFY], 'nl')
			->willReturnArgument(1);

		$this->service()->submitViaApi(7, $file, $this->apiForm(), ['c' => 'red', 'invented' => 'x'], ['id' => 'k1', 'name' => 'CRM']);
	}

	public function testAnApiResponseToAFullFormIsRefusedBeforeAnythingIsWritten(): void {
		$this->indexService->method('getResponseCount')->willReturn(5);
		$this->responsePersistence->expects($this->never())->method('append');

		$this->expectException(ResponseRefusedException::class);
		$this->service()->submitViaApi(7, $this->createMock(File::class), $this->apiForm(['max_responses' => 5]), ['c' => 'red'], ['id' => 'k1']);
	}

	public function testAnApiResponseToAClosedFormIsRefusedBeforeAnythingIsWritten(): void {
		$this->responsePersistence->expects($this->never())->method('append');

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('This form has expired');
		$this->service()->submitViaApi(7, $this->createMock(File::class), $this->apiForm(['share_expires_at' => '2001-01-01T00:00:00Z']), ['c' => 'red'], ['id' => 'k1']);
	}

	public function testAnApiResponseBeforeTheFormOpensIsRefused(): void {
		$this->responsePersistence->expects($this->never())->method('append');

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('This form is not yet open');
		$this->service()->submitViaApi(7, $this->createMock(File::class), $this->apiForm(['share_starts_at' => '2999-01-01T00:00:00Z']), ['c' => 'red'], ['id' => 'k1']);
	}

	public function testAnApiResponseThatDoesNotFitIsRefused(): void {
		$this->responsePersistence->expects($this->never())->method('append');

		$this->expectException(InvalidAnswerException::class);
		$this->service()->submitViaApi(7, $this->createMock(File::class), $this->apiForm(), ['c' => 'purple'], ['id' => 'k1']);
	}

	public function testAnApiUpdateChangesOneResponseAndRecordsTheKey(): void {
		$stored = ['id' => 'r1', 'answers' => ['c' => 'old'], 'respondent' => ['type' => 'user', 'user_id' => 'anna']];
		$this->responsePersistence->expects($this->once())->method('update')
			->willReturnCallback(fn (File $f, string $id, callable $change) => $change($stored));

		$updated = $this->service()->updateViaApi(7, $this->createMock(File::class), $this->apiForm(), 'r1', ['c' => 'red'], ['id' => 'k9']);

		$this->assertSame(['c' => 'red'], $updated['answers']);
		$this->assertSame('api:k9', $updated['updated_by']);
		$this->assertSame('anna', $updated['respondent']['user_id'], 'who answered stays who answered');
	}

	/** The share dialog's e-mail question; without its flag it is retired. */
	private function apiFormWithEmail(bool $flagged): array {
		$form = $this->apiForm();
		$form['questions'][] = ['id' => 'g1', 'type' => 'text', 'question' => 'Your email address', 'required' => true,
			'validation' => ['type' => 'email', 'pattern' => '^[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}$', 'errorMessage' => 'Please enter a valid email address'],
			'useAsRespondentEmail' => $flagged, 'autoGenerated' => true];
		return $form;
	}

	private function givenStored(array $responses): void {
		$this->responsePersistence->method('update')
			->willReturnCallback(fn (File $f, string $id, callable $change) => $change($responses[$id]));
	}

	public function testAnApiUpdateKeepsTheAnswerOfARetiredQuestionItLeavesOut(): void {
		$this->givenStored(['r1' => ['id' => 'r1', 'answers' => ['c' => 'old', 'g1' => 'old@school.example']], 'r2' => ['id' => 'r2', 'answers' => ['c' => 'old']]]);

		$updated = $this->service()->updateViaApi(7, $this->createMock(File::class), $this->apiFormWithEmail(false), 'r1', ['c' => 'red'], ['id' => 'k9']);
		$this->assertSame(['c' => 'red', 'g1' => 'old@school.example'], $updated['answers'], 'asked no more, so not dropped');

		$updated = $this->service()->updateViaApi(7, $this->createMock(File::class), $this->apiFormWithEmail(false), 'r2', ['c' => 'red'], ['id' => 'k9']);
		$this->assertSame(['c' => 'red'], $updated['answers']);
	}

	public static function namedRetiredAnswers(): array {
		return [
			'corrected' => ['new@school.example'],
			'erased as empty' => [''],
			'erased as null' => [null],
		];
	}

	/**
	 * An integration corrects or erases the address a respondent once gave, as a person may ask under the GDPR.
	 *
	 * @dataProvider namedRetiredAnswers
	 */
	public function testAnApiUpdateThatNamesARetiredQuestionReplacesItsAnswer(?string $sent): void {
		$this->givenStored(['r1' => ['id' => 'r1', 'answers' => ['c' => 'old', 'g1' => 'old@school.example']], 'r2' => ['id' => 'r2', 'answers' => ['c' => 'old']]]);

		$updated = $this->service()->updateViaApi(7, $this->createMock(File::class), $this->apiFormWithEmail(false), 'r1', ['c' => 'red', 'g1' => $sent], ['id' => 'k9']);
		$this->assertSame(['c' => 'red', 'g1' => $sent], $updated['answers']);

		$updated = $this->service()->updateViaApi(7, $this->createMock(File::class), $this->apiFormWithEmail(false), 'r2', ['c' => 'red', 'g1' => $sent], ['id' => 'k9']);
		$this->assertSame(['c' => 'red', 'g1' => $sent], $updated['answers'], 'named, so taken as named');
	}

	public static function refusedAddresses(): array {
		return [
			'no address' => ['not an address', 'Please enter a valid email address'],
			'not text' => [['a@school.example'], "Invalid answer for question 'Your email address'"],
		];
	}

	/**
	 * A retired question takes only what it takes while it is asked, refused with the same error.
	 *
	 * @dataProvider refusedAddresses
	 */
	public function testAnApiUpdateRefusesAnAddressTheQuestionWouldRefuse(mixed $sent, string $error): void {
		// A retired answer is checked against the stored one inside the update, which the store rolls back on a refusal.
		$this->givenStored(['r1' => ['id' => 'r1', 'answers' => ['c' => 'old', 'g1' => 'old@school.example']]]);
		$refused = [];
		foreach (['asked' => true, 'retired' => false] as $state => $flagged) {
			try {
				$this->service()->updateViaApi(7, $this->createMock(File::class), $this->apiFormWithEmail($flagged), 'r1', ['c' => 'red', 'g1' => $sent], ['id' => 'k9']);
				$refused[$state] = 'taken';
			} catch (InvalidAnswerException $e) {
				$refused[$state] = [$e->getMessage(), $e->questionId];
			}
		}

		$this->assertSame(['asked' => [$error, 'g1'], 'retired' => [$error, 'g1']], $refused);
	}

	/** An integration that sends back what it read is not refused for an old address the field would refuse now. */
	public function testAnApiUpdateTakesBackTheStoredAddressAsItWasRead(): void {
		$this->givenStored(['r1' => ['id' => 'r1', 'answers' => ['c' => 'old', 'g1' => ' anna@school.example']], 'r2' => ['id' => 'r2', 'answers' => ['c' => 'old', 'g1' => 'old@school.example']]]);

		$updated = $this->service()->updateViaApi(7, $this->createMock(File::class), $this->apiFormWithEmail(false), 'r1', ['c' => 'red', 'g1' => ' anna@school.example'], ['id' => 'k9']);
		$this->assertSame(['c' => 'red', 'g1' => ' anna@school.example'], $updated['answers'], 'sent back unchanged: taken as stored');

		$this->expectException(InvalidAnswerException::class);
		$this->expectExceptionMessage('Please enter a valid email address');
		$this->service()->updateViaApi(7, $this->createMock(File::class), $this->apiFormWithEmail(false), 'r2', ['c' => 'red', 'g1' => ' anna@school.example'], ['id' => 'k9']);
	}

	private const RID = '7f0c1d2e-3a4b-4c5d-8e6f-0123456789ab';

	/** A closed form with a file question; g1 is the retired e-mail question. */
	private function closedFormWithFile(): array {
		$form = $this->openFormWithFile();
		$form['settings']['share_expires_at'] = '2001-01-01T00:00:00Z';
		return $form;
	}

	private function openFormWithFile(): array {
		$form = $this->apiFormWithEmail(false);
		$form['questions'][0]['options'][] = ['value' => 'blue'];
		$form['questions'][] = ['id' => 'f1', 'type' => 'file', 'question' => 'CV', 'maxFiles' => 1];
		return $form;
	}

	/** The uploads after the form moved into app data: another file id, and the type Nextcloud gives the name. */
	private function movedUploads(): UploadService {
		$uploads = $this->createMock(UploadService::class);
		$uploads->method('getUpload')->willReturnCallback(function (File $form, string $rid, string $name): File {
			$upload = $this->createMock(File::class);
			$upload->method('getId')->willReturn($name === 'cv.pdf' ? 19 : 23);
			$upload->method('getName')->willReturn($name);
			$upload->method('getSize')->willReturn(14);
			$upload->method('getMimetype')->willReturn('application/pdf');
			return $upload;
		});
		return $uploads;
	}

	/** The response as the store holds it, changed under the form's rules as ResponseStore::change does. */
	private function storedUnderTheRules(array $form, array $response): void {
		$rules = new ResponseRules(new AnswerValidator($this->createMock(UploadService::class), new EnglishL10N()), $this->indexService);
		$this->responsePersistence->method('update')->willReturnCallback(function (File $f, string $id, callable $change, array $sent = []) use ($form, $response, $rules): array {
			$new = $change($response);
			$rules->assertChange($form, $response, $new, $sent);
			return $new;
		});
	}

	/** As 1.5 stored it: the upload's first file id and the type the browser named. */
	private static function storedCv(): array {
		return ['fileId' => 3, 'filename' => 'cv.pdf', 'originalName' => 'cv.pdf', 'size' => 14, 'mimeType' => 'application/octet-stream', 'responseId' => self::RID];
	}

	/** The same upload as Nextcloud has it in app data. */
	private static function freshCv(): array {
		return array_replace(self::storedCv(), ['fileId' => 19, 'mimeType' => 'application/pdf']);
	}

	/** An integration erases an old address on a closed form and sends the file answer back as it read it. */
	public function testAFileAnswerSentBackAsReadLetsAnOldAddressBeErasedOnAClosedForm(): void {
		$form = $this->closedFormWithFile();
		$this->storedUnderTheRules($form, ['id' => 'r1', 'answers' => ['c' => 'red', 'f1' => self::storedCv(), 'g1' => 'old@school.example']]);
		// Its parts in another order, as a client may rebuild an object.
		$read = array_reverse(self::storedCv(), true);

		$updated = $this->service($this->movedUploads())->updateViaApi(7, $this->createMock(File::class), $form, 'r1', ['c' => 'red', 'f1' => $read, 'g1' => null], ['id' => 'k9']);

		$this->assertSame(['c' => 'red', 'f1' => self::freshCv(), 'g1' => null], $updated['answers'], 'the file as Nextcloud has it now');
	}

	/** An upload sent back as read is stored as Nextcloud has it now, as any file answer an update names. */
	public function testOnAnOpenFormAFileAnswerSentBackAsReadIsStoredAsNextcloudHasIt(): void {
		$form = $this->openFormWithFile();
		$this->storedUnderTheRules($form, ['id' => 'r1', 'answers' => ['c' => 'red', 'f1' => self::storedCv(), 'g1' => 'old@school.example']]);

		$updated = $this->service($this->movedUploads())->updateViaApi(7, $this->createMock(File::class), $form, 'r1', ['c' => 'blue', 'f1' => self::storedCv()], ['id' => 'k9']);

		$this->assertSame(['c' => 'blue', 'f1' => self::freshCv(), 'g1' => 'old@school.example'], $updated['answers']);
	}

	public static function changedFileAnswers(): array {
		return [
			'another file' => [['f1' => ['responseId' => self::RID, 'filename' => 'cv2.pdf', 'originalName' => 'cv2.pdf']]],
			'the same file as named now' => [['f1' => ['responseId' => self::RID, 'filename' => 'cv.pdf']]],
			'the file left out' => [[]],
		];
	}

	/**
	 * Anything but the stored file answer is a change, which a closed form refuses.
	 *
	 * @dataProvider changedFileAnswers
	 */
	public function testOnAClosedFormAChangedFileAnswerIsRefused(array $file): void {
		$form = $this->closedFormWithFile();
		$this->storedUnderTheRules($form, ['id' => 'r1', 'answers' => ['c' => 'red', 'f1' => self::storedCv(), 'g1' => 'old@school.example']]);

		try {
			$this->service($this->movedUploads())->updateViaApi(7, $this->createMock(File::class), $form, 'r1', ['c' => 'red', 'g1' => null] + $file, ['id' => 'k9']);
			$this->fail('a changed file answer on a closed form');
		} catch (ResponseRefusedException $e) {
			$this->assertSame([410, 'form_closed'], [$e->getStatus(), $e->getReason()]);
		}
	}

	/** A new response is never asked a retired question, through the form or the API: what comes for it is left out. */
	public function testAnApiResponseGivesARetiredQuestionNoAnswer(): void {
		$this->responsePersistence->method('append')->willReturnArgument(1);

		foreach (['new@school.example', 'not an address'] as $sent) {
			$created = $this->service()->submitViaApi(7, $this->createMock(File::class), $this->apiFormWithEmail(false), ['c' => 'red', 'g1' => $sent], ['id' => 'k9']);
			$this->assertSame(['c' => 'red'], $created['answers']);
		}
	}

	/**
	 * One delete path for web and API, and for deleting everything; the webhooks of each follow from the background job,
	 * queued by the persistence in the same write (ResponsePersistenceServiceTest) (L33, PO, review 3a-4).
	 */
	public function testDeletingGoesThroughTheOneDeletePath(): void {
		$file = $this->createMock(File::class);
		$this->responsePersistence->expects($this->once())->method('delete')->with($file, 'r1')->willReturn([['id' => 'r1'], []]);
		$this->responsePersistence->expects($this->once())->method('deleteAll')->with($file)->willReturn([[], []]);

		$this->service()->deleteResponse(7, $file, 'r1');
		$this->service()->deleteAllResponses(7, $file);
	}

	public function testDeletingAllResponsesWritesTheAuditLogWithTheCount(): void {
		$file = $this->createMock(File::class);
		$this->responsePersistence->method('deleteAll')->willReturn([[['id' => 'r1'], ['id' => 'r2']], []]);
		$this->auditLogger->expects($this->once())->method('log')
			->with('formvox.responses.deleted', $this->anything(), ['count' => 2, 'fileId' => 7])
			->willReturnCallback(AuditContract::assertHolds(...));

		$this->service()->deleteAllResponses(7, $file);
	}

	public function testDeletingOneResponseWritesNoAuditLog(): void {
		$file = $this->createMock(File::class);
		$this->responsePersistence->method('delete')->willReturn([['id' => 'r1'], []]);
		$this->auditLogger->expects($this->never())->method('log');

		$this->service()->deleteResponse(7, $file, 'r1');
	}

	public function testAFailedDeleteOfAllResponsesWritesNoAuditLog(): void {
		$file = $this->createMock(File::class);
		$this->responsePersistence->method('deleteAll')->willThrowException(new \RuntimeException('locked'));
		$this->auditLogger->expects($this->never())->method('log');

		$this->expectException(\RuntimeException::class);
		$this->service()->deleteAllResponses(7, $file);
	}
}
