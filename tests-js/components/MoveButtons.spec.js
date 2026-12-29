import { describe, it, expect, afterEach, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import MoveButtons from '@/components/MoveButtons.vue'

/**
 * The up and down buttons in an item's header (#175). The card moves in the page after a press, which takes the
 * focus off the button; it goes back to the same button, or to the other one at the top or the bottom.
 */

const mountButtons = (props) => mount(MoveButtons, { props, attachTo: document.body })
const buttons = (wrapper) => wrapper.findAll('[data-stub="NcButton"]')

describe('MoveButtons', () => {
	afterEach(() => {
		vi.restoreAllMocks()
		document.body.innerHTML = ''
	})

	it('names both buttons for screen readers and as a tooltip', () => {
		const [up, down] = buttons(mountButtons({ canMoveUp: true, canMoveDown: true }))
		expect(up.attributes('aria-label')).toBe('Move up')
		expect(up.attributes('title')).toBe('Move up')
		expect(down.attributes('aria-label')).toBe('Move down')
		expect(down.attributes('title')).toBe('Move down')
	})

	it('disables up at the top and down at the bottom', () => {
		const disabled = (wrapper) => wrapper.findAllComponents({ name: 'NcButton' }).map(b => b.vm.$attrs.disabled)
		expect(disabled(mountButtons({ canMoveUp: false, canMoveDown: true }))).toEqual([true, false])
		expect(disabled(mountButtons({ canMoveUp: true, canMoveDown: false }))).toEqual([false, true])
		expect(disabled(mountButtons({ canMoveUp: false, canMoveDown: false }))).toEqual([true, true])
	})

	it('emits the direction', async () => {
		const wrapper = mountButtons({ canMoveUp: true, canMoveDown: true })
		const [up, down] = buttons(wrapper)
		await up.trigger('click')
		await down.trigger('click')
		expect(wrapper.emitted('move')).toEqual([['up'], ['down']])
	})

	it('keeps the focus on the pressed button while it can go further', async () => {
		const focus = vi.spyOn(HTMLElement.prototype, 'focus')
		const wrapper = mountButtons({ canMoveUp: true, canMoveDown: true })
		const [up] = buttons(wrapper)

		await up.trigger('click')
		await wrapper.vm.$nextTick()

		expect(focus.mock.contexts).toEqual([up.element])
	})

	it('hands the focus to the other button once the card reached the end', async () => {
		const focus = vi.spyOn(HTMLElement.prototype, 'focus')
		// The editor answers the move by telling the card it reached the top.
		const wrapper = mountButtons({ canMoveUp: true, canMoveDown: true, onMove: () => wrapper.setProps({ canMoveUp: false }) })
		const [up, down] = buttons(wrapper)

		await up.trigger('click')
		await wrapper.vm.$nextTick()

		expect(focus.mock.contexts).toEqual([down.element])
	})
})
