/**
 * Pixel size of a PNG, JPEG, GIF, WebP or BMP, read from its header.
 *
 * @param {Uint8Array} bytes the image file
 * @return {{width: number, height: number}|null} null when the format is unknown or the header is cut short
 */
export function imagePixelSize(bytes) {
	if (!(bytes instanceof Uint8Array) || bytes.length < 10) {
		return null
	}
	const view = new DataView(bytes.buffer, bytes.byteOffset, bytes.byteLength)
	try {
		const size = readSize(bytes, view)
		return size && size.width > 0 && size.height > 0 ? size : null
	} catch (e) {
		// A truncated header reads past the end.
		return null
	}
}

function ascii(bytes, start, length) {
	return String.fromCharCode(...bytes.subarray(start, start + length))
}

function readSize(bytes, view) {
	if (bytes[0] === 0x89 && ascii(bytes, 1, 3) === 'PNG') {
		return { width: view.getUint32(16), height: view.getUint32(20) }
	}
	if (ascii(bytes, 0, 4) === 'GIF8') {
		return { width: view.getUint16(6, true), height: view.getUint16(8, true) }
	}
	if (ascii(bytes, 0, 2) === 'BM') {
		// The old OS/2 header stores 16-bit sizes; a negative height means top-down rows.
		return view.getUint32(14, true) === 12
			? { width: view.getUint16(18, true), height: view.getUint16(20, true) }
			: { width: Math.abs(view.getInt32(18, true)), height: Math.abs(view.getInt32(22, true)) }
	}
	if (ascii(bytes, 0, 4) === 'RIFF' && ascii(bytes, 8, 4) === 'WEBP') {
		return webpSize(bytes, view)
	}
	if (bytes[0] === 0xFF && bytes[1] === 0xD8) {
		return jpegSize(bytes, view)
	}
	return null
}

function webpSize(bytes, view) {
	switch (ascii(bytes, 12, 4)) {
	case 'VP8 ':
		return { width: view.getUint16(26, true) & 0x3FFF, height: view.getUint16(28, true) & 0x3FFF }
	case 'VP8L': {
		const bits = view.getUint32(21, true)
		return { width: (bits & 0x3FFF) + 1, height: ((bits >>> 14) & 0x3FFF) + 1 }
	}
	case 'VP8X':
		return { width: uint24(view, 24) + 1, height: uint24(view, 27) + 1 }
	}
	return null
}

function uint24(view, offset) {
	return view.getUint16(offset, true) | (view.getUint8(offset + 2) << 16)
}

function jpegSize(bytes, view) {
	let offset = 2
	while (offset + 9 < bytes.length) {
		if (bytes[offset] !== 0xFF) {
			return null
		}
		const marker = bytes[offset + 1]
		if (marker === 0xFF) {
			offset++
			continue
		}
		// Start-of-frame markers, minus DHT (C4), JPG (C8) and DAC (CC).
		if (marker >= 0xC0 && marker <= 0xCF && marker !== 0xC4 && marker !== 0xC8 && marker !== 0xCC) {
			return { width: view.getUint16(offset + 7), height: view.getUint16(offset + 5) }
		}
		offset += 2 + view.getUint16(offset + 2)
	}
	return null
}
