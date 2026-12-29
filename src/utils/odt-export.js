import { OdtDocument, fillTemplate } from 'odf-kit';
import { zipSync } from 'fflate';
import axios from '@nextcloud/axios';
import { generateUrl } from '@nextcloud/router';
import { respondentName } from './respondent.js';
import { imagePixelSize } from './imageSize.js';
import { uprightImage } from './imageOrientation.js';
import { t } from './l10n.js';

// An ODT is not HTML: placeholders go in as they are, not HTML-escaped.
const RAW = { escape: false, sanitize: false };

/**
 * Format an answer value for ODT display.
 */
function formatAnswerForOdt(answer, question) {
	if (answer === undefined || answer === null || answer === '') {
		return '-';
	}

	if (Array.isArray(answer)) {
		// Multiple file uploads
		if (answer.length > 0 && answer[0]?.filename) {
			return answer.map(f => f.originalName || f.filename).join(', ');
		}
		// Table (dynamic rows)
		if (question && question.type === 'table' && answer.length > 0 && typeof answer[0] === 'object') {
			return answer.map((row, i) => {
				const cells = (question.columns || []).map(col =>
					`${col.label}: ${row[col.id] || '-'}`
				);
				// TRANSLATORS: Line in an exported document; {n} is the row number, {cells} the answers in that row
				return t('formvox', 'Row {n}: {cells}', { n: i + 1, cells: cells.join(', ') }, undefined, RAW);
			}).join('\n');
		}
		if (question && question.options) {
			return answer.map(val => {
				const opt = question.options.find(o => o.value === val);
				return opt ? opt.label : val;
			}).join(', ');
		}
		return answer.join(', ');
	}

	if (typeof answer === 'object') {
		// File upload
		if (answer.filename) {
			return answer.originalName || answer.filename;
		}
		// Matrix type
		if (question && question.type === 'matrix' && question.rows && question.columns) {
			return Object.entries(answer).map(([rowId, colValue]) => {
				const row = question.rows.find(r => r.id === rowId);
				const col = question.columns.find(c => c.value === colValue);
				return `${row?.label || rowId}: ${col?.label || colValue}`;
			}).join(', ');
		}
		return JSON.stringify(answer);
	}

	// Single choice — show label instead of value
	if (question && question.options) {
		const opt = question.options.find(o => o.value === answer);
		if (opt) return opt.label;
	}

	return String(answer);
}

/**
 * Build table rows (header first) for table/matrix answers, or null when the
 * answer should be rendered as plain text (#111).
 */
function buildOdtTableRows(answer, question) {
	if (!question || answer === undefined || answer === null || answer === '') {
		return null;
	}

	// Table (dynamic rows): one row per answer entry, columns as defined
	if (question.type === 'table' && Array.isArray(answer)
		&& answer.length > 0 && typeof answer[0] === 'object' && !answer[0]?.filename) {
		const columns = question.columns || [];
		if (columns.length === 0) {
			return null;
		}
		return [
			columns.map(col => col.label || ''),
			...answer.map(row => columns.map(col => String(row[col.id] ?? '-'))),
		];
	}

	// Matrix: grid of question rows × columns with a mark in the chosen cell
	if (question.type === 'matrix' && typeof answer === 'object' && !Array.isArray(answer)
		&& Array.isArray(question.rows) && Array.isArray(question.columns)) {
		const isSelected = (rowId, col) => {
			const value = answer[rowId];
			return Array.isArray(value) ? value.includes(col.value) : value === col.value;
		};
		return [
			['', ...question.columns.map(col => col.label || String(col.value))],
			...question.rows.map(row => [
				row.label || row.id,
				...question.columns.map(col => (isSelected(row.id, col) ? '✕' : '')),
			]),
		];
	}

	return null;
}

/**
 * Check if a filename has an image extension.
 */
function isImageFile(filename) {
	const ext = (filename || '').split('.').pop().toLowerCase();
	return ['png', 'jpg', 'jpeg', 'gif', 'webp', 'bmp'].includes(ext);
}

/**
 * Get MIME type from filename extension.
 */
function getMimeType(filename) {
	const ext = (filename || '').split('.').pop().toLowerCase();
	const types = { png: 'image/png', jpg: 'image/jpeg', jpeg: 'image/jpeg', gif: 'image/gif', webp: 'image/webp', bmp: 'image/bmp' };
	return types[ext] || 'image/png';
}

const IMAGE_BOX_CM = { width: 12, height: 8 };
const CM_PER_PIXEL = 2.54 / 96;

