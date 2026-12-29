import { describe, it, expect, afterEach } from 'vitest'
import { readFileSync } from 'node:fs'
import path from 'node:path'
import { readThemeColours } from '@/utils/themeColours.js'

const theme = {
	'--color-primary-element': '#00679e',
	'--color-main-text': '#222222',
	'--color-main-background': '#ffffff',
	'--color-background-dark': '#ededed',
	'--color-background-hover': '#f5f5f5',
	// Nextcloud's brand blue behind its own login and public pages.
	'--color-background-plain': '#00679e',
	'--color-background-plain-text': '#ffffff',
}
const setTheme = (colours) => Object.entries(colours).forEach(([name, value]) => document.body.style.setProperty(name, value))

describe('readThemeColours', () => {
	afterEach(() => {
		document.body.removeAttribute('style')
		document.head.querySelectorAll('style[data-test]').forEach((style) => style.remove())
	})

	it("takes the theme's neutral grey as the page, not its brand blue", () => {
		setTheme(theme)
		expect(readThemeColours()).toEqual({
			accent: '#00679e',
			text: '#222222',
			surfaces: ['#ffffff', '#ededed', '#f5f5f5'],
			page: '#ededed',
		})
	})

	it('takes the dark grey of a dark theme as the page', () => {
		setTheme({ ...theme, '--color-main-background': '#171717', '--color-background-dark': '#292929', '--color-main-text': '#EBEBEB' })
		expect(readThemeColours().page).toBe('#292929')
	})

	it('falls back to the card colour where the theme has no grey', () => {
		setTheme({ ...theme, '--color-background-dark': '' })
		expect(readThemeColours().page).toBe('#ffffff')
	})

	it('reads the same page and page text that public.css paints', () => {
		const style = document.createElement('style')
		style.dataset.test = ''
		style.textContent = readFileSync(path.join(process.cwd(), 'css/public.css'), 'utf8')
		document.head.appendChild(style)
		setTheme(theme)
		const painted = getComputedStyle(document.body)
		expect(painted.getPropertyValue('--formvox-page-bg').trim()).toBe(readThemeColours().page)
		expect(painted.getPropertyValue('--formvox-page-text').trim()).toBe('#222222')
	})

	it("paints the Branding preview's page as public.css paints the form's", () => {
		const source = readFileSync(path.join(process.cwd(), 'src/components/pagebuilder/PageBuilder.vue'), 'utf8')
		const declarations = /\.preview-container \{([^}]*)\}/.exec(source)[1]
		const style = document.createElement('style')
		style.dataset.test = ''
		style.textContent = `.probe-preview {${declarations}}`
		document.head.appendChild(style)
		const preview = document.createElement('div')
		preview.className = 'probe-preview'
		document.body.appendChild(preview)
		setTheme({ ...theme, '--color-main-background': '#171717', '--color-background-dark': '#292929', '--color-main-text': '#ebebeb' })
		const painted = getComputedStyle(preview)
		expect(painted.getPropertyValue('--formvox-page-bg').trim()).toBe('#292929')
		expect(painted.getPropertyValue('--formvox-page-text').trim()).toBe('#ebebeb')
		preview.remove()
	})
})
