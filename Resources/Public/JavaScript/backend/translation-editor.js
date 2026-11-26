/**
 * Module: @brainappeal/form-storage/backend/translation-editor.js
 *
 * Translation editor of a stored form: renders the translatable texts of all elements (in the
 * order of the form editor), their options and validation messages and the finishers next to
 * the inputs of the chosen target language, and saves the changes via AJAX in one request.
 *
 * Instantiated by TranslateController with the data built by TranslationEditorData.
 */
import { html, render, nothing } from 'lit';
import { unsafeHTML } from 'lit/directives/unsafe-html.js';
import { classMap } from 'lit/directives/class-map.js';
import DOMPurify from 'dompurify';
import AjaxRequest from '@typo3/core/ajax/ajax-request.js';
import DocumentService from '@typo3/core/document-service.js';
import Notification from '@typo3/backend/notification.js';
import Modal from '@typo3/backend/modal.js';
import '@typo3/backend/element/icon-element.js';

const TABLE_ELEMENT = 'tx_formstorage_element';
const TABLE_OPTION = 'tx_formstorage_option';
const TABLE_MESSAGE = 'tx_formstorage_message';
const TABLE_FINISHER = 'tx_formstorage_finisher';

const SELECTORS = {
  editor: '[data-identifier="translationEditor"]',
  loadingIndicator: '[data-identifier="loadingIndicator"]',
  saveButton: '[data-identifier="saveButton"]',
  closeButton: '[data-identifier="closeButton"]',
  languageSwitch: '[data-identifier="languageSwitch"]',
  target: '[data-translation-target]',
  field: '.formstorage-translate-field',
  element: '.formstorage-translate-element',
};

class TranslationEditor {
  /**
   * @param {object} data see TranslateController::indexAction()
   */
  constructor(data) {
    this.data = data;
    this.labels = data.labels || {};
    /** @type {Map<string, string>} "table:uid:column" => value as loaded / last saved */
    this.initialValues = new Map();
    /** @type {Map<string, string>} "table:uid:column" => current value */
    this.currentValues = new Map();
    this.filterUntranslated = false;
    this.searchTerm = '';
    this.saving = false;
    this.ckeditorAvailable = false;

    DocumentService.ready().then(() => this.initialize());
  }

  async initialize() {
    this.container = document.querySelector(SELECTORS.editor);
    if (!this.container) {
      return;
    }
    if (this.data.rteOptions && this.hasRichtextFields()) {
      this.ckeditorAvailable = await import('@typo3/rte-ckeditor/ckeditor5.js').then(() => true).catch(() => false);
    }
    this.collectValues();
    this.container.querySelector(SELECTORS.loadingIndicator)?.remove();
    this.renderEditor();
    this.bindEvents();
    this.updateState();
  }

  /* ------------------------------------------------------------------------------------------ */
  /* data                                                                                       */
  /* ------------------------------------------------------------------------------------------ */

  key(table, uid, column) {
    return table + ':' + uid + ':' + column;
  }

  /**
   * All translatable fields of the form as flat list: { table, uid, column, source, target, kind, label }
   */
  *fields() {
    for (const element of this.data.elements) {
      for (const field of element.fields) {
        yield this.describeField(TABLE_ELEMENT, element.uid, field);
      }
      for (const option of element.options) {
        for (const field of option.fields) {
          yield this.describeField(TABLE_OPTION, option.uid, field, option.value);
        }
      }
      for (const message of element.messages) {
        for (const field of message.fields) {
          yield this.describeField(TABLE_MESSAGE, message.uid, field, String(message.code));
        }
      }
    }
    for (const finisher of this.data.finishers) {
      for (const field of finisher.fields) {
        yield this.describeField(TABLE_FINISHER, finisher.uid, field);
      }
    }
  }

  describeField(table, uid, field, labelOverride) {
    return {
      table,
      uid,
      column: field.name,
      source: field.source,
      target: field.target,
      kind: field.kind,
      label: labelOverride ?? (this.data.fieldLabels[table + '.' + field.name] || field.name),
      key: this.key(table, uid, field.name),
    };
  }

  hasRichtextFields() {
    for (const field of this.fields()) {
      if (field.kind === 'richtext') {
        return true;
      }
    }
    return false;
  }

  collectValues() {
    for (const field of this.fields()) {
      this.initialValues.set(field.key, field.target);
      this.currentValues.set(field.key, field.target);
    }
  }

