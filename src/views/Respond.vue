<template>
  <div class="respond-container">
    <!-- Skip link -->
    <a v-if="!submitted && !isLimitReached && !answeredBefore" href="#formvox-form-content" class="sr-only sr-only-focusable">
      {{ t('formvox', 'Skip to form questions') }}
    </a>

    <!-- Header Zone -->
    <div v-if="headerBlocks.length > 0" class="zone-header">
      <BlockRenderer
        v-for="block in headerBlocks"
        :key="block.id"
        :block="block"
        :global-styles="blockStyles"
      />
    </div>

    <!-- Response Limit Reached -->
    <div v-if="isLimitReached" class="limit-reached-zone" role="alert">
      <div class="limit-message">
        {{ form.settings?.limit_message || t('formvox', 'This form is no longer accepting responses.') }}
      </div>
    </div>

    <!-- Thank You Page (after submission) -->
    <div
      v-else-if="submitted"
      class="thank-you-zone"
      role="status"
      aria-live="polite"
      ref="thankYouRef"
      tabindex="-1"
    >
      <template v-if="thankYouBlocks.length > 0">
        <BlockRenderer
          v-for="block in thankYouBlocks"
          :key="block.id"
          :block="block"
          :global-styles="blockStyles"
        />
      </template>
      <template v-else>
        <CheckIcon :size="64" fill-color="var(--formvox-accent)" />
        <h2>{{ t('formvox', 'Thank you!') }}</h2>
        <p>{{ t('formvox', 'Your response has been recorded.') }}</p>
      </template>

      <div v-if="score" class="score-display">
        <!-- TRANSLATORS: Heading of the quiz score after submitting -->
        <h3>{{ t('formvox', 'Your score') }}</h3>
        <div class="score-value">{{ score.total }} / {{ score.max }}</div>
        <div class="score-percentage">{{ score.percentage }}%</div>
      </div>
    </div>

    <!-- Answered before in this browser: a reminder, the form is one click away -->
    <div v-else-if="answeredBefore" class="answered-zone" role="status">
      <!-- TRANSLATORS: Shown instead of the form when this browser sent an answer to it before; the form needs no login -->
      <h2 id="formvox-answered-notice">{{ t('formvox', 'You have already filled in this form in this browser.') }}</h2>
      <NcButton ref="answerAgainRef" variant="primary" aria-describedby="formvox-answered-notice" @click="answerAgain">
        <!-- TRANSLATORS: Verb: button that shows the form again, to send another answer -->
        {{ t('formvox', 'Send another answer') }}
      </NcButton>
    </div>

    <!-- Form -->
    <form v-else-if="!isLimitReached" @submit.prevent="submit" novalidate :aria-label="form.title">
      <!-- Draft restored banner -->
      <div v-if="draftRestored" class="draft-banner">
        <div class="draft-banner-content">
          <!-- TRANSLATORS: Heading when a respondent returns to a form they started -->
          <span class="draft-banner-title">{{ t('formvox', 'Welcome back!') }}</span>
          <span class="draft-banner-text">{{ t('formvox', 'We saved your progress. You can continue where you left off.') }}</span>
        </div>
        <div class="draft-banner-actions">
          <!-- TRANSLATORS: Verb: button to continue with the saved answers -->
          <button type="button" class="draft-continue" @click="draftRestored = false">{{ t('formvox', 'Continue') }}</button>
          <!-- TRANSLATORS: Verb: button to throw away the saved answers -->
          <button type="button" class="draft-dismiss" @click="clearDraft">{{ t('formvox', 'Start over') }}</button>
        </div>
      </div>

      <div class="form-header">
        <h1 ref="formTitleRef" tabindex="-1">{{ form.title }}</h1>
        <div v-if="form.description" class="form-description fv-markdown" :class="`align-${form.descriptionAlign || 'left'}`" v-html="renderMarkdown(form.description)" />
      </div>

      <div
        v-if="currentPage && pages.length > 1"
        class="page-indicator"
        role="status"
        aria-live="polite"
      >
        <!-- TRANSLATORS: {current} is the page number, {total} the number of pages -->
        {{ t('formvox', 'Page {current} of {total}', { current: currentPageIndex + 1, total: pages.length }) }}
      </div>

      <div id="formvox-form-content" class="questions">
        <template v-for="item in displayItems" :key="item.type === 'section' ? item.section.id : item.question.id">
          <!-- Section group -->
          <fieldset v-if="item.type === 'section'" class="form-section">
            <legend v-if="item.section.question" class="section-title">{{ item.section.question }}</legend>
            <div v-if="item.section.description?.trim()" class="section-description fv-markdown" v-html="renderMarkdown(item.section.description)" />
            <div
              v-for="question in item.questions"
              :key="question.id"
              :id="`question-${question.id}`"
              class="question-container"
            >
              <QuestionRenderer
                :question="question"
                :value="answers[question.id]"
                :all-answers="answers"
                :all-questions="form.questions"
                :answer-counts="(form._index?.answer_counts || {})[question.id] || {}"
                :tts-supported="ttsIsSupported"
                :speaking-question-id="speakingQuestionId"
                :validation-error-external="validationErrors[question.id] || ''"
                @update:bad-input="setBadInput(question.id, $event)"
                @update:value="updateAnswer(question.id, $event)"
                @update:files="updatePendingFiles(question.id, $event)"
                @speak="handleSpeak"
              />
            </div>
          </fieldset>

          <!-- Standalone question -->
          <div
            v-else
            :id="`question-${item.question.id}`"
            class="question-container"
          >
            <QuestionRenderer
              :question="item.question"
              :value="answers[item.question.id]"
              :all-answers="answers"
              :all-questions="form.questions"
              :answer-counts="(form._index?.answer_counts || {})[item.question.id] || {}"
              :tts-supported="ttsIsSupported"
              :speaking-question-id="speakingQuestionId"
              :validation-error-external="validationErrors[item.question.id] || ''"
              @update:bad-input="setBadInput(item.question.id, $event)"
              @update:value="updateAnswer(item.question.id, $event)"
              @update:files="updatePendingFiles(item.question.id, $event)"
              @speak="handleSpeak"
            />
          </div>
        </template>
      </div>

      <p v-if="submitNote && !hasNextPage" class="submit-note">{{ submitNote }}</p>

      <div class="form-actions">
        <NcButton
          v-if="hasPreviousPage"
          type="button"
          @click="previousPage"
        >
          <!-- TRANSLATORS: Button to the previous page -->
          {{ t('formvox', 'Previous') }}
        </NcButton>

        <NcButton
          v-if="hasNextPage"
          type="button"
          variant="primary"
          @click="nextPage"
        >
          {{ t('formvox', 'Next') }}
        </NcButton>

        <NcButton
          v-else
          type="submit"
          variant="primary"
          :disabled="submitting || isPreview"
        >
          <!-- TRANSLATORS: Button text while the answers are sent -->
          {{ uploadProgress || (submitting ? t('formvox', 'Submitting …') : t('formvox', 'Submit')) }}
        </NcButton>
      </div>

      <!-- Busy for a while: the browser keeps trying, so the page must stay open. The live region is always there,
           so a screen reader reads the text when it appears. -->
      <div aria-live="polite">
        <p v-if="busy" class="busy-message">
          {{ t('formvox', 'It is busy right now, please keep this page open') }}
        </p>
      </div>

      <!-- Submission status for screen readers -->
      <div class="sr-only" aria-live="polite" role="status">
        <span v-if="submitting">{{ t('formvox', 'Submitting your response …') }}</span>
        <span v-if="uploadProgress">{{ uploadProgress }}</span>
      </div>

      <div class="error-message-container" aria-live="assertive" role="alert">
        <div v-if="error" class="error-message">
          {{ error }}
        </div>
      </div>
    </form>

    <!-- Footer Zone -->
    <div v-if="footerBlocks.length > 0" class="zone-footer">
      <BlockRenderer
        v-for="block in footerBlocks"
        :key="block.id"
        :block="block"
        :global-styles="blockStyles"
      />
    </div>
  </div>
