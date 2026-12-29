const ORIENTATION_TAG = 0x0112
// Firefox stops chroma subsampling from 0.9 on, which makes the re-encode larger than the upload.
const JPEG_QUALITY = 0.88

// Canvas transform that draws a stored w x h image upright for each EXIF orientation but 1.
const UPRIGHT = {
	2: (w) => [-1, 0, 0, 1, w, 0],
	3: (w, h) => [-1, 0, 0, -1, w, h],
	4: (w, h) => [1, 0, 0, -1, 0, h],
	5: () => [0, 1, 1, 0, 0, 0],
	6: (w, h) => [0, 1, -1, 0, h, 0],
	7: (w, h) => [0, -1, -1, 0, h, w],
	8: (w) => [0, -1, 1, 0, 0, w],
}

/**
 * EXIF orientation of a JPEG and where its value sits in the file.
 *
 * @param {Uint8Array} bytes the image file
 * @return {{orientation: number, offset: number, littleEndian: boolean}|null} null when there is no valid tag
 */
export function jpegOrientation(bytes) {
	if (!(bytes instanceof Uint8Array) || bytes.length < 4 || bytes[0] !== 0xFF || bytes[1] !== 0xD8) {
		return null
	}
	const view = new DataView(bytes.buffer, bytes.byteOffset, bytes.byteLength)
	try {
		let offset = 2
		while (offset + 4 <= bytes.length) {
			if (bytes[offset] !== 0xFF) {
				return null
			}
			const marker = bytes[offset + 1]
			if (marker === 0xFF) {
				offset++
				continue
			}
			// After the scan header come compressed bytes, not segments.
			if (marker === 0xDA || marker === 0xD9) {
				return null
			}
			const end = Math.min(offset + 2 + view.getUint16(offset + 2), bytes.length)
			if (marker === 0xE1 && String.fromCharCode(...bytes.subarray(offset + 4, offset + 10)) === 'Exif\0\0') {
				return tiffOrientation(view, offset + 10, end)
			}
			offset = end
		}
	} catch (e) {
		// A truncated header reads past the end.
	}
	return null
}

function tiffOrientation(view, tiff, end) {
	if (tiff + 8 > end) {
		return null
	}
	const order = view.getUint16(tiff)
	if (order !== 0x4949 && order !== 0x4D4D) {
		return null
	}
	const littleEndian = order === 0x4949
	if (view.getUint16(tiff + 2, littleEndian) !== 42) {
		return null
	}
	const ifd = tiff + view.getUint32(tiff + 4, littleEndian)
	if (ifd + 2 > end) {
		return null
	}
	const entries = view.getUint16(ifd, littleEndian)
	for (let entry = ifd + 2; entry < ifd + 2 + entries * 12 && entry + 12 <= end; entry += 12) {
		if (view.getUint16(entry, littleEndian) !== ORIENTATION_TAG) {
			continue
		}
		const orientation = view.getUint16(entry + 8, littleEndian)
		// One SHORT from 1 to 8, as the EXIF spec, Chrome and Firefox read it.
		const valid = view.getUint16(entry + 2, littleEndian) === 3 && view.getUint32(entry + 4, littleEndian) === 1
			&& orientation >= 1 && orientation <= 8
		return valid ? { orientation, offset: entry + 8, littleEndian } : null
	}
	return null
}

/**
 * A JPEG whose EXIF orientation rotates or mirrors it, re-encoded with its pixels upright; anything else unchanged.
 *
 * @param {Uint8Array} bytes the image file
 * @return {Promise<Uint8Array>} the upright JPEG, or the bytes given when there is nothing to turn or the browser cannot
 */
export async function uprightImage(bytes) {
	const exif = jpegOrientation(bytes)
	if (!exif || exif.orientation === 1 || typeof createImageBitmap !== 'function') {
		return bytes
	}
	let canvas = null
	let bitmap = null
	try {
		// Decoded with the tag at 1, so a browser that applies EXIF itself cannot turn it twice.
		const stored = bytes.slice()
		new DataView(stored.buffer).setUint16(exif.offset, 1, exif.littleEndian)
		bitmap = await createImageBitmap(new Blob([stored], { type: 'image/jpeg' }))
		const { width, height } = bitmap
		const sideways = exif.orientation >= 5
		canvas = document.createElement('canvas')
		canvas.width = sideways ? height : width
		canvas.height = sideways ? width : height
		const context = canvas.getContext('2d')
		context.setTransform(...UPRIGHT[exif.orientation](width, height))
		context.drawImage(bitmap, 0, 0)
		bitmap.close()
		const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', JPEG_QUALITY))
		return blob ? new Uint8Array(await blob.arrayBuffer()) : bytes
	} catch (e) {
		// Too large for a canvas or not decodable: the stored pixels are still better than no image.
		return bytes
	} finally {
		// A decoded photo holds 100 MB or more; a canvas that fails must not leave it to garbage collection.
		bitmap?.close()
		if (canvas) {
			// Safari holds a canvas's memory until garbage collection; a long ZIP export would hit its cap.
			canvas.width = 0
			canvas.height = 0
		}
	}
}
