import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest'
import { readFileSync } from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import { unzipSync, strFromU8 } from 'fflate'
import { OdtDocument } from 'odf-kit'
import axios from '@nextcloud/axios'
import {
	generateResponseOdt,
	generateFromTemplate,
	generateAllResponsesZip,
	generateAllFromTemplateZip,
	downloadFile,
} from '@/utils/odt-export.js'
import { fakeBrowser } from './fakeImageBrowser.js'

/**
 * Characterization tests for the ODT export utilities.
 *
 * The answer-formatting and table-building helpers are private, so they are
 * exercised through the public generators and asserted by unzipping the real
 * odf-kit output and inspecting content.xml. This pins the actual document
 * FormVox produces for each answer shape.
 */

const contentXml = async (form, response, fileId) => {
	const bytes = await generateResponseOdt(form, response, fileId)
	return strFromU8(unzipSync(bytes)['content.xml'])
}

const userResponse = (answers) => ({
	id: 'abcdef1234567890',
	submitted_at: '2024-01-02T10:00:00Z',
	respondent: { type: 'user', display_name: 'Alice' },
	answers,
})

const oneQuestionForm = (question) => ({ title: 'My Form', questions: [question] })

describe('generateResponseOdt — document shell', () => {
	it('returns a valid ODT zip as a Uint8Array', async () => {
		const bytes = await generateResponseOdt(oneQuestionForm({ id: 'q1', question: 'Name?' }), userResponse({ q1: 'Bob' }))
		expect(bytes).toBeInstanceOf(Uint8Array)
		const files = unzipSync(bytes)
		expect(Object.keys(files)).toContain('content.xml')
		expect(Object.keys(files)).toContain('meta.xml')
	})

	it('renders the form title and the question text', async () => {
		const xml = await contentXml(oneQuestionForm({ id: 'q1', question: 'What is your name?' }), userResponse({ q1: 'Bob' }))
		expect(xml).toContain('My Form')
		expect(xml).toContain('What is your name?')
	})

	it('shows the display name for a user respondent', async () => {
		const xml = await contentXml(oneQuestionForm({ id: 'q1', question: 'Q?' }), userResponse({ q1: 'x' }))
		expect(xml).toContain('Alice')
	})

	it('shows "Anonymous" for an anonymous respondent', async () => {
		const resp = { id: 'zz', submitted_at: '2024-01-02T10:00:00Z', respondent: { type: 'anonymous' }, answers: {} }
		const xml = await contentXml(oneQuestionForm({ id: 'q1', question: 'Q?' }), resp)
		expect(xml).toContain('Anonymous')
	})
})

describe('generateResponseOdt — scalar answer formatting', () => {
	it('renders a plain string answer', async () => {
		const xml = await contentXml(oneQuestionForm({ id: 'q1', question: 'Q?' }), userResponse({ q1: 'hello world' }))
		expect(xml).toContain('hello world')
	})

	it('renders a dash for a missing answer', async () => {
		const xml = await contentXml(oneQuestionForm({ id: 'q1', question: 'Q?' }), userResponse({}))
		expect(xml).toContain('>-<')
	})

	it('renders a dash for an empty-string answer', async () => {
		const xml = await contentXml(oneQuestionForm({ id: 'q1', question: 'Q?' }), userResponse({ q1: '' }))
		expect(xml).toContain('>-<')
	})

	it('shows the option LABEL, not the value, for a single choice', async () => {
		const q = { id: 'q1', question: 'Color?', options: [{ value: 'r', label: 'Red' }, { value: 'g', label: 'Green' }] }
		const xml = await contentXml(oneQuestionForm(q), userResponse({ q1: 'r' }))
		expect(xml).toContain('>Red<')
		expect(xml).not.toContain('>r<')
	})

	it('falls back to the raw value when no matching option exists', async () => {
		const q = { id: 'q1', question: 'Color?', options: [{ value: 'r', label: 'Red' }] }
		const xml = await contentXml(oneQuestionForm(q), userResponse({ q1: 'purple' }))
		expect(xml).toContain('purple')
	})
})

