import { describe, it, expect } from 'vitest'
import { settleMove, moveTarget, moveItem, movesOf } from '@/utils/questionOrder'

/**
 * One placement for a drop and for the move buttons (#175): a section header takes its questions along, anything
 * else joins the section of what sits right above it. One step passes one neighbour; a section header passes a
 * whole section.
 */

const question = (id, sectionId) => (sectionId ? { id, type: 'text', sectionId } : { id, type: 'text' })
const section = (id) => ({ id, type: 'section' })
const info = (id, sectionId) => ({ ...question(id, sectionId), type: 'descriptor' })

// [q1] [S1: a, b] [q2] [S2: c, info d] [q3]
const form = () => [
	question('q1'),
	section('S1'), question('a', 'S1'), question('b', 'S1'),
	question('q2'),
	section('S2'), question('c', 'S2'), info('d', 'S2'),
	question('q3'),
]

const ids = (list) => list.map(q => q.id)
const sectionOf = (list, id) => list.find(q => q.id === id).sectionId
const move = (list, id, direction) => moveItem(list, id, direction)

describe('utils/questionOrder', () => {
	describe('a question one step', () => {
		it('up inside its section stays in it', () => {
			const order = move(form(), 'b', 'up')
			expect(ids(order)).toEqual(['q1', 'S1', 'b', 'a', 'q2', 'S2', 'c', 'd', 'q3'])
			expect(sectionOf(order, 'b')).toBe('S1')
		})

		it('down inside its section stays in it', () => {
			const order = move(form(), 'a', 'down')
			expect(ids(order)).toEqual(['q1', 'S1', 'b', 'a', 'q2', 'S2', 'c', 'd', 'q3'])
			expect(sectionOf(order, 'a')).toBe('S1')
		})

		it('up past its section header leaves the section', () => {
			const order = move(form(), 'a', 'up')
			expect(ids(order)).toEqual(['q1', 'a', 'S1', 'b', 'q2', 'S2', 'c', 'd', 'q3'])
			expect(sectionOf(order, 'a')).toBeUndefined()
		})

		it('up past a header joins the section above when it lands below one of its questions', () => {
			const order = move(form(), 'c', 'up')
			expect(ids(order)).toEqual(['q1', 'S1', 'a', 'b', 'q2', 'c', 'S2', 'd', 'q3'])
			expect(sectionOf(order, 'c')).toBeUndefined()
			const twice = move(order, 'c', 'up')
			expect(ids(twice)).toEqual(['q1', 'S1', 'a', 'b', 'c', 'q2', 'S2', 'd', 'q3'])
			expect(sectionOf(twice, 'c')).toBe('S1')
		})

		it('down past a section header becomes its first question', () => {
			const order = move(form(), 'q2', 'down')
			expect(ids(order)).toEqual(['q1', 'S1', 'a', 'b', 'S2', 'q2', 'c', 'd', 'q3'])
			expect(sectionOf(order, 'q2')).toBe('S2')
		})

		it('down past a question outside the section leaves it', () => {
			const order = move(form(), 'b', 'down')
			expect(ids(order)).toEqual(['q1', 'S1', 'a', 'q2', 'b', 'S2', 'c', 'd', 'q3'])
			expect(sectionOf(order, 'b')).toBeUndefined()
			// The question it passed now sits right below the section's last question, as after a drop there.
			expect(sectionOf(order, 'q2')).toBeUndefined()
		})

		it('an info block moves like a question', () => {
			const order = move(form(), 'd', 'down')
			expect(ids(order)).toEqual(['q1', 'S1', 'a', 'b', 'q2', 'S2', 'c', 'q3', 'd'])
			expect(sectionOf(order, 'd')).toBeUndefined()
		})
	})

	describe('a section header one step, with its questions', () => {
		it('up past a question', () => {
			const order = move(form(), 'S1', 'up')
			expect(ids(order)).toEqual(['S1', 'a', 'b', 'q1', 'q2', 'S2', 'c', 'd', 'q3'])
			expect(sectionOf(order, 'q1')).toBeUndefined()
		})

		it('down past a question', () => {
			const order = move(form(), 'S2', 'down')
			expect(ids(order)).toEqual(['q1', 'S1', 'a', 'b', 'q2', 'q3', 'S2', 'c', 'd'])
			expect(sectionOf(order, 'q3')).toBeUndefined()
		})

		it('up past a whole other section', () => {
			const list = [section('S1'), question('a', 'S1'), section('S2'), question('c', 'S2'), question('d', 'S2')]
			const order = move(list, 'S2', 'up')
			expect(ids(order)).toEqual(['S2', 'c', 'd', 'S1', 'a'])
			expect(order.map(q => q.sectionId)).toEqual([undefined, 'S2', 'S2', undefined, 'S1'])
		})

		it('down past a whole other section', () => {
			const list = [section('S1'), question('a', 'S1'), section('S2'), question('c', 'S2'), question('d', 'S2'), question('q')]
			const order = move(list, 'S1', 'down')
			expect(ids(order)).toEqual(['S2', 'c', 'd', 'S1', 'a', 'q'])
		})

		it('without questions, past a whole other section', () => {
			const list = [section('S1'), section('S2'), question('c', 'S2')]
			expect(ids(move(list, 'S1', 'down'))).toEqual(['S2', 'c', 'S1'])
			expect(ids(move(list, 'S2', 'up'))).toEqual(['S2', 'c', 'S1'])
		})
	})

	describe('to the top or the bottom', () => {
		it('a question to the top leaves its section', () => {
			const order = move(form(), 'd', 'top')
			expect(ids(order)).toEqual(['d', 'q1', 'S1', 'a', 'b', 'q2', 'S2', 'c', 'q3'])
			expect(sectionOf(order, 'd')).toBeUndefined()
		})

		it('a question to the bottom joins what is last, as a drop there', () => {
			const order = move(form(), 'q1', 'bottom')
			expect(ids(order)).toEqual(['S1', 'a', 'b', 'q2', 'S2', 'c', 'd', 'q3', 'q1'])
			expect(sectionOf(order, 'q1')).toBeUndefined()
			const intoSection = move([question('q'), section('S'), question('a', 'S')], 'q', 'bottom')
			expect(ids(intoSection)).toEqual(['S', 'a', 'q'])
			expect(sectionOf(intoSection, 'q')).toBe('S')
		})

		it('a section goes with its questions', () => {
			expect(ids(move(form(), 'S2', 'top'))).toEqual(['S2', 'c', 'd', 'q1', 'S1', 'a', 'b', 'q2', 'q3'])
			expect(ids(move(form(), 'S1', 'bottom'))).toEqual(['q1', 'q2', 'S2', 'c', 'd', 'q3', 'S1', 'a', 'b'])
		})
	})

	describe('where it cannot go', () => {
		it('the first item cannot go up or to the top, the last not down or to the bottom', () => {
			const list = form()
			expect(moveTarget(list, 0, 'up')).toBe(-1)
			expect(moveTarget(list, 0, 'top')).toBe(-1)
			expect(moveTarget(list, list.length - 1, 'down')).toBe(-1)
			expect(moveTarget(list, list.length - 1, 'bottom')).toBe(-1)
			expect(move(list, 'q1', 'up')).toBeNull()
			expect(move(list, 'q3', 'down')).toBeNull()
		})

		it('a section whose last question is last cannot go down', () => {
			const list = [question('q'), section('S'), question('a', 'S')]
			expect(moveTarget(list, 1, 'down')).toBe(-1)
			expect(moveTarget(list, 1, 'bottom')).toBe(-1)
			expect(moveTarget(list, 1, 'up')).toBe(0)
		})

		it('an unknown item or direction goes nowhere', () => {
			expect(move(form(), 'nope', 'up')).toBeNull()
			expect(moveTarget(form(), 1, 'sideways')).toBe(-1)
		})

		it('movesOf gives up and down per item', () => {
			const moves = movesOf([question('q'), section('S'), question('a', 'S')])
			expect(moves).toEqual({
				q: { up: false, down: true },
				S: { up: true, down: false },
				a: { up: true, down: false },
			})
			expect(movesOf([question('only')])).toEqual({ only: { up: false, down: false } })
		})
	})

	describe('a drop (settleMove), as the editor placed one before the buttons came', () => {
		it('a question takes the section of the header right above it', () => {
			const list = [section('S'), question('q'), question('a', 'S')]
			settleMove(list, 1)
			expect(sectionOf(list, 'q')).toBe('S')
		})

		it('a question takes the section of the question right above it', () => {
			const list = [section('S'), question('a', 'S'), question('q')]
			settleMove(list, 2)
			expect(sectionOf(list, 'q')).toBe('S')
		})

		it('a question below one outside any section, or at the top, leaves its section', () => {
			const list = [question('q', 'S'), section('S'), question('x'), question('r', 'S')]
			settleMove(list, 0)
			settleMove(list, 3)
			expect(sectionOf(list, 'q')).toBeUndefined()
			expect(sectionOf(list, 'r')).toBeUndefined()
		})

		it('a section header gathers its questions right below it, also scattered ones', () => {
			const list = [question('a', 'S'), question('x'), section('S'), question('y'), question('b', 'S')]
			expect(ids(settleMove(list, 2))).toEqual(['x', 'S', 'a', 'b', 'y'])
		})

		it('a drop outside the list changes nothing', () => {
			const list = form()
			expect(settleMove(list, 99)).toBe(list)
		})
	})
})
