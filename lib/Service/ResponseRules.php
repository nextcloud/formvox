<?php

declare(strict_types=1);

namespace OCA\FormVox\Service;

/**
 * The one place that decides whether a response may be written now: the share dialog's dates, the response
 * limit, once per person and the capacity of options. The persistence layer applies it under the lock on the
 * freshly read form, so no way in can skip it (H8, Q7); callers may ask earlier for a quick answer.
 * Whether the answers themselves are right is AnswerValidator's job.
 */
class ResponseRules {
	public function __construct(
		private AnswerValidator $answers,
		private IndexService $index,
		private FormLogic $logic = new FormLogic(),
	) {
	}

	/**
	 * @param string|null $participant the account's key on a form that counts per account (FormLogic::countsPerAccount)
	 * @throws ResponseRefusedException|InvalidAnswerException
	 */
	public function assertNew(array $form, array $response, ?string $participant = null): void {
		$settings = $form['settings'] ?? [];
		$this->assertOpen($settings);

		$max = (int)($settings['max_responses'] ?? 0);
		if ($max > 0 && $this->index->getResponseCount($form) >= $max) {
			throw ResponseRefusedException::full((string)($settings['limit_message'] ?? ''));
		}

		if (!($settings['allow_multiple'] ?? false) && $this->answeredBefore($form, $response['respondent'] ?? [], $participant)) {
			throw ResponseRefusedException::alreadyAnswered();
		}

		$this->answers->checkCapacity($form, $response['answers'] ?? []);
	}

	/**
	 * A changed response: the form must still be open, and a newly chosen option must have room;
	 * the response's own earlier choice does not count against it. Erasing an old address alone is always allowed.
	 *
	 * @param array $sent the answers as sent: one sent back as stored is no change, though its check renewed it from Nextcloud
	 * @throws ResponseRefusedException|InvalidAnswerException
	 */
	public function assertChange(array $form, array $old, array $new, array $sent = []): void {
		$before = (array)($old['answers'] ?? []);
		$after = (array)($new['answers'] ?? []);
		foreach (array_intersect_key($sent, $before, $after) as $id => $answer) {
			if (self::same($answer, $before[$id])) {
				$after[$id] = $before[$id];
			}
		}
		// Erasure is a right (GDPR) that outlives the form's dates, and it chooses no option.
		if ($this->onlyErasesOldAddresses($form, $before, $after)) {
			return;
		}
		$this->assertOpen($form['settings'] ?? []);
		$this->answers->checkCapacity($form, $new['answers'] ?? [], $old['answers'] ?? []);
	}

	/** Whether the answers differ only in an answer of a retired e-mail question that is erased now, and in at least one. */
	private function onlyErasesOldAddresses(array $form, array $old, array $new): bool {
		$retired = $this->logic->retired($form);
		$erased = false;
		foreach ($old + $new as $id => $_) {
			$before = $old[$id] ?? null;
			$after = $new[$id] ?? null;
			if (array_key_exists($id, $old) === array_key_exists($id, $new) && self::same($before, $after)) {
				continue;
			}
			if (!isset($retired[$id]) || !self::isEmpty($after)) {
				return false;
			}
			$erased = $erased || !self::isEmpty($before);
		}
		return $erased;
	}

	/** The same answer: an object's parts in any order, a list's in its own. */
	private static function same(mixed $a, mixed $b): bool {
		if (!is_array($a) || !is_array($b)) {
			return $a === $b;
		}
		if (count($a) !== count($b) || array_is_list($a) !== array_is_list($b)) {
			return false;
		}
		foreach ($a as $key => $value) {
			if (!array_key_exists($key, $b) || !self::same($value, $b[$key])) {
				return false;
			}
		}
		return true;
	}

	private static function isEmpty(mixed $answer): bool {
		return $answer === null || $answer === '' || $answer === [];
	}

	/**
	 * The share dialog's opening and closing dates, for submissions, uploads and the form's page alike.
	 *
	 * @throws ResponseRefusedException
	 */
	public function assertOpen(array $settings): void {
		$now = new \DateTimeImmutable();
		if (!empty($settings['share_starts_at']) && ($opens = $this->date($settings['share_starts_at'])) > $now) {
			throw ResponseRefusedException::notYetOpen($opens->format(\DateTimeInterface::ATOM));
		}
		if (!empty($settings['share_expires_at']) && $this->date($settings['share_expires_at']) < $now) {
			throw ResponseRefusedException::closed();
		}
	}

	/**
	 * A date that cannot be read closes the form rather than leaving it open.
	 */
	private function date(mixed $value): \DateTimeImmutable {
		try {
			return new \DateTimeImmutable((string)$value);
		} catch (\Exception) {
			throw ResponseRefusedException::closed();
		}
	}

	/** An anonymous respondent without an account is never recognised: no network or browser counts as a person (#176). */
	private function answeredBefore(array $form, array $respondent, ?string $participant): bool {
		return match ($respondent['type'] ?? null) {
			'anonymous' => $participant !== null && $this->index->hasFingerprint($form, $participant),
			'user' => is_string($respondent['user_id'] ?? null) && $this->index->hasUserResponse($form, $respondent['user_id']),
			default => false,
		};
	}
}
