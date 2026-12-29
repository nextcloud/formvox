<template>
  <!-- Descriptor (info block): markdown content, no input, no label (#64) -->
  <div
    v-if="question.type === 'descriptor'"
    class="question-renderer descriptor fv-markdown"
    :class="`align-${question.descriptorAlign || 'left'}`"
    v-html="renderedDescriptionHtml"
  />
  <div
    v-else
    class="question-renderer"
    :class="{ 'has-color': question.color }"
    :style="question.color ? { '--question-color': question.color } : {}"
    role="group"
    :aria-labelledby="`question-label-${question.id}`"
    :aria-describedby="ariaDescribedBy"
  >
    <div class="question-label-row">
      <label :id="`question-label-${question.id}`" class="question-label" :for="inputId">
        {{ renderedQuestion }}
        <span v-if="question.required" class="required-indicator" :title="t('formvox', 'Required')" aria-hidden="true">*</span>
        <!-- TRANSLATORS: Shown after a mandatory question -->
        <span v-if="question.required" class="required-text">{{ t('formvox', '(required)') }}</span>
      </label>
      <button
        v-if="ttsSupported"
        type="button"
        class="tts-button"
        :class="{ speaking: isSpeaking }"
        :aria-label="ttsButtonLabel"
        :aria-pressed="isSpeaking"
        @click="toggleTts"
      >
        <SpeakerIcon :size="18" />
      </button>
    </div>
    <div
      v-if="question.description"
      :id="`question-desc-${question.id}`"
      class="question-description fv-markdown"
      v-html="renderedDescriptionHtml"
    />

    <!-- Text -->
    <NcTextField
      v-if="question.type === 'text'"
      :id="inputId"
      :model-value="safeInputValue"
      :error="!!effectiveError"
      :aria-required="question.required || undefined"
      :aria-invalid="!!effectiveError || undefined"
      :aria-describedby="ariaDescribedBy"
      @update:model-value="$emit('update:value', $event); clearValidationError()"
      @blur="validatePattern"
    />
    <p
      v-if="question.type === 'text' && effectiveError"
      :id="`question-error-${question.id}`"
      class="validation-error"
      role="alert"
    >
      {{ effectiveError }}
    </p>

    <!-- Textarea -->
    <div v-else-if="question.type === 'textarea'" class="textarea-wrapper">
      <textarea
        :id="inputId"
        :value="value"
        rows="4"
        class="nc-textarea"
        :class="{ 'has-error': !!effectiveError }"
        :aria-required="question.required || undefined"
        :aria-invalid="!!effectiveError || undefined"
        :aria-describedby="ariaDescribedBy"
        @input="$emit('update:value', $event.target.value); clearValidationError()"
        @blur="validatePattern"
      />
      <p v-if="question.maxLength > 0" class="char-counter" :class="{ 'over-limit': textareaCharCount > question.maxLength }" aria-live="polite">
        <!-- TRANSLATORS: Character counter under a text answer; {n} is the number typed, {max} the limit -->
        {{ t('formvox', '{n} / {max} characters', { n: textareaCharCount, max: question.maxLength }) }}
      </p>
      <p
        v-if="effectiveError"
        :id="`question-error-${question.id}`"
        class="validation-error"
        role="alert"
      >
        {{ effectiveError }}
      </p>
    </div>

    <!-- Single Choice (Radio) -->
    <div
      v-else-if="question.type === 'choice'"
      class="choice-options"
      role="radiogroup"
      :aria-labelledby="`question-label-${question.id}`"
      :aria-required="question.required || undefined"
    >
      <NcCheckboxRadioSwitch
        v-for="option in normalizedOptions"
        :key="option.id"
        :model-value="value"
        :value="option.value"
        type="radio"
        :name="`question-${question.id}`"
        :disabled="isOptionFull(option) && value !== option.value"
        @update:model-value="$emit('update:value', $event)"
      >
        {{ renderPiping(option.label) }}
        <!-- TRANSLATORS: Badge on an answer option that has no places left; keep it short -->
        <span v-if="isOptionFull(option) && value !== option.value" class="option-badge option-badge--full">{{ t('formvox', 'Full') }}</span>
        <!-- TRANSLATORS: Badge on an answer option; {n} is the number of places left; keep it short -->
        <span v-else-if="optionRemaining(option) !== null" class="option-badge">{{ t('formvox', '{n} left', { n: optionRemaining(option) }) }}</span>
      </NcCheckboxRadioSwitch>
    </div>

    <!-- Consent (single checkbox — must be ticked when required, #94) -->
    <div
      v-else-if="question.type === 'consent'"
      class="consent-option"
      :aria-required="question.required || undefined"
    >
      <NcCheckboxRadioSwitch
        :model-value="!!value"
        type="checkbox"
        :name="`question-${question.id}`"
        @update:model-value="$emit('update:value', $event)"
      >
        <!-- TRANSLATORS: Default text of a consent checkbox -->
        {{ renderPiping(question.consentLabel || question.question || t('formvox', 'I agree')) }}
      </NcCheckboxRadioSwitch>
    </div>

    <!-- Multiple Choice (Checkbox) -->
    <div
      v-else-if="question.type === 'multiple'"
      class="choice-options"
      role="group"
      :aria-labelledby="`question-label-${question.id}`"
      :aria-required="question.required || undefined"
    >
      <NcCheckboxRadioSwitch
        v-for="option in normalizedOptions"
        :key="option.id"
        :model-value="value || []"
        :value="option.value"
        :name="`question-${question.id}`"
        type="checkbox"
        :disabled="isOptionDisabled(option)"
        @update:model-value="onMultipleUpdate($event)"
      >
        {{ renderPiping(option.label) }}
        <span v-if="isOptionFull(option) && !(value || []).includes(option.value)" class="option-badge option-badge--full">{{ t('formvox', 'Full') }}</span>
        <span v-else-if="optionRemaining(option) !== null" class="option-badge">{{ t('formvox', '{n} left', { n: optionRemaining(option) }) }}</span>
      </NcCheckboxRadioSwitch>
      <p v-if="question.maxSelections > 0" class="selection-counter" aria-live="polite">
        <!-- TRANSLATORS: Counter under a multiple choice question; {n} is the number picked, {max} the limit -->
        {{ t('formvox', '{n} of max {max} selected', { n: (value || []).length, max: question.maxSelections }) }}
      </p>
    </div>

    <!-- Dropdown -->
    <select
      v-else-if="question.type === 'dropdown'"
      :id="inputId"
      :value="value"
      class="dropdown-select"
      :aria-required="question.required || undefined"
      :aria-describedby="ariaDescribedBy"
      :aria-label="renderedQuestion"
      @change="$emit('update:value', $event.target.value)"
    >
      <option value="">{{ t('formvox', 'Select …') }}</option>
      <option
        v-for="option in normalizedOptions"
        :key="option.id"
        :value="option.value"
        :disabled="isOptionFull(option) && value !== option.value"
      >
        {{ renderPiping(option.label) }}<template v-if="isOptionFull(option) && value !== option.value">
          — {{ t('formvox', 'Full') }}
        </template><template v-else-if="optionRemaining(option) !== null">
          — {{ t('formvox', '{n} left', { n: optionRemaining(option) }) }}
        </template>
      </option>
    </select>

    <!-- Date -->
    <NcDateTimePickerNative
      v-else-if="question.type === 'date'"
      :model-value="parseDateLocal(value)"
      type="date"
      :label="question.question"
      hide-label
      :min="parseDateLocal(question.dateMin)"
      :max="parseDateLocal(question.dateMax)"
      @update:model-value="$emit('update:value', formatDate($event))"
    />

    <!-- DateTime -->
    <div v-else-if="question.type === 'datetime'" class="datetime-split">
      <NcDateTimePickerNative
        :model-value="value ? new Date(value) : null"
        type="date"
        :label="t('formvox', 'Date')"
        :min="parseDateLocal(question.dateMin)"
        :max="parseDateLocal(question.dateMax)"
        @update:model-value="onDateTimeDateChange"
      />
      <NcDateTimePickerNative
        :model-value="value ? new Date(value) : null"
        type="time"
        :label="t('formvox', 'Time')"
        @update:model-value="onDateTimeTimeChange"
      />
    </div>

    <!-- Time -->
    <NcDateTimePickerNative
      v-else-if="question.type === 'time'"
      :id="inputId"
      :model-value="parseTimeLocal(value)"
      type="time"
      :label="renderedQuestion"
      hide-label
      :min="parseTimeLocal(question.timeMin)"
      :max="parseTimeLocal(question.timeMax)"
      :aria-required="question.required || undefined"
      @update:model-value="$emit('update:value', formatTime($event))"
    />

    <!-- Number -->
    <NcTextField
      v-else-if="question.type === 'number'"
      :id="inputId"
      type="number"
      :model-value="safeInputValue"
      :error="!!effectiveError"
      :aria-required="question.required || undefined"
      :aria-invalid="!!effectiveError || undefined"
      :aria-describedby="ariaDescribedBy"
      @update:model-value="$emit('update:value', $event); clearValidationError()"
      @blur="validatePattern"
      @input="trackBadInput"
    />
    <p
      v-if="question.type === 'number' && effectiveError"
      :id="`question-error-${question.id}`"
      class="validation-error"
      role="alert"
    >
      {{ effectiveError }}
    </p>

    <!-- Scale -->
    <div v-else-if="question.type === 'scale'" class="scale-input">
      <span v-if="scale.minLabel" class="scale-label">{{ scale.minLabel }}</span>
      <div
        class="scale-options"
        role="radiogroup"
        :aria-labelledby="`question-label-${question.id}`"
        :aria-required="question.required || undefined"
        @keydown="handleScaleKeydown($event)"
      >
        <button
          v-for="n in scaleRange"
          :key="n"
          type="button"
          class="scale-option"
          :class="{ selected: value === n }"
          role="radio"
          :aria-checked="value === n"
          :aria-label="`${n}`"
          :tabindex="getRadioTabindex(n, scaleRange, value)"
          @click="$emit('update:value', n)"
        >
          {{ n }}
        </button>
      </div>
      <span v-if="scale.maxLabel" class="scale-label">{{ scale.maxLabel }}</span>
    </div>

    <!-- Rating -->
    <div
      v-else-if="question.type === 'rating'"
      class="rating-input"
      role="radiogroup"
      :aria-labelledby="`question-label-${question.id}`"
      :aria-required="question.required || undefined"
      @keydown="handleRatingKeydown($event)"
    >
      <!-- TRANSLATORS: Invisible label of a star button in a rating question; %n is the rating it gives -->
      <button :aria-label="n('formvox', '%n star', '%n stars', star)"
        v-for="star in ratingRange"
        :key="star"
        type="button"
        class="star-button"
        :class="{ filled: star <= value }"
        role="radio"
        :aria-checked="value === star"
        :tabindex="getRadioTabindex(star, ratingRange, value)"
        @click="$emit('update:value', star)"
      >
        <StarIcon :size="24" />
      </button>
    </div>

    <!-- File -->
    <div v-else-if="question.type === 'file'" class="file-input">
      <div
        class="file-upload-zone"
        :class="{ 'drag-over': isDragging, 'has-files': selectedFiles.length > 0 }"
        role="button"
        tabindex="0"
        :aria-label="t('formvox', 'Drop files here or click to upload')"
        @dragover.prevent="isDragging = true"
        @dragleave="isDragging = false"
        @drop.prevent="handleDrop"
        @click="triggerFileInput"
        @keydown.enter="triggerFileInput"
        @keydown.space.prevent="triggerFileInput"
      >
        <input
          ref="fileInput"
          type="file"
          :accept="acceptString"
          :multiple="question.maxFiles > 1"
          hidden
          @change="handleFileSelect"
        >

        <div v-if="selectedFiles.length === 0" class="upload-prompt">
          <svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
            <polyline points="17 8 12 3 7 8"/>
            <line x1="12" y1="3" x2="12" y2="15"/>
          </svg>
          <!-- TRANSLATORS: Text of the area for uploading files -->
          <p>{{ t('formvox', 'Drop files here or click to upload') }}</p>
          <!-- TRANSLATORS: {size} is the maximum file size in megabytes -->
          <small>{{ allowedTypesText }} &bull; {{ t('formvox', 'Max {size} MB', { size: question.maxFileSize || 10 }) }}</small>
        </div>

        <div v-else class="uploaded-files">
          <div v-for="(file, index) in selectedFiles" :key="index" class="file-item">
            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path d="M13 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"/>
              <polyline points="13 2 13 9 20 9"/>
            </svg>
            <span class="file-name">{{ file.name }}</span>
            <span class="file-size">{{ formatFileSize(file.size) }}</span>
            <!-- TRANSLATORS: Invisible label of the button that removes a chosen file; {name} is the file name -->
            <button :aria-label="t('formvox', 'Remove file {name}', { name: file.name })"
              type="button"
              class="remove-file"
              @click.stop="removeFile(index)"
            >
              &times;
            </button>
          </div>
          <button v-if="canAddMore" type="button" class="add-more-btn" @click.stop="triggerFileInput">
            <!-- TRANSLATORS: Verb: button that adds more files -->
            + {{ t('formvox', 'Add more') }}
          </button>
        </div>
      </div>

      <p v-if="fileError" class="file-error" role="alert">{{ fileError }}</p>
    </div>

    <!-- Matrix -->
    <div
      v-else-if="question.type === 'matrix'"
      class="matrix-input"
      role="group"
      :aria-labelledby="`question-label-${question.id}`"
    >
      <table class="matrix-table">
        <thead>
          <tr>
            <th scope="col"></th>
            <th v-for="col in question.columns" :key="col.id" scope="col">{{ col.label }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in question.rows" :key="row.id">
            <th scope="row" class="row-label">{{ row.label }}</th>
            <td v-for="col in question.columns" :key="col.id" class="matrix-cell">
              <NcCheckboxRadioSwitch
                :model-value="(value || {})[row.id]"
                :value="col.value"
                type="radio"
                :name="`matrix-${question.id}-${row.id}`"
                :aria-label="`${row.label}: ${col.label}`"
                @update:model-value="updateMatrix(row.id, $event)"
              />
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <!-- Table (dynamic rows) -->
    <div v-else-if="question.type === 'table'" class="table-input">
      <table class="table-dynamic">
        <thead>
          <tr>
            <th v-for="col in question.columns" :key="col.id">{{ col.label }}</th>
            <th class="row-actions-col"></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(row, rowIndex) in tableRows" :key="rowIndex">
            <td v-for="col in question.columns" :key="col.id" class="table-cell">
              <input
                v-if="col.inputType === 'text'"
                type="text"
                :value="row[col.id]"
                :aria-label="col.label"
                class="table-cell-input"
                @input="updateTableCell(rowIndex, col.id, $event.target.value)"
              />
              <input
                v-else-if="col.inputType === 'number'"
                type="number"
                :value="row[col.id]"
                :aria-label="col.label"
                class="table-cell-input"
                @input="updateTableCell(rowIndex, col.id, $event.target.value)"
              />
              <input
                v-else-if="col.inputType === 'date'"
                type="date"
                :value="row[col.id]"
                :aria-label="col.label"
                class="table-cell-input"
                @input="updateTableCell(rowIndex, col.id, $event.target.value)"
              />
              <select
                v-else-if="col.inputType === 'dropdown'"
                :value="row[col.id]"
                :aria-label="col.label"
                class="table-cell-input"
                @change="updateTableCell(rowIndex, col.id, $event.target.value)"
              >
                <option value="">—</option>
                <option
                  v-for="opt in col.options"
                  :key="opt"
                  :value="opt"
                >{{ opt }}</option>
              </select>
            </td>
            <td class="row-actions-col">
              <!-- TRANSLATORS: Invisible label of the button that removes a table row -->
              <button :aria-label="t('formvox', 'Remove row')"
                v-if="tableRows.length > (question.minRows || 1)"
                type="button"
                class="remove-row-btn"
                @click="removeTableRow(rowIndex)"
              >✕</button>
            </td>
          </tr>
        </tbody>
      </table>
      <button
        v-if="tableRows.length < (question.maxRows || 50)"
        type="button"
        class="add-row-btn"
        @click="addTableRow"
      >
        + {{ t('formvox', 'Add row') }}
      </button>
    </div>

    <!-- External validation error, for the types that do not render one
         themselves. text/number/textarea show effectiveError next to their own
         input; without this exclusion they and this block would both render it,
         producing the message twice and two elements sharing one id. -->
    <p
      v-if="validationErrorExternal && !validationError && !rendersOwnError"
      :id="`question-error-${question.id}`"
      class="validation-error"
      role="alert"
    >
      {{ validationErrorExternal }}
    </p>
  </div>
</template>

<script>
import { t, n } from '@/utils/l10n';
import { scaleOf, ratingMaxOf } from '@/utils/scale';
import { computed, ref } from 'vue';
import {
  NcTextField,
  NcTextArea,
  NcCheckboxRadioSwitch,
  NcDateTimePicker,
  NcDateTimePickerNative,
} from '@nextcloud/vue';
import MarkdownIt from 'markdown-it';
import DOMPurify from 'dompurify';
import '@/styles/markdown.scss';
import StarIcon from './icons/StarIcon.vue';

const md = new MarkdownIt({ html: false, linkify: true, breaks: true });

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
import SpeakerIcon from './icons/SpeakerIcon.vue';

export default {
  name: 'QuestionRenderer',
  components: {
    NcDateTimePickerNative,
    NcTextField,
    NcTextArea,
    NcCheckboxRadioSwitch,
    NcDateTimePicker,
    StarIcon,
    SpeakerIcon,
  },
  props: {
    question: {
      type: Object,
      required: true,
    },
    value: {
      type: [String, Number, Array, Object],
      default: '',
    },
    allAnswers: {
      type: Object,
      default: () => ({}),
    },
    allQuestions: {
      type: Array,
      default: () => [],
    },
    answerCounts: {
      // Map of { [optionValue]: count } for this question, sourced from
      // form._index.answer_counts. Used to disable options that have
      // reached their capacity (#104).
      type: Object,
      default: () => ({}),
    },
    ttsSupported: {
      type: Boolean,
      default: false,
    },
    speakingQuestionId: {
      type: String,
      default: null,
    },
    validationErrorExternal: {
      type: String,
      default: '',
    },
  },
  emits: ['update:value', 'update:files', 'speak', 'update:badInput'],
  setup(props, { emit }) {
    // File upload state
    const fileInput = ref(null);
    const isDragging = ref(false);
    const selectedFiles = ref([]);
    const fileError = ref('');

    // Validation state
    const validationError = ref('');

    // Effective error (internal or external)
    const effectiveError = computed(() =>
      validationError.value || props.validationErrorExternal
    );

    // Types whose own markup already prints effectiveError, so the catch-all
    // block at the end of the template must stay quiet for them.
    const OWN_ERROR_TYPES = ['text', 'number', 'textarea'];
    const rendersOwnError = computed(() => OWN_ERROR_TYPES.includes(props.question.type));

    // A native number/time input that cannot parse what was typed reports an
    // empty value, so the question looks unanswered while the box visibly
    // holds text. Saying "this question is required" then contradicts what the
    // user sees. Remember the browser's own verdict (validity.badInput) so the
    // parent can say what is really wrong.
    const hasBadInput = ref(false);
    const trackBadInput = (event) => {
      const el = event?.target;
      const bad = !!el?.validity?.badInput;
      if (bad !== hasBadInput.value) {
        hasBadInput.value = bad;
        emit('update:badInput', bad);
      }
    };

    // Input ID for label association (not for group types)
    const inputId = computed(() => {
      if (['choice', 'multiple', 'scale', 'rating', 'matrix'].includes(props.question.type)) {
        return undefined;
      }
      return `input-${props.question.id}`;
    });

    // Computed aria-describedby
    const ariaDescribedBy = computed(() => {
      const ids = [];
      if (props.question.description) {
        ids.push(`question-desc-${props.question.id}`);
      }
      if (effectiveError.value) {
        ids.push(`question-error-${props.question.id}`);
      }
      return ids.length > 0 ? ids.join(' ') : undefined;
    });

    // TTS
    const isSpeaking = computed(() =>
      props.speakingQuestionId === props.question.id
    );
    const ttsButtonLabel = computed(() => (isSpeaking.value
      // TRANSLATORS: Invisible label of the speaker button while the question is being read aloud
      ? t('formvox', 'Stop reading question aloud')
      // TRANSLATORS: Invisible label of the speaker button that reads the question aloud
      : t('formvox', 'Read question aloud')));

    const toggleTts = () => {
      emit('speak', props.question.id);
    };

    // Roving tabindex for radio-like groups
    const getRadioTabindex = (n, range, currentValue) => {
      if (currentValue !== '' && currentValue !== null && currentValue !== undefined) {
        return n === currentValue ? 0 : -1;
      }
      return n === range[0] ? 0 : -1;
    };

    const handleRadioGroupKeydown = (event, range, currentValue, onSelect) => {
      const currentIndex = range.indexOf(currentValue);
      let newIndex = -1;

      switch (event.key) {
        case 'ArrowRight':
        case 'ArrowDown':
          event.preventDefault();
          newIndex = currentIndex < range.length - 1 ? currentIndex + 1 : 0;
          break;
        case 'ArrowLeft':
        case 'ArrowUp':
          event.preventDefault();
          newIndex = currentIndex > 0 ? currentIndex - 1 : range.length - 1;
          break;
        case 'Home':
          event.preventDefault();
          newIndex = 0;
          break;
        case 'End':
          event.preventDefault();
          newIndex = range.length - 1;
          break;
        default:
          return;
      }

      if (newIndex >= 0) {
        onSelect(range[newIndex]);
        const buttons = event.currentTarget.querySelectorAll('[role="radio"]');
        if (buttons[newIndex]) {
          buttons[newIndex].focus();
        }
      }
    };

    const handleScaleKeydown = (event) => {
      handleRadioGroupKeydown(event, scaleRange.value, props.value, (n) => {
        emit('update:value', n);
      });
    };

    const handleRatingKeydown = (event) => {
      handleRadioGroupKeydown(event, ratingRange.value, props.value, (n) => {
        emit('update:value', n);
      });
    };

    const validatePattern = () => {
      validationError.value = '';
      if (!props.question.validation?.pattern || !props.value) return true;

      try {
        const regex = new RegExp(props.question.validation.pattern);
        if (!regex.test(String(props.value))) {
          validationError.value = props.question.validation.errorMessage
            || t('formvox', 'This field does not match the required format');
          return false;
        }
      } catch (e) {
        // Invalid regex - skip validation
      }
      return true;
    };

    const clearValidationError = () => {
      validationError.value = '';
    };
    // Helper function to format answer for display
    const formatAnswerForDisplay = (answer) => {
      if (answer === undefined || answer === null || answer === '') {
        return null; // Don't replace if no answer
      }
      if (Array.isArray(answer)) {
        // Multiple choice - join with commas
        return answer.length > 0 ? answer.join(', ') : null;
      }
      if (typeof answer === 'object') {
        // Matrix - show row:value pairs
        const entries = Object.entries(answer);
        return entries.length > 0 ? entries.map(([k, v]) => `${k}: ${v}`).join('; ') : null;
      }
      return String(answer);
    };

    // Piping support - replace {{Q1}} or {{qXXX}} with answers
    // {{Q1}}, {{Q2}} etc. = 1-based question number
    // {{qXXXX}} = question ID (e.g. q1a2b3c4)
    const applyPiping = (text) => {
      if (!text) return '';
      const matches = text.match(/\{\{(\w+)\}\}/g);
      if (matches) {
        matches.forEach(match => {
          const ref = match.replace(/\{\{|\}\}/g, '');
          let questionId = null;

          // Check if it's a numeric reference like Q1, Q2 (1-based index)
          const numMatch = ref.match(/^Q(\d+)$/i);
          if (numMatch) {
            const index = parseInt(numMatch[1], 10) - 1; // Convert to 0-based
            if (props.allQuestions && props.allQuestions[index]) {
              questionId = props.allQuestions[index].id;
            }
          } else {
            // Direct question ID reference (e.g. qXXXX)
            questionId = ref;
          }

          if (questionId) {
            const answer = props.allAnswers[questionId];
            const displayValue = formatAnswerForDisplay(answer);
            if (displayValue !== null) {
              text = text.replace(match, displayValue);
            }
          }
        });
      }
      return text;
    };

    // Normalize options: migrate legacy options with empty values
    const normalizedOptions = computed(() => {
      return (props.question.options || []).map(opt => ({
        ...opt,
        value: opt.value || opt.id,
      }));
    });

    // Capacity helpers (#104). isOptionFull is true when the option has a
    // capacity set AND the current count from form._index has reached it.
    // A user who already selected a full option keeps their choice valid —
    // only NEW selections of a full option are blocked.
    const isOptionFull = (option) => {
      const cap = Number(option.capacity);
      if (!cap || cap <= 0) return false;
      const used = Number(props.answerCounts?.[option.value] ?? 0);
      return used >= cap;
    };
    const optionRemaining = (option) => {
      const cap = Number(option.capacity);
      if (!cap || cap <= 0) return null;
      const used = Number(props.answerCounts?.[option.value] ?? 0);
      return Math.max(0, cap - used);
    };

    // Disable a multiple-choice option when its capacity is full OR when the
    // max-selections limit is reached and this option isn't already ticked (#113).
    const isOptionDisabled = (option) => {
      const selected = props.value || [];
      const alreadyChecked = selected.includes(option.value);
      if (isOptionFull(option) && !alreadyChecked) return true;
      const max = Number(props.question.maxSelections);
      if (max > 0 && selected.length >= max && !alreadyChecked) return true;
      return false;
    };

    // Guard against exceeding maxSelections even if two boxes are toggled fast
    // (the :disabled binding is the primary guard; this is belt-and-braces).
    const onMultipleUpdate = (next) => {
      const max = Number(props.question.maxSelections);
      let value = Array.isArray(next) ? next : [];
      if (max > 0 && value.length > max) {
        value = value.slice(0, max);
      }
      emit('update:value', value);
      clearValidationError();
    };

    // Count code points (like the backend's mb_strlen), not UTF-16 code units,
    // so the counter matches the server-side maxLength check for emoji/astral
    // characters. The server is the authoritative gate (native maxlength was
    // dropped because it counts code units and would disagree) (#10).
    const textareaCharCount = computed(() => [...(props.value || '')].length);

    // Never hand NcTextField a null/undefined: it renders the value with
    // .toString() and has no null guard (crashes the field, #134). The `value`
    // prop default '' only covers undefined, not an explicit null that can
    // arrive from an API-built or malformed form — so coerce here for the text
    // and number answer inputs on the public form.
    const safeInputValue = computed(() => {
      const v = props.value;
      return v === null || v === undefined ? '' : v;
    });

    const renderedQuestion = computed(() => applyPiping(props.question.question || ''));
    const renderedDescription = computed(() => applyPiping(props.question.description || ''));
    const renderedDescriptionHtml = computed(() => {
      const raw = md.render(renderedDescription.value);
      return DOMPurify.sanitize(raw, {
        ADD_TAGS: ['img'],
        ADD_ATTR: ['target', 'src', 'alt'],
      });
    });

    const scale = computed(() => scaleOf(props.question));

    const scaleRange = computed(() => {
      const { min, max } = scale.value;
      const range = [];
      for (let i = min; i <= max; i++) {
        range.push(i);
      }
      return range;
    });

    const ratingRange = computed(() => {
      const max = ratingMaxOf(props.question);
      const range = [];
      for (let i = 1; i <= max; i++) {
        range.push(i);
      }
      return range;
    });

    const toggleMultiple = (optionValue, checked) => {
      const current = [...(props.value || [])];
      if (checked) {
        if (!current.includes(optionValue)) {
          current.push(optionValue);
        }
      } else {
        const index = current.indexOf(optionValue);
        if (index > -1) {
          current.splice(index, 1);
        }
      }
      emit('update:value', current);
    };

    const updateMatrix = (rowId, colValue) => {
      const current = { ...(props.value || {}) };
      current[rowId] = colValue;
      emit('update:value', current);
    };

    // Table (dynamic rows) methods
    const tableRows = computed(() => {
      const val = props.value;
      if (Array.isArray(val) && val.length > 0) return val;
      const minRows = props.question.minRows || 1;
      const emptyRow = () => {
        const row = {};
        (props.question.columns || []).forEach(col => { row[col.id] = ''; });
        return row;
      };
      return Array.from({ length: minRows }, emptyRow);
    });

    const updateTableCell = (rowIndex, colId, cellValue) => {
      const rows = JSON.parse(JSON.stringify(tableRows.value));
      rows[rowIndex][colId] = cellValue;
      emit('update:value', rows);
    };

    const addTableRow = () => {
      const rows = JSON.parse(JSON.stringify(tableRows.value));
      const emptyRow = {};
      (props.question.columns || []).forEach(col => { emptyRow[col.id] = ''; });
      rows.push(emptyRow);
      emit('update:value', rows);
    };

    const removeTableRow = (index) => {
      const rows = JSON.parse(JSON.stringify(tableRows.value));
      rows.splice(index, 1);
      emit('update:value', rows);
    };

    const formatDate = (date) => {
      if (!date) return '';
      // Use LOCAL year/month/day instead of toISOString(): a date the user
      // picks as 17 May in CEST would otherwise be serialised as 2026-05-16
      // because toISOString converts to UTC midnight first (#80, #89).
      const y = date.getFullYear();
      const m = String(date.getMonth() + 1).padStart(2, '0');
      const d = String(date.getDate()).padStart(2, '0');
      return `${y}-${m}-${d}`;
    };

    // Parse a YYYY-MM-DD string into a Date at LOCAL midnight (not UTC).
    // `new Date('2026-05-17')` treats the string as UTC and would render as
    // 16 May for users west of UTC — see formatDate for the matching reason.
    const parseDateLocal = (s) => {
      if (!s || typeof s !== 'string') return null;
      const m = s.match(/^(\d{4})-(\d{2})-(\d{2})/);
      if (!m) return null;
      return new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]));
    };

    // A time question stores "HH:MM"; NcDateTimePickerNative works with a Date,
    // of which only the local hours and minutes count.
    const parseTimeLocal = (s) => {
      if (!s || typeof s !== 'string') return null;
      const m = s.match(/^(\d{2}):(\d{2})/);
      if (!m) return null;
      const d = new Date();
      d.setHours(Number(m[1]), Number(m[2]), 0, 0);
      return d;
    };

    const formatTime = (date) => {
      if (!date) return '';
      return `${String(date.getHours()).padStart(2, '0')}:${String(date.getMinutes()).padStart(2, '0')}`;
    };

    const formatDateTime = (date) => {
      if (!date) return '';
      return date.toISOString();
    };

    const onDateTimeDateChange = (newDate) => {
      if (!newDate) {
        emit('update:value', '');
        return;
      }
      const current = props.value ? new Date(props.value) : null;
      const hh = current ? current.getHours() : 0;
      const mm = current ? current.getMinutes() : 0;
      const combined = new Date(newDate);
      combined.setHours(hh, mm, 0, 0);
      emit('update:value', combined.toISOString());
    };

    const onDateTimeTimeChange = (newTime) => {
      if (!newTime) return;
      const base = props.value ? new Date(props.value) : new Date();
      base.setHours(newTime.getHours(), newTime.getMinutes(), 0, 0);
      emit('update:value', base.toISOString());
    };

    // Computed properties for file upload
    const acceptString = computed(() => {
      const types = props.question.allowedTypes || [];
      if (types.length === 0 || types.includes('*/*')) {
        return '';
      }
      return types.join(',');
    });

    const allowedTypesText = computed(() => {
      const preset = props.question.allowedTypePreset;
      const presetLabels = {
        // TRANSLATORS: Kind of file that may be uploaded
        images: t('formvox', 'Images'),
        // TRANSLATORS: Kind of file that may be uploaded
        documents: t('formvox', 'Documents'),
        pdf: 'PDF',
        all: t('formvox', 'All files'),
      };
      return presetLabels[preset] || t('formvox', 'All files');
    });

    const canAddMore = computed(() => {
      const maxFiles = props.question.maxFiles || 1;
      return selectedFiles.value.length < maxFiles;
    });

    // File upload methods
    const triggerFileInput = () => {
      if (fileInput.value) {
        fileInput.value.click();
      }
    };

    const handleFileSelect = (event) => {
      const files = Array.from(event.target.files || []);
      addFiles(files);
      // Reset input so same file can be selected again
      if (fileInput.value) {
        fileInput.value.value = '';
      }
    };

    const handleDrop = (event) => {
      isDragging.value = false;
      const files = Array.from(event.dataTransfer?.files || []);
      addFiles(files);
    };

    const addFiles = (files) => {
      fileError.value = '';
      const maxFiles = props.question.maxFiles || 1;
      const maxSizeMB = props.question.maxFileSize || 10;
      const maxSizeBytes = maxSizeMB * 1024 * 1024;
      const allowedTypes = props.question.allowedTypes || [];

      for (const file of files) {
        // Check if we can add more
        if (selectedFiles.value.length >= maxFiles) {
          // TRANSLATORS: Error when too many files are chosen; %n is the maximum number of files
          fileError.value = n('formvox', 'Maximum %n file allowed', 'Maximum %n files allowed', maxFiles);
          break;
        }

        // Validate size
        if (file.size > maxSizeBytes) {
          // TRANSLATORS: {name} is a file name, {size} a number of megabytes
          fileError.value = t('formvox', 'File "{name}" is too large. Maximum size is {size} MB', {
            name: file.name,
            size: maxSizeMB
          });
          continue;
        }

        // Validate type
        if (!isFileTypeAllowed(file, allowedTypes)) {
          // TRANSLATORS: {name} is a file name
          fileError.value = t('formvox', 'File "{name}" is not an allowed file type', { name: file.name });
          continue;
        }

        selectedFiles.value.push(file);
      }

      // Emit the files for the parent component to handle upload
      emit('update:files', selectedFiles.value);
      // Also emit filenames for backwards compatibility
      if (selectedFiles.value.length === 1) {
        emit('update:value', selectedFiles.value[0].name);
      } else {
        emit('update:value', selectedFiles.value.map(f => f.name));
      }
    };

    const isFileTypeAllowed = (file, allowedTypes) => {
      if (allowedTypes.length === 0 || allowedTypes.includes('*/*')) {
        // Block dangerous types even when "all" is allowed
        const dangerousExtensions = ['exe', 'bat', 'cmd', 'sh', 'php', 'phar', 'ps1', 'vbs'];
        const extension = file.name.split('.').pop()?.toLowerCase() || '';
        return !dangerousExtensions.includes(extension);
      }

      const mimeType = file.type;
      const extension = '.' + (file.name.split('.').pop()?.toLowerCase() || '');

      for (const allowed of allowedTypes) {
        // Exact MIME match
        if (mimeType === allowed) return true;
        // Wildcard MIME (e.g., image/*)
        if (allowed.endsWith('/*') && mimeType.startsWith(allowed.slice(0, -1))) return true;
        // Extension match
        if (allowed.startsWith('.') && extension === allowed.toLowerCase()) return true;
      }
      return false;
    };

    const removeFile = (index) => {
      selectedFiles.value.splice(index, 1);
      fileError.value = '';
      emit('update:files', selectedFiles.value);
      if (selectedFiles.value.length === 0) {
        emit('update:value', '');
      } else if (selectedFiles.value.length === 1) {
        emit('update:value', selectedFiles.value[0].name);
      } else {
        emit('update:value', selectedFiles.value.map(f => f.name));
      }
    };

    const formatFileSize = (bytes) => {
      if (bytes < 1024) return bytes + ' B';
      if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB';
      return (bytes / (1024 * 1024)).toFixed(1) + ' MB';
    };

    const handleFileChange = (event) => {
      // Legacy handler - kept for backwards compatibility
      const file = event.target.files[0];
      if (file) {
        emit('update:value', file.name);
      }
    };

    // Method wrapper for template use
    const renderPiping = (text) => applyPiping(text);

    return {
      normalizedOptions,
      isOptionFull,
      optionRemaining,
      isOptionDisabled,
      onMultipleUpdate,
      textareaCharCount,
      safeInputValue,
      renderedQuestion,
      renderedDescription,
      renderedDescriptionHtml,
      renderPiping,
      scale,
      scaleRange,
      ratingRange,
      toggleMultiple,
      updateMatrix,
      tableRows,
      updateTableCell,
      addTableRow,
      removeTableRow,
      formatDate,
      parseDateLocal,
      parseTimeLocal,
      formatTime,
      formatDateTime,
      onDateTimeDateChange,
      onDateTimeTimeChange,
      handleFileChange,
      // File upload
      fileInput,
      isDragging,
      selectedFiles,
      fileError,
      acceptString,
      allowedTypesText,
      canAddMore,
      triggerFileInput,
      handleFileSelect,
      handleDrop,
      removeFile,
      formatFileSize,
      // Validation
      validationError,
      rendersOwnError,
      hasBadInput,
      trackBadInput,
      effectiveError,
      validatePattern,
      clearValidationError,
      // Accessibility
      inputId,
      ariaDescribedBy,
      isSpeaking,
      ttsButtonLabel,
      toggleTts,
      getRadioTabindex,
      handleScaleKeydown,
      handleRatingKeydown,
      t,
      n,
    };
  },
};
</script>

