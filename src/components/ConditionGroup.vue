<template>
  <div class="condition-group" :class="{ nested: !isRoot }">
    <!-- Simple condition -->
    <div v-if="isSimpleCondition" class="simple-condition">
      <select v-model="localCondition.questionId" @change="onQuestionChange">
        <option v-for="q in questions" :key="q.id" :value="q.id">
          <!-- TRANSLATORS: Placeholder name of a question without text; {n} is its number, for example 3 -->
          {{ q.question || t('formvox', 'Question {n}', { n: questions.indexOf(q) + 1 }) }}
        </option>
      </select>

      <select v-model="localCondition.operator" @change="emitUpdate">
        <!-- TRANSLATORS: Comparison operator in a condition: the answer equals the value -->
        <option value="equals">{{ t('formvox', 'equals') }}</option>
        <option value="notEquals">{{ t('formvox', 'does not equal') }}</option>
        <!-- TRANSLATORS: Comparison operator in a condition: the answer contains the value -->
        <option value="contains">{{ t('formvox', 'contains') }}</option>
        <option value="notContains">{{ t('formvox', 'does not contain') }}</option>
        <!-- TRANSLATORS: Comparison operator in a condition: the question has no answer -->
        <option value="isEmpty">{{ t('formvox', 'is empty') }}</option>
        <option value="isNotEmpty">{{ t('formvox', 'is not empty') }}</option>
        <option value="greaterThan">{{ t('formvox', 'is greater than') }}</option>
        <option value="lessThan">{{ t('formvox', 'is less than') }}</option>
        <option value="in">{{ t('formvox', 'is one of') }}</option>
        <option value="notIn">{{ t('formvox', 'is not one of') }}</option>
      </select>

      <template v-if="needsValue">
        <select
          v-if="selectedQuestionOptions.length > 0"
          v-model="localCondition.value"
          @change="emitUpdate"
        >
          <!-- TRANSLATORS: First entry of a dropdown list, before a choice is made -->
          <option value="">{{ t('formvox', 'Select …') }}</option>
          <option v-for="opt in selectedQuestionOptions" :key="opt.value" :value="opt.value">
            {{ opt.label }}
          </option>
        </select>
        <NcDateTimePicker
          v-else-if="selectedQuestionType === 'date'"
          :model-value="localCondition.value ? new Date(localCondition.value) : null"
          type="date"
          :clearable="true"
          :placeholder="t('formvox', 'Value')"
          @update:model-value="onDateValue($event, 'date')"
        />
        <NcDateTimePicker
          v-else-if="selectedQuestionType === 'datetime'"
          :model-value="localCondition.value ? new Date(localCondition.value) : null"
          type="datetime"
          :clearable="true"
          :placeholder="t('formvox', 'Value')"
          @update:model-value="onDateValue($event, 'datetime')"
        />
        <input
          v-else-if="selectedQuestionType === 'time'"
          type="time"
          :value="localCondition.value"
          class="condition-time-input"
          @input="localCondition.value = $event.target.value; emitUpdate()"
        >
        <input
          v-else
          v-model="localCondition.value"
          type="text"
          :placeholder="t('formvox', 'Value')"
          @input="emitUpdate"
        >
      </template>

      <div class="condition-actions">
        <NcButton variant="tertiary" @click="convertToGroup('and')">
          <template #icon>
            <PlusIcon :size="16" />
          </template>
          <!-- TRANSLATORS: Button that adds a second condition; both must match (logical AND) -->
          {{ t('formvox', 'AND') }}
        </NcButton>
        <NcButton variant="tertiary" @click="convertToGroup('or')">
          <template #icon>
            <PlusIcon :size="16" />
          </template>
          <!-- TRANSLATORS: Button that adds a second condition; either may match (logical OR) -->
          {{ t('formvox', 'OR') }}
        </NcButton>
        <NcButton variant="tertiary" @click="$emit('remove')">
          <template #icon>
            <DeleteIcon :size="16" />
          </template>
        </NcButton>
      </div>
    </div>

    <!-- Combined condition (AND/OR) -->
    <div v-else class="combined-condition">
      <div class="group-header">
        <select v-model="localCondition.operator" @change="emitUpdate">
          <option value="and">{{ t('formvox', 'ALL of the following') }}</option>
          <option value="or">{{ t('formvox', 'ANY of the following') }}</option>
        </select>
        <NcButton variant="tertiary" @click="$emit('remove')">
          <template #icon>
            <DeleteIcon :size="16" />
          </template>
        </NcButton>
      </div>

      <div class="conditions-list">
        <ConditionGroup
          v-for="(cond, index) in localCondition.conditions"
          :key="index"
          :condition="cond"
          :questions="questions"
          :is-root="false"
          @update="updateSubCondition(index, $event)"
          @remove="removeSubCondition(index)"
        />
      </div>

      <NcButton @click="addSubCondition">
        <template #icon>
          <PlusIcon :size="16" />
        </template>
        {{ t('formvox', 'Add condition') }}
      </NcButton>
    </div>
  </div>
