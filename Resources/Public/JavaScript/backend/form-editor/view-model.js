/**
 * Module: @brainappeal/form-storage/backend/form-editor/view-model.js
 *
 * Additional view model of the form editor (registered via
 * formEditor.dynamicJavaScriptModules.additionalViewModelModules): renders the inspector editor
 * "Inspector-AutocompleteEditor", which composes the HTML autocomplete attribute of a form element
 * ("[section-*] [billing|shipping] [home|work|mobile|fax|pager] token") from four controls.
 * The rules mirror BrainAppeal\FormStorage\Mapping\AutocompleteAttribute.
 */
import * as Helper from '@typo3/form/backend/form-editor/helper.js';

const TEMPLATE_NAME = 'Inspector-AutocompleteEditor';
const SECTION_PREFIX = 'section-';
const TYPES = ['billing', 'shipping'];
const PURPOSES = ['home', 'work', 'mobile', 'fax', 'pager'];
const STANDALONE_TOKENS = ['on', 'off'];
const TOKENS_WITH_PURPOSE = ['email', 'impp', 'tel'];
const TOKENS_WITHOUT_SECTION = [
  'nickname', 'sex', 'impp', 'url', 'organization-title',
  'username', 'new-password', 'current-password', 'one-time-code',
  'bday', 'bday-day', 'bday-month', 'bday-year', 'language', 'photo',
];
const TOKENS_WITHOUT_TYPE = [
  'nickname', 'sex', 'impp', 'url', 'organization-title',
  'tel-country-code', 'tel-area-code', 'tel-national', 'tel-local',
  'tel-local-prefix', 'tel-local-suffix', 'tel-extension',
  'username', 'new-password', 'current-password', 'one-time-code',
  'bday', 'bday-day', 'bday-month', 'bday-year', 'language', 'photo',
];

let formEditorApp = null;

function getFormEditorApp() {
  return formEditorApp;
}

function getPublisherSubscriber() {
  return getFormEditorApp().getPublisherSubscriber();
}

function getUtility() {
  return getFormEditorApp().getUtility();
}

function getCurrentlySelectedFormElement() {
  return getFormEditorApp().getCurrentlySelectedFormElement();
}

function getTemplatePropertyElement(name, editorHtml) {
  return Helper.getTemplatePropertyElement(name, editorHtml);
}

/**
 * Builds the attribute value; parts not allowed for the token are dropped.
 */
export function compose(token, section = '', type = '', purpose = '') {
  token = (token || '').trim();
  if (token === '') {
    return '';
  }
  if (STANDALONE_TOKENS.includes(token)) {
    return token;
  }
  const parts = [];
  section = (section || '').trim();
  if (section !== '' && !TOKENS_WITHOUT_SECTION.includes(token)) {
    parts.push(SECTION_PREFIX + section);
  }
  if (TYPES.includes(type) && !TOKENS_WITHOUT_TYPE.includes(token)) {
    parts.push(type);
  }
  if (PURPOSES.includes(purpose) && TOKENS_WITH_PURPOSE.includes(token)) {
    parts.push(purpose);
  }
  parts.push(token);
  return parts.join(' ');
}

/**
 * Splits an attribute value into its parts; null when the value is not in the canonical form.
 */
export function parse(value) {
  const parts = { token: '', section: '', type: '', purpose: '' };
  const words = (value || '').trim().split(/\s+/).filter((word) => word !== '');
  for (const word of words) {
    if (parts.section === '' && word.startsWith(SECTION_PREFIX) && word.length > SECTION_PREFIX.length) {
      parts.section = word.substring(SECTION_PREFIX.length);
    } else if (parts.type === '' && TYPES.includes(word)) {
      parts.type = word;
    } else if (parts.purpose === '' && PURPOSES.includes(word)) {
      parts.purpose = word;
    } else if (parts.token === '') {
      parts.token = word;
    } else {
      return null;
    }
  }
  if (parts.token === '' || compose(parts.token, parts.section, parts.type, parts.purpose) !== value.trim()) {
    return null;
  }
  return parts;
}

/**
 * @param {string[]} values
 * @param {Array<{value: string, label: string}>} options
 */
function fillSelect(select, options, emptyLabel, selectedValue) {
  select.replaceChildren();
  select.append(new Option(emptyLabel, '', false, selectedValue === ''));
  for (const option of options) {
    select.append(new Option(option.label, option.value, false, option.value === selectedValue));
  }
}

function fillTokenSelect(select, tokenGroups, emptyLabel, selectedValue, rootOnly) {
  select.replaceChildren();
  select.append(new Option(emptyLabel, '', false, selectedValue === ''));
  let found = selectedValue === '';
  for (const group of tokenGroups) {
    const options = (group.selectOptions || []).filter((option) => !rootOnly || STANDALONE_TOKENS.includes(option.value));
    if (options.length === 0) {
      continue;
    }
    const optgroup = document.createElement('optgroup');
    optgroup.label = group.label;
    for (const option of options) {
      const selected = option.value === selectedValue;
      found = found || selected;
      optgroup.append(new Option(option.label, option.value, false, selected));
    }
    select.append(optgroup);
  }
  if (!found && selectedValue !== '') {
    // keep unknown tokens selectable so that nothing gets lost
    select.append(new Option(selectedValue, selectedValue, false, true));
  }
}

/**
 * @param {object} editorConfiguration
 * @param {HTMLElement} editorHtml
 * @param {string|undefined} collectionElementIdentifier
 * @param {string|undefined} collectionName
 */