describe('generateResponseOdt — array answer formatting', () => {
	it('joins multi-choice values as their labels', async () => {
		const q = { id: 'q1', question: 'Pick', options: [{ value: 'a', label: 'Apple' }, { value: 'b', label: 'Banana' }] }
		const xml = await contentXml(oneQuestionForm(q), userResponse({ q1: ['a', 'b'] }))
		expect(xml).toContain('Apple, Banana')
	})

	it('joins a plain array of primitives with commas', async () => {
		const q = { id: 'q1', question: 'Tags' }
		const xml = await contentXml(oneQuestionForm(q), userResponse({ q1: ['x', 'y', 'z'] }))
		expect(xml).toContain('x, y, z')
	})

	it('lists uploaded file names, preferring originalName', async () => {
		const q = { id: 'q1', question: 'Files' }
		const answer = [{ filename: 'stored1.pdf', originalName: 'report.pdf' }, { filename: 'stored2.pdf' }]
		const xml = await contentXml(oneQuestionForm(q), userResponse({ q1: answer }))
		expect(xml).toContain('report.pdf, stored2.pdf')
	})
})

describe('generateResponseOdt — object answer formatting', () => {
	it('renders a single uploaded file name', async () => {
		const q = { id: 'q1', question: 'File' }
		const xml = await contentXml(oneQuestionForm(q), userResponse({ q1: { filename: 'stored.pdf', originalName: 'doc.pdf' } }))
		expect(xml).toContain('doc.pdf')
	})
})

describe('generateResponseOdt — table answers become real tables', () => {
	const tableQuestion = {
		id: 'q1',
		question: 'Items',
		type: 'table',
		columns: [{ id: 'c1', label: 'Name' }, { id: 'c2', label: 'Qty' }],
	}

	it('emits a table element with header labels and cell values', async () => {
		const xml = await contentXml(oneQuestionForm(tableQuestion), userResponse({ q1: [{ c1: 'Widget', c2: '3' }] }))
		expect(xml).toContain('table:table')
		expect(xml).toContain('>Name<')
		expect(xml).toContain('>Qty<')
		expect(xml).toContain('>Widget<')
		expect(xml).toContain('>3<')
	})

	it('fills a missing table cell with a dash', async () => {
		const xml = await contentXml(oneQuestionForm(tableQuestion), userResponse({ q1: [{ c1: 'Widget' }] }))
		expect(xml).toContain('>-<')
	})

	it('renders a table with no columns as plain text, not a table', async () => {
		const q = { id: 'q1', question: 'Items', type: 'table', columns: [] }
		const xml = await contentXml(oneQuestionForm(q), userResponse({ q1: [{ c1: 'x' }] }))
		expect(xml).not.toContain('table:table')
	})
})

describe('generateResponseOdt — matrix answers become real tables', () => {
	const matrixQuestion = {
		id: 'q1',
		question: 'Grid',
		type: 'matrix',
		rows: [{ id: 'r1', label: 'Speed' }, { id: 'r2', label: 'Price' }],
		columns: [{ value: 'low', label: 'Low' }, { value: 'high', label: 'High' }],
	}

	it('emits a table with row labels, column headers and a mark in the chosen cell', async () => {
		const xml = await contentXml(oneQuestionForm(matrixQuestion), userResponse({ q1: { r1: 'high', r2: 'low' } }))
		expect(xml).toContain('table:table')
		expect(xml).toContain('>Speed<')
		expect(xml).toContain('>Price<')
		expect(xml).toContain('>Low<')
		expect(xml).toContain('>High<')
		expect(xml).toContain('✕')
	})

	it('supports a multi-select matrix cell (array value)', async () => {
		const xml = await contentXml(oneQuestionForm(matrixQuestion), userResponse({ q1: { r1: ['low', 'high'] } }))
		expect(xml).toContain('✕')
	})
})

