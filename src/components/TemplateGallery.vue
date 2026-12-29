<template>
	<div class="template-gallery" :class="{ 'template-gallery--collapsed': isCollapsed }">
		<div class="template-gallery__header">
			<h3 class="template-gallery__title">{{ t('formvox', 'New form') }}</h3>
			<NcButton
				variant="tertiary"
				:aria-expanded="!isCollapsed"
				@click="toggleCollapsed"
			>
				<template #icon>
					<ChevronIcon :size="20" :class="{ 'chevron--up': !isCollapsed }" />
				</template>
				<!-- TRANSLATORS: Button that shows the list of form templates -->
				<template v-if="isCollapsed">{{ t('formvox', 'Show templates') }}</template>
				<!-- TRANSLATORS: Button that hides the list of form templates -->
				<template v-else>{{ t('formvox', 'Hide templates') }}</template>
			</NcButton>
		</div>

		<Transition name="slide">
			<div v-if="!isCollapsed" class="template-gallery__content">
				<div class="template-gallery__scroll">
					<!-- AI Card (only shown when AI provider is available) -->
					<TemplateCard
						v-if="aiAvailable"
						key="ai"
						:name="aiBusy ? t('formvox', 'AI is generating …') : t('formvox', 'Generate with AI')"
						:description="aiBusy ? t('formvox', 'Wait until current generation finishes') : t('formvox', 'Describe and let AI build it')"
						:icon="AiIcon"
						color="#7C4DFF"
						:class="{ 'template-card--disabled': aiBusy }"
						@select="!aiBusy && $emit('select-template', 'ai')"
					/>
					<TemplateCard
						v-for="template in templates"
						:key="template.id"
						:name="template.name"
						:description="template.description"
						:icon="template.icon"
						:color="template.color"
						@select="$emit('select-template', template.id)"
					/>
					<!-- Import Card (only shown when MS Forms is configured) -->
					<TemplateCard
						v-if="msFormsConfigured"
						key="import"
						:name="t('formvox', 'Import')"
						:description="t('formvox', 'From Microsoft Forms')"
						:icon="ImportIcon"
						color="#00A4EF"
						@select="showImportModal = true"
					/>
				</div>
			</div>
		</Transition>

		<!-- Import Modal -->
		<ImportModal
			:show="showImportModal"
			@close="showImportModal = false"
			@imported="onFormImported"
		/>
	</div>
</template>

<script>
import { ref, computed, onMounted } from 'vue'
import { NcButton } from '@nextcloud/vue'
import { useRouter } from 'vue-router'
import { t } from '@/utils/l10n'
import TemplateCard from './TemplateCard.vue'
import ImportModal from './ImportModal.vue'
import ChevronIcon from './icons/ChevronIcon.vue'
import FormIcon from './icons/FormIcon.vue'
import PollIcon from './icons/PollIcon.vue'
import SurveyIcon from './icons/SurveyIcon.vue'
import RegistrationIcon from './icons/RegistrationIcon.vue'
import DemoIcon from './icons/DemoIcon.vue'
import ImportIcon from './icons/ImportIcon.vue'
import AiIcon from 'vue-material-design-icons/Creation.vue'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

const STORAGE_KEY = 'formvox-templates-collapsed'

