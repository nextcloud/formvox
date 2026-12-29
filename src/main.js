import { createApp } from 'vue';
import { translate, translatePlural } from '@nextcloud/l10n';
import { loadState } from '@nextcloud/initial-state';
import '@nextcloud/dialogs/style.css';
import './styles/menus.css';
import App from './views/App.vue';

// Load initial state
let msFormsConfigured = false;
try {
  msFormsConfigured = loadState('formvox', 'msFormsConfigured', false);
} catch (e) {
  // State not available
}

const app = createApp(App, {
  msFormsConfigured,
});

// Make translation functions globally available. Call sites pass the app id
// first, because that is the only form the Nextcloud
// Transifex extractor can see.
app.config.globalProperties.t = translate;
app.config.globalProperties.n = translatePlural;

app.mount('#formvox-app');
// test trigger Mon Feb  2 11:55:35 CET 2026
// trigger e2e tests Mon Feb  2 12:04:52 CET 2026