function renderAutocompleteEditor(editorConfiguration, editorHtml, collectionElementIdentifier, collectionName) {
  const utility = getUtility();
  const propertyPath = getFormEditorApp().buildPropertyPath(editorConfiguration.propertyPath, collectionElementIdentifier, collectionName);
  const rootOnly = editorConfiguration.rootOnly === true;

  const setText = (name, text) => {
    const node = getTemplatePropertyElement(name, editorHtml);
    if (node) {
      node.textContent = text || '';
    }
  };
  setText('label', editorConfiguration.label);
  setText('description', editorConfiguration.description);
  setText('purposeLabel', editorConfiguration.purposeLabel);
  setText('typeLabel', editorConfiguration.typeLabel);
  setText('sectionLabel', editorConfiguration.sectionLabel);
  setText('sectionDescription', editorConfiguration.sectionDescription);
  setText('rawLabel', editorConfiguration.rawLabel);
  setText('rawDescription', editorConfiguration.rawDescription);

  const tokenSelect = getTemplatePropertyElement('token', editorHtml);
  const purposeSelect = getTemplatePropertyElement('purpose', editorHtml);
  const typeSelect = getTemplatePropertyElement('type', editorHtml);
  const sectionInput = getTemplatePropertyElement('section', editorHtml);
  const rawInput = getTemplatePropertyElement('raw', editorHtml);
  const details = getTemplatePropertyElement('details', editorHtml);
  const groups = {
    purpose: getTemplatePropertyElement('purposeGroup', editorHtml),
    type: getTemplatePropertyElement('typeGroup', editorHtml),
    section: getTemplatePropertyElement('sectionGroup', editorHtml),
    raw: getTemplatePropertyElement('rawGroup', editorHtml),
  };
  const preview = getTemplatePropertyElement('preview', editorHtml);

  const currentValue = getCurrentlySelectedFormElement().get(propertyPath);
  const raw = utility.isNonEmptyString(currentValue) ? currentValue : '';
  const parsed = raw === '' ? { token: '', section: '', type: '', purpose: '' } : parse(raw);
  const state = parsed ?? { token: '', section: '', type: '', purpose: '' };
  const isCustom = parsed === null;

  const tokenGroups = Array.isArray(editorConfiguration.tokenGroups) ? editorConfiguration.tokenGroups : Object.values(editorConfiguration.tokenGroups || {});
  fillTokenSelect(tokenSelect, tokenGroups, editorConfiguration.emptyOptionLabel || '', state.token, rootOnly);
  fillSelect(purposeSelect, Object.values(editorConfiguration.purposeSelect?.selectOptions || {}), editorConfiguration.emptyOptionLabel || '', state.purpose);
  fillSelect(typeSelect, Object.values(editorConfiguration.typeSelect?.selectOptions || {}), editorConfiguration.emptyOptionLabel || '', state.type);
  sectionInput.value = state.section;
  rawInput.value = raw;

  const updateVisibility = () => {
    const token = state.token;
    const standalone = token === '' || STANDALONE_TOKENS.includes(token) || rootOnly;
    details.hidden = standalone || isCustom;
    groups.purpose.hidden = !TOKENS_WITH_PURPOSE.includes(token);
    groups.type.hidden = TOKENS_WITHOUT_TYPE.includes(token);
    groups.section.hidden = TOKENS_WITHOUT_SECTION.includes(token);
    groups.raw.hidden = !isCustom;
    tokenSelect.closest('.form-group').hidden = isCustom;
    const value = isCustom ? rawInput.value : compose(state.token, state.section, state.type, state.purpose);
    preview.textContent = value !== '' ? (editorConfiguration.previewLabel || '') + ': autocomplete="' + value + '"' : '';
  };

  const persist = (value) => {
    if (editorConfiguration.doNotSetIfPropertyValueIsEmpty && !utility.isNonEmptyString(value)) {
      getCurrentlySelectedFormElement().unset(propertyPath);
    } else {
      getCurrentlySelectedFormElement().set(propertyPath, value);
    }
    updateVisibility();
  };

  tokenSelect.addEventListener('change', () => {
    state.token = tokenSelect.value;
    persist(compose(state.token, state.section, state.type, state.purpose));
  });
  purposeSelect.addEventListener('change', () => {
    state.purpose = purposeSelect.value;
    persist(compose(state.token, state.section, state.type, state.purpose));
  });
  typeSelect.addEventListener('change', () => {
    state.type = typeSelect.value;
    persist(compose(state.token, state.section, state.type, state.purpose));
  });
  const onSectionChanged = () => {
    state.section = sectionInput.value.replace(/[^a-zA-Z0-9_-]/g, '');
    if (sectionInput.value !== state.section) {
      sectionInput.value = state.section;
    }
    persist(compose(state.token, state.section, state.type, state.purpose));
  };
  sectionInput.addEventListener('keyup', onSectionChanged);
  sectionInput.addEventListener('paste', () => window.setTimeout(onSectionChanged, 0));
  const onRawChanged = () => persist(rawInput.value.trim());
  rawInput.addEventListener('keyup', onRawChanged);
  rawInput.addEventListener('paste', () => window.setTimeout(onRawChanged, 0));

  updateVisibility();
}

function subscribeEvents() {
  getPublisherSubscriber().subscribe('view/inspector/editor/insert/perform', (topic, args) => {
    const [editorConfiguration, editorHtml, collectionElementIdentifier, collectionName] = args;
    if (editorConfiguration?.templateName === TEMPLATE_NAME) {
      renderAutocompleteEditor(editorConfiguration, editorHtml, collectionElementIdentifier, collectionName);
    }
  });
}

/**
 * @param {object} app the form editor application
 */
export function bootstrap(app) {
  formEditorApp = app;
  Helper.bootstrap(app);
  subscribeEvents();
}
