import { isHexColour } from './contrast.js'

/**
 * The Nextcloud theme's colours as the page shows them now, so colours drawn on them can be checked.
 *
 * @param {Element} element where the theme applies; body, where Nextcloud puts a chosen theme
 * @return {{accent: ?string, text: ?string, surfaces: Array<?string>, page: ?string}} each null where the theme gives no hex colour
 */
export function readThemeColours(element = document.body) {
	const style = getComputedStyle(element)
	const colour = (name) => {
		const value = style.getPropertyValue(name).trim()
		return isHexColour(value) ? value : null
	}
	return {
		accent: colour('--color-primary-element'),
		text: colour('--color-main-text'),
		surfaces: ['--color-main-background', '--color-background-dark', '--color-background-hover'].map(colour),
		// The page behind a public form, as public.css draws it: the theme's neutral grey.
		page: colour('--color-background-dark') ?? colour('--color-main-background'),
	}
}