describe('generateResponseOdt — uploaded images', () => {
	const u16be = (n) => [(n >> 8) & 0xFF, n & 0xFF]
	const u32be = (n) => [...u16be(n >>> 16), ...u16be(n & 0xFFFF)]
	const png = (w, h) => new Uint8Array([0x89, 0x50, 0x4E, 0x47, 0x0D, 0x0A, 0x1A, 0x0A, ...u32be(13), 0x49, 0x48, 0x44, 0x52, ...u32be(w), ...u32be(h), 8, 2, 0, 0, 0])
	const jpeg = (w, h) => new Uint8Array([0xFF, 0xD8, 0xFF, 0xC0, ...u16be(17), 8, ...u16be(h), ...u16be(w), 3, ...new Array(9).fill(0)])

	const uploads = {
		'wide.png': png(800, 400),
		'tall.jpg': jpeg(600, 900),
		'icon.png': png(32, 32),
		'banner.jpg': jpeg(192, 96),
		'square.png': png(384, 384),
		'broken.png': new Uint8Array([1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12]),
		'notes.pdf': new Uint8Array([0x25, 0x50, 0x44, 0x46]),
	}
	const upload = (filename) => ({ filename, originalName: filename, responseId: 'r1' })
	const fileForm = { title: 'Photos', questions: [{ id: 'q1', question: 'Upload', type: 'file' }] }
	const frames = (xml) => xml.match(/<draw:frame [^>]*>/g) || []

	let getSpy
	beforeEach(() => {
		getSpy = vi.spyOn(axios, 'get').mockImplementation(async (url) => ({
			data: uploads[url.split('/').pop()].slice().buffer,
		}))
	})

	afterEach(() => {
		vi.restoreAllMocks()
	})

	it('anchors every image as a character, so they flow below each other', async () => {
		const answer = ['wide.png', 'tall.jpg', 'broken.png'].map(upload)
		const xml = await contentXml(fileForm, userResponse({ q1: answer }), 7)
		expect(frames(xml)).toHaveLength(3)
		for (const frame of frames(xml)) {
			expect(frame).toContain('text:anchor-type="as-char"')
		}
		expect(xml).not.toContain('text:anchor-type="paragraph"')
	})

	it('shrinks a large image into a 12 x 8 cm box at its own aspect ratio', async () => {
		const answer = ['wide.png', 'tall.jpg', 'square.png'].map(upload)
		const [wide, tall, square] = frames(await contentXml(fileForm, userResponse({ q1: answer }), 7))
		expect(wide).toContain('svg:width="12cm" svg:height="6cm"')
		expect(tall).toContain('svg:width="5.33cm" svg:height="8cm"')
		// 10.16 cm square at 96 dpi: only the height is too large for the box.
		expect(square).toContain('svg:width="8cm" svg:height="8cm"')
	})

	it('keeps an image that fits the box at its own size at 96 dpi, never enlarged', async () => {
		const answer = ['icon.png', 'banner.jpg'].map(upload)
		const [icon, banner] = frames(await contentXml(fileForm, userResponse({ q1: answer }), 7))
		expect(icon).toContain('svg:width="0.85cm" svg:height="0.85cm"')
		expect(banner).toContain('svg:width="5.08cm" svg:height="2.54cm"')
	})

	it('fills the whole box when the image header cannot be read', async () => {
		const [frame] = frames(await contentXml(fileForm, userResponse({ q1: [upload('broken.png')] }), 7))
		expect(frame).toContain('svg:width="12cm" svg:height="8cm"')
	})

	it('passes the anchor and the computed size to odf-kit', async () => {
		const addImage = vi.spyOn(OdtDocument.prototype, 'addImage')
		await generateResponseOdt(fileForm, userResponse({ q1: upload('tall.jpg') }), 7)
		expect(addImage).toHaveBeenCalledTimes(1)
		expect(addImage.mock.calls[0][1]).toEqual({ width: '5.33cm', height: '8cm', mimeType: 'image/jpeg', anchor: 'as-char' })
	})

	it('embeds only image files and only when a form file id is given', async () => {
		const answer = ['wide.png', 'notes.pdf'].map(upload)
		expect(frames(await contentXml(fileForm, userResponse({ q1: answer }), 7))).toHaveLength(1)
		expect(frames(await contentXml(fileForm, userResponse({ q1: answer })))).toHaveLength(0)
		expect(getSpy).toHaveBeenCalledTimes(1)
	})
})

