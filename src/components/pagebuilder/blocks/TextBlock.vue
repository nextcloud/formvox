<template>
  <div class="block-text" :class="alignmentClass">
    <p v-if="block.settings.content" :style="textStyle">{{ block.settings.content }}</p>
    <p v-else-if="editMode" class="placeholder">{{ t('formvox', 'Enter text …') }}</p>
  </div>
</template>

<script>
import { computed } from 'vue';
import { t } from '@/utils/l10n';
import { ownTextOn } from '@/utils/contrast';

export default {
  name: 'TextBlock',
  props: {
    block: { type: Object, required: true },
    editMode: { type: Boolean, default: false },
    globalStyles: { type: Object, default: () => ({}) },
  },
  setup(props) {
    const alignmentClass = computed(() => `align-${props.block.alignment || 'left'}`);

    // The owner's colour where it reads on the page, else a shade of it that does; none under high contrast.
    const textStyle = computed(() => {
      const color = props.globalStyles.plain ? null : ownTextOn(props.block.settings.color, props.globalStyles.page);
      return color ? { color } : {};
    });

    return { alignmentClass, textStyle, t };
  },
};
</script>

<style scoped lang="scss">
.block-text {
  padding: 8px 0;

  &.align-left { text-align: left; }
  &.align-center { text-align: center; }
  &.align-right { text-align: right; }

  p {
    margin: 0;
    line-height: 1.6;
    white-space: pre-line;
  }

  .placeholder {
    color: var(--color-text-maxcontrast);
    font-style: italic;
  }
}
</style>
