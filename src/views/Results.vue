<template>
  <NcContent app-name="formvox">
    <NcAppContent>
      <div class="results-container">
        <div class="results-header">
          <h1>{{ form.title }}</h1>
          <p class="response-count">
            {{ n('formvox', '%n response', '%n responses', summary.responseCount) }}
          </p>
          <p v-if="loadingMore" class="response-count loading-more">
            {{ t('formvox', 'Loading more responses … {loaded} of {total}', { loaded: responses.length, total: summary.responseCount }) }}
          </p>

          <div class="header-actions">
            <NcButton @click="goToEditor">
              <template #icon>
                <EditIcon :size="20" />
              </template>
              <!-- TRANSLATORS: Verb: button -->
              {{ t('formvox', 'Edit form') }}
            </NcButton>

            <NcActions v-if="permissions.canDownload || permissions.editSettings">
              <NcActionButton v-if="permissions.canDownload" @click="exportCsv">
                <template #icon>
                  <CsvIcon :size="20" />
                </template>
                <!-- TRANSLATORS: Verb: button; CSV is a file format -->
                {{ t('formvox', 'Export CSV') }}
              </NcActionButton>
              <NcActionButton v-if="permissions.canDownload" @click="exportExcel">
                <template #icon>
                  <ExcelIcon :size="20" />
                </template>
                <!-- TRANSLATORS: Verb: button; Excel is a product name -->
                {{ t('formvox', 'Export Excel') }}
              </NcActionButton>
              <NcActionButton v-if="permissions.canDownload" @click="exportJson">
                <template #icon>
                  <JsonIcon :size="20" />
                </template>
                <!-- TRANSLATORS: Verb: button; JSON is a file format -->
                {{ t('formvox', 'Export JSON') }}
              </NcActionButton>
              <NcActionButton v-if="permissions.canDownload" @click="exportAllOdt">
                <template #icon>
                  <OdtIcon :size="20" />
                </template>
                <!-- TRANSLATORS: Verb: button; ODT is the OpenDocument text format -->
                {{ t('formvox', 'Export ODT') }}
              </NcActionButton>
              <NcActionButton v-if="permissions.canDownload && keepsPdf" @click="exportPdfs">
                <template #icon>
                  <PdfIcon :size="20" />
                </template>
                {{ t('formvox', 'Export PDFs (ZIP)') }}
              </NcActionButton>
              <NcActionButton v-if="permissions.editSettings" @click="showTemplateDialog = true">
                <template #icon>
                  <TemplateIcon :size="20" />
                </template>
                {{ t('formvox', 'ODT template …') }}
              </NcActionButton>
            </NcActions>
          </div>
        </div>

        <OdtTemplateDialog
          :show="showTemplateDialog"
          :file-id="fileId"
          :form="form"
          @close="showTemplateDialog = false"
          @template-changed="onTemplateChanged"
        />

        <div class="view-toggle">
          <NcButton
            :variant="view === 'summary' ? 'primary' : 'secondary'"
            @click="view = 'summary'"
          >
            <!-- TRANSLATORS: Noun: name of a tab -->
            {{ t('formvox', 'Summary') }}
          </NcButton>
          <NcButton
            :variant="view === 'responses' ? 'primary' : 'secondary'"
            @click="view = 'responses'"
          >
            <!-- TRANSLATORS: Name of a tab -->
            {{ t('formvox', 'Individual responses') }}
          </NcButton>
        </div>

        <div v-if="loading" class="loading">
          <NcLoadingIcon :size="64" />
        </div>

        <div v-else-if="view === 'summary'" class="summary-view">
          <div
            v-for="question in summary.questions"
            :key="question.id"
            class="question-summary"
          >
            <h3>{{ question.question }}</h3>

            <div v-if="isChoiceType(question.type)" class="chart-section">
              <div class="chart-toggle">
                <NcButton
                  :variant="getChartType(question.id) === 'bar' ? 'primary' : 'tertiary'"
                  @click="setChartType(question.id, 'bar')"
                >
                  <!-- TRANSLATORS: Chart type: bar chart; keep it short -->
                  {{ t('formvox', 'Bar') }}
                </NcButton>
                <NcButton
                  :variant="getChartType(question.id) === 'pie' ? 'primary' : 'tertiary'"
                  @click="setChartType(question.id, 'pie')"
                >
                  <!-- TRANSLATORS: Chart type: pie chart; keep it short -->
                  {{ t('formvox', 'Pie') }}
                </NcButton>
                <NcButton
                  :variant="getChartType(question.id) === 'doughnut' ? 'primary' : 'tertiary'"
                  @click="setChartType(question.id, 'doughnut')"
                >
                  <!-- TRANSLATORS: Chart type: doughnut chart; keep it short -->
                  {{ t('formvox', 'Doughnut') }}
                </NcButton>
              </div>

              <div class="chart-display">
                <BarChart
                  v-if="getChartType(question.id) === 'bar'"
                  :data="labelledAnswerCounts(question)"
                  :horizontal="true"
                />
                <PieChart
                  v-else-if="getChartType(question.id) === 'pie'"
                  :data="labelledAnswerCounts(question)"
                />
                <DoughnutChart
                  v-else-if="getChartType(question.id) === 'doughnut'"
                  :data="labelledAnswerCounts(question)"
                />
              </div>

              <div class="chart-legend">
                <div
                  v-for="(count, answer) in labelledAnswerCounts(question)"
                  :key="answer"
                  class="legend-item"
                >
                  <span class="legend-label">{{ answer }}</span>
                  <span class="legend-value">{{ count }} ({{ getPercentage(count, summary.responseCount) }}%)</span>
                </div>
              </div>
            </div>

            <div v-else-if="isNumericType(question.type)" class="numeric-stats">
              <div class="stat">
                <!-- TRANSLATORS: Noun: the mean of the numeric answers -->
                <span class="stat-label">{{ t('formvox', 'Average') }}</span>
                <span class="stat-value">{{ question.average }}</span>
              </div>
              <div class="stat">
                <!-- TRANSLATORS: Short for minimum; keep it short -->
                <span class="stat-label">{{ t('formvox', 'Min') }}</span>
                <span class="stat-value">{{ question.min }}</span>
              </div>
              <div class="stat">
                <!-- TRANSLATORS: Short for maximum; keep it short -->
                <span class="stat-label">{{ t('formvox', 'Max') }}</span>
                <span class="stat-value">{{ question.max }}</span>
              </div>
            </div>

            <div v-else-if="isMatrixType(question.type)" class="matrix-summary">
              <table class="matrix-results-table">
                <thead>
                  <tr>
                    <th></th>
                    <th
                      v-for="col in getMatrixColumns(question.id)"
                      :key="col.id"
                    >
                      {{ col.label }}
                    </th>
                  </tr>
                </thead>
                <tbody>
                  <tr
                    v-for="row in getMatrixRows(question.id)"
                    :key="row.id"
                  >
                    <td class="row-label">{{ row.label }}</td>
                    <td
                      v-for="col in getMatrixColumns(question.id)"
                      :key="col.id"
                      class="matrix-cell"
                    >
                      <span class="cell-count">{{ getMatrixCount(question.answerCounts, row.id, col.value) }}</span>
                      <span class="cell-percent">({{ getMatrixPercentage(question.answerCounts, row.id, col.value) }}%)</span>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>

            <div v-else-if="isTableType(question.type)" class="table-summary">
              <!-- TRANSLATORS: %n is the number of table rows in all responses together -->
              <p>{{ n('formvox', '%n row total across all responses', '%n rows total across all responses', question.answerCounts['[table]'] || 0) }}</p>
            </div>

            <div v-else-if="isFileType(question.type)" class="file-responses">
              <div class="file-header">
                <p class="file-count">
                  <!-- TRANSLATORS: %n is the number of uploaded files -->
                  {{ n('formvox', '%n file uploaded', '%n files uploaded', question.answerCounts['[file]'] || 0) }}
                </p>
                <NcButton
                  v-if="(question.answerCounts['[file]'] || 0) > 0"
                  variant="secondary"
                  @click="downloadAllUploads"
                >
                  <template #icon>
                    <DownloadIcon :size="20" />
                  </template>
                  <!-- TRANSLATORS: Verb: button -->
                  {{ t('formvox', 'Download all') }}
                </NcButton>
              </div>
              <div class="file-list">
                <div
                  v-for="file in getFilesForQuestion(question.id)"
                  :key="file.responseId + file.filename"
                  class="file-item"
                >
                  <a
                    :href="getFileDownloadUrl(file.responseId, file.filename)"
                    target="_blank"
                    class="file-link"
                  >
                    <FileIcon :size="16" />
                    {{ file.originalName || file.filename }}
                  </a>
                </div>
              </div>
            </div>

            <div v-else class="text-responses">
              <p class="text-count">
                <!-- TRANSLATORS: %n is the number of different answers -->
                {{ n('formvox', '%n unique answer', '%n unique answers', question.uniqueAnswers ?? Object.keys(question.answerCounts).length) }}
              </p>
            </div>
          </div>
        </div>

        <div v-else class="responses-view">
          <div class="pagination-controls">
            <div class="pagination-info">
              <!-- TRANSLATORS: {start} and {end} are row numbers, {total} the number of responses -->
              {{ t('formvox', 'Showing {start}-{end} of {total}', {
                start: (currentPage - 1) * pageSize + 1,
                end: Math.min(currentPage * pageSize, responses.length),
                total: responses.length
              }) }}
            </div>
            <div class="pagination-buttons">
              <NcButton
                variant="tertiary"
                :disabled="currentPage === 1"
                @click="currentPage = 1"
              >
                &laquo;
              </NcButton>
              <NcButton
                variant="tertiary"
                :disabled="currentPage === 1"
                @click="currentPage--"
              >
                &lsaquo;
              </NcButton>
              <span class="page-indicator">{{ currentPage }} / {{ totalPages }}</span>
              <NcButton
                variant="tertiary"
                :disabled="currentPage === totalPages"
                @click="currentPage++"
              >
                &rsaquo;
              </NcButton>
              <NcButton
                variant="tertiary"
                :disabled="currentPage === totalPages"
                @click="currentPage = totalPages"
              >
                &raquo;
              </NcButton>
            </div>
            <div class="page-size-selector">
              <!-- TRANSLATORS: Label of the number of rows per page -->
              <label>{{ t('formvox', 'Per page:') }}</label>
              <select v-model="pageSize" @change="currentPage = 1">
                <option :value="25">25</option>
                <option :value="50">50</option>
                <option :value="100">100</option>
                <option :value="250">250</option>
              </select>
            </div>
          </div>

          <table class="responses-table">
            <thead>
              <tr>
                <th class="actions-col"></th>
                <th>{{ t('formvox', 'Date') }}</th>
                <!-- TRANSLATORS: Column header: who answered -->
                <th>{{ t('formvox', 'Respondent') }}</th>
                <th v-for="question in answerableQuestions" :key="question.id">
                  {{ truncate(question.question, 30) }}
                </th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="response in paginatedResponses" :key="response.id">
                <td class="response-actions">
                  <NcButton
                    v-if="permissions.canDownload"
                    variant="tertiary"
                    :title="t('formvox', 'Export ODT')"
                    @click="exportResponseOdt(response)"
                  >
                    <template #icon>
                      <DownloadIcon :size="20" />
                    </template>
                  </NcButton>
                  <NcButton
                    v-if="permissions.canDownload && keepsPdf"
                    variant="tertiary"
                    :title="t('formvox', 'Download PDF')"
                    :aria-label="t('formvox', 'Download PDF')"
                    @click="downloadResponsePdf(response)"
                  >
                    <template #icon>
                      <FileIcon :size="20" />
                    </template>
                  </NcButton>
                  <NcButton
                    v-if="permissions.deleteResponses"
                    variant="error"
                    @click="deleteResponse(response.id)"
                  >
                    <template #icon>
                      <DeleteIcon :size="20" />
                    </template>
                  </NcButton>
                </td>
                <td>{{ formatDate(response.submitted_at) }}</td>
                <td>
                  <span :class="{ anonymous: respondentName(response, '') === '' }">
                    {{ respondentName(response, t('formvox', 'Anonymous')) }}
                  </span>
                </td>
                <td v-for="question in answerableQuestions" :key="question.id">
                  <template v-if="isFileAnswer(response.answers[question.id])">
                    <div class="file-answer">
                      <a
                        v-for="file in normalizeFileAnswer(response.answers[question.id])"
                        :key="file.filename"
                        :href="getFileDownloadUrl(file.responseId, file.filename)"
                        target="_blank"
                        class="file-link"
                      >
                        <FileIcon :size="16" />
                        {{ file.originalName || file.filename }}
                      </a>
                    </div>
                  </template>
                  <template v-else-if="isTableType(question.type) && Array.isArray(response.answers[question.id])">
                    <table class="inline-table">
                      <thead>
                        <tr>
                          <th v-for="col in question.columns" :key="col.id">{{ col.label }}</th>
                        </tr>
                      </thead>
                      <tbody>
                        <tr v-for="(row, ri) in response.answers[question.id]" :key="ri">
                          <td v-for="col in question.columns" :key="col.id">{{ row[col.id] || '-' }}</td>
                        </tr>
                      </tbody>
                    </table>
                  </template>
                  <template v-else>
                    {{ formatAnswer(response.answers[question.id], question) }}
                  </template>
                </td>
              </tr>
            </tbody>
          </table>

          <div v-if="totalPages > 1" class="pagination-controls bottom">
            <div class="pagination-buttons">
              <NcButton
                variant="tertiary"
                :disabled="currentPage === 1"
                @click="currentPage = 1"
              >
                &laquo;
              </NcButton>
              <NcButton
                variant="tertiary"
                :disabled="currentPage === 1"
                @click="currentPage--"
              >
                &lsaquo;
              </NcButton>
              <span class="page-indicator">{{ currentPage }} / {{ totalPages }}</span>
              <NcButton
                variant="tertiary"
                :disabled="currentPage === totalPages"
                @click="currentPage++"
              >
                &rsaquo;
              </NcButton>
              <NcButton
                variant="tertiary"
                :disabled="currentPage === totalPages"
                @click="currentPage = totalPages"
              >
                &raquo;
              </NcButton>
            </div>
          </div>
        </div>
      </div>
    </NcAppContent>
  </NcContent>
