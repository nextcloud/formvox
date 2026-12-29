<template>
  <NcModal @close="$emit('close')">
    <div class="share-dialog">
      <!-- TRANSLATORS: Heading of the share dialog -->
      <h2>{{ t('formvox', 'Share form') }}</h2>

      <p class="share-description">
        {{ t('formvox', 'Share this form with others to collect responses.') }}
      </p>
      <p v-if="!canEditSettings" class="share-readonly-note">
        {{ t('formvox', 'You have read-only access to this form. Contact the owner to request edit permissions.') }}
      </p>

      <div class="share-link-section">
        <!-- TRANSLATORS: Heading: the public link people use to fill in the form -->
        <h3 :id="ids.linkHeading">{{ t('formvox', 'Response link') }}</h3>

        <div v-if="shareLink" class="share-link-display">
          <input
            ref="linkInput"
            type="text"
            :value="shareLink"
            readonly
            class="link-input"
            :aria-labelledby="ids.linkHeading"
          >
          <!-- TRANSLATORS: Accessible name of the Copy button next to the response link; keep the word you use for "Copy" -->
          <NcButton :aria-label="!copied ? t('formvox', 'Copy link') : t('formvox', 'Copied!')" @click="copyLink">
            <template #icon>
              <CopyIcon :size="20" />
            </template>
            {{ copied ? t('formvox', 'Copied!') : t('formvox', 'Copy') }}
          </NcButton>
        </div>

        <!-- QR Code -->
        <div v-if="shareLink" class="qr-code-section">
          <canvas ref="qrCanvas" class="qr-canvas" />
          <NcButton variant="tertiary" @click="downloadQr">
            <template #icon>
              <DownloadIcon :size="20" />
            </template>
            {{ t('formvox', 'Download QR code') }}
          </NcButton>
        </div>

        <div v-else class="create-link">
          <p v-if="canShare">{{ t('formvox', 'No link yet. Create one to start collecting responses.') }}</p>
          <p v-else>{{ t('formvox', 'You do not have permission to create a response link.') }}</p>
          <NcButton variant="primary" :disabled="creatingLink || !canShare" @click="createShareLink">
            {{ creatingLink ? t('formvox', 'Creating …') : t('formvox', 'Create response link') }}
          </NcButton>
        </div>
      </div>

      <!-- Response Settings Section (always visible) -->
      <div v-if="shareLink" class="settings-section">
        <h3>
          <CogIcon :size="18" />
          <!-- TRANSLATORS: Heading -->
          {{ t('formvox', 'Response settings') }}
        </h3>
        <fieldset class="section-content" :disabled="!canEditSettings">
          <NcCheckboxRadioSwitch
            :model-value="responseSettings.allowAnonymous"
            @update:model-value="updateResponseSetting('anonymous', $event)"
          >
            <!-- TRANSLATORS: Switch: do not record who answered -->
            {{ t('formvox', 'Collect anonymously') }}
          </NcCheckboxRadioSwitch>

          <NcCheckboxRadioSwitch
            :model-value="responseSettings.allowMultiple"
            @update:model-value="updateResponseSetting('allow_multiple', $event)"
          >
            {{ t('formvox', 'Allow multiple submissions') }}
          </NcCheckboxRadioSwitch>
          <p v-if="responseSettings.allowAnonymous && !responseSettings.allowMultiple && !responseSettings.requireLogin && !restricted" class="hint">
            <!-- TRANSLATORS: Hint under "Allow multiple submissions" when it is off on an anonymous form without login; "Require login to respond" is the switch below it -->
            {{ t('formvox', 'Without login, only the browser remembers that it answered, and the respondent can still send another answer. For one answer per person, turn on Require login to respond.') }}
          </p>

          <NcCheckboxRadioSwitch
            :model-value="responseSettings.requireLogin || !responseSettings.allowAnonymous"
            :disabled="!responseSettings.allowAnonymous"
            @update:model-value="updateResponseSetting('require_login', $event)"
          >
            {{ t('formvox', 'Require login to respond') }}
          </NcCheckboxRadioSwitch>
          <p v-if="!responseSettings.allowAnonymous" class="hint">
            {{ t('formvox', 'Responses carry the respondent\'s name, so respondents always sign in.') }}
          </p>
          <p v-else-if="!responseSettings.allowMultiple && (responseSettings.requireLogin || restricted)" class="hint">
            <!-- TRANSLATORS: Hint under "Require login to respond" on an anonymous form that takes one answer each and where respondents sign in -->
            {{ t('formvox', 'One answer per account. Who gave which answer stays anonymous.') }}
          </p>

          <!-- Confirmation email to respondent (#103) -->
          <NcCheckboxRadioSwitch
            :model-value="responseSettings.sendConfirmationEmail"
            @update:model-value="toggleConfirmationEmail"
          >
            {{ t('formvox', 'Email confirmation to respondent') }}
          </NcCheckboxRadioSwitch>
          <div v-if="responseSettings.sendConfirmationEmail" class="confirmation-email-fields">
            <small class="hint">
              {{ t('formvox', 'An email question is added to your form automatically.') }}
              <template v-if="confirmsAtAccount">{{ t('formvox', 'Signed-in respondents receive it at their account\'s e-mail address. Others receive it at the address they enter in the question marked as their e-mail.') }}</template>
              <!-- TRANSLATORS: Hint under "Email confirmation to respondent" on a form that collects anonymously; "it" is the email question just added -->
              <template v-else>{{ t('formvox', 'Respondents receive the confirmation at the address they enter in it; if they leave it empty, none is sent.') }}</template>
            </small>
            <NcTextField
              :model-value="responseSettings.confirmationEmailSubject"
              :label="t('formvox', 'Subject (optional, default uses form title)')"
              @update:model-value="updateResponseSetting('confirmationEmailSubject', $event)"
            />
            <NcTextArea
              :model-value="responseSettings.confirmationEmailBody"
              :label="t('formvox', 'Body (optional, default thanks the respondent)')"
              :rows="3"
              @update:model-value="updateResponseSetting('confirmationEmailBody', $event)"
            />
            <NcCheckboxRadioSwitch
              :model-value="responseSettings.confirmationEmailPdf"
              :disabled="!responseSettings.keepResponsePdf"
              @update:model-value="updateResponseSetting('confirmationEmailPdf', !!$event)"
            >
              {{ t('formvox', 'Attach a PDF of the response') }}
            </NcCheckboxRadioSwitch>
            <small v-if="!responseSettings.keepResponsePdf" class="hint">
              <!-- TRANSLATORS: Hint under the disabled "Attach a PDF of the response" option; "Keep a PDF of every response" is the switch below it -->
              {{ t('formvox', 'To attach it, first turn on "Keep a PDF of every response" below.') }}
            </small>
            <small v-else-if="responseSettings.confirmationEmailPdf && confirmsAtAccount" class="hint">{{ t('formvox', 'Sent to signed-in respondents at their account\'s e-mail address. Anonymous respondents get it only where the administrator allows it.') }}</small>
            <small v-else-if="responseSettings.confirmationEmailPdf" class="hint">
              <!-- TRANSLATORS: Hint under "Attach a PDF of the response" on a form that collects anonymously -->
              {{ t('formvox', 'Sent only where the administrator allows it, or when a signed-in respondent enters their own account\'s address.') }}
            </small>
          </div>

          <NcCheckboxRadioSwitch
            :model-value="responseSettings.keepResponsePdf"
            @update:model-value="updateResponseSetting('keepResponsePdf', !!$event)"
          >
            <!-- TRANSLATORS: Switch: the form keeps a PDF of each response, for downloads, the API, webhooks and the confirmation email -->
            {{ t('formvox', 'Keep a PDF of every response') }}
          </NcCheckboxRadioSwitch>
          <p v-if="responseSettings.keepResponsePdf" class="hint">
            <!-- TRANSLATORS: Hint under the switch "Keep a PDF of every response" when it is on -->
            {{ t('formvox', 'Made right after each submission, with the questions as the respondent saw them.') }}
          </p>
          <p v-else class="hint">
            <!-- TRANSLATORS: Hint under the switch "Keep a PDF of every response" when it is off -->
            {{ t('formvox', 'Off, no PDF is made for this form: not for the API, webhooks or the confirmation email.') }}
          </p>

          <div class="notify-recipients">
            <span :id="ids.notifyLabel" class="section-label focus-anchor" tabindex="-1" @click="dropCaret">{{ t('formvox', 'Notify on new responses') }}</span>
            <div class="chips" role="list" :aria-labelledby="ids.notifyLabel" tabindex="-1">
              <div
                v-for="r in notifyRecipients"
                :key="r.type + '-' + r.id"
                class="chip"
                :class="{ 'chip--inactive': isCreatorChip(r) && creatorWarning }"
                role="listitem"
              >
                <AccountIcon v-if="r.type === 'user'" :size="14" />
                <AccountGroupIcon v-else :size="14" />
                <span>{{ recipientLabel(r) }}</span>
                <button
                  type="button"
                  class="remove-btn"
                  :aria-label="removeLabel(recipientLabel(r))"
                  @pointerdown="notePointer"
                  @click="removeKeepingFocus($event, () => removeNotifyRecipient(r))"
                >×</button>
              </div>
            </div>
            <p v-if="creatorWarning && notifyRecipients.some(isCreatorChip)" class="hint creator-warning">
              {{ creatorWarning }} {{ t('formvox', 'Add someone below who should receive them.') }}
            </p>
            <div v-if="canEditSettings" class="search-field">
              <NcTextField
                v-model="notifySearchTerm"
                :label="t('formvox', 'Search accounts and groups')"
                :placeholder="t('formvox', 'Type to search …')"
                role="combobox"
                aria-autocomplete="list"
                autocomplete="off"
                :aria-expanded="notifyCombo.expanded ? 'true' : 'false'"
                :aria-controls="notifyCombo.expanded ? notifyCombo.listboxId : undefined"
                :aria-activedescendant="notifyCombo.activeId"
                :aria-describedby="ids.notifyLabel"
                @input="searchNotifySharees"
                @keydown="notifyCombo.onKeydown"
                @focus="notifyCombo.onFocus"
                @blur="notifyCombo.onBlur"
              />
            </div>
            <div
              v-if="notifyCombo.expanded"
              :id="notifyCombo.listboxId"
              class="search-results"
              role="listbox"
              :aria-label="t('formvox', 'Search accounts and groups')"
              tabindex="-1"
              @mousedown.prevent
            >
              <div v-if="notifySearchResults.users.length" role="group" :aria-label="t('formvox', 'Accounts')">
                <div
                  v-for="(user, i) in notifySearchResults.users"
                  :id="notifyCombo.optionId(i)"
                  :key="'notify-user-' + user.id"
                  class="result-item"
                  :class="{ 'result-item--active': notifyCombo.active === i }"
                  role="option"
                  :aria-selected="notifyCombo.active === i ? 'true' : 'false'"
                  @click="addNotifyRecipient({ type: 'user', id: user.id, displayName: user.displayName })"
                >
                  <AccountIcon :size="16" />
                  <span>{{ user.displayName }}</span>
                </div>
              </div>
              <div v-if="notifySearchResults.groups.length" role="group" :aria-label="t('formvox', 'Groups')">
                <div
                  v-for="(group, i) in notifySearchResults.groups"
                  :id="notifyCombo.optionId(notifySearchResults.users.length + i)"
                  :key="'notify-group-' + group.id"
                  class="result-item"
                  :class="{ 'result-item--active': notifyCombo.active === notifySearchResults.users.length + i }"
                  role="option"
                  :aria-selected="notifyCombo.active === notifySearchResults.users.length + i ? 'true' : 'false'"
                  @click="addNotifyRecipient({ type: 'group', id: group.id, displayName: group.displayName })"
                >
                  <AccountGroupIcon :size="16" />
                  <span>{{ group.displayName }}</span>
                </div>
              </div>
            </div>
          </div>

          <NcCheckboxRadioSwitch
            :model-value="responseSettings.limitResponses"
            @update:model-value="toggleResponseLimit"
          >
            {{ t('formvox', 'Limit total responses') }}
          </NcCheckboxRadioSwitch>

          <div v-if="responseSettings.limitResponses" class="response-limit-settings">
            <div class="limit-input-row">
              <!-- TRANSLATORS: Label of the response limit -->
              <label :for="ids.maxResponses">{{ t('formvox', 'Maximum responses:') }}</label>
              <input
                :id="ids.maxResponses"
                type="number"
                v-model.number="responseSettings.maxResponses"
                min="1"
                max="100000"
                class="limit-input"
                @change="saveResponseLimit"
              >
            </div>
            <div class="limit-input-row">
              <label :for="ids.limitMessage">{{ t('formvox', 'Message when full:') }}</label>
              <NcTextField
                :id="ids.limitMessage"
                v-model="responseSettings.limitMessage"
                label-outside
                :placeholder="t('formvox', 'This form has reached its response limit')"
                @update:model-value="saveResponseLimit"
              />
            </div>
            <p v-if="responseCount > 0" class="limit-status">
              <!-- TRANSLATORS: {current} is the number of responses so far, {max} the limit -->
              {{ t('formvox', 'Current responses: {current} / {max}', { current: responseCount, max: responseSettings.maxResponses }) }}
            </p>
          </div>
        </fieldset>
      </div>

      <!-- Link Settings Section (always visible) -->
      <div v-if="shareLink" class="settings-section">
        <h3>
          <LinkIcon :size="18" />
          <!-- TRANSLATORS: Heading of the settings of the public link -->
          {{ t('formvox', 'Link settings') }}
        </h3>
        <div class="section-content">
          <fieldset :disabled="!canShare">
          <NcCheckboxRadioSwitch
            :model-value="linkSettings.passwordProtected"
            :disabled="passwordEnforced && linkSettings.passwordProtected"
            @update:model-value="togglePassword"
          >
            <!-- TRANSLATORS: Switch: require a password for the public link -->
            {{ t('formvox', 'Password protect') }}
          </NcCheckboxRadioSwitch>
          <p v-if="passwordEnforced" class="hint">
            {{ t('formvox', 'A password is required for public links.') }}
          </p>

          <NcNoteCard v-if="generatedPassword" type="warning" class="generated-password">
            <p>{{ t('formvox', 'Copy this generated password now; it will not be shown again.') }}</p>
            <div class="generated-password__value">
              <code>{{ generatedPassword }}</code>
              <NcButton variant="tertiary" @click="copyGeneratedPassword">
                <template #icon>
                  <CopyIcon :size="18" />
                </template>
                {{ generatedPasswordCopied ? t('formvox', 'Copied!') : t('formvox', 'Copy') }}
              </NcButton>
            </div>
          </NcNoteCard>

          <div v-if="linkSettings.passwordProtected" class="password-field">
            <!-- TRANSLATORS: Label of the password field -->
            <NcTextField :label="t('formvox', 'Password')"
              v-model="linkSettings.password"
              type="password"
              :placeholder="t('formvox', 'Enter new password')"
            />
            <NcButton variant="primary" @click="savePassword">
              {{ t('formvox', 'Save') }}
            </NcButton>
          </div>

          <NcCheckboxRadioSwitch
            :model-value="linkSettings.hasStart"
            @update:model-value="toggleLinkStart"
          >
            <!-- TRANSLATORS: Switch: the link only works from a set date -->
            {{ t('formvox', 'Schedule opening') }}
          </NcCheckboxRadioSwitch>

          <div v-if="linkSettings.hasStart" class="expiration-fields">
            <NcDateTimePickerNative
              v-model="startDate"
              type="date"
              :label="t('formvox', 'Date')"
            />
            <NcDateTimePickerNative
              v-model="startTime"
              type="time"
              :label="t('formvox', 'Time')"
            />
          </div>

          <NcCheckboxRadioSwitch
            :model-value="linkSettings.expires"
            @update:model-value="toggleLinkExpiration"
          >
            <!-- TRANSLATORS: Switch: the link stops working after a set date -->
            {{ t('formvox', 'Set expiration') }}
          </NcCheckboxRadioSwitch>

          <div v-if="linkSettings.expires" class="expiration-fields">
            <NcDateTimePickerNative
              v-model="expirationDate"
              type="date"
              :label="t('formvox', 'Date')"
            />
            <NcDateTimePickerNative
              v-model="expirationTime"
              type="time"
              :label="t('formvox', 'Time')"
            />
          </div>

          </fieldset>

          <fieldset :disabled="!canEditSettings">
          <NcCheckboxRadioSwitch
            :model-value="accessRestrictions.enabled"
            @update:model-value="toggleAccessRestrictions"
          >
            {{ t('formvox', 'Restrict to specific accounts or groups') }}
          </NcCheckboxRadioSwitch>

          <div v-if="accessRestrictions.enabled" class="access-restrictions">
            <p :id="ids.accessNote" class="restriction-note focus-anchor" tabindex="-1" @click="dropCaret">
              {{ t('formvox', 'Only selected accounts and group members can access this form. They will need to log in.') }}
            </p>

            <div v-if="canEditSettings" class="search-field">
              <NcTextField
                v-model="searchTerm"
                :label="t('formvox', 'Search accounts and groups')"
                :placeholder="t('formvox', 'Type to search …')"
                role="combobox"
                aria-autocomplete="list"
                autocomplete="off"
                :aria-expanded="accessCombo.expanded ? 'true' : 'false'"
                :aria-controls="accessCombo.expanded ? accessCombo.listboxId : undefined"
                :aria-activedescendant="accessCombo.activeId"
                :aria-describedby="ids.accessNote"
                @input="searchSharees"
                @keydown="accessCombo.onKeydown"
                @focus="accessCombo.onFocus"
                @blur="accessCombo.onBlur"
              />
            </div>

            <div
              v-if="accessCombo.expanded"
              :id="accessCombo.listboxId"
              class="search-results"
              role="listbox"
              :aria-label="t('formvox', 'Search accounts and groups')"
              tabindex="-1"
              @mousedown.prevent
            >
              <div v-if="searchResults.users.length" class="result-section" role="group" :aria-labelledby="`${ids.access}-accounts`">
                <!-- TRANSLATORS: Heading above the accounts found by a search -->
                <span :id="`${ids.access}-accounts`" class="section-label" role="presentation">{{ t('formvox', 'Accounts') }}</span>
                <div
                  v-for="(user, i) in searchResults.users"
                  :id="accessCombo.optionId(i)"
                  :key="'user-' + user.id"
                  class="result-item"
                  :class="{ 'result-item--active': accessCombo.active === i }"
                  role="option"
                  :aria-selected="accessCombo.active === i ? 'true' : 'false'"
                  @click="addUser(user)"
                >
                  <AccountIcon :size="16" />
                  <span>{{ user.displayName }}</span>
                </div>
              </div>

              <div v-if="searchResults.groups.length" class="result-section" role="group" :aria-labelledby="`${ids.access}-groups`">
                <!-- TRANSLATORS: Heading above the groups found by a search -->
                <span :id="`${ids.access}-groups`" class="section-label" role="presentation">{{ t('formvox', 'Groups') }}</span>
                <div
                  v-for="(group, i) in searchResults.groups"
                  :id="accessCombo.optionId(searchResults.users.length + i)"
                  :key="'group-' + group.id"
                  class="result-item"
                  :class="{ 'result-item--active': accessCombo.active === searchResults.users.length + i }"
                  role="option"
                  :aria-selected="accessCombo.active === searchResults.users.length + i ? 'true' : 'false'"
                  @click="addGroup(group)"
                >
                  <AccountGroupIcon :size="16" />
                  <span>{{ group.displayName }}</span>
                </div>
              </div>
            </div>

            <div v-if="accessRestrictions.users.length" class="selected-items">
              <!-- TRANSLATORS: Heading above the accounts that may fill in the form -->
              <span :id="`${ids.access}-allowed-users`" class="section-label">{{ t('formvox', 'Allowed accounts') }}</span>
              <div class="chips" role="list" :aria-labelledby="`${ids.access}-allowed-users`" tabindex="-1">
                <div
                  v-for="user in accessRestrictions.users"
                  :key="'selected-user-' + user.id"
                  class="chip"
                  role="listitem"
                >
                  <AccountIcon :size="14" />
                  <span>{{ user.displayName }}</span>
                  <button
                    type="button"
                    class="remove-btn"
                    :aria-label="removeLabel(user.displayName || user.id)"
                    @pointerdown="notePointer"
                    @click="removeKeepingFocus($event, () => removeUser(user.id))"
                  >×</button>
                </div>
              </div>
            </div>

            <div v-if="accessRestrictions.groups.length" class="selected-items">
              <!-- TRANSLATORS: Heading above the groups that may fill in the form -->
              <span :id="`${ids.access}-allowed-groups`" class="section-label">{{ t('formvox', 'Allowed groups') }}</span>
              <div class="chips" role="list" :aria-labelledby="`${ids.access}-allowed-groups`" tabindex="-1">
                <div
                  v-for="group in accessRestrictions.groups"
                  :key="'selected-group-' + group.id"
                  class="chip"
                  role="listitem"
                >
                  <AccountGroupIcon :size="14" />
                  <span>{{ group.displayName }}</span>
                  <button
                    type="button"
                    class="remove-btn"
                    :aria-label="removeLabel(group.displayName || group.id)"
                    @pointerdown="notePointer"
                    @click="removeKeepingFocus($event, () => removeGroup(group.id))"
                  >×</button>
                </div>
              </div>
            </div>
          </div>

          </fieldset>

          <fieldset v-if="canShare" class="delete-link-section">
            <NcButton variant="tertiary" @click="replaceShareLink">
              {{ t('formvox', 'Replace with a new link') }}
            </NcButton>
            <NcButton variant="tertiary" @click="deleteShareLink">
              {{ t('formvox', 'Delete response link') }}
            </NcButton>
          </fieldset>
        </div>
      </div>

      <!-- Advanced Section (collapsible) -->
      <div v-if="shareLink" class="collapsible-section">
        <button
          type="button"
          class="section-toggle"
          :aria-expanded="showAdvanced ? 'true' : 'false'"
          @click="showAdvanced = !showAdvanced"
        >
          <CogIcon :size="18" />
          <!-- TRANSLATORS: Heading of a collapsed section with more settings -->
          <span>{{ t('formvox', 'Advanced') }}</span>
          <ChevronDownIcon :size="20" :class="{ rotated: showAdvanced }" />
        </button>
        <div v-if="showAdvanced" class="section-content advanced-content">
          <!-- Embed Code -->
          <div class="advanced-subsection">
            <h4>
              <CodeIcon :size="16" />
              <!-- TRANSLATORS: Heading: HTML code to put the form on another website -->
              {{ t('formvox', 'Embed code') }}
            </h4>
            <p class="embed-description">
              {{ t('formvox', 'Copy this code to embed the form in your website, SharePoint, or intranet.') }}
            </p>

            <div class="embed-options">
              <label class="embed-option">
                <input type="checkbox" v-model="embedOptions.responsive">
                <!-- TRANSLATORS: Checkbox: the embedded form adapts to the page width -->
                {{ t('formvox', 'Responsive width') }}
              </label>
              <label v-if="!embedOptions.responsive" class="embed-option">
                <!-- TRANSLATORS: Label; a number in pixels follows -->
                {{ t('formvox', 'Width:') }}
                <input type="number" v-model.number="embedOptions.width" min="300" max="1200" class="size-input"> px
              </label>
              <label class="embed-option">
                <!-- TRANSLATORS: Label; a number in pixels follows -->
                {{ t('formvox', 'Height:') }}
                <input type="number" v-model.number="embedOptions.height" min="400" max="2000" class="size-input"> px
              </label>
            </div>

            <div class="embed-code-container">
              <code class="embed-code">{{ embedCode() }}</code>
              <!-- TRANSLATORS: Accessible name of the Copy button next to the embed code; keep the word you use for "Copy" -->
              <NcButton variant="tertiary" :aria-label="!embedCopied ? t('formvox', 'Copy embed code') : t('formvox', 'Copied!')" @click="copyEmbedCode">
                <template #icon>
                  <CopyIcon :size="20" />
                </template>
                {{ embedCopied ? t('formvox', 'Copied!') : t('formvox', 'Copy') }}
              </NcButton>
            </div>
          </div>

          <!-- API & Webhooks: visible to everyone, managed with full rights -->
          <div class="advanced-subsection">
            <h4>
              <ApiIcon :size="16" />
              {{ t('formvox', 'API and webhooks') }}
            </h4>
            <IntegrationSettings :file-id="fileId" :form="form" :can-manage="canShare" />
          </div>

          <!-- Responses -->
          <div v-if="responseCount > 0" class="advanced-subsection">
            <h4>
              <ChartIcon :size="16" />
              <!-- TRANSLATORS: Heading; {count} is the number of responses -->
              {{ t('formvox', 'Responses ({count})', { count: responseCount }) }}
            </h4>
            <p class="response-count">
              <!-- TRANSLATORS: %n is the number of responses -->
              {{ n('formvox', '%n response collected', '%n responses collected', responseCount) }}
            </p>
            <NcButton variant="error" :disabled="!canEditSettings" @click="confirmDeleteResponses">
              {{ t('formvox', 'Delete all responses') }}
            </NcButton>
          </div>
        </div>
      </div>

      <p class="share-status" role="status">{{ announcement }}</p>

      <div class="share-dialog__actions">
        <NcButton @click="$emit('close')">
          {{ t('formvox', 'Done') }}
        </NcButton>
      </div>
    </div>
  </NcModal>
</template>

<script>
import { t, n } from '@/utils/l10n';
import { isGeneratedEmail } from '@/utils/respondentEmail';
import { confirmsToAccount } from '@/utils/formLogic';
import { ref, reactive, computed, watch, onMounted, nextTick, useId } from 'vue';
import { useComboboxList } from '@/composables/useComboboxList';
import { v4 as uuidv4 } from 'uuid';
import QRCode from 'qrcode';
import {
  NcModal,
  NcButton,
  NcTextField,
  NcTextArea,
  NcCheckboxRadioSwitch,
  NcDateTimePickerNative,
  NcNoteCard,
} from '@nextcloud/vue';
import { generateUrl } from '@nextcloud/router';
import axios from '@nextcloud/axios';
import { showError, showSuccess } from '@nextcloud/dialogs';
import CopyIcon from './icons/CopyIcon.vue';
import CogIcon from './icons/CogIcon.vue';
import ChartIcon from './icons/ChartIcon.vue';
import ApiIcon from 'vue-material-design-icons/Api.vue';
import ChevronDownIcon from 'vue-material-design-icons/ChevronDown.vue';
import CodeIcon from 'vue-material-design-icons/CodeTags.vue';
import LinkIcon from 'vue-material-design-icons/Link.vue';
import AccountIcon from 'vue-material-design-icons/Account.vue';
import AccountGroupIcon from 'vue-material-design-icons/AccountGroup.vue';
import IntegrationSettings from './IntegrationSettings.vue';
import DownloadIcon from 'vue-material-design-icons/Download.vue';

export default {
  name: 'ShareDialog',
  components: {
    NcModal,
    NcNoteCard,
    NcButton,
    NcTextField,
    NcTextArea,
    NcCheckboxRadioSwitch,
    NcDateTimePickerNative,
    CopyIcon,
    CogIcon,
    ChartIcon,
    ApiIcon,
    ChevronDownIcon,
    CodeIcon,
    LinkIcon,
    AccountIcon,
    AccountGroupIcon,
    IntegrationSettings,
    DownloadIcon,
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
    // Full rights: the link, its password and dates, API keys and webhooks.
    canShare: {
      type: Boolean,
      default: true,
    },
    // Edit rights: response settings, notifications and who may answer.
    canEditSettings: {
      type: Boolean,
      default: true,
    },
    // Nextcloud requires a password on public links for this user.
    passwordEnforced: {
      type: Boolean,
      default: false,
    },
  },
  emits: ['close', 'responsesDeleted'],
  setup(props, { emit }) {
    const uid = `formvox-share-${useId()}`;
    const ids = {
      linkHeading: `${uid}-link-heading`,
      notifyLabel: `${uid}-notify-label`,
      access: `${uid}-access`,
      accessNote: `${uid}-access-note`,
      maxResponses: `${uid}-max-responses`,
      limitMessage: `${uid}-limit-message`,
    };
    // Vue escapes what it binds; @nextcloud/l10n's own escaping would read O'Brien as O&#39;Brien.
    const RAW = { escape: false, sanitize: false };

    // Read out by a screen reader; emptied first so the same text twice is still heard.
    const announcement = ref('');
    const announce = (text) => {
      announcement.value = '';
      nextTick(() => {
        announcement.value = text;
      });
    };
    // TRANSLATORS: Read out by a screen reader after an account or group is added in the share dialog; {name} is the account or group
    const announceAdded = (name) => announce(t('formvox', '{name} added', { name }, undefined, RAW));
    // TRANSLATORS: Accessible name of the × on an account or group chosen in the share dialog; {name} is the account or group
    const removeLabel = (name) => t('formvox', 'Remove {name}', { name }, undefined, RAW);

    const shareLink = ref(null);
    const shareToken = ref(null);
    const copied = ref(false);
    const creatingLink = ref(false);
    const generatedPassword = ref(null);
    const generatedPasswordCopied = ref(false);
    const linkInput = ref(null);
    const responseCount = ref(props.form._index?.response_count || 0);

    const qrCanvas = ref(null);

    const linkSettings = reactive({
      passwordProtected: false,
      password: '',
      expires: false,
      expiresAt: null,
      hasStart: false,
      startsAt: null,
    });

    // Debounced auto-save so that picker drags/tabs don't hammer the API.
    let datePickerSaveTimer = null;
    const scheduleDatePickerSave = () => {
      if (datePickerSaveTimer) clearTimeout(datePickerSaveTimer);
      datePickerSaveTimer = setTimeout(() => {
        saveLinkSettings();
      }, 400);
    };

    // Two-field editor for expiration: separate date and time pickers that
    // together compose linkSettings.expiresAt (a Date).
    const expirationDate = computed({
      get() {
        return linkSettings.expiresAt || null;
      },
      set(newDate) {
        if (!newDate) {
          linkSettings.expiresAt = null;
        } else {
          const previous = linkSettings.expiresAt;
          const hh = previous ? previous.getHours() : 23;
          const mm = previous ? previous.getMinutes() : 59;
          const combined = new Date(newDate);
          combined.setHours(hh, mm, 0, 0);
          linkSettings.expiresAt = combined;
        }
        scheduleDatePickerSave();
      },
    });
    const expirationTime = computed({
      get() {
        return linkSettings.expiresAt || null;
      },
      set(newTime) {
        if (!newTime) return;
        const base = linkSettings.expiresAt ? new Date(linkSettings.expiresAt) : new Date();
        base.setHours(newTime.getHours(), newTime.getMinutes(), 0, 0);
        linkSettings.expiresAt = base;
        scheduleDatePickerSave();
      },
    });

    // Same shape for the optional "form opens at" (share_starts_at).
    const startDate = computed({
      get() {
        return linkSettings.startsAt || null;
      },
      set(newDate) {
        if (!newDate) {
          linkSettings.startsAt = null;
        } else {
          const previous = linkSettings.startsAt;
          const hh = previous ? previous.getHours() : 9;
          const mm = previous ? previous.getMinutes() : 0;
          const combined = new Date(newDate);
          combined.setHours(hh, mm, 0, 0);
          linkSettings.startsAt = combined;
        }
        scheduleDatePickerSave();
      },
    });
    const startTime = computed({
      get() {
        return linkSettings.startsAt || null;
      },
      set(newTime) {
        if (!newTime) return;
        const base = linkSettings.startsAt ? new Date(linkSettings.startsAt) : new Date();
        base.setHours(newTime.getHours(), newTime.getMinutes(), 0, 0);
        linkSettings.startsAt = base;
        scheduleDatePickerSave();
      },
    });

    // Collapsible section toggles
    const showAdvanced = ref(false);

    // Embed options
    const embedOptions = reactive({
      responsive: true,
      width: 600,
      height: 800,
    });
    const embedCopied = ref(false);

    // Notify recipients state
    const notifySearchTerm = ref('');
    const notifySearchResults = reactive({ users: [], groups: [] });
    const currentUserId = window.OC?.currentUser || '';

    // The form's creator and whether they still receive notifications, as the
    // server decides it (FormCreatorService). Loaded when the dialog opens —
    // never assumed to be whoever is looking (#146).
    const creator = ref(null);
    const isCreatorChip = (r) => r.type === 'user' && !!creator.value?.id && r.id === creator.value.id;

    const notifyRecipients = reactive((props.form.settings?.notify_recipients || []).map(r => ({
      type: r.type,
      id: r.id,
      displayName: r.displayName || r.id,
    })));

    const loadCreator = async () => {
      try {
        const response = await axios.get(
          generateUrl('/apps/formvox/api/form/{fileId}/creator', { fileId: props.fileId })
        );
        creator.value = response.data?.id ? response.data : null;
      } catch (error) {
        console.error('Failed to load the form creator:', error);
        return;
      }
      if (creator.value && (props.form.settings?.notify_owner ?? true) !== false
        && !notifyRecipients.some(isCreatorChip)) {
        notifyRecipients.unshift({
          type: 'user',
          id: creator.value.id,
          displayName: creator.value.displayName || creator.value.id,
        });
      }
    };

    const recipientLabel = (r) => {
      const name = r.displayName || r.id;
      if (isCreatorChip(r)) {
        return r.id === currentUserId
          ? t('formvox', '{name} (creator, you)', { name }, undefined, RAW)
          : t('formvox', '{name} (creator)', { name }, undefined, RAW);
      }
      if (r.type === 'user' && r.id === currentUserId) {
        // TRANSLATORS: {name} is the name of the person looking at the dialog
        return t('formvox', '{name} (you)', { name }, undefined, RAW);
      }
      return name;
    };

    // Why the creator, although listed, does not receive notifications.
    const creatorWarning = computed(() => {
      const c = creator.value;
      if (!c || c.status === 'ok') {
        return '';
      }
      const name = c.displayName || c.id;
      switch (c.status) {
        case 'no_access':
          return t('formvox', '{name} can no longer open this form and does not receive notifications.', { name });
        case 'disabled':
          return t('formvox', 'The account of {name} is disabled and does not receive notifications.', { name });
        case 'deleted':
          return t('formvox', 'The account of {name} no longer exists and does not receive notifications.', { name });
        default:
          return '';
      }
    });

    // Response settings state
    const responseSettings = reactive({
      allowAnonymous: props.form.settings?.anonymous ?? true,
      allowMultiple: props.form.settings?.allow_multiple ?? false,
      requireLogin: props.form.settings?.require_login ?? false,
      limitResponses: props.form.settings?.max_responses > 0,
      maxResponses: props.form.settings?.max_responses || 100,
      limitMessage: props.form.settings?.limit_message || '',
      sendConfirmationEmail: props.form.settings?.sendConfirmationEmail ?? false,
      confirmationEmailSubject: props.form.settings?.confirmationEmailSubject || '',
      confirmationEmailBody: props.form.settings?.confirmationEmailBody || '',
      confirmationEmailPdf: props.form.settings?.confirmationEmailPdf ?? false,
      keepResponsePdf: props.form.settings?.keepResponsePdf ?? false,
    });

    // The page's and server's rule on the switches as they stand, so the hints follow a toggle at once.
    const confirmsAtAccount = computed(() => confirmsToAccount({
      settings: { sendConfirmationEmail: responseSettings.sendConfirmationEmail, anonymous: responseSettings.allowAnonymous },
    }));

    // Access restrictions state
    const accessRestrictions = reactive({
      enabled: false,
      users: [],
      groups: [],
    });
    // As the server decides (FormLogic::isRestricted): accounts or groups chosen, not just the switch on.
    const restricted = computed(() => accessRestrictions.users.length > 0 || accessRestrictions.groups.length > 0);
    const searchTerm = ref('');
    const searchResults = reactive({ users: [], groups: [] });
    let searchTimeout = null;

    const loadExistingShare = async () => {
      try {
        // Check if form already has a public token
        if (props.form.settings?.public_token) {
          shareToken.value = props.form.settings.public_token;
          const baseUrl = window.location.origin;
          shareLink.value = `${baseUrl}${generateUrl('/apps/formvox/public/{fileId}/{token}', { fileId: props.fileId, token: shareToken.value })}`;

          // The server only says whether a password is set; the field stays empty until a new one is typed.
          linkSettings.password = '';
          showStoredLinkSettings();
        }
      } catch (error) {
        console.error('Error loading shares:', error);
      }
    };

    const generateQr = async () => {
      await nextTick();
      if (shareLink.value && qrCanvas.value) {
        try {
          await QRCode.toCanvas(qrCanvas.value, shareLink.value, {
            width: 200,
            margin: 2,
            color: { dark: '#000000', light: '#ffffff' },
          });
        } catch (e) {
          console.error('QR generation failed:', e);
        }
      }
    };

    const downloadQr = () => {
      if (!qrCanvas.value) return;
      const url = qrCanvas.value.toDataURL('image/png');
      const a = document.createElement('a');
      a.href = url;
      a.download = `${props.form.title || 'form'}-qr.png`;
      a.click();
    };

    watch(shareLink, (link) => {
      if (link) generateQr();
    });

    const createShareLink = async () => {
      creatingLink.value = true;
      try {
        // Ask the server to mint a cryptographically strong token — the
        // placeholder is replaced server-side with a secure value. This only
        // establishes a link when there is none; once one exists the server
        // keeps it and no save can change it (#135). Use replaceShareLink() to
        // deliberately swap it for a new one.
        const response = await axios.put(
          generateUrl('/apps/formvox/api/form/{fileId}', { fileId: props.fileId }),
          {
            settings: {
              ...props.form.settings,
              public_token: 'new',
            },
          }
        );

        const token = response.data?.form?.settings?.public_token;
        if (!token) {
          throw new Error('Server did not return a share token');
        }

        shareToken.value = token;
        const baseUrl = window.location.origin;
        shareLink.value = `${baseUrl}${generateUrl('/apps/formvox/public/{fileId}/{token}', { fileId: props.fileId, token })}`;

        // Update local form object
        props.form.settings.public_token = token;

        // Where a password is required the server generates one and returns it this once.
        if (response.data?.generatedSharePassword) {
          generatedPassword.value = response.data.generatedSharePassword;
          linkSettings.passwordProtected = true;
          props.form.settings.has_share_password = true;
        }

        showSuccess(t('formvox', 'Response link created'));
      } catch (error) {
        showError(error.response?.data?.error || t('formvox', 'Failed to create response link'));
        console.error(error);
      } finally {
        creatingLink.value = false;
      }
    };

    const copyGeneratedPassword = async () => {
      try {
        await navigator.clipboard.writeText(generatedPassword.value);
        generatedPasswordCopied.value = true;
        setTimeout(() => {
          generatedPasswordCopied.value = false;
        }, 2000);
      } catch (error) {
        showError(t('formvox', 'Failed to copy'));
      }
    };

    const copyLink = async () => {
      try {
        await navigator.clipboard.writeText(shareLink.value);
        copied.value = true;
        setTimeout(() => {
          copied.value = false;
        }, 2000);
      } catch (error) {
        // Fallback for older browsers
        if (linkInput.value) {
          linkInput.value.select();
          document.execCommand('copy');
          copied.value = true;
          setTimeout(() => {
            copied.value = false;
          }, 2000);
        }
      }
    };

    // Embed code generation
    const embedUrl = () => {
      if (!shareToken.value) return '';
      const baseUrl = window.location.origin;
      return `${baseUrl}${generateUrl('/apps/formvox/embed/{fileId}/{token}', { fileId: props.fileId, token: shareToken.value })}`;
    };

    const embedCode = () => {
      const url = embedUrl();
      if (!url) return '';
      const width = embedOptions.responsive ? '100%' : `${embedOptions.width}px`;
      const height = `${embedOptions.height}px`;
      return `<iframe src="${url}" width="${width}" height="${height}" frameborder="0" style="border: none;"></iframe>`;
    };

    const copyEmbedCode = async () => {
      try {
        await navigator.clipboard.writeText(embedCode());
        embedCopied.value = true;
        showSuccess(t('formvox', 'Embed code copied to clipboard'));
        setTimeout(() => {
          embedCopied.value = false;
        }, 2000);
      } catch (error) {
        showError(t('formvox', 'Failed to copy embed code'));
      }
    };

    const togglePassword = (enabled) => {
      linkSettings.passwordProtected = enabled;
      if (!enabled) {
        linkSettings.password = '';
        saveLinkSettings(null);
      }
    };

    const savePassword = () => {
      if (linkSettings.password) {
        saveLinkSettings(linkSettings.password);
      }
    };

    const toggleLinkExpiration = (enabled) => {
      linkSettings.expires = enabled;
      if (enabled) {
        const date = new Date();
        date.setDate(date.getDate() + 7);
        linkSettings.expiresAt = date;
      } else {
        linkSettings.expiresAt = null;
      }
      saveLinkSettings();
    };

    const toggleLinkStart = (enabled) => {
      linkSettings.hasStart = enabled;
      if (enabled) {
        const date = new Date();
        date.setDate(date.getDate() + 1);
        date.setHours(9, 0, 0, 0);
        linkSettings.startsAt = date;
      } else {
        linkSettings.startsAt = null;
      }
      saveLinkSettings();
    };

    // As stored, also after a save that failed: a switch never shows what was not saved.
    const showStoredLinkSettings = () => {
      const settings = props.form.settings || {};
      linkSettings.passwordProtected = !!settings.has_share_password;
      linkSettings.expires = !!settings.share_expires_at;
      linkSettings.expiresAt = settings.share_expires_at ? new Date(settings.share_expires_at) : null;
      linkSettings.hasStart = !!settings.share_starts_at;
      linkSettings.startsAt = settings.share_starts_at ? new Date(settings.share_starts_at) : null;
    };

    // The server keeps the other settings; the password only goes along when it is set or removed on purpose.
    const saveLinkSettings = async (newPassword = undefined) => {
      try {
        const settings = {
          share_expires_at: linkSettings.expires && linkSettings.expiresAt ? linkSettings.expiresAt.toISOString() : null,
          share_starts_at: linkSettings.hasStart && linkSettings.startsAt ? linkSettings.startsAt.toISOString() : null,
        };
        if (newPassword !== undefined) {
          settings.share_password = newPassword;
        }

        await axios.put(
          generateUrl('/apps/formvox/api/form/{fileId}', { fileId: props.fileId }),
          { settings }
        );

        props.form.settings.share_expires_at = settings.share_expires_at;
        props.form.settings.share_starts_at = settings.share_starts_at;
        if (newPassword !== undefined) {
          props.form.settings.has_share_password = !!newPassword;
          linkSettings.password = '';
          generatedPassword.value = null;
        }

        // TRANSLATORS: Confirmation message
        showSuccess(t('formvox', 'Settings saved'));
      } catch (error) {
        // Nextcloud's own reason when it refuses a password, e.g. too short or required.
        showError(error.response?.data?.error || t('formvox', 'Failed to save settings'));
        showStoredLinkSettings();
        console.error(error);
      }
    };

    // Deliberately swap the link for a new one. Everyone holding the old URL
    // loses access, so this is confirmed and never happens as a side effect of
    // saving the form (#135).
    const replaceShareLink = async () => {
      if (!confirm(t('formvox', 'Replace this link with a new one? The current link will stop working immediately, and anyone who still has it will no longer be able to open the form.'))) {
        return;
      }

      try {
        const response = await axios.post(
          generateUrl('/apps/formvox/api/form/{fileId}/share-token', { fileId: props.fileId })
        );

        const token = response.data?.form?.settings?.public_token;
        if (!token) {
          throw new Error('Server did not return a share token');
        }

        shareToken.value = token;
        const baseUrl = window.location.origin;
        shareLink.value = `${baseUrl}${generateUrl('/apps/formvox/public/{fileId}/{token}', { fileId: props.fileId, token })}`;
        props.form.settings.public_token = token;
        generateQr();

        showSuccess(t('formvox', 'New response link created — the previous link no longer works'));
      } catch (error) {
        showError(t('formvox', 'Failed to replace response link'));
        console.error(error);
      }
    };

    const deleteShareLink = async () => {
      if (!confirm(t('formvox', 'Are you sure you want to delete this link? Anyone with this link will no longer be able to submit responses.'))) {
        return;
      }

      try {
        const settings = {
          ...props.form.settings,
          public_token: null,
          share_password: null,
          share_expires_at: null,
          share_starts_at: null,
        };

        await axios.put(
          generateUrl('/apps/formvox/api/form/{fileId}', { fileId: props.fileId }),
          { settings }
        );

        // Update local state
        shareLink.value = null;
        shareToken.value = null;
        linkSettings.passwordProtected = false;
        linkSettings.password = '';
        linkSettings.expires = false;
        linkSettings.expiresAt = null;
        linkSettings.hasStart = false;
        linkSettings.startsAt = null;

        // Update local form object
        props.form.settings.public_token = null;
        props.form.settings.has_share_password = false;
        props.form.settings.share_expires_at = null;
        props.form.settings.share_starts_at = null;

        showSuccess(t('formvox', 'Response link deleted'));
      } catch (error) {
        showError(t('formvox', 'Failed to delete response link'));
        console.error(error);
      }
    };

    const confirmDeleteResponses = async () => {
      if (!confirm(t('formvox', 'Are you sure you want to delete ALL responses? This action cannot be undone.'))) {
        return;
      }

      try {
        await axios.delete(
          generateUrl('/apps/formvox/api/form/{fileId}/responses', { fileId: props.fileId })
        );

        responseCount.value = 0;
        emit('responsesDeleted');

        showSuccess(t('formvox', 'All responses deleted'));
      } catch (error) {
        showError(t('formvox', 'Failed to delete responses'));
        console.error(error);
      }
    };

    // Access restrictions functions
    const toggleAccessRestrictions = (enabled) => {
      accessRestrictions.enabled = enabled;
      if (!enabled) {
        accessRestrictions.users = [];
        accessRestrictions.groups = [];
        saveAccessRestrictions();
      }
    };

    const searchSharees = () => {
      if (searchTimeout) {
        clearTimeout(searchTimeout);
      }

      searchTimeout = setTimeout(async () => {
        const term = searchTerm.value;
        if (!term || term.length < 2) {
          searchResults.users = [];
          searchResults.groups = [];
          return;
        }

        try {
          const response = await axios.get(
            generateUrl('/apps/formvox/api/sharees'),
            { params: { search: term, limit: 10 } }
          );
          searchResults.users = response.data.users || [];
          searchResults.groups = response.data.groups || [];
        } catch (error) {
          console.error('Search failed:', error);
        }
      }, 300);
    };

    const addUser = (user) => {
      if (!accessRestrictions.users.find(u => u.id === user.id)) {
        accessRestrictions.users.push(user);
        saveAccessRestrictions();
      }
      searchTerm.value = '';
      searchResults.users = [];
      searchResults.groups = [];
      announceAdded(user.displayName || user.id);
    };

    const addGroup = (group) => {
      if (!accessRestrictions.groups.find(g => g.id === group.id)) {
        accessRestrictions.groups.push(group);
        saveAccessRestrictions();
      }
      searchTerm.value = '';
      searchResults.users = [];
      searchResults.groups = [];
      announceAdded(group.displayName || group.id);
    };

    const accessCombo = reactive(useComboboxList({
      id: `${uid}-access-search`,
      options: computed(() => [
        ...searchResults.users.map(item => ({ type: 'user', item })),
        ...searchResults.groups.map(item => ({ type: 'group', item })),
      ]),
      term: searchTerm,
      choose: (option) => (option.type === 'user' ? addUser(option.item) : addGroup(option.item)),
    }));

    // Only the pointerdown tells a tap for sure: WebKit's click after one says mouse.
    let pressedWith = '';
    const notePointer = (event) => {
      pressedWith = event.pointerType;
    };

    // Firefox starts Tab from a click's caret, not from the focused anchor, and from inside one it leaves the dialog.
    const dropCaret = () => {
      const selection = document.getSelection();
      if (selection?.isCollapsed) {
        selection.removeAllRanges();
      }
    };

    // The removed chip takes its focused button along; keep the keyboard here instead of at the dialog top.
    const removeKeepingFocus = (event, remove) => {
      const button = event.currentTarget;
      const section = button.closest('.notify-recipients, .access-restrictions');
      const byKeyboard = document.activeElement === button && button.matches(':focus-visible');
      const pointer = pressedWith || event.pointerType;
      pressedWith = '';
      const buttons = [...section.querySelectorAll('.remove-btn')];
      const index = buttons.indexOf(button);
      const list = button.closest('[role="list"]');
      let target;
      if (byKeyboard) {
        target = buttons[index + 1] || buttons[index - 1] || section.querySelector('.search-field input');
      } else if (pointer === 'touch' || pointer === 'pen') {
        // A tap stays out of text fields, or a phone opens its keyboard on every ×.
        target = list.querySelectorAll('[role="listitem"]').length > 1 ? list : section.querySelector('.focus-anchor');
      } else {
        target = section.querySelector('.search-field input');
      }
      // Off the button before it goes, or focus-trap sends the focus to the link field and scrolls up.
      target?.focus({ preventScroll: true });
      remove();
      if (byKeyboard) {
        // Scroll only as far as the shifted chips pushed the keyboard's target out of view.
        nextTick(() => target?.scrollIntoView({ block: 'nearest' }));
      }
    };

    const removeUser = (userId) => {
      accessRestrictions.users = accessRestrictions.users.filter(u => u.id !== userId);
      saveAccessRestrictions();
    };

    const removeGroup = (groupId) => {
      accessRestrictions.groups = accessRestrictions.groups.filter(g => g.id !== groupId);
      saveAccessRestrictions();
    };

    const saveAccessRestrictions = async () => {
      try {
        const settings = {
          ...props.form.settings,
          allowed_users: accessRestrictions.users.map(u => u.id),
          allowed_groups: accessRestrictions.groups.map(g => g.id),
        };

        await axios.put(
          generateUrl('/apps/formvox/api/form/{fileId}', { fileId: props.fileId }),
          { settings }
        );

        props.form.settings.allowed_users = settings.allowed_users;
        props.form.settings.allowed_groups = settings.allowed_groups;

        showSuccess(t('formvox', 'Access restrictions saved'));
      } catch (error) {
        showError(t('formvox', 'Failed to save access restrictions'));
        console.error(error);
      }
    };

    // Notify recipients methods
    let notifySearchTimeout = null;
    const searchNotifySharees = () => {
      if (notifySearchTimeout) clearTimeout(notifySearchTimeout);
      notifySearchTimeout = setTimeout(async () => {
        const term = notifySearchTerm.value;
        if (!term || term.length < 2) {
          notifySearchResults.users = [];
          notifySearchResults.groups = [];
          return;
        }
        try {
          const response = await axios.get(
            generateUrl('/apps/formvox/api/sharees'),
            { params: { search: term, limit: 10 } }
          );
          notifySearchResults.users = response.data.users || [];
          notifySearchResults.groups = response.data.groups || [];
        } catch (error) {
          console.error('Search failed:', error);
        }
      }, 300);
    };

    const addNotifyRecipient = (recipient) => {
      if (!notifyRecipients.find(r => r.type === recipient.type && r.id === recipient.id)) {
        notifyRecipients.push(recipient);
        saveNotifyRecipients();
      }
      notifySearchTerm.value = '';
      notifySearchResults.users = [];
      notifySearchResults.groups = [];
      announceAdded(recipientLabel(recipient));
    };

    const notifyCombo = reactive(useComboboxList({
      id: `${uid}-notify-search`,
      options: computed(() => [
        ...notifySearchResults.users.map(u => ({ type: 'user', id: u.id, displayName: u.displayName })),
        ...notifySearchResults.groups.map(g => ({ type: 'group', id: g.id, displayName: g.displayName })),
      ]),
      term: notifySearchTerm,
      choose: addNotifyRecipient,
    }));

    const removeNotifyRecipient = (recipient) => {
      const idx = notifyRecipients.findIndex(r => r.type === recipient.type && r.id === recipient.id);
      if (idx !== -1) {
        notifyRecipients.splice(idx, 1);
        saveNotifyRecipients();
      }
    };

    const saveNotifyRecipients = async () => {
      try {
        // The creator is tracked via notify_owner, everyone else — including
        // a team member who adds themselves — as a stored recipient.
        const otherRecipients = notifyRecipients
          .filter(r => !isCreatorChip(r))
          .map(r => ({ type: r.type, id: r.id, displayName: r.displayName }));
        // Without a known creator there is no creator chip to read it from,
        // so keep whatever is stored.
        const notifyOwner = creator.value
          ? notifyRecipients.some(isCreatorChip)
          : (props.form.settings?.notify_owner ?? true) !== false;

        const settings = {
          ...props.form.settings,
          notify_owner: notifyOwner,
          notify_recipients: otherRecipients,
        };
        await axios.put(
          generateUrl('/apps/formvox/api/form/{fileId}', { fileId: props.fileId }),
          { settings }
        );
        props.form.settings.notify_owner = notifyOwner;
        props.form.settings.notify_recipients = otherRecipients;
      } catch (error) {
        showError(t('formvox', 'Failed to save notification recipients'));
        console.error(error);
      }
    };

    const loadAccessRestrictions = () => {
      const users = props.form.settings?.allowed_users || [];
      const groups = props.form.settings?.allowed_groups || [];

      accessRestrictions.enabled = users.length > 0 || groups.length > 0;
      accessRestrictions.users = users.map(id => ({ id, displayName: id }));
      accessRestrictions.groups = groups.map(id => ({ id, displayName: id }));
    };

    const updateResponseSetting = async (key, value) => {
      const keyMap = {
        anonymous: 'allowAnonymous',
        allow_multiple: 'allowMultiple',
        require_login: 'requireLogin',
        sendConfirmationEmail: 'sendConfirmationEmail',
        confirmationEmailSubject: 'confirmationEmailSubject',
        confirmationEmailBody: 'confirmationEmailBody',
        confirmationEmailPdf: 'confirmationEmailPdf',
        keepResponsePdf: 'keepResponsePdf',
      };
      if (keyMap[key]) {
        responseSettings[keyMap[key]] = value;
      }

      try {
        const settings = {
          ...props.form.settings,
          [key]: value,
        };

        await axios.put(
          generateUrl('/apps/formvox/api/form/{fileId}', { fileId: props.fileId }),
          { settings }
        );

        props.form.settings[key] = value;
        showSuccess(t('formvox', 'Settings saved'));
      } catch (error) {
        showError(t('formvox', 'Failed to save settings'));
        console.error(error);
      }
    };

    // When the user enables the confirmation-email toggle we automatically
    // add an email question to the form (and mark it useAsRespondentEmail
    // so the backend knows which field to send to). When disabled we keep the
    // question if any responses were already captured against it and only clear
    // the flag, so those email answers keep a matching column (#103, #143); it
    // is deleted only when the form has no responses yet and nothing can be
    // orphaned. Enabling again flags such a kept question rather than adding one.
    const toggleConfirmationEmail = async (enabled) => {
      responseSettings.sendConfirmationEmail = !!enabled;
      try {
        const questions = Array.isArray(props.form.questions) ? [...props.form.questions] : [];
        // Changed as copies, so a save that fails leaves the form as it was.
        const flag = (question, on) => {
          questions[questions.indexOf(question)] = { ...question, useAsRespondentEmail: on };
        };
        const existing = questions.find(q => q.useAsRespondentEmail);
        // On a multi-page form the respond view renders strictly from each
        // page's question-id list, so the auto-generated question must be
        // registered on a page or it is invisible yet still required → the
        // form becomes unsubmittable (#6). Deep-clone pages so we can mutate.
        const hasPages = Array.isArray(props.form.pages) && props.form.pages.length > 0;
        const pages = hasPages
          ? props.form.pages.map(p => ({ ...p, questions: [...(p.questions || [])] }))
          : null;

        if (enabled) {
          const kept = existing || questions.find(isGeneratedEmail);
          if (!kept) {
            const newQuestion = {
              id: 'q' + uuidv4().split('-')[0],
              type: 'text',
              question: t('formvox', 'Your email address'),
              description: t('formvox', 'We will send you a confirmation when you submit this form.'),
              required: true,
              options: [],
              showIf: null,
              validation: {
                type: 'email',
                pattern: '^[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\\.[A-Za-z]{2,}$',
                errorMessage: t('formvox', 'Please enter a valid email address'),
              },
              useAsRespondentEmail: true,
              // Hidden from the editor — the respond view still renders it.
              // Keeps the editor clean while the respondent gets the field. (#103)
              autoGenerated: true,
            };
            questions.push(newQuestion);
            // Register it on the last page so respondents actually see it (#6).
            if (pages) {
              pages[pages.length - 1].questions.push(newQuestion.id);
            }
          } else {
            flag(kept, true);
          }
        } else if (existing) {
          // On disable, deleting the auto-generated email question would orphan
          // any email answers already captured against its id: they stay in the
          // responses but every results/export view keys answers by current
          // question id, so the whole email column silently vanishes while other
          // answers remain (#143). So only delete it when the form has NO
          // responses yet — then nothing can be orphaned and the form goes back
          // to its original shape. Once responses exist, keep the question and
          // just stop using it for sending (clear the flag), exactly as we do
          // for a user-customised question.
          const hasResponses = (props.form._index?.response_count || 0) > 0;
          if (existing.autoGenerated && !hasResponses) {
            const idx = questions.indexOf(existing);
            if (idx !== -1) questions.splice(idx, 1);
            // Also drop its id from whichever page holds it (#6).
            if (pages) {
              for (const p of pages) {
                const qi = p.questions.indexOf(existing.id);
                if (qi !== -1) p.questions.splice(qi, 1);
              }
            }
          } else {
            flag(existing, false);
          }
        }

        const settings = { ...props.form.settings, sendConfirmationEmail: !!enabled };
        const payload = { settings, questions };
        if (pages) payload.pages = pages;
        await axios.put(
          generateUrl('/apps/formvox/api/form/{fileId}', { fileId: props.fileId }),
          payload,
        );

        props.form.settings.sendConfirmationEmail = !!enabled;
        props.form.questions = questions;
        if (pages) props.form.pages = pages;
        showSuccess(t('formvox', 'Settings saved'));
      } catch (error) {
        responseSettings.sendConfirmationEmail = !enabled;
        showError(t('formvox', 'Failed to save settings'));
        console.error(error);
      }
    };

    const toggleResponseLimit = async (enabled) => {
      responseSettings.limitResponses = enabled;
      await saveResponseLimit();
    };

    const saveResponseLimit = async () => {
      try {
        const settings = {
          ...props.form.settings,
          max_responses: responseSettings.limitResponses ? responseSettings.maxResponses : 0,
          limit_message: responseSettings.limitMessage || '',
        };

        await axios.put(
          generateUrl('/apps/formvox/api/form/{fileId}', { fileId: props.fileId }),
          { settings }
        );

        props.form.settings.max_responses = settings.max_responses;
        props.form.settings.limit_message = settings.limit_message;
        showSuccess(t('formvox', 'Settings saved'));
      } catch (error) {
        showError(t('formvox', 'Failed to save settings'));
        console.error(error);
      }
    };

    onMounted(async () => {
      await loadExistingShare();
      loadAccessRestrictions();
      loadCreator();
      generateQr();
    });

    return {
      shareLink,
      copied,
      creatingLink,
      linkInput,
      linkSettings,
      expirationDate,
      expirationTime,
      startDate,
      startTime,
      responseSettings,
      responseCount,
      accessRestrictions,
      searchTerm,
      showAdvanced,
      searchResults,
      embedOptions,
      embedCopied,
      embedCode,
      qrCanvas,
      downloadQr,
      createShareLink,
      copyLink,
      generatedPassword,
      generatedPasswordCopied,
      copyGeneratedPassword,
      copyEmbedCode,
      togglePassword,
      toggleLinkExpiration,
      toggleLinkStart,
      savePassword,
      replaceShareLink,
      deleteShareLink,
      confirmDeleteResponses,
      toggleAccessRestrictions,
      searchSharees,
      addUser,
      addGroup,
      removeUser,
      removeGroup,
      updateResponseSetting,
      toggleConfirmationEmail,
      confirmsAtAccount,
      restricted,
      toggleResponseLimit,
      saveResponseLimit,
      notifySearchTerm,
      notifySearchResults,
      notifyRecipients,
      creator,
      creatorWarning,
      isCreatorChip,
      recipientLabel,
      searchNotifySharees,
      addNotifyRecipient,
      removeNotifyRecipient,
      ids,
      announcement,
      notifyCombo,
      accessCombo,
      removeKeepingFocus,
      notePointer,
      dropCaret,
      removeLabel,
      t,
      n,
    };
  },
};
</script>

<style scoped lang="scss">
// The ring NcButton and Nextcloud's own fields show; core styles leave plain inputs only a white shadow.
@mixin focus-ring {
  outline: 2px solid var(--color-main-text);
  box-shadow: 0 0 0 4px var(--color-main-background);
}

.expiration-fields {
  display: flex;
  gap: 12px;
  align-items: flex-end;

  > * {
    flex: 1;
  }
}

.share-dialog {
  padding: 20px;
  // Holds the screen-reader status, which would otherwise stretch NcModal's outer scroller.
  position: relative;

  h2 {
    margin: 0 0 8px;
  }

  .share-description {
    color: var(--color-text-maxcontrast);
    margin: 0 0 24px;
  }

  .generated-password__value {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;

    code {
      user-select: all;
    }
  }

  .share-readonly-note {
    margin: -16px 0 24px;
    color: var(--color-text-maxcontrast);
  }

  // Groups controls so one `disabled` covers them all; no visual box of its own.
  fieldset {
    border: 0;
    margin: 0;
    padding: 0;
    min-width: 0;
  }

  h3 {
    margin: 0 0 12px;
    font-size: 14px;
    font-weight: 600;
  }
}

.share-link-section {
  margin-bottom: 24px;

  .share-link-display {
    display: flex;
    gap: 8px;

    .link-input {
      flex: 1;
      padding: 8px 12px;
      border: 1px solid var(--color-border);
      border-radius: var(--border-radius);
      background: var(--color-background-hover);
      font-size: 14px;

      &:focus-visible {
        @include focus-ring;
      }
    }
  }

  .qr-code-section {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 8px;
    margin-top: 16px;
    padding: 16px;
    background: var(--color-background-hover);
    border-radius: var(--border-radius-large);

    .qr-canvas {
      border-radius: var(--border-radius);
    }
  }

  .create-link {
    text-align: center;
    padding: 20px;
    background: var(--color-background-hover);
    border-radius: var(--border-radius-large);

    p {
      margin: 0 0 16px;
      color: var(--color-text-maxcontrast);
    }
  }
}

// Settings sections (always visible)
.settings-section {
  margin-bottom: 16px;
  padding: 16px;
  background: var(--color-background-hover);
  border-radius: var(--border-radius-large);

  h3 {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: 0 0 12px;
    font-size: 14px;
    font-weight: 600;

    :deep(svg) {
      flex-shrink: 0;
    }
  }

  .section-content {
    // Content is always visible
  }

  .password-field {
    display: flex;
    gap: 8px;
    align-items: flex-end;
    margin-top: 8px;
    margin-bottom: 16px;
  }

  .delete-link-section {
    margin-top: 16px;
    padding-top: 16px;
    border-top: 1px solid var(--color-border);
    // Replace and delete sit side by side; wrap them on a narrow dialog rather
    // than letting the labels collide.
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
  }
}

// Embed styles (used inside advanced section)
.embed-description {
  color: var(--color-text-maxcontrast);
  font-size: 13px;
  margin: 0 0 12px;
}

.embed-options {
  display: flex;
  flex-wrap: wrap;
  gap: 16px;
  margin-bottom: 12px;

  .embed-option {
    display: flex;
    align-items: center;
    gap: 6px;
    font-size: 14px;

    input[type="checkbox"] {
      margin: 0;
    }

    .size-input {
      width: 70px;
      padding: 4px 8px;
      border: 1px solid var(--color-border);
      border-radius: var(--border-radius);
      font-size: 14px;
    }

    input:focus-visible {
      @include focus-ring;
    }
  }
}

.embed-code-container {
  display: flex;
  gap: 8px;
  align-items: flex-start;

  .embed-code {
    flex: 1;
    padding: 10px 12px;
    background: var(--color-background-dark);
    border: 1px solid var(--color-border);
    border-radius: var(--border-radius);
    font-family: monospace;
    font-size: 12px;
    word-break: break-all;
    white-space: pre-wrap;
  }
}

.collapsible-section {
  margin-bottom: 16px;
  padding: 16px;
  background: var(--color-background-hover);
  border-radius: var(--border-radius-large);

  .section-toggle {
    display: flex;
    align-items: center;
    gap: 8px;
    width: 100%;
    padding: 0;
    background: none;
    border: none;
    cursor: pointer;
    font-size: 14px;
    font-weight: 600;
    color: var(--color-main-text);

    &:hover {
      color: var(--color-primary);
    }

    :deep(svg) {
      flex-shrink: 0;
      transition: transform 0.2s ease;

      &.rotated {
        transform: rotate(180deg);
      }

      &:last-child {
        margin-left: auto;
      }
    }

    span {
      flex-shrink: 0;
    }
  }

  .section-content {
    margin-top: 16px;
  }

  .password-field {
    display: flex;
    gap: 8px;
    align-items: flex-end;
    margin-top: 8px;
    margin-bottom: 16px;
  }

  .delete-link-section {
    margin-top: 16px;
    padding-top: 16px;
    border-top: 1px solid var(--color-border);
    // Replace and delete sit side by side; wrap them on a narrow dialog rather
    // than letting the labels collide.
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
  }

  .response-count {
    margin: 0 0 12px;
    color: var(--color-text-maxcontrast);
  }

  .advanced-content {
    .advanced-subsection {
      padding-bottom: 16px;
      margin-bottom: 16px;
      border-bottom: 1px solid var(--color-border);

      &:last-child {
        padding-bottom: 0;
        margin-bottom: 0;
        border-bottom: none;
      }

      h4 {
        display: flex;
        align-items: center;
        gap: 8px;
        margin: 0 0 12px;
        font-size: 13px;
        font-weight: 600;
        color: var(--color-text-maxcontrast);

        :deep(svg) {
          flex-shrink: 0;
        }
      }
    }
  }
}

// Only for screen readers.
.share-status {
  position: absolute;
  width: 1px;
  height: 1px;
  margin: -1px;
  padding: 0;
  overflow: hidden;
  clip-path: inset(50%);
  white-space: nowrap;
}

.share-dialog__actions {
  display: flex;
  justify-content: flex-end;
  padding-top: 20px;
  border-top: 1px solid var(--color-border);
}

.response-limit-settings {
  margin-top: 12px;
  padding: 12px;
  background: var(--color-background-dark);
  border-radius: var(--border-radius);

  .limit-input-row {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 12px;

    label {
      flex-shrink: 0;
      font-size: 14px;
    }

    .limit-input {
      width: 100px;
      padding: 6px 10px;
      border: 1px solid var(--color-border);
      border-radius: var(--border-radius);
      font-size: 14px;

      &:focus-visible {
        @include focus-ring;
      }
    }

    :deep(.input-field) {
      flex: 1;
    }
  }

  .limit-status {
    margin: 0;
    padding: 8px 12px;
    background: var(--color-primary-element-light);
    border-radius: var(--border-radius);
    font-size: 13px;
    font-weight: 500;
  }
}

.access-restrictions {
  margin-top: 12px;
  padding: 12px;
  background: var(--color-background-dark);
  border-radius: var(--border-radius);

  .restriction-note {
    font-size: 13px;
    color: var(--color-text-maxcontrast);
    margin: 0 0 12px;
  }

  .search-field {
    margin-bottom: 12px;
  }

  .search-results {
    background: var(--color-main-background);
    border: 1px solid var(--color-border);
    border-radius: var(--border-radius);
    max-height: 200px;
    overflow-y: auto;
    margin-bottom: 12px;
  }

  .result-section {
    .section-label {
      display: block;
      padding: 8px 12px;
      font-size: 12px;
      font-weight: 600;
      color: var(--color-text-maxcontrast);
      background: var(--color-background-hover);
    }
  }

  .result-item {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 8px 12px;
    cursor: pointer;

    &:hover {
      background: var(--color-background-hover);
    }

    // The arrow keys' result; the real focus stays in the search field.
    &--active {
      background: var(--color-background-hover);
      outline: 2px solid var(--color-main-text);
      outline-offset: -2px;
    }
  }

  .selected-items {
    margin-top: 12px;

    .section-label {
      display: block;
      font-size: 12px;
      font-weight: 600;
      margin-bottom: 8px;
    }
  }

  .chips {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
  }

  .chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 4px 8px;
    background: var(--color-primary-element-light);
    border-radius: var(--border-radius-pill);
    font-size: 13px;

    .remove-btn {
      background: none;
      border: none;
      cursor: pointer;
      font-size: 16px;
      line-height: 1;
      padding: 0;
      margin-left: 2px;
      color: var(--color-text-maxcontrast);

      &:hover {
        color: var(--color-error);
      }
    }
  }
}