<style scoped lang="scss">
.datetime-split {
  display: flex;
  gap: 12px;
  align-items: flex-end;

  > * {
    flex: 1;
  }
}

.question-renderer {
  max-width: 100%;

  &.descriptor {
    color: var(--color-text-maxcontrast);
    background: var(--color-background-hover);
    border-radius: var(--border-radius-large, 8px);
    padding: 12px 16px;

    &.align-left { text-align: left; }
    &.align-center { text-align: center; }
    &.align-right { text-align: right; }
  }

  &.has-color {
    padding-left: 16px;
    border-left: 4px solid var(--question-color);
  }

  .question-label {
    display: block;
    font-size: 16px;
    font-weight: 600;
    word-wrap: break-word;
    overflow-wrap: break-word;
  }

  .required-indicator {
    color: var(--color-text-error);
    font-size: 18px;
    font-weight: 700;
    margin-left: 2px;
    vertical-align: top;
    line-height: 1;
  }

  .required-text {
    font-size: 12px;
    font-weight: 400;
    color: var(--color-text-maxcontrast);
    margin-left: 6px;
  }

  .question-description {
    font-size: 14px;
    color: var(--color-text-maxcontrast);
    margin: 0 0 12px;
    word-wrap: break-word;
    overflow-wrap: break-word;
  }

  // NcTextArea styling
  :deep(.textarea) {
    width: 100%;
    max-width: 100%;
    min-height: 100px;
  }

  :deep(textarea) {
    width: 100%;
    max-width: 100%;
    min-height: 100px;
    resize: vertical;
  }

  // Fix NcTextField and NcDateTimePicker overflow
  :deep(.input-field),
  :deep(.input-field__main-wrapper),
  :deep(.mx-datepicker) {
    max-width: 100%;
    width: 100%;
  }
}

