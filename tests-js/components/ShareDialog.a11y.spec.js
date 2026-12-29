import { describe, it, expect, vi, beforeAll, beforeEach, afterEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import { parse, compileStyle } from '@vue/compiler-sfc'
import postcss from 'postcss'
import axios from '@nextcloud/axios'

// The real library: it escapes placeholders unless asked not to, and translates from a registered bundle.
vi.mock('@nextcloud/l10n', async () => await import('../../node_modules/@nextcloud/l10n/dist/index.mjs'))
vi.mock('qrcode', () => ({ default: { toCanvas: vi.fn().mockResolvedValue(undefined) } }))

import ShareDialog from '@/components/ShareDialog.vue'

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..')
const APP = 'formvox'

/** Dutch for the strings these tests read, registered as Nextcloud registers a bundle: a language that puts the name first. */
function speakDutch() {
	globalThis._oc_l10n_registry_translations[APP] = {
		'Remove {name}': '{name} verwijderen',
		'{name} added': '{name} toegevoegd',
		'{name} (creator, you)': '{name} (aanmaker, jij)',
	}
}

/** A component's own styles, compiled from its <style> block without the scope attribute, so they match the mounted DOM. */
function componentCss(file) {
	const { descriptor } = parse(fs.readFileSync(path.join(ROOT, 'src/components', file), 'utf8'))
	const [block] = descriptor.styles
	const out = compileStyle({ source: block.content, filename: file, id: 'data-v-test', scoped: false, preprocessLang: block.lang })
	expect(out.errors).toEqual([])
	return out.code
}

/** Every declaration the rules in css give this element; with a pseudo-class, only the rules that name it, as if it applied. */
function declarationsFor(css, element, pseudo = null) {
	const found = {}
	postcss.parse(css).walkRules((rule) => {
		for (const selector of rule.selectors.filter(s => (pseudo ? s.includes(pseudo) : true))) {
			if (element.matches(pseudo ? selector.split(pseudo).join('') : selector)) {
				rule.walkDecls((decl) => { found[decl.prop] = decl.value })
			}
		}
	})
	return found
}

/** The share dialog for a screen reader, a keyboard and a phone. */
describe('ShareDialog: names, rings and size', () => {
	let wrapper
	let css

	beforeAll(() => {
		css = componentCss('ShareDialog.vue')
	})

	const mountDialog = (settings = {}) => {
		wrapper = mount(ShareDialog, {
			props: {
				fileId: 7,
				form: { title: 'My form', questions: [], settings: { public_token: 'tok', ...settings }, _index: { response_count: 0 } },
				canShare: true,
			},
			attachTo: document.body,
		})
		return wrapper
	}
	const allOn = { max_responses: 50, sendConfirmationEmail: true }
	const openAdvanced = async () => {
		await wrapper.get('.section-toggle').trigger('click')
		await flushPromises()
	}
	const labelFor = (text) => [...document.querySelectorAll('label')].find(l => l.textContent.trim() === text)
	const withStyles = () => {
		const style = document.createElement('style')
		style.textContent = css
		document.head.appendChild(style)
	}

	beforeEach(() => {
		vi.clearAllMocks()
		vi.spyOn(axios, 'get').mockResolvedValue({ data: {} })
		vi.spyOn(axios, 'put').mockResolvedValue({ data: {} })
		Object.defineProperty(navigator, 'clipboard', { value: { writeText: vi.fn().mockResolvedValue(undefined) }, configurable: true })
		window.OC = { currentUser: 'alice' }
	})

	afterEach(() => {
		wrapper?.unmount()
		document.body.innerHTML = ''
		document.querySelectorAll('style').forEach(s => s.remove())
		delete globalThis._oc_l10n_registry_translations[APP]
	})

	describe('the hidden status that says who was added', () => {
		it('is positioned against the dialog, not against the modal\'s outer scroller, so it adds no scroll height there', async () => {
			withStyles()
			mountDialog()
			await flushPromises()
			const status = wrapper.get('[role="status"]').element
			expect(getComputedStyle(status).position).toBe('absolute')

			// happy-dom reports no position at all, rather than 'static', where no rule sets one.
			const positioned = (el) => ['relative', 'absolute', 'fixed', 'sticky'].includes(getComputedStyle(el).position)
			let anchor = status.parentElement
			while (anchor && !positioned(anchor)) {
				anchor = anchor.parentElement
			}
			expect(anchor?.classList.contains('share-dialog')).toBe(true)
		})
	})

	describe('names in one translatable string', () => {
		it('names the × after whom it removes, in the order the language wants and with an apostrophe as typed', async () => {
			speakDutch()
			mountDialog({ notify_recipients: [{ type: 'user', id: 'dan', displayName: "Dan O'Brien" }], allowed_users: ['team-o\'neil'] })
			await flushPromises()

			const names = wrapper.findAll('.remove-btn').map(b => b.attributes('aria-label'))
			expect(names).toEqual(["Dan O'Brien verwijderen", "team-o'neil verwijderen"])
			expect(wrapper.findAll('.remove-btn').every(b => b.attributes('aria-labelledby') === undefined)).toBe(true)
		})

		it('says who was added in one sentence', async () => {
			speakDutch()
			axios.get.mockImplementation((url) => Promise.resolve({
				data: url === '/apps/formvox/api/sharees' ? { users: [{ id: 'dan', displayName: "Dan O'Brien" }], groups: [] } : {},
			}))
			vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] })
			try {
				mountDialog()
				await flushPromises()
				await wrapper.get('.notify-recipients .search-field input').setValue('dan')
				vi.advanceTimersByTime(300)
				await flushPromises()
				await wrapper.get('.notify-recipients [role="option"]').trigger('click')
				await flushPromises()
			} finally {
				vi.useRealTimers()
			}

			expect(wrapper.get('[role="status"]').text()).toBe("Dan O'Brien toegevoegd")
		})

		it('keeps an apostrophe in the creator\'s own chip and its ×', async () => {
			speakDutch()
			axios.get.mockImplementation((url) => Promise.resolve({
				data: url === '/apps/formvox/api/form/7/creator' ? { id: 'alice', displayName: "Alice O'Neil", status: 'ok' } : {},
			}))
			mountDialog()
			await flushPromises()

			const chip = wrapper.get('.notify-recipients .chip')
			expect(chip.text()).toBe("Alice O'Neil (aanmaker, jij)×")
			expect(chip.get('.remove-btn').attributes('aria-label')).toBe("Alice O'Neil (aanmaker, jij) verwijderen")
		})
	})

	describe('fields named by the label you see', () => {
		it('names the response link by its heading', async () => {
			mountDialog()
			await flushPromises()
			const input = wrapper.get('.link-input')
			const heading = document.getElementById(input.attributes('aria-labelledby'))
			expect(heading?.textContent.trim()).toBe('Response link')
		})

		it('links "Maximum responses:" and "Message when full:" to their fields', async () => {
			mountDialog(allOn)
			await flushPromises()

			const max = document.getElementById(labelFor('Maximum responses:').htmlFor)
			expect(max).toBe(wrapper.get('.limit-input').element)

			const full = document.getElementById(labelFor('Message when full:').htmlFor)
			expect(full?.dataset.stub).toBe('NcTextField')
			expect(full.getAttribute('placeholder')).toBe('This form has reached its response limit')
			// NcTextField draws no label of its own beside the one you see.
			expect(full.hasAttribute('label-outside')).toBe(true)
		})

		it('gives the confirmation\'s subject and body a label rather than only a placeholder', async () => {
			mountDialog(allOn)
			await flushPromises()
			const [subject, body] = wrapper.findAll('.confirmation-email-fields input[data-stub="NcTextField"], .confirmation-email-fields input[data-stub="NcTextArea"]')

			expect(subject.attributes('label')).toBe('Subject (optional, default uses form title)')
			expect(body.attributes('label')).toBe('Body (optional, default thanks the respondent)')
			expect(subject.attributes('placeholder')).toBeUndefined()
			expect(body.attributes('placeholder')).toBeUndefined()
		})
	})

	describe('buttons that say what they do', () => {
		it('names the two Copy buttons after what they copy, and says when it is copied', async () => {
			mountDialog()
			await flushPromises()
			await openAdvanced()
			const linkCopy = wrapper.get('.share-link-display [data-stub="NcButton"]')
			const embedCopy = wrapper.get('.embed-code-container [data-stub="NcButton"]')

			expect(linkCopy.attributes('aria-label')).toBe('Copy link')
			expect(embedCopy.attributes('aria-label')).toBe('Copy embed code')

			await linkCopy.trigger('click')
			await flushPromises()
			expect(linkCopy.attributes('aria-label')).toBe('Copied!')
			expect(linkCopy.text()).toContain('Copied!')
			expect(embedCopy.attributes('aria-label')).toBe('Copy embed code')
		})

		it('tells whether Advanced is open', async () => {
			mountDialog()
			await flushPromises()
			const toggle = wrapper.get('.section-toggle')
			expect(toggle.attributes('aria-expanded')).toBe('false')

			await openAdvanced()
			expect(toggle.attributes('aria-expanded')).toBe('true')
			expect(wrapper.find('.advanced-content').exists()).toBe(true)

			await openAdvanced()
			expect(toggle.attributes('aria-expanded')).toBe('false')
		})
	})

	describe('focus rings', () => {
		const focusDeclarations = (element) => declarationsFor(css, element, ':focus-visible')

		it('shows the ring of the dialog\'s buttons on the link field, the number fields and the embed options', async () => {
			mountDialog(allOn)
			await flushPromises()
			await openAdvanced()
			const controls = {
				'response link': '.link-input',
				'maximum responses': '.limit-input',
				'responsive width': '.embed-option input[type="checkbox"]',
				'embed height': '.embed-option .size-input',
			}
			for (const [name, selector] of Object.entries(controls)) {
				const element = wrapper.get(selector).element
				expect({ name, ...focusDeclarations(element) }).toEqual({
					name,
					outline: '2px solid var(--color-main-text)',
					'box-shadow': '0 0 0 4px var(--color-main-background)',
				})
			}

			await wrapper.get('.embed-option input[type="checkbox"]').setValue(false)
			const width = wrapper.findAll('.embed-option .size-input')[0].element
			expect(focusDeclarations(width).outline).toBe('2px solid var(--color-main-text)')
		})
	})

	describe('on a phone', () => {
		it('sets no minimum width wider than a 320 px screen', async () => {
			withStyles()
			mountDialog()
			await flushPromises()
			const minWidth = parseFloat(getComputedStyle(wrapper.get('.share-dialog').element).minWidth) || 0
			expect(minWidth).toBeLessThanOrEqual(320)
		})

		it('lets an API endpoint wrap and its path break, rather than widen the dialog', async () => {
			mountDialog()
			await flushPromises()
			await openAdvanced()
			const integrationCss = componentCss('IntegrationSettings.vue')
			const endpoint = wrapper.get('.endpoint')

			expect(declarationsFor(integrationCss, endpoint.element)['flex-wrap']).toBe('wrap')
			expect(declarationsFor(integrationCss, endpoint.get('.path').element)['overflow-wrap']).toBe('anywhere')
		})
	})
})
