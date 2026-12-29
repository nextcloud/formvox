import { describe, it, expect } from 'vitest'
import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'

// Nextcloud Vue 9 styles NcButton by variant; a style passed as type silently falls back to secondary.
const SRC = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../src')
const TAG = /<NcButton\b((?:[^>"']|"[^"]*"|'[^']*')*)>/g
const STYLE_AS_TYPE = /(?<![\w-]):?type="[^"]*\b(primary|secondary|tertiary|error|success|warning)\b/

const vueFiles = dir => fs.readdirSync(dir, { withFileTypes: true }).flatMap(entry => {
	const full = path.join(dir, entry.name)
	if (entry.isDirectory()) return vueFiles(full)
	return entry.name.endsWith('.vue') ? [full] : []
})

describe('NcButton styles', () => {
	it('are passed as variant, the prop Nextcloud Vue 9 reads', () => {
		const wrong = []
		for (const file of vueFiles(SRC)) {
			const text = fs.readFileSync(file, 'utf8')
			for (const match of text.matchAll(TAG)) {
				if (STYLE_AS_TYPE.test(match[1])) {
					wrong.push(`${path.relative(SRC, file)}:${text.slice(0, match.index).split('\n').length}`)
				}
			}
		}
		expect(wrong).toEqual([])
	})
})
