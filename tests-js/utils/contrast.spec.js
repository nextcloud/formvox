import { describe, it, expect } from 'vitest'
import { parseHex, relativeLuminance, readableForeground, pageBackground, contrastBetween, brandingPalette, readableText, blackOrWhite, shadeUntilReadable, accentColours, textOnFill, ownTextOn, blockStyles, brandingTokens, codeBackground } from '@/utils/contrast.js'

const ratio = (a, b) => (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05)

describe('parseHex', () => {
	it('parses six-digit hex', () => {
		expect(parseHex('#fff8f0')).toEqual([255, 248, 240])
	})

	it('expands three-digit hex', () => {
		expect(parseHex('#abc')).toEqual([170, 187, 204])
	})

	it('accepts hex without the leading hash', () => {
		expect(parseHex('d8a906')).toEqual([216, 169, 6])
	})

	it.each([
		['rebeccapurple', 'a named colour'],
		['rgb(1, 2, 3)', 'an rgb() function'],
		['var(--color-primary-element)', 'a CSS variable'],
		['#12345', 'a five-digit value'],
		['#gggggg', 'non-hex characters'],
		['', 'an empty string'],
		[null, 'null'],
		[undefined, 'undefined'],
		[42, 'a number'],
	])('returns null for %s (%s)', (input) => {
		expect(parseHex(input)).toBeNull()
	})
})

describe('relativeLuminance', () => {
	it('is 0 for black and 1 for white', () => {
		expect(relativeLuminance('#000000')).toBeCloseTo(0, 5)
		expect(relativeLuminance('#ffffff')).toBeCloseTo(1, 5)
	})

	it('weights green above red above blue', () => {
		// The eye is far more sensitive to green, so channels of equal magnitude
		// do not have equal perceived brightness.
		expect(relativeLuminance('#00ff00')).toBeGreaterThan(relativeLuminance('#ff0000'))
		expect(relativeLuminance('#ff0000')).toBeGreaterThan(relativeLuminance('#0000ff'))
	})

	it('returns null for a colour it cannot parse', () => {
		expect(relativeLuminance('rebeccapurple')).toBeNull()
	})
})

describe('readableForeground', () => {
	it('picks dark text on a light background', () => {
		expect(readableForeground('#ffffff')).toBe('#1a1a1a')
		expect(readableForeground('#fff8f0')).toBe('#1a1a1a')
	})

	it('picks light text on a dark background', () => {
		expect(readableForeground('#000000')).toBe('#ffffff')
		expect(readableForeground('#102030')).toBe('#ffffff')
	})

	it('picks by contrast ratio, not by a luminance threshold', () => {
		// #d8a906 (the amber from #142) has luminance 0.43. A "below 0.5 means
		// light text" rule picks white at 2.19:1 — under the WCAG AA minimum of
		// 4.5:1 — where black scores 9.60:1. This is the case that makes a
		// luminance threshold the wrong tool.
		expect(readableForeground('#d8a906')).toBe('#1a1a1a')
	})

	it('always picks whichever foreground has the better contrast', () => {
		// A spread of hues and lightnesses, including the midtones where the
		// choice is least obvious.
		const backgrounds = [
			'#ffffff', '#000000', '#fff8f0', '#d8a906', '#808080', '#7f7f7f',
			'#0082c9', '#ff0000', '#00ff00', '#0000ff', '#102030', '#c0ffee',
			'#767676', '#777777', '#595959',
		]

		for (const background of backgrounds) {
			const chosen = readableForeground(background)
			const rejected = chosen === '#1a1a1a' ? '#ffffff' : '#1a1a1a'
			const bg = relativeLuminance(background)
			expect(
				ratio(bg, relativeLuminance(chosen)),
				`${background}: chose ${chosen} over ${rejected}`,
			).toBeGreaterThanOrEqual(ratio(bg, relativeLuminance(rejected)))
		}
	})

	it('reaches WCAG AA on colours where AA is reachable at all', () => {
		// Plenty of midtones cannot reach 4.5:1 against either black or white.
		// #808080 tops out at 4.41:1, and Nextcloud's own default blue #0082c9
		// at 4.17:1. That is a property of those colours rather than of this
		// function, and an argument for not offering a free colour field: a
		// picker will happily accept a value whose text can never be compliant.
		const reachable = ['#ffffff', '#000000', '#fff8f0', '#d8a906', '#102030']

		for (const background of reachable) {
			const foreground = readableForeground(background)
			const contrast = ratio(relativeLuminance(background), relativeLuminance(foreground))
			expect(contrast, `${background} on ${foreground}`).toBeGreaterThanOrEqual(4.5)
		}
	})

	it('returns null for a colour it cannot parse, so the caller leaves the token alone', () => {
		expect(readableForeground('var(--color-main-background)')).toBeNull()
	})
})

