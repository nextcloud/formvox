<template>
  <NcContent app-name="formvox">
    <NcAppContent>
      <!-- Full width, as the inline editor's bar; the form below keeps its column. -->
      <div ref="topbar" class="editor-topbar">
        <div class="editor-topbar__side">
          <NcButton
            variant="tertiary"
            :aria-label="t('formvox', 'All forms')"
            :title="compactBar ? t('formvox', 'All forms') : undefined"
            @click="goBack"
          >
            <template #icon>
              <ArrowLeftIcon :size="20" />
            </template>
            <!-- TRANSLATORS: Link back to the list of all forms -->
            <template v-if="!compactBar">{{ t('formvox', 'All forms') }}</template>
          </NcButton>
        </div>

        <div class="editor-topbar__modes" role="tablist">
          <!-- button-vue: Nextcloud's global button rules (core inputs.css) skip it, as they skip NcButton -->
          <button
            type="button"
            role="tab"
            class="button-vue editor-topbar__mode"
            :class="{ 'editor-topbar__mode--on': !showPreview }"
            :aria-selected="!showPreview"
            :aria-label="t('formvox', 'Edit')"
            :title="compactBar ? t('formvox', 'Edit') : undefined"
            @click="showPreview = false"
          >
            <PencilIcon :size="16" />
            <span v-if="!compactBar">{{ t('formvox', 'Edit') }}</span>
          </button>
          <button
            type="button"
            role="tab"
            class="button-vue editor-topbar__mode"
            :class="{ 'editor-topbar__mode--on': showPreview }"
            :aria-selected="showPreview"
            :aria-label="t('formvox', 'Preview')"
            :title="compactBar ? t('formvox', 'Preview') : undefined"
            @click="showPreview = true"
          >
            <EyeIcon :size="16" />
            <span v-if="!compactBar">{{ t('formvox', 'Preview') }}</span>
          </button>
        </div>

        <div class="editor-topbar__side editor-topbar__actions">
          <NcButton
            variant="secondary"
            :title="compactBar ? t('formvox', 'Share') : undefined"
            :aria-label="t('formvox', 'Share')"
            @click="showShare = true"
          >
            <template #icon>
              <ShareIcon :size="20" />
            </template>
            <!-- TRANSLATORS: Verb: button that opens the share dialog -->
            <template v-if="!compactBar">{{ t('formvox', 'Share') }}</template>
          </NcButton>

          <NcButton
            v-if="canViewResponses"
            variant="primary"
            :title="compactBar ? t('formvox', 'Results') : undefined"
            :aria-label="t('formvox', 'Results')"
            @click="viewResults"
          >
            <template #icon>
              <ChartIcon :size="20" />
            </template>
            <!-- TRANSLATORS: Noun: button that opens the results -->
            <template v-if="!compactBar">{{ t('formvox', 'Results') }}</template>
          </NcButton>

          <NcActions>
            <NcActionButton v-if="hasPages" :disabled="!canEdit" @click="addPage">
              <template #icon>
                <PageIcon :size="20" />
              </template>
              <!-- TRANSLATORS: Verb: button -->
              {{ t('formvox', 'Add page') }}
            </NcActionButton>
            <NcActionButton :disabled="!canEdit" @click="togglePages">
              <template #icon>
                <PageIcon :size="20" />
              </template>
              {{ pagesToggleLabel }}
            </NcActionButton>
            <NcActionSeparator />
            <NcActionButton :disabled="!canEditSettings" @click="showBranding = true">
              <template #icon>
                <PaletteIcon :size="20" />
              </template>
              {{ t('formvox', 'Branding') }}
            </NcActionButton>
            <NcActionButton :disabled="!canEditSettings" @click="showSettings = true">
              <template #icon>
                <GroupIcon :size="20" />
              </template>
              <!-- TRANSLATORS: Verb: button to edit the form together with others -->
              {{ t('formvox', 'Work together') }}
            </NcActionButton>
          </NcActions>
        </div>
      </div>

      <div class="editor-container">
        <!-- Lock banner when another editor is active -->
        <div v-if="lockedByOther" class="permission-banner permission-banner--lock">
          <div class="lock-editor-info">
            <NcAvatar :user="lockingEditor?.userId" :display-name="lockingEditor?.displayName" :size="32" />
            <div class="lock-editor-text">
              <!-- TRANSLATORS: Shown instead of a name when it is not known who is editing -->
              <strong>{{ lockingEditor?.displayName || t('formvox', 'Someone') }}</strong>
              {{ t('formvox', 'is currently editing this form') }}
            </div>
          </div>
          <span class="lock-subtitle">{{ t('formvox', 'You can view the form but not make changes right now.') }}</span>
        </div>

        <!-- Permission banner for read-only users -->
        <div v-else-if="!hasEditPermission" class="permission-banner">
          <span class="permission-icon">🔒</span>
          <span>{{ t('formvox', 'You have read-only access to this form. Contact the owner to request edit permissions.') }}</span>
        </div>

        <!-- A save showed this tab can no longer edit the form -->
        <div v-if="blocked" class="save-error-banner" role="alert">
          <p v-if="blocked === 'changed'">
            <strong>{{ t('formvox', 'This form was changed elsewhere.') }}</strong>
            {{ t('formvox', 'Your latest changes are not saved. Reload to see the current version and continue from there.') }}
          </p>
          <p v-else-if="blocked === 'forbidden'">
            <strong>{{ t('formvox', 'You can no longer edit this form.') }}</strong>
            {{ t('formvox', 'Your latest changes are not saved. Ask the owner for edit rights.') }}
          </p>
          <p v-else>
            <strong>{{ t('formvox', 'This form no longer exists or was moved.') }}</strong>
            {{ t('formvox', 'Your latest changes are not saved.') }}
          </p>
          <NcButton v-if="blocked === 'changed'" variant="primary" @click="reload">
            {{ t('formvox', 'Reload') }}
          </NcButton>
        </div>

        <!-- The server refused the form: what is wrong, until a save goes through -->
        <div v-if="saveErrors.length" class="save-error-banner" role="alert">
          <p>
            <strong>{{ t('formvox', 'Your latest changes are not saved.') }}</strong>
            {{ t('formvox', 'Fix what is marked; the next change is saved again.') }}
          </p>
          <ul>
            <li v-for="(error, i) in saveErrors" :key="i">
              <template v-if="error.question">{{ questionLabel(error.question) }}: </template>{{ error.message }}
            </li>
          </ul>
        </div>

        <div class="editor-header">
          <div class="form-field">
            <label class="form-label">{{ t('formvox', 'Form title') }}</label>
            <NcTextField
              v-model="form.title"
              :disabled="!canEdit"
              :placeholder="t('formvox', 'Enter form title')"
              class="title-input"
              @update:model-value="debouncedSave"
            />
          </div>
          <div class="form-field">
            <label class="form-label">{{ t('formvox', 'Description') }}</label>
            <MarkdownEditor
              v-model="form.description"
              :align="form.descriptionAlign || 'left'"
              :disabled="!canEdit"
              :label="t('formvox', 'Description')"
              :placeholder="t('formvox', 'Enter description (optional)')"
              class="description-input"
              @update:model-value="debouncedSave"
              @update:align="updateDescriptionAlign"
            />
          </div>
        </div>

        <!-- Page tabs when pages are enabled -->
        <div v-if="hasPages && !showPreview" class="page-tabs" @focusin="revealFocusedTab">
          <!-- The tab takes the click, so its ⋯ and the edge around it open the page too, as before. -->
          <div
            v-for="(page, pageIndex) in form.pages"
            :key="page.id"
            class="page-tab"
            :class="{ active: currentPageIndex === pageIndex }"
            @click="currentPageIndex = pageIndex"
          >
            <!-- A button beside the ⋯ menu, not around it, so neither sits inside the other. -->
            <button
              type="button"
              class="page-tab__select"
              :aria-current="currentPageIndex === pageIndex ? 'page' : undefined"
              @pointerdown="notePointerPress"
              @contextmenu="leaveFocusAfterHold"
              @click="leaveFocus"
            >
              <span class="page-title">{{ page.title || t('formvox', 'Page {n}', { n: pageIndex + 1 }) }}</span>
              <span class="page-question-count">({{ page.questions.length }})</span>
            </button>
            <!-- The entries stop their click, so it never also reaches the tab, wherever the menu shows. -->
            <NcActions v-if="form.pages.length > 1" class="page-actions">
              <NcActionButton @click.stop="renamePage(pageIndex)">
                <template #icon>
                  <RenameIcon :size="20" />
                </template>
                <!-- TRANSLATORS: Verb: menu entry -->
                {{ t('formvox', 'Rename') }}
              </NcActionButton>
              <NcActionButton @click.stop="openRouting(pageIndex)">
                <template #icon>
                  <RouteIcon :size="20" />
                </template>
                <!-- TRANSLATORS: Menu entry that opens the page routing rules -->
                {{ t('formvox', 'Routing') }}
              </NcActionButton>
              <NcActionButton @click.stop="deletePage(pageIndex)">
                <template #icon>
                  <DeleteIcon :size="20" />
                </template>
                {{ t('formvox', 'Delete') }}
              </NcActionButton>
            </NcActions>
          </div>
        </div>

        <div v-if="showPreview" class="preview-container">
          <div v-if="publicPreviewUrl" class="preview-iframe-wrapper">
            <iframe
              :src="publicPreviewUrl"
              class="preview-iframe"
              frameborder="0"
            />
          </div>
          <div v-else class="preview-no-link">
            <p>{{ t('formvox', 'Create a public link first to preview the form.') }}</p>
            <NcButton variant="primary" @click="showShare = true">
              {{ t('formvox', 'Create public link') }}
            </NcButton>
          </div>
        </div>

        <div v-else class="questions-container">
          <!-- Page-based view -->
          <template v-if="hasPages">
            <draggable
              v-model="currentPageQuestions"
              item-key="id"
              handle=".drag-handle"
              group="questions"
              :disabled="!canEdit"
              :set-data="noDragText"
              @end="onDragEnd"
            >
              <template #item="{ element }">
                <div :class="{ 'section-header-wrapper': element.type === 'section', 'in-section-wrapper': element.sectionId && element.type !== 'section' }">
                  <QuestionEditor
                    :question="element"
                    :index="getQuestionIndex(element.id)"
                    :questions="form.questions"
                    :pages="form.pages"
                    :current-page-index="currentPageIndex"
                    :readonly="!canEdit"
                    :errors="errorsFor(element.id)"
                    :can-move-up="moves[element.id]?.up"
                    :can-move-down="moves[element.id]?.down"
                    @update="updateQuestionById(element.id, $event)"
                    @delete="deleteQuestionById(element.id)"
                    @duplicate="duplicateQuestionById(element.id)"
                    @move="moveQuestionToPage(element.id, $event)"
                    @move-to-section="moveQuestionToSection(element.id, $event)"
                    @reorder="moveInList(element.id, $event)"
                  />
                </div>
              </template>
            </draggable>

            <div v-if="currentPageQuestions.length === 0" class="empty-questions">
              <p>{{ t('formvox', 'No questions on this page. Click "Add question" to add one.') }}</p>
            </div>
          </template>

          <!-- Single page view (no pages) -->
          <template v-else>
            <draggable
              v-model="visibleFormQuestions"
              item-key="id"
              handle=".drag-handle"
              :disabled="!canEdit"
              :set-data="noDragText"
              @end="onDragEnd"
            >
              <template #item="{ element, index }">
                <div :class="{ 'section-header-wrapper': element.type === 'section', 'in-section-wrapper': element.sectionId && element.type !== 'section' }">
                  <QuestionEditor
                    :question="element"
                    :index="index"
                    :questions="form.questions"
                    :readonly="!canEdit"
                    :errors="errorsFor(element.id)"
                    :can-move-up="moves[element.id]?.up"
                    :can-move-down="moves[element.id]?.down"
                    @update="updateQuestionById(element.id, $event)"
                    @delete="element.type === 'section' ? deleteSectionById(element.id) : deleteQuestionById(element.id)"
                    @duplicate="duplicateQuestionById(element.id)"
                    @move-to-section="moveQuestionToSection(element.id, $event)"
                    @reorder="moveInList(element.id, $event)"
                  />
                </div>
              </template>
            </draggable>

            <div v-if="form.questions.length === 0" class="empty-questions">
              <p>{{ t('formvox', 'No questions yet. Click "Add question" to get started.') }}</p>
            </div>
          </template>

          <div v-if="canEdit && !showPreview" class="add-question-rail">
            <NcButton variant="primary" @click="addQuestion">
              <template #icon>
                <PlusIcon :size="20" />
              </template>
              <!-- TRANSLATORS: Verb: button -->
              {{ t('formvox', 'Add question') }}
            </NcButton>
            <NcButton variant="tertiary" @click="addSection">
              <template #icon>
                <SectionIcon :size="20" />
              </template>
              <!-- TRANSLATORS: Verb: button -->
              {{ t('formvox', 'Add section') }}
            </NcButton>
            <NcButton variant="tertiary" @click="addDescriptor">
              <template #icon>
                <InfoIcon :size="20" />
              </template>
              {{ t('formvox', 'Add info block') }}
            </NcButton>
          </div>
        </div>

      </div>
    </NcAppContent>

    <SettingsPanel
      v-if="showSettings"
      :file-id="fileId"
      @close="showSettings = false"
    />

    <ShareDialog
      v-if="showShare"
      :file-id="fileId"
      :form="form"
      :can-share="canShare"
      :can-edit-settings="canEditSettings"
      :password-enforced="linkPasswordEnforced"
      @close="showShare = false"
    />

    <FormBrandingEditor
      v-if="showBranding"
      :branding="form.branding"
      :file-id="fileId"
      @update:branding="updateBranding"
      @close="showBranding = false"
    />

    <PageRoutingEditor
      v-if="showRouting !== null"
      :page="form.pages[showRouting]"
      :pages="form.pages"
      :questions="form.questions"
      @update:routing="updatePageRouting"
      @close="showRouting = null"
    />
  </NcContent>
