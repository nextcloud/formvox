import { describe, it, expect, beforeAll, afterAll, afterEach } from 'vitest'
import { mount } from '@vue/test-utils'
import { compileString } from 'sass'
import fs from 'node:fs'
import { fileURLToPath } from 'node:url'
import path from 'node:path'
import FormCard from '@/components/FormCard.vue'

const href = '/apps/formvox/edit/42'

/**
 * Characterization tests for FormCard — renders a form summary card that links
 * to the form and emits delete. Colour + badge are derived from form.template;
 * description is truncated to 60 chars; the date is formatted via toLocaleDateString.
 */
describe('FormCard', () => {
	const baseForm = {
		title: 'My Form',
		description: 'A short description',
		responseCount: 5,
		modifiedAt: '2024-01-02T00:00:00Z',
		template: 'survey',
	}

	it('renders the form title', () => {
		const wrapper = mount(FormCard, { props: { href, form: baseForm } })
		expect(wrapper.get('.form-card__title').text()).toBe('My Form')
	})

	it('renders the description and response count', () => {
		const wrapper = mount(FormCard, { props: { href, form: baseForm } })
		expect(wrapper.get('.form-card__description').text()).toBe('A short description')
		expect(wrapper.get('.form-card__responses').text()).toContain('5')
	})

	it('renders a badge label for a known template', () => {
		const wrapper = mount(FormCard, { props: { href, form: baseForm } })
		expect(wrapper.get('.form-card__badge').text()).toBe('Survey')
	})

	it('renders no badge for an unknown / missing template', () => {
		const wrapper = mount(FormCard, { props: { href, form: { ...baseForm, template: undefined } } })
		expect(wrapper.find('.form-card__badge').exists()).toBe(false)
	})

	it('renders no badge for a template without a label (blank)', () => {
		const wrapper = mount(FormCard, { props: { href, form: { ...baseForm, template: 'blank' } } })
		expect(wrapper.find('.form-card__badge').exists()).toBe(false)
	})

	it('sets the card colour from the template', () => {
		const wrapper = mount(FormCard, { props: { href, form: baseForm } })
		expect(wrapper.get('.form-card').attributes('style')).toContain('#9C27B0')
	})

	it('falls back to the default colour for an unknown template', () => {
		const wrapper = mount(FormCard, { props: { href, form: { ...baseForm, template: 'nope' } } })
		expect(wrapper.get('.form-card').attributes('style')).toContain('#0082c9')
	})

	it('truncates a long description to 60 chars + ellipsis', () => {
		const long = 'x'.repeat(100)
		const wrapper = mount(FormCard, { props: { href, form: { ...baseForm, description: long } } })
		const shown = wrapper.get('.form-card__description').text()
		expect(shown).toBe('x'.repeat(60) + '...')
	})

	it('omits the description element when there is none', () => {
		const wrapper = mount(FormCard, { props: { href, form: { ...baseForm, description: '' } } })
		expect(wrapper.find('.form-card__description').exists()).toBe(false)
	})

	it('is a link to the form, named after it', () => {
		const wrapper = mount(FormCard, { props: { href, form: baseForm } })
		const link = wrapper.get('.form-card__title a.form-card__link')
		expect(link.attributes('href')).toBe(href)
		expect(link.text()).toBe('My Form')
	})

	it('names a form without a title', () => {
		const wrapper = mount(FormCard, { props: { href, form: { ...baseForm, title: '' } } })
		expect(wrapper.get('a.form-card__link').text()).toBe('Untitled form')
	})

	it('emits delete when the delete action button emits click', async () => {
		const wrapper = mount(FormCard, { props: { href, form: baseForm } })
		await wrapper.getComponent({ name: 'NcActionButton' }).vm.$emit('click')
		expect(wrapper.emitted('delete')).toHaveLength(1)
	})

	it('keeps Delete out of the link, so it never opens the form', () => {
		const wrapper = mount(FormCard, { props: { href, form: baseForm } })
		const del = wrapper.getComponent({ name: 'NcActionButton' }).element
		expect(del.closest('a')).toBeNull()
		expect(wrapper.get('a.form-card__link').element.querySelector('button, a, [data-stub]')).toBeNull()
	})

	it('renders an empty date when modifiedAt is missing', () => {
		const wrapper = mount(FormCard, { props: { href, form: { ...baseForm, modifiedAt: null } } })
		expect(wrapper.get('.form-card__date').text()).toBe('')
	})

	it('hides delete when Nextcloud does not allow deleting the form', () => {
		const wrapper = mount(FormCard, { props: { href, form: { ...baseForm, canDelete: false } } })
		expect(wrapper.find('.form-card__actions').exists()).toBe(false)
	})

	it('shows delete by default', () => {
		const wrapper = mount(FormCard, { props: { href, form: baseForm } })
		expect(wrapper.find('.form-card__actions').exists()).toBe(true)
	})
})

