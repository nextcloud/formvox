<?php

declare(strict_types=1);

namespace OCA\FormVox\Tests\Unit\Support;

use OCP\DB\IResult;
use OCP\DB\QueryBuilder\ICompositeExpression;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\QueryBuilder\IQueryFunction;
use OCP\IDBConnection;

/**
 * Tables as rows in memory, asked as a database would be through Nextcloud's query builder: enough of select, insert,
 * update and delete, with the primary keys insertIgnoreConflict keeps, to run the stores without a server.
 */
trait MemoryDatabase {
	/** @var array<string, list<array<string, mixed>>> */
	protected array $tables = [];
	/** @var array<string, list<string>> the primary key of each table that has one besides an id */
	protected array $primaryKeys = [
		'formvox_keys' => ['form_id', 'kind', 'k'],
		'formvox_counts' => ['form_id', 'qid', 'val'],
	];
	/** @var array<string, int> */
	private array $nextIds = [];

	protected function memoryDb(): IDBConnection {
		$db = $this->createMock(IDBConnection::class);
		$db->method('supports4ByteText')->willReturn(true);
		$db->method('escapeLikeParameter')->willReturnCallback(fn (string $p): string => addcslashes($p, '\\_%'));
		$db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->memoryQuery());
		$db->method('insertIgnoreConflict')->willReturnCallback(function (string $table, array $values): int {
			foreach ($this->tables[$table] ?? [] as $row) {
				if (array_intersect_key($row, array_flip($this->primaryKeys[$table])) == array_intersect_key($values, array_flip($this->primaryKeys[$table]))) {
					return 0;
				}
			}
			$this->insertRow($table, $values);
			return 1;
		});
		return $db;
	}

	/** @param array<string, mixed> $values */
	private function insertRow(string $table, array $values): void {
		if (!isset($this->primaryKeys[$table]) && !isset($values['id'])) {
			$this->nextIds[$table] = ($this->nextIds[$table] ?? 0) + 1;
			$values = ['id' => $this->nextIds[$table]] + $values;
		}
		$this->tables[$table][] = $values;
	}

	private function memoryQuery(): IQueryBuilder {
		$q = ['kind' => null, 'table' => null, 'columns' => [], 'distinct' => false, 'where' => [], 'order' => [], 'limit' => null, 'values' => [], 'set' => []];
		/** @var array<string, callable(array): bool> $tests the expression builder hands out names for its predicates */
		$tests = [];
		$predicate = function (callable $test) use (&$tests): string {
			$key = 'p' . count($tests);
			$tests[$key] = $test;
			return $key;
		};
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturnCallback(fn ($x, $y) => $predicate(fn (array $row): bool => ($row[$x] ?? null) == $y));
		$expr->method('neq')->willReturnCallback(fn ($x, $y) => $predicate(fn (array $row): bool => ($row[$x] ?? null) != $y));
		$expr->method('gt')->willReturnCallback(fn ($x, $y) => $predicate(fn (array $row): bool => ($row[$x] ?? null) > $y));
		$expr->method('isNull')->willReturnCallback(fn ($x) => $predicate(fn (array $row): bool => ($row[$x] ?? null) === null));
		$expr->method('in')->willReturnCallback(fn ($x, $y) => $predicate(fn (array $row): bool => in_array($row[$x] ?? null, (array)$y)));
		$expr->method('like')->willReturnCallback(fn ($x, $y) => $predicate(fn (array $row): bool => self::memoryLike((string)($row[$x] ?? ''), (string)$y)));
		$composites = [];
		$test = function (mixed $part, array $row) use (&$composites, &$tests, &$test): bool {
			if (is_object($part)) {
				foreach ($composites[spl_object_id($part)] as $child) {
					if ($test($child, $row)) {
						return true;
					}
				}
				return false;
			}
			return ($tests[$part])($row);
		};
		$expr->method('orX')->willReturnCallback(function (...$parts) use (&$composites): ICompositeExpression {
			$composite = $this->createMock(ICompositeExpression::class);
			$composites[spl_object_id($composite)] = $parts;
			return $composite;
		});

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnArgument(0);
		$qb->method('getColumnName')->willReturnArgument(0);
		$qb->method('createFunction')->willReturnCallback(function (string $call): IQueryFunction {
			$function = $this->createMock(IQueryFunction::class);
			$function->method('__toString')->willReturn($call);
			return $function;
		});
		$qb->method('select')->willReturnCallback(function (...$columns) use ($qb, &$q) {
			$q['kind'] = 'select';
			$q['columns'] = $columns;
			return $qb;
		});
		$qb->method('selectDistinct')->willReturnCallback(function ($column) use ($qb, &$q) {
			$q['kind'] = 'select';
			$q['columns'] = (array)$column;
			$q['distinct'] = true;
			return $qb;
		});
		$qb->method('from')->willReturnCallback(function ($table) use ($qb, &$q) {
			$q['table'] = $table;
			return $qb;
		});
		foreach (['insert', 'update', 'delete'] as $kind) {
			$qb->method($kind)->willReturnCallback(function ($table) use ($qb, &$q, $kind) {
				$q['kind'] = $kind;
				$q['table'] = $table;
				return $qb;
			});
		}
		$qb->method('values')->willReturnCallback(function (array $values) use ($qb, &$q) {
			$q['values'] = $values;
			return $qb;
		});
		$qb->method('set')->willReturnCallback(function ($column, $value) use ($qb, &$q) {
			$q['set'][$column] = $value;
			return $qb;
		});
		foreach (['where', 'andWhere'] as $method) {
			$qb->method($method)->willReturnCallback(function (...$parts) use ($qb, &$q) {
				array_push($q['where'], ...$parts);
				return $qb;
			});
		}
		foreach (['orderBy', 'addOrderBy'] as $method) {
			$qb->method($method)->willReturnCallback(function ($column) use ($qb, &$q) {
				$q['order'][] = $column;
				return $qb;
			});
		}
		$qb->method('setMaxResults')->willReturnCallback(function ($max) use ($qb, &$q) {
			$q['limit'] = $max;
			return $qb;
		});
		$matching = function () use (&$q, $test): array {
			return array_filter($this->tables[$q['table']] ?? [], function (array $row) use (&$q, $test): bool {
				foreach ($q['where'] as $part) {
					if (!$test($part, $row)) {
						return false;
					}
				}
				return true;
			});
		};
		$qb->method('executeQuery')->willReturnCallback(function () use (&$q, $matching): IResult {
			$rows = array_values($matching());
			if ($q['order'] !== []) {
				usort($rows, function (array $a, array $b) use (&$q): int {
					foreach ($q['order'] as $column) {
						if (($c = ($a[$column] ?? null) <=> ($b[$column] ?? null)) !== 0) {
							return $c;
						}
					}
					return 0;
				});
			}
			$columns = $q['columns'] === ['*'] ? null : $q['columns'];
			$rows = $columns === null ? $rows : array_map(fn (array $row) => array_combine($columns, array_map(fn ($c) => $row[$c] ?? null, $columns)), $rows);
			if ($q['distinct']) {
				$rows = array_values(array_unique($rows, SORT_REGULAR));
			}
			if ($q['limit'] !== null) {
				$rows = array_slice($rows, 0, $q['limit']);
			}
			return $this->memoryResult($rows);
		});
		$qb->method('executeStatement')->willReturnCallback(function () use (&$q, $matching): int {
			if ($q['kind'] === 'insert') {
				$this->insertRow($q['table'], $q['values']);
				return 1;
			}
			$hit = $matching();
			if ($q['kind'] === 'delete') {
				$this->tables[$q['table']] = array_values(array_diff_key($this->tables[$q['table']] ?? [], $hit));
				return count($hit);
			}
			foreach (array_keys($hit) as $i) {
				foreach ($q['set'] as $column => $value) {
					$this->tables[$q['table']][$i][$column] = $value instanceof IQueryFunction ? self::memoryFunction((string)$value, $this->tables[$q['table']][$i]) : $value;
				}
			}
			return count($hit);
		});
		return $qb;
	}

	/** @param list<array<string, mixed>> $rows */
	private function memoryResult(array $rows): IResult {
		$result = $this->createMock(IResult::class);
		$cursor = 0;
		$result->method('fetchAll')->willReturnCallback(fn (int $mode = \PDO::FETCH_ASSOC) => $mode === \PDO::FETCH_COLUMN ? array_map(fn (array $row) => reset($row), $rows) : $rows);
		$result->method('fetch')->willReturnCallback(function () use ($rows, &$cursor) {
			return $rows[$cursor++] ?? false;
		});
		$result->method('fetchOne')->willReturnCallback(function () use ($rows, &$cursor) {
			$row = $rows[$cursor++] ?? null;
			return $row === null ? false : reset($row);
		});
		$result->method('closeCursor')->willReturn(true);
		return $result;
	}

	/** What the stores compute in SQL: a column, plus or minus a number. */
	private static function memoryFunction(string $call, array $row): mixed {
		if (preg_match('/^(\w+)(?: ([+-]) (\d+))?$/', trim($call), $m) !== 1) {
			throw new \LogicException('Not known in memory: ' . $call);
		}
		$value = $row[$m[1]] ?? 0;
		return isset($m[2]) ? ($m[2] === '+' ? $value + (int)$m[3] : $value - (int)$m[3]) : $value;
	}

	/** SQL LIKE with backslash as its escape character, as Nextcloud sets it on every database. */
	private static function memoryLike(string $text, string $pattern): bool {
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
}