  isDirty() {
    for (const [key, value] of this.currentValues) {
      if ((this.initialValues.get(key) ?? '') !== value) {
        return true;
      }
    }
    return false;
  }

  /**
   * @returns {object} table => uid => column => value of all changed fields
   */
  collectChangedRecords() {
    const records = {};
    for (const [key, value] of this.currentValues) {
      if ((this.initialValues.get(key) ?? '') === value) {
        continue;
      }
      const [table, uid, column] = key.split(':');
      records[table] ??= {};
      records[table][uid] ??= {};
      records[table][uid][column] = value;
    }
    return records;
  }

  /* ------------------------------------------------------------------------------------------ */
  /* rendering                                                                                  */
  /* ------------------------------------------------------------------------------------------ */

  renderEditor() {
    const elements = this.data.elements;
    const hasContent = elements.some((element) => this.elementHasContent(element)) || this.data.finishers.some((finisher) => finisher.fields.length > 0);
    render(html`
      <div class="formstorage-translate-layout">
        <aside class="formstorage-translate-sidebar">
          <div class="formstorage-translate-languages">
            <div class="formstorage-translate-language">
              <typo3-backend-icon identifier="${this.data.sourceLanguage.flagIcon}" size="small"></typo3-backend-icon>
              <span>${this.data.sourceLanguage.title}</span>
              <small>${this.labels['editor.sourceLanguage']}</small>
            </div>
            <typo3-backend-icon identifier="actions-arrow-right" size="small"></typo3-backend-icon>
            <div class="formstorage-translate-language formstorage-translate-language-target">
              <typo3-backend-icon identifier="${this.data.language.flagIcon}" size="small"></typo3-backend-icon>
              <span>${this.data.language.title}</span>
              <small>${this.labels['editor.targetLanguage']}</small>
            </div>
          </div>
          <div class="formstorage-translate-progress" data-identifier="progress">
            <div class="progress"><div class="progress-bar" role="progressbar" data-identifier="progressBar"></div></div>
            <small data-identifier="progressText"></small>
          </div>
          <h3 class="formstorage-translate-sidebar-title">${this.labels['editor.structure']}</h3>
          <ul class="formstorage-translate-tree" data-identifier="tree">
            ${elements.map((element) => this.renderTreeItem(element))}
            ${this.data.finishers.length > 0 ? html`
              <li class="formstorage-translate-tree-group">
                <typo3-backend-icon identifier="form-finisher" size="small"></typo3-backend-icon>
                <span>${this.labels['editor.finishers']}</span>
              </li>
              ${this.data.finishers.map((finisher) => this.renderTreeItem({
                uid: 'finisher-' + finisher.uid,
                depth: 2,
                icon: finisher.icon,
                title: finisher.label,
                identifier: finisher.identifier,
                fields: finisher.fields,
                options: [],
                messages: [],
              }))}
            ` : nothing}
          </ul>
        </aside>
        <main class="formstorage-translate-main">
          <div class="formstorage-translate-toolbar">
            <div class="formstorage-translate-toolbar-search">
              <typo3-backend-icon identifier="actions-search" size="small"></typo3-backend-icon>
              <input type="search" class="form-control form-control-sm" placeholder="${this.labels['editor.search']}" data-identifier="search" autocomplete="off">
            </div>
            <div class="btn-group btn-group-sm" role="group" data-identifier="filter">
              <button type="button" class="btn btn-default active" data-filter="all">${this.labels['editor.filter.all']}</button>
              <button type="button" class="btn btn-default" data-filter="untranslated">${this.labels['editor.filter.untranslated']}</button>
            </div>
            <small class="formstorage-translate-toolbar-hint text-body-secondary">${this.labels['editor.fallbackHint']}</small>
          </div>
          <div class="formstorage-translate-content" data-identifier="content">
            ${hasContent ? this.renderElements(elements) : html`<div class="callout callout-info">${this.labels['editor.nothingToTranslate']}</div>`}
            ${this.renderFinishers()}
            <div class="callout callout-info formstorage-translate-no-matches" data-identifier="noMatches" hidden>${this.labels['editor.noMatches']}</div>
          </div>
        </main>
      </div>
    `, this.container);
  }

  elementHasContent(element) {
    return element.fields.length > 0 || element.options.length > 0 || element.messages.length > 0;
  }