</template>

<script>
import { ref, reactive, computed, onMounted, onBeforeUnmount } from 'vue';
import {
  NcContent,
  NcAppContent,
  NcButton,
  NcActions,
  NcActionButton,
  NcActionSeparator,
  NcTextField,
  NcTextArea,
  NcAvatar,
} from '@nextcloud/vue';
import { generateUrl } from '@nextcloud/router';
import axios from '@nextcloud/axios';
import { showError, showSuccess, showWarning } from '@nextcloud/dialogs';
import { removeReferencesToQuestion, removeRoutingToPage } from '@/utils/formReferences';
import { keepRespondentEmailOn } from '@/utils/respondentEmail';
import { settleMove, moveItem, movesOf } from '@/utils/questionOrder';
import { noDragText } from '@/utils/dragText';
import { t } from '@/utils/l10n';
import { v4 as uuidv4 } from 'uuid';
import draggable from 'vuedraggable';
import QuestionEditor from '../components/QuestionEditor.vue';
import MarkdownEditor from '../components/MarkdownEditor.vue';
import SettingsPanel from '../components/SettingsPanel.vue';
import ShareDialog from '../components/ShareDialog.vue';
import FormBrandingEditor from '../components/FormBrandingEditor.vue';
import PageRoutingEditor from '../components/PageRoutingEditor.vue';
import PlusIcon from '../components/icons/PlusIcon.vue';
import EyeIcon from 'vue-material-design-icons/Eye.vue';
import PencilIcon from 'vue-material-design-icons/Pencil.vue';
import ShareIcon from '../components/icons/ShareIcon.vue';
import ChartIcon from '../components/icons/ChartIcon.vue';
import SectionIcon from 'vue-material-design-icons/CardText.vue';
import InfoIcon from 'vue-material-design-icons/InformationOutline.vue';
import ArrowLeftIcon from '../components/icons/ArrowLeftIcon.vue';
import RouteIcon from 'vue-material-design-icons/DirectionsFork.vue';
// The ⋯ menu takes Material icons only: NcActionButton gives them, and only them, the width that lines its entries up.
import PageIcon from 'vue-material-design-icons/FileDocumentOutline.vue';
import PaletteIcon from 'vue-material-design-icons/Palette.vue';
import GroupIcon from 'vue-material-design-icons/AccountGroup.vue';
import RenameIcon from 'vue-material-design-icons/PencilOutline.vue';
import DeleteIcon from 'vue-material-design-icons/TrashCanOutline.vue';

