<?php

declare(strict_types=1);

namespace OCA\FormVox\Tests\Unit\Store;

use OCA\FormVox\Service\IndexService;
use OCA\FormVox\Service\ResponseRules;
use OCA\FormVox\Store\ResponseStore;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\ICompositeExpression;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

/** Whether a retired question was answered, asked of rows in memory that the fake queries as a database would, LIMIT and LIKE included. */
class ResponseStoreAnsweredTest extends TestCase {
	/** @var list<array{limit: ?int, ordered: bool, likes: list<string>, rows: int}> */
	private array $queries = [];

	/** @param list<array{form_id: int, answers: array, escaped?: bool}> $responses */
	private function store(array $responses, bool $fourByte = true): ResponseStore {
		$rows = [];
		foreach ($responses as $i => $r) {
			$flags = ($r['escaped'] ?? !$fourByte) ? JSON_UNESCAPED_SLASHES : JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
			$rows[] = ['id' => $i + 1, 'form_id' => $r['form_id'], 'data' => json_encode(['id' => 'r' . ($i + 1), 'answers' => $r['answers']], $flags)];
		}
		$db = $this->createMock(IDBConnection::class);
		$db->method('supports4ByteText')->willReturn($fourByte);
		$db->method('escapeLikeParameter')->willReturnCallback(fn (string $p): string => addcslashes($p, '\\_%'));
		$db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->queryBuilder($rows));
		return new ResponseStore($db, $this->createMock(ITimeFactory::class), $this->createMock(IndexService::class), $this->createMock(ResponseRules::class));
	}

	private function queryBuilder(array $rows): IQueryBuilder {
		/** @var array<string, callable(array): bool> $tests */
		$tests = [];
		$where = [];
		$likes = [];
		$limit = null;
		$ordered = false;
		$predicate = function (callable $test) use (&$tests): string {
			$key = 'p' . count($tests);
			$tests[$key] = $test;
			return $key;
		};
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturnCallback(fn ($x, $y) => $predicate(fn (array $row): bool => $row[$x] == $y));
		$expr->method('gt')->willReturnCallback(fn ($x, $y) => $predicate(fn (array $row): bool => $row[$x] > $y));
		$expr->method('like')->willReturnCallback(function ($x, $y) use ($predicate, &$likes): string {
			$likes[] = $y;
			return $predicate(fn (array $row): bool => self::like((string)$row[$x], (string)$y));
		});
		$composites = [];
		$expr->method('orX')->willReturnCallback(function (...$parts) use (&$composites): ICompositeExpression {
			$composite = $this->createMock(ICompositeExpression::class);
			$composites[spl_object_id($composite)] = [$composite, $parts];
			return $composite;
		});
		$test = function (mixed $part, array $row) use (&$tests, &$composites, &$test): bool {
			if (is_object($part)) {
				foreach ($composites[spl_object_id($part)][1] as $child) {
					if ($test($child, $row)) {
						return true;
					}
				}
				return false;
			}
			return ($tests[$part])($row);
		};

		$qb = $this->createMock(IQueryBuilder::class);
		foreach (['select', 'from'] as $method) {
			$qb->method($method)->willReturnSelf();
		}
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnArgument(0);
		$qb->method('where')->willReturnCallback(function (...$p) use ($qb, &$where) {
			array_push($where, ...$p);
			return $qb;
		});
		$qb->method('andWhere')->willReturnCallback(function (...$p) use ($qb, &$where) {
			array_push($where, ...$p);
			return $qb;
		});
		$qb->method('orderBy')->willReturnCallback(function ($sort) use ($qb, &$ordered) {
			$ordered = $sort === 'id';
			return $qb;
		});
		$qb->method('setMaxResults')->willReturnCallback(function ($max) use ($qb, &$limit) {
			$limit = $max;
			return $qb;
		});
		$qb->method('executeQuery')->willReturnCallback(function () use ($rows, &$where, &$limit, &$ordered, &$likes, $test): IResult {
			$found = array_values(array_filter($rows, function (array $row) use ($where, $test): bool {
				foreach ($where as $part) {
					if (!$test($part, $row)) {
						return false;
					}
				}
				return true;
			}));
			if ($ordered) {
				usort($found, fn ($a, $b) => $a['id'] <=> $b['id']);
			}
			if ($limit !== null) {
				$found = array_slice($found, 0, $limit);
			}
			$this->queries[] = ['limit' => $limit, 'ordered' => $ordered, 'likes' => $likes, 'rows' => count($found)];
			$result = $this->createMock(IResult::class);
			$cursor = 0;
			$result->method('fetchAll')->willReturn($found);
			$result->method('fetch')->willReturnCallback(function () use ($found, &$cursor) {
				return $found[$cursor++] ?? false;
			});
			$result->method('fetchOne')->willReturnCallback(function () use ($found, &$cursor) {
				return isset($found[$cursor]) ? $found[$cursor++]['data'] : false;
			});
			$result->method('closeCursor')->willReturn(true);
			return $result;
		});
		return $qb;
	}

	/** SQL LIKE with backslash as its escape character, as Nextcloud sets it on every database. */
	private static function like(string $text, string $pattern): bool {
		$regex = '';
		for ($i = 0, $n = strlen($pattern); $i < $n; $i++) {
			$c = $pattern[$i];
			if ($c === '\\' && $i + 1 < $n) {
				$regex .= preg_quote($pattern[++$i], '/');
			} elseif ($c === '%') {
				$regex .= '.*';
			} elseif ($c === '_') {
				$regex .= '.';
			} else {
				$regex .= preg_quote($c, '/');
			}
		}
		return preg_match('/^' . $regex . '$/s', $text) === 1;
	}

	/** Rows that name g1 without answering it: an empty answer, a choice whose value is "g1", a nested key. */
	private static function namingG1(int $form = 1): array {
		return [
			['form_id' => $form, 'answers' => ['q1' => 'x', 'g1' => '']],
			['form_id' => $form, 'answers' => ['q2' => 'g1']],
			['form_id' => $form, 'answers' => ['m1' => ['g1' => 'row']]],
			['form_id' => $form, 'answers' => ['g1' => []]],
			['form_id' => $form, 'answers' => ['g1' => null]],
		];
	}

	public function testItReadsAPageAtATimeUpToTheFirstAnswer(): void {
		$store = $this->store([...self::namingG1(), ['form_id' => 2, 'answers' => ['g1' => 'other@form.example']], ['form_id' => 1, 'answers' => ['g1' => 'a@b.example']]]);

		$this->assertTrue($store->answered(1, 'g1', 2));
		$this->assertSame([2, 2, 2], array_column($this->queries, 'limit'), 'never the whole form at once');
		$this->assertSame([true, true, true], array_column($this->queries, 'ordered'));
		$this->assertSame([2, 2, 2], array_column($this->queries, 'rows'));
	}

	public function testItStopsAtTheFirstAnswer(): void {
		$store = $this->store([['form_id' => 1, 'answers' => ['g1' => 'a@b.example']], ...self::namingG1()]);

		$this->assertTrue($store->answered(1, 'g1', 2));
		$this->assertCount(1, $this->queries);
		$this->assertSame(2, $this->queries[0]['limit']);
	}

	/** A row that names the id but holds no answer never ends the search early: a later page may hold one. */
	public function testRowsThatOnlyNameTheQuestionAreNoAnswer(): void {
		$store = $this->store([...self::namingG1(), ['form_id' => 2, 'answers' => ['g1' => 'other@form.example']]]);

		$this->assertFalse($store->answered(1, 'g1', 2));
		$this->assertSame([2, 2, 1], array_column($this->queries, 'rows'));
		$this->assertFalse($store->answered(1, 'g_', 2), 'a LIKE wildcard in an id is matched as itself');
	}

	public function testANonAsciiIdIsFoundWhereTheDatabaseCannotHoldFourByteText(): void {
		$store = $this->store([['form_id' => 1, 'answers' => ['é-mail' => 'a@b.example']]], false);

		$this->assertTrue($store->answered(1, 'é-mail'));
	}

	/** Such a database is sent escaped text only: a four-byte character would not even reach it. */
	public function testNoFourByteTextIsSentWhereTheDatabaseCannotHoldIt(): void {
		$store = $this->store([['form_id' => 1, 'answers' => ['📧' => 'a@b.example']]], false);

		$this->assertTrue($store->answered(1, '📧'));
		foreach (array_merge(...array_column($this->queries, 'likes')) as $like) {
			$this->assertMatchesRegularExpression('/^[\x00-\x7F]*$/', $like);
		}
	}

	/** Rows written before the database took four-byte text keep their escaped ids. */
	public function testANonAsciiIdIsFoundInRowsWrittenBeforeTheDatabaseTookFourByteText(): void {
		$this->assertTrue($this->store([['form_id' => 1, 'answers' => ['é-mail' => 'a@b.example'], 'escaped' => true]])->answered(1, 'é-mail'));
		$this->assertTrue($this->store([['form_id' => 1, 'answers' => ['é-mail' => 'a@b.example']]])->answered(1, 'é-mail'));
		$this->assertFalse($this->store([['form_id' => 1, 'answers' => ['é-mail' => '']]])->answered(1, 'é-mail'));
	}
}
