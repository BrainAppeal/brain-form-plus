# brain_form_storage – structured form storage for EXT:form

Replaces the JSON blob of the TYPO3 EXT:form database storage (`form_definition.configuration`)
with structured, translatable records:

| Table | Content |
| --- | --- |
| `form_definition` (core) | head record: identifier, label, permissions, references (unchanged) |
| `tx_formstorage_element` | one row per element incl. the form itself (type `Form`) and pages: identifier, type, label, default value, placeholder, description, static text, button labels; everything else as JSON (`configuration`, `validators`, `variants`) |
| `tx_formstorage_option` | options of select, radio and checkbox elements (value, label) |
| `tx_formstorage_message` | custom validation error messages (code, message) |
| `tx_formstorage_finisher` | finishers (identifier, subject, message, remaining options as JSON) |

Label, placeholder, description, default value, static text, button labels, option labels,
validation messages and finisher subject/message are **translatable records**. Translations are
created in the list module like any other TYPO3 record and overlaid in the frontend according to
the site language and its fallback chain. EXT:form's own XLF based translation keeps working on
top of it.

Requirements: TYPO3 14.3, EXT:form.

## How it works

* `StructuredDatabaseStorageAdapter` decorates the core `DatabaseStorageAdapter`
  (`TYPO3\CMS\Form\Storage\DatabaseStorageAdapter`). Form manager, form editor, plugin
  FlexForm, reference index and permissions keep working unchanged because the
  `form_definition` head record stays in place; only `configuration` becomes a slim stub.
* Saving in the form editor synchronises the structured rows via DataHandler. Elements are
  matched by identifier, options by value, messages by code and finishers by identifier and
  position, so translations of unchanged records survive edits.
* Frontend reads are cached (`brain_form_storage` cache, flushed on every change of the
  structured records and on "flush all caches").
* Forms that still carry their full definition in the JSON column (created before this
  extension was installed) are served from the JSON until they are saved in the editor or
  converted:

```bash
# JSON blob => structured records (all forms or --uid=…), --dry-run shows what would happen
vendor/bin/typo3 form-storage:convert
# structured records => JSON blob, e.g. before uninstalling this extension
vendor/bin/typo3 form-storage:convert --to-json
```

## Extension configuration

`storagePid` (default `0`): page uid of a system folder where the structured records are
stored. Editors need access to that folder (and to the four tables) to translate forms in the
list module; the form editor itself is not affected. Note that TYPO3 keeps `form_definition`
records on the root level regardless.

## Translating a form

1. Open the storage folder (or root level as admin) in the list module.
2. Localize the element/option/message/finisher records ("Localize" button) and edit the
   translatable fields. Fields in "parent" state follow the default language automatically.
3. The frontend uses the translation of the current site language, falling back along the
   configured fallback chain; empty translated fields fall back to the default language.

Programmatic access: `BrainAppeal\FormStorage\Translation\FormTranslator::translateForm()`.

## powermail migration

When `brainappeal/brain-powermail2form` is installed, localized powermail records (field titles,
placeholders, descriptions, option labels, mandatory texts, page titles, submit button
labels and localized plugin mail texts) are migrated automatically as translations of the
new form (`PowermailTranslationListener` listening to `AfterFormMigratedEvent`).

## Limitations

* The form editor edits the default language only. Elements removed in the editor lose their
  translations (DataHandler deletes them together with the default record).
* Non-string default values (e.g. multi select defaults) and all other structural properties
  are not translatable; they live in the JSON columns.
* Uninstalling the extension without `form-storage:convert --to-json` leaves the
  `form_definition` records without elements.

## Development

```bash
vendor/bin/phpunit -c packages/brain_form_storage/phpunit.xml
vendor/bin/phpstan analyse -c .phpstan.neon packages/brain_form_storage
```
