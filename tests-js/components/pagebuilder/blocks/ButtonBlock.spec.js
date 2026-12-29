import { describe, it, expect } from 'vitest'
import { mount } from '@vue/test-utils'
import ButtonBlock from '@/components/pagebuilder/blocks/ButtonBlock.vue'
import { contrastBetween } from '@/utils/contrast.js'

const make = (block, props = {}) => mount(ButtonBlock, { props: { block, ...props } })

describe('ButtonBlock', () => {
	it('renders the settings text', () => {
		const w = make({ settings: { text: 'Go now' } })
		expect(w.get('a.button-link').text()).toBe('Go now')
	})

	it('falls back to "Button" label when no text', () => {
		const w = make({ settings: {} })
		expect(w.get('a.button-link').text()).toBe('Button')
	})

	it('normalizes a bare URL to https:// (non-edit mode)', () => {
		const w = make({ settings: { url: 'example.com' } })
		expect(w.get('a').attributes('href')).toBe('https://example.com')
	})

	it('keeps an already-qualified URL as-is', () => {
		const w = make({ settings: { url: 'mailto:a@b.com' } })
		expect(w.get('a').attributes('href')).toBe('mailto:a@b.com')
	})

	it('uses # for an empty URL', () => {
		const w = make({ settings: {} })
		expect(w.get('a').attributes('href')).toBe('#')
	})

	it('has no href in edit mode', () => {
		const w = make({ settings: { url: 'example.com' } }, { editMode: true })
		expect(w.get('a').attributes('href')).toBeUndefined()
	})

	it('applies the alignment class from block.alignment', () => {
		const w = make({ alignment: 'right', settings: {} })
		expect(w.get('.block-button').classes()).toContain('align-right')
	})

	it('defaults alignment to center', () => {
		const w = make({ settings: {} })
		expect(w.get('.block-button').classes()).toContain('align-center')
	})

	it('target is _blank when newTab is set', () => {
		const w = make({ settings: { newTab: true } })
		expect(w.get('a').attributes('target')).toBe('_blank')
	})

	it('target is _self by default', () => {
		const w = make({ settings: {} })
		expect(w.get('a').attributes('target')).toBe('_self')
	})

	it('uses settings background color in the inline style', () => {
		const w = make({ settings: { backgroundColor: '#ff0000' } })
		expect(w.get('a').attributes('style')).toContain('background-color: #ff0000')
	})

	it('falls back to globalStyles.primaryColor for background', () => {
		const w = make({ settings: {} }, { globalStyles: { primaryColor: '#010203' } })
		expect(w.get('a').attributes('style')).toContain('background-color: #010203')
	})

	it('follows the theme accent when neither the block nor the branding has a colour', () => {
		const style = make({ settings: {} }).get('a').attributes('style')
		expect(style).toContain('background-color: var(--color-primary-element)')
		expect(style).toContain('color: var(--color-primary-element-text)')
		expect(style).not.toContain('#0082c9')
	})

	it('keeps a chosen text colour that reads on the button', () => {
		const w = make({ settings: { backgroundColor: '#00679e', textColor: '#ffffff' } })
		expect(w.get('a').attributes('style')).toMatch(/(^|; )color: #ffffff/)
	})

	it('replaces text that does not read on the button with black or white', () => {
		// White measured 1.2:1 on this yellow, and 4.17:1 on the default blue.
		const yellow = make({ settings: { backgroundColor: '#ffeb3b', textColor: '#ffffff' } })
		expect(yellow.get('a').attributes('style')).toMatch(/(^|; )color: #000000/)
		const blue = make({ settings: {} }, { globalStyles: { primaryColor: '#0082c9' } })
		expect(blue.get('a').attributes('style')).toMatch(/(^|; )color: #000000/)
	})

	it('checks a chosen text colour against the theme accent it falls back to', () => {
		// White on the dark high-contrast accent measured 2.51:1.
		const style = make({ settings: { textColor: '#ffffff' } }, { globalStyles: { themeAccent: '#27abff' } }).get('a').attributes('style')
		expect(style).toContain('background-color: var(--color-primary-element)')
		const color = style.match(/(?:^|; )color: (#[0-9a-f]{6})/)[1]
		expect(contrastBetween(color, '#27abff')).toBeGreaterThanOrEqual(4.5)
	})

	it('drops its own colours under high contrast, and colours that are not hex', () => {
		for (const globalStyles of [{ plain: true }, {}]) {
			const settings = globalStyles.plain ? { backgroundColor: '#ffeb3b', textColor: '#000000' } : { backgroundColor: 'yellow', textColor: 'black' }
			const style = make({ settings }, { globalStyles }).get('a').attributes('style')
			expect(style).toContain('background-color: var(--color-primary-element)')
			expect(style).toContain('color: var(--color-primary-element-text)')
		}
	})

	it('gives a fill that matches the page an edge in the page text colour', () => {
		// In the light theme the accent and the page behind the blocks are both #00679e.
		const style = make({ settings: {} }, { globalStyles: { themeAccent: '#00679e', page: '#00679e' } }).get('a').attributes('style')
		expect(style).toContain('border-color: #ffffff')
		expect(make({ settings: {} }, { globalStyles: { themeAccent: '#00679e', page: '#ffffff' } }).get('a').attributes('style')).toContain('border-color: var(--color-primary-element)')
	})
})