/**
 * The image's own size at 96 dpi, shrunk into the box at its aspect ratio; the whole box when the header is unreadable.
 */
function imageFrameSize(bytes) {
	const size = imagePixelSize(bytes);
	if (!size) {
		return { width: `${IMAGE_BOX_CM.width}cm`, height: `${IMAGE_BOX_CM.height}cm` };
	}
	// Never enlarged: a small icon blown up to the box turns into a blurry block.
	const scale = Math.min(CM_PER_PIXEL, IMAGE_BOX_CM.width / size.width, IMAGE_BOX_CM.height / size.height);
	const cm = (pixels) => `${Math.max(0.01, Number((pixels * scale).toFixed(2)))}cm`;
	return { width: cm(size.width), height: cm(size.height) };
}

/**
 * Generate an ODT document for a single form response.
 * @param {Object} form - The form definition
 * @param {Object} response - The response data
 * @param {number} [fileId] - Optional file ID for fetching uploaded images
 */
export async function generateResponseOdt(form, response, fileId) {
	const doc = new OdtDocument();

	doc.setMetadata({
		title: form.title,
		creator: 'FormVox',
	});

	// Form title
	doc.addHeading(form.title, 1);

	// Submission info
	const submittedAt = new Date(response.submitted_at).toLocaleString();
	const respondent = respondentName(response, t('formvox', 'Anonymous'));

	doc.addParagraph((p) => {
		// TRANSLATORS: Label in an exported document; the date of the response follows
		p.addText(t('formvox', 'Submitted:'), { bold: true });
		p.addText(' ');
		p.addText(submittedAt);
	});
	doc.addParagraph((p) => {
		// TRANSLATORS: Label in an exported document; the name of who answered follows
		p.addText(t('formvox', 'Respondent:'), { bold: true });
		p.addText(' ');
		p.addText(respondent);
	});

	// Blank line
	doc.addParagraph('');

	// Questions and answers
	for (const question of form.questions) {
		const answer = response.answers[question.id];

		doc.addParagraph(question.question, { spaceBefore: '0.3cm' });

		// Table/matrix answers become real tables (#111), everything else text
		const tableRows = buildOdtTableRows(answer, question);
		if (tableRows) {
			doc.addTable((t) => {
				tableRows.forEach((cells, rowIndex) => {
					t.addRow((r) => {
						cells.forEach(cell => r.addCell(cell, rowIndex === 0
							? { bold: true, backgroundColor: '#EEEEEE' }
							: {}));
					});
				});
			});
		} else {
			const displayValue = formatAnswerForOdt(answer, question);
			doc.addParagraph((p) => {
				p.addText(displayValue, { color: '#444444' });
			});
		}

		// Embed uploaded images if fileId is available
		if (fileId && question.type === 'file' && answer) {
			const files = Array.isArray(answer) ? (answer[0]?.filename ? answer : []) : (answer?.filename ? [answer] : []);
			for (const file of files) {
				if (isImageFile(file.filename || file.originalName)) {
					try {
						const url = generateUrl('/apps/formvox/api/form/{fileId}/uploads/{responseId}/{filename}', {
							fileId,
							responseId: file.responseId,
							filename: file.filename,
						});
						const imgResponse = await axios.get(url, { responseType: 'arraybuffer' });
						// Upright first, so the frame below gets the size of the turned picture.
						const imgBytes = await uprightImage(new Uint8Array(imgResponse.data));
						doc.addImage(imgBytes, {
							...imageFrameSize(imgBytes),
							mimeType: getMimeType(file.filename),
							// Inline, so images flow below each other; odf-kit writes this verbatim and its 'as-character' is not valid ODF.
							anchor: 'as-char',
						});
					} catch (e) {
						// Image fetch failed, skip embedding
					}
				}
			}
		}
	}

	return doc.save();
}

/**
 * Build the array form of a table/matrix answer for template loops (#112).
 *
 * Returns an array of plain objects a `{#…}` section can iterate, or null when
 * the answer isn't a table/matrix. Each object exposes the values keyed by the
 * user-facing column label AND by the internal column id, plus a 1-based
 * `_index`, so a template can write either `{#q1__rows}{Price}{/q1__rows}` or
 * `{#q1__rows}{col_2}{/q1__rows}`.
 */