describe('pageBackground', () => {
	it('darkens a light card so the page sits just behind it', () => {
		// The reporter's cream #fff8f0 is light, so the page is a touch darker —
		// the cards stay visible instead of floating on the theme colour (#142).
		const page = pageBackground('#fff8f0')
		expect(page).not.toBeNull()
		expect(relativeLuminance(page)).toBeLessThan(relativeLuminance('#fff8f0'))
	})

	it('lightens a dark card so the page sits just behind it', () => {
		const page = pageBackground('#1a2b3c')
		expect(page).not.toBeNull()
		expect(relativeLuminance(page)).toBeGreaterThan(relativeLuminance('#1a2b3c'))
	})

	it('stays close to the card colour rather than a full shade', () => {
		// A small shift: the page should read as the same family as the card,
		// not black or white. Cream #fff8f0 must not collapse toward grey.
		const page = pageBackground('#fff8f0')
		const [r, g, b] = parseHex(page)
		// Still clearly warm and light, just dimmer than the card.
		expect(r).toBeGreaterThan(220)
		expect(r).toBeGreaterThan(b) // warmth preserved (more red than blue)
	})

	it('returns null for a colour it cannot parse', () => {
		expect(pageBackground('var(--color-main-background)')).toBeNull()
	})
})

describe('contrastBetween', () => {
	it('is 21:1 for black on white and 1:1 for a colour on itself', () => {
		expect(contrastBetween('#000000', '#ffffff')).toBeCloseTo(21, 5)
		expect(contrastBetween('#fff8f0', '#fff8f0')).toBe(1)
	})

	it('returns null for a colour it cannot parse', () => {
		expect(contrastBetween('#fff', 'var(--color-main-text)')).toBeNull()
	})
})

describe('brandingPalette', () => {
	// The backgrounds of the presets in the branding editor (PageBuilder.vue).
	const presets = ['#ffffff', '#171717', '#e8f4f8', '#f1faee', '#fff8f0', '#faf5ff', '#1e1e2e']

	it.each(presets)('keeps every text readable on every surface of %s', (background) => {
		// Secondary surfaces left on the theme measured 1.2:1 under it.
		const p = brandingPalette(background)
		for (const surface of [p.background, p.backgroundSecondary, p.backgroundHover, p.page]) {
			expect(contrastBetween(p.text, surface)).toBeGreaterThanOrEqual(4.5)
			expect(contrastBetween(p.textSecondary, surface)).toBeGreaterThanOrEqual(4.5)
		}
	})

	it('makes the secondary text softer than the text, where there is room', () => {
		const p = brandingPalette('#ffffff')
		expect(p.textSecondary).not.toBe(p.text)
		expect(contrastBetween(p.textSecondary, p.background)).toBeLessThan(contrastBetween(p.text, p.background))
	})

	it('shades the secondary surfaces from the card towards its text', () => {
		const light = brandingPalette('#fff8f0')
		expect(relativeLuminance(light.backgroundSecondary)).toBeLessThan(relativeLuminance('#fff8f0'))
		const dark = brandingPalette('#1e1e2e')
		expect(relativeLuminance(dark.backgroundSecondary)).toBeGreaterThan(relativeLuminance('#1e1e2e'))
	})

	it('tells native controls whether the card is light or dark', () => {
		expect(brandingPalette('#fff8f0').colorScheme).toBe('light')
		expect(brandingPalette('#1e1e2e').colorScheme).toBe('dark')
	})

	it('falls back to the text colour on a midtone where nothing softer passes', () => {
		const p = brandingPalette('#7c7c7c')
		expect(p.textSecondary).toBe(p.text)
		expect(contrastBetween(p.text, '#7c7c7c')).toBeGreaterThanOrEqual(4.5)
	})

	it('returns null for a colour it cannot parse', () => {
		expect(brandingPalette('rebeccapurple')).toBeNull()
	})
})