</template>

<script>
import { ref, reactive, computed, nextTick, onMounted, onBeforeUnmount, watch } from 'vue';
import { NcButton } from '@nextcloud/vue';
import MarkdownIt from 'markdown-it';
import DOMPurify from 'dompurify';
import '@/styles/markdown.scss';

const md = new MarkdownIt({ html: false, linkify: true, breaks: true });

/** Within the day the server keeps an unsubmitted fill's files (UploadCleanupJob), with an hour to spare. */
const UPLOADS_KEPT_MS = 23 * 60 * 60 * 1000;

// Open all links in a new tab so respondents don't lose their in-progress
// form when clicking a description link (#87). rel=noopener+noreferrer
// is the standard hardening for target=_blank.
const defaultLinkOpen = md.renderer.rules.link_open || function (tokens, idx, options, env, self) {
  return self.renderToken(tokens, idx, options);
};
md.renderer.rules.link_open = function (tokens, idx, options, env, self) {
  const token = tokens[idx];
  const tIdx = token.attrIndex('target');
  if (tIdx < 0) token.attrPush(['target', '_blank']);
  else token.attrs[tIdx][1] = '_blank';
  const rIdx = token.attrIndex('rel');
  if (rIdx < 0) token.attrPush(['rel', 'noopener noreferrer']);
  else token.attrs[rIdx][1] = 'noopener noreferrer';
  return defaultLinkOpen(tokens, idx, options, env, self);
};
import { generateUrl } from '@nextcloud/router';
import axios from '@nextcloud/axios';
import { solveChallengeWorkers } from 'altcha-lib';
import { t } from '@/utils/l10n';
import { BUSY_NOTICE_MS, RETRY_WINDOW_MS, isTransient, newFillId, withRetry, withoutProof } from '@/utils/retry';
import { browserTimeZone } from '@/utils/timeZone';
import { analyse, confirmsToAccount, nextPageIndex } from '@/utils/formLogic';
import { addressQuestion, isRequired, prefilledAddressQuestion } from '@/utils/respondentEmail';
import { getCanonicalLocale } from '@nextcloud/l10n';
import { useTts } from '../composables/useTts';
import { blockStyles as blockStylesFor, brandingTokens as tokensFor } from '@/utils/contrast';
import { readThemeColours } from '@/utils/themeColours';
import QuestionRenderer from '../components/QuestionRenderer.vue';
import BlockRenderer from '../components/pagebuilder/BlockRenderer.vue';
import CheckIcon from '../components/icons/CheckIcon.vue';