.question-label-row {
  display: flex;
  align-items: flex-start;
  flex-wrap: wrap;
  gap: 8px;
  margin-bottom: 8px;

  .question-label {
    flex: 1 1 auto;
    min-width: 0;
    margin-bottom: 0;
    overflow-wrap: break-word;
    word-break: break-word;
  }
}

.tts-button {
  flex-shrink: 0;
  background: none;
  border: 1px solid var(--color-border);
  border-radius: 50%;
  width: 32px;
  height: 32px;
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  color: var(--color-text-maxcontrast);
  transition: all 0.2s;
  padding: 0;

  &:hover {
    color: var(--color-primary-element);
    border-color: var(--color-primary-element);
  }

  &:focus-visible {
    outline: 2px solid var(--color-primary-element);
    outline-offset: 2px;
  }

  &.speaking {
    color: var(--color-primary-element);
    border-color: var(--color-primary-element);
    background: var(--color-primary-element-light);
    animation: tts-pulse 1.5s ease-in-out infinite;
  }
}

:global {
  @keyframes tts-pulse {
    0%, 100% { opacity: 1; }
    50% { opacity: 0.5; }
  }
}

.textarea-wrapper {
  width: 100%;
}

.nc-textarea {
  width: 100%;
  min-height: 100px;
  padding: 12px;
  border: 2px solid var(--color-border-maxcontrast);
  border-radius: var(--border-radius-large);
  background-color: var(--color-main-background);
  font-family: inherit;
  font-size: 14px;
  line-height: 1.5;
  resize: vertical;
  box-sizing: border-box;

  &:focus {
    border-color: var(--color-primary-element);
    outline: none;
  }

  &:hover:not(:focus) {
    border-color: var(--color-primary-element-light);
  }

  &.has-error {
    border-color: var(--color-error);
  }
}