describe('generateResponseOdt — photos with an EXIF orientation', () => {
	const FIXTURES = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../fixtures/exif')
	// Real JPEGs that are 64 x 40 when shown upright; 6 and 8 are stored as 40 x 64.
	const photos = Object.fromEntries([1, 3, 6, 8].map(n => [`o${n}.jpg`, new Uint8Array(readFileSync(path.join(FIXTURES, `orientation-${n}.jpg`)))]))
	const fileForm = { title: 'Photos', questions: [{ id: 'q1', question: 'Upload', type: 'file' }] }
	const answer = Object.keys(photos).map(filename => ({ filename, originalName: filename, responseId: 'r1' }))
	const frames = (xml) => xml.match(/<draw:frame [^>]*>/g) || []
	const pictures = (files) => Object.keys(files).filter(name => name.startsWith('Pictures/')).sort().map(name => files[name])

	beforeEach(() => {
		vi.spyOn(axios, 'get').mockImplementation(async (url) => ({ data: photos[url.split('/').pop()].slice().buffer }))
	})

	afterEach(() => {
		vi.unstubAllGlobals()
		vi.restoreAllMocks()
	})

	it('sizes every frame by the upright picture, also for a photo stored sideways', async () => {
		fakeBrowser()
		const xml = strFromU8(unzipSync(await generateResponseOdt(fileForm, userResponse({ q1: answer }), 7))['content.xml'])
		const all = frames(xml)
		expect(all).toHaveLength(4)
		for (const frame of all) {
			expect(frame).toContain('svg:width="1.69cm" svg:height="1.06cm"')
		}
	})

	it('embeds the upright re-encode of a turned photo and an upright photo as uploaded', async () => {
		const { encoded } = fakeBrowser()
		const files = unzipSync(await generateResponseOdt(fileForm, userResponse({ q1: answer }), 7))
		expect(encoded).toHaveLength(3)
		expect(pictures(files)).toEqual([photos['o1.jpg'], ...encoded.map(e => e.file)])
	})

	it('keeps the photo and its stored size when the browser cannot turn it', async () => {
		const files = unzipSync(await generateResponseOdt(fileForm, userResponse({ q1: [answer[2]] }), 7))
		expect(frames(strFromU8(files['content.xml']))[0]).toContain('svg:width="1.06cm" svg:height="1.69cm"')
		expect(pictures(files)).toEqual([photos['o6.jpg']])
	})
})

describe('generateFromTemplate', () => {
	let templateBytes

	beforeEach(async () => {
		const tpl = new OdtDocument()
		tpl.addParagraph('Name: {Q1}')
		tpl.addParagraph('By: {respondent_name}')
		tpl.addParagraph('Title: {form_title}')
		templateBytes = await tpl.save()
	})

	it('returns a filled Uint8Array with placeholders substituted', () => {
		const form = oneQuestionForm({ id: 'q1', question: 'Name?' })
		const out = generateFromTemplate(templateBytes, form, userResponse({ q1: 'Bob' }))
		expect(out).toBeInstanceOf(Uint8Array)
		const xml = strFromU8(unzipSync(out)['content.xml'])
		expect(xml).toContain('Bob')
		expect(xml).toContain('Alice')
		expect(xml).toContain('My Form')
		expect(xml).not.toContain('{Q1}')
	})

	it('substitutes the option label for a choice answer via its alias', () => {
		const q = { id: 'q1', question: 'Color?', options: [{ value: 'r', label: 'Red' }] }
		const out = generateFromTemplate(templateBytes, oneQuestionForm(q), userResponse({ q1: 'r' }))
		const xml = strFromU8(unzipSync(out)['content.xml'])
		expect(xml).toContain('Red')
	})
})

