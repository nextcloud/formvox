import { beforeEach, describe, expect, it, vi } from 'vitest'

// The server's initial state for the public form page, under the keys PublicController provides.
const { states, createApp, mount } = vi.hoisted(() => {
	const mount = vi.fn()
	return {
		states: {},
		mount,
		createApp: vi.fn(() => ({ config: { globalProperties: {} }, mount })),
	}
})

vi.mock('@nextcloud/initial-state', () => ({
	loadState: (app, key, fallback) => (key in states ? states[key] : fallback),
}))
vi.mock('vue', async (importOriginal) => ({ ...(await importOriginal()), createApp }))
vi.mock('../src/views/Respond.vue', () => ({ default: { name: 'Respond' } }))

const start = async (state) => {
	Object.keys(states).forEach(key => delete states[key])
	Object.assign(states, { token: 'tok', fileId: 7, form: { title: 'Survey' }, branding: {} }, state)
	vi.resetModules()
	await import('../src/public.js')
	return createApp.mock.calls.at(-1)[1]
}

describe('public form page', () => {
	beforeEach(() => {
		createApp.mockClear()
		mount.mockClear()
	})

	// The key must match the server's, or an embed on another site is refused after the password (#178).
	it('hands the proof of the link password to the form', async () => {
		const props = await start({ passwordToken: '1700000000.proof' })

		expect(props).toMatchObject({ token: 'tok', fileId: 7, passwordToken: '1700000000.proof' })
		expect(mount).toHaveBeenCalledWith('#formvox-public')
	})

	it('gives a form without a password an empty proof', async () => {
		const props = await start({})

		expect(props.passwordToken).toBe('')
	})
})