.validation-error {
  margin-top: 4px;
  padding: 6px 10px;
  // --color-error is a pale surface since NC 32; white on it was 1.18:1 (#165).
  background: var(--color-error);
  color: var(--color-error-text);
  border-radius: var(--border-radius);
  font-size: 13px;
}

.option-badge {
  margin-left: 8px;
  font-size: 0.85em;
  font-weight: 500;
  padding: 1px 8px;
  border-radius: 999px;
  background: var(--color-background-hover);
  color: var(--color-text-maxcontrast);

  &--full {
    background: #c0392b;
    color: #fff;
  }
}

.choice-options {
  display: flex;
  flex-direction: column;
  gap: 8px;

  :deep(.checkbox-radio-switch) {
    width: 100%;

    .checkbox-radio-switch__label {
      white-space: normal;
      word-wrap: break-word;
      overflow-wrap: break-word;
    }
  }

  :deep(.checkbox-radio-switch__content) {
    white-space: normal;
    word-wrap: break-word;
  }
}

.dropdown-select {
  display: block;
  width: 100%;
  max-width: 100%;
  height: auto;
  min-height: 48px;
  padding: 14px 12px;
  border: 2px solid var(--color-border-maxcontrast);
  border-radius: var(--border-radius-large);
  background-color: var(--color-main-background);
  color: var(--color-main-text);
  font-family: inherit;
  font-size: 14px;
  cursor: pointer;
  box-sizing: border-box;

  &:focus {
    border-color: var(--color-primary-element);
    outline: none;
  }

  &:hover:not(:focus) {
    border-color: var(--color-primary-element-light);
  }

  option {
    background-color: var(--color-main-background);
    color: var(--color-main-text);
  }
}