export default {
  name: 'Respond',
  components: {
    NcButton,
    QuestionRenderer,
    BlockRenderer,
    CheckIcon,
  },
  props: {
    fileId: {
      type: Number,
      default: 0,
    },
    token: {
      type: String,
      default: '',
    },
    form: {
      type: Object,
      required: true,
    },
    branding: {
      type: Object,
      default: () => ({}),
    },
    // A signed-in respondent of a form that records who answered and sends confirmations ({ hasEmail, email }); null
    // otherwise. The account's address comes only with a question of the form's own marked as their e-mail.
    respondent: {
      type: Object,
      default: null,
    },
    // A signed-in visitor's account, hashed by the server; empty for a visitor who is not signed in.
    draftOwner: {
      type: String,
      default: '',
    },
    // Proof that the link password was given; empty on a form without one.
    passwordToken: {
      type: String,
      default: '',
    },
    isPreview: {
      type: Boolean,
      default: false,
    },
  },
  emits: ['submit'],
  setup(props, { emit }) {
    const answers = reactive({});
    const pendingFiles = reactive({});  // questionId -> File[]
    const tempResponseId = ref(null);   // Shared ID for all file uploads in this response
    // One id per fill, kept with the draft: a retry of a submission the server stored is answered as stored (7a, 3a-5).
    const submissionId = ref(newFillId());
    // The pass from the first upload, for the other files of this response.
    const uploadGrant = ref(null);
    // Files already uploaded, so a second try of the submission does not upload them again.
    let uploaded = new WeakMap();
    // When this fill's first file went up: the server clears a fill nobody submitted a day later.
    let uploadsStartedAt = 0;
    const busy = ref(false);
    const submitted = ref(false);
    const submitting = ref(false);
    const uploadProgress = ref('');
    const error = ref(null);
    const score = ref(null);
    const currentPageIndex = ref(0);
    const validationErrors = reactive({});

    // Question ids whose native input currently holds text the control cannot
    // parse. Such an input reports an empty value, so the required check would
    // otherwise call it unanswered while the box visibly holds something.
    // A plain object rather than a Set: validateForm() reads this during a
    // click handler, not in a render-tracked computed, and an object keeps the
    // lookup obvious.
    const badInputIds = reactive({});
    const setBadInput = (questionId, isBad) => {
      if (isBad) badInputIds[questionId] = true;
      else delete badInputIds[questionId];
    };

    // Named per type so the message says what the field expects.
    const invalidEntryMessage = (type) => {
      if (type === 'number') return t('formvox', 'Enter a number');
      if (type === 'time') return t('formvox', 'Enter a valid time');
      if (type === 'date' || type === 'datetime') return t('formvox', 'Enter a valid date');
      return t('formvox', 'This entry is not valid');
    };
    const thankYouRef = ref(null);

    // Draft autosave
    // A date bound ("2026-10-09" or an ISO date-time) in the visitor's locale,
    // built from its parts so the day does not shift with the time zone.
    const formatDateBound = (value) => {
      const [y, m, d] = String(value).split('T')[0].split('-').map(Number);
      return new Date(y, m - 1, d).toLocaleDateString(getCanonicalLocale(), { dateStyle: 'medium' });
    };

    // One draft per person in a shared browser: a signed-in visitor's own, and one for whoever is not signed in.
    const draftKey = `formvox-draft-${props.fileId}-${props.token}-${props.draftOwner || 'anon'}`;
    const draftRestored = ref(false);
    let draftSaveTimeout = null;

    // Page routing history (for "Previous" to go back through routed path)
    const pageHistory = ref([]);

    // TTS
    const {
      isSupported: ttsIsSupported,
      speakingQuestionId,
      buildSpeechText,
      speak: ttsSpeak,
      stop: ttsStop,
    } = useTts();

    // No literal defaults: an unconfigured instance should follow its own
    // Nextcloud theme, not a frozen Nextcloud-default blue (#142).
    const globalStyles = computed(() => props.branding?.globalStyles || {});

    // Check if response limit is reached
    const isLimitReached = computed(() => {
      const maxResponses = props.form.settings?.max_responses || 0;
      if (maxResponses <= 0) return false;
      const currentCount = props.form._index?.response_count || 0;
      return currentCount >= maxResponses;
    });

    // Container styles based on global styles
    // Branding is applied by overriding the design tokens public.css already
    // uses, not by styling individual elements (#142). Setting four inline
    // styles left every rule in the stylesheet on its own colour, and one of
    // those rules used !important and discarded the inline style anyway.
    //
    // Anything not configured is left unset, so the token keeps its default —
    // which is the instance's own theme.
    // High contrast is the visitor's own setting, so it drops branding; a chosen light or dark theme beats the OS, as in Nextcloud.
    const contrastQuery = typeof window.matchMedia === 'function'
      ? window.matchMedia('(prefers-contrast: more)')
      : null;
    const prefersHighContrast = () => {
      const themes = (document.body.dataset.themes || '').split(',');
      if (themes.some((theme) => theme.includes('highcontrast'))) return true;
      if (themes.some((theme) => theme === 'light' || theme === 'dark')) return false;
      return contrastQuery?.matches === true;
    };
    const highContrast = ref(prefersHighContrast());
    const onContrastChange = () => {
      highContrast.value = prefersHighContrast();
    };

    // The theme's own colours, read on mount and again when the OS scheme flips, which the default theme follows.
    const theme = ref({ accent: null, text: null, surfaces: [], page: null });
    const readTheme = () => {
      theme.value = readThemeColours();
    };
    const schemeQuery = typeof window.matchMedia === 'function'
      ? window.matchMedia('(prefers-color-scheme: dark)')
      : null;

    // The branding tokens FormVox overrides, the same ones the preview and the password page draw; none under high contrast.
    const brandingTokens = computed(() => (highContrast.value ? {} : tokensFor(globalStyles.value, theme.value)));

    // With a full palette public.css also points the Nextcloud colours inside the form at it, for the components.
    const brandedPalette = computed(() => '--formvox-text-primary' in brandingTokens.value);

    // Blocks take the branding's strict colours, none under high contrast, and check their own against the page.
    const blockStyles = computed(() => blockStylesFor(globalStyles.value, brandingTokens.value, theme.value, highContrast.value));

    // On body: it is #body-public, the page behind this component, and where Nextcloud applies a chosen theme; inline wins.
    const appliedBrandingTokens = [];
    const clearBrandingTokens = () => {
      while (appliedBrandingTokens.length) {
        document.body.style.removeProperty(appliedBrandingTokens.pop());
      }
      document.body.classList.remove('formvox-branded');
    };
    const applyBrandingTokens = () => {
      // Clear anything we set on a previous run so a removed colour reverts.
      clearBrandingTokens();
      for (const [name, value] of Object.entries(brandingTokens.value)) {
        document.body.style.setProperty(name, value);
        appliedBrandingTokens.push(name);
      }
      document.body.classList.toggle('formvox-branded', brandedPalette.value);
    };

    onMounted(() => {
      readTheme();
      applyBrandingTokens();
      contrastQuery?.addEventListener?.('change', onContrastChange);
      schemeQuery?.addEventListener?.('change', readTheme);
    });
    watch(brandingTokens, applyBrandingTokens);
    onBeforeUnmount(() => {
      contrastQuery?.removeEventListener?.('change', onContrastChange);
      schemeQuery?.removeEventListener?.('change', readTheme);
      clearBrandingTokens();
    });

    // Initialize answers
    props.form.questions?.forEach(q => {
      if (q.type === 'section' || q.type === 'descriptor') return; // No answer-bearing types
      if (q.type === 'consent') {
        answers[q.id] = false;
        return;
      }
      if (q.type === 'multiple') {
        answers[q.id] = [];
      } else if (q.type === 'matrix') {
        answers[q.id] = {};
      } else if (q.type === 'table') {
        const minRows = q.minRows || 1;
        answers[q.id] = Array.from({ length: minRows }, () => {
          const row = {};
          (q.columns || []).forEach(col => { row[col.id] = ''; });
          return row;
        });
      } else {
        answers[q.id] = '';
      }
    });

    // Where the form records who answered, the account's address in its own e-mail question; a draft's answer wins.
    const ownEmail = prefilledAddressQuestion(props.form);
    const prefillOwnEmail = () => {
      if (ownEmail && typeof props.respondent?.email === 'string' && props.respondent.email !== '' && answers[ownEmail.id] === '') {
        answers[ownEmail.id] = props.respondent.email;
      }
    };
    prefillOwnEmail();

    // Restore draft from localStorage
    const restoreDraft = () => {
      try {
        const saved = localStorage.getItem(draftKey);
        if (!saved) return;
        const draft = JSON.parse(saved);
        const savedAt = new Date(draft.savedAt);
        if (Date.now() - savedAt.getTime() > 7 * 24 * 60 * 60 * 1000) {
          localStorage.removeItem(draftKey);
          return;
        }
        if (draft.answers) {
          let hasValues = false;
          Object.keys(draft.answers).forEach(key => {
            if (key in answers) {
              const val = draft.answers[key];
              // Check if value is non-empty
              if (val !== '' && val !== null && val !== undefined &&
                !(Array.isArray(val) && val.length === 0) &&
                !(typeof val === 'object' && !Array.isArray(val) && Object.keys(val).length === 0)) {
                hasValues = true;
              }
              // For arrays/objects, deep copy to ensure reactivity
              if (Array.isArray(val)) {
                answers[key] = [...val];
              } else if (typeof val === 'object' && val !== null) {
                answers[key] = { ...val };
              } else {
                answers[key] = val;
              }
            }
          });
          // Only show banner if there were actual answers
          if (!hasValues) return;
        }
        if (typeof draft.currentPageIndex === 'number') {
          currentPageIndex.value = draft.currentPageIndex;
        }
        // The same fill: if its submission was stored before the page closed, sending it again stores nothing twice.
        if (typeof draft.submissionId === 'string') {
          submissionId.value = draft.submissionId;
        }
        draftRestored.value = true;
      } catch (e) {
        localStorage.removeItem(draftKey);
      }
    };

    const writeDraft = () => {
      draftSaveTimeout = null;
      try {
        localStorage.setItem(draftKey, JSON.stringify({
          answers: JSON.parse(JSON.stringify(answers)),
          currentPageIndex: currentPageIndex.value,
          submissionId: submissionId.value,
          savedAt: new Date().toISOString(),
        }));
      } catch (e) { /* localStorage full - ignore */ }
    };

    const saveDraft = () => {
      if (draftSaveTimeout) clearTimeout(draftSaveTimeout);
      draftSaveTimeout = setTimeout(writeDraft, 1000);
    };

    const clearDraft = () => {
      localStorage.removeItem(draftKey);
      draftRestored.value = false;
      props.form.questions?.forEach(q => {
        if (q.type === 'multiple') {
          answers[q.id] = [];
        } else if (q.type === 'matrix') {
          answers[q.id] = {};
        } else if (q.type === 'table') {
          const minRows = q.minRows || 1;
          answers[q.id] = Array.from({ length: minRows }, () => {
            const row = {};
            (q.columns || []).forEach(col => { row[col.id] = ''; });
            return row;
          });
        } else {
          answers[q.id] = '';
        }
      });
      prefillOwnEmail();
      currentPageIndex.value = 0;
    };

    // Without login only this browser remembers an answer, as the server keeps nothing of it: the day, never sent (#176).
    const answeredKey = `formvox-answered-${props.fileId}`;
    const remindsInBrowser = !props.isPreview && props.fileId > 0 && props.form.settings?.anonymous !== false
      && !props.form.settings?.allow_multiple && !props.form.settings?.require_login && !props.form.settings?.restricted;
    const answeredBefore = ref(false);
    const answerAgainRef = ref(null);
    const formTitleRef = ref(null);
    if (remindsInBrowser) {
      try {
        answeredBefore.value = localStorage.getItem(answeredKey) !== null;
      } catch (e) { /* storage blocked - the form shows */ }
    }
    const rememberAnswered = () => {
      if (!remindsInBrowser) return;
      try {
        localStorage.setItem(answeredKey, new Date().toISOString().slice(0, 10));
      } catch (e) { /* storage blocked or full - nothing to remember */ }
    };
    const answerAgain = () => {
      answeredBefore.value = false;
      // The form replaces the button: its title takes the focus, so keyboard and screen reader start at the top.
      nextTick(() => formTitleRef.value?.focus());
    };
    onMounted(() => {
      if (answeredBefore.value) {
        answerAgainRef.value?.$el?.focus();
      }
    });

    // A draft saved under the link alone could be anyone's, so nobody gets it back.
    try {
      localStorage.removeItem(`formvox-draft-${props.fileId}-${props.token}`);
    } catch (e) { /* storage blocked - nothing to remove */ }

    // Restore draft on load
    restoreDraft();

    // Pages support
    const pages = computed(() => {
      if (props.form.pages && Array.isArray(props.form.pages) && props.form.pages.length > 0) {
        // Safety net: a question that is in form.questions but assigned to NO
        // page (orphaned by deleting its page, reordering, an auto-generated
        // email question, or legacy data) would otherwise never render — yet
        // the server still enforces it if required, making the form
        // unsubmittable. Append any such orphans to the last page at render
        // time so they are always visible. (#6 + general robustness)
        const assigned = new Set();
        props.form.pages.forEach(p => (p.questions || []).forEach(id => assigned.add(id)));
        const orphans = (props.form.questions || [])
          .map(q => q.id)
          .filter(id => !assigned.has(id));
        if (orphans.length === 0) {
          return props.form.pages;
        }
        const cloned = props.form.pages.map(p => ({ ...p, questions: [...(p.questions || [])] }));
        cloned[cloned.length - 1].questions.push(...orphans);
        return cloned;
      }
      // No pages defined - show all questions on a single page
      return [{ id: 'default', questions: props.form.questions?.map(q => q.id) || [] }];
    });

    const currentPage = computed(() => pages.value[currentPageIndex.value]);

    const hasPreviousPage = computed(() => currentPageIndex.value > 0 || pageHistory.value.length > 0);
    const hasNextPage = computed(() => currentPageIndex.value < pages.value.length - 1);

    // Calculate real progress based on answered questions
    // Only counts visible questions (excludes conditionally hidden ones)
    const realProgress = computed(() => {
      const questions = props.form.questions || [];
      if (questions.length === 0) return 0;

      let visibleCount = 0;
      let answeredCount = 0;
      for (const question of questions) {
        // Skip non-answerable UI items (section headers, info blocks)
        if (question.type === 'section' || question.type === 'descriptor') continue;
        // Hidden by a condition or on a page the routing skips
        if (logic.value.hidden.has(String(question.id))) continue;
        visibleCount++;

        const answer = answers[question.id];
        // Check if question has been answered
        if (answer !== undefined && answer !== '' && answer !== null) {
          if (Array.isArray(answer)) {
            // Table: check if at least one row has content
            if (answer.length > 0 && typeof answer[0] === 'object' && answer[0] !== null && !answer[0]?.filename) {
              const hasContent = answer.some(row =>
                Object.values(row).some(v => v !== '' && v !== null && v !== undefined)
              );
              if (hasContent) answeredCount++;
            } else if (answer.length > 0) {
              answeredCount++;
            }
          } else if (typeof answer === 'object') {
            // Matrix questions - check if at least one row is answered
            if (Object.keys(answer).length > 0) answeredCount++;
          } else {
            answeredCount++;
          }
        }
      }

      if (visibleCount === 0) return 100;
      return Math.round((answeredCount / visibleCount) * 100);
    });

    // Inject real progress into progress bar blocks
    const injectProgress = (blocks) => {
      if (!blocks || blocks.length === 0) return [];
      return blocks.map(block => {
        if (block.type === 'progressBar') {
          return {
            ...block,
            settings: {
              ...block.settings,
              progress: realProgress.value,
            },
          };
        }
        return block;
      });
    };

    // Layout zones from branding (with injected progress)
    // The form's own images are only served with its link's token (qual#87).
    const withLinkToken = (blocks) => blocks.map((block) => {
      const url = block?.settings?.imageUrl;
      if (typeof url !== 'string' || !props.token || !url.includes(`/branding/${props.fileId}/image/`)) {
        return block;
      }
      const imageUrl = url + (url.includes('?') ? '&' : '?') + 'token=' + encodeURIComponent(props.token);
      return { ...block, settings: { ...block.settings, imageUrl } };
    });

    const headerBlocks = computed(() => injectProgress(withLinkToken(props.branding?.layout?.header || [])));
    const footerBlocks = computed(() => injectProgress(withLinkToken(props.branding?.layout?.footer || [])));
    const thankYouBlocks = computed(() => withLinkToken(props.branding?.layout?.thankYou || []));

    // Only a form that records who answered sends to the account; an anonymous one never does, signed in or not.
    const accountAddress = computed(() => confirmsToAccount(props.form) && !!props.respondent?.hasEmail);

    // What a respondent sees, worked out exactly as the server does (utils/formLogic, FormLogic.php).
    const logic = computed(() => analyse(props.form, answers));

    // Said once, above Submit: to the address in the form's e-mail question where they are asked it, else to the account's.
    const submitNote = computed(() => {
      if (!props.form.settings?.sendConfirmationEmail) return '';
      const field = addressQuestion(props.form);
      if (field && !logic.value.hidden.has(String(field.id))) {
        // Left empty it goes nowhere, unless the server falls back to the account (ConfirmationMail::target).
        if (!isRequired(props.form, field) && !accountAddress.value) {
          // TRANSLATORS: Above the Submit button; the respondent may leave the email question empty and then gets no confirmation
          return t('formvox', 'A confirmation will be sent to the email address you enter. Leave it empty if you don\'t want one.');
        }
        // TRANSLATORS: Above the Submit button; the respondent types their email address in the form
        return t('formvox', 'A confirmation will be sent to the email address you enter.');
      }
      // TRANSLATORS: Above the Submit button; the respondent is signed in and their account has an email address
      return accountAddress.value ? t('formvox', 'A confirmation will be sent to the email address of your account.') : '';
    });

    // Required as the server checks it (RespondentEmailField::isRequired): on an anonymous form nobody has to give the generated address.
    const askedQuestions = computed(() => (props.form.questions || []).map(q => (q?.required && !isRequired(props.form, q) ? { ...q, required: false } : q)));

    // Visible questions based on current page and showIf conditions
    // Uses pageQuestionIds order (not form.questions order) to respect editor reordering
    const visibleQuestions = computed(() => {
      const pageQuestionIds = currentPage.value?.questions || [];
      const questionsMap = {};
      askedQuestions.value.forEach(q => { questionsMap[q.id] = q; });
      return pageQuestionIds
        .map(id => questionsMap[id])
        .filter(q => {
          if (!q) return false;
          // Skip section items themselves (they are rendered as wrappers)
          if (q.type === 'section') return false;
          // Hidden by its own condition or its section's; the page itself is the one being shown.
          return !logic.value.hiddenByCondition.has(String(q.id));
        });
    });

    const renderMarkdown = (text) => DOMPurify.sanitize(md.render(text), {
      ADD_TAGS: ['img'],
      ADD_ATTR: ['src', 'alt', 'target'],
    });

    // Group visible questions into display items (standalone questions and section groups)
    const displayItems = computed(() => {
      const items = [];
      const questionsMap = {};
      (props.form.questions || []).forEach(q => { questionsMap[q.id] = q; });
      const sectionQuestions = {};

      // Group questions by sectionId
      for (const q of visibleQuestions.value) {
        if (q.sectionId) {
          if (!sectionQuestions[q.sectionId]) {
            sectionQuestions[q.sectionId] = [];
          }
          sectionQuestions[q.sectionId].push(q);
        }
      }

      // Build display items in order
      const processedSections = new Set();
      for (const q of visibleQuestions.value) {
        if (q.sectionId) {
          if (!processedSections.has(q.sectionId)) {
            processedSections.add(q.sectionId);
            const section = questionsMap[q.sectionId];
            items.push({
              type: 'section',
              section: section || { id: q.sectionId, question: '', description: '' },
              questions: sectionQuestions[q.sectionId] || [],
            });
          }
        } else {
          items.push({ type: 'question', question: q });
        }
      }
      return items;
    });

    const updateAnswer = (questionId, value) => {
      answers[questionId] = value;
      // Clear validation error when user answers
      if (validationErrors[questionId]) {
        delete validationErrors[questionId];
      }
      saveDraft();
    };

    const updatePendingFiles = (questionId, files) => {
      // Store a copy to avoid losing files when QuestionRenderer is destroyed
      pendingFiles[questionId] = [...files];
    };

    // Piping helper for TTS
    const applyPipingForTts = (text) => {
      if (!text) return '';
      const matches = text.match(/\{\{(\w+)\}\}/g);
      if (!matches) return text;

      matches.forEach(match => {
        const ref = match.replace(/\{\{|\}\}/g, '');
        let questionId = null;
        const numMatch = ref.match(/^Q(\d+)$/i);
        if (numMatch) {
          const index = parseInt(numMatch[1], 10) - 1;
          if (props.form.questions && props.form.questions[index]) {
            questionId = props.form.questions[index].id;
          }
        } else {
          questionId = ref;
        }
        if (questionId) {
          const answer = answers[questionId];
          if (answer && answer !== '') {
            text = text.replace(match, Array.isArray(answer) ? answer.join(', ') : String(answer));
          }
        }
      });
      return text;
    };

    const stripMarkdown = (text) => {
      if (!text) return '';
      return text
        .replace(/!\[([^\]]*)\]\([^)]+\)/g, '$1')
        .replace(/\[([^\]]+)\]\([^)]+\)/g, '$1')
        .replace(/(\*\*|__)(.*?)\1/g, '$2')
        .replace(/(\*|_)(.*?)\1/g, '$2')
        .replace(/~~(.*?)~~/g, '$1')
        .replace(/`{1,3}[^`]*`{1,3}/g, '')
        .replace(/^#{1,6}\s+/gm, '')
        .replace(/^[>\-*+]\s+/gm, '')
        .replace(/^\d+\.\s+/gm, '')
        .replace(/\n{2,}/g, '. ');
    };

    const handleSpeak = (questionId) => {
      const question = props.form.questions.find(q => q.id === questionId);
      if (!question) return;

      const renderedQ = applyPipingForTts(question.question);
      const renderedDesc = question.description ? stripMarkdown(applyPipingForTts(question.description)) : '';
      const text = buildSpeechText(
        question,
        renderedQ,
        renderedDesc,
        (label) => applyPipingForTts(label)
      );
      ttsSpeak(questionId, text);
    };

    const focusFirstQuestion = () => {
      nextTick(() => {
        const firstQuestion = document.querySelector('.question-container');
        if (firstQuestion) {
          firstQuestion.scrollIntoView({ behavior: 'smooth', block: 'start' });
          const focusable = firstQuestion.querySelector(
            'input, textarea, select, [tabindex="0"]'
          );
          if (focusable) focusable.focus();
        }
      });
    };

    const validateCurrentPage = () => {
      // Clear previous errors
      Object.keys(validationErrors).forEach(k => delete validationErrors[k]);
      let firstErrorQuestionId = null;

      for (const question of visibleQuestions.value) {
        const answer = answers[question.id];

        // Required check
        if (question.required) {
          let isEmpty = !answer || answer === '';
          if (Array.isArray(answer)) {
            isEmpty = answer.length === 0;
          } else if (typeof answer === 'object' && answer !== null) {
            isEmpty = Object.keys(answer).length === 0;
          }
          // Consent: only an explicit `true` counts as answered (#94).
          if (question.type === 'consent') {
            isEmpty = answer !== true;
          }

          if (isEmpty) {
            if (!firstErrorQuestionId) firstErrorQuestionId = question.id;
            // Empty because the browser rejected what was typed, not because
            // nothing was entered — say so rather than "required".
            validationErrors[question.id] = badInputIds[question.id]
              ? invalidEntryMessage(question.type)
              : t('formvox', 'This question is required');
          }

          // Matrix: require ALL rows to be answered
          if (!isEmpty && question.type === 'matrix' && question.rows) {
            const matrixAnswer = answer || {};
            const unansweredRows = question.rows.filter(row => !matrixAnswer[row.id]);
            if (unansweredRows.length > 0) {
              if (!firstErrorQuestionId) firstErrorQuestionId = question.id;
              validationErrors[question.id] = t('formvox', 'Please answer all rows in this question');
            }
          }

          // Table: require at least one row with content
          if (!isEmpty && question.type === 'table' && Array.isArray(answer)) {
            const hasContent = answer.some(row =>
              Object.values(row).some(v => v !== '' && v !== null && v !== undefined)
            );
            if (!hasContent) {
              if (!firstErrorQuestionId) firstErrorQuestionId = question.id;
              validationErrors[question.id] = t('formvox', 'Please fill in at least one row');
            }
          }
        }

        // Pattern validation (only for non-empty answers)
        if (question.validation?.pattern && answer && answer !== '') {
          try {
            const regex = new RegExp(question.validation.pattern);
            if (!regex.test(String(answer))) {
              if (!firstErrorQuestionId) firstErrorQuestionId = question.id;
              validationErrors[question.id] = question.validation.errorMessage
                // TRANSLATORS: {question} is the question text
                || t('formvox', '"{question}" does not match the required format', { question: question.question });
            }
          } catch (e) {
            // Invalid regex - skip validation
          }
        }

        // Date/Time range validation (only for non-empty answers)
        if (['date', 'datetime'].includes(question.type) && answer && answer !== '') {
          if (question.dateMin && answer < question.dateMin) {
            if (!firstErrorQuestionId) firstErrorQuestionId = question.id;
            // TRANSLATORS: {min} is a date
            validationErrors[question.id] = t('formvox', 'Date must be on or after {min}', { min: formatDateBound(question.dateMin) });
          } else if (question.dateMax && answer > question.dateMax) {
            if (!firstErrorQuestionId) firstErrorQuestionId = question.id;
            // TRANSLATORS: {max} is a date
            validationErrors[question.id] = t('formvox', 'Date must be on or before {max}', { max: formatDateBound(question.dateMax) });
          }
        }
        if (question.type === 'time' && answer && answer !== '') {
          if (question.timeMin && answer < question.timeMin) {
            if (!firstErrorQuestionId) firstErrorQuestionId = question.id;
            // TRANSLATORS: {min} is a time such as 09:00
            validationErrors[question.id] = t('formvox', 'Time must be at or after {min}', { min: question.timeMin });
          } else if (question.timeMax && answer > question.timeMax) {
            if (!firstErrorQuestionId) firstErrorQuestionId = question.id;
            // TRANSLATORS: {max} is a time such as 17:00
            validationErrors[question.id] = t('formvox', 'Time must be at or before {max}', { max: question.timeMax });
          }
        }
      }

      if (firstErrorQuestionId) {
        error.value = t('formvox', 'Please answer all required questions');
        // Focus the first question with an error
        nextTick(() => {
          const el = document.getElementById(`question-${firstErrorQuestionId}`);
          if (el) {
            el.scrollIntoView({ behavior: 'smooth', block: 'center' });
            const focusable = el.querySelector(
              'input, textarea, select, [tabindex="0"], button:not(.tts-button)'
            );
            if (focusable) focusable.focus();
          }
        });
        return false;
      }

      error.value = null;
      return true;
    };

    const previousPage = () => {
      if (pageHistory.value.length > 0) {
        ttsStop();
        currentPageIndex.value = pageHistory.value.pop();
        saveDraft();
        focusFirstQuestion();
      } else if (hasPreviousPage.value) {
        ttsStop();
        currentPageIndex.value--;
        saveDraft();
        focusFirstQuestion();
      }
    };

    const nextPage = () => {
      if (!validateCurrentPage()) return;
      // Routing as the server walks the pages, so it agrees on which were skipped.
      const target = nextPageIndex(props.form, currentPageIndex.value, answers);
      if (target >= pages.value.length) return;
      ttsStop();

      // Push current page to history for back-navigation
      pageHistory.value.push(currentPageIndex.value);
      currentPageIndex.value = target;
      saveDraft();
      focusFirstQuestion();
    };

    // A header, not the cookie: a frame on another site sends no cookie (#178).
    const passwordHeaders = props.passwordToken ? { 'X-FormVox-Password-Token': props.passwordToken } : {};

    /**
     * One file to the server. The first file of a response pays the anti-spam challenge and gets a pass that carries
     * the others; a pass that ran out is replaced by a new challenge.
     */
    const uploadOne = async (file, questionId) => {
      const uploadUrl = generateUrl('/apps/formvox/public/{fileId}/{token}/upload', {
        fileId: props.fileId,
        token: props.token
      });
      const send = async () => {
        const formData = new FormData();
        formData.append('file', file);
        formData.append('questionId', questionId);
        formData.append('tempResponseId', tempResponseId.value);
        let proof = !!uploadGrant.value;
        if (uploadGrant.value) {
          formData.append('uploadGrant', uploadGrant.value);
        } else {
          const altcha = await solveAltchaChallenge();
          if (altcha) {
            proof = true;
            formData.append('altcha', JSON.stringify(altcha));
          }
        }
        try {
          const { data } = await axios.post(uploadUrl, formData, {
            headers: { 'Content-Type': 'multipart/form-data', ...passwordHeaders }
          });
          return data;
        } catch (err) {
          // A busy form answers with a pass, so the next try of this file needs no new challenge.
          if (err.response?.data?.uploadGrant) {
            uploadGrant.value = err.response.data.uploadGrant;
          }
          throw proof ? err : withoutProof(err);
        }
      };
      try {
        return await send();
      } catch (err) {
        if (err.response?.data?.reason !== 'challenge_failed' || !uploadGrant.value) {
          throw err;
        }
        uploadGrant.value = null;
        return send();
      }
    };

    const uploadFiles = async () => {
      const fileQuestionIds = Object.keys(pendingFiles).filter(qId =>
        pendingFiles[qId] && pendingFiles[qId].length > 0
      );

      if (fileQuestionIds.length === 0) {
        return {}; // No files to upload
      }

      // A page left open past the day the server keeps an unsubmitted fill's files: they are gone, so they go again.
      if (uploadsStartedAt && Date.now() - uploadsStartedAt > UPLOADS_KEPT_MS) {
        uploaded = new WeakMap();
        tempResponseId.value = null;
        uploadGrant.value = null;
        uploadsStartedAt = 0;
      }

      // Generate a temp response ID if we don't have one yet
      if (!tempResponseId.value) {
        tempResponseId.value = newFillId();
      }

      const fileAnswers = {};

      for (const questionId of fileQuestionIds) {
        const files = pendingFiles[questionId];
        const uploadedFiles = [];

        for (let i = 0; i < files.length; i++) {
          const file = files[i];
          if (!uploaded.has(file)) {
            // TRANSLATORS: {name} is a file name
            uploadProgress.value = t('formvox', 'Uploading {name} …', { name: file.name });
            // Each file its own minute: a long first file leaves the next one room to try again.
            const { uploadGrant: grant, ...answer } = await withRetry(() => uploadOne(file, questionId), Date.now() + RETRY_WINDOW_MS, () => { busy.value = true; });
            if (grant) {
              uploadGrant.value = grant;
            }
            uploadsStartedAt = uploadsStartedAt || Date.now();
            uploaded.set(file, answer);
          }
          uploadedFiles.push(uploaded.get(file));
        }

        // Store file metadata as the answer
        fileAnswers[questionId] = uploadedFiles.length === 1 ? uploadedFiles[0] : uploadedFiles;
      }

      uploadProgress.value = '';
      return fileAnswers;
    };

    /**
     * Fetch + solve an ALTCHA proof-of-work challenge for this form.
     *
     * Replaces per-IP rate limiting on the server (NAT-unfriendly) — cost is
     * paid per browser, so 500 users behind one NAT IP each pay their own
     * (tiny) cost. See issue #76.
     *
     * Returns the solved payload to include in the submit body, or null if
     * something went wrong (we let the server respond with the rate-limit
     * fallback in that case rather than blocking the user here).
     */
    const solveAltchaChallenge = async () => {
      try {
        const challengeUrl = generateUrl('/apps/formvox/public/{fileId}/{token}/challenge', {
          fileId: props.fileId,
          token: props.token,
        });
        const { data: challenge } = await axios.get(challengeUrl);
        // Web Worker pool keeps the SHA-256 search off the main thread so
        // the UI stays responsive even when difficulty is bumped under load.
        // Nextcloud's CSP only allows `worker-src blob:`, so we fetch the
        // bundled worker script and instantiate from a Blob URL.
        const workerScriptUrl = new URL('../workers/altchaWorker.js', import.meta.url);
        const workerSource = await (await fetch(workerScriptUrl)).text();
        const workerBlobUrl = URL.createObjectURL(
          new Blob([workerSource], { type: 'application/javascript' }),
        );
        const workerFactory = () => new Worker(workerBlobUrl);
        const concurrency = Math.min(navigator.hardwareConcurrency || 4, 8);
        const solution = await solveChallengeWorkers(
          workerFactory,
          concurrency,
          challenge.challenge,
          challenge.salt,
          challenge.algorithm,
          challenge.maxnumber,
        );
        URL.revokeObjectURL(workerBlobUrl);
        if (!solution) {
          return null;
        }
        return {
          algorithm: challenge.algorithm,
          challenge: challenge.challenge,
          salt: challenge.salt,
          signature: challenge.signature,
          number: solution.number,
        };
      } catch (e) {
        console.warn('ALTCHA challenge failed:', e);
        return null;
      }
    };

    const submit = async () => {
      if (!validateCurrentPage()) {
        return;
      }

      // On multi-page forms, Enter key triggers submit — navigate to next page instead
      if (hasNextPage.value) {
        nextPage();
        return;
      }

      if (props.isPreview) {
        emit('submit', answers);
        return;
      }

      submitting.value = true;
      error.value = null;
      busy.value = false;
      let busyTimer = null;

      try {
        // Step 1: Upload any pending files; a busy server is tried again for a minute per file (7a, 3a-5)
        const fileAnswers = await uploadFiles();

        // Step 2: Merge file metadata into answers
        const finalAnswers = { ...answers, ...fileAnswers };

        // Step 3: Submit the response, with the ALTCHA proof (anti-bot, NAT-friendly). A retry after "busy" brings
        // the pass the server gave instead, and the same submission id, so nothing is stored twice.
        const url = generateUrl('/apps/formvox/public/{fileId}/{token}/submit', {
          fileId: props.fileId,
          token: props.token
        });
        let retryToken = null;
        // Its own minute, after the uploads: only then is it "not saved", with the answers kept.
        const deadline = Date.now() + RETRY_WINDOW_MS;
        const response = await withRetry(async (lastError) => {
          retryToken = lastError?.response?.data?.retryToken ?? retryToken;
          const altcha = retryToken ? null : await solveAltchaChallenge();
          if (!retryToken && !altcha && lastError) {
            // No proof this time (the challenge could not be fetched): wait and try again rather than be refused.
            throw lastError;
          }
          if (busyTimer === null) {
            busyTimer = setTimeout(() => { busy.value = true; }, BUSY_NOTICE_MS);
          }
          try {
            return await axios.post(url, { answers: finalAnswers, altcha, submissionId: submissionId.value, retryToken, timezone: browserTimeZone() }, { headers: passwordHeaders });
          } catch (err) {
            throw altcha || retryToken ? err : withoutProof(err);
          }
        }, deadline, () => { busy.value = true; });

        submitted.value = true;
        rememberAnswered();
        ttsStop();
        // A save still pending would bring the draft back, with a new id: a second send would store it again.
        clearTimeout(draftSaveTimeout);
        draftSaveTimeout = null;
        localStorage.removeItem(draftKey);
        submissionId.value = newFillId();

        if (response.data.score) {
          score.value = response.data.score;
        }

        // Focus the thank you zone
        nextTick(() => {
          if (thankYouRef.value) {
            thankYouRef.value.focus();
          }
        });
      } catch (err) {
        // Never "received" without the server's confirmation; the answers stay in this browser's draft.
        error.value = isTransient(err)
          ? t('formvox', 'Not saved. Please try again.')
          : (err.response?.data?.error || t('formvox', 'Failed to submit response'));
      } finally {
        clearTimeout(busyTimer);
        busy.value = false;
        submitting.value = false;
        uploadProgress.value = '';
      }
    };

    onBeforeUnmount(() => {
      ttsStop();
      // A pending draft save runs now: the last answers are kept and nothing writes after the form is gone.
      if (draftSaveTimeout) {
        clearTimeout(draftSaveTimeout);
        writeDraft();
      }
    });

    return {
      answers,
      submitNote,
      realProgress,
      submitted,
      submitting,
      uploadProgress,
      busy,
      error,
      score,
      currentPageIndex,
      pages,
      currentPage,
      hasPreviousPage,
      hasNextPage,
      visibleQuestions,
      displayItems,
      renderMarkdown,
      headerBlocks,
      footerBlocks,
      thankYouBlocks,
      globalStyles,
      blockStyles,
      brandingTokens,
      isLimitReached,
      updateAnswer,
      updatePendingFiles,
      previousPage,
      nextPage,
      submit,
      // Draft
      draftRestored,
      clearDraft,
      // Answered before in this browser
      answeredBefore,
      answerAgain,
      answerAgainRef,
      formTitleRef,
      // Accessibility
      validationErrors,
      setBadInput,
      thankYouRef,
      ttsIsSupported,
      speakingQuestionId,
      handleSpeak,
      t,
    };
  },
};
</script>

<style scoped lang="scss">
.respond-container {
  max-width: 700px;
  margin: 0 auto;
  padding: 20px;
}

.sr-only {
  position: absolute;
  width: 1px;
  height: 1px;
  padding: 0;
  margin: -1px;
  overflow: hidden;
  clip: rect(0, 0, 0, 0);
  white-space: nowrap;
  border: 0;
}

.sr-only-focusable:focus {
  position: static;
  width: auto;
  height: auto;
  overflow: visible;
  clip: auto;
  white-space: normal;
  padding: 8px 16px;
  background: var(--color-primary-element);
  color: var(--color-primary-element-text);
  border-radius: var(--border-radius);
  display: block;
  margin-bottom: 16px;
  text-decoration: none;
}

.zone-header {
  margin-bottom: 24px;
}

.zone-footer {
  margin-top: 40px;
  padding-top: 20px;
  border-top: 1px solid var(--color-border);
}

.limit-reached-zone {
  text-align: center;
  padding: 60px 20px;

  .limit-message {
    font-size: 18px;
    color: var(--color-text-maxcontrast);
    max-width: 500px;
    margin: 0 auto;
    line-height: 1.5;
  }
}

.answered-zone {
  text-align: center;
  padding: 40px 20px;

  h2 {
    margin-bottom: 20px;
  }

  :deep(.button-vue) {
    margin: 0 auto;
  }
}

.thank-you-zone {
  text-align: center;
  padding: 40px 20px;

  &:focus {
    outline: none;
  }

  h2 {
    margin: 20px 0 10px;
  }

  p {
    color: var(--color-text-maxcontrast);
    margin-bottom: 20px;
  }
}

.draft-banner {
  display: flex;
  flex-direction: column;
  gap: 12px;
  padding: 16px 20px;
  margin-bottom: 20px;
  background: var(--color-primary-element-light);
  border-radius: var(--border-radius-large);
  border-left: 4px solid var(--color-primary-element);

  .draft-banner-content {
    display: flex;
    flex-direction: column;
    gap: 2px;
  }

  .draft-banner-title {
    font-weight: 600;
    font-size: 15px;
  }

  .draft-banner-text {
    font-size: 13px;
    color: var(--color-text-maxcontrast);
  }

  .draft-banner-actions {
    display: flex;
    gap: 8px;
  }

  .draft-continue {
    background: var(--color-primary-element);
    color: var(--color-primary-element-text);
    border: none;
    border-radius: var(--border-radius);
    padding: 6px 16px;
    cursor: pointer;
    font-size: 13px;
    font-weight: 500;

    &:hover {
      opacity: 0.9;
    }
  }

  .draft-dismiss {
    background: none;
    border: 1px solid var(--color-border);
    border-radius: var(--border-radius);
    padding: 6px 16px;
    cursor: pointer;
    font-size: 13px;
    color: var(--color-text-maxcontrast);

    &:hover {
      background: var(--color-background-hover);
      color: var(--color-text-error);
      border-color: var(--color-text-error);
    }
  }
}

.form-header {
  margin-bottom: 30px;

  h1 {
    margin: 0 0 10px;
    font-size: 28px;

    // Focused only by script, after "Send another answer": a start point, not a control.
    &:focus {
      outline: none;
    }
  }

  .form-description {
    color: var(--color-text-maxcontrast);
    font-size: 16px;
    margin: 0;

    &.align-left { text-align: left; }
    &.align-center { text-align: center; }
    &.align-right { text-align: right; }
  }
}

.page-indicator {
  text-align: center;
  color: var(--color-text-maxcontrast);
  margin-bottom: 20px;
  font-size: 14px;
}

.questions {
  margin-bottom: 30px;
}

.question-container {
  margin-bottom: 24px;
  padding: 20px;
  background: var(--color-background-hover);
  border-radius: var(--border-radius-large);
}

.submit-note {
  margin: 0;
  text-align: center;
  font-size: 14px;
  line-height: 1.5;
  color: var(--color-text-maxcontrast);
}

.form-actions {
  display: flex;
  justify-content: flex-end;
  gap: 10px;
}

.error-message-container {
  min-height: 0;
}

.busy-message {
  margin-top: 12px;
  color: var(--color-text-maxcontrast);
}

.error-message {
  margin-top: 20px;
  padding: 12px 16px;
  background: var(--color-error);
  color: var(--color-error-text);
  border-radius: var(--border-radius);
}

.score-display {
  margin: 30px 0;
  padding: 20px;
  background: var(--color-background-hover);
  border-radius: var(--border-radius-large);

  h3 {
    margin: 0 0 10px;
    font-size: 18px;
  }

  .score-value {
    font-size: 36px;
    font-weight: bold;
  }

  .score-percentage {
    font-size: 24px;
    color: var(--color-primary);
  }
}
</style>
