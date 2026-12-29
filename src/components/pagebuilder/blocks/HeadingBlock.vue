<template>
  <div class="block-heading" :class="alignmentClass">
    <template v-if="editMode">
      <component :is="headingTag" class="heading-preview" :style="headingStyle">
        {{ block.settings.text || t('formvox', 'Heading') }}
      </component>
    </template>
    <template v-else>
      <component :is="headingTag" :style="headingStyle">
        {{ block.settings.text }}
      </component>
    </template>
  </div>
</template>

<script>
import { computed } from 'vue';
import { t } from '@/utils/l10n';
import { ownTextOn } from '@/utils/contrast';

export default {
  name: 'HeadingBlock',
  props: {
    block: { type: Object, required: true },
    editMode: { type: Boolean, default: false },
    globalStyles: { type: Object, default: () => ({}) },
  },
  setup(props) {
    const alignmentClass = computed(() => `align-${props.block.alignment || 'center'}`);
    // Only a heading: the level used to become any tag the branding named (secu#8).
    const headingTag = computed(() => (['h1', 'h2', 'h3', 'h4', 'h5', 'h6'].includes(props.block.settings.level) ? props.block.settings.level : 'h1'));

    // The owner's colour where it reads on the page, else a shade of it that does; none under high contrast.
    const headingStyle = computed(() => {
      const color = props.globalStyles.plain ? null : ownTextOn(props.block.settings.color, props.globalStyles.page);
      return color ? { color } : {};
    });

    return { alignmentClass, headingTag, headingStyle, t };
  },
};
</script>

<style scoped lang="scss">
.block-heading {
  padding: 8px 0;

  &.align-left { text-align: left; }
  &.align-center { text-align: center; }
  &.align-right { text-align: right; }

  h1, h2, h3, h4, h5, h6 {
    margin: 0;
  }

  .heading-preview {
    color: var(--color-main-text);
  }
}
</style>