// Well above the lock waits (the save's, then the title rename's) with room for a big form on slow storage: only a save
// that never answers is given up, and a given-up save is checked against the form (settleLostSave).
const SAVE_TIMEOUT_MS = 180000;
// The check of a lost save only reads, waiting at most for a writer's lock: it need not hold later saves back as long.
const SETTLE_TIMEOUT_MS = 30000;

export default {
  name: 'Editor',
  components: {
    NcContent,
    NcAppContent,
    NcButton,
    NcActions,
    NcActionButton,
    NcActionSeparator,
    NcTextField,
    NcTextArea,
    draggable,
    QuestionEditor,
    MarkdownEditor,
    SettingsPanel,
    ShareDialog,
    FormBrandingEditor,
    PageRoutingEditor,
    NcAvatar,
    PlusIcon,
    EyeIcon,
    PencilIcon,
    ShareIcon,
    ChartIcon,
    PageIcon,
    PaletteIcon,
    GroupIcon,
    RenameIcon,
    DeleteIcon,
    ArrowLeftIcon,
    RouteIcon,
    SectionIcon,
    InfoIcon,
  },
  props: {
    fileId: {
      type: Number,
      required: true,
    },
    initialForm: {
      type: Object,
      required: true,
    },
    role: {
      type: String,
      required: true,
    },
    permissions: {
      type: Object,
      required: true,
    },
    adminBranding: {
      type: Object,
      default: null,
    },
    linkPasswordEnforced: {
      type: Boolean,
      default: false,
    },
  },
  setup(props) {
    // Deep copy to preserve nested objects like question.validation
    const form = reactive(JSON.parse(JSON.stringify(props.initialForm)));
    // The title binds to NcTextField, which crashes on a null value (renders
    // via .toString(), no guard — #134). A stored form can carry title: null
    // (AI-generated, imported, or built through the API — the backend read
    // paths all use `title ?? ''`), which would crash the whole editor on open.
    // Coerce the top-level text fields to '' up front.
    if (form.title === null || form.title === undefined) form.title = '';
    if (form.description === null) form.description = '';
    const saving = ref(false);
    // What the server refused in the last save, per question (400 invalid_form).
    const saveErrors = ref([]);
    let shownSaveErrors = '';
    const showSettings = ref(false);
    const showShare = ref(false);
    const showBranding = ref(false);
    const showPreview = ref(false);
    const showRouting = ref(null);
    const currentPageIndex = ref(0);

    // Presence
    const activeEditors = ref([]);
    const myFirstSeen = ref(null);
    let presenceInterval = null;

    let saveTimeout = null;
    // A save asked for while one is under way: sent after it, on the revision it got back.
    let saveAgain = false;
    // The ids of this tab's saves without an answer since its last known revision, asked about again on a later refusal.
    let unsettled = [];

    // Permission checks
    const hasEditPermission = computed(() => props.permissions?.editQuestions ?? false);
    // The editor who arrived first (has smallest firstSeen) gets priority
    const lockingEditor = computed(() => {
      if (activeEditors.value.length === 0) return null;
      // Find the editor who was there first
      return activeEditors.value.reduce((earliest, e) =>
        !earliest || e.firstSeen < earliest.firstSeen ? e : earliest, null);
    });

    // Only locked if another editor was there before us
    const lockedByOther = computed(() => {
      if (activeEditors.value.length === 0) return false;
      if (!myFirstSeen.value) return true; // Be safe: if we don't know our own firstSeen, assume locked
      // Check if any other editor arrived before us
      return activeEditors.value.some(e => e.firstSeen <= myFirstSeen.value);
    });
    // Set when a save showed the form can no longer be edited here: 'changed' elsewhere, 'forbidden' or 'gone'.
    const blocked = ref(null);
    const canEdit = computed(() => hasEditPermission.value && !lockedByOther.value && !blocked.value);
    const canEditSettings = computed(() => (props.permissions?.editSettings ?? false) && !lockedByOther.value && !blocked.value);
    const canViewResponses = computed(() => props.permissions?.viewResponses ?? false);
    const canShare = computed(() => props.permissions?.canShare ?? false);

    // Computed: get public preview URL (if public token exists)
    const publicPreviewUrl = computed(() => {
      const token = form.settings?.public_token;
      if (!token) return null;
      return generateUrl('/apps/formvox/public/{fileId}/{token}', {
        fileId: props.fileId,
        token: token
      });
    });

    // Computed: check if pages are enabled
    const hasPages = computed(() => {
      return Array.isArray(form.pages) && form.pages.length > 0;
    });

    // When the labels do not fit, in any language or font, the top bar shows icons only and NcButton draws
    // them square; they come back once the bar is as wide as they needed.
    const topbar = ref(null);
    const compactBar = ref(false);
    let labelledWidth = 0;
    let topbarObserver = null;
    const fitTopbar = () => {
      const bar = topbar.value;
      if (!bar) return;
      if (!compactBar.value && bar.scrollWidth > bar.clientWidth) {
        labelledWidth = bar.scrollWidth;
        compactBar.value = true;
      } else if (compactBar.value && bar.clientWidth >= labelledWidth) {
        compactBar.value = false;
      }
    };
    onMounted(() => {
      if (typeof ResizeObserver !== 'function' || !topbar.value) return;
      topbarObserver = new ResizeObserver(fitTopbar);
      // The parts too: a label that grows (a late font) does not resize the bar itself.
      for (const element of [topbar.value, ...topbar.value.children]) topbarObserver.observe(element);
    });
    onBeforeUnmount(() => topbarObserver?.disconnect());

    // One string, not two v-if blocks: NcActionButton reads its label from a plain text child only.
    const pagesToggleLabel = computed(() => (hasPages.value
      // TRANSLATORS: Verb: button that turns off splitting the form into pages
      ? t('formvox', 'Disable pages')
      // TRANSLATORS: Verb: button that splits the form into pages
      : t('formvox', 'Enable pages')));

    // Computed: get questions for the current page
    const currentPageQuestions = computed({
      get() {
        if (!hasPages.value) return [];
        const page = form.pages[currentPageIndex.value];
        if (!page) return [];
        // Return the actual question objects for this page, hiding
        // auto-generated helper questions (e.g. confirmation email) #103.
        return page.questions
          .map(qId => form.questions.find(q => q.id === qId))
          .filter(q => q && !q.autoGenerated);
      },
      set(newQuestions) {
        if (!hasPages.value) return;
        // Update the page's question IDs based on the new order, preserving
        // any auto-generated helper questions at their original position.
        const visibleIds = newQuestions.map(q => q.id);
        const autoIds = form.pages[currentPageIndex.value].questions
          .filter(qId => {
            const q = form.questions.find(x => x.id === qId);
            return q && q.autoGenerated;
          });
        form.pages[currentPageIndex.value].questions = [...visibleIds, ...autoIds];
        debouncedSave();
      }
    });

    // Single-page editor view: visible (non-auto-generated) questions only.
    const visibleFormQuestions = computed({
      get() {
        return (form.questions || []).filter(q => !q.autoGenerated);
      },
      set(newQuestions) {
        // Merge: keep auto-generated questions at the end of the array.
        const auto = (form.questions || []).filter(q => q.autoGenerated);
        form.questions = [...newQuestions, ...auto];
        debouncedSave();
      }
    });

    const save = async () => {
      if (blocked.value) {
        return;
      }
      if (!canEdit.value) {
        showError(t('formvox', 'You do not have permission to edit this form'));
        return;
      }
      // One at a time: a save waiting on a busy form would refuse its follow-up as changed elsewhere (review of 3b-3b).
      if (saving.value) {
        saveAgain = true;
        return;
      }
      saving.value = true;
      // Settings are saved where they are changed (share dialog), key by key, so a stale tab cannot undo them.
      const payload = {
        title: form.title,
        description: form.description,
        descriptionAlign: form.descriptionAlign || 'left',
        questions: form.questions,
        pages: form.pages,
        branding: form.branding,
      };
      const sent = { id: uuidv4(), revision: form.revision };
      // The structure this tab last saw, the server refusing the save when it changed since; and this save's own id,
      // kept with the form, so a lost answer can be settled exactly (review of 3b-4d).
      const headers = { 'X-FormVox-Save-Id': sent.id };
      if (sent.revision) {
        headers['If-Match'] = `"${sent.revision}"`;
      }
      try {
        const response = await axios.put(
          generateUrl('/apps/formvox/api/form/{fileId}', { fileId: props.fileId }),
          payload,
          { timeout: SAVE_TIMEOUT_MS, headers },
        );
        if (response?.data?.form?.revision) {
          form.revision = response.data.form.revision;
        }
        // A save went through on the revision before: a lost one either landed before it or is refused when it lands.
        unsettled = [];
        saveErrors.value = [];
        shownSaveErrors = '';
        showSuccess(t('formvox', 'All changes saved'));
      } catch (error) {
        const data = error.response?.data || {};
        // No answer, a proxy's or PHP's error page, or an error after the write: the save may have arrived. Only busy
        // (the form never taken) and a full quota (the form put back) say it did not (review of 3b-3d to 3b-4e).
        const unanswered = !error.response || (error.response.status >= 500 && data.reason !== 'busy' && error.response.status !== 507);
        if (sent.revision && unanswered) {
          unsettled.push(sent.id);
          const { verdict, id } = await settleLostSaves();
          if (verdict === 'saved' && id !== sent.id) {
            // An earlier one of this tab landed; this one, with later edits, did not: sent again on that revision.
            saveAgain = true;
          } else if (verdict === 'saved') {
            saveErrors.value = [];
            shownSaveErrors = '';
            showSuccess(t('formvox', 'All changes saved'));
          } else if (verdict === 'changed') {
            blocked.value = 'changed';
          } else {
            showError(t('formvox', 'Failed to save form'));
          }
        } else if (error.response?.status === 400 && data.reason === 'invalid_form') {
          saveErrors.value = Array.isArray(data.errors) ? data.errors : [];
          // Every save sends the whole form, so one broken question fails each change: tell it once.
          const key = JSON.stringify(saveErrors.value);
          if (key !== shownSaveErrors) {
            shownSaveErrors = key;
            showError(data.error || t('formvox', 'Failed to save form'));
          }
        } else if (error.response?.status === 412 && data.reason === 'changed_elsewhere') {
          // Refused perhaps only because a lost save of this tab landed after all: then sent again on its revision.
          if (unsettled.length > 0 && (await settleLostSaves()).verdict === 'saved') {
            saveAgain = true;
          } else {
            blocked.value = 'changed';
          }
        } else if (error.response?.status === 403) {
          // Rights taken away while editing: stop, rather than fail again on every key.
          blocked.value = 'forbidden';
        } else if (error.response?.status === 404) {
          blocked.value = 'gone';
        } else {
          showError(data.error || t('formvox', 'Failed to save form'));
        }
        console.error(error);
      } finally {
        saving.value = false;
        if (saveAgain) {
          saveAgain = false;
          // The re-send carries every change so far; a timer still pending would send the same again.
          clearTimeout(saveTimeout);
          saveTimeout = null;
          save();
        }
      }
    };

    /**
     * This tab's saves without an answer: 'saved' (with its id) when the form's last save is one of them and nothing
     * changed it since; 'changed' when another change came after the revision they were sent on, which refuses them;
     * 'unknown' while neither can be told, kept to ask again (review of 3b-4e).
     */
    const settleLostSaves = async () => {
      const base = form.revision;
      try {
        const response = await axios.get(generateUrl('/apps/formvox/api/form/{fileId}', { fileId: props.fileId }), { timeout: SETTLE_TIMEOUT_MS });
        const stored = response?.data?.form;
        const last = stored?._lastSave;
        if (stored?.revision && last?.revision === stored.revision && unsettled.includes(last.id)) {
          form.revision = stored.revision;
          unsettled = [];
          return { verdict: 'saved', id: last.id };
        }
        if (stored?.revision && stored.revision !== base) {
          unsettled = [];
          return { verdict: 'changed' };
        }
      } catch (e) {
        // Still no answer.
      }
      return { verdict: 'unknown' };
    };

    const reload = () => window.location.reload();

    const errorsFor = (questionId) => saveErrors.value
      .filter(error => error.question === questionId)
      .map(error => error.message);

    const questionLabel = (questionId) => {
      const index = form.questions.findIndex(q => q.id === questionId);
      if (index === -1) {
        return questionId;
      }
      const text = String(form.questions[index].question || '').trim();
      return text ? '“' + (text.length > 60 ? text.slice(0, 57) + '…' : text) + '”' : t('formvox', 'Question {n}', { n: index + 1 });
    };

    const debouncedSave = () => {
      if (saveTimeout) {
        clearTimeout(saveTimeout);
      }
      // Each save rewrites the whole file, responses included: wait for a pause in typing.
      saveTimeout = setTimeout(save, 2000);
    };

    const updateDescriptionAlign = (align) => {
      form.descriptionAlign = align;
      debouncedSave();
    };

    // Group questions into display items for the editor
    const editorDisplayItems = computed(() => {
      const items = [];
      const sectionChildren = {};

      // Collect children per section
      for (const q of form.questions) {
        if (q.sectionId) {
          if (!sectionChildren[q.sectionId]) sectionChildren[q.sectionId] = [];
          sectionChildren[q.sectionId].push(q);
        }
      }

      // Build display items in order (top-level only)
      for (const q of form.questions) {
        if (q.sectionId) continue; // Skip, will be rendered inside section
        if (q.type === 'section') {
          items.push({
            type: 'section-group',
            id: 'sg-' + q.id,
            section: q,
            questions: sectionChildren[q.id] || [],
          });
        } else {
          items.push({ type: 'question', id: q.id, question: q });
        }
      }
      return items;
    });

    // The list the editor shows: the current page's, or the whole form's without pages.
    const shownList = () => (hasPages.value ? currentPageQuestions.value : visibleFormQuestions.value);
    const showOrder = (order) => {
      if (hasPages.value) {
        currentPageQuestions.value = order;
      } else {
        visibleFormQuestions.value = order;
      }
    };

    // Positions count in the list as shown, so a drop in place leaves the generated questions where they are.
    const onDragEnd = (evt) => {
      const shown = shownList();
      const newIndex = evt?.newIndex;
      if (newIndex === undefined || newIndex < 0 || newIndex >= shown.length) {
        debouncedSave();
        return;
      }
      const order = settleMove(shown, newIndex);
      if (order.some((q, i) => q !== shown[i])) {
        showOrder(order);
      } else {
        debouncedSave();
      }
    };

    // The move buttons and menu entries place an item as a drop there does.
    const moveInList = (questionId, direction) => {
      if (!canEdit.value) {
        return;
      }
      const order = moveItem(shownList(), questionId, direction);
      if (order) {
        showOrder(order);
      }
    };

    const moves = computed(() => movesOf(shownList()));

    const moveQuestionToSection = (questionId, sectionId) => {
      const currentIndex = getQuestionIndex(questionId);
      if (currentIndex === -1) {
        return;
      }
      // Remove the question from its current position
      const [question] = form.questions.splice(currentIndex, 1);

      // Set the sectionId
      question.sectionId = sectionId;

      // Find the last question in this section, or the section header itself
      let insertAfter = form.questions.findIndex(q => q.id === sectionId);
      for (let i = insertAfter + 1; i < form.questions.length; i++) {
        if (form.questions[i].sectionId === sectionId) {
          insertAfter = i;
        } else {
          break;
        }
      }

      // Insert after the last section member
      form.questions.splice(insertAfter + 1, 0, question);
      debouncedSave();
    };

    const deleteSectionById = (sectionId) => {
      // Remove section and unlink its questions
      form.questions.forEach(q => {
        if (q.sectionId === sectionId) {
          delete q.sectionId;
        }
      });
      const index = form.questions.findIndex(q => q.id === sectionId);
      if (index !== -1) {
        form.questions.splice(index, 1);
      }
      if (hasPages.value) {
        form.pages.forEach(page => {
          page.questions = page.questions.filter(qId => qId !== sectionId);
        });
      }
      debouncedSave();
    };

    const addSection = () => {
      const newSection = {
        id: `s${uuidv4().split('-')[0]}`,
        type: 'section',
        question: '',
        description: '',
        required: false,
        options: [],
        showIf: null,
      };
      form.questions.push(newSection);
      if (hasPages.value && form.pages[currentPageIndex.value]) {
        form.pages[currentPageIndex.value].questions.push(newSection.id);
      }
      debouncedSave();
    };

    const addDescriptor = () => {
      // A descriptor is a markdown info block — it renders content to the
      // respondent but has no answer, so it's excluded from validation,
      // results, and CSV/JSON exports just like a section header (#64).
      const newDescriptor = {
        id: `d${uuidv4().split('-')[0]}`,
        type: 'descriptor',
        question: '',
        description: '',
        required: false,
        showIf: null,
      };
      form.questions.push(newDescriptor);
      if (hasPages.value && form.pages[currentPageIndex.value]) {
        form.pages[currentPageIndex.value].questions.push(newDescriptor.id);
      }
      debouncedSave();
    };

    const addQuestion = () => {
      const newQuestion = {
        id: `q${uuidv4().split('-')[0]}`,
        type: 'text',
        question: '',
        description: '',
        required: false,
        options: [],
        showIf: null,
      };
      form.questions.push(newQuestion);
      // If pages are enabled, add to current page
      if (hasPages.value && form.pages[currentPageIndex.value]) {
        form.pages[currentPageIndex.value].questions.push(newQuestion.id);
      }
      debouncedSave();
    };

    // Conditions and routing on a deleted question would be refused by the server, so they go too.
    const forgetQuestion = (questionId) => {
      if (removeReferencesToQuestion(form, questionId) > 0) {
        showWarning(t('formvox', 'Conditions and page routing that used this question were removed too'));
      }
    };

    // Page management functions
    const togglePages = () => {
      if (hasPages.value) {
        // Disable pages: flatten all questions back to simple list
        form.pages = [];
        currentPageIndex.value = 0;
      } else {
        // Enable pages: create first page with all existing questions
        form.pages = [{
          id: `p${uuidv4().split('-')[0]}`,
          title: '',
          questions: form.questions.map(q => q.id),
        }];
        currentPageIndex.value = 0;
      }
      debouncedSave();
    };

    const addPage = () => {
      if (!hasPages.value) return;
      const newPage = {
        id: `p${uuidv4().split('-')[0]}`,
        title: '',
        questions: [],
      };
      form.pages.push(newPage);
      currentPageIndex.value = form.pages.length - 1;
      debouncedSave();
    };

    const deletePage = (pageIndex) => {
      if (!hasPages.value || form.pages.length <= 1) return;
      // Move this page's questions onto a neighbouring page instead of leaving
      // them unassigned — an orphaned question is invisible to respondents yet
      // still enforced by the server if required, breaking submission (#6).
      const removed = form.pages[pageIndex];
      const targetIndex = pageIndex > 0 ? pageIndex - 1 : 1; // prev page, or next when deleting the first
      form.pages.splice(pageIndex, 1);
      if (removed && removeRoutingToPage(form, removed.id) > 0) {
        showWarning(t('formvox', 'Page routing that led to this page was removed too'));
      }
      const target = form.pages[Math.min(targetIndex, form.pages.length - 1)];
      if (target && Array.isArray(removed?.questions) && removed.questions.length) {
        target.questions.push(...removed.questions);
      }
      // Adjust current page index if needed
      if (currentPageIndex.value >= form.pages.length) {
        currentPageIndex.value = form.pages.length - 1;
      }
      debouncedSave();
    };

    const renamePage = (pageIndex) => {
      const page = form.pages[pageIndex];
      // TRANSLATORS: Prompt in a browser dialog
      const newTitle = prompt(t('formvox', 'Enter page title:'), page.title || '');
      if (newTitle !== null) {
        page.title = newTitle;
        debouncedSave();
      }
    };

    // Only a press of the mouse or a finger gives the focus up; Enter, Space and assistive tools click without one and keep it.
    let pressedByPointer = false;
    // Firefox scrolls with the keys from the selection, which a press on plain text put there.
    const placeCaret = (x, y) => {
      const caret = document.caretPositionFromPoint?.(x, y);
      if (caret) window.getSelection().collapse(caret.offsetNode, caret.offset);
    };
    const notePointerPress = (event) => {
      pressedByPointer = true;
      // A finger focuses the button only later, by a tap or a long press, and their click or menu gives that up.
      if (event.pointerType === 'touch') return;
      const { currentTarget: button, clientX, clientY } = event;
      // The browser focuses the button after this listener, and a mouse press may end without a click: another button, or dragged off.
      setTimeout(() => {
        if (document.activeElement === button) button.blur();
        // As any press on the plain tab's text did; a word the right button selected in the button stays.
        if (!button.contains(window.getSelection().anchorNode)) placeCaret(clientX, clientY);
      });
    };
    // A click leaves focus nowhere, as on the plain tab before, so Space scrolls after it and no ring shows.
    const leaveFocus = (event) => {
      const byPointer = pressedByPointer && event.detail > 0;
      pressedByPointer = false;
      if (!byPointer) return;
      document.activeElement?.blur();
      placeCaret(event.clientX, event.clientY);
    };
    // Chromium focuses the button for a finger's long press just before its menu, which brings no click; the menu key comes as a mouse.
    const leaveFocusAfterHold = (event) => {
      if (event.pointerType === 'touch') event.currentTarget.blur();
    };

    // Browsers leave a half-shown tab cut off when Tab reaches it, so scroll it in whole; a click leaves the strip be.
    const revealFocusedTab = (event) => {
      if (!event.target.matches(':focus-visible')) return;
      const strip = event.currentTarget;
      // The strip's padding is the room its end tabs get, and holds the ring and its halo.
      const room = parseFloat(getComputedStyle(strip).paddingLeft) || 0;
      const control = event.target.getBoundingClientRect();
      const view = strip.getBoundingClientRect();
      // Whole pixels, rounded outward, as browsers round scrollLeft and would cut off the halo's last pixel.
      if (control.left - room < view.left) {
        strip.scrollLeft -= Math.ceil(view.left - (control.left - room));
      } else if (control.right + room > view.right) {
        strip.scrollLeft += Math.ceil(control.right + room - view.right);
      }
    };

    // Page-aware question management
    const getQuestionIndex = (questionId) => {
      return form.questions.findIndex(q => q.id === questionId);
    };

    const updateQuestionById = (questionId, updatedQuestion) => {
      const index = getQuestionIndex(questionId);
      if (index !== -1) {
        form.questions[index] = updatedQuestion;
        keepRespondentEmailOn(form.questions, updatedQuestion);
        debouncedSave();
      }
    };

    const deleteQuestionById = (questionId) => {
      const index = getQuestionIndex(questionId);
      if (index !== -1) {
        form.questions.splice(index, 1);
        // Also takes it off its page.
        forgetQuestion(questionId);
        debouncedSave();
      }
    };

    const duplicateQuestionById = (questionId) => {
      const index = getQuestionIndex(questionId);
      if (index !== -1) {
        const original = form.questions[index];
        const duplicate = {
          ...JSON.parse(JSON.stringify(original)),
          id: `q${uuidv4().split('-')[0]}`,
        };
        // The confirmation goes to one question: the original keeps it.
        delete duplicate.useAsRespondentEmail;
        form.questions.splice(index + 1, 0, duplicate);
        // Also add to current page after the original
        if (hasPages.value) {
          const page = form.pages[currentPageIndex.value];
          const qIndex = page.questions.indexOf(questionId);
          if (qIndex !== -1) {
            page.questions.splice(qIndex + 1, 0, duplicate.id);
          }
        }
        debouncedSave();
      }
    };

    const moveQuestionToPage = (questionId, targetPageIndex) => {
      if (!hasPages.value) return;

      // Remove from current page
      const currentPage = form.pages[currentPageIndex.value];
      const qIndex = currentPage.questions.indexOf(questionId);
      if (qIndex !== -1) {
        currentPage.questions.splice(qIndex, 1);
      }

      // Add to target page
      const targetPage = form.pages[targetPageIndex];
      if (targetPage) {
        targetPage.questions.push(questionId);
      }

      debouncedSave();
    };

    const updateBranding = (newBranding) => {
      form.branding = newBranding;
      debouncedSave();
    };

    const viewResults = () => {
      window.location.href = generateUrl('/apps/formvox/results/{fileId}', { fileId: props.fileId });
    };

    const goBack = () => {
      window.location.href = generateUrl('/apps/formvox');
    };

    // Page routing
    const openRouting = (pageIndex) => {
      showRouting.value = pageIndex;
    };

    const updatePageRouting = (routing) => {
      if (showRouting.value !== null && form.pages[showRouting.value]) {
        form.pages[showRouting.value].routing = routing;
        debouncedSave();
      }
    };

    // Presence: only editors announce themselves, because it locks others out.
    const sendHeartbeat = async () => {
      if (!hasEditPermission.value) {
        return;
      }
      try {
        await axios.post(
          generateUrl('/apps/formvox/api/form/{fileId}/presence', { fileId: props.fileId })
        );
      } catch (e) { /* ignore */ }
    };

    const fetchPresence = async () => {
      try {
        const res = await axios.get(
          generateUrl('/apps/formvox/api/form/{fileId}/presence', { fileId: props.fileId })
        );
        activeEditors.value = res.data.editors || [];
        if (res.data.myFirstSeen) {
          myFirstSeen.value = res.data.myFirstSeen;
        }
      } catch (e) { /* ignore */ }
    };

    onMounted(() => {
      sendHeartbeat();
      fetchPresence();
      presenceInterval = setInterval(() => {
        sendHeartbeat();
        fetchPresence();
      }, 30000);
    });

    onBeforeUnmount(() => {
      if (presenceInterval) {
        clearInterval(presenceInterval);
      }
    });

    return {
      form,
      showSettings,
      showShare,
      showBranding,
      showPreview,
      currentPageIndex,
      hasPages,
      pagesToggleLabel,
      compactBar,
      topbar,
      currentPageQuestions,
      publicPreviewUrl,
      canEdit,
      canEditSettings,
      hasEditPermission,
      lockedByOther,
      canViewResponses,
      canShare,
      debouncedSave,
      save,
      blocked,
      reload,
      saveErrors,
      errorsFor,
      questionLabel,
      updateDescriptionAlign,
      addDescriptor,
      visibleFormQuestions,
      addSection,
      editorDisplayItems,
      onDragEnd,
      moveInList,
      moves,
      noDragText,
      moveQuestionToSection,
      deleteSectionById,
      addQuestion,
      togglePages,
      addPage,
      deletePage,
      renamePage,
      notePointerPress,
      leaveFocus,
      leaveFocusAfterHold,
      revealFocusedTab,
      getQuestionIndex,
      updateQuestionById,
      deleteQuestionById,
      duplicateQuestionById,
      moveQuestionToPage,
      updateBranding,
      viewResults,
      goBack,
      showRouting,
      openRouting,
      updatePageRouting,
      activeEditors,
      lockingEditor,
      t,
    };
  },
};
</script>