.scale-input {
  display: flex;
  align-items: center;
  gap: 12px;
  flex-wrap: wrap;

  .scale-label {
    font-size: 14px;
    color: var(--color-text-maxcontrast);
  }

  .scale-options {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
    justify-content: center;
  }

  .scale-option {
    width: 40px;
    height: 40px;
    border: 2px solid var(--color-border);
    border-radius: 50%;
    background: var(--color-main-background);
    cursor: pointer;
    font-size: 14px;
    font-weight: bold;
    transition: all 0.2s;

    &:hover {
      border-color: var(--color-primary);
    }

    &:focus-visible {
      outline: 2px solid var(--color-primary-element);
      outline-offset: 2px;
    }

    &.selected {
      background: var(--color-primary);
      border-color: var(--color-primary);
      color: white;
    }
  }
}

@media (max-width: 480px) {
  .scale-input {
    flex-direction: column;
    align-items: stretch;

    .scale-label {
      text-align: center;
    }

    .scale-option {
      width: 36px;
      height: 36px;
      font-size: 13px;
    }
  }
}

.rating-input {
  display: flex;
  gap: 4px;

  .star-button {
    background: none;
    border: none;
    cursor: pointer;
    color: var(--color-border-maxcontrast);
    transition: color 0.2s;

    &:hover,
    &.filled {
      color: #ffc107;
    }

    // Amber alone measured 1.55:1 on a light card; the edge in the field border colour reaches 3:1 on any card.
    &.filled :deep(polygon) {
      stroke: var(--color-border-maxcontrast);
    }

    &:focus-visible {
      outline: 2px solid var(--color-primary-element);
      outline-offset: 2px;
      border-radius: 4px;
    }
  }
}