.notify-recipients {
  margin-top: 8px;
  margin-bottom: 8px;
  padding: 12px;
  background: var(--color-background-dark);
  border-radius: var(--border-radius);

  .section-label {
    display: block;
    font-size: 12px;
    font-weight: 600;
    margin-bottom: 8px;
    color: var(--color-text-maxcontrast);
  }

  .chips {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin-bottom: 10px;
  }

  .chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 4px 8px;
    background: var(--color-primary-element-light);
    border-radius: var(--border-radius-pill);
    font-size: 13px;

    &--inactive span {
      text-decoration: line-through;
      color: var(--color-text-maxcontrast);
    }

    .remove-btn {
      background: none;
      border: none;
      cursor: pointer;
      font-size: 16px;
      line-height: 1;
      padding: 0;
      margin-left: 2px;
      color: var(--color-text-maxcontrast);

      &:hover {
        color: var(--color-error);
      }
    }
  }

  .creator-warning {
    display: block;
    margin: -4px 0 10px;
    color: var(--color-warning-text, var(--color-warning));
  }

  .search-field {
    margin-bottom: 8px;
  }

  .search-results {
    background: var(--color-main-background);
    border: 1px solid var(--color-border);
    border-radius: var(--border-radius);
    max-height: 200px;
    overflow-y: auto;
  }

  .result-item {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 8px 12px;
    cursor: pointer;

    &:hover {
      background: var(--color-background-hover);
    }

    // The arrow keys' result; the real focus stays in the search field.
    &--active {
      background: var(--color-background-hover);
      outline: 2px solid var(--color-main-text);
      outline-offset: -2px;
    }
  }
}
</style>
