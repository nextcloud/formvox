import { describe, it, expect, beforeEach, afterEach } from 'vitest'
import fs from 'node:fs'
import { fileURLToPath } from 'node:url'
import path from 'node:path'

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..')
const read = (...parts) => fs.readFileSync(path.join(root, ...parts), 'utf8')
const vue = 'node_modules/@nextcloud/vue/dist'

// Nextcloud's fade, and the unitless 0 its reduced-motion theme puts in its place (by system setting or by its own).
const NEXTCLOUD = ':root { --animation-quick: 100ms; }\n'
	+ '@media (prefers-reduced-motion: reduce) { :root { --animation-quick: 0; } }\n'
	+ '[data-theme-reduced-motion] { --animation-quick: 0; }\n'

const POPOVER = read(vue, 'assets/NcPopover.css')
const STYLES = NEXTCLOUD + POPOVER + read('src/styles/menus.css')

// NcPopover's classes for a shown popper (its module hash and theme name change with the library version).
const [, moduleClass, themeClass] = POPOVER.match(/\.(_ncPopover_\w+)\.(v-popper--theme-[\w-]+)\.v-popper__popper\.v-popper__popper--shown/)

// The class NcActions gives its menu, from the installed library, so a rename there fails here and not only in a browser.
const chunkOf = (component) => {
	const dir = path.join(vue, 'components', component)
	return path.join(dir, read(dir, 'index.mjs').match(/from "(\.[^"]+\.mjs)"/)[1])
}
const actionsSource = read(chunkOf('NcActions'))
const baseClasses = [...actionsSource.matchAll(/popoverBaseClass: "([^"]+)"/g)].map(([, name]) => name)

// A fresh sheet per test: happy-dom keeps computed styles across a change of the reduced-motion setting.
beforeEach(() => {
	const style = document.createElement('style')
	style.textContent = STYLES
	document.head.appendChild(style)
})

afterEach(() => {
	window.happyDOM.settings.device.prefersReducedMotion = 'no-preference'
	document.body.removeAttribute('data-theme-reduced-motion')
	document.querySelectorAll('style, .v-popper__popper').forEach(el => el.remove())
})

/** How long an open NcActions menu fades in, in ms: the classes NcPopover and floating-vue give it. */
const menuFade = () => {
	const popper = document.createElement('div')
	popper.className = `v-popper__popper ${moduleClass} ${themeClass} ${baseClasses[0]} v-popper__popper--shown`
	document.body.appendChild(popper)
	const durations = [...getComputedStyle(popper).transition.matchAll(/(\d*\.?\d+)(ms|s)\b/g)].map(([, n, unit]) => Number(n) * (unit === 's' ? 1000 : 1))
	return Math.max(0, ...durations)
}

describe('the installed NcActions', () => {
	it('gives its menu one class, which NcPopover puts on the popper', () => {
		expect(baseClasses).toHaveLength(1)
		expect(read(chunkOf('NcPopover'))).toMatch(/popperClass: \[[^\]]*\$props\.popoverBaseClass\]/)
	})
})

// NcActions moves the focus into its menu when NcPopover reports the fade ended; no fade, no focus.
describe('src/styles/menus.css: the menus under reduced motion', () => {
	it('keep a fade that ends when the system asks for reduced motion', () => {
		window.happyDOM.settings.device.prefersReducedMotion = 'reduce'
		expect(menuFade()).toBeGreaterThan(0)
		expect(menuFade()).toBeLessThanOrEqual(1)
	})

	it('keep a fade that ends under Nextcloud\'s own motion sickness reduction', () => {
		document.body.setAttribute('data-theme-reduced-motion', '')
		expect(menuFade()).toBeGreaterThan(0)
		expect(menuFade()).toBeLessThanOrEqual(1)
	})

	it('keep Nextcloud\'s own fade otherwise', () => {
		expect(menuFade()).toBe(100)
	})
})

// Every page's bundle, from webpack's entries; files only adds FormVox to the Files app's own menus.
const entries = [...read('webpack.config.js').match(/entry: \{([^}]*)\}/)[1].matchAll(/(\w+): '([^']+)'/g)]
	.map(([, name, file]) => [name, file])
	.filter(([name]) => name !== 'files')

describe('every FormVox page', () => {
	it('is found among webpack\'s entries', () => {
		expect(entries.map(([name]) => name)).toEqual(expect.arrayContaining(['main', 'editor', 'results', 'public', 'admin']))
	})

	it.each(entries)('%s loads src/styles/menus.css', (name, file) => {
		expect(read(file)).toMatch(/^import '\.\/styles\/menus\.css';$/m)
	})
})