// Every 15th step per channel: 5832 backgrounds, the midtones included.
const grid = (step) => {
	const colours = []
	for (let r = 0; r < 256; r += step) {
		for (let g = 0; g < 256; g += step) {
			for (let b = 0; b < 256; b += step) {
				colours.push('#' + [r, g, b].map((v) => v.toString(16).padStart(2, '0')).join(''))
			}
		}
	}
	return colours
}
const cardOf = (p) => [p.background, p.backgroundSecondary, p.backgroundHover]

/** An #rrggbbaa tint laid over a surface; with `text`, each channel a step towards it, as a browser may round. */
const codeOn = (surface, tint, text = null) => {
	const [under, over, towards] = [surface, tint.slice(0, 7), text].map(parseHex)
	const alpha = parseInt(tint.slice(7), 16) / 255
	return '#' + under.map((c, i) => {
		const blended = Math.round(c + (over[i] - c) * alpha)
		return (towards ? blended + Math.sign(towards[i] - blended) : blended).toString(16).padStart(2, '0')
	}).join('')
}

describe('readableText', () => {
	it('keeps the usual text colours where they reach 4.5:1', () => {
		expect(readableText('#ffffff')).toBe('#1a1a1a')
		expect(readableText('#1e1e2e')).toBe('#ffffff')
	})

	it('falls back to pure black on midtones where #1a1a1a and white both fall short', () => {
		// #0082c9 measured 4.17:1 with either.
		for (const background of ['#0082c9', '#808080', '#c35f41']) {
			expect(readableText(background)).toBe('#000000')
			expect(contrastBetween(readableText(background), background)).toBeGreaterThanOrEqual(4.5)
		}
	})

	it('returns null for a colour it cannot parse', () => {
		expect(readableText('var(--color-main-background)')).toBeNull()
	})
})

describe('blackOrWhite', () => {
	it('reaches 4.58:1 on every colour', () => {
		for (const background of grid(15)) {
			expect(contrastBetween(blackOrWhite(background), background), background).toBeGreaterThanOrEqual(4.58)
		}
	})

	it('returns null for a colour it cannot parse', () => {
		expect(blackOrWhite('red')).toBeNull()
	})
})

describe('shadeUntilReadable', () => {
	it('keeps a colour that already reads', () => {
		expect(shadeUntilReadable('#006494', '#1a1a1a', ['#ffffff'], 4.5)).toBe('#006494')
	})

	it('moves towards the target only as far as needed', () => {
		const shade = shadeUntilReadable('#ffeb3b', '#1a1a1a', ['#ffffff'], 4.5)
		expect(contrastBetween(shade, '#ffffff')).toBeGreaterThanOrEqual(4.5)
		expect(shade).not.toBe('#1a1a1a')
	})
})

