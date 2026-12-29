import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import axios from '@nextcloud/axios'
import * as dialogs from '@nextcloud/dialogs'
import NewFormModal from '@/components/NewFormModal.vue'

/**
 * Characterization tests for NewFormModal — title/template state, the canSubmit
 * guard, the AI branch, and the create() payload emitted to the parent.
 */
describe('NewFormModal', () => {
	const mountModal = (props = {}) =>
		mount(NewFormModal, { props: { ...props } })

	beforeEach(() => {
		vi.restoreAllMocks()
		vi.spyOn(axios, 'get').mockResolvedValue({ data: {} })
	})

	it('defaults the title from the built-in template (blank → Untitled form)', async () => {
		const wrapper = mountModal({ initialTemplate: 'blank' })
		await flushPromises()
		expect(wrapper.get('[data-stub="NcTextField"]').attributes('value')).toBe('Untitled form')
	})

	it('uses the template-specific default title (survey → New survey)', async () => {
		const wrapper = mountModal({ initialTemplate: 'survey' })
		await flushPromises()
		expect(wrapper.get('[data-stub="NcTextField"]').attributes('value')).toBe('New survey')
	})

	it('shows the template label for the chosen template', async () => {
		const wrapper = mountModal({ initialTemplate: 'poll' })
		await flushPromises()
		expect(wrapper.text()).toContain('Poll')
	})

	it('does not render the AI section for a non-AI template', async () => {
		const wrapper = mountModal({ initialTemplate: 'blank' })
		await flushPromises()
		expect(wrapper.find('#ai-prompt-input').exists()).toBe(false)
		expect(wrapper.text()).toContain('Create')
	})

	it('renders the AI section and "Generate" label for the ai template', async () => {
		const wrapper = mountModal({ initialTemplate: 'ai' })
		await flushPromises()
		expect(wrapper.find('#ai-prompt-input').exists()).toBe(true)
		expect(wrapper.text()).toContain('Generate')
	})

	it('canSubmit: false with an empty title', async () => {
		const wrapper = mountModal({ initialTemplate: 'blank' })
		await flushPromises()
		wrapper.vm.title = ''
		await wrapper.vm.$nextTick()
		expect(wrapper.vm.canSubmit).toBe(false)
	})

	it('canSubmit: true with a title for a non-AI template', async () => {
		const wrapper = mountModal({ initialTemplate: 'blank' })
		await flushPromises()
		expect(wrapper.vm.title).toBeTruthy()
		expect(wrapper.vm.canSubmit).toBe(true)
	})

	it('canSubmit: false for AI when there is no description and no source file', async () => {
		const wrapper = mountModal({ initialTemplate: 'ai' })
		await flushPromises()
		// Title is defaulted, but AI needs a description or source.
		expect(wrapper.vm.title).toBeTruthy()
		expect(wrapper.vm.canSubmit).toBe(false)
	})

	it('canSubmit: true for AI once a description is entered', async () => {
		const wrapper = mountModal({ initialTemplate: 'ai' })
		await flushPromises()
		wrapper.vm.aiDescription = 'A survey about coffee'
		await wrapper.vm.$nextTick()
		expect(wrapper.vm.canSubmit).toBe(true)
	})

	it('emits close when Cancel is clicked', async () => {
		const wrapper = mountModal({ initialTemplate: 'blank' })
		await flushPromises()
		const cancel = wrapper.findAllComponents({ name: 'NcButton' })
			.find((b) => b.text().includes('Cancel'))
		await cancel.vm.$emit('click')
		expect(wrapper.emitted('close')).toBeTruthy()
	})

	it('posts the title/path and emits created with the server payload (blank template)', async () => {
		const post = vi.spyOn(axios, 'post').mockResolvedValue({ data: { fileId: 42, title: 'Untitled form' } })
		const wrapper = mountModal({ initialTemplate: 'blank' })
		await flushPromises()

		await wrapper.vm.create()
		await flushPromises()

		expect(post).toHaveBeenCalledWith('/apps/formvox/api/forms', {
			title: 'Untitled form',
			path: '',
			template: null,
			adminTemplateId: null,
		})
		expect(wrapper.emitted('created')).toEqual([[{ fileId: 42, title: 'Untitled form' }]])
	})

	it('passes the built-in template id in the create payload (survey)', async () => {
		const post = vi.spyOn(axios, 'post').mockResolvedValue({ data: { fileId: 1 } })
		const wrapper = mountModal({ initialTemplate: 'survey' })
		await flushPromises()

		await wrapper.vm.create()
		await flushPromises()

		expect(post).toHaveBeenCalledWith('/apps/formvox/api/forms', expect.objectContaining({
			template: 'survey',
			adminTemplateId: null,
		}))
	})

	it('splits an admin: template id into adminTemplateId', async () => {
		// onMounted fetches templates for admin ids
		axios.get.mockResolvedValue({ data: { templates: [{ id: 'abc', title: 'Admin Tpl' }] } })
		const post = vi.spyOn(axios, 'post').mockResolvedValue({ data: { fileId: 2 } })
		const wrapper = mountModal({ initialTemplate: 'admin:abc' })
		await flushPromises()

		expect(wrapper.get('[data-stub="NcTextField"]').attributes('value')).toBe('Admin Tpl')

		await wrapper.vm.create()
		await flushPromises()

		expect(post).toHaveBeenCalledWith('/apps/formvox/api/forms', expect.objectContaining({
			template: null,
			adminTemplateId: 'abc',
		}))
	})

	it('cannot be closed while it creates, so Esc does not hide it from the app', async () => {
		const wrapper = mountModal({ initialTemplate: 'blank' })
		await flushPromises()
		const modal = () => wrapper.findComponent({ name: 'NcModal' })
		expect(modal().vm.$attrs['no-close']).toBe(false)
		wrapper.vm.creating = true
		await flushPromises()
		expect(modal().vm.$attrs['no-close']).toBe(true)
	})

	describe('while the AI writes the form', () => {
		afterEach(() => vi.useRealTimers())

		const startAi = async () => {
			vi.useFakeTimers()
			vi.spyOn(axios, 'post').mockResolvedValue({ data: { taskId: 7 } })
			const poll = vi.spyOn(axios, 'get').mockResolvedValue({ data: { status: 2 } })
			const wrapper = mountModal({ initialTemplate: 'ai' })
			await flushPromises()
			wrapper.vm.title = 'Coffee'
			wrapper.vm.aiDescription = 'A survey about coffee'
			wrapper.vm.create()
			await flushPromises()
			return { wrapper, poll }
		}

		it('can be closed, and leaves the form to the notification', async () => {
			const showSuccess = vi.spyOn(dialogs, 'showSuccess')
			const { wrapper, poll } = await startAi()
			const modal = wrapper.findComponent({ name: 'NcModal' })
			expect(wrapper.vm.creating).toBe(true)
			expect(modal.vm.$attrs['no-close']).toBe(false)
			await vi.advanceTimersByTimeAsync(4000)
			const pollsBefore = poll.mock.calls.length
			expect(pollsBefore).toBeGreaterThan(0)

			wrapper.vm.onCloseAttempt()
			expect(wrapper.emitted('close')).toHaveLength(1)
			expect(showSuccess).toHaveBeenCalledWith('AI is still generating. You will be notified when ready.')
			// The dialog stops asking; the server finishes the form on its own.
			await vi.advanceTimersByTimeAsync(20000)
			expect(poll.mock.calls.length).toBe(pollsBefore)
		})

		it('starts no polling when the start answers after the dialog closed', async () => {
			vi.useFakeTimers()
			let answer
			vi.spyOn(axios, 'post').mockReturnValue(new Promise((resolve) => { answer = resolve }))
			const poll = vi.spyOn(axios, 'get').mockResolvedValue({ data: { status: 2 } })
			const wrapper = mountModal({ initialTemplate: 'ai' })
			await flushPromises()
			const pollsBefore = poll.mock.calls.length
			wrapper.vm.title = 'Coffee'
			wrapper.vm.aiDescription = 'A survey about coffee'
			wrapper.vm.create()
			wrapper.vm.onCloseAttempt()
			answer({ data: { taskId: 7 } })
			await flushPromises()
			await vi.advanceTimersByTimeAsync(20000)
			expect(poll.mock.calls.length).toBe(pollsBefore)
		})

		it('has a Cancel that works while the AI writes, closing as Esc does', async () => {
			const { wrapper } = await startAi()
			const cancel = wrapper.findAll('[data-stub="NcButton"]').find(button => button.text() === 'Cancel')
			// The stub renders the prop as text.
			expect(cancel.attributes('disabled')).toBe('false')
			await cancel.trigger('click')
			expect(wrapper.emitted('close')).toHaveLength(1)
			expect(wrapper.vm.creating).toBe(false)
		})

		it('shows a failed start as an error once it is closed', async () => {
			vi.useFakeTimers()
			let fail
			vi.spyOn(axios, 'post').mockReturnValue(new Promise((_resolve, reject) => { fail = reject }))
			const showError = vi.spyOn(dialogs, 'showError')
			const wrapper = mountModal({ initialTemplate: 'ai' })
			await flushPromises()
			wrapper.vm.title = 'Coffee'
			wrapper.vm.aiDescription = 'A survey about coffee'
			wrapper.vm.create()
			wrapper.vm.onCloseAttempt()
			fail({ response: { data: { error: 'No AI provider' } } })
			await flushPromises()
			expect(showError).toHaveBeenCalledWith('No AI provider')
		})
	})

	it('keeps Cancel disabled while a plain form is created', async () => {
		const wrapper = mountModal({ initialTemplate: 'blank' })
		await flushPromises()
		wrapper.vm.creating = true
		await flushPromises()
		const cancel = wrapper.findAll('[data-stub="NcButton"]').find(button => button.text() === 'Cancel')
		expect(cancel.attributes('disabled')).toBe('true')
	})

	it('onCloseAttempt emits close only when not creating', async () => {
		const wrapper = mountModal({ initialTemplate: 'blank' })
		await flushPromises()
		wrapper.vm.onCloseAttempt()
		expect(wrapper.emitted('close')).toBeTruthy()
	})
})