<style scoped lang="scss">
.editor-container {
  max-width: 800px;
  margin: 0 auto;
  padding: 20px;
}

.editor-topbar {
  position: sticky;
  top: 0;
  z-index: 5;
  display: grid;
  // Equal sides keep the switch in the middle; a side never gets narrower than its buttons.
  grid-template-columns: minmax(max-content, 1fr) auto minmax(max-content, 1fr);
  align-items: center;
  gap: 8px;
  min-height: 56px;
  padding: 8px 12px;
  box-sizing: border-box;
  background: var(--color-main-background);
  border-bottom: 1px solid var(--color-border);
}

.editor-topbar__side {
  display: flex;
  align-items: center;
  gap: 8px;
}

.editor-topbar__actions {
  justify-content: flex-end;
}

.editor-topbar__modes {
  display: inline-flex;
  gap: 2px;
  padding: 3px;
  border-radius: var(--border-radius-pill, 100px);
  background: var(--color-background-hover);
}

.editor-topbar__mode {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-height: 30px;
  margin: 0;
  padding: 0 14px;
  border: 0;
  border-radius: var(--border-radius-pill, 100px);
  background: transparent;
  color: var(--color-main-text);
  font: inherit;
  font-weight: 600;
  // A label that does not fit must overflow, not wrap, so the top bar sees it and shows icons.
  white-space: nowrap;
  cursor: pointer;

  &:hover {
    background: var(--color-background-dark);
  }

  // Core's focus ring skips .button-vue, so the switch draws its own.
  &:focus-visible {
    outline: 2px solid var(--color-main-text);
    outline-offset: 2px;
  }

  &--on,
  &--on:hover {
    background: var(--color-primary-element);
    color: var(--color-primary-element-text);
  }
}