function buildTemplateRows(answer, question) {
	if (!question || answer === undefined || answer === null || answer === '') {
		return null;
	}

	// Table: one entry per submitted row.
	if (question.type === 'table' && Array.isArray(answer)
		&& answer.length > 0 && typeof answer[0] === 'object' && !answer[0]?.filename) {
		const columns = question.columns || [];
		// Reserved keys the template engine relies on; user column labels/ids
		// must not clobber them (e.g. a column literally labelled "_index") (#11).
		const RESERVED = new Set(['_index']);
		return answer.map((row, i) => {
			const obj = {};
			columns.forEach(col => {
				const val = String(row[col.id] ?? '');
				if (col.id && !RESERVED.has(col.id)) obj[col.id] = val;
				if (col.label && !RESERVED.has(col.label)) obj[col.label] = val;
			});
			// Set last so a colliding column key can never overwrite it.
			obj._index = i + 1;
			return obj;
		});
	}

	// Matrix: one entry per question row, with the chosen column's label.
	if (question.type === 'matrix' && typeof answer === 'object' && !Array.isArray(answer)
		&& Array.isArray(question.rows) && Array.isArray(question.columns)) {
		return question.rows.map((row, i) => {
			const value = answer[row.id];
			const chosen = question.columns.find(c => (
				Array.isArray(value) ? value.includes(c.value) : c.value === value
			));
			return {
				_index: i + 1,
				row: row.label || row.id,
				column: chosen ? (chosen.label || String(chosen.value)) : '',
			};
		});
	}

	return null;
}

/**
 * Build a data object for template placeholder substitution.
 * Maps question IDs and Q1/Q2 aliases to answer values.
 */
function buildTemplateData(form, response) {
	const data = {
		response_id: response.id,
		submitted_at: new Date(response.submitted_at).toLocaleString(),
		respondent_name: respondentName(response, t('formvox', 'Anonymous')),
		respondent_type: response.respondent?.type ?? (response.source === 'api' ? 'api' : 'anonymous'),
		form_title: form.title,
	};

	(form.questions || []).forEach((question, index) => {
		const answer = response.answers[question.id];
		const displayValue = formatAnswerForOdt(answer, question);
		data[question.id] = displayValue;
		data[`Q${index + 1}`] = displayValue;

		// Structured rows for table/matrix so `{#q_id__rows}…{/q_id__rows}`
		// loops have data to iterate — flat text alone can't drive a loop (#112).
		const rows = buildTemplateRows(answer, question);
		if (rows) {
			data[`${question.id}__rows`] = rows;
			data[`Q${index + 1}__rows`] = rows;
		}
	});

	return data;
}

/**
 * Generate an ODT from a template file and a single response.
 * Uses odf-kit's fillTemplate with {placeholder} syntax.
 */
export function generateFromTemplate(templateBytes, form, response) {
	const data = buildTemplateData(form, response);
	return fillTemplate(new Uint8Array(templateBytes), data);
}

/**
 * Generate ODT files from a template for all responses, bundled in a ZIP.
 */
export async function generateAllFromTemplateZip(templateBytes, form, responses) {
	const files = {};
	const safeName = (form.title || 'form').replace(/[^a-zA-Z0-9_-]/g, '_');
	const templateUint8 = new Uint8Array(templateBytes);

	for (const response of responses) {
		const bytes = fillTemplate(templateUint8, buildTemplateData(form, response));
		const date = new Date(response.submitted_at).toISOString().split('T')[0];
		const filename = `${safeName}_${date}_${response.id.substring(0, 8)}.odt`;
		files[filename] = bytes;
	}

	return zipSync(files);
}

/**
 * Generate ODT files for all responses and bundle them in a ZIP.
 */
export async function generateAllResponsesZip(form, responses, fileId) {
	const files = {};
	const safeName = (form.title || 'form').replace(/[^a-zA-Z0-9_-]/g, '_');

	for (const response of responses) {
		const bytes = await generateResponseOdt(form, response, fileId);
		const date = new Date(response.submitted_at).toISOString().split('T')[0];
		const filename = `${safeName}_${date}_${response.id.substring(0, 8)}.odt`;
		files[filename] = bytes;
	}

	return zipSync(files);
}

/**
 * Trigger browser download of a Uint8Array as a file.
 */
export function downloadFile(bytes, filename, mimeType = 'application/vnd.oasis.opendocument.text') {
	const blob = new Blob([bytes], { type: mimeType });
	const url = URL.createObjectURL(blob);
	const a = document.createElement('a');
	a.href = url;
	a.download = filename;
	a.click();
	URL.revokeObjectURL(url);
}
