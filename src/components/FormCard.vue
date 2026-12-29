<template>
	<div class="form-card" :style="{ '--card-color': cardColor }">
		<div class="form-card__header">
			<span v-if="formType" class="form-card__badge">{{ formType }}</span>
		</div>
		<div class="form-card__body">
			<h3 class="form-card__title">
				<a class="form-card__link" :href="href">{{ form.title || t('formvox', 'Untitled form') }}</a>
			</h3>
			<p v-if="form.description" class="form-card__description">
				{{ truncate(form.description, 60) }}
			</p>
			<div class="form-card__meta">
				<span class="form-card__responses">
					<ChatIcon :size="14" />
					{{ form.responseCount }}
				</span>
				<span class="form-card__date">
					{{ formatDate(form.modifiedAt) }}
				</span>
			</div>
		</div>
		<div v-if="form.canDelete !== false" class="form-card__actions">
			<NcActions>
				<NcActionButton @click="$emit('delete')">
					<template #icon>
						<DeleteIcon :size="20" />
					</template>
					<!-- TRANSLATORS: Verb: button, and the name of an API key permission -->
					{{ t('formvox', 'Delete') }}
				</NcActionButton>
			</NcActions>
		</div>
	</div>
</template>

<script>
import { computed } from 'vue'
import { NcActions, NcActionButton } from '@nextcloud/vue'
import { t } from '@/utils/l10n'
import DeleteIcon from './icons/DeleteIcon.vue'
import ChatIcon from './icons/ChatIcon.vue'

// Template colors matching TemplateGallery
const TEMPLATE_COLORS = {
	survey: '#9C27B0',
	poll: '#FF9800',
	registration: '#4CAF50',
	demo: '#E91E63',
	blank: '#2196F3',
	default: '#0082c9',
}

// One literal t() per label, so the Transifex extractor sees every string.
const templateLabel = (key) => ({
	// TRANSLATORS: Noun: a type of form
	survey: t('formvox', 'Survey'),
	// TRANSLATORS: Noun: a type of form
	poll: t('formvox', 'Poll'),
	// TRANSLATORS: Noun: a type of form, for signing up
	registration: t('formvox', 'Registration'),
	// TRANSLATORS: Noun: label of a form created from the demo template; keep it short, it is a badge
	demo: t('formvox', 'Demo'),
})[key] || null

export default {
	name: 'FormCard',
	components: {
		NcActions,
		NcActionButton,
		DeleteIcon,
		ChatIcon,
	},
	props: {
		form: {
			type: Object,
			required: true,
		},
		href: {
			type: String,
			required: true,
		},
	},
	emits: ['delete'],
	setup(props) {
		const cardColor = computed(() => {
			const template = props.form.template || 'default'
			return TEMPLATE_COLORS[template] || TEMPLATE_COLORS.default
		})

		const formType = computed(() => {
			return templateLabel(props.form.template)
		})

		const truncate = (text, length) => {
			if (!text) return ''
			if (text.length <= length) return text
			return text.substring(0, length) + '...'
		}

		const formatDate = (dateString) => {
			if (!dateString) return ''
			const date = new Date(dateString)
			return date.toLocaleDateString()
		}

		return {
			cardColor,
			formType,
			truncate,
			formatDate,
			t,
		}
	},
}
</script>

<style scoped lang="scss">
.form-card {
	display: flex;
	flex-direction: column;
	background: var(--color-main-background);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 10px);
	cursor: pointer;
	overflow: hidden;
	transition: box-shadow 0.2s ease-in-out, border-color 0.2s ease-in-out, transform 0.2s ease-in-out;

	&:hover {
		border-color: var(--card-color);
		box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
		transform: translateY(-2px);
	}

	// The ring goes round the card, because the link it marks covers the whole card.
	&:has(.form-card__link:focus-visible) {
		outline: 2px solid var(--color-main-text);
		outline-offset: 2px;
	}

	&__header {
		height: 60px;
		background: var(--card-color);
		display: flex;
		align-items: flex-start;
		justify-content: flex-end;
		padding: 8px;
	}

	&__badge {
		display: inline-block;
		padding: 4px 10px;
		border-radius: var(--border-radius-pill, 100px);
		background: rgba(255, 255, 255, 0.9);
		color: var(--card-color);
		font-size: 11px;
		font-weight: 600;
		letter-spacing: 0.5px;
	}

	&__body {
		flex: 1;
		padding: 16px;
	}

	&__title {
		margin: 0 0 8px;
		font-size: 16px;
		font-weight: 600;
		color: var(--color-main-text);
		overflow: hidden;
		text-overflow: ellipsis;
		display: -webkit-box;
		-webkit-line-clamp: 2;
		-webkit-box-orient: vertical;
	}

	// Clear of Delete, which shows over the top right of the body.
	&:has(&__actions) &__title {
		margin-right: calc(var(--default-clickable-area, 34px) - 4px);
	}

	&__link {
		color: inherit;
		text-decoration: none;

		// Stretched over the card, so a click anywhere on it opens the form.
		&::after {
			content: '';
			position: absolute;
			inset: 0;
		}

		&:focus-visible {
			outline: none;
		}
	}

	&__description {
		margin: 0 0 12px;
		font-size: 13px;
		color: var(--color-text-maxcontrast);
		line-height: 1.4;
		overflow: hidden;
		text-overflow: ellipsis;
		display: -webkit-box;
		-webkit-line-clamp: 2;
		-webkit-box-orient: vertical;
	}

	&__meta {
		display: flex;
		align-items: center;
		gap: 16px;
		font-size: 12px;
		color: var(--color-text-maxcontrast);
	}

	&__responses {
		display: flex;
		align-items: center;
		gap: 4px;
		font-weight: 500;
	}

	&__date {
		margin-left: auto;
	}

	&__actions {
		position: absolute;
		// Above the link that covers the card.
		z-index: 1;
		top: 68px;
		right: 8px;
		opacity: 0;
		transition: opacity 0.2s ease-in-out;
	}

	// Shown to the keyboard too, else Delete takes the focus unseen.
	&:hover &__actions,
	&:has(:focus-visible) &__actions {
		opacity: 1;
	}

	// Make the card position relative for absolute positioning of actions
	position: relative;
}

@media (prefers-reduced-motion: reduce) {
	.form-card {
		transition: none;

		&:hover {
			transform: none;
		}

		&__actions {
			transition: none;
		}
	}
}
</style>