</template>

<script>
import { respondentName } from '../utils/respondent.js';
import { ref, computed, onMounted } from 'vue';
import {
  NcContent,
  NcAppContent,
  NcButton,
  NcActions,
  NcActionButton,
  NcLoadingIcon,
} from '@nextcloud/vue';
import { generateUrl } from '@nextcloud/router';
import { t, n } from '@/utils/l10n';
import axios from '@nextcloud/axios';
import { showError, showSuccess } from '@nextcloud/dialogs';
import { generateResponseOdt, generateAllResponsesZip, generateFromTemplate, generateAllFromTemplateZip, downloadFile } from '../utils/odt-export';
import OdtTemplateDialog from '../components/OdtTemplateDialog.vue';
import EditIcon from '../components/icons/EditIcon.vue';
import DeleteIcon from '../components/icons/DeleteIcon.vue';
import FileIcon from '../components/icons/FileIcon.vue';
import DownloadIcon from '../components/icons/DownloadIcon.vue';
// The ⋯ menu takes Material icons only: NcActionButton gives them, and only them, the width that lines its entries up.
import CsvIcon from 'vue-material-design-icons/FileDelimitedOutline.vue';
import ExcelIcon from 'vue-material-design-icons/FileExcelOutline.vue';
import JsonIcon from 'vue-material-design-icons/CodeJson.vue';
import OdtIcon from 'vue-material-design-icons/FileDocumentOutline.vue';
import PdfIcon from 'vue-material-design-icons/FilePdfBox.vue';
import TemplateIcon from 'vue-material-design-icons/FileCogOutline.vue';
import PieChart from '../components/charts/PieChart.vue';
import BarChart from '../components/charts/BarChart.vue';
import DoughnutChart from '../components/charts/DoughnutChart.vue';