.file-input {
  .file-upload-zone {
    border: 2px dashed var(--color-border-dark);
    border-radius: var(--border-radius-large);
    padding: 24px;
    text-align: center;
    cursor: pointer;
    transition: all 0.2s ease;
    background: var(--color-background-hover);

    &:hover {
      border-color: var(--color-primary-element);
      background: var(--color-primary-element-light);
    }

    &:focus-visible {
      outline: 2px solid var(--color-primary-element);
      outline-offset: 2px;
    }

    &.drag-over {
      border-color: var(--color-primary-element);
      background: var(--color-primary-element-light);
      border-style: solid;
    }

    &.has-files {
      padding: 16px;
      text-align: left;
    }
  }

  .upload-prompt {
    color: var(--color-text-maxcontrast);

    svg {
      margin-bottom: 12px;
      color: var(--color-primary-element);
    }

    p {
      margin: 0 0 8px;
      font-size: 15px;
      font-weight: 500;
      color: var(--color-main-text);
    }

    small {
      font-size: 13px;
    }
  }

  .uploaded-files {
    .file-item {
      display: flex;
      align-items: center;
      gap: 10px;
      padding: 10px 12px;
      background: var(--color-main-background);
      border: 1px solid var(--color-border);
      border-radius: var(--border-radius);
      margin-bottom: 8px;

      svg {
        flex-shrink: 0;
        color: var(--color-primary-element);
      }

      .file-name {
        flex: 1;
        font-size: 14px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
      }

      .file-size {
        font-size: 12px;
        color: var(--color-text-maxcontrast);
        flex-shrink: 0;
      }

      .remove-file {
        background: none;
        border: none;
        font-size: 18px;
        cursor: pointer;
        color: var(--color-text-maxcontrast);
        padding: 0 4px;
        line-height: 1;

        &:hover {
          color: var(--color-text-error);
        }
      }
    }

    .add-more-btn {
      background: none;
      border: 1px dashed var(--color-border);
      border-radius: var(--border-radius);
      padding: 8px 16px;
      cursor: pointer;
      color: var(--color-primary-element);
      font-size: 14px;
      width: 100%;

      &:hover {
        background: var(--color-background-hover);
        border-color: var(--color-primary-element);
      }
    }
  }

  .file-error {
    margin-top: 8px;
    padding: 8px 12px;
    background: var(--color-error);
    color: var(--color-error-text);
    border-radius: var(--border-radius);
    font-size: 13px;
  }
}

.matrix-input {
  overflow-x: auto;

  .matrix-table {
    width: 100%;
    border-collapse: collapse;

    th, td {
      padding: 10px;
      text-align: center;
      border: 1px solid var(--color-border);
    }

    th {
      background: var(--color-background-hover);
      font-weight: 600;
    }

    .row-label {
      text-align: left;
      font-weight: 500;
    }

    .matrix-cell {
      padding: 5px;
    }
  }
}
</style>
