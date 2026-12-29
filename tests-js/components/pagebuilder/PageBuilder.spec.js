import { describe, it, expect, afterEach, beforeAll, afterAll, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import { compileString } from 'sass'
import fs from 'node:fs'
import { fileURLToPath } from 'node:url'
import path from 'node:path'
import PageBuilder from '@/components/pagebuilder/PageBuilder.vue'
import { blackOrWhite, contrastBetween } from '@/utils/contrast.js'

/**
 * PageBuilder is exercised in `embedded` mode so save operations emit
 * `update:branding` instead of hitting axios — this lets us characterize
 * block add / remove / reorder and settings mutation without a network stub.
 */
const baseBranding = () => ({
	layout: { header: [], footer: [], thankYou: [] },
	globalStyles: { primaryColor: '#0082c9', backgroundColor: '#ffffff' },
})

const make = (branding = baseBranding(), props = {}) =>
	mount(PageBuilder, { props: { initialBranding: branding, embedded: true, ...props } })

const lastBranding = (w) => w.emitted('update:branding').at(-1)[0]

describe('PageBuilder', () => {
	it('mounts and shows the header title', () => {
		const w = make()
		expect(w.text()).toContain('Page builder')
	})

	it('starts on the header zone with an empty-zone message', () => {
		const w = make()
		expect(w.vm.activeZone).toBe('header')
		expect(w.text()).toContain('No blocks yet')
	})

	it('addBlock appends a block to the current zone and selects it', async () => {
		const w = make()
		w.vm.addBlock('heading')
		await w.vm.$nextTick()
		expect(w.vm.currentBlocks).toHaveLength(1)
		expect(w.vm.currentBlocks[0].type).toBe('heading')
		expect(w.vm.selectedBlockId).toBe(w.vm.currentBlocks[0].id)
	})

	it('addBlock emits update:branding with the new block (embedded)', async () => {
		const w = make()
		w.vm.addBlock('text')
		await w.vm.$nextTick()
		const b = lastBranding(w)
		expect(b.layout.header).toHaveLength(1)
		expect(b.layout.header[0].type).toBe('text')
	})

	it('addBlock uses type-specific default settings', () => {
		const w = make()
		w.vm.addBlock('button')
		const block = w.vm.currentBlocks[0]
		expect(block.settings).toEqual({ text: 'Click here', url: '', newTab: false })
		expect(block.alignment).toBe('center')
	})

	it('deleteBlock removes the block and clears selection', async () => {
		const w = make()
		w.vm.addBlock('text')
		const id = w.vm.currentBlocks[0].id
		w.vm.deleteBlock(id)
		await w.vm.$nextTick()
		expect(w.vm.currentBlocks).toHaveLength(0)
		expect(w.vm.selectedBlockId).toBeNull()
	})

	it('deleteBlock emits an update:branding without the removed block', async () => {
		const w = make()
		w.vm.addBlock('text')
		const id = w.vm.currentBlocks[0].id
		w.vm.deleteBlock(id)
		await w.vm.$nextTick()
		expect(lastBranding(w).layout.header).toHaveLength(0)
	})

	it('deleteBlock keeps other blocks and does not clear an unrelated selection', () => {
		const w = make()
		w.vm.addBlock('text')
		w.vm.addBlock('heading')
		const first = w.vm.currentBlocks[0].id
		const second = w.vm.currentBlocks[1].id
		w.vm.selectBlock(second)
		w.vm.deleteBlock(first)
		expect(w.vm.currentBlocks).toHaveLength(1)
		expect(w.vm.currentBlocks[0].id).toBe(second)
		expect(w.vm.selectedBlockId).toBe(second)
	})

	it('reorder via currentBlocks setter emits new order', async () => {
		const w = make()
		w.vm.addBlock('text')
		w.vm.addBlock('heading')
		const [a, b] = w.vm.currentBlocks
		w.vm.currentBlocks = [b, a]
		w.vm.onDragEnd()
		await w.vm.$nextTick()
		const order = lastBranding(w).layout.header.map(x => x.type)
		expect(order).toEqual(['heading', 'text'])
	})

	it('puts no text in the drag of a block (#175)', () => {
		const w = make()
		const dataTransfer = { setData: vi.fn() }
		w.findComponent({ name: 'draggable' }).vm._sortable.options.setData(dataTransfer, { textContent: 'Heading text' })
		expect(dataTransfer.setData.mock.calls).toEqual([['Text', '']])
	})

	it('selectedBlock resolves the selected block object', () => {
		const w = make()
		w.vm.addBlock('text')
		const id = w.vm.currentBlocks[0].id
		w.vm.selectBlock(id)
		expect(w.vm.selectedBlock.id).toBe(id)
	})

	it('selectedBlock is null when nothing selected', () => {
		const w = make()
		expect(w.vm.selectedBlock).toBeNull()
	})

	it('updateBlockAlignment mutates the selected block alignment', async () => {
		const w = make()
		w.vm.addBlock('text')
		w.vm.selectBlock(w.vm.currentBlocks[0].id)
		w.vm.updateBlockAlignment('right')
		await w.vm.$nextTick()
		expect(w.vm.selectedBlock.alignment).toBe('right')
	})

	it('updateBlock replaces a block by id', async () => {
		const w = make()
		w.vm.addBlock('image')
		const original = w.vm.currentBlocks[0]
		const updated = { ...original, settings: { ...original.settings, imageUrl: '/new.png' } }
		w.vm.updateBlock(updated)
		await w.vm.$nextTick()
		expect(w.vm.currentBlocks[0].settings.imageUrl).toBe('/new.png')
	})

	it('switching zones changes currentBlocks', async () => {
		const w = make()
		w.vm.addBlock('text') // header
		w.vm.activeZone = 'footer'
		await w.vm.$nextTick()
		expect(w.vm.currentBlocks).toHaveLength(0)
	})

	it('normalizes null text settings to empty strings on load (#134)', () => {
		const branding = {
			layout: { header: [{ id: '1', type: 'heading', settings: { text: null, level: 'h1' } }], footer: [], thankYou: [] },
			globalStyles: { primaryColor: '#000', backgroundColor: '#fff' },
		}
		const w = make(branding)
		expect(w.vm.layout.header[0].settings.text).toBe('')
	})

	it('getSocialLinkUrl returns the stored url for a platform', () => {
		const w = make()
		w.vm.addBlock('socialLinks')
		w.vm.selectBlock(w.vm.currentBlocks[0].id)
		w.vm.setSocialLinkUrl('facebook', 'facebook.com/x')
		expect(w.vm.getSocialLinkUrl('facebook')).toBe('facebook.com/x')
	})

	it('getSocialLinkUrl returns empty string for an unset platform', () => {
		const w = make()
		w.vm.addBlock('socialLinks')
		w.vm.selectBlock(w.vm.currentBlocks[0].id)
		expect(w.vm.getSocialLinkUrl('twitter')).toBe('')
	})

	it('setSocialLinkUrl updates an existing platform link', () => {
		const w = make()
		w.vm.addBlock('socialLinks')
		w.vm.selectBlock(w.vm.currentBlocks[0].id)
		w.vm.setSocialLinkUrl('facebook', 'a.com')
		w.vm.setSocialLinkUrl('facebook', 'b.com')
		const links = w.vm.selectedBlock.settings.links
		expect(links).toHaveLength(1)
		expect(links[0].url).toBe('b.com')
	})

	it('applyTheme sets primary and background colors', () => {
		const w = make()
		w.vm.applyTheme({ primaryColor: '#111111', backgroundColor: '#222222' })
		expect(w.vm.globalStyles.primaryColor).toBe('#111111')
		expect(w.vm.globalStyles.backgroundColor).toBe('#222222')
	})

	it('isActivePreset matches the current styles case-insensitively', () => {
		const w = make()
		w.vm.globalStyles.primaryColor = '#AABBCC'
		w.vm.globalStyles.backgroundColor = '#FFFFFF'
		expect(w.vm.isActivePreset({ primaryColor: '#aabbcc', backgroundColor: '#ffffff' })).toBe(true)
		expect(w.vm.isActivePreset({ primaryColor: '#000000', backgroundColor: '#ffffff' })).toBe(false)
	})

	it("gives the Nextcloud preset Nextcloud's own primary colour, on which white text reads", async () => {
		const w = make({ layout: { header: [], footer: [], thankYou: [] }, globalStyles: { fontFamily: 'default' } })
		w.vm.activeZone = 'styles'
		await w.vm.$nextTick()
		const preset = w.findAll('.theme-preset').find((b) => b.text() === 'Nextcloud')
		preset.trigger('click')
		expect(w.vm.globalStyles.primaryColor).toBe('#00679e')
		expect(w.vm.globalStyles.backgroundColor).toBe('#ffffff')
		expect(blackOrWhite('#00679e')).toBe('#ffffff')
		expect(contrastBetween('#ffffff', '#00679e')).toBeGreaterThanOrEqual(6)
	})

	it('keeps the colour a form stored from the old Nextcloud preset', async () => {
		const w = make()
		w.vm.activeZone = 'styles'
		await w.vm.$nextTick()
		expect(w.vm.globalStyles.primaryColor).toBe('#0082c9')
		const nextcloud = w.findAll('.theme-preset').find((b) => b.text() === 'Nextcloud')
		expect(nextcloud.classes()).not.toContain('active')
		expect(w.emitted('update:branding')).toBeUndefined()
	})

	it("gives the Nextcloud dark preset the primary colour of Nextcloud's dark theme", async () => {
		const w = make({ layout: { header: [], footer: [], thankYou: [] }, globalStyles: { fontFamily: 'default' } })
		w.vm.activeZone = 'styles'
		await w.vm.$nextTick()
		w.findAll('.theme-preset').find((b) => b.text() === 'Nextcloud dark').trigger('click')
		expect(w.vm.globalStyles.primaryColor).toBe('#0091f2')
		expect(w.vm.globalStyles.backgroundColor).toBe('#171717')
		expect(contrastBetween(blackOrWhite('#0091f2'), '#0091f2')).toBeGreaterThanOrEqual(6)
		expect(contrastBetween('#0091f2', '#171717')).toBeGreaterThanOrEqual(3)
	})

	describe('the preview draws what visitors see', () => {
		const tokensOf = (w) => w.find('.preview-container').attributes('style') || ''
		const token = (w, name) => new RegExp(`${name}: (#[0-9a-f]+|light|dark)`).exec(tokensOf(w))?.[1]

		it('derives the card text from the background, also when the app theme is the other way round', async () => {
			const w = make({ layout: { header: [], footer: [], thankYou: [] }, globalStyles: { primaryColor: '#818cf8', backgroundColor: '#1e1e2e' } })
			expect(token(w, '--formvox-bg-primary')).toBe('#1e1e2e')
			expect(contrastBetween(token(w, '--formvox-text-primary'), '#1e1e2e')).toBeGreaterThanOrEqual(4.5)
			expect(contrastBetween(token(w, '--formvox-page-text'), token(w, '--formvox-page-bg'))).toBeGreaterThanOrEqual(4.5)
		})

		it('gives the Submit button readable text on any accent', () => {
			const w = make({ layout: { header: [], footer: [], thankYou: [] }, globalStyles: { primaryColor: '#ffeb3b', backgroundColor: '#ffffff' } })
			expect(token(w, '--formvox-accent')).toBe('#ffeb3b')
			expect(token(w, '--formvox-accent-text')).toBe('#000000')
			expect(w.find('.form-button').attributes('style')).toBeUndefined()
		})

		it('follows a changed colour', async () => {
			const w = make()
			w.vm.globalStyles.backgroundColor = '#abcdef'
			await w.vm.$nextTick()
			expect(token(w, '--formvox-bg-primary')).toBe('#abcdef')
		})

		it("checks a header block's own colour against the preview's page, as the public page does", async () => {
			const header = [{ id: 'h', type: 'heading', settings: { level: 'h2', text: 'Welcome', color: '#ffffff' } }]
			const w = make({ layout: { header, footer: [], thankYou: [] }, globalStyles: { backgroundColor: '#ffffff' } })
			const page = token(w, '--formvox-page-bg')
			const color = w.get('.preview-container h2').attributes('style').match(/color: (#[0-9a-f]{6})/)[1]
			expect(contrastBetween(color, page)).toBeGreaterThanOrEqual(4.5)
			expect(w.vm.globalStyles).not.toHaveProperty('page')
		})

		it("checks a block's own colour in the block list against the editor's card", async () => {
			// #333333 on the dark editor card measured 1.42:1.
			document.body.style.setProperty('--color-main-background', '#171717')
			document.body.style.setProperty('--color-primary-element', '#0091f2')
			const header = [{ id: 't', type: 'text', settings: { content: 'Own colour text', color: '#333333' } }]
			const w = make({ layout: { header, footer: [], thankYou: [] }, globalStyles: { fontFamily: 'default' } })
			await w.vm.$nextTick()
			const color = w.get('.blocks-list .block-text p').attributes('style').match(/color: (#[0-9a-f]{6})/)[1]
			expect(contrastBetween(color, '#171717')).toBeGreaterThanOrEqual(4.5)
			document.body.style.removeProperty('--color-main-background')
			document.body.style.removeProperty('--color-primary-element')
		})

		it('shows the theme while no colour is set', () => {
			const w = make({ layout: { header: [], footer: [], thankYou: [] }, globalStyles: { fontFamily: 'default' } })
			expect(tokensOf(w)).not.toContain('--formvox')
		})
	})

	describe('colours that follow the theme', () => {
		const unconfigured = () => ({ layout: { header: [], footer: [], thankYou: [] }, globalStyles: { fontFamily: 'default' } })
		const openStyles = async (w) => {
			w.vm.activeZone = 'styles'
			await w.vm.$nextTick()
		}

		afterEach(() => {
			document.body.style.removeProperty('--color-primary-element')
			document.body.style.removeProperty('--color-main-background')
		})

		it('an empty colour shows the theme colour in its swatch, not black', async () => {
			document.body.style.setProperty('--color-primary-element', '#00679e')
			document.body.style.setProperty('--color-main-background', '#171717')
			const w = make(unconfigured())
			await openStyles(w)
			const swatches = w.findAll('.color-input input[type="color"]')
			expect(swatches[0].element.value).toBe('#00679e')
			expect(swatches[1].element.value).toBe('#171717')
			expect(w.vm.globalStyles.primaryColor).toBeUndefined()
		})

		it('a configured colour shows itself in its swatch, a short one written out', async () => {
			document.body.style.setProperty('--color-primary-element', '#00679e')
			const w = make({ layout: { header: [], footer: [], thankYou: [] }, globalStyles: { primaryColor: '#0082c9', backgroundColor: '#fc0' } })
			await openStyles(w)
			const swatches = w.findAll('.color-input input[type="color"]')
			expect(swatches[0].element.value).toBe('#0082c9')
			expect(swatches[1].element.value).toBe('#ffcc00')
		})

		it('picking in the swatch sets the colour and saves it', async () => {
			const w = make(unconfigured())
			await openStyles(w)
			const swatch = w.find('.color-input input[type="color"]')
			await swatch.setValue('#123456')
			await swatch.trigger('change')
			expect(w.vm.globalStyles.primaryColor).toBe('#123456')
			expect(lastBranding(w).globalStyles.primaryColor).toBe('#123456')
		})
	})
})

describe('PageBuilder blocks by keyboard', () => {
	const withBlocks = () => ({
		layout: {
			header: [
				{ id: 'b1', type: 'logo', alignment: 'center', settings: {} },
				{ id: 'b2', type: 'text', alignment: 'left', settings: { content: 'Welcome' } },
			],
			footer: [],
			thankYou: [],
		},
		globalStyles: { primaryColor: '#0082c9', backgroundColor: '#ffffff' },
	})
	let w
	afterEach(() => w?.unmount())
	const mountBlocks = () => {
		w = mount(PageBuilder, { props: { initialBranding: withBlocks(), embedded: true }, attachTo: document.body })
		return w
	}
	const selects = () => w.findAll('.block-item .block-select')

	it('gives every block a button, named after the kind of block', () => {
		mountBlocks()
		expect(selects().map(b => b.element.tagName)).toEqual(['BUTTON', 'BUTTON'])
		expect(selects().map(b => b.attributes('type'))).toEqual(['button', 'button'])
		expect(selects().map(b => b.attributes('aria-label'))).toEqual(['Logo', 'Text'])
	})

	it('selects the block with that button, which shows its settings and says it is pressed', async () => {
		mountBlocks()
		expect(selects().map(b => b.attributes('aria-pressed'))).toEqual(['false', 'false'])
		expect(w.find('.block-editor').exists()).toBe(false)
		await selects()[1].trigger('click')
		expect(w.vm.selectedBlockId).toBe('b2')
		expect(selects().map(b => b.attributes('aria-pressed'))).toEqual(['false', 'true'])
		expect(w.find('.block-editor').text()).toContain('Block settings')
	})

	it('keeps the button empty, so no control sits inside another', () => {
		mountBlocks()
		for (const button of selects()) {
			expect(button.element.children).toHaveLength(0)
		}
	})

	it('still selects a block on a click anywhere on it', async () => {
		mountBlocks()
		await w.findAll('.block-item .block-content')[1].trigger('click')
		expect(w.vm.selectedBlockId).toBe('b2')
	})

	it('names the delete button of a block', () => {
		mountBlocks()
		const deletes = w.findAll('.block-actions [data-stub="NcButton"]')
		expect(deletes.map(b => b.attributes('aria-label'))).toEqual(['Delete', 'Delete'])
	})
})

// The block styles, compiled; happy-dom matches :has() and :focus-visible.
const SCSS = fs.readFileSync(path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../../src/components/pagebuilder/PageBuilder.vue'), 'utf8')
	.match(/<style scoped lang="scss">([\s\S]*?)<\/style>/)[1]

const MAIN_TEXT = 'rgb(1, 2, 3)'

describe('PageBuilder block styles for the keyboard', () => {
	let style
	let rules
	let w
	beforeAll(() => {
		style = document.createElement('style')
		// happy-dom splits a shorthand that holds var() wrongly, so the theme colour gets a stand-in.
		style.textContent = compileString(SCSS).css.replaceAll('var(--color-main-text)', MAIN_TEXT)
		document.head.appendChild(style)
		rules = [...style.sheet.cssRules].filter(rule => rule.selectorText)
			.flatMap(rule => rule.selectorText.split(',').map(selector => ({ selector: selector.trim(), style: rule.style })))
	})
	afterAll(() => style.remove())
	afterEach(() => w?.unmount())

	/** What the block rules set on an element now; in this sheet a later rule is also the more specific one. */
	const declared = (el, property) => rules
		.filter(rule => el.matches(rule.selector))
		.map(rule => rule.style.getPropertyValue(property))
		.filter(Boolean)
		.pop() || ''

	const block = () => {
		w = mount(PageBuilder, {
			props: { initialBranding: { layout: { header: [{ id: 'b1', type: 'text', alignment: 'left', settings: { content: 'Hi' } }], footer: [], thankYou: [] }, globalStyles: {} }, embedded: true },
			attachTo: document.body,
		})
		const deleteButton = w.get('.block-actions [data-stub="NcButton"]').element
		// Stands in for the button NcButton renders.
		deleteButton.tabIndex = 0
		return { select: w.get('.block-select').element, actions: w.get('.block-actions').element, deleteButton }
	}

	it('lays the button over the whole block and lets the mouse through to it', () => {
		const { select } = block()
		expect(declared(select, 'position')).toBe('absolute')
		expect(declared(select, 'pointer-events')).toBe('none')
		expect(declared(select.parentElement, 'position')).toBe('relative')
	})

	it('rings the block while its button has the keyboard focus', () => {
		const { select } = block()
		expect(declared(select, 'outline-style')).toBe('')
		select.focus()
		expect([declared(select, 'outline-width'), declared(select, 'outline-style'), declared(select, 'outline-color')]).toEqual(['2px', 'solid', MAIN_TEXT])
	})

	it('shows Delete while the keyboard is on the block or on Delete, else only on hover', () => {
		const { select, actions, deleteButton } = block()
		expect(declared(actions, 'opacity')).toBe('0')
		select.focus()
		expect(declared(actions, 'opacity')).toBe('1')
		deleteButton.focus()
		expect(declared(actions, 'opacity')).toBe('1')
		deleteButton.blur()
		expect(declared(actions, 'opacity')).toBe('0')
	})
})
