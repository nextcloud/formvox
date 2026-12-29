import { describe, it, expect, afterEach, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import CodeMirror from 'codemirror'
import { loadState } from '@nextcloud/initial-state'
import MarkdownEditor from '@/components/MarkdownEditor.vue'

vi.mock('@nextcloud/initial-state', () => ({ loadState: vi.fn((app, key, fallback) => fallback) }))

/**
 * Characterization tests for MarkdownEditor. It wraps EasyMDE but renders its
 * own NC-style toolbar. Alignment buttons don't touch the markdown — they emit
 * update:align — so those branches are testable without a live CodeMirror.
 */
describe('MarkdownEditor', () => {
	it('renders a toolbar button for every action', () => {
		const wrapper = mount(MarkdownEditor)
		// 11 actions defined in the component, the image button left out while external images are off.
		expect(wrapper.findAll('.md-editor__btn')).toHaveLength(10)
	})

	describe('the image button follows the admin\'s external images switch', () => {
		afterEach(() => loadState.mockImplementation((app, key, fallback) => fallback))
		const imageButton = (wrapper) => wrapper.findAll('.md-editor__btn').find(b => b.attributes('title') === 'Image')
		const switched = (on) => loadState.mockImplementation((app, key, fallback) => key === 'externalImages' ? on : fallback)

		it('is hidden where the page does not say, as outside the editor page', () => {
			expect(imageButton(mount(MarkdownEditor))).toBeUndefined()
			expect(loadState).toHaveBeenCalledWith('formvox', 'externalImages', false)
		})

		it('is hidden with the switch off, also from the keyboard', () => {
			switched(false)
			const wrapper = mount(MarkdownEditor, { attachTo: document.body })
			expect(imageButton(wrapper)).toBeUndefined()
			const keys = Object.keys(wrapper.get('.CodeMirror').element.CodeMirror.getOption('extraKeys') || {})
			expect(keys).not.toContain('Cmd-Alt-I')
			expect(keys).not.toContain('Ctrl-Alt-I')
			wrapper.unmount()
		})

		it('is there with the switch on', () => {
			switched(true)
			const wrapper = mount(MarkdownEditor, { attachTo: document.body })
			expect(imageButton(wrapper)).toBeDefined()
			expect(wrapper.findAll('.md-editor__btn')).toHaveLength(11)
			const keys = Object.keys(wrapper.get('.CodeMirror').element.CodeMirror.getOption('extraKeys') || {})
			expect(keys.some(k => /-Alt-I$/.test(k))).toBe(true)
			wrapper.unmount()
		})
	})

	it('marks the alignment button matching the align prop as active', () => {
		const wrapper = mount(MarkdownEditor, { props: { align: 'center' } })
		const centerBtn = wrapper.findAll('.md-editor__btn').find(b => b.attributes('title') === 'Align center')
		expect(centerBtn.classes()).toContain('active')
		const leftBtn = wrapper.findAll('.md-editor__btn').find(b => b.attributes('title') === 'Align left')
		expect(leftBtn.classes()).not.toContain('active')
	})

	it('emits update:align when an alignment button is clicked (no markdown mutation)', async () => {
		const wrapper = mount(MarkdownEditor, { props: { align: 'left' } })
		const rightBtn = wrapper.findAll('.md-editor__btn').find(b => b.attributes('title') === 'Align right')
		await rightBtn.trigger('click')
		expect(wrapper.emitted('update:align').at(-1)).toEqual(['right'])
		// An alignment click must not emit a model-value change.
		expect(wrapper.emitted('update:model-value')).toBeFalsy()
	})

	it('styles its preview like the form shows the text', async () => {
		const wrapper = mount(MarkdownEditor, { props: { modelValue: '*italic*' }, attachTo: document.body })
		const previewBtn = wrapper.findAll('.md-editor__btn').find(b => b.attributes('title') === 'Toggle preview')
		await previewBtn.trigger('click')
		const preview = wrapper.find('.editor-preview')
		expect(preview.exists()).toBe(true)
		expect(preview.classes()).toContain('fv-markdown')
		wrapper.unmount()
	})

	it('renders a resize handle', () => {
		const wrapper = mount(MarkdownEditor)
		expect(wrapper.find('.md-editor__resize').exists()).toBe(true)
	})

	describe('with the keyboard', () => {
		let wrapper
		afterEach(() => wrapper?.unmount())

		const editor = (props = {}) => {
			wrapper = mount(MarkdownEditor, { props, attachTo: document.body })
			const cm = wrapper.get('.CodeMirror').element.CodeMirror
			return { cm, input: cm.getInputField() }
		}
		/** Presses a key in the text the way a browser does; true when the editor kept the browser from acting. */
		const press = (input, keyCode, mods = {}) => {
			const event = new KeyboardEvent('keydown', { keyCode, bubbles: true, cancelable: true, ...mods })
			input.dispatchEvent(event)
			return event.defaultPrevented
		}
		const TAB = 9
		const CLOSE_BRACKET = 221
		const OPEN_BRACKET = 219
		// Ctrl on Windows and Linux, Cmd on a Mac: the modifier CodeMirror uses on this platform.
		const indentKey = () => (CodeMirror.keyMap.default === CodeMirror.keyMap.macDefault ? { metaKey: true } : { ctrlKey: true })

		it('lets Tab and Shift+Tab move the focus on, without typing a tab', () => {
			const { cm, input } = editor({ modelValue: 'Text' })
			cm.focus()
			cm.setCursor({ line: 0, ch: 0 })
			expect(press(input, TAB)).toBe(false)
			expect(press(input, TAB, { shiftKey: true })).toBe(false)
			expect(cm.getValue()).toBe('Text')
			expect(wrapper.emitted('update:model-value')).toBeFalsy()
		})

		it('lets Tab move on from inside a list too', () => {
			const { cm, input } = editor({ modelValue: '- one\n- two' })
			cm.setCursor({ line: 1, ch: 5 })
			expect(press(input, TAB)).toBe(false)
			expect(press(input, TAB, { shiftKey: true })).toBe(false)
			expect(cm.getValue()).toBe('- one\n- two')
		})

		it('indents a list item with Ctrl+] and takes it back with Ctrl+[ (Cmd on a Mac)', () => {
			const { cm, input } = editor({ modelValue: '- one\n- two' })
			cm.setCursor({ line: 1, ch: 5 })
			expect(press(input, CLOSE_BRACKET, indentKey())).toBe(true)
			expect(cm.getValue()).toBe('- one\n\t- two')
			expect(press(input, OPEN_BRACKET, indentKey())).toBe(true)
			expect(cm.getValue()).toBe('- one\n- two')
		})

		it('still continues a list on Enter', () => {
			const { cm, input } = editor({ modelValue: '- one' })
			cm.setCursor({ line: 0, ch: 5 })
			press(input, 13)
			expect(cm.getValue()).toBe('- one\n- ')
		})

		it('names the text after its label', () => {
			const { input } = editor({ label: 'Description', placeholder: 'Enter description (optional)' })
			expect(input.getAttribute('aria-label')).toBe('Description')
		})

		it('names the text after its placeholder when it has no label', () => {
			const { input } = editor({ placeholder: 'Section description (optional)' })
			expect(input.getAttribute('aria-label')).toBe('Section description (optional)')
		})
	})
})
