import { describe, it, expect } from 'vitest'
import cases from '../../tests/fixtures/form-logic-cases.json'
import { addressQuestion, isRequired, ownAddressQuestion, prefilledAddressQuestion } from '@/utils/respondentEmail'

/**
 * Where the confirmation reads a typed address, and where a signed-in respondent finds their account's address: the
 * same table as the server (tests/Unit/RespondentEmailFieldTest.php).
 */
describe('utils/respondentEmail', () => {
	const id = (question) => (question === null ? null : String(question.id))

	it.each(cases.addressQuestions.map(c => [c.name, c]))('%s', (_, c) => {
		const form = { questions: c.questions }
		expect([id(addressQuestion(form)), id(ownAddressQuestion(form))]).toEqual([c.address, c.own])
	})

	// Only a form that records who answered puts the account's address in its own e-mail question.
	it.each(cases.prefilledQuestions.map(c => [c.name, c]))('%s', (_, c) => {
		expect(id(prefilledAddressQuestion({ settings: c.settings, questions: c.questions }))).toEqual(c.prefilled)
	})

	// Where answers are stored anonymously nobody has to give the generated address.
	it.each(cases.requiredQuestions.map(c => [c.name, c]))('%s', (_, c) => {
		expect(isRequired({ settings: c.settings, questions: [c.question] }, c.question)).toBe(c.required)
	})

	it('only a question can be required', () => {
		expect(isRequired({ settings: { anonymous: false } }, null)).toBe(false)
		expect(isRequired({ settings: { anonymous: false } }, undefined)).toBe(false)
	})
})
