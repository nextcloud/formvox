import { describe, it, expect, beforeAll } from 'vitest'
import { compile } from 'sass'
import { fileURLToPath } from 'node:url'
import path from 'node:path'
import { brandingPalette } from '@/utils/contrast.js'

// The shared Markdown styles, under a stand-in for Nextcloud's own h2 rule and theme colours.
const TEXT = 'rgb(10, 20, 30)'
const MAIN_TEXT = 'rgb(1, 2, 3)'
const PRIMARY = 'rgb(200, 0, 0)'

beforeAll(() => {
	const style = document.createElement('style')
	style.textContent = 'h2 { font-size: 30px; margin-top: 24px; margin-bottom: 12px; }\n'
		+ compile(path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../src/styles/markdown.scss')).css
	document.head.appendChild(style)
})

const render = (classes, html) => {
	const host = document.createElement('div')
	host.innerHTML = `<div style="color: ${TEXT}; --color-main-text: ${MAIN_TEXT}; --color-primary-element: ${PRIMARY}">`
		+ `<div class="${classes}">${html}</div></div>`
	document.body.appendChild(host)
	return host.firstElementChild.firstElementChild
}

/** What the stylesheet declares for one exact selector; for values happy-dom cannot compute (color-mix, inherit). */
const declared = (selector, property) => {
	for (const sheet of document.styleSheets) {
		for (const rule of sheet.cssRules) {
			if (rule.selectorText?.split(',').map(s => s.trim()).includes(selector)) {
				const value = rule.style.getPropertyValue(property)
				if (value) {
					return value
				}
			}
		}
	}
	return ''
}

describe('styles/markdown.scss', () => {
	it('gives links the text colour, not the theme colour, and underlines them', () => {
		for (const classes of ['fv-markdown', 'fv-markdown fv-markdown--html']) {
			const link = getComputedStyle(render(classes, '<p><a href="https://example.org">link</a></p>').querySelector('a'))
			expect(link.color).toBe(TEXT)
			expect(link.textDecorationLine || link.textDecoration).toContain('underline')
		}
	})

	it('leaves the headings of an HTML block as Nextcloud draws them', () => {
		const bare = getComputedStyle(render('other', '<h2>Welcome</h2>').querySelector('h2'))
		const block = getComputedStyle(render('fv-markdown fv-markdown--html', '<p>Intro</p><h2>Welcome</h2>').querySelector('h2'))
		const description = getComputedStyle(render('fv-markdown', '<p>Intro</p><h2>Welcome</h2>').querySelector('h2'))

		expect(block.fontSize).toBe(bare.fontSize)
		expect(block.marginTop).toBe(bare.marginTop)
		expect(block.marginBottom).toBe(bare.marginBottom)
		expect(description.fontSize).not.toBe(bare.fontSize)
	})

	it('keeps a banner that is only a heading at its spacing', () => {
		const h2 = getComputedStyle(render('fv-markdown fv-markdown--html', '<h2>Welcome</h2>').querySelector('h2'))

		expect(h2.marginTop).toBe('24px')
		expect(h2.marginBottom).toBe('12px')
	})

	it('writes code in the main text colour on a tint of it, so it stands out on any surface', () => {
		const md = render('fv-markdown', '<p><code>inline</code></p><pre><code>block</code></pre>')

		expect(getComputedStyle(md.querySelector('p code')).color).toBe(MAIN_TEXT)
		expect(getComputedStyle(md.querySelector('pre')).color).toBe(MAIN_TEXT)
		expect(getComputedStyle(md).getPropertyValue('--fv-markdown-code-bg')).toMatch(/color-mix\(in srgb, currentColor \d+%, transparent\)/)
		expect(declared('.fv-markdown code', 'background')).toBe('var(--fv-markdown-code-bg)')
		expect(declared('.fv-markdown pre', 'background')).toBe('var(--fv-markdown-code-bg)')
	})

	it('takes a branding\'s code background, whose tint towards the text is this tint', () => {
		const percent = Number(getComputedStyle(render('fv-markdown', '')).getPropertyValue('--fv-markdown-code-bg').match(/currentColor (\d+)%/)[1])
		const towards = brandingPalette('#ffffff').codeBackground
		const host = document.createElement('div')
		host.style.setProperty('--formvox-code-bg', '#ffffff1f')
		host.innerHTML = '<div class="fv-markdown"><code>x</code></div>'
		document.body.appendChild(host)

		expect(getComputedStyle(host.firstElementChild).getPropertyValue('--fv-markdown-code-bg').trim()).toBe('#ffffff1f')

		expect(towards.slice(0, 7)).toBe(brandingPalette('#ffffff').text)
		expect(Math.round(parseInt(towards.slice(7), 16) / 2.55)).toBe(percent)
	})

	it('outlines code in block HTML instead, so it keeps the contrast of the block\'s own text', () => {
		expect(declared('.fv-markdown--html code', 'color')).toBe('inherit')
		expect(declared('.fv-markdown--html code', 'background')).toMatch(/^none\b/)
		expect(declared('.fv-markdown--html code', 'box-shadow')).toMatch(/inset .*currentColor/)
		expect(declared('.fv-markdown--html pre', 'box-shadow')).toMatch(/inset .*currentColor/)
	})

	it('outlines that code in the full text colour, as a mix of it falls under 3:1 next to text that reads', () => {
		// Half the text colour measured 2.70:1 on the darkest surface; the text colour itself reads at 4.5:1 or more.
		for (const selector of ['.fv-markdown--html code', '.fv-markdown--html pre']) {
			expect(declared(selector, 'box-shadow')).toMatch(/^inset 0(px)? 0(px)? 0(px)? 1px currentColor$/i)
		}
	})

	it('draws the quote bar in the text colour', () => {
		const quote = getComputedStyle(render('fv-markdown', '<blockquote>Quoted</blockquote>').querySelector('blockquote'))

		expect(quote.borderInlineStart).toContain('currentColor')
	})
})
