import { vi } from 'vitest'
import { imagePixelSize } from '@/utils/imageSize.js'

const u16be = (n) => [(n >> 8) & 0xFF, n & 0xFF]

/**
 * A browser stand-in for uprightImage: createImageBitmap gives a bitmap of labelled pixels at the
 * JPEG's stored size, and the canvas moves every label through the transform it was given.
 * Undo it with vi.unstubAllGlobals() and vi.restoreAllMocks().
 *
 * @return {{decoded: Uint8Array[], encoded: object[]}} the files decoded and what each toBlob encoded
 */
export function fakeBrowser() {
	const decoded = []
	const encoded = []
	vi.stubGlobal('createImageBitmap', vi.fn(async (blob) => {
		const file = new Uint8Array(await blob.arrayBuffer())
		decoded.push(file)
		const { width, height } = imagePixelSize(file)
		return { width, height, label: (x, y) => `r${y}c${x}`, close: vi.fn() }
	}))
	vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockImplementation(function () {
		const canvas = this
		let m = [1, 0, 0, 1, 0, 0]
		return {
			setTransform: (...matrix) => { m = matrix },
			drawImage: (bitmap) => {
				canvas.labels = {}
				for (let y = 0; y < bitmap.height; y++) {
					for (let x = 0; x < bitmap.width; x++) {
						const [cx, cy] = [x + 0.5, y + 0.5]
						canvas.labels[bitmap.label(x, y)] = [Math.floor(m[0] * cx + m[2] * cy + m[4]), Math.floor(m[1] * cx + m[3] * cy + m[5])]
					}
				}
			},
		}
	})
	vi.spyOn(HTMLCanvasElement.prototype, 'toBlob').mockImplementation(function (callback, type, quality) {
		// A frame header at the canvas size is all the export reads back.
		const file = new Uint8Array([0xFF, 0xD8, 0xFF, 0xC0, ...u16be(17), 8, ...u16be(this.height), ...u16be(this.width), 3, ...new Array(9).fill(0)])
		encoded.push({ width: this.width, height: this.height, labels: this.labels, type, quality, file })
		callback(new Blob([file], { type }))
	})
	return { decoded, encoded }
}