// Thousands of colours per test: fine in Vitest, but slow under Stryker's instrumentation on the CI runner.
describe('brandingPalette on any background', { timeout: 30000 }, () => {
	it('keeps every text at 4.5:1 on the card and its shaded surfaces', () => {
		// Midtone cards are where the usual text colours fall short, on the card or on a surface shaded towards the text.
		for (const background of grid(15)) {
			const p = brandingPalette(background)
			for (const surface of cardOf(p)) {
				expect(contrastBetween(p.text, surface), `text on ${background}`).toBeGreaterThanOrEqual(4.5)
				expect(contrastBetween(p.textSecondary, surface), `secondary text on ${background}`).toBeGreaterThanOrEqual(4.5)
			}
		}
	})

	it('keeps the asterisk at 4.5:1, field borders at 3:1 and the page text at 4.5:1', () => {
		for (const background of grid(15)) {
			const p = brandingPalette(background)
			for (const surface of cardOf(p)) {
				expect(contrastBetween(p.required, surface), `asterisk on ${background}`).toBeGreaterThanOrEqual(4.5)
				expect(contrastBetween(p.borderStrong, surface), `field border on ${background}`).toBeGreaterThanOrEqual(3)
			}
			expect(contrastBetween(p.pageText, p.page), `page text on ${background}`).toBeGreaterThanOrEqual(4.5)
		}
	})

	it('keeps the chosen card and the page derived from it as they are', () => {
		for (const background of ['#ffffff', '#fff8f0', '#1e1e2e', '#999999', '#808080', '#0b1f3a']) {
			const p = brandingPalette(background)
			expect(p.background).toBe(background)
			expect(p.page).toBe(pageBackground(background))
		}
	})

	it('keeps the asterisk red where the card leaves room for it', () => {
		for (const background of ['#ffffff', '#fff8f0', '#1e1e2e']) {
			const [r, g, b] = parseHex(brandingPalette(background).required)
			expect(r, background).toBeGreaterThan(g + 60)
			expect(r, background).toBeGreaterThan(b + 60)
		}
	})

	it('keeps code at 4.5:1 on the card and its shaded surfaces, also where the browser blends its tint a channel off', () => {
		for (const background of grid(15)) {
			const p = brandingPalette(background)
			for (const surface of cardOf(p)) {
				expect(contrastBetween(p.text, codeOn(surface, p.codeBackground, p.text)), `code on ${surface} of ${background}`).toBeGreaterThanOrEqual(4.5)
			}
		}
	})

	it('sets code off from every surface it sits on, a tint away from the text at least as much as one towards it', () => {
		for (const background of grid(15)) {
			const p = brandingPalette(background)
			const away = p.codeBackground.slice(0, 7) !== p.text
			for (const surface of cardOf(p)) {
				expect(contrastBetween(surface, codeOn(surface, p.codeBackground)), `code on ${surface} of ${background}`).toBeGreaterThanOrEqual(away ? 1.1 : 1.09)
			}
		}
	})

	it('tints code on a mid-tone card away from its text, where a tint towards it took code in an info block or section to 3.73:1', () => {
		for (const background of ['#e53935', '#808080', '#FF6600']) {
			const p = brandingPalette(background)
			// The info block is the card's hover surface, a section its secondary one; the tint is the one towards the text.
			expect(Math.min(...cardOf(p).map((surface) => contrastBetween(p.text, codeOn(surface, p.text + '1f')))), background).toBeLessThan(4.5)
			expect(p.codeBackground.slice(0, 7), background).toBe('#ffffff')
			for (const surface of cardOf(p)) {
				expect(contrastBetween(p.text, codeOn(surface, p.codeBackground)), `code on ${surface} of ${background}`).toBeGreaterThanOrEqual(5)
			}
		}
	})

	it('tints code towards its text where that reads, as without branding, and darker behind light text where not', () => {
		expect(brandingPalette('#ffffff').codeBackground).toBe('#1a1a1a1f')
		expect(brandingPalette('#1e1e2e').codeBackground).toBe('#ffffff1f')
		expect(brandingPalette('#757575').codeBackground).toBe('#0000001f')
	})

	it('tints code away from its text by at most 28%, which magenta takes', () => {
		const alphas = grid(15).map((background) => parseInt(brandingPalette(background).codeBackground.slice(7), 16))
		expect(Math.max(...alphas)).toBe(0x47)
		expect(brandingPalette('#ff00ff').codeBackground).toBe('#ffffff47')
	})

	it('stops code\'s tint at 28% also where no tint would set it off', () => {
		// Grey text on white: a tint of it takes code under 4.5:1, and white away from it never shows.
		expect(codeBackground(['#ffffff'], '#767676')).toBe('#ffffff47')
	})

	it('chooses the page text for the page, which can lie on the other side of the midtones', () => {
		// The card takes white text, the lighter page needs black.
		const p = brandingPalette('#707070')
		expect(p.text).toBe('#ffffff')
		expect(contrastBetween(p.text, p.page)).toBeLessThan(4.5)
		expect(contrastBetween(p.pageText, p.page)).toBeGreaterThanOrEqual(4.5)
	})
})

