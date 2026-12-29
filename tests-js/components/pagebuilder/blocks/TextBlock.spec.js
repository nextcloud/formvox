import { describe, it, expect } from 'vitest'
import { mount } from '@vue/test-utils'
import TextBlock from '@/components/pagebuilder/blocks/TextBlock.vue'
import { contrastBetween } from '@/utils/contrast.js'

const make = (block, props = {}) => mount(TextBlock, { props: { block, ...props } })

describe('TextBlock', () => {
	it('renders the content text', () => {
		const w = make({ settings: { content: 'Hello world' } })
		expect(w.get('p').text()).toBe('Hello world')
	})

	it('shows placeholder in edit mode when content empty', () => {
		const w = make({ settings: {} }, { editMode: true })
		expect(w.get('.placeholder').text()).toContain('Enter text')
	})

	it('renders no paragraph when empty and not in edit mode', () => {
		const w = make({ settings: {} })
		expect(w.find('p').exists()).toBe(false)
	})

	it('applies a color style when set', () => {
		const w = make({ settings: { content: 'x', color: '#070809' } })
		expect(w.get('p').attributes('style')).toContain('color: #070809')
	})

	it("shades the owner's colour that does not read on the page, and drops it under high contrast", () => {
		// #333333 on the theme's blue page measured 2.07:1.
		const color = make({ settings: { content: 'x', color: '#333333' } }, { globalStyles: { page: '#00679e' } }).get('p').attributes('style').match(/color: (#[0-9a-f]{6})/)[1]
		expect(contrastBetween(color, '#00679e')).toBeGreaterThanOrEqual(4.5)
		expect(make({ settings: { content: 'x', color: '#333333' } }, { globalStyles: { plain: true, page: '#00679e' } }).get('p').attributes('style')).toBeUndefined()
	})

	it('defaults alignment to left', () => {
		const w = make({ settings: { content: 'x' } })
		expect(w.get('.block-text').classes()).toContain('align-left')
	})

	it('applies configured alignment', () => {
		const w = make({ alignment: 'right', settings: { content: 'x' } })
		expect(w.get('.block-text').classes()).toContain('align-right')
	})
})
