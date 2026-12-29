import { ref, computed, watch, nextTick } from 'vue';

// WAI-ARIA combobox: the focus stays in the field, so a screen reader follows aria-activedescendant.
export function useComboboxList({ id, options, term, choose }) {
	const active = ref(-1);
	const open = ref(true);
	const focused = ref(false);

	const listboxId = `${id}-listbox`;
	const optionId = (index) => `${id}-option-${index}`;
	const expanded = computed(() => open.value && options.value.length > 0);
	const activeId = computed(() => (expanded.value && active.value >= 0 ? optionId(active.value) : undefined));

	// Like Nextcloud's own sharing search: the first result is active, so typing and Enter adds it.
	const activateFirst = () => {
		active.value = focused.value && expanded.value ? 0 : -1;
	};
	watch(options, activateFirst);
	// Results of an older term are not Enter's to add until the new ones come in.
	watch(term, () => {
		active.value = -1;
		open.value = true;
	});

	const move = (step) => {
		const count = options.value.length;
		if (!expanded.value || active.value < 0) {
			open.value = true;
			active.value = step > 0 ? 0 : count - 1;
		} else {
			active.value = (active.value + step + count) % count;
		}
		nextTick(() => document.getElementById(optionId(active.value))?.scrollIntoView?.({ block: 'nearest' }));
	};

	const onKeydown = (event) => {
		if (event.isComposing) {
			return;
		}
		switch (event.key) {
		case 'ArrowDown':
		case 'ArrowUp':
			if (!options.value.length) {
				return;
			}
			event.preventDefault();
			if (event.altKey) {
				open.value = true;
				if (active.value < 0) {
					active.value = 0;
				}
				return;
			}
			move(event.key === 'ArrowDown' ? 1 : -1);
			break;
		case 'Enter':
			if (!activeId.value) {
				return;
			}
			event.preventDefault();
			choose(options.value[active.value]);
			break;
		case 'Escape':
			if (!expanded.value) {
				return;
			}
			// The list, not the dialog around it.
			event.preventDefault();
			event.stopPropagation();
			open.value = false;
			active.value = -1;
			break;
		}
	};

	const onFocus = () => {
		focused.value = true;
		if (active.value < 0) {
			activateFirst();
		}
	};

	// No ring on a result while the focus is elsewhere in the dialog.
	const onBlur = () => {
		focused.value = false;
		active.value = -1;
	};

	return { listboxId, optionId, active, expanded, activeId, onKeydown, onFocus, onBlur };
}
