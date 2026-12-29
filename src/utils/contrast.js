/**
 * Pick a readable foreground for a chosen background colour.
 *
 * Branding lets an author set a background colour but no text colour, so the
 * foreground has to be derived. Without this, a light background chosen by the
 * author is painted onto the card while the text keeps the theme's colour —
 * which in dark mode means light grey on cream (#142).
 *
 * Uses WCAG relative luminance rather than a naive average: the eye is far more
 * sensitive to green than to blue, so #0000ff and #00ff00 have very different
 * perceived brightness despite identical naive averages.
 */

/**
 * Parse a CSS hex colour into [r, g, b] (0-255), or null if it is not one.
 *
 * Only hex is handled on purpose: that is what the branding editor stores. A
 * named colour, rgb() or a CSS variable returns null, and the caller then leaves
 * the foreground alone rather than guessing.
 *
 * @param {string} color a colour such as '#fff8f0' or '#fff'
 * @return {?Array<number>} the channels, or null when not a hex colour
 */
export function parseHex(color) {
	if (typeof color !== 'string') {
		return null
	}
	const hex = color.trim().replace(/^#/, '')
	if (!/^[0-9a-f]{3}$|^[0-9a-f]{6}$/i.test(hex)) {
		return null
	}
	const full = hex.length === 3
		? hex.split('').map((c) => c + c).join('')
		: hex
	return [
		parseInt(full.slice(0, 2), 16),
		parseInt(full.slice(2, 4), 16),
		parseInt(full.slice(4, 6), 16),
	]
}

/**
 * WCAG relative luminance of a colour, 0 (black) to 1 (white).
 *
 * @param {string} color a hex colour
 * @return {?number} the luminance, or null when the colour is not hex
 * @see https://www.w3.org/TR/WCAG21/#dfn-relative-luminance
 */
export function relativeLuminance(color) {
	const rgb = parseHex(color)
	if (rgb === null) {
		return null
	}
	const [r, g, b] = rgb.map((channel) => {
		const c = channel / 255
		return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4
	})
	return 0.2126 * r + 0.7152 * g + 0.0722 * b
}

const DARK_FOREGROUND = '#1a1a1a'
const LIGHT_FOREGROUND = '#ffffff'

/**
 * WCAG contrast ratio between two luminances, 1:1 to 21:1.
 *
 * @param {number} a one relative luminance
 * @param {number} b the other
 * @return {number} the ratio
 * @see https://www.w3.org/TR/WCAG21/#dfn-contrast-ratio
 */
function contrastRatio(a, b) {
	const lighter = Math.max(a, b)
	const darker = Math.min(a, b)
	return (lighter + 0.05) / (darker + 0.05)
}

/**
 * Readable foreground for a background colour.
 *
 * Compares the actual contrast ratio of dark and light text rather than
 * thresholding the luminance. A midtone shows why that matters: the amber
 * #d8a906 has luminance 0.43, so a "below 0.5 means light text" rule would pick
 * white at 2.19:1 — below the WCAG AA minimum of 4.5:1 — where black scores
 * 9.60:1.
 *
 * @param {string} background a hex colour
 * @return {?string} the foreground to use, or null when background is not hex
 */
export function readableForeground(background) {
	const luminance = relativeLuminance(background)
	if (luminance === null) {
		return null
	}
	const onDark = contrastRatio(luminance, relativeLuminance(DARK_FOREGROUND))
	const onLight = contrastRatio(luminance, relativeLuminance(LIGHT_FOREGROUND))
	return onDark >= onLight ? DARK_FOREGROUND : LIGHT_FOREGROUND
}

/**
 * Mix one colour towards another by a fraction (0 keeps it, 1 is the target).
 *
 * @param {string} color a hex colour
 * @param {string} target the hex colour to move toward
 * @param {number} amount 0..1, how far to move each channel toward `target`
 * @return {?string} the mixed hex colour, or null when either is not hex
 */
function mix(color, target, amount) {
	const from = parseHex(color)
	const to = parseHex(target)
	if (from === null || to === null) {
		return null
	}
	const mixed = from.map((channel, i) => Math.round(channel + (to[i] - channel) * amount))
	return '#' + mixed.map((c) => c.toString(16).padStart(2, '0')).join('')
}

/**
 * WCAG contrast ratio between two hex colours.
 *
 * @param {string} a a hex colour
 * @param {string} b another hex colour
 * @return {?number} the ratio, or null when either is not hex
 */
export function contrastBetween(a, b) {
	const la = relativeLuminance(a)
	const lb = relativeLuminance(b)
	if (la === null || lb === null) {
		return null
	}
	return contrastRatio(la, lb)
}

/**
 * Derive the page background behind the form cards from the card background.
 *
 * Branding offers a single background colour, which is applied to the cards. The
 * page around them must follow that same colour — otherwise a chosen background
 * leaves the cards floating on the untouched Nextcloud theme colour (#142) — but
 * it cannot be the *same* colour, or the cards stop standing out. So the page is
 * a slightly shifted shade of the card: a light card gets a marginally darker
 * page, a dark card a marginally lighter one, keeping the cards visible whatever
 * colour the author picks.
 *
 * @param {string} cardBackground a hex colour (the branding backgroundColor)
 * @return {?string} the page background, or null when cardBackground is not hex
 */
export function pageBackground(cardBackground) {
	const luminance = relativeLuminance(cardBackground)
	if (luminance === null) {
		return null
	}
	// Light cards: darken the page a touch; dark cards: lighten it a touch.
	return luminance > 0.5
		? mix(cardBackground, '#000000', 0.06)
		: mix(cardBackground, '#ffffff', 0.12)
}

const AA_TEXT = 4.5

/**
 * Every colour a branded form draws, derived from its one background colour so no surface is left on the theme.
 *
 * @param {string} background a hex colour (the branding backgroundColor)
 * @return {?object} the palette, or null when background is not hex
 */
export function brandingPalette(background) {
	const text = readableText(background)
	if (text === null) {
		return null
	}
	const backgroundSecondary = surfaceShade(background, text, 0.06)
	const backgroundHover = surfaceShade(background, text, 0.04)
	const page = pageBackground(background)
	const card = [background, backgroundSecondary, backgroundHover]
	const surfaces = [background, backgroundSecondary, backgroundHover, page]
	const readableOnAll = (colour) => surfaces.every((surface) => contrastBetween(colour, surface) >= AA_TEXT)

	// The softest grey that passes on every surface wins; where none does, the text colour is the best there is.
	let textSecondary = text
	for (let step = 9; step > 0; step--) {
		const candidate = mix(text, background, step * 0.05)
		if (readableOnAll(candidate)) {
			textSecondary = candidate
			break
		}
	}

	return {
		background,
		text,
		backgroundSecondary,
		backgroundHover,
		codeBackground: codeBackground(card, text),
		border: mix(background, text, 0.12),
		borderDark: mix(background, text, 0.2),
		textSecondary,
		page,
		// The page is not always on the card's side of the midtones, so its text is chosen for it.
		pageText: readableText(page),
		// Field borders, checkbox outlines and empty stars: the softest that still stands out at 3:1.
		borderStrong: shadeUntilReadable(background, text, card, AA_NON_TEXT),
		required: shadeUntilReadable(REQUIRED_RED, text, card, AA_TEXT),
		// Native controls (date and time pickers, select menus) follow the card.
		colorScheme: text === LIGHT_FOREGROUND ? 'dark' : 'light',
	}
}

const BLACK = '#000000'
const AA_NON_TEXT = 3
// The asterisk's red before it is shaded to read on the card.
const REQUIRED_RED = '#e53935'

/**
 * The usual text colour where it reaches 4.5:1, else pure black or white, one of which always reaches 4.58:1.
 *
 * @param {string} background a hex colour
 * @return {?string} the text colour, or null when background is not hex
 */
export function readableText(background) {
	const usual = readableForeground(background)
	if (usual === null || contrastBetween(usual, background) >= AA_TEXT) {
		return usual
	}
	return blackOrWhite(background)
}

/**
 * Pure black or white, whichever reads better: at least 4.58:1 on any colour, so text on any accent passes.
 *
 * @param {string} background a hex colour
 * @return {?string} black or white, or null when background is not hex
 */
export function blackOrWhite(background) {
	if (parseHex(background) === null) {
		return null
	}
	return contrastBetween(BLACK, background) >= contrastBetween(LIGHT_FOREGROUND, background) ? BLACK : LIGHT_FOREGROUND
}

/**
 * The first shade from a colour towards a target that reaches the ratio on every surface, else the target.
 *
 * @param {string} color a hex colour, kept as it is when it already reads
 * @param {string} target the hex colour to move toward
 * @param {Array<string>} surfaces hex colours it must read on
 * @param {number} minimum the contrast ratio to reach
 * @return {?string} the shade, or null when color or target is not hex
 */
export function shadeUntilReadable(color, target, surfaces, minimum) {
	for (let step = 0; step < 20; step++) {
		const candidate = mix(color, target, step * 0.05)
		if (candidate === null) {
			return null
		}
		if (surfaces.every((surface) => contrastBetween(candidate, surface) >= minimum)) {
			return candidate
		}
	}
	return target
}

/**
 * A secondary surface: the card shaded towards its text, or away where towards would leave the text under 4.5:1.
 *
 * @param {string} background the card, hex
 * @param {string} text its text colour, hex
 * @param {number} amount 0..1, how far to shade
 * @return {string} the surface
 */
function surfaceShade(background, text, amount) {
	const towards = mix(background, text, amount)
	if (contrastBetween(text, towards) >= AA_TEXT) {
		return towards
	}
	return mix(background, text === LIGHT_FOREGROUND ? BLACK : LIGHT_FOREGROUND, amount)
}

// The 12% of styles/markdown.scss, as an alpha byte: the browser lays it over whatever surface the code sits on.
const CODE_ALPHA = 31
// The browser blends the tint itself, a channel off from mix() at times.
const CODE_MARGIN = 0.1
// About what the tint towards the text gives on a mid tone, so code away from it stands out as much.
const CODE_SET_OFF = 1.1
// 28%, the most any card colour needs; more would turn the tint into a block of colour.
const CODE_ALPHA_MOST = 71

/**
 * Code's background over the card's surfaces: a tint of its text where that keeps it at 4.5:1, else a tint away from it.
 *
 * @param {Array<string>} surfaces the card's surfaces, hex
 * @param {string} text the code's text colour on them, hex
 * @return {string} the tint as #rrggbbaa
 */
export function codeBackground(surfaces, text) {
	const over = (tint, alpha) => surfaces.map((surface) => mix(surface, tint, alpha / 255))
	if (over(text, CODE_ALPHA).every((code) => contrastBetween(text, code) >= AA_TEXT + CODE_MARGIN)) {
		return text + CODE_ALPHA.toString(16)
	}
	// Away from the text only adds contrast, so it may take more where a little hardly shows, as white on magenta.
	const away = text === LIGHT_FOREGROUND ? BLACK : LIGHT_FOREGROUND
	let alpha = CODE_ALPHA
	while (alpha < CODE_ALPHA_MOST && !over(away, alpha).every((code, i) => contrastBetween(code, surfaces[i]) >= CODE_SET_OFF)) {
		alpha += 10
	}
	return away + alpha.toString(16)
}

/**
 * The accent as a fill with its text, and as ink on the card: the accent itself where it reads, else a shade of it.
 *
 * @param {string} accent the chosen accent, hex
 * @param {Array<string>} surfaces the card surfaces the ink sits on, hex
 * @param {string} text the text colour of those surfaces, hex
 * @return {?{text: string, ink: string, inkText: string}} null when a colour is not hex
 */
export function accentColours(accent, surfaces, text) {
	if (parseHex(accent) === null || parseHex(text) === null || surfaces.length === 0 || surfaces.some((surface) => parseHex(surface) === null)) {
		return null
	}
	const ink = shadeUntilReadable(accent, text, surfaces, AA_TEXT)
	return { text: blackOrWhite(accent), ink, inkText: blackOrWhite(ink) }
}

/**
 * Text on a filled colour: the chosen one where it reaches 4.5:1, else pure black or white.
 *
 * @param {string} fill the fill, hex
 * @param {?string} chosen a text colour the author picked, if any
 * @return {?string} the text colour, or null when fill is not hex
 */
export function textOnFill(fill, chosen) {
	if (parseHex(fill) === null) {
		return null
	}
	return chosen && contrastBetween(chosen, fill) >= AA_TEXT ? chosen : blackOrWhite(fill)
}

const HEX_COLOUR = /^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/i

/**
 * Whether a branding colour is one the pages draw: strictly #rgb or #rrggbb.
 *
 * @param {*} color what the branding holds
 * @return {boolean} true for a hex colour
 */
export function isHexColour(color) {
	return typeof color === 'string' && HEX_COLOUR.test(color)
}

/**
 * The --formvox-* tokens a branding sets, for the form and its preview and, mirrored in BrandingPalette.php but for code (no Markdown there), the password page.
 *
 * @param {?object} globalStyles the branding's primaryColor and backgroundColor; a colour that is not strictly #rgb or #rrggbb leaves the theme in place
 * @param {?{accent: ?string, text: ?string, surfaces: Array<?string>}} theme the Nextcloud theme's colours, which the server does not know
 * @return {object} custom property name to value
 */
export function brandingTokens(globalStyles, theme = null) {
	const tokens = {}
	const { primaryColor, backgroundColor } = globalStyles || {}
	const accent = isHexColour(primaryColor) ? primaryColor : null
	const palette = isHexColour(backgroundColor) ? brandingPalette(backgroundColor) : null

	if (accent) {
		tokens['--formvox-accent'] = accent
		tokens['--formvox-accent-hover'] = accent
		tokens['--formvox-accent-text'] = blackOrWhite(accent)
	}

	if (palette) {
		Object.assign(tokens, {
			'--formvox-bg-primary': backgroundColor,
			'--formvox-text-primary': palette.text,
			'--formvox-bg-secondary': palette.backgroundSecondary,
			'--formvox-bg-hover': palette.backgroundHover,
			'--formvox-border': palette.border,
			'--formvox-border-dark': palette.borderDark,
			'--formvox-text-secondary': palette.textSecondary,
			'--formvox-text-muted': palette.textSecondary,
			'--formvox-page-bg': palette.page,
			'--formvox-page-text': palette.pageText,
			'--formvox-border-strong': palette.borderStrong,
			'--formvox-required': palette.required,
			'--formvox-color-scheme': palette.colorScheme,
			'--formvox-code-bg': palette.codeBackground,
		})
	}

	// The accent drawn on the card, the owner's or the theme's, is shaded until it reads there; fills keep it.
	const surfaces = palette ? [palette.background, palette.backgroundSecondary, palette.backgroundHover] : (theme?.surfaces ?? [])
	const colours = accentColours(accent || theme?.accent, surfaces, palette ? palette.text : theme?.text)
	if (colours) {
		tokens['--formvox-accent-ink'] = colours.ink
		tokens['--formvox-accent-ink-text'] = colours.inkText
	}

	return tokens
}

/**
 * A text colour an owner gave a block, where it reads on the surface behind it; else a shade of it that does.
 *
 * @param {*} color the block's colour
 * @param {?string} surface the hex colour behind the block, when known
 * @return {?string} the colour to draw, or null to keep the zone's own text colour
 */
export function ownTextOn(color, surface) {
	if (!isHexColour(color)) {
		return null
	}
	if (!isHexColour(surface)) {
		return color
	}
	return shadeUntilReadable(color, readableText(surface), [surface], AA_TEXT)
}

/**
 * What header, footer and thank-you blocks draw with: the branding's strict colours, the page they sit on, and the fill var(--color-primary-element) gives there.
 *
 * @param {?object} globalStyles the branding's global styles
 * @param {object} tokens what brandingTokens() gave for them
 * @param {?object} theme the theme's colours, as readThemeColours() reads them
 * @param {boolean} plain true under high contrast, where blocks drop every colour of their own
 * @return {object} the global styles for the blocks
 */
export function blockStyles(globalStyles, tokens, theme, plain) {
	const own = (colour) => (!plain && isHexColour(colour) ? colour : '')
	const branded = '--formvox-text-primary' in tokens
	return {
		...(globalStyles || {}),
		primaryColor: own(globalStyles?.primaryColor),
		backgroundColor: own(globalStyles?.backgroundColor),
		plain,
		page: tokens['--formvox-page-bg'] ?? theme?.page ?? null,
		themeAccent: (branded ? tokens['--formvox-accent-ink'] : null) ?? theme?.accent ?? null,
	}
}