// The card's own styles, compiled; happy-dom matches :has() and :focus-visible but leaves :has() out of computed styles.
const SCSS = fs.readFileSync(path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../src/components/FormCard.vue'), 'utf8')
	.match(/<style scoped lang="scss">([\s\S]*?)<\/style>/)[1]

const MAIN_TEXT = 'rgb(1, 2, 3)'

describe('FormCard by keyboard', () => {
	let style
	let rules
	let wrapper
	beforeAll(() => {
		style = document.createElement('style')
		// happy-dom splits a shorthand that holds var() wrongly, so the theme colour gets a stand-in.
		style.textContent = compileString(SCSS).css.replaceAll('var(--color-main-text)', MAIN_TEXT)
		document.head.appendChild(style)
		// Top-level rules only: the reduced-motion block just drops the movement.
		rules = [...style.sheet.cssRules].filter(rule => rule.selectorText).flatMap(rule => rule.selectorText.split(',')
			.map(selector => selector.trim().match(/^(.*?)(::after)?$/))
			.map(([, base, pseudo]) => ({ base, pseudo: pseudo || null, style: rule.style })))
	})
	afterAll(() => style.remove())
	afterEach(() => wrapper?.unmount())

	/** What the card's rules set on an element now; in this sheet a later rule is also the more specific one. */
	const declared = (el, property, pseudo = null) => rules
		.filter(rule => rule.pseudo === pseudo && el.matches(rule.base))
		.map(rule => rule.style.getPropertyValue(property))
		.filter(Boolean)
		.pop() || ''

	const card = () => {
		wrapper = mount(FormCard, { props: { href, form: { title: 'My Form', responseCount: 0 } }, attachTo: document.body })
		const deleteButton = wrapper.get('.form-card__actions [data-stub=NcActionButton]').element
		// Stands in for the button NcActions renders.
		deleteButton.tabIndex = 0
		return { root: wrapper.get('.form-card').element, link: wrapper.get('a.form-card__link').element, actions: wrapper.get('.form-card__actions').element, deleteButton }
	}

	it('stretches the link over the whole card, under Delete', () => {
		const { root, link, actions } = card()
		expect(declared(root, 'position')).toBe('relative')
		expect(declared(link, 'position', '::after')).toBe('absolute')
		expect(declared(link, 'content', '::after')).not.toBe('')
		expect(declared(link, 'inset', '::after') || declared(link, 'top', '::after')).toMatch(/^0(px)?( 0(px)?)*$/)
		expect(Number(declared(actions, 'z-index'))).toBeGreaterThan(0)
	})

	it('rings the card while its link has the keyboard focus, and only then', () => {
		const { root, link, deleteButton } = card()
		expect(declared(root, 'outline-style')).toBe('')
		link.focus()
		expect([declared(root, 'outline-width'), declared(root, 'outline-style'), declared(root, 'outline-color'), declared(root, 'outline-offset')]).toEqual(['2px', 'solid', MAIN_TEXT, '2px'])
		expect(declared(link, 'outline-style')).toBe('none')
		deleteButton.focus()
		expect(declared(root, 'outline-style')).toBe('')
	})

	it('keeps a long title clear of Delete, and only where the card has one', () => {
		const { root } = card()
		expect(declared(root.querySelector('.form-card__title'), 'margin-right')).toMatch(/clickable-area/)
		wrapper.unmount()
		wrapper = mount(FormCard, { props: { href, form: { title: 'My Form', responseCount: 0, canDelete: false } }, attachTo: document.body })
		expect(declared(wrapper.get('.form-card__title').element, 'margin-right')).not.toMatch(/clickable-area/)
	})

	it('shows Delete while the keyboard is on the card or on Delete, else only on hover', () => {
		const { link, actions, deleteButton } = card()
		expect(declared(actions, 'opacity')).toBe('0')
		link.focus()
		expect(declared(actions, 'opacity')).toBe('1')
		deleteButton.focus()
		expect(declared(actions, 'opacity')).toBe('1')
		deleteButton.blur()
		expect(declared(actions, 'opacity')).toBe('0')
	})
})

// The overview loads css/main.css next to the card's own styles.
const MAIN_CSS = fs.readFileSync(path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../css/main.css'), 'utf8')

describe('FormCard in the overview', () => {
	let style
	let wrapper
	beforeAll(() => {
		style = document.createElement('style')
		style.textContent = MAIN_CSS + compileString(SCSS).css
		document.head.appendChild(style)
	})
	afterAll(() => style.remove())
	afterEach(() => wrapper?.unmount())

	it('runs the coloured band across the whole top of the card', () => {
		wrapper = mount(FormCard, { props: { href, form: { title: 'My Form', responseCount: 0, template: 'survey' } }, attachTo: document.body })
		const card = getComputedStyle(wrapper.get('.form-card').element)
		// Padding round the card, or children held to their own width, would make the band a strip.
		expect(['0px', '']).toContain(card.paddingTop)
		expect(['0px', '']).toContain(card.paddingLeft)
		expect(['normal', 'stretch', '']).toContain(card.alignItems)
		expect(['normal', '0px', '']).toContain(card.rowGap)
		expect(wrapper.get('.form-card__header').element.previousElementSibling).toBeNull()
	})
})