  renderTreeItem(element) {
    if (!this.elementHasContent(element) && !element.isPage && !element.isRoot) {
      return nothing;
    }
    const classes = {
      'formstorage-translate-tree-item': true,
      'formstorage-translate-tree-page': !!element.isPage,
      'formstorage-translate-tree-root': !!element.isRoot,
    };
    return html`
      <li class="${classMap(classes)}" style="--depth: ${Math.max(0, (element.depth ?? 1) - 1)}" data-tree-target="${element.uid}">
        <button type="button" class="formstorage-translate-tree-button" title="${this.labels['editor.jumpTo']}: ${element.identifier}">
          <typo3-backend-icon identifier="${element.icon}" size="small"></typo3-backend-icon>
          <span class="formstorage-translate-tree-label">${element.isRoot ? this.labels['editor.form'] : element.title}</span>
          <span class="formstorage-translate-tree-count" data-count-for="${element.uid}"></span>
        </button>
      </li>
    `;
  }

  renderElements(elements) {
    const parts = [];
    for (const element of elements) {
      if (element.isPage) {
        parts.push(html`
          <h2 class="formstorage-translate-page-title" id="fst-page-${element.uid}">
            <typo3-backend-icon identifier="${element.icon}" size="small"></typo3-backend-icon>
            <span>${element.title}</span>
            <small class="text-body-secondary">${element.typeLabel}</small>
          </h2>
        `);
      }
      if (this.elementHasContent(element)) {
        parts.push(this.renderElement(element));
      }
    }
    return parts;
  }

  renderElement(element) {
    const searchIndex = [element.title, element.identifier, element.typeLabel].join(' ').toLowerCase();
    const depth = element.isRoot || element.isPage ? 0 : Math.max(0, element.depth - 2);
    return html`
      <section class="formstorage-translate-element" id="fst-el-${element.uid}" data-element="${element.uid}" data-search="${searchIndex}" style="--depth: ${depth}">
        <header class="formstorage-translate-element-header">
          <typo3-backend-icon identifier="${element.icon}" size="small"></typo3-backend-icon>
          <span class="formstorage-translate-element-title">${element.isRoot ? this.labels['editor.form'] : element.title}</span>
          <code class="formstorage-translate-element-identifier">${element.identifier}</code>
          <span class="badge badge-secondary">${element.typeLabel}</span>
          <span class="formstorage-translate-element-count" data-count-for="${element.uid}"></span>
        </header>
        <div class="formstorage-translate-fields">
          ${element.fields.map((field) => this.renderField(this.describeField(TABLE_ELEMENT, element.uid, field)))}
          ${element.options.length > 0 ? html`
            <h4 class="formstorage-translate-group-title">${this.labels['editor.options']}</h4>
            ${element.options.map((option) => option.fields.map((field) => this.renderField(
              this.describeField(TABLE_OPTION, option.uid, field, this.labels['editor.option'] + ' ' + option.value)
            )))}
          ` : nothing}
          ${element.messages.length > 0 ? html`
            <h4 class="formstorage-translate-group-title">${this.labels['editor.messages']}</h4>
            ${element.messages.map((message) => message.fields.map((field) => this.renderField(
              this.describeField(TABLE_MESSAGE, message.uid, field, this.labels['editor.message'] + ' (' + this.labels['editor.errorCode'] + ' ' + message.code + ')')
            )))}
          ` : nothing}
        </div>
      </section>
    `;
  }

  renderFinishers() {
    const finishers = this.data.finishers.filter((finisher) => finisher.fields.length > 0);
    if (finishers.length === 0) {
      return nothing;
    }
    return html`
      <h2 class="formstorage-translate-page-title" id="fst-finishers">
        <typo3-backend-icon identifier="form-finisher" size="small"></typo3-backend-icon>
        <span>${this.labels['editor.finishers']}</span>
      </h2>
      ${finishers.map((finisher) => html`
        <section class="formstorage-translate-element" id="fst-el-finisher-${finisher.uid}" data-element="finisher-${finisher.uid}" data-search="${(finisher.label + ' ' + finisher.identifier).toLowerCase()}" style="--depth: 0">
          <header class="formstorage-translate-element-header">
            <typo3-backend-icon identifier="${finisher.icon}" size="small"></typo3-backend-icon>
            <span class="formstorage-translate-element-title">${finisher.label}</span>
            <code class="formstorage-translate-element-identifier">${finisher.identifier}</code>
            <span class="formstorage-translate-element-count" data-count-for="finisher-${finisher.uid}"></span>
          </header>
          <div class="formstorage-translate-fields">
            ${finisher.fields.map((field) => this.renderField(this.describeField(TABLE_FINISHER, finisher.uid, field)))}
          </div>
        </section>
      `)}
    `;
  }