export default {
	name: 'TemplateGallery',
	components: {
		NcButton,
		TemplateCard,
		ImportModal,
		ChevronIcon,
	},
	props: {
		msFormsConfigured: {
			type: Boolean,
			default: false,
		},
	},
	emits: ['select-template'],
	setup(props, { emit }) {
		const router = useRouter()
		const isCollapsed = ref(false)
		const showImportModal = ref(false)
		const aiAvailable = ref(false)
		const aiBusy = ref(false)

		const refreshAiBusy = () => {
			try {
				aiBusy.value = sessionStorage.getItem('formvox_ai_generating') === '1'
			} catch (e) {
				aiBusy.value = false
			}
		}

		// On a fresh page load any pending generation is dead (PHP request was
		// killed when the browser disconnected) — clear the stale flag.
		try { sessionStorage.removeItem('formvox_ai_generating') } catch (e) { /* ignore */ }

		const builtinTemplates = [
			{
				id: 'survey',
				name: t('formvox', 'Survey'),
				description: t('formvox', 'Feedback and opinions'),
				icon: SurveyIcon,
				color: '#9C27B0',
			},
			{
				id: 'poll',
				name: t('formvox', 'Poll'),
				description: t('formvox', 'Quick voting form'),
				icon: PollIcon,
				color: '#FF9800',
			},
			{
				id: 'registration',
				name: t('formvox', 'Registration'),
				description: t('formvox', 'Collect contact info'),
				icon: RegistrationIcon,
				color: '#4CAF50',
			},
			{
				id: 'demo',
				name: t('formvox', 'Demo form'),
				description: t('formvox', 'All features showcase'),
				icon: DemoIcon,
				color: '#E91E63',
			},
			{
				id: 'blank',
				name: t('formvox', 'Blank form'),
				description: t('formvox', 'Start from scratch'),
				icon: FormIcon,
				color: '#2196F3',
			},
		]
		// Templates is a reactive computed: built-in templates + any admin
		// templates loaded from /api/templates (#100).
		const adminTemplates = ref([])
		const templates = computed(() => {
			return [
				...builtinTemplates,
				...adminTemplates.value.map(t => ({
					id: 'admin:' + t.id,
					name: t.title,
					description: t.description || '',
					icon: FormIcon,
					color: '#607D8B',
					adminTemplateId: t.id,
				})),
			]
		})

		const toggleCollapsed = () => {
			isCollapsed.value = !isCollapsed.value
			try {
				localStorage.setItem(STORAGE_KEY, isCollapsed.value ? 'true' : 'false')
			} catch (e) {
				// localStorage not available
			}
		}

		const onFormImported = (result) => {
			// Don't close modal automatically - let user see warnings first
			// Modal will close when user clicks "Open form" or "Close"
			// Navigation happens via openImportedForm in ImportModal
		}

		onMounted(async () => {
			try {
				const stored = localStorage.getItem(STORAGE_KEY)
				if (stored === 'true') {
					isCollapsed.value = true
				}
			} catch (e) {
				// localStorage not available
			}
			try {
				const resp = await axios.get(generateUrl('/apps/formvox/api/ai/status'))
				aiAvailable.value = !!resp.data?.available
			} catch (e) {
				aiAvailable.value = false
			}
			try {
				const resp = await axios.get(generateUrl('/apps/formvox/api/templates'))
				adminTemplates.value = resp.data?.templates || []
			} catch (e) {
				adminTemplates.value = []
			}
			refreshAiBusy()
			window.addEventListener('formvox-ai-state-change', refreshAiBusy)
		})

		return {
			isCollapsed,
			showImportModal,
			aiAvailable,
			aiBusy,
			templates,
			toggleCollapsed,
			onFormImported,
			msFormsConfigured: props.msFormsConfigured,
			ImportIcon,
			AiIcon,
			t,
		}
	},
}
</script>

<style scoped lang="scss">
.template-card--disabled {
	opacity: 0.6;
	cursor: not-allowed;
	pointer-events: none;
}

.template-gallery {
	margin-bottom: 24px;
	padding: 0 20px 0 44px;

	&__header {
		display: flex;
		align-items: center;
		justify-content: space-between;
		margin-bottom: 16px;
	}

	&__title {
		margin: 0;
		font-size: 18px;
		font-weight: 600;
		color: var(--color-main-text);
	}

	&__content {
		overflow: hidden;
	}

	&__scroll {
		display: flex;
		gap: 16px;
		overflow-x: auto;
		padding-bottom: 8px;
		scrollbar-width: thin;
		scrollbar-color: var(--color-border) transparent;

		&::-webkit-scrollbar {
			height: 6px;
		}

		&::-webkit-scrollbar-track {
			background: transparent;
		}

		&::-webkit-scrollbar-thumb {
			background: var(--color-border);
			border-radius: 3px;
		}
	}

	.chevron--up {
		transform: rotate(180deg);
	}
}

.slide-enter-active,
.slide-leave-active {
	transition: max-height 0.3s ease-in-out, opacity 0.3s ease-in-out;
	max-height: 200px;
	opacity: 1;
}

.slide-enter-from,
.slide-leave-to {
	max-height: 0;
	opacity: 0;
}

@media (prefers-reduced-motion: reduce) {
	.slide-enter-active,
	.slide-leave-active {
		transition: none;
	}

	.template-gallery .chevron--up {
		transition: none;
	}
}

@media (max-width: 768px) {
	.template-gallery {
		padding: 0 16px;

		&__scroll {
			gap: 12px;
		}
	}
}
</style>
