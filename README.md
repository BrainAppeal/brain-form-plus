# brain_form_storage – structured form storage for EXT:form

Stores TYPO3 EXT:form database definitions as structured, translatable records instead of the
JSON blob in `form_definition.configuration`:

| Table | Content |
| --- | --- |
| `form_definition` (core) | head record: identifier, label, permissions, references (unchanged); `configuration` keeps a complete copy of the default language definition |
| `tx_formstorage_element` | one row per element incl. the form itself (type `Form`) and pages: identifier, type, label, group label (`properties.groupLabel`, title above a single checkbox), default value, placeholder, description, static text, button labels, mandatory flag, CSS classes, autocomplete attribute (see below); everything else as JSON (`configuration`, `validators`, `variants`) |
| `tx_formstorage_option` | options of select, radio and checkbox elements (value, label) |
| `tx_formstorage_message` | custom validation error messages (code, message) |
| `tx_formstorage_finisher` | finishers (identifier, subject, message, remaining options as JSON) |

Label, placeholder, description, default value, static text, button labels, option labels,
validation messages and finisher subject/message are **translatable records**. Translations are
created in the list module like any other TYPO3 record and overlaid in the frontend according to
the site language and its fallback chain. EXT:form's own XLF based translation keeps working on
top of it.

Requirements: TYPO3 14.3, EXT:form.

## Element settings (the former powermail field settings)

Besides the texts, `tx_formstorage_element` has editable columns on the "Settings" tab. They are
not translatable and are the single source of truth for the corresponding part of the definition;
the JSON columns never contain these values:

| Column | Definition | Notes |
| --- | --- | --- |
| `mandatory` | `validators[]: NotEmpty` + `properties.fluidAdditionalAttributes.required` | same as "Required field" in the form editor; unchecking removes both |
| `css_class` | `properties.cssClass` (form root and pages: `renderingOptions.cssClass`, they have no properties) | *additional* classes of the element wrapper, rendered by the sitepackage templates next to the default classes (`containerClassAttribute` etc.) of the element type; `nolabel` on a page hides its title (powermail behaviour) |
| `autocomplete_token`, `autocomplete_section`, `autocomplete_type`, `autocomplete_purpose` | `properties.fluidAdditionalAttributes.autocomplete` (form root and pages: `renderingOptions.fluidAdditionalAttributes.autocomplete`) | composed as `section-<section> <type> <purpose> <token>`, parts not allowed for the token are dropped (`BrainAppeal\FormStorage\Mapping\AutocompleteAttribute`); values that are not in this canonical form (e.g. `username webauthn`) stay in the JSON column |

Records written before these columns existed still carry the values in the JSON columns; the
frontend keeps working, but the checkbox/fields in the backend are empty until the form is saved
again in the form editor or normalized once:

```bash
vendor/bin/typo3 form-storage:convert --resave
```

## How it works

* `StructuredDatabaseStorageAdapter` decorates the core `DatabaseStorageAdapter`
  (`TYPO3\CMS\Form\Storage\DatabaseStorageAdapter`). Form manager, form editor, plugin
  FlexForm, reference index and permissions keep working unchanged because the
  `form_definition` head record stays in place.
* `form_definition.configuration` is a **copy** of the structured records (default language):
  the form editor writes it on save, the DataHandler hook rewrites it once per DataHandler run
  after records were changed in the list module or by the translate dialog (`JsonMirror`).
  Reads always prefer the structured records; the JSON is only used for forms without
  structured records (see below) and keeps the forms working when this extension is removed.
* Saving in the form editor synchronises the structured rows via DataHandler. Elements are
  matched by identifier, options by value, messages by code and finishers by identifier and
  position, so translations of unchanged records survive edits.
* Frontend reads are cached (`brain_form_storage` cache, flushed on every change of the
  structured records and on "flush all caches").
* Forms without structured records (created before this extension was installed) are served
  from the JSON column until they are saved in the editor or converted:

```bash
# JSON blob => structured records (all forms or --uid=…), --dry-run shows what would happen
vendor/bin/typo3 form-storage:convert
# refresh the JSON copy and remove the structured records, e.g. before uninstalling this extension
vendor/bin/typo3 form-storage:convert --to-json
```

## Extension configuration

* `storagePid` (default `0`): page uid (usually a system folder) where the structured records of
  forms created in the form editor are stored. `0` = root level. Once a form has records, later
  saves keep them on that page.
* `migrateToPowermailPage` (default `1`): records of forms migrated by `brain_powermail2form` are
  stored on the page of the original powermail form (e.g. the folder holding the powermail
  fields), so the editors who could maintain the powermail form can translate the new one.
  Set to `0` to use `storagePid` for migrated forms as well.

TYPO3 keeps `form_definition` records on the root level regardless.

## Translating a form

