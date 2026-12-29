/**
 * The setData option for every SortableJS list. By default SortableJS puts the dragged card's whole text in the
 * drag, and a field the card is dropped on pastes it in (the Markdown editor does so itself). An empty text still
 * starts the drag in Firefox, which needs some data set.
 *
 * @param {DataTransfer} dataTransfer
 */
export function noDragText(dataTransfer) {
	dataTransfer.setData('Text', '')
}