describe('accentColours', () => {
	const white = brandingPalette('#ffffff')

	it('keeps an accent that reads on the card as the ink', () => {
		const ocean = brandingPalette('#e8f4f8')
		expect(accentColours('#006494', cardOf(ocean), ocean.text).ink).toBe('#006494')
	})

	it('shades an accent that does not read until it does, and gives every fill readable text', () => {
		for (const accent of ['#ffeb3b', '#0082c9', '#e07a5f', '#ffffff']) {
			const colours = accentColours(accent, cardOf(white), white.text)
			for (const surface of cardOf(white)) {
				expect(contrastBetween(colours.ink, surface), accent).toBeGreaterThanOrEqual(4.5)
			}
			expect(contrastBetween(colours.text, accent), accent).toBeGreaterThanOrEqual(4.58)
			expect(contrastBetween(colours.inkText, colours.ink), accent).toBeGreaterThanOrEqual(4.58)
		}
	})

	it('shades towards the light text on a dark card', () => {
		const navy = brandingPalette('#0b1f3a')
		const { ink } = accentColours('#1e3a8a', cardOf(navy), navy.text)
		expect(relativeLuminance(ink)).toBeGreaterThan(relativeLuminance('#1e3a8a'))
		expect(contrastBetween(ink, '#0b1f3a')).toBeGreaterThanOrEqual(4.5)
	})

	it('returns null when a colour cannot be parsed, as with a theme colour that is not hex', () => {
		expect(accentColours('#0082c9', [null], '#222222')).toBeNull()
		expect(accentColours(null, ['#ffffff'], '#222222')).toBeNull()
		expect(accentColours('#0082c9', [], '#222222')).toBeNull()
	})
})

describe('textOnFill', () => {
	it('keeps a chosen text colour that reads on the fill', () => {
		expect(textOnFill('#00679e', '#ffffff')).toBe('#ffffff')
	})

	it('replaces a chosen text colour that does not read, and picks one where none was chosen', () => {
		expect(textOnFill('#ffeb3b', '#ffffff')).toBe('#000000')
		expect(textOnFill('#0082c9')).toBe('#000000')
	})

	it('returns null for a fill it cannot parse', () => {
		expect(textOnFill('var(--color-primary-element)', '#ffffff')).toBeNull()
	})
})

describe('ownTextOn', () => {
	it("keeps the owner's colour where it reads, and where the surface is unknown", () => {
		expect(ownTextOn('#1d3557', '#f0f0f0')).toBe('#1d3557')
		expect(ownTextOn('#1d3557', null)).toBe('#1d3557')
	})

	it('shades a colour that does not read until it does, on light and dark pages', () => {
		for (const [colour, surface] of [['#1d3557', '#00679e'], ['#333333', '#00679e'], ['#ffeb3b', '#ffffff'], ['#1a1a1a', '#171717']]) {
			expect(contrastBetween(ownTextOn(colour, surface), surface), `${colour} on ${surface}`).toBeGreaterThanOrEqual(4.5)
		}
	})

	it('is null for what is not a hex colour', () => {
		expect(ownTextOn('navy', '#ffffff')).toBeNull()
		expect(ownTextOn('', '#ffffff')).toBeNull()
	})
})

describe('blockStyles', () => {
	const theme = { accent: '#00679e', text: '#222222', surfaces: ['#ffffff', '#ededed', '#f5f5f5'], page: '#00679e' }

	it('gives blocks the theme page and accent while nothing is branded', () => {
		const styles = blockStyles({ fontFamily: 'default' }, {}, theme, false)
		expect(styles).toMatchObject({ fontFamily: 'default', primaryColor: '', backgroundColor: '', plain: false, page: '#00679e', themeAccent: '#00679e' })
	})

	it('gives blocks the branded page, and the ink where the accent is drawn on a branded card', () => {
		const globalStyles = { backgroundColor: '#fff8f0' }
		const tokens = brandingTokens(globalStyles, theme)
		const styles = blockStyles(globalStyles, tokens, theme, false)
		expect(styles.page).toBe(tokens['--formvox-page-bg'])
		expect(styles.themeAccent).toBe(tokens['--formvox-accent-ink'])
	})

	it('drops every colour under high contrast, and colours that are not hex', () => {
		expect(blockStyles({ primaryColor: '#ffeb3b', backgroundColor: '#000080' }, {}, theme, true)).toMatchObject({ primaryColor: '', backgroundColor: '', plain: true })
		expect(blockStyles({ primaryColor: 'yellow', backgroundColor: 'navy' }, {}, theme, false)).toMatchObject({ primaryColor: '', backgroundColor: '' })
	})
})
