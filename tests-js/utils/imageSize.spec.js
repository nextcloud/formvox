import { describe, it, expect } from 'vitest'
import { imagePixelSize } from '@/utils/imageSize.js'

const ascii = (s) => [...s].map(c => c.charCodeAt(0))
const u16le = (n) => [n & 0xFF, (n >> 8) & 0xFF]
const u16be = (n) => [(n >> 8) & 0xFF, n & 0xFF]
const u24le = (n) => [n & 0xFF, (n >> 8) & 0xFF, (n >> 16) & 0xFF]
const u32le = (n) => [n & 0xFF, (n >>> 8) & 0xFF, (n >>> 16) & 0xFF, (n >>> 24) & 0xFF]
const u32be = (n) => [(n >>> 24) & 0xFF, (n >>> 16) & 0xFF, (n >>> 8) & 0xFF, n & 0xFF]
const bytes = (...parts) => new Uint8Array(parts.flatMap(part => Array.from(part)))

const png = (w, h) => bytes(
	[0x89], ascii('PNG\r\n\x1A\n'), u32be(13), ascii('IHDR'), u32be(w), u32be(h), [8, 2, 0, 0, 0],
)

const jpeg = (w, h, sof = 0xC0) => bytes(
	[0xFF, 0xD8],
	// APP0 (JFIF) and a DHT segment come before the frame header.
	[0xFF, 0xE0], u16be(16), ascii('JFIF\0'), [1, 1, 0], u16be(1), u16be(1), [0, 0],
	[0xFF, 0xC4], u16be(5), [0, 0, 0],
	[0xFF, sof], u16be(17), [8], u16be(h), u16be(w), [3], new Array(9).fill(0),
)

const gif = (w, h) => bytes(ascii('GIF89a'), u16le(w), u16le(h), [0, 0, 0])

const bmp = (w, h) => bytes(ascii('BM'), u32le(0), u32le(0), u32le(54), u32le(40), u32le(w), u32le(h), u16le(1), u16le(24))

const bmpCore = (w, h) => bytes(ascii('BM'), u32le(0), u32le(0), u32le(26), u32le(12), u16le(w), u16le(h), u16le(1), u16le(24))

const riff = (fourcc, payload) => bytes(ascii('RIFF'), u32le(0), ascii('WEBP'), ascii(fourcc), u32le(payload.length), payload)

describe('imagePixelSize', () => {
	it('reads a PNG', () => {
		expect(imagePixelSize(png(800, 400))).toEqual({ width: 800, height: 400 })
	})

	it('reads a baseline JPEG past the segments before the frame header', () => {
		expect(imagePixelSize(jpeg(600, 900))).toEqual({ width: 600, height: 900 })
	})

	it('reads a progressive JPEG', () => {
		expect(imagePixelSize(jpeg(1024, 768, 0xC2))).toEqual({ width: 1024, height: 768 })
	})

	it('skips fill bytes between JPEG segments', () => {
		const data = jpeg(10, 20)
		const padded = bytes([...data.subarray(0, 2)], [0xFF, 0xFF], [...data.subarray(2)])
		expect(imagePixelSize(padded)).toEqual({ width: 10, height: 20 })
	})

	it('reads a GIF', () => {
		expect(imagePixelSize(gif(300, 300))).toEqual({ width: 300, height: 300 })
	})

	it('reads a BMP, also a top-down one with a negative height', () => {
		expect(imagePixelSize(bmp(200, 500))).toEqual({ width: 200, height: 500 })
		expect(imagePixelSize(bmp(200, -500))).toEqual({ width: 200, height: 500 })
	})

	it('reads a BMP with the old OS/2 header', () => {
		expect(imagePixelSize(bmpCore(64, 32))).toEqual({ width: 64, height: 32 })
	})

	it('reads a lossy WebP and ignores the scale bits', () => {
		const payload = bytes([0, 0, 0], [0x9D, 0x01, 0x2A], u16le(640 | 0xC000), u16le(480 | 0x4000))
		expect(imagePixelSize(riff('VP8 ', payload))).toEqual({ width: 640, height: 480 })
	})

	it('reads a lossless WebP', () => {
		const bits = (500 - 1) | ((250 - 1) << 14)
		expect(imagePixelSize(riff('VP8L', bytes([0x2F], u32le(bits))))).toEqual({ width: 500, height: 250 })
	})

	it('reads an extended WebP', () => {
		const payload = bytes([0x10, 0, 0, 0], u24le(333 - 1), u24le(20000 - 1))
		expect(imagePixelSize(riff('VP8X', payload))).toEqual({ width: 333, height: 20000 })
	})

	it('returns null for an unknown format', () => {
		expect(imagePixelSize(bytes(ascii('%PDF-1.7 not an image')))).toBeNull()
	})

	it('returns null for a header that is cut short', () => {
		expect(imagePixelSize(png(800, 400).subarray(0, 18))).toBeNull()
		expect(imagePixelSize(jpeg(600, 900).subarray(0, 30))).toBeNull()
		expect(imagePixelSize(bytes([0xFF, 0xD8, 0xFF]))).toBeNull()
	})

	it('returns null for a JPEG without a frame header', () => {
		expect(imagePixelSize(bytes([0xFF, 0xD8], [0xFF, 0xE0], u16be(4), [0, 0], new Array(20).fill(0)))).toBeNull()
	})

	it('returns null for a zero size', () => {
		expect(imagePixelSize(png(0, 400))).toBeNull()
	})

	it('returns null for anything that is not a Uint8Array', () => {
		expect(imagePixelSize(undefined)).toBeNull()
		expect(imagePixelSize(png(1, 1).buffer)).toBeNull()
	})

	it('reads a view into a larger buffer at its own offset', () => {
		const outer = bytes([1, 2, 3, 4], [...png(7, 9)])
		expect(imagePixelSize(outer.subarray(4))).toEqual({ width: 7, height: 9 })
	})
})
