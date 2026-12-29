<template>
  <div class="move-buttons">
    <NcButton
      ref="upButton"
      variant="tertiary"
      :disabled="!canMoveUp"
      :aria-label="moveUpLabel"
      :title="moveUpLabel"
      @click="move('up')"
    >
      <template #icon>
        <ArrowUpIcon :size="20" />
      </template>
    </NcButton>
    <NcButton
      ref="downButton"
      variant="tertiary"
      :disabled="!canMoveDown"
      :aria-label="moveDownLabel"
      :title="moveDownLabel"
      @click="move('down')"
    >
      <template #icon>
        <ArrowDownIcon :size="20" />
      </template>
    </NcButton>
  </div>
</template>

<script>
import { ref, nextTick } from 'vue';
import { NcButton } from '@nextcloud/vue';
import { t } from '@/utils/l10n';
import ArrowUpIcon from 'vue-material-design-icons/ArrowUp.vue';
import ArrowDownIcon from 'vue-material-design-icons/ArrowDown.vue';

export default {
  name: 'MoveButtons',
  components: {
    NcButton,
    ArrowUpIcon,
    ArrowDownIcon,
  },
  props: {
    canMoveUp: {
      type: Boolean,
      default: false,
    },
    canMoveDown: {
      type: Boolean,
      default: false,
    },
  },
  emits: ['move'],
  setup(props, { emit }) {
    const upButton = ref(null);
    const downButton = ref(null);
    // TRANSLATORS: Button that moves a question, section or info block one place up in the form
    const moveUpLabel = t('formvox', 'Move up');
    // TRANSLATORS: Button that moves a question, section or info block one place down in the form
    const moveDownLabel = t('formvox', 'Move down');

    const move = async (direction) => {
      emit('move', direction);
      await nextTick();
      // The card moved in the page, which takes the focus off it: keep it here so the next press moves it again.
      const [same, other] = direction === 'up' ? [upButton, downButton] : [downButton, upButton];
      const again = direction === 'up' ? props.canMoveUp : props.canMoveDown;
      (again ? same : other).value?.$el?.focus?.();
    };

    return {
      upButton,
      downButton,
      moveUpLabel,
      moveDownLabel,
      move,
    };
  },
};
</script>

<style scoped lang="scss">
.move-buttons {
  display: flex;
  align-items: center;
  flex-shrink: 0;
  gap: 2px;
}
</style>
