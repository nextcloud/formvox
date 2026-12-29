import { describe, it, expect, vi, afterEach } from 'vitest'
import { readFileSync } from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import { jpegOrientation, uprightImage } from '@/utils/imageOrientation.js'
import { imagePixelSize } from '@/utils/imageSize.js'
import { fakeBrowser } from './fakeImageBrowser.js'

// Real JPEGs, 64 x 40 when shown upright: 1 by Pillow (big-endian EXIF after JFIF),
// 3 by exiftool (little-endian EXIF after JFIF), 6 and 8 by exiftool (big-endian EXIF first, as phones write it).
const FIXTURES = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../fixtures/exif')
const fixture = (n) => new Uint8Array(readFileSync(path.join(FIXTURES, `orientation-${n}.jpg`)))

const ascii = (s) => [...s].map(c => c.charCodeAt(0))
const u16be = (n) => [(n >> 8) & 0xFF, n & 0xFF]
const u16le = (n) => [n & 0xFF, (n >> 8) & 0xFF]
const u32be = (n) => [...u16be(n >>> 16), ...u16be(n & 0xFFFF)]
const u32le = (n) => [...u16le(n & 0xFFFF), ...u16le(n >>> 16)]
const bytes = (...parts) => new Uint8Array(parts.flatMap(part => Array.from(part)))

// A JPEG head with one EXIF block whose IFD0 holds the given 12-byte entries.
const exifJpeg = (entries, { le = false, magic = 42, ifdOffset = 8, before = [], id = 'Exif\0\0' } = {}) => {
	const u16 = le ? u16le : u16be
	const u32 = le ? u32le : u32be
	const tiff = bytes(ascii(le ? 'II' : 'MM'), u16(magic), u32(ifdOffset), u16(entries.length), ...entries.map(e => e(u16, u32)), u32(0))
	const app1 = bytes(ascii(id), tiff)
	return bytes([0xFF, 0xD8], before, [0xFF, 0xE1], u16be(app1.length + 2), app1, [0xFF, 0xDA], u16be(2))
}
const entry = (tag, type, count, value) => (u16, u32) => bytes(u16(tag), u16(type), u32(count), u16(value), [0, 0])
const orientationEntry = (value) => entry(0x0112, 3, 1, value)

describe('jpegOrientation', () => {
	it('reads the orientation of real JPEGs, big- and little-endian', () => {
		expect(jpegOrientation(fixture(1))).toMatchObject({ orientation: 1, littleEndian: false })
		expect(jpegOrientation(fixture(3))).toMatchObject({ orientation: 3, littleEndian: true })
		expect(jpegOrientation(fixture(6))).toMatchObject({ orientation: 6, littleEndian: false })
		expect(jpegOrientation(fixture(8))).toMatchObject({ orientation: 8, littleEndian: false })
	})

	it('points at the value inside the file', () => {
		for (const n of [1, 3, 6, 8]) {
			const file = fixture(n)
			const { offset, littleEndian } = jpegOrientation(file)
			expect(new DataView(file.buffer).getUint16(offset, littleEndian)).toBe(n)
		}
	})

	it('finds the tag after other IFD entries and after an APP0 segment', () => {
		const file = exifJpeg([entry(0x010F, 2, 4, 0), orientationEntry(6)], { before: bytes([0xFF, 0xE0], u16be(4), [0, 0]) })
		expect(jpegOrientation(file)).toMatchObject({ orientation: 6 })
	})

	it('reads a view into a larger buffer at its own offset', () => {
		const outer = bytes([9, 9, 9], [...fixture(8)])
		const view = outer.subarray(3)
		const { offset } = jpegOrientation(view)
		expect(view[offset] * 256 + view[offset + 1]).toBe(8)
	})

	it('returns null when there is no EXIF orientation', () => {
		expect(jpegOrientation(exifJpeg([entry(0x010F, 2, 4, 0)]))).toBeNull()
		expect(jpegOrientation(bytes([0xFF, 0xD8, 0xFF, 0xE0], u16be(4), [0, 0], [0xFF, 0xDA], u16be(2)))).toBeNull()
	})

	it('ignores an APP1 block that is not EXIF, such as XMP', () => {
		expect(jpegOrientation(exifJpeg([orientationEntry(6)], { id: 'http://ns.adobe.com/xap/1.0/\0' }))).toBeNull()
	})

	it('ignores a tag that is not one SHORT from 1 to 8, as Chrome and Firefox do', () => {
		expect(jpegOrientation(exifJpeg([entry(0x0112, 4, 1, 6)]))).toBeNull()
		expect(jpegOrientation(exifJpeg([entry(0x0112, 3, 2, 6)]))).toBeNull()
		expect(jpegOrientation(exifJpeg([orientationEntry(0)]))).toBeNull()
		expect(jpegOrientation(exifJpeg([orientationEntry(9)]))).toBeNull()
	})

	it('returns null for a broken EXIF header', () => {
		expect(jpegOrientation(exifJpeg([orientationEntry(6)], { magic: 43 }))).toBeNull()
		expect(jpegOrientation(exifJpeg([orientationEntry(6)], { ifdOffset: 4000 }))).toBeNull()
		const file = exifJpeg([orientationEntry(6)])
		file[12] = 0x58 // 'XM' is no byte order
		expect(jpegOrientation(file)).toBeNull()
	})

	it('returns null for a file cut off inside the EXIF block', () => {
		expect(jpegOrientation(fixture(6).subarray(0, 30))).toBeNull()
		expect(jpegOrientation(fixture(6).subarray(0, 14))).toBeNull()
	})

	it('returns null for anything but a JPEG', () => {
		expect(jpegOrientation(bytes([0x89], ascii('PNG\r\n\x1A\n'), new Array(30).fill(0)))).toBeNull()
		expect(jpegOrientation(undefined)).toBeNull()
		expect(jpegOrientation(fixture(6).buffer)).toBeNull()
	})
})

