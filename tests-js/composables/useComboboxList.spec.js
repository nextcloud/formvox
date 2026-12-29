import { describe, it, expect, vi } from 'vitest'
import { ref, nextTick } from 'vue'
import { useComboboxList } from '@/composables/useComboboxList.js'

/**
 * The keyboard rules of a search field with results, apart from any component:
 * what each key does to the active result and the open list.
 */
describe('useComboboxList', () => {
	const setup = (items = ['a', 'b', 'c']) => {
		const options = ref(items)
		const term = ref('')
		const choose = vi.fn()
		const box = useComboboxList({ id: 'x', options, term, choose })
		const press = (key, init = {}) => {
			const event = new KeyboardEvent('keydown', { key, cancelable: true, ...init })
			box.onKeydown(event)
			return event
		}
		return { box, options, term, choose, press }
	}

	it('names the listbox and options after its id', () => {
		const { box } = setup()
		expect(box.listboxId).toBe('x-listbox')
		expect(box.optionId(2)).toBe('x-option-2')
	})

	it('Enter chooses the active option', () => {
		const { box, choose, press } = setup()
		press('ArrowDown')
		press('ArrowDown')
		expect(box.activeId.value).toBe('x-option-1')
		expect(press('Enter').defaultPrevented).toBe(true)
		expect(choose).toHaveBeenCalledWith('b')
	})

	it('ArrowUp with nothing active starts at the last option', () => {
		const { box, press } = setup()
		press('ArrowUp')
		expect(box.active.value).toBe(2)
	})

	it('leaves the arrow keys alone when there are no results', () => {
		const { box, press } = setup([])
		expect(press('ArrowDown').defaultPrevented).toBe(false)
		expect(box.expanded.value).toBe(false)
		expect(box.activeId.value).toBeUndefined()
	})

	it('Alt+ArrowDown opens a closed list on the first result', () => {
		const { box, press } = setup()
		press('Escape')
		expect(box.expanded.value).toBe(false)
		press('ArrowDown', { altKey: true })
		expect(box.expanded.value).toBe(true)
		expect(box.active.value).toBe(0)
	})

	it('ignores keys while an input method is composing text', () => {
		const { box, choose, press } = setup()
		press('ArrowDown')
		const enter = press('Enter', { isComposing: true })
		expect(enter.defaultPrevented).toBe(false)
		expect(choose).not.toHaveBeenCalled()
		expect(box.active.value).toBe(0)
	})

	it('typing opens a closed list again, with nothing active', async () => {
		const { box, term, press } = setup()
		press('ArrowDown')
		press('Escape')
		term.value = 'ab'
		await nextTick()
		expect(box.expanded.value).toBe(true)
		expect(box.active.value).toBe(-1)
	})

	it('makes the first result active as soon as results show, as Nextcloud\'s sharing search does', async () => {
		const { box, options, choose, press } = setup([])
		box.onFocus()
		options.value = ['d', 'e']
		await nextTick()
		expect(box.activeId.value).toBe('x-option-0')
		expect(press('Enter').defaultPrevented).toBe(true)
		expect(choose).toHaveBeenCalledWith('d')
	})

	it('the arrows move on from the first result', async () => {
		const { box, options, press } = setup([])
		box.onFocus()
		options.value = ['d', 'e', 'f']
		await nextTick()
		press('ArrowDown')
		expect(box.active.value).toBe(1)
		press('ArrowUp')
		press('ArrowUp')
		expect(box.active.value).toBe(2)
	})

	it('while typing, the older results are not Enter\'s to add until the new ones come in', async () => {
		const { box, options, term, choose, press } = setup([])
		box.onFocus()
		options.value = ['d', 'e']
		await nextTick()
		term.value = 'dx'
		await nextTick()
		expect(box.activeId.value).toBeUndefined()
		expect(press('Enter').defaultPrevented).toBe(false)
		expect(choose).not.toHaveBeenCalled()
		options.value = ['dx']
		await nextTick()
		expect(box.activeId.value).toBe('x-option-0')
	})

	it('makes no result active while the field does not have the focus', async () => {
		const { box, options } = setup([])
		options.value = ['d', 'e']
		await nextTick()
		expect(box.activeId.value).toBeUndefined()
	})

	it('leaving the field leaves nothing active, but the list open; coming back makes the first active again', async () => {
		const { box, press } = setup()
		box.onFocus()
		press('ArrowDown')
		press('ArrowDown')
		box.onBlur()
		expect(box.active.value).toBe(-1)
		expect(box.expanded.value).toBe(true)
		box.onFocus()
		expect(box.active.value).toBe(0)
	})

	it('coming back to a closed list leaves it closed', () => {
		const { box, press } = setup()
		box.onFocus()
		press('Escape')
		box.onBlur()
		box.onFocus()
		expect(box.expanded.value).toBe(false)
		expect(box.activeId.value).toBeUndefined()
	})
})