export default {
  name: 'Results',
  components: {
    NcContent,
    NcAppContent,
    NcButton,
    NcActions,
    NcActionButton,
    NcLoadingIcon,
    EditIcon,
    DeleteIcon,
    FileIcon,
    DownloadIcon,
    CsvIcon,
    ExcelIcon,
    JsonIcon,
    OdtIcon,
    PdfIcon,
    TemplateIcon,
    PieChart,
    BarChart,
    DoughnutChart,
    OdtTemplateDialog,
  },
  props: {
    fileId: {
      type: Number,
      required: true,
    },
    form: {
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
  },
  setup(props) {
    const loading = ref(true);
    const view = ref('summary');
    const summary = ref({ responseCount: 0, questions: [] });
    const responses = ref([]);
    // Large forms load in pages: the first shows at once, the rest follows behind it.
    const PAGE = 2000;
    const loadingMore = ref(false);
    let allLoaded = Promise.resolve();
    const chartTypes = ref({}); // Store chart type per question
    const showTemplateDialog = ref(false);
    const hasOdtTemplate = ref(false);

    // Pagination
    const currentPage = ref(1);
    const pageSize = ref(50);

    const totalPages = computed(() => {
      return Math.max(1, Math.ceil(responses.value.length / pageSize.value));
    });

    const paginatedResponses = computed(() => {
      const start = (currentPage.value - 1) * pageSize.value;
      const end = start + pageSize.value;
      return responses.value.slice(start, end);
    });

    // Sections are UI grouping containers, not questions — skip them in the
    // results table so they don't show up as empty columns.
    const answerableQuestions = computed(() => {
      return (props.form.questions || []).filter(q => !['section', 'descriptor'].includes(q.type));
    });

    // A form that keeps no PDFs has none to download: the server refuses them too.
    const keepsPdf = computed(() => !!props.form.settings?.keepResponsePdf);

    const getChartType = (questionId) => {
      return chartTypes.value[questionId] || 'bar';
    };

    const setChartType = (questionId, type) => {
      chartTypes.value[questionId] = type;
    };

    const loadData = async () => {
      loading.value = true;
      try {
        const url = generateUrl('/apps/formvox/api/form/{fileId}/responses', { fileId: props.fileId });
        const response = await axios.get(url, { params: { limit: PAGE } });
        summary.value = response.data.summary;
        responses.value = response.data.responses;
        if (response.data.next) {
          allLoaded = loadRest(url, response.data.next);
        }
      } catch (error) {
        showError(t('formvox', 'Failed to load responses'));
        console.error(error);
      } finally {
        loading.value = false;
      }
    };

    const loadRest = async (url, next) => {
      loadingMore.value = true;
      try {
        let after = next;
        while (after) {
          const { data } = await axios.get(url, { params: { limit: PAGE, after } });
          responses.value = responses.value.concat(data.responses);
          after = data.next;
        }
      } catch (error) {
        showError(t('formvox', 'Failed to load responses'));
        console.error(error);
      } finally {
        loadingMore.value = false;
      }
    };

    const isChoiceType = (type) => {
      return ['choice', 'multiple', 'dropdown', 'consent'].includes(type);
    };

    const isNumericType = (type) => {
      return ['number', 'scale', 'rating'].includes(type);
    };

    const isMatrixType = (type) => {
      return type === 'matrix';
    };

    const isFileType = (type) => {
      return type === 'file';
    };

    const isTableType = (type) => {
      return type === 'table';
    };

    // Get all files for a specific question from all responses
    const getFilesForQuestion = (questionId) => {
      const files = [];
      for (const response of responses.value) {
        const answer = response.answers[questionId];
        if (answer) {
          const normalized = normalizeFileAnswer(answer);
          files.push(...normalized);
        }
      }
      return files;
    };

    // Check if answer is a file upload (has fileId and filename properties)
    const isFileAnswer = (answer) => {
      if (!answer) return false;
      if (Array.isArray(answer)) {
        return answer.length > 0 && answer[0]?.filename && answer[0]?.responseId;
      }
      return answer?.filename && answer?.responseId;
    };

    // Normalize file answer to always be an array
    const normalizeFileAnswer = (answer) => {
      if (!answer) return [];
      if (Array.isArray(answer)) return answer;
      return [answer];
    };

    // Generate download URL for uploaded file
    const getFileDownloadUrl = (responseId, filename) => {
      return generateUrl('/apps/formvox/api/form/{fileId}/uploads/{responseId}/{filename}', {
        fileId: props.fileId,
        responseId,
        filename,
      });
    };

    // Get matrix rows from form question definition
    const getMatrixRows = (questionId) => {
      const question = props.form.questions.find(q => q.id === questionId);
      return question?.rows || [];
    };

    // Get matrix columns from form question definition
    const getMatrixColumns = (questionId) => {
      const question = props.form.questions.find(q => q.id === questionId);
      return question?.columns || [];
    };

    // Get count for a specific row/column combination from answerCounts
    // answerCounts format is "row1:1": 123, "row1:2": 456, etc.
    const getMatrixCount = (answerCounts, rowId, colValue) => {
      const key = `${rowId}:${colValue}`;
      return answerCounts[key] || 0;
    };

    // Get percentage for a specific row/column combination
    const getMatrixPercentage = (answerCounts, rowId, colValue) => {
      const count = getMatrixCount(answerCounts, rowId, colValue);
      if (summary.value.responseCount === 0) return 0;
      return Math.round((count / summary.value.responseCount) * 100);
    };

    const getBarWidth = (count, total) => {
      if (total === 0) return '0%';
      return `${(count / total) * 100}%`;
    };

    const getPercentage = (count, total) => {
      if (total === 0) return 0;
      return Math.round((count / total) * 100);
    };

    const formatDate = (dateString) => {
      const date = new Date(dateString);
      return date.toLocaleString();
    };

    // Match a stored choice answer against an options[] array. Handles cases
    // where the answer was stored as the option value, the option id, or the
    // option label (older/imported forms can have any of these).
    const findOptionLabel = (options, storedValue) => {
      if (!options || storedValue === undefined || storedValue === null) return null;
      const opt = options.find(o => o.value === storedValue)
        || options.find(o => o.id === storedValue)
        || options.find(o => o.label === storedValue);
      return opt ? opt.label : null;
    };

    // Re-key the raw answerCounts dictionary using human-readable labels for
    // choice/multiple/dropdown questions, so charts and tooltips don't show
    // internal ids like "opt3e4c1927".
    const labelledAnswerCounts = (question) => {
      const counts = question.answerCounts || {};
      // The index counts consent answers under the fixed keys Yes/No (#94).
      if (question.type === 'consent') {
        const consentLabels = { Yes: t('formvox', 'Yes'), No: t('formvox', 'No') };
        return Object.fromEntries(Object.entries(counts).map(([key, count]) => [consentLabels[key] || key, count]));
      }
      if (!question.options) return counts;
      const out = {};
      for (const [key, count] of Object.entries(counts)) {
        const label = findOptionLabel(question.options, key) || key;
        out[label] = (out[label] || 0) + count;
      }
      return out;
    };

    const formatAnswer = (answer, question = null) => {
      // Consent: show Yes/No instead of raw boolean (#94)
      if (question && question.type === 'consent') {
        // TRANSLATORS: Answer to a consent question, in results and exports
        if (answer === true) return t('formvox', 'Yes');
        // TRANSLATORS: Answer to a consent question, in results and exports
        if (answer === false) return t('formvox', 'No');
        // TRANSLATORS: Shown for a question without an answer
        return t('formvox', 'Not answered');
      }
      if (Array.isArray(answer)) {
        // For multiple choice, try to show labels instead of values
        if (question && question.options) {
          const labels = answer.map(val => findOptionLabel(question.options, val) || val);
          return labels.join(', ');
        }
        return answer.join(', ');
      }
      if (typeof answer === 'object' && answer !== null) {
        // Matrix type - show row labels with column labels
        if (question && question.type === 'matrix' && question.rows && question.columns) {
          const parts = [];
          for (const [rowId, colValue] of Object.entries(answer)) {
            const row = question.rows.find(r => r.id === rowId);
            const colLabel = findOptionLabel(question.columns, colValue) || colValue;
            const rowLabel = row ? row.label : rowId;
            parts.push(`${rowLabel}: ${colLabel}`);
          }
          return parts.join(', ');
        }
        return JSON.stringify(answer);
      }
      // For single choice, try to show label instead of value/id/label
      if (question && question.options && answer) {
        const label = findOptionLabel(question.options, answer);
        if (label) return label;
      }
      return answer || t('formvox', 'Not answered');
    };

    const truncate = (text, length) => {
      if (!text) return '';
      if (text.length <= length) return text;
      return text.substring(0, length) + '...';
    };

    const goToEditor = () => {
      window.location.href = generateUrl('/apps/formvox/edit/{fileId}', { fileId: props.fileId });
    };

    const exportCsv = () => {
      window.location.href = generateUrl('/apps/formvox/api/form/{fileId}/export/csv', { fileId: props.fileId });
    };

    const exportExcel = () => {
      window.location.href = generateUrl('/apps/formvox/api/form/{fileId}/export/xlsx', { fileId: props.fileId });
    };

    const exportJson = () => {
      window.location.href = generateUrl('/apps/formvox/api/form/{fileId}/export/json', { fileId: props.fileId });
    };

    // The document its confirmation email carried: made once and kept. Fetched here, so a PDF that cannot be made
    // says so in the app instead of leaving the page for a bare error.
    const downloadResponsePdf = async (response) => {
      try {
        const { data, headers } = await axios.get(
          generateUrl('/apps/formvox/api/form/{fileId}/responses/{responseId}/pdf', { fileId: props.fileId, responseId: response.id }),
          { responseType: 'blob' },
        );
        downloadFile(data, attachmentName(headers?.['content-disposition'], `${response.id}.pdf`), 'application/pdf');
      } catch (error) {
        showError(await refusalText(error, t('formvox', 'The PDF could not be made')));
        console.error(error);
      }
    };

    // The name the server gave the download.
    const attachmentName = (disposition, fallback) => {
      const encoded = /filename\*=UTF-8''([^;]+)/i.exec(disposition || '');
      if (encoded) {
        try {
          return decodeURIComponent(encoded[1]);
        } catch {
          // Not what it claims to be: the plain name below.
        }
      }
      const plain = /filename="?([^";]+)"?/i.exec(disposition || '');
      return plain ? plain[1] : fallback;
    };

    // What the server said when it refused the request as such (gone, not allowed); a failure of its own gets the
    // fallback. With a blob asked for, the reason arrives as one too.
    const refusalText = async (error, fallback) => {
      const status = error?.response?.status || 0;
      if (status < 400 || status >= 500) {
        return fallback;
      }
      try {
        const body = error.response.data;
        const text = body instanceof Blob ? await body.text() : (typeof body === 'string' ? body : JSON.stringify(body));
        const reason = JSON.parse(text)?.error;
        return typeof reason === 'string' && reason ? reason : fallback;
      } catch {
        return fallback;
      }
    };

    const exportPdfs = () => {
      if (responses.value.length === 0) {
        showError(t('formvox', 'No responses to export'));
        return;
      }
      window.location.href = generateUrl('/apps/formvox/api/form/{fileId}/export/pdf', { fileId: props.fileId });
    };

    const downloadAllUploads = () => {
      window.location.href = generateUrl('/apps/formvox/api/form/{fileId}/uploads', { fileId: props.fileId });
    };

    const exportAllOdt = async () => {
      await allLoaded;
      if (responses.value.length === 0) {
        showError(t('formvox', 'No responses to export'));
        return;
      }
      try {
        let zipBytes;
        const safeName = (props.form.title || 'form').replace(/[^a-zA-Z0-9_-]/g, '_');
        if (hasOdtTemplate.value) {
          const templateBytes = await fetchTemplateBytes();
          zipBytes = await generateAllFromTemplateZip(templateBytes, props.form, responses.value);
        } else {
          zipBytes = await generateAllResponsesZip(props.form, responses.value, props.fileId);
        }
        downloadFile(zipBytes, `${safeName}_responses.zip`, 'application/zip');
      } catch (error) {
        showError(t('formvox', 'Failed to export ODT'));
        console.error(error);
      }
    };

    const exportResponseOdt = async (response) => {
      try {
        let bytes;
        if (hasOdtTemplate.value) {
          const templateBytes = await fetchTemplateBytes();
          bytes = generateFromTemplate(templateBytes, props.form, response);
        } else {
          bytes = await generateResponseOdt(props.form, response, props.fileId);
        }
        const date = new Date(response.submitted_at).toISOString().split('T')[0];
        const safeName = (props.form.title || 'form').replace(/[^a-zA-Z0-9_-]/g, '_');
        downloadFile(bytes, `${safeName}_${date}_${response.id.substring(0, 8)}.odt`);
      } catch (error) {
        showError(t('formvox', 'Failed to export ODT'));
        console.error(error);
      }
    };

    const checkOdtTemplate = async () => {
      try {
        const response = await axios.get(
          generateUrl('/apps/formvox/api/form/{fileId}/odt-template/status', { fileId: props.fileId })
        );
        hasOdtTemplate.value = response.data.hasTemplate;
      } catch (error) {
        hasOdtTemplate.value = false;
      }
    };

    const onTemplateChanged = (exists) => {
      hasOdtTemplate.value = exists;
    };

    const fetchTemplateBytes = async () => {
      const response = await axios.get(
        generateUrl('/apps/formvox/api/form/{fileId}/odt-template', { fileId: props.fileId }),
        { responseType: 'arraybuffer' }
      );
      return response.data;
    };

    const exportAllFromTemplate = async () => {
      await allLoaded;
      if (responses.value.length === 0) {
        showError(t('formvox', 'No responses to export'));
        return;
      }
      try {
        const templateBytes = await fetchTemplateBytes();
        const zipBytes = await generateAllFromTemplateZip(templateBytes, props.form, responses.value);
        const safeName = (props.form.title || 'form').replace(/[^a-zA-Z0-9_-]/g, '_');
        downloadFile(zipBytes, `${safeName}_template_responses.zip`, 'application/zip');
      } catch (error) {
        showError(t('formvox', 'Failed to export ODT from template'));
        console.error(error);
      }
    };

    const deleteResponse = async (responseId) => {
      if (!confirm(t('formvox', 'Are you sure you want to delete this response?'))) {
        return;
      }

      try {
        await axios.delete(
          generateUrl('/apps/formvox/api/form/{fileId}/responses/{responseId}', {
            fileId: props.fileId,
            responseId,
          })
        );
        responses.value = responses.value.filter(r => r.id !== responseId);
        summary.value.responseCount--;
        showSuccess(t('formvox', 'Response deleted'));
      } catch (error) {
        showError(t('formvox', 'Failed to delete response'));
        console.error(error);
      }
    };

    onMounted(() => {
      loadData();
      checkOdtTemplate();
    });

    return {
      respondentName,
      loading,
      view,
      summary,
      responses,
      loadingMore,
      chartTypes,
      // Pagination
      currentPage,
      pageSize,
      totalPages,
      paginatedResponses,
      answerableQuestions,
      // Methods
      getChartType,
      setChartType,
      isChoiceType,
      isNumericType,
      isMatrixType,
      isFileType,
      isTableType,
      isFileAnswer,
      normalizeFileAnswer,
      getFileDownloadUrl,
      getFilesForQuestion,
      getMatrixRows,
      getMatrixColumns,
      getMatrixCount,
      getMatrixPercentage,
      getBarWidth,
      getPercentage,
      formatDate,
      formatAnswer,
      findOptionLabel,
      labelledAnswerCounts,
      truncate,
      goToEditor,
      exportCsv,
      exportExcel,
      exportJson,
      exportAllOdt,
      exportResponseOdt,
      exportAllFromTemplate,
      showTemplateDialog,
      hasOdtTemplate,
      onTemplateChanged,
      downloadAllUploads,
      downloadResponsePdf,
      exportPdfs,
      keepsPdf,
      deleteResponse,
      t,
      n,
    };
  },
};
</script>