  renderField(field) {
    return html`
      <div class="formstorage-translate-field" data-key="${field.key}" data-kind="${field.kind}">
        <div class="formstorage-translate-field-label">${field.label}</div>
        <div class="formstorage-translate-field-source" lang="">
          ${this.renderSource(field)}
        </div>
        <div class="formstorage-translate-field-actions">
          <button type="button" class="btn btn-default btn-sm" data-action="copy" data-key="${field.key}" title="${this.labels['editor.copySource']}">
            <typo3-backend-icon identifier="actions-arrow-right" size="small"></typo3-backend-icon>
          </button>
          <button type="button" class="btn btn-default btn-sm" data-action="clear" data-key="${field.key}" title="${this.labels['editor.clear']}">
            <typo3-backend-icon identifier="actions-close" size="small"></typo3-backend-icon>
          </button>
        </div>
        <div class="formstorage-translate-field-target" data-target-wrapper="${field.key}">
          ${this.renderTarget(field)}
        </div>
      </div>
    `;
  }

  renderSource(field) {
    if (field.kind === 'richtext') {
      return html`<div class="formstorage-translate-source-html">${unsafeHTML(DOMPurify.sanitize(field.source))}</div>`;
    }
    return html`<div class="formstorage-translate-source-text">${field.source}</div>`;
  }

  renderTarget(field) {
    const attributes = { table: field.table, uid: field.uid, column: field.column };
    if (field.kind === 'input') {
      return html`<input type="text" class="form-control" .value="${field.target}" placeholder="${field.source}"
        data-translation-target="${field.key}" data-table="${attributes.table}" data-uid="${attributes.uid}" data-column="${attributes.column}">`;
    }
    const rows = field.kind === 'richtext' ? 6 : Math.min(8, Math.max(2, field.source.split('\n').length));
    const textarea = html`<textarea class="form-control" rows="${rows}" .value="${field.target}" placeholder="${field.kind === 'richtext' ? '' : field.source}"
      data-translation-target="${field.key}" data-table="${attributes.table}" data-uid="${attributes.uid}" data-column="${attributes.column}"
      slot="${field.kind === 'richtext' && this.ckeditorAvailable ? 'textarea' : nothing}"></textarea>`;
    if (field.kind === 'richtext' && this.ckeditorAvailable) {
      return html`<typo3-rte-ckeditor-ckeditor5 .options="${this.data.rteOptions}">${textarea}</typo3-rte-ckeditor-ckeditor5>`;
    }
    return textarea;
  }

  /* ------------------------------------------------------------------------------------------ */
  /* events                                                                                     */
  /* ------------------------------------------------------------------------------------------ */