describe('uprightImage', () => {
	afterEach(() => {
		vi.unstubAllGlobals()
		vi.restoreAllMocks()
	})

	// From the EXIF spec: where the stored 0th row and 0th column end up when the picture is shown.
	const SIDES = {
		2: ['top', 'right'],
		3: ['bottom', 'right'],
		4: ['bottom', 'left'],
		5: ['left', 'top'],
		6: ['right', 'top'],
		7: ['right', 'bottom'],
		8: ['left', 'bottom'],
	}
	const opposite = { top: 'bottom', bottom: 'top', left: 'right', right: 'left' }
	const corner = (w, h, ...sides) => [sides.includes('right') ? w - 1 : 0, sides.includes('bottom') ? h - 1 : 0]

	it.each(Object.entries(SIDES))('turns orientation %s so the stored rows and columns land where EXIF says', async (n, [rowSide, columnSide]) => {
		const { encoded } = fakeBrowser()
		// A 3 x 2 stored picture: small enough to follow every pixel.
		const file = exifJpeg([orientationEntry(Number(n))], {
			before: bytes([0xFF, 0xC0], u16be(17), [8], u16be(2), u16be(3), [3], new Array(9).fill(0)),
		})
		const out = await uprightImage(file)

		expect(out).not.toBe(file)
		const [{ width, height, labels }] = encoded
		expect([width, height]).toEqual(Number(n) >= 5 ? [2, 3] : [3, 2])
		expect(labels.r0c0).toEqual(corner(width, height, rowSide, columnSide))
		expect(labels.r0c2).toEqual(corner(width, height, rowSide, opposite[columnSide]))
		expect(labels.r1c0).toEqual(corner(width, height, opposite[rowSide], columnSide))
	})

	it.each([3, 6, 8])('re-encodes the real orientation-%i JPEG at its upright size', async (n) => {
		const { decoded, encoded } = fakeBrowser()
		const out = await uprightImage(fixture(n))

		expect(imagePixelSize(out)).toEqual({ width: 64, height: 40 })
		expect(encoded).toHaveLength(1)
		expect(encoded[0]).toMatchObject({ type: 'image/jpeg', quality: 0.88 })
		// Decoded with the tag at 1 and otherwise the same bytes, so the browser cannot turn it as well.
		const original = fixture(n)
		expect(jpegOrientation(decoded[0]).orientation).toBe(1)
		expect(decoded[0].filter((byte, i) => byte !== original[i])).toHaveLength(1)
	})

	it('leaves an upright JPEG, a PNG and a JPEG without EXIF as they are', async () => {
		fakeBrowser()
		const png = bytes([0x89], ascii('PNG\r\n\x1A\n'), u32be(13), ascii('IHDR'), u32be(8), u32be(8), [8, 2, 0, 0, 0])
		const plain = bytes([0xFF, 0xD8, 0xFF, 0xC0], u16be(17), [8], u16be(5), u16be(9), [3], new Array(9).fill(0))
		for (const file of [fixture(1), png, plain]) {
			expect(await uprightImage(file)).toBe(file)
		}
		expect(createImageBitmap).not.toHaveBeenCalled()
	})

	it('keeps the stored bytes when the browser cannot decode or draw', async () => {
		const file = fixture(6)
		// happy-dom has createImageBitmap but no 2D context, like a canvas that is too large.
		expect(await uprightImage(file)).toBe(file)

		vi.stubGlobal('createImageBitmap', vi.fn(async () => { throw new DOMException('bad', 'InvalidStateError') }))
		expect(await uprightImage(file)).toBe(file)

		vi.stubGlobal('createImageBitmap', undefined)
		expect(await uprightImage(file)).toBe(file)
	})

	it('closes the decoded photo also when the canvas cannot draw it', async () => {
		const close = vi.fn()
		vi.stubGlobal('createImageBitmap', vi.fn(async () => ({ width: 64, height: 40, close })))
		const file = fixture(6)
		// happy-dom gives no 2D context, like a canvas too large for the browser.
		expect(await uprightImage(file)).toBe(file)
		expect(close).toHaveBeenCalled()

		close.mockClear()
		vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockImplementation(() => ({
			setTransform: () => {},
			drawImage: () => { throw new DOMException('too large', 'InvalidStateError') },
		}))
		expect(await uprightImage(file)).toBe(file)
		expect(close).toHaveBeenCalled()
	})

	it('keeps the stored bytes when the canvas gives no JPEG back', async () => {
		fakeBrowser()
		HTMLCanvasElement.prototype.toBlob.mockImplementation((callback) => callback(null))
		const file = fixture(8)
		expect(await uprightImage(file)).toBe(file)
	})

	it('does not change the bytes it was given', async () => {
		fakeBrowser()
		const file = fixture(6)
		const copy = file.slice()
		await uprightImage(file)
		expect(file).toEqual(copy)
	})
})