<style scoped lang="scss">
.results-container {
  max-width: 1000px;
  margin: 0 auto;
  padding: 20px;
}

.results-header {
  margin-bottom: 30px;

  h1 {
    margin: 0 0 5px;
  }

  .response-count {
    color: var(--color-text-maxcontrast);
    margin: 0 0 20px;
  }

  .header-actions {
    display: flex;
    gap: 10px;
  }
}

.view-toggle {
  display: flex;
  gap: 10px;
  margin-bottom: 30px;
}

.loading {
  display: flex;
  justify-content: center;
  padding: 60px;
}

.question-summary {
  margin-bottom: 30px;
  padding: 20px;
  background: var(--color-background-hover);
  border-radius: var(--border-radius-large);

  h3 {
    margin: 0 0 20px;
    font-size: 18px;
  }
}

.chart-section {
  .chart-toggle {
    display: flex;
    gap: 8px;
    margin-bottom: 20px;
  }

  .chart-display {
    margin-bottom: 20px;
    min-height: 200px;
  }

  .chart-legend {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    padding-top: 15px;
    border-top: 1px solid var(--color-border);

    .legend-item {
      display: flex;
      gap: 8px;
      font-size: 14px;
    }

    .legend-label {
      font-weight: 500;
    }

    .legend-value {
      color: var(--color-text-maxcontrast);
    }
  }
}

