import { createApp } from 'vue';
import { translate, translatePlural } from '@nextcloud/l10n';
import '@nextcloud/dialogs/style.css';
import './styles/menus.css';
import Respond from './views/Respond.vue';
import { loadState } from '@nextcloud/initial-state';

const token = loadState('formvox', 'token');
const fileId = loadState('formvox', 'fileId');
const form = loadState('formvox', 'form');
const branding = loadState('formvox', 'branding');
// Only for a signed-in respondent of a form that sends confirmations: where theirs goes.
const respondent = loadState('formvox', 'respondent', null);
// Only for a signed-in visitor: whose draft this browser keeps.
const draftOwner = loadState('formvox', 'draftOwner', '');
// Only after the link password: the proof that submit and upload send back.
const passwordToken = loadState('formvox', 'passwordToken', '');

const app = createApp(Respond, {
  token,
  fileId,
  form,
  branding,
  respondent,
  draftOwner,
  passwordToken,
});

// Make translation functions globally available. Call sites pass the app id
// first, because that is the only form the Nextcloud
// Transifex extractor can see.
app.config.globalProperties.t = translate;
app.config.globalProperties.n = translatePlural;

app.mount('#formvox-public');
