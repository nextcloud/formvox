/**
 * Where a question, section or info block lands when it moves within the list the editor shows (one page, or the
 * whole form without pages). A drop and the move buttons both go through settleMove, so they cannot place it
 * differently.
 */

// The section an item shows in; a section header leads its own.
const groupOf = (item) => (item?.type === 'section' ? item.id : (item?.sectionId || null))

const isQuestionOf = (item, sectionId) => item?.type !== 'section' && item?.sectionId === sectionId

const arrayMove = (list, from, to) => {
	const next = list.slice()
	const [item] = next.splice(from, 1)
	next.splice(to, 0, item)
	return next
}

/**
 * Puts the item that just landed at newIndex in place: a section header takes its questions along right below it,
 * anything else joins the section of what sits right above it.
 *
 * @param {object[]} list the items in their new order
 * @param {number} newIndex where the moved item is now
 * @return {object[]} the final order; a moved question's sectionId is set or removed on the item itself
 */
export function settleMove(list, newIndex) {
	const moved = list[newIndex]
	if (!moved) {
		return list
	}
	if (moved.type === 'section') {
		const children = list.filter(q => q !== moved && isQuestionOf(q, moved.id))
		const rest = list.filter(q => !children.includes(q))
		const at = rest.indexOf(moved)
		return [...rest.slice(0, at + 1), ...children, ...rest.slice(at + 1)]
	}
	const sectionId = groupOf(list[newIndex - 1])
	if (sectionId) {
		moved.sectionId = sectionId
	} else {
		delete moved.sectionId
	}
	return list
}

// The last of the questions right below the section header at index.
const sectionEnd = (list, index) => {
	let end = index
	while (end + 1 < list.length && isQuestionOf(list[end + 1], list[index].id)) {
		end++
	}
	return end
}

// The neighbour that ends at index, seen from below: a whole section when index is in one.
const neighbourStart = (list, index) => {
	const group = groupOf(list[index])
	let start = index
	while (group && start > 0 && list[start].id !== group && groupOf(list[start - 1]) === group) {
		start--
	}
	return start
}

// The neighbour that starts at index, seen from above: a whole section when index is in one.
const neighbourEnd = (list, index) => {
	const group = groupOf(list[index])
	let end = index
	while (group && end + 1 < list.length && isQuestionOf(list[end + 1], group)) {
		end++
	}
	return end
}

/**
 * Where a move of the item at index ends, as the index a drop of that item gives, or -1 when it cannot go that way.
 * One step passes one neighbour; a section header passes a whole section and takes its own questions along.
 *
 * @param {object[]} list the items as shown
 * @param {number} index the item to move
 * @param {'up'|'down'|'top'|'bottom'} direction
 * @return {number}
 */
export function moveTarget(list, index, direction) {
	const item = list[index]
	if (!item) {
		return -1
	}
	const last = list.length - 1
	// A section's questions come along, so it is at the bottom when its last question is.
	const end = item.type === 'section' ? sectionEnd(list, index) : index
	const step = item.type === 'section'
		? { up: () => neighbourStart(list, index - 1), down: () => neighbourEnd(list, end + 1) }
		: { up: () => index - 1, down: () => index + 1 }
	switch (direction) {
	case 'up':
		return index > 0 ? step.up() : -1
	case 'down':
		return end < last ? step.down() : -1
	case 'top':
		return index > 0 ? 0 : -1
	case 'bottom':
		return end < last ? last : -1
	default:
		return -1
	}
}

/**
 * The list with one item moved a step up or down, or to the top or the bottom, placed as a drop there places it.
 *
 * @param {object[]} list the items as shown
 * @param {string} id the item to move
 * @param {'up'|'down'|'top'|'bottom'} direction
 * @return {object[]|null} the new order, or null when it cannot go that way
 */
export function moveItem(list, id, direction) {
	const from = list.findIndex(q => q.id === id)
	const to = moveTarget(list, from, direction)
	if (to === -1) {
		return null
	}
	return settleMove(arrayMove(list, from, to), to)
}

/**
 * Whether each item can go up and down; top and bottom go the same way as up and down.
 *
 * @param {object[]} list the items as shown
 * @return {Object<string, {up: boolean, down: boolean}>}
 */
export function movesOf(list) {
	const moves = {}
	list.forEach((item, index) => {
		moves[item.id] = {
			up: moveTarget(list, index, 'up') !== -1,
			down: moveTarget(list, index, 'down') !== -1,
		}
	})
	return moves
}
