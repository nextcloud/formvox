import { describe, it, expect } from 'vitest'
import table from '../../tests/fixtures/branding-tokens-cases.json'
import { blackOrWhite, brandingTokens, contrastBetween, isHexColour } from '@/utils/contrast.js'

const BRANDINGS = [
	{ primaryColor: '#0082c9', backgroundColor: '#ffffff' },
	{ primaryColor: '#0082c9', backgroundColor: '#171717' },
	{ primaryColor: '#e07a5f', backgroundColor: '#fff8f0' },
	{ primaryColor: '#818cf8', backgroundColor: '#1e1e2e' },
	{ primaryColor: '#ffeb3b', backgroundColor: '#ffffff' },
	{ primaryColor: '#0082c9', backgroundColor: '#808080' },
	{ primaryColor: '#1e3a8a', backgroundColor: '#0b1f3a' },
	{ primaryColor: '#d8a906', backgroundColor: '#757575' },
	{ primaryColor: '#000', backgroundColor: '#999' },
]

describe('brandingTokens', () => {
	describe('every text reads on what is behind it', () => {
		const pairs = [
			['--formvox-accent-text', '--formvox-accent'],
			['--formvox-text-primary', '--formvox-bg-primary'],
			['--formvox-text-secondary', '--formvox-bg-primary'],
			['--formvox-page-text', '--formvox-page-bg'],
		]
		it.each(BRANDINGS.map((b) => [`${b.primaryColor} on ${b.backgroundColor}`, b]))('%s', (_, branding) => {
			const tokens = brandingTokens(branding)
			for (const [text, surface] of pairs) {
				expect(contrastBetween(tokens[text], tokens[surface]), `${text} on ${surface}`).toBeGreaterThanOrEqual(4.5)
			}
		})
	})

	describe('every derived mark reads on the card', () => {
		const card = ['--formvox-bg-primary', '--formvox-bg-secondary', '--formvox-bg-hover']
		it.each(BRANDINGS.map((b) => [`${b.primaryColor} on ${b.backgroundColor}`, b]))('%s', (_, branding) => {
			const tokens = brandingTokens(branding)
			for (const surface of card) {
				expect(contrastBetween(tokens['--formvox-required'], tokens[surface]), `required on ${surface}`).toBeGreaterThanOrEqual(4.5)
				expect(contrastBetween(tokens['--formvox-accent-ink'], tokens[surface]), `ink on ${surface}`).toBeGreaterThanOrEqual(4.5)
				expect(contrastBetween(tokens['--formvox-border-strong'], tokens[surface]), `border on ${surface}`).toBeGreaterThanOrEqual(3)
			}
			expect(contrastBetween(tokens['--formvox-accent-ink-text'], tokens['--formvox-accent-ink'])).toBeGreaterThanOrEqual(4.5)
		})
	})

	it('shades an accent alone against the theme\'s card, which only the browser knows', () => {
		const theme = { accent: '#00679e', text: '#222222', surfaces: ['#ffffff', '#ededed', '#f5f5f5'] }
		const tokens = brandingTokens({ primaryColor: '#ffeb3b' }, theme)
		expect(tokens['--formvox-accent']).toBe('#ffeb3b')
		for (const surface of theme.surfaces) {
			expect(contrastBetween(tokens['--formvox-accent-ink'], surface)).toBeGreaterThanOrEqual(4.5)
		}
		expect(brandingTokens({ primaryColor: '#ffeb3b' })['--formvox-accent-ink']).toBeUndefined()
	})

	it('keeps the owner\'s colours as chosen', () => {
		const tokens = brandingTokens({ primaryColor: '#ffeb3b', backgroundColor: '#808080' })
		expect(tokens['--formvox-accent']).toBe('#ffeb3b')
		expect(tokens['--formvox-bg-primary']).toBe('#808080')
	})

	it('gives black text on a grey card where the softer dark text stays at 4.41:1', () => {
		expect(contrastBetween('#1a1a1a', '#808080')).toBeLessThan(4.5)
		expect(brandingTokens({ backgroundColor: '#808080' })['--formvox-text-primary']).toBe('#000000')
	})

	it('leaves the theme alone without branding', () => {
		expect(brandingTokens(null)).toEqual({})
		expect(brandingTokens({ fontFamily: 'default' })).toEqual({})
	})

	it.each([
		['fff8f0', 'hex without a hash'],
		[' #fff8f0', 'a space'],
		['#fff8f0\n', 'a newline'],
		['red', 'a named colour'],
		['#fff;background:url(https://example.org/x)', 'CSS after a colour'],
		[['#ffffff'], 'a list'],
	])('takes %j (%s) for no colour', (colour) => {
		expect(isHexColour(colour)).toBe(false)
		expect(brandingTokens({ primaryColor: colour, backgroundColor: colour })).toEqual({})
	})

	describe('as the server works them out for the password page', () => {
		it.each(table.cases.map((c) => [c.name, c]))('%s', (_, c) => {
			// The password page shows no Markdown, so the server has no code background.
			const { '--formvox-code-bg': code, ...tokens } = brandingTokens(c.globalStyles)
			expect(tokens).toEqual(c.expect)
			expect(code === undefined).toBe(!('--formvox-text-primary' in c.expect))
		})
	})
})

describe('blackOrWhite', () => {
	it.each([
		['#0082c9', '#000000'],
		['#ffeb3b', '#000000'],
		['#1e3a8a', '#ffffff'],
		['#e07a5f', '#000000'],
	])('%s takes %s', (accent, expected) => {
		expect(blackOrWhite(accent)).toBe(expected)
	})

	it('reaches 4.58:1 on every grey, where white on #0082c9 stays at 4.17:1', () => {
		for (let v = 0; v < 256; v++) {
			const grey = '#' + v.toString(16).padStart(2, '0').repeat(3)
			expect(contrastBetween(blackOrWhite(grey), grey)).toBeGreaterThanOrEqual(4.58)
		}
		expect(contrastBetween('#ffffff', '#0082c9')).toBeLessThan(4.5)
	})

	it('is null for what is not a colour', () => {
		expect(blackOrWhite('red')).toBeNull()
	})
})