Open the form in the form editor and use the **Translate** drop down in the doc header (top
right). It lists the site languages of the storage page ("Edit translation" for languages that
already have records, "Create translation" for the others) and opens the **translation editor**
(route `form_storage_translate`, `TranslateController`, JavaScript module
`Resources/Public/JavaScript/backend/translation-editor.js`):

* left: the structure of the form as in the form editor (form, steps, elements with their type
  icons, finishers) with a translated/total counter per element; clicking an entry scrolls to it
* main area: one card per element in the order of the form, each translatable text with the
  default language on the left and the translation input on the right (plain input, textarea for
  multi-line/HTML texts, CKEditor for static texts and finisher messages), followed by the
  options and validation messages of the element; finishers (mail subjects and bodies) at the end
* toolbar: text filter, "Untranslated only" switch, progress bar
* per field: "copy default text" and "remove translation" buttons; a green bar marks translated
  fields, an orange bar unsaved changes
* doc header: Save (also Ctrl/Cmd+S), Close, language switch; leaving with unsaved changes asks
  for confirmation

Only texts that exist in the default language are listed (an element without any text is
skipped). Saving (`form_storage_translate_save`, AJAX) localizes all element/option/message/
finisher records of the form that have no record in that language yet (regular DataHandler
localization) and stores the submitted values in one DataHandler run: non-empty values get the
"custom" state, emptied values fall back to the "parent" state and follow the default language
again. The frontend uses the translation of the current site language, falling back along the
configured fallback chain; empty translated fields fall back to the default language.

Required permissions for editors: access to the form module and `form_definition` (as for any
database form), `tables_select` / `tables_modify` for `tx_formstorage_element`,
`tx_formstorage_option`, `tx_formstorage_message`, `tx_formstorage_finisher`, the language in
"allowed languages" and editing rights on the storage page (records on the root level are
editable without a page mount thanks to `ignoreRootLevelRestriction`). The same permissions
are needed to save a form in the form editor, because the structured rows are written with
the permissions of the current user.

Alternatively the records can be localized and edited in the list module like any other
record (FormEngine shows the translatable columns on the "Texts" tab). Programmatic access:
`BrainAppeal\FormStorage\Translation\FormTranslator::translateForm()`.

## Element settings in the form editor

The form set `Configuration/Form/FormStorage/config.yaml` (auto-discovered, priority 100) adds
inspector editors for the dedicated columns to the form editor:

* **Autocomplete (autofill)** – `Inspector-AutocompleteEditor` (partial
  `Resources/Private/Backend/Partials/FormEditor/Inspector/AutocompleteEditor.fluid.html`,
  JavaScript `Resources/Public/JavaScript/backend/form-editor/view-model.js`, registered as
  additional view model module): token select with all autofill tokens grouped as in the TCA,
  plus purpose (home, work, …), address type (billing/shipping) and section fields that are only
  shown when the chosen token allows them. The composed attribute is previewed below the fields.
  It replaces the core single select editor (`editors.600`), which only offers a type specific
  subset of tokens and therefore showed "None" for values like `tel-national` on a text field.
  Values that are not in the canonical form (e.g. `username webauthn`) are shown in a
  "Custom value" input and kept as they are. The core `selectOptions` of the replaced editor are
  removed with `selectOptions: null`; otherwise the save validation of the form editor would only
  accept the core subset.
* **CSS classes** – `Inspector-TextEditor` on `properties.cssClass` (form and steps:
  `renderingOptions.cssClass`), `editors.650` (form `310`, steps `450`).
* **Autocomplete (whole form)** – on/off for the form tag (`renderingOptions.fluidAdditionalAttributes.autocomplete`).

"Mandatory" is covered by the core "Field required" editor. Labels live in
`Resources/Private/Language/locallang_form_editor.xlf` (registered as form editor translation
file; the token labels are copies of the TCA labels because form editor labels cannot reference
other translation files).

## powermail migration

When `brainappeal/brain-powermail2form` is installed, localized powermail records (field titles,
placeholders, descriptions, option labels, mandatory texts, page titles, submit button
labels and localized plugin mail texts) are migrated automatically as translations of the
new form (`PowermailTranslationListener` listening to `AfterFormMigratedEvent`).

## Limitations

* The form editor itself edits the default language only; translations are maintained in the
  translation editor or FormEngine (see above). Elements removed in the editor lose their
  translations (DataHandler deletes them together with the default record).
* Non-string default values (e.g. multi select defaults) and all other structural properties
  are not translatable; they live in the JSON columns.
* After uninstalling the extension the forms run from the JSON copy in the default language;
  the record based translations are no longer applied (`form-storage:convert --to-json`
  removes the orphaned records beforehand).

## Development

```bash
vendor/bin/phpunit -c packages/brain_form_storage/phpunit.xml
vendor/bin/phpstan analyse -c .phpstan.neon packages/brain_form_storage
```
