<template>
  <div class="block-button" :class="alignmentClass">
    <a
      :href="buttonUrl"
      class="button-link"
      :class="{ 'edit-mode': editMode }"
      :style="buttonStyle"
      :target="block.settings.newTab ? '_blank' : '_self'"
      rel="noopener noreferrer"
    >
      {{ block.settings.text || t('formvox', 'Button') }}
    </a>
  </div>
</template>

<script>
import { computed } from 'vue';
import { t } from '@/utils/l10n';
import { contrastBetween, isHexColour, readableText, textOnFill } from '@/utils/contrast';

// Below this the fill and the page look the same colour.
const MELTS_INTO = 1.5;

// Ensure URL has a protocol
const normalizeUrl = (url) => {
  if (!url) return '#';
  // Already has protocol
  if (url.startsWith('http://') || url.startsWith('https://') || url.startsWith('mailto:') || url.startsWith('tel:')) {
    return url;
  }
  // Add https:// by default
  return `https://${url}`;
};

export default {
  name: 'ButtonBlock',
  props: {
    block: { type: Object, required: true },
    editMode: { type: Boolean, default: false },
    globalStyles: { type: Object, default: () => ({}) },
  },
  setup(props) {
    const alignmentClass = computed(() => `align-${props.block.alignment || 'center'}`);

    const buttonUrl = computed(() => {
      if (props.editMode) return undefined;
      return normalizeUrl(props.block.settings.url);
    });

    // Without a colour of its own the button takes the accent, the theme's when branding sets none; its text always reads.
    const buttonStyle = computed(() => {
      const own = (colour) => (!props.globalStyles.plain && isHexColour(colour) ? colour : null);
      const ownFill = own(props.block.settings.backgroundColor) || own(props.globalStyles.primaryColor);
      const fill = ownFill || (isHexColour(props.globalStyles.themeAccent) ? props.globalStyles.themeAccent : null);
      const chosenText = own(props.block.settings.textColor);
      const bgColor = ownFill || 'var(--color-primary-element)';
      let textColor = 'var(--color-primary-element-text)';
      if (ownFill || (chosenText && fill)) {
        textColor = textOnFill(fill, chosenText);
      } else if (chosenText) {
        textColor = chosenText;
      }
      // A fill that all but matches the page gets an edge in the page's text colour, so the button still shows.
      const page = props.globalStyles.page;
      const melts = fill && isHexColour(page) && contrastBetween(fill, page) < MELTS_INTO;
      return {
        backgroundColor: bgColor,
        color: textColor,
        borderColor: melts ? readableText(page) : bgColor,
      };
    });

    return { alignmentClass, buttonUrl, buttonStyle, t };
  },
};
</script>

<style scoped lang="scss">
.block-button {
  padding: 12px 0;

  &.align-left { text-align: left; }
  &.align-center { text-align: center; }
  &.align-right { text-align: right; }

  .button-link {
    display: inline-block;
    padding: 10px 24px;
    border-radius: var(--border-radius-large);
    font-weight: 500;
    text-decoration: none;
    border: 2px solid;
    transition: opacity 0.2s;

    &:hover {
      opacity: 0.9;
    }

    // The browser's own ring can all but vanish on a page in the accent's colour; the page text always reads there.
    &:focus-visible {
      outline: 2px solid var(--color-main-text);
      outline-offset: 2px;
    }

    &.edit-mode {
      cursor: default;
      pointer-events: none;
    }
  }
}
</style>
