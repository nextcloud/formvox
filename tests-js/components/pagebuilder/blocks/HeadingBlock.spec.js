import { describe, it, expect } from 'vitest'
import { mount } from '@vue/test-utils'
import HeadingBlock from '@/components/pagebuilder/blocks/HeadingBlock.vue'
import { contrastBetween } from '@/utils/contrast.js'

const make = (block, props = {}) => mount(HeadingBlock, { props: { block, ...props } })

describe('HeadingBlock', () => {
	it('renders the heading text using the configured tag', () => {
		const w = make({ settings: { level: 'h3', text: 'Hello' } })
		const h = w.get('h3')
		expect(h.text()).toBe('Hello')
	})

	it('draws only a heading, whatever level the branding names (secu#8)', () => {
		for (const level of ['img', 'script', 'iframe', 'a']) {
			const w = make({ settings: { level, text: 'X' } })
			expect(w.find('h1').exists()).toBe(true)
			expect(w.find(level).exists()).toBe(false)
		}
	})

	it('defaults to an h1 tag', () => {
		const w = make({ settings: { text: 'X' } })
		expect(w.find('h1').exists()).toBe(true)
	})

	it('shows placeholder "Heading" in edit mode when text is empty', () => {
		const w = make({ settings: {} }, { editMode: true })
		expect(w.text()).toContain('Heading')
	})

	it('renders empty text (not the placeholder) when not in edit mode', () => {
		const w = make({ settings: {} })
		expect(w.get('h1').text()).toBe('')
	})

	it('applies a color style when set', () => {
		const w = make({ settings: { text: 'X', color: '#090909' } })
		expect(w.get('h1').attributes('style')).toContain('color: #090909')
	})

	it("keeps the owner's colour where it reads on the page", () => {
		const w = make({ settings: { text: 'X', color: '#1d3557' } }, { globalStyles: { page: '#f0f0f0' } })
		expect(w.get('h1').attributes('style')).toContain('color: #1d3557')
	})

	it("shades the owner's colour that does not read on the page", () => {
		// #1d3557 on the theme's blue page measured 2.02:1.
		const w = make({ settings: { text: 'X', color: '#1d3557' } }, { globalStyles: { page: '#00679e' } })
		const color = w.get('h1').attributes('style').match(/color: (#[0-9a-f]{6})/)[1]
		expect(color).not.toBe('#1d3557')
		expect(contrastBetween(color, '#00679e')).toBeGreaterThanOrEqual(4.5)
	})

	it('drops its colour under high contrast, and a colour that is not hex', () => {
		expect(make({ settings: { text: 'X', color: '#1d3557' } }, { globalStyles: { plain: true, page: '#ffffff' } }).get('h1').attributes('style')).toBeUndefined()
		expect(make({ settings: { text: 'X', color: 'navy' } }).get('h1').attributes('style')).toBeUndefined()
	})

	it('has no color style when color is not set', () => {
		const w = make({ settings: { text: 'X' } })
		const style = w.get('h1').attributes('style')
		expect(style === undefined || !style.includes('color')).toBe(true)
	})

	it('applies alignment class', () => {
		const w = make({ alignment: 'right', settings: { text: 'X' } })
		expect(w.get('.block-heading').classes()).toContain('align-right')
	})
})