.save-error-banner {
  padding: 12px 16px;
  margin-bottom: 20px;
  background: var(--color-error-light, #fde8e8);
  border: 1px solid var(--color-error);
  border-radius: var(--border-radius-large);
  color: var(--color-error-text, var(--color-main-text));

  p {
    margin: 0 0 4px;
  }

  ul {
    margin: 0;
    padding-inline-start: 20px;
    list-style: disc;
  }
}

.permission-banner {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 12px 16px;
  margin-bottom: 20px;
  background: var(--color-warning-light, #fff3cd);
  border: 1px solid var(--color-warning, #ffc107);
  border-radius: var(--border-radius-large);
  color: var(--color-warning-text, #856404);

  .permission-icon {
    font-size: 20px;
  }

  &--lock {
    flex-direction: column;
    align-items: flex-start;
    gap: 8px;
    background: var(--color-background-hover);
    border: 1px solid var(--color-border);
    color: var(--color-main-text);

    .lock-editor-info {
      display: flex;
      align-items: center;
      gap: 10px;
    }

    .lock-editor-text {
      font-size: 14px;

      strong {
        font-weight: 600;
      }
    }

    .lock-subtitle {
      font-size: 13px;
      color: var(--color-text-maxcontrast);
    }
  }
}

.editor-header {
  margin-bottom: 24px;
}

.form-field {
  margin-bottom: 20px;

  &:last-child {
    margin-bottom: 0;
  }
}

.form-label {
  display: block;
  font-size: 14px;
  font-weight: 600;
  margin-bottom: 8px;
  color: var(--color-main-text);
}

.title-input {
  :deep(.input-field__input) {
    font-size: 24px;
    font-weight: 600;
    padding: 10px;
  }
}

.description-input {
  // Standaard NcTextArea styling
}

.add-question-rail {
  display: flex;
  gap: 8px;
  justify-content: center;
  align-items: center;
  margin: 24px 0;
  padding: 18px;
  border: 1.5px dashed var(--color-border);
  border-radius: var(--border-radius-large);
  background: transparent;
  transition: border-color 0.15s ease, background 0.15s ease;

  &:hover {
    border-color: var(--color-primary-element);
    background: var(--color-background-hover);
  }
}


.page-tabs {
  display: flex;
  gap: 4px;
  margin-bottom: 20px;
  padding: 4px;
  background: var(--color-background-hover);
  border-radius: var(--border-radius-large);
  overflow-x: auto;

  .page-tab {
    display: flex;
    align-items: center;
    background: transparent;
    border-radius: var(--border-radius);
    cursor: pointer;
    white-space: nowrap;
    transition: background-color 0.2s;

    &:hover {
      background: var(--color-background-dark);
    }

    &.active {
      background: var(--color-main-background);
      box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
    }

    // The button takes the tab's old padding, so the tabs look as before and its ring frames the title.
    &__select {
      display: flex;
      align-items: center;
      align-self: stretch;
      gap: 8px;
      margin: 0;
      padding: 8px 16px;
      background: transparent;
      border: none;
      border-radius: var(--border-radius);
      color: inherit;
      font: inherit;
      cursor: pointer;

      &:not(:last-child) {
        padding-right: 8px;
      }

      // Held down by the mouse or a finger it keeps the tab's colour, as before; Nextcloud would turn a pressed button white.
      &:active:not(:focus-visible) {
        background: transparent;
      }

      // Inside the tab, as the tab strip scrolls and would cut off a ring outside it.
      &:focus-visible {
        outline: 2px solid var(--color-main-text);
        outline-offset: -2px;
      }
    }

    .page-title {
      font-weight: 500;
    }

    .page-question-count {
      font-size: 12px;
      color: var(--color-text-maxcontrast);
    }

    // The arrow over the text, as before the button: Nextcloud gives a button's text the hand.
    .page-title,
    .page-question-count {
      cursor: default;
    }

    .page-actions {
      margin: 8px 16px 8px 0;
    }
  }
}

.questions-container {
  min-height: 200px;
}

.section-header-wrapper,
.in-section-wrapper {
  background: var(--color-primary-element-light, rgba(0, 96, 223, 0.06));
  border-left: 2px solid var(--color-primary-element);
  border-right: 2px solid var(--color-primary-element);
  padding: 8px 16px;
  margin-bottom: 0;

  .question-editor {
    margin-bottom: 0;
  }
}

.section-header-wrapper {
  border-top: 2px solid var(--color-primary-element);
  border-top-left-radius: var(--border-radius-large);
  border-top-right-radius: var(--border-radius-large);
  padding-top: 12px;
}

/* Last in-section item gets bottom border/radius */
.in-section-wrapper:has(+ :not(.in-section-wrapper)),
.in-section-wrapper:last-child {
  border-bottom: 2px solid var(--color-primary-element);
  border-bottom-left-radius: var(--border-radius-large);
  border-bottom-right-radius: var(--border-radius-large);
  padding-bottom: 12px;
  margin-bottom: 16px;
}

/* Section header without children */
.section-header-wrapper:has(+ :not(.in-section-wrapper)),
.section-header-wrapper:last-child {
  border-bottom: 2px solid var(--color-primary-element);
  border-bottom-left-radius: var(--border-radius-large);
  border-bottom-right-radius: var(--border-radius-large);
  padding-bottom: 12px;
  margin-bottom: 16px;
}

.empty-questions {
  text-align: center;
  padding: 60px 20px;
  color: var(--color-text-maxcontrast);
  border: 2px dashed var(--color-border);
  border-radius: var(--border-radius-large);
}

.preview-container {
  background: linear-gradient(135deg, #f5f7fa 0%, #e4e8ec 100%);
  border-radius: var(--border-radius-large);
  padding: 0;
  min-height: calc(100vh - 200px);
}

.preview-iframe-wrapper {
  width: 100%;
  height: 100%;
  min-height: calc(100vh - 200px);
}

.preview-iframe {
  width: 100%;
  height: calc(100vh - 200px);
  min-height: calc(100vh - 200px);
  border: none;
  border-radius: var(--border-radius-large);
}

.preview-no-link {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  min-height: 300px;
  text-align: center;
  color: var(--color-text-maxcontrast);

  p {
    margin-bottom: 16px;
  }
}

/* Fix icon vertical alignment in NcActionButton and NcButton */
:deep(.action-button__icon),
:deep(.button-vue__icon) {
  display: inline-flex;
  align-items: center;
  justify-content: center;
}

</style>