</template>

<script>
import { t } from '@/utils/l10n';
import { ref, computed, watch } from 'vue';
import { NcButton, NcDateTimePicker } from '@nextcloud/vue';
import PlusIcon from './icons/PlusIcon.vue';
import DeleteIcon from './icons/DeleteIcon.vue';

export default {
  name: 'ConditionGroup',
  components: {
    NcButton,
    NcDateTimePicker,
    PlusIcon,
    DeleteIcon,
  },
  props: {
    condition: {
      type: Object,
      required: true,
    },
    questions: {
      type: Array,
      required: true,
    },
    isRoot: {
      type: Boolean,
      default: false,
    },
  },
  emits: ['update', 'remove'],
  setup(props, { emit }) {
    const localCondition = ref(JSON.parse(JSON.stringify(props.condition)));

    watch(() => props.condition, (newVal) => {
      localCondition.value = JSON.parse(JSON.stringify(newVal));
    }, { deep: true });

    const isSimpleCondition = computed(() => {
      return localCondition.value.questionId !== undefined;
    });

    const needsValue = computed(() => {
      const op = localCondition.value.operator;
      return !['isEmpty', 'isNotEmpty'].includes(op);
    });

    const selectedQuestion = computed(() => {
      return props.questions.find(q => q.id === localCondition.value.questionId);
    });

    const selectedQuestionOptions = computed(() => {
      if (!selectedQuestion.value || !selectedQuestion.value.options) {
        return [];
      }
      return selectedQuestion.value.options;
    });

    const selectedQuestionType = computed(() => {
      return selectedQuestion.value?.type || 'text';
    });

    const onDateValue = (date, type) => {
      if (!date) {
        localCondition.value.value = '';
      } else if (type === 'datetime') {
        localCondition.value.value = date.toISOString();
      } else {
        localCondition.value.value = date.toISOString().split('T')[0];
      }
      emitUpdate();
    };

    const emitUpdate = () => {
      emit('update', { ...localCondition.value });
    };

    const onQuestionChange = () => {
      localCondition.value.value = '';
      emitUpdate();
    };

    const convertToGroup = (operator) => {
      const currentCondition = { ...localCondition.value };
      localCondition.value = {
        operator,
        conditions: [
          currentCondition,
          {
            questionId: props.questions[0]?.id || '',
            operator: 'equals',
            value: '',
          },
        ],
      };
      emitUpdate();
    };

    const addSubCondition = () => {
      localCondition.value.conditions.push({
        questionId: props.questions[0]?.id || '',
        operator: 'equals',
        value: '',
      });
      emitUpdate();
    };

    const updateSubCondition = (index, newCondition) => {
      localCondition.value.conditions[index] = newCondition;
      emitUpdate();
    };

    const removeSubCondition = (index) => {
      localCondition.value.conditions.splice(index, 1);

      // If only one condition left, simplify to simple condition
      if (localCondition.value.conditions.length === 1) {
        localCondition.value = localCondition.value.conditions[0];
      }

      emitUpdate();
    };

    return {
      localCondition,
      isSimpleCondition,
      needsValue,
      selectedQuestionOptions,
      selectedQuestionType,
      onDateValue,
      emitUpdate,
      onQuestionChange,
      convertToGroup,
      addSubCondition,
      updateSubCondition,
      removeSubCondition,
      t,
    };
  },
};
</script>

<style scoped lang="scss">
.condition-group {
  &.nested {
    margin-left: 20px;
    padding-left: 20px;
    border-left: 2px solid var(--color-border);
  }
}

.simple-condition {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
  padding: 10px;
  background: var(--color-background-hover);
  border-radius: var(--border-radius);
  margin-bottom: 10px;

  select, input {
    padding: 6px 12px;
    border: 1px solid var(--color-border);
    border-radius: var(--border-radius);
    background: var(--color-main-background);
  }

  :deep(.mx-datepicker) {
    min-width: 200px;
  }

  .condition-actions {
    margin-left: auto;
    display: flex;
    gap: 4px;
  }
}

.combined-condition {
  .group-header {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 10px;

    select {
      padding: 6px 12px;
      border: 1px solid var(--color-border);
      border-radius: var(--border-radius);
      background: var(--color-main-background);
      font-weight: bold;
    }
  }

  .conditions-list {
    margin-bottom: 10px;
  }
}
</style>