.numeric-stats {
  display: flex;
  gap: 30px;

  .stat {
    text-align: center;

    .stat-label {
      display: block;
      font-size: 14px;
      color: var(--color-text-maxcontrast);
      margin-bottom: 5px;
    }

    .stat-value {
      display: block;
      font-size: 24px;
      font-weight: bold;
    }
  }
}

.matrix-summary {
  overflow-x: auto;

  .matrix-results-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 14px;

    th, td {
      padding: 10px 15px;
      text-align: center;
      border: 1px solid var(--color-border);
    }

    th {
      background: var(--color-background-dark);
      font-weight: 600;
    }

    .row-label {
      text-align: left;
      font-weight: 500;
      background: var(--color-background-dark);
    }

    .matrix-cell {
      .cell-count {
        font-weight: 600;
        display: block;
      }

      .cell-percent {
        font-size: 12px;
        color: var(--color-text-maxcontrast);
      }
    }
  }
}

.text-responses {
  .text-count {
    color: var(--color-text-maxcontrast);
    margin: 0;
  }
}

.file-responses {
  .file-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 15px;
    gap: 15px;
  }

  .file-count {
    color: var(--color-text-maxcontrast);
    margin: 0;
  }

  .file-list {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;

    .file-item {
      .file-link {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 8px 12px;
        background: var(--color-main-background);
        border: 1px solid var(--color-border);
        border-radius: var(--border-radius);
        color: var(--color-primary-element);
        text-decoration: none;
        font-size: 13px;
        transition: all 0.15s ease;

        &:hover {
          background: var(--color-primary-element-light);
          border-color: var(--color-primary-element);
        }

        svg {
          flex-shrink: 0;
        }
      }
    }
  }
}

