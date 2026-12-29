import { describe, it, expect } from 'vitest'
import { mount } from '@vue/test-utils'
import ProgressBarBlock from '@/components/pagebuilder/blocks/ProgressBarBlock.vue'

const make = (block, props = {}) => mount(ProgressBarBlock, { props: { block, ...props } })

describe('ProgressBarBlock', () => {
	it('uses progress when set', () => {
		const w = make({ settings: { progress: 30, demoProgress: 80 } })
		expect(w.get('.progress-bar').attributes('style')).toContain('width: 30%')
	})

	it('falls back to demoProgress when progress unset', () => {
		const w = make({ settings: { demoProgress: 70 } })
		expect(w.get('.progress-bar').attributes('style')).toContain('width: 70%')
	})

	it('defaults to 50% when neither set', () => {
		const w = make({ settings: {} })
		expect(w.get('.progress-bar').attributes('style')).toContain('width: 50%')
	})

	it('treats progress of 0 as 0% (not fallback)', () => {
		const w = make({ settings: { progress: 0, demoProgress: 90 } })
		expect(w.get('.progress-bar').attributes('style')).toContain('width: 0%')
	})

	it('shows percentage text when showPercentage is set', () => {
		const w = make({ settings: { demoProgress: 42, showPercentage: true } })
		expect(w.get('.progress-text').text()).toBe('42%')
	})

	it('hides percentage text when showPercentage is falsy', () => {
		const w = make({ settings: { demoProgress: 42 } })
		expect(w.find('.progress-text').exists()).toBe(false)
	})

	it('renders the label when set', () => {
		const w = make({ settings: { label: 'Step 1' } })
		expect(w.get('.progress-label').text()).toBe('Step 1')
	})

	it('omits label element when no label', () => {
		const w = make({ settings: {} })
		expect(w.find('.progress-label').exists()).toBe(false)
	})

	it('uses settings color for the bar', () => {
		const w = make({ settings: { color: '#010203' } })
		expect(w.get('.progress-bar').attributes('style')).toContain('background-color: #010203')
	})

	it('falls back to globalStyles.primaryColor', () => {
		const w = make({ settings: {} }, { globalStyles: { primaryColor: '#040506' } })
		expect(w.get('.progress-bar').attributes('style')).toContain('background-color: #040506')
	})

	it('drops its own colour under high contrast, and a colour that is not hex', () => {
		expect(make({ settings: { color: '#ffeb3b' } }, { globalStyles: { plain: true } }).get('.progress-bar').attributes('style')).toContain('background-color: var(--color-primary-element)')
		expect(make({ settings: { color: 'yellow' } }).get('.progress-bar').attributes('style')).toContain('background-color: var(--color-primary-element)')
	})

	it('follows the theme accent when neither the block nor the branding has a colour', () => {
		const w = make({ settings: { showPercentage: true } })
		expect(w.get('.progress-bar').attributes('style')).toContain('background-color: var(--color-primary-element)')
		expect(w.get('.progress-text').attributes('style')).toContain('color: var(--color-primary-element-text)')
	})

	it('writes the percentage in black or white, whichever reads on the bar', () => {
		const yellow = make({ settings: { showPercentage: true, color: '#ffeb3b' } })
		expect(yellow.get('.progress-text').attributes('style')).toContain('color: #000000')
		const navy = make({ settings: { showPercentage: true } }, { globalStyles: { primaryColor: '#1e3a8a' } })
		expect(navy.get('.progress-text').attributes('style')).toContain('color: #ffffff')
	})

	it('keeps a bar that shows its percentage wide enough to hold it', () => {
		// At 0% the label spilled onto the track, white on light grey (1.17:1).
		expect(make({ settings: { showPercentage: true, progress: 0 } }).get('.progress-bar').classes()).toContain('has-percentage')
		expect(make({ settings: { progress: 0 } }).get('.progress-bar').classes()).not.toContain('has-percentage')
	})

	it('applies alignment class (default center)', () => {
		const w = make({ settings: {} })
		expect(w.get('.block-progress-bar').classes()).toContain('align-center')
	})
})
