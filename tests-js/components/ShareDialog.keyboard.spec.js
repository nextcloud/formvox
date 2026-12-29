import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import axios from '@nextcloud/axios'

vi.mock('qrcode', () => ({ default: { toCanvas: vi.fn().mockResolvedValue(undefined) } }))

import ShareDialog from '@/components/ShareDialog.vue'

/**
 * The two account and group searches in the share dialog, used with the
 * keyboard only: a combobox with a listbox whose first result is active, as in
 * Nextcloud's own sharing search, so Enter adds it; the arrows pick another,
 * Escape closes the list; the chosen ones are named lists whose remove buttons
 * say what they remove and keep the focus nearby.
 */
describe('ShareDialog: accounts and groups by keyboard', () => {
	const NOTIFY = '.notify-recipients'
	const ACCESS = '.access-restrictions'
	const found = {
		users: [{ id: 'bob', displayName: 'Bob' }, { id: 'carol', displayName: 'Carol' }],
		groups: [{ id: 'team', displayName: 'Team' }],
	}
	let wrapper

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
	const field = (section) => wrapper.get(`${section} .search-field input`)
	const listbox = (section) => wrapper.find(`${section} [role="listbox"]`)
	const options = (section) => wrapper.findAll(`${section} [role="option"]`)
	const key = (section, name, init = {}) => {
		const event = new KeyboardEvent('keydown', { key: name, bubbles: true, cancelable: true, ...init })
		field(section).element.dispatchEvent(event)
		return event
	}
	// As a person does: in the field, then typing.
	const search = async (section, term) => {
		field(section).element.focus()
		await field(section).setValue(term)
		vi.advanceTimersByTime(300)
		await flushPromises()
	}
	// Accessible name as a browser computes it for aria-labelledby (self-reference reads aria-label).
	const nameOf = (el) => {
		const ids = el.getAttribute('aria-labelledby')
		if (!ids) {
			return el.getAttribute('aria-label') || el.textContent.trim()
		}
		return ids.split(/\s+/).map((id) => {
			const ref = document.getElementById(id)
			return ref === el ? el.getAttribute('aria-label') : ref.textContent.trim()
		}).join(' ')
	}
	const lastSaved = () => axios.put.mock.calls[axios.put.mock.calls.length - 1][1].settings
	const status = () => wrapper.get('[role="status"]').text()

	beforeEach(() => {
		vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] })
		vi.clearAllMocks()
		// A fresh copy per response, as axios parses one.
		vi.spyOn(axios, 'get').mockImplementation((url) => Promise.resolve({
			data: url === '/apps/formvox/api/sharees' ? structuredClone(found) : {},
		}))
		vi.spyOn(axios, 'put').mockResolvedValue({ data: {} })
		window.OC = { currentUser: 'alice' }
	})

	afterEach(() => {
		wrapper?.unmount()
		document.body.innerHTML = ''
		vi.useRealTimers()
	})

	describe.each([
		['notify on new responses', NOTIFY, {}],
		['restrict to accounts or groups', ACCESS, { allowed_users: ['dave'] }],
	])('the search under %s', (_name, section, settings) => {
		it('is a combobox that controls a named list of results', async () => {
			mountDialog(settings)
			await flushPromises()
			const input = field(section)
			expect(input.attributes('role')).toBe('combobox')
			expect(input.attributes('aria-autocomplete')).toBe('list')
			expect(input.attributes('aria-expanded')).toBe('false')
			expect(input.attributes('aria-controls')).toBeUndefined()

			await search(section, 'bo')

			expect(input.attributes('aria-expanded')).toBe('true')
			expect(input.attributes('aria-controls')).toBe(listbox(section).attributes('id'))
			expect(listbox(section).attributes('aria-label')).toBe('Search accounts and groups')
			expect(options(section).map(o => o.text())).toEqual(['Bob', 'Carol', 'Team'])
			expect(new Set(options(section).map(o => o.attributes('id'))).size).toBe(3)
		})

		it('makes the first result active as soon as the results show, and the arrows move on from there, around the ends', async () => {
			mountDialog(settings)
			await flushPromises()
			await search(section, 'bo')
			const active = () => field(section).attributes('aria-activedescendant')
			const idOf = (i) => options(section)[i].attributes('id')

			expect(active()).toBe(idOf(0))
			expect(options(section)[0].attributes('aria-selected')).toBe('true')
			expect(options(section)[0].classes()).toContain('result-item--active')
			expect(options(section)[1].attributes('aria-selected')).toBe('false')

			key(section, 'ArrowDown')
			key(section, 'ArrowDown')
			await flushPromises()
			expect(active()).toBe(idOf(2))

			key(section, 'ArrowDown')
			await flushPromises()
			expect(active()).toBe(idOf(0))

			key(section, 'ArrowUp')
			await flushPromises()
			expect(active()).toBe(idOf(2))
		})

		it('typing and Enter adds the first match, empties the field and closes the list', async () => {
			mountDialog(settings)
			await flushPromises()
			await search(section, 'bo')
			axios.put.mockClear()

			const event = key(section, 'Enter')
			await flushPromises()

			expect(event.defaultPrevented).toBe(true)
			expect(axios.put).toHaveBeenCalledTimes(1)
			expect(wrapper.findAll(`${section} .chip`).map(c => c.text())).toContain('Bob×')
			expect(field(section).element.value).toBe('')
			expect(listbox(section).exists()).toBe(false)
			expect(status()).toBe('Bob added')
		})

		it('closes the results on Escape and keeps the dialog open; the arrows or typing open them again', async () => {
			mountDialog(settings)
			await flushPromises()
			await search(section, 'bo')
			const outside = vi.fn()
			document.addEventListener('keydown', outside)

			const escape = key(section, 'Escape')
			await flushPromises()

			expect(escape.defaultPrevented).toBe(true)
			expect(outside).not.toHaveBeenCalledWith(escape)
			expect(listbox(section).exists()).toBe(false)
			expect(field(section).attributes('aria-expanded')).toBe('false')
			expect(field(section).attributes('aria-activedescendant')).toBeUndefined()
			expect(wrapper.emitted('close')).toBeUndefined()

			key(section, 'ArrowDown')
			await flushPromises()
			expect(listbox(section).exists()).toBe(true)
			expect(field(section).attributes('aria-activedescendant')).toBe(options(section)[0].attributes('id'))

			key(section, 'Escape')
			await flushPromises()
			await search(section, 'car')
			expect(listbox(section).exists()).toBe(true)

			// With the list closed, Escape is left to whatever listens further up.
			key(section, 'Escape')
			await flushPromises()
			const second = key(section, 'Escape')
			expect(second.defaultPrevented).toBe(false)
			expect(outside).toHaveBeenCalledWith(second)
			document.removeEventListener('keydown', outside)
		})

		it('while typing on, the older results are not Enter\'s to add; the new ones start at the first', async () => {
			mountDialog(settings)
			await flushPromises()
			await search(section, 'bo')
			key(section, 'ArrowDown')
			await flushPromises()

			await field(section).setValue('bob')
			axios.put.mockClear()
			const early = key(section, 'Enter')
			await flushPromises()

			expect(early.defaultPrevented).toBe(false)
			expect(field(section).attributes('aria-activedescendant')).toBeUndefined()
			expect(axios.put).not.toHaveBeenCalled()

			vi.advanceTimersByTime(300)
			await flushPromises()
			expect(field(section).attributes('aria-activedescendant')).toBe(options(section)[0].attributes('id'))
		})

		it('shows no active result while the focus is elsewhere, and the first again on coming back', async () => {
			mountDialog(settings)
			await flushPromises()
			await search(section, 'bo')
			key(section, 'ArrowDown')
			await flushPromises()

			field(section).element.blur()
			await flushPromises()
			expect(wrapper.findAll(`${section} .result-item--active`)).toHaveLength(0)
			expect(listbox(section).exists()).toBe(true)

			field(section).element.focus()
			await flushPromises()
			expect(field(section).attributes('aria-activedescendant')).toBe(options(section)[0].attributes('id'))
		})

		it('leaving the field before the results come in leaves none of them active', async () => {
			mountDialog(settings)
			await flushPromises()
			field(section).element.focus()
			await field(section).setValue('bo')

			field(section).element.blur()
			vi.advanceTimersByTime(300)
			await flushPromises()

			expect(options(section)).toHaveLength(3)
			expect(wrapper.findAll(`${section} .result-item--active`)).toHaveLength(0)
			expect(field(section).attributes('aria-activedescendant')).toBeUndefined()
		})

		it('still adds a result on a mouse click, and pressing on the list leaves the focus in the field', async () => {
			mountDialog(settings)
			await flushPromises()
			await search(section, 'bo')
			field(section).element.focus()

			const press = new MouseEvent('mousedown', { bubbles: true, cancelable: true })
			options(section)[1].element.dispatchEvent(press)
			expect(press.defaultPrevented).toBe(true)

			await options(section)[1].trigger('click')
			await flushPromises()

			expect(axios.put).toHaveBeenCalled()
			expect(wrapper.findAll(`${section} .chip`).map(c => c.text())).toContain('Carol×')
			expect(listbox(section).exists()).toBe(false)
		})
	})

	it('Enter adds the active account to the notified, empties the field and says who was added', async () => {
		mountDialog()
		await flushPromises()
		await search(NOTIFY, 'ca')

		key(NOTIFY, 'ArrowDown')
		const enter = key(NOTIFY, 'Enter')
		await flushPromises()

		expect(enter.defaultPrevented).toBe(true)
		expect(lastSaved().notify_recipients).toEqual([{ type: 'user', id: 'carol', displayName: 'Carol' }])
		expect(field(NOTIFY).element.value).toBe('')
		expect(listbox(NOTIFY).exists()).toBe(false)
		expect(field(NOTIFY).attributes('aria-expanded')).toBe('false')
		expect(status()).toBe('Carol added')
	})

	it('Enter adds the active group to who may respond and says so', async () => {
		mountDialog({ allowed_users: ['dave'] })
		await flushPromises()
		await search(ACCESS, 'te')

		key(ACCESS, 'ArrowUp')
		key(ACCESS, 'Enter')
		await flushPromises()

		expect(lastSaved().allowed_groups).toEqual(['team'])
		expect(status()).toBe('Team added')

		await search(ACCESS, 'bo')
		key(ACCESS, 'Enter')
		await flushPromises()

		expect(lastSaved().allowed_users).toEqual(['dave', 'bob'])
		expect(status()).toBe('Bob added')
	})

	it('groups the results as accounts and groups for a screen reader', async () => {
		mountDialog({ allowed_users: ['dave'] })
		await flushPromises()
		await search(NOTIFY, 'bo')
		await search(ACCESS, 'bo')

		for (const section of [NOTIFY, ACCESS]) {
			const groups = wrapper.findAll(`${section} [role="listbox"] > [role="group"]`)
			expect(groups.map(g => nameOf(g.element))).toEqual(['Accounts', 'Groups'])
			expect(groups.map(g => g.findAll('[role="option"]').length)).toEqual([2, 1])
		}
	})

	it('names each remove button after what it removes, in lists named by their heading', async () => {
		mountDialog({
			notify_recipients: [{ type: 'group', id: 'devs', displayName: 'Devs' }],
			allowed_users: ['dave'],
			allowed_groups: ['team'],
		})
		await flushPromises()

		const buttons = wrapper.findAll('.remove-btn').map(b => nameOf(b.element))
		expect(buttons).toEqual(['Remove Devs', 'Remove dave', 'Remove team'])
		const lists = wrapper.findAll('[role="list"]')
		expect(lists.map(l => nameOf(l.element))).toEqual(['Notify on new responses', 'Allowed accounts', 'Allowed groups'])
		expect(lists.map(l => l.findAll('[role="listitem"]').length)).toEqual([1, 1, 1])
	})

	it('describes each search field by what it is for', async () => {
		mountDialog({ allowed_users: ['dave'] })
		await flushPromises()

		const describedBy = (section) => field(section).attributes('aria-describedby').split(/\s+/).map(id => document.getElementById(id).textContent.trim())
		expect(describedBy(NOTIFY)).toEqual(['Notify on new responses'])
		expect(describedBy(ACCESS)).toEqual(['Only selected accounts and group members can access this form. They will need to log in.'])
	})

	it('after a remove by keyboard, the focus goes to the next remove button, then the previous, then the search field', async () => {
		mountDialog({ allowed_users: ['dave', 'erin'], allowed_groups: ['team'] })
		await flushPromises()
		const removeButton = (name) => wrapper.findAll(`${ACCESS} .remove-btn`).find(b => nameOf(b.element) === `Remove ${name}`)
		const pressRemove = async (name) => {
			const button = removeButton(name)
			button.element.focus()
			await button.trigger('click')
			await flushPromises()
		}

		await pressRemove('erin')
		expect(nameOf(document.activeElement)).toBe('Remove team')

		await pressRemove('team')
		expect(nameOf(document.activeElement)).toBe('Remove dave')

		await pressRemove('dave')
		expect(document.activeElement).toBe(field(ACCESS).element)
		expect(lastSaved()).toMatchObject({ allowed_users: [], allowed_groups: [] })
	})

	it('after removing the last one notified by keyboard, the focus goes to the search field', async () => {
		mountDialog({ notify_recipients: [{ type: 'group', id: 'devs', displayName: 'Devs' }] })
		await flushPromises()
		const button = wrapper.get(`${NOTIFY} .remove-btn`)

		button.element.focus()
		await button.trigger('click')
		await flushPromises()

		expect(lastSaved().notify_recipients).toEqual([])
		expect(document.activeElement).toBe(field(NOTIFY).element)
	})

	// Both blocks in every case, so "the search field of that list" cannot be any other one on the page.
	const BOTH = {
		notify_recipients: [{ type: 'group', id: 'devs', displayName: 'Devs' }, { type: 'group', id: 'ops', displayName: 'Ops' }],
		allowed_users: ['dave', 'erin'],
		allowed_groups: ['team', 'ops'],
	}
	let untrap
	let scrolled
	beforeEach(() => {
		scrolled = vi.spyOn(Element.prototype, 'scrollIntoView')
	})
	afterEach(() => scrolled.mockRestore())

	// As NcModal's focus-trap does: when the focused element leaves the dialog, the focus goes to its first field, scrolling up.
	const trapFocus = () => {
		let focused = document.activeElement
		const onFocusIn = (event) => { focused = event.target }
		document.addEventListener('focusin', onFocusIn)
		const observer = new MutationObserver((records) => {
			if (records.some(r => [...r.removedNodes].some(node => node === focused || node.contains?.(focused)))) {
				wrapper.get('.link-input').element.focus()
			}
		})
		observer.observe(wrapper.element, { childList: true, subtree: true })
		untrap = () => {
			observer.disconnect()
			document.removeEventListener('focusin', onFocusIn)
		}
	}
	const linkFocus = () => {
		const link = vi.fn()
		wrapper.get('.link-input').element.addEventListener('focus', link)
		return link
	}
	// Focused by the mouse or a finger: no :focus-visible.
	const focusWithoutRing = (button) => {
		button.focus()
		const matches = button.matches.bind(button)
		vi.spyOn(button, 'matches').mockImplementation((selector) => (selector === ':focus-visible' ? false : matches(selector)))
	}
	const click = (button, pointerType) => button.dispatchEvent(pointerType === undefined
		? new MouseEvent('click', { bubbles: true, detail: 1 })
		: new PointerEvent('click', { bubbles: true, detail: 1, pointerType }))
	const isTextField = (el) => ['INPUT', 'TEXTAREA'].includes(el.tagName) || el.isContentEditable

	afterEach(() => untrap?.())

	describe.each([
		['notified', NOTIFY, 0, () => lastSaved().notify_recipients.map(r => r.id), ['ops'], 'Notify on new responses'],
		['allowed accounts', ACCESS, 0, () => lastSaved().allowed_users, ['erin'], 'Allowed accounts'],
		['allowed groups', ACCESS, 1, () => lastSaved().allowed_groups, ['ops'], 'Allowed groups'],
	])('a mouse click or a tap on remove among the %s', (_name, section, listIndex, saved, left, listName) => {
		const firstRemove = () => wrapper.findAll(`${section} [role="list"]`)[listIndex].get('.remove-btn').element

		it('by mouse, that focused it, as Chromium and Firefox do, puts the focus in the search field of that list without scrolling', async () => {
			mountDialog(BOTH)
			await flushPromises()
			trapFocus()
			const link = linkFocus()
			const search = vi.spyOn(field(section).element, 'focus')
			const button = firstRemove()
			focusWithoutRing(button)

			button.dispatchEvent(new PointerEvent('pointerdown', { bubbles: true, pointerType: 'mouse' }))
			click(button, 'mouse')
			await flushPromises()

			expect(saved()).toEqual(left)
			expect(document.activeElement).toBe(field(section).element)
			expect(search).toHaveBeenCalledWith({ preventScroll: true })
			expect(link).not.toHaveBeenCalled()
			expect(scrolled).not.toHaveBeenCalled()
		})

		it('by mouse, that left the focus elsewhere, as Safari does, puts it in the search field of that list too', async () => {
			mountDialog(BOTH)
			await flushPromises()
			wrapper.get('.link-input').element.focus()
			trapFocus()
			const link = linkFocus()
			const search = vi.spyOn(field(section).element, 'focus')

			click(firstRemove())
			await flushPromises()

			expect(saved()).toEqual(left)
			expect(document.activeElement).toBe(field(section).element)
			expect(search).toHaveBeenCalledWith({ preventScroll: true })
			expect(link).not.toHaveBeenCalled()
		})

		it.each(['touch', 'pen'])('by %s, puts the focus on that list itself, named by its heading, not in a text field, without scrolling', async (pointerType) => {
			mountDialog(BOTH)
			await flushPromises()
			trapFocus()
			const link = linkFocus()
			const button = firstRemove()
			const list = button.closest('[role="list"]')
			const onList = vi.spyOn(list, 'focus')
			focusWithoutRing(button)

			click(button, pointerType)
			await flushPromises()

			expect(saved()).toEqual(left)
			expect(document.activeElement).toBe(list)
			expect(isTextField(document.activeElement)).toBe(false)
			expect(onList).toHaveBeenCalledWith({ preventScroll: true })
			expect(link).not.toHaveBeenCalled()
			expect(scrolled).not.toHaveBeenCalled()
			expect(list.getAttribute('tabindex')).toBe('-1')
			expect(nameOf(list)).toBe(listName)
		})

		it.each([
			['a mouse click, as WebKit says after a tap', 'mouse'],
			['no pointer, as older engines say', undefined],
		])('by touch, that the click reports as %s and that left the focus elsewhere, puts the focus on that list too', async (_how, clickPointer) => {
			mountDialog(BOTH)
			await flushPromises()
			wrapper.get('.link-input').element.focus()
			trapFocus()
			const link = linkFocus()
			const button = firstRemove()
			const list = button.closest('[role="list"]')

			button.dispatchEvent(new PointerEvent('pointerdown', { bubbles: true, pointerType: 'touch' }))
			click(button, clickPointer)
			await flushPromises()

			expect(saved()).toEqual(left)
			expect(document.activeElement).toBe(list)
			expect(link).not.toHaveBeenCalled()
		})

		it('after a tap, a click that no pointer reports goes to the search field again', async () => {
			mountDialog(BOTH)
			await flushPromises()
			const button = firstRemove()
			button.dispatchEvent(new PointerEvent('pointerdown', { bubbles: true, pointerType: 'touch' }))
			click(button)
			await flushPromises()

			click(firstRemove())
			await flushPromises()

			expect(document.activeElement).toBe(field(section).element)
		})

		it.each(['mouse', 'touch'])('by %s on a remove button that has the keyboard focus (Tab, then a click), goes on to the next one as the keyboard does', async (pointerType) => {
			mountDialog(BOTH)
			await flushPromises()
			const button = firstRemove()
			const buttons = wrapper.findAll(`${section} .remove-btn`).map(b => b.element)
			const next = buttons[buttons.indexOf(button) + 1]
			button.focus()

			click(button, pointerType)
			await flushPromises()

			expect(saved()).toEqual(left)
			expect(document.activeElement).toBe(next)
		})
	})

	describe.each([
		['the last one notified', NOTIFY, 'Remove Devs', 'Notify on new responses'],
		['the last allowed account', ACCESS, 'Remove dave', 'Only selected accounts and group members can access this form. They will need to log in.'],
		['the last allowed group', ACCESS, 'Remove team', 'Only selected accounts and group members can access this form. They will need to log in.'],
	])('a tap on removing %s', (_name, section, buttonName, anchorText) => {
		it('puts the focus on the start of its block, which stays, not in a text field, without scrolling', async () => {
			mountDialog({ notify_recipients: [{ type: 'group', id: 'devs', displayName: 'Devs' }], allowed_users: ['dave'], allowed_groups: ['team'] })
			await flushPromises()
			trapFocus()
			const link = linkFocus()
			const button = wrapper.findAll(`${section} .remove-btn`).find(b => nameOf(b.element) === buttonName).element
			const anchor = wrapper.get(`${section} .focus-anchor`).element
			const onAnchor = vi.spyOn(anchor, 'focus')
			focusWithoutRing(button)

			click(button, 'touch')
			await flushPromises()

			expect(button.isConnected).toBe(false)
			expect(document.activeElement).toBe(anchor)
			expect(anchor.isConnected).toBe(true)
			expect(anchor.textContent.trim()).toBe(anchorText)
			expect(anchor.getAttribute('tabindex')).toBe('-1')
			expect(isTextField(document.activeElement)).toBe(false)
			expect(onAnchor).toHaveBeenCalledWith({ preventScroll: true })
			expect(link).not.toHaveBeenCalled()
			expect(scrolled).not.toHaveBeenCalled()
		})
	})

	describe.each([
		['the next one in its list', NOTIFY, 'Remove Devs', 'Remove Ops'],
		['the one before, as the last of its list', NOTIFY, 'Remove Ops', 'Remove Devs'],
		['the next one in its list', ACCESS, 'Remove dave', 'Remove erin'],
		['the first group, after the last account', ACCESS, 'Remove erin', 'Remove team'],
		['the one before, as the last of the groups', ACCESS, 'Remove ops', 'Remove team'],
	])('a remove by keyboard that goes on to %s', (_name, section, buttonName, targetName) => {
		it('moves the focus there before the chip goes, without scrolling, then scrolls only as far as needed', async () => {
			mountDialog(BOTH)
			await flushPromises()
			trapFocus()
			const link = linkFocus()
			const named = (name) => wrapper.findAll(`${section} .remove-btn`).find(b => nameOf(b.element) === name).element
			const button = named(buttonName)
			const target = named(targetName)
			const onTarget = vi.spyOn(target, 'focus')
			// Whether the removed chip was still there when each happened.
			const order = []
			onTarget.mockImplementation(function (options) {
				order.push(['focus', button.isConnected])
				return HTMLElement.prototype.focus.call(this, options)
			})
			scrolled.mockImplementation(function (options) {
				order.push(['scroll', button.isConnected, this, options])
			})
			button.focus()

			button.dispatchEvent(new MouseEvent('click', { bubbles: true, detail: 0 }))
			await flushPromises()

			expect(button.isConnected).toBe(false)
			expect(document.activeElement).toBe(target)
			expect(onTarget).toHaveBeenCalledWith({ preventScroll: true })
			expect(link).not.toHaveBeenCalled()
			expect(order).toEqual([['focus', true], ['scroll', false, target, { block: 'nearest' }]])
		})
	})

	it.each([
		['notified', NOTIFY, { notify_recipients: [{ type: 'group', id: 'devs', displayName: 'Devs' }], allowed_users: ['erin'] }],
		['allowed', ACCESS, { allowed_users: ['dave'] }],
	])('a remove by keyboard of the last one %s puts the focus in its search field the same way', async (_name, section, settings) => {
		mountDialog(settings)
		await flushPromises()
		trapFocus()
		const link = linkFocus()
		const button = wrapper.get(`${section} .remove-btn`).element
		const search = vi.spyOn(field(section).element, 'focus')
		button.focus()

		button.dispatchEvent(new MouseEvent('click', { bubbles: true, detail: 0 }))
		await flushPromises()

		expect(document.activeElement).toBe(field(section).element)
		expect(search).toHaveBeenCalledWith({ preventScroll: true })
		expect(link).not.toHaveBeenCalled()
		expect(scrolled.mock.contexts).toEqual([field(section).element])
		expect(scrolled).toHaveBeenCalledWith({ block: 'nearest' })
	})

	describe.each([
		['the "Notify on new responses" heading', NOTIFY],
		['the note on restricted access', ACCESS],
	])('a mouse click on %s, the landing spot of a tap on the last ×', (_name, section) => {
		const clickOn = (el) => el.dispatchEvent(new MouseEvent('click', { bubbles: true, detail: 1 }))

		it('drops the caret the click put in its text, so Firefox tabs on from the anchor and not from the caret', async () => {
			mountDialog(BOTH)
			await flushPromises()
			const anchor = wrapper.get(`${section} .focus-anchor`).element
			anchor.focus()
			document.getSelection().collapse(anchor.firstChild, 3)

			clickOn(anchor)

			expect(document.getSelection().rangeCount).toBe(0)
			expect(document.activeElement).toBe(anchor)
		})

		it('keeps text someone selected there', async () => {
			mountDialog(BOTH)
			await flushPromises()
			const anchor = wrapper.get(`${section} .focus-anchor`).element
			const text = anchor.firstChild
			const start = text.textContent.search(/\S/)
			document.getSelection().setBaseAndExtent(text, start, text, start + 4)

			clickOn(anchor)

			expect(document.getSelection().rangeCount).toBe(1)
			expect(document.getSelection().isCollapsed).toBe(false)
		})
	})

	it('a mouse click in a gap of a list of chosen ones leaves the caret where it was', async () => {
		mountDialog(BOTH)
		await flushPromises()
		for (const list of wrapper.findAll('[role="list"]').map(l => l.element)) {
			const text = document.createTreeWalker(list, NodeFilter.SHOW_TEXT, { acceptNode: (n) => (n.textContent.trim() ? NodeFilter.FILTER_ACCEPT : NodeFilter.FILTER_SKIP) }).nextNode()
			document.getSelection().collapse(text, 1)

			list.dispatchEvent(new MouseEvent('click', { bubbles: true, detail: 1 }))

			expect(document.getSelection().rangeCount).toBe(1)
			expect(document.getSelection().anchorNode).toBe(text)
		}
	})
})