.pagination-controls {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 15px 0;
  gap: 20px;
  flex-wrap: wrap;

  &.bottom {
    justify-content: center;
    border-top: 1px solid var(--color-border);
    margin-top: 20px;
  }

  .pagination-info {
    color: var(--color-text-maxcontrast);
    font-size: 14px;
  }

  .pagination-buttons {
    display: flex;
    align-items: center;
    gap: 5px;

    .page-indicator {
      padding: 0 15px;
      font-weight: 500;
    }
  }

  .page-size-selector {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 14px;

    label {
      color: var(--color-text-maxcontrast);
    }

    select {
      padding: 6px 10px;
      border: 1px solid var(--color-border);
      border-radius: var(--border-radius);
      background: var(--color-main-background);
      font-size: 14px;
    }
  }
}

.responses-table {
  width: 100%;
  border-collapse: collapse;

  th, td {
    padding: 12px;
    text-align: left;
    border-bottom: 1px solid var(--color-border);
  }

  th {
    font-weight: bold;
    background: var(--color-background-hover);
  }

  // Actions are the leading column so the download/delete buttons stay next
  // to the respondent name instead of scrolling off to the right on wide
  // forms (#121). Sticky-left keeps them in view during horizontal scroll.
  .actions-col,
  .response-actions {
    position: sticky;
    left: 0;
    z-index: 1;
    background: var(--color-main-background);
  }

  th.actions-col {
    background: var(--color-background-hover);
  }

  .response-actions {
    display: flex;
    gap: 4px;
    white-space: nowrap;
  }

  .anonymous {
    color: var(--color-text-maxcontrast);
    font-style: italic;
  }

  .file-answer {
    display: flex;
    flex-direction: column;
    gap: 4px;

    .file-link {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      color: var(--color-primary-element);
      text-decoration: none;
      font-size: 13px;

      &:hover {
        text-decoration: underline;
      }

      svg {
        flex-shrink: 0;
      }
    }
  }

  .inline-table {
    border-collapse: collapse;
    font-size: 12px;
    margin: 4px 0;

    th, td {
      padding: 3px 8px;
      border: 1px solid var(--color-border);
      text-align: left;
    }

    th {
      background: var(--color-background-hover);
      font-weight: 600;
    }
  }

  .table-summary {
    padding: 12px;
    color: var(--color-text-maxcontrast);
  }
}
</style>