describe('generateAllResponsesZip', () => {
	it('bundles one ODT per response, named by sanitized title, date and id prefix', async () => {
		const form = { title: 'My Form!', questions: [{ id: 'q1', question: 'Q?' }] }
		const responses = [
			{ id: '12345678abcd', submitted_at: '2024-01-02T10:00:00Z', respondent: { type: 'user', display_name: 'A' }, answers: { q1: 'x' } },
			{ id: 'fedcba987654', submitted_at: '2024-03-04T10:00:00Z', respondent: { type: 'user', display_name: 'B' }, answers: { q1: 'y' } },
		]
		const zip = await generateAllResponsesZip(form, responses)
		const names = Object.keys(unzipSync(zip))
		expect(names).toContain('My_Form__2024-01-02_12345678.odt')
		expect(names).toContain('My_Form__2024-03-04_fedcba98.odt')
	})

	it('defaults the file prefix to "form" when the title is empty', async () => {
		const form = { title: '', questions: [{ id: 'q1', question: 'Q?' }] }
		const responses = [{ id: 'abcdef01', submitted_at: '2024-01-02T10:00:00Z', respondent: { type: 'user', display_name: 'A' }, answers: {} }]
		const zip = await generateAllResponsesZip(form, responses)
		expect(Object.keys(unzipSync(zip))[0]).toBe('form_2024-01-02_abcdef01.odt')
	})

	it('produces an empty zip for no responses', async () => {
		const zip = await generateAllResponsesZip({ title: 'F', questions: [] }, [])
		expect(Object.keys(unzipSync(zip))).toHaveLength(0)
	})
})

describe('generateAllFromTemplateZip', () => {
	it('bundles one filled ODT per response with the same naming scheme', async () => {
		const tpl = new OdtDocument()
		tpl.addParagraph('{Q1}')
		const templateBytes = await tpl.save()
		const form = { title: 'Form', questions: [{ id: 'q1', question: 'Q?' }] }
		const responses = [
			{ id: '11112222aaaa', submitted_at: '2024-05-06T10:00:00Z', respondent: { type: 'user', display_name: 'A' }, answers: { q1: 'hello' } },
		]
		const zip = await generateAllFromTemplateZip(templateBytes, form, responses)
		const files = unzipSync(zip)
		const names = Object.keys(files)
		expect(names).toContain('Form_2024-05-06_11112222.odt')
		const xml = strFromU8(unzipSync(files[names[0]])['content.xml'])
		expect(xml).toContain('hello')
	})
})

describe('downloadFile', () => {
	let clickSpy
	let createObjectURL
	let revokeObjectURL

	beforeEach(() => {
		clickSpy = vi.fn()
		createObjectURL = vi.fn(() => 'blob:fake')
		revokeObjectURL = vi.fn()
		globalThis.URL.createObjectURL = createObjectURL
		globalThis.URL.revokeObjectURL = revokeObjectURL
		vi.spyOn(document, 'createElement').mockImplementation((tag) => {
			if (tag === 'a') {
				return { href: '', download: '', click: clickSpy }
			}
			return document.createElement.wrappedMethod
				? document.createElement.wrappedMethod.call(document, tag)
				: {}
		})
	})

	afterEach(() => {
		vi.restoreAllMocks()
		delete globalThis.URL.createObjectURL
		delete globalThis.URL.revokeObjectURL
	})

	it('creates an object URL, clicks a download anchor, then revokes the URL', () => {
		const bytes = new Uint8Array([1, 2, 3])
		downloadFile(bytes, 'out.odt')
		expect(createObjectURL).toHaveBeenCalledTimes(1)
		expect(clickSpy).toHaveBeenCalledTimes(1)
		expect(revokeObjectURL).toHaveBeenCalledWith('blob:fake')
	})

	it('sets the anchor download name to the given filename', () => {
		let anchor
		document.createElement.mockImplementation(() => {
			anchor = { href: '', download: '', click: clickSpy }
			return anchor
		})
		downloadFile(new Uint8Array([1]), 'myfile.odt')
		expect(anchor.download).toBe('myfile.odt')
		expect(anchor.href).toBe('blob:fake')
	})
})