  bindEvents() {
    this.container.addEventListener('input', (event) => this.onTargetChanged(event));
    this.container.addEventListener('change', (event) => this.onTargetChanged(event));
    this.container.addEventListener('click', (event) => this.onClick(event));
    this.container.querySelector('[data-identifier="search"]')?.addEventListener('input', (event) => {
      this.searchTerm = event.target.value.trim().toLowerCase();
      this.applyFilter();
    });

    document.querySelector(SELECTORS.saveButton)?.addEventListener('click', (event) => {
      event.preventDefault();
      this.save();
    });
    document.querySelector(SELECTORS.closeButton)?.addEventListener('click', (event) => this.confirmLeave(event));
    document.querySelectorAll(SELECTORS.languageSwitch).forEach((link) => {
      link.addEventListener('click', (event) => this.confirmLeave(event));
    });
    window.addEventListener('beforeunload', (event) => {
      if (this.isDirty() && !this.saving) {
        event.preventDefault();
        event.returnValue = '';
      }
    });
    document.addEventListener('keydown', (event) => {
      if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
        event.preventDefault();
        this.save();
      }
    });
  }

  onTargetChanged(event) {
    const target = event.target;
    if (!(target instanceof HTMLElement) || !target.matches(SELECTORS.target)) {
      return;
    }
    const key = target.dataset.translationTarget;
    this.currentValues.set(key, target.value);
    this.updateField(key);
    this.updateState();
  }

  onClick(event) {
    const actionButton = event.target.closest('[data-action]');
    if (actionButton) {
      const key = actionButton.dataset.key;
      const field = this.findField(key);
      if (!field) {
        return;
      }
      this.setTargetValue(field, actionButton.dataset.action === 'copy' ? field.source : '');
      return;
    }
    const treeButton = event.target.closest('[data-tree-target]');
    if (treeButton) {
      this.jumpTo(treeButton.dataset.treeTarget);
      return;
    }
    const filterButton = event.target.closest('[data-filter]');
    if (filterButton) {
      this.filterUntranslated = filterButton.dataset.filter === 'untranslated';
      filterButton.parentElement.querySelectorAll('[data-filter]').forEach((button) => {
        button.classList.toggle('active', button === filterButton);
      });
      this.applyFilter();
    }
  }

  confirmLeave(event) {
    if (!this.isDirty()) {
      return;
    }
    event.preventDefault();
    const href = event.currentTarget.getAttribute('href');
    const modal = Modal.confirm(this.labels['editor.title'], this.labels['editor.unsavedChanges']);
    modal.addEventListener('confirm.button.ok', () => {
      this.initialValues = new Map(this.currentValues);
      modal.hideModal();
      if (href) {
        window.location.href = href;
      }
    });
    modal.addEventListener('confirm.button.cancel', () => modal.hideModal());
  }

  findField(key) {
    for (const field of this.fields()) {
      if (field.key === key) {
        return field;
      }
    }
    return null;
  }

  setTargetValue(field, value) {
    const wrapper = this.container.querySelector('[data-target-wrapper="' + CSS.escape(field.key) + '"]');
    const target = wrapper?.querySelector(SELECTORS.target);
    if (!target) {
      return;
    }
    const editorInstance = wrapper.querySelector('.ck-editor__editable')?.ckeditorInstance;
    if (editorInstance) {
      editorInstance.setData(value);
    } else if (field.kind === 'richtext' && this.ckeditorAvailable) {
      // the editor is not ready yet: rebuild the component with the new content
      target.value = value;
      render(this.renderTarget({ ...field, target: value }), wrapper);
    } else {
      target.value = value;
      target.focus();
    }
    this.currentValues.set(field.key, value);
    this.updateField(field.key);
    this.updateState();
  }

  jumpTo(elementId) {
    const element = this.container.querySelector('[data-element="' + CSS.escape(String(elementId)) + '"]')
      || this.container.querySelector('#fst-page-' + CSS.escape(String(elementId)));
    if (!element) {
      return;
    }
    if (element.hidden) {
      // the element is hidden by the filter: show everything again
      this.searchTerm = '';
      this.filterUntranslated = false;
      const search = this.container.querySelector('[data-identifier="search"]');
      if (search) {
        search.value = '';
      }
      this.container.querySelectorAll('[data-filter]').forEach((button) => {
        button.classList.toggle('active', button.dataset.filter === 'all');
      });
      this.applyFilter();
    }
    element.scrollIntoView({ behavior: 'smooth', block: 'start' });
    element.querySelector(SELECTORS.target)?.focus({ preventScroll: true });
    this.container.querySelectorAll('[data-tree-target]').forEach((item) => {
      item.classList.toggle('active', item.dataset.treeTarget === String(elementId));
    });
  }

  /* ------------------------------------------------------------------------------------------ */
  /* state                                                                                      */
  /* ------------------------------------------------------------------------------------------ */

  updateField(key) {
    const row = this.container.querySelector('[data-key="' + CSS.escape(key) + '"]' + SELECTORS.field);
    if (!row) {
      return;
    }
    const value = this.currentValues.get(key) ?? '';
    row.classList.toggle('is-translated', value.trim() !== '');
    row.classList.toggle('is-changed', (this.initialValues.get(key) ?? '') !== value);
  }

  updateState() {
    let total = 0;
    let translated = 0;
    const counts = {};
    for (const field of this.fields()) {
      const value = (this.currentValues.get(field.key) ?? '').trim();
      total++;
      const elementId = field.table === TABLE_FINISHER ? 'finisher-' + field.uid : this.elementIdOf(field);
      counts[elementId] ??= { total: 0, translated: 0 };
      counts[elementId].total++;
      if (value !== '') {
        translated++;
        counts[elementId].translated++;
      }
    }
    for (const [key] of this.currentValues) {
      this.updateField(key);
    }
    const bar = this.container.querySelector('[data-identifier="progressBar"]');
    const text = this.container.querySelector('[data-identifier="progressText"]');
    const percent = total > 0 ? Math.round((translated / total) * 100) : 0;
    if (bar) {
      bar.style.width = percent + '%';
      bar.setAttribute('aria-valuenow', String(percent));
      bar.classList.toggle('bg-success', percent === 100);
    }
    if (text) {
      text.textContent = this.format(this.labels['editor.progress'], translated, total);
    }
    this.container.querySelectorAll('[data-count-for]').forEach((node) => {
      const count = counts[node.dataset.countFor];
      node.textContent = count ? this.format(this.labels['editor.translatedCount'], count.translated, count.total) : '';
      node.classList.toggle('is-complete', !!count && count.translated === count.total);
    });
    const dirty = this.isDirty();
    this.container.classList.toggle('is-dirty', dirty);
    const saveButton = document.querySelector(SELECTORS.saveButton);
    if (saveButton) {
      saveButton.classList.toggle('btn-primary', dirty);
    }
    if (this.filterUntranslated) {
      this.applyFilter();
    }
  }

  elementIdOf(field) {
    if (field.table === TABLE_ELEMENT) {
      return field.uid;
    }
    for (const element of this.data.elements) {
      const list = field.table === TABLE_OPTION ? element.options : element.messages;
      if (list.some((item) => item.uid === field.uid)) {
        return element.uid;
      }
    }
    return field.uid;
  }

  applyFilter() {
    let visible = 0;
    this.container.querySelectorAll(SELECTORS.element).forEach((element) => {
      let visibleFields = 0;
      element.querySelectorAll(SELECTORS.field).forEach((field) => {
        const hide = this.filterUntranslated && field.classList.contains('is-translated');
        field.hidden = hide;
        if (!hide) {
          visibleFields++;
        }
      });
      const matchesSearch = this.searchTerm === '' || (element.dataset.search || '').includes(this.searchTerm);
      element.hidden = !matchesSearch || visibleFields === 0;
      if (!element.hidden) {
        visible++;
      }
    });
    this.container.querySelectorAll('.formstorage-translate-page-title').forEach((title) => {
      // hide page titles without any visible element until the next title
      let sibling = title.nextElementSibling;
      let hasVisible = false;
      while (sibling && !sibling.classList.contains('formstorage-translate-page-title')) {
        if (sibling.matches(SELECTORS.element) && !sibling.hidden) {
          hasVisible = true;
          break;
        }
        sibling = sibling.nextElementSibling;
      }
      title.hidden = !hasVisible && (this.searchTerm !== '' || this.filterUntranslated);
    });
    const noMatches = this.container.querySelector('[data-identifier="noMatches"]');
    if (noMatches) {
      noMatches.hidden = visible > 0 || (this.searchTerm === '' && !this.filterUntranslated);
    }
    this.container.classList.toggle('is-filtered', this.searchTerm !== '' || this.filterUntranslated);
  }

  /* ------------------------------------------------------------------------------------------ */
  /* persistence                                                                                */
  /* ------------------------------------------------------------------------------------------ */

  async save() {
    if (this.saving) {
      return;
    }
    const records = this.collectChangedRecords();
    if (Object.keys(records).length === 0 && this.data.language.translated) {
      Notification.info(this.labels['editor.save.success.title'], this.labels['editor.save.nothingChanged'], 3);
      return;
    }
    this.saving = true;
    this.container.classList.add('is-saving');
    try {
      const response = await new AjaxRequest(TYPO3.settings.ajaxUrls.form_storage_translate_save).post(
        JSON.stringify({ form: this.data.form.uid, language: this.data.language.uid, records }),
        { headers: { 'Content-Type': 'application/json' } }
      );
      const result = await response.resolve();
      if (!result.success) {
        throw new Error(result.message || '');
      }
      this.initialValues = new Map(this.currentValues);
      this.data.language.translated = true;
      Notification.success(this.labels['editor.save.success.title'], this.labels['editor.save.success.message'], 3);
    } catch (error) {
      let message = error?.message || '';
      if (error?.response) {
        try {
          const body = await error.response.json();
          message = body.message || message;
        } catch (ignore) {
          // keep the generic message
        }
      }
      Notification.error(this.labels['editor.save.error.title'], (this.labels['editor.save.error.message'] + ' ' + message).trim());
    } finally {
      this.saving = false;
      this.container.classList.remove('is-saving');
      this.updateState();
    }
  }

  /* ------------------------------------------------------------------------------------------ */
  /* helpers                                                                                    */
  /* ------------------------------------------------------------------------------------------ */

  format(template, ...values) {
    let result = template || '';
    values.forEach((value, index) => {
      result = result.replace('%' + (index + 1) + '$s', String(value));
    });
    return result;
  }
}

export default TranslationEditor;
