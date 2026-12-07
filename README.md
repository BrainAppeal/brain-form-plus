# Form Plus – editorial translations and element settings for EXT:form

[![TYPO3 14](https://img.shields.io/badge/TYPO3-14-orange.svg)](https://get.typo3.org/version/14)
[![License: GPL v2+](https://img.shields.io/badge/License-GPL%20v2%2B-blue.svg)](LICENSE.txt)

TYPO3's form framework (EXT:form) is great for building forms, but it leaves two things to
developers and translators that editors expect to do themselves:

* **Translating a form.** Out of the box, labels, placeholders, descriptions, options, error
  messages and mail texts of a form can only be translated with XLF files in an extension.
  Editors cannot change them.
* **The field settings they know from powermail**: mandatory switch, additional CSS classes of a
  field, and a proper autocomplete (browser autofill) configuration.

Form Plus adds both to the form module:

* **Translation editor.** A "Translate" drop down in the form editor opens a dedicated editor per
  site language. It lists every text of the form in the order of the form – elements step by step,
  their options and validation messages, and the finishers (mail subjects and bodies) – with the
  default language on the left and the translation on the right. Translations live in the
  database like any other TYPO3 record, so they follow the usual editor permissions, the
  language fallback chain of the site, and the list module.
* **Element settings in the form editor.** "CSS classes" on every element, the form and its
  steps, and an "Autocomplete (autofill)" editor with all autofill tokens, purpose, address type
  and section – also on element types where the core offers only a few tokens or none at all.
* **Conditional mandatory fields.** A checkbox, radio button or select decides which mandatory
  fields really have to be filled in ("phone is only mandatory if a callback is requested"),
  validated on the server and switched in the browser.
* **Double opt-in.** A finisher that sends a confirmation link by email; the other finishers
  (mail to the receiver, redirect …) only run after the user has confirmed.
* **One sender for all mails and an upload size limit** as extension settings.
* **powermail migration.** Together with [brain_powermail2form](https://github.com/BrainAppeal/brain-powermail2form)
  translated powermail forms are migrated including their translations.

Forms stay regular EXT:form forms: the form editor, the plugin, finishers, validators, the
YAML/JSON definition and EXT:form's own XLF translations keep working unchanged. Behind the
scenes the form is stored as records (see "How it works"), but editors never need to touch them.

## Installation

Requirements: TYPO3 14.3, EXT:form (database storage for forms).

```bash
composer require brainappeal/brain-form-plus
vendor/bin/typo3 extension:setup
```

## Translating a form

Open the form in the form editor and use the **Translate** drop down in the doc header (top
right). It lists the site languages of the page the form records are stored on ("Edit
translation" for languages that already have one, "Create translation" for the others) and
opens the translation editor:

* **Structure** (left): the form, its steps, the elements with their type icons and the
  finishers, each with a translated/total counter. Clicking an entry scrolls to it.
* **Texts** (main area): one card per element in the order of the form. Each translatable text
  shows the default language on the left and the translation input on the right – a plain input,
  a textarea for multi-line or HTML texts, the rich text editor for static texts and finisher
  messages (the same CKEditor preset as in the form editor). Options and validation messages of
  the element follow, finishers (mail subjects and bodies) come last.
* **Toolbar**: text filter, "Untranslated only", progress bar.
* **Per field**: "copy default text" and "remove translation" buttons. A green bar marks
  translated fields, an orange bar unsaved changes.
* **Doc header**: Save (also Ctrl/Cmd+S), Close, language switch. Leaving with unsaved changes
  asks for confirmation.

Only texts that exist in the default language are listed. Empty translation fields show the
default language text in the frontend, so a form can be translated step by step. The frontend
uses the translation of the current site language, falling back along the configured fallback
chain of the site.

Translatable texts: label, group label (title above a single checkbox), placeholder,
description, default value, static text, submit/next/previous button labels, option labels,
custom validation error messages, finisher subject and message, the text after submitting of
the double opt-in finisher.

The records can also be localized and edited in the list module like any other record
(translatable columns on the "Texts" tab). Programmatic access:
`BrainAppeal\FormPlus\Translation\FormTranslator::translateForm()`.

### Permissions

Editors who translate forms need: access to the form module and `form_definition` (as for any
database form), `tables_select` / `tables_modify` for `tx_formplus_element`, `tx_formplus_option`,
`tx_formplus_message` and `tx_formplus_finisher`, the target language in "allowed languages" and
editing rights on the storage page (records on the root level are editable without a page mount
thanks to `ignoreRootLevelRestriction`). The same table permissions are needed to save a form in
the form editor, because the records are written with the permissions of the current user.

## Element settings

The form editor gets additional inspector fields (form set
`Configuration/Form/FormPlus/config.yaml`, auto-discovered):

| Setting | Elements | Stored as |
| --- | --- | --- |
| **Field required** (core) | all input elements | `validators[]: NotEmpty` + `required` attribute; column `mandatory` |
| **CSS classes** | all elements, the form and its steps | `properties.cssClass` (form/steps: `renderingOptions.cssClass`); column `css_class` – *additional* classes of the element wrapper, rendered by the frontend templates next to the default classes of the element type; `nolabel` on a step or fieldset hides its title (powermail behaviour) |
| **Autocomplete (autofill)** | all input, select, checkbox, radio and upload elements | `properties.fluidAdditionalAttributes.autocomplete`; columns `autocomplete_token`, `autocomplete_section`, `autocomplete_type`, `autocomplete_purpose` |
| **Autocomplete (whole form)** | the form | `renderingOptions.fluidAdditionalAttributes.autocomplete` (`on`/`off`) |

The autocomplete editor offers all autofill tokens of the HTML standard, grouped (name,
contact, address, phone, login, birthday, payment …), plus the purpose (home, work, mobile,
fax, pager), the address type (billing, shipping) and a section name, each only when the chosen
token allows it, and previews the resulting attribute value, e.g. `section-delivery shipping
tel`. The composition rules live in `BrainAppeal\FormPlus\Mapping\AutocompleteAttribute`;
values that are not in this canonical form (e.g. `username webauthn`) are shown as "custom
value" and kept as they are.

The same settings are editable in the list module on the "Settings" tab of an element record.
The columns are the single source of truth for these values; the JSON columns of the record
never contain them.

Rendering of the CSS classes requires templates that output `properties.cssClass` /
`renderingOptions.cssClass` (the core templates ignore unknown properties). The
Fluid templates of your sitepackage have to do this for the element types you use.

## Conditional mandatory fields

The value of a choice element (checkbox, multi checkbox, radio button, select) decides which of
the *affected* mandatory elements stay mandatory. The rules are a rendering option of the form,
usually configured once for all forms in a form set (the structure of
`plugin.tx_powermail.settings.setup.conditionalMandatoryFields` of EXT:brain_powermail):

```yaml
prototypes:
  standard:
    formElementsDefinition:
      Form:
        renderingOptions:
          conditionalMandatoryFields:
            # the key can be picked arbitrarily
            locality:
              # identifier of the choice element
              field: type-of-locality
              # mandatory elements that can become optional
              affectedFields: [address, zip, city]
              map:
                # value "local": address and zip stay mandatory, city is optional
                local: [address, zip]
                # value "online": none of the affected fields is mandatory
                online: []
                # all other values
                __default: [address, zip, city]
          # optional: selector of the wrapper of a field that contains the required mark
          conditionalMandatoryWrapperSelector: '.form-group'
```

* A rule applies to every form that contains elements with these identifiers. A single form can
  override the option in its definition (`renderingOptions.conditionalMandatoryFields`) or via
  `plugin.tx_form.settings.formDefinitionOverrides`.
* The affected elements are regular mandatory fields ("Field required" in the form editor).
  Elements that are not mandatory are never made mandatory by a rule.
* Without a value (unchecked checkbox, nothing selected) the map entry `0` is used, then
  `__default`; without both, none of the affected fields is mandatory. For multi value elements
  a field is mandatory if one of the selected values requires it.
* Server: `ConditionalMandatoryListener` removes the `NotEmpty` validators of the fields that
  are not mandatory for the submitted value before the step is validated (the choice element
  may belong to a previous step).
* Browser: the fields are rendered as mandatory fields; `conditional-mandatory.js` (added
  automatically when a rule matches the current step) toggles `required`, `aria-required` and
  the required mark (`fieldProperties.requiredMarkClassAttribute`, looked up in the label, the
  legend of the fieldset or the configured wrapper) and dispatches the event
  `ba-toggle-mandatory-field` (`detail.isRequired`) on the form controls, so custom client side
  validations can follow. Choice element and affected fields have to be on the same step for
  this; otherwise only the server side validation applies.

## Double opt-in

The finisher **Double opt-in (confirmation link by email)** makes a form wait for a
confirmation, e.g. for newsletter subscriptions:

1. The user submits the form. The finisher stores the submission, sends a mail with a
   confirmation link to the address the user entered, shows a text instead of the form
   ("please check your inbox") and stops: the finishers after it are **not** executed yet.
2. The user opens the link. The form values are restored and the remaining finishers run as
   if the form had just been submitted (mail to the receiver, redirect, confirmation message …).

Add it in the form editor (form settings → "Finishers") and **place it first**: finishers
before it run on every submission, confirmed or not.

| Setting | Option | |
| --- | --- | --- |
| Email address of the user | `recipientAddress` | form field with the address, e.g. `{email}` (mandatory) |
| Name of the user | `recipientName` | optional, e.g. `{firstname} {lastname}` |
| Subject | `subject` | subject of the confirmation mail (mandatory) |
| Text of the confirmation mail | `message` | `{confirmationLink}` is replaced by the link; without it the link follows the text. Form fields can be used (`{name}`). Empty: default text |
| Sender address / name | `senderAddress`, `senderName` | sender of the confirmation mail (address mandatory) |
| Text after submitting the form | `pendingMessage` | shown instead of the form until the link is confirmed. Empty: default text |
| Validity of the link (hours) | `validityPeriod` | default 48 |
| Confirm with a button | `confirmWithButton` | the link opens a page with a "Confirm now" button instead of confirming at once. Recommended if mail scanners or link previews of the recipients open links automatically (they would confirm the submission); text above the button: `confirmationRequiredMessage` |

Subject, mail text and the text after submitting are translatable in the translation editor.
Subject, mail text, text after submitting and the sender can be overridden per form plugin
("Override finisher settings" → tab "Double opt-in"), like the settings of the core finishers.
Further options for integrators (form definition or form set): `alreadyConfirmedMessage`,
`expiredMessage`, `invalidMessage` (texts for links that cannot be used; defaults in
`Resources/Private/Language/locallang.xlf`), `addHtmlPart`, `title`, `variables`
(`showFormValues: true` lists the submitted values in the mail) and the template options below.

Templates (`Resources/Private/Templates/DoubleOptIn/`, override with the finisher option
`templateRootPaths` in a form set): `Mail.html` / `Mail.txt` for the confirmation mail
(`templateName`) and `Message.html` for the texts shown in the frontend (`messageTemplateName`,
wrapper `div.form-double-opt-in.form-double-opt-in-<pending|confirmationRequired|alreadyConfirmed|expired|invalid>`).

How it works:

* Submissions are stored in `tx_formplus_optin` on the page of the form: email address, form
  values (JSON; uploaded files and dates are restored, the honeypot field is left out), expiry
  date and the SHA-256 hash of the token – the token itself is only part of the link.
* The link is the URL of the form plugin plus `tx_formplus_optin[form]` and
  `tx_formplus_optin[token]` (both excluded from the cHash). `DoubleOptInConfirmationListener`
  restores the values and lets EXT:form run the finishers; `DoubleOptInFinisher` marks the
  submission as confirmed (once) and removes the stored form values. Used, expired and invalid
  links show a message and execute nothing.
* Confirmed records keep the email address and the dates as proof of the confirmation.
  Administrators see the records read-only in the list module.
* Data protection: run the cleanup regularly (scheduler → "Execute console commands"):

```bash
# delete submissions whose link expired without being confirmed
vendor/bin/typo3 form-plus:optin-cleanup
# additionally delete confirmed submissions after 365 days
vendor/bin/typo3 form-plus:optin-cleanup --confirmed-days=365
```

Static texts, content elements, hidden fields and the honeypot are not part of the value
list of the mail (element variants in the form set, as for the core mail finishers).

## Storing submissions

Form Plus does not store submissions itself (except the pending double opt-in). Use
[form_to_database](https://github.com/liquidlight/typo3-form-to-database)
(`composer req liquidlight/typo3-form-to-database`) for that: its finisher "Save the mail to
the Database" stores every submission, a backend module lists them per form with CSV/PDF
export, and a command deletes old results.

* Together with the double opt-in, place its finisher **after** the double opt-in finisher to
  store confirmed submissions only (before it: every submission, confirmed or not). After the
  confirmation the form values, uploaded files included, are restored in the same types as in a
  direct submission.
* `brain_powermail2form` adds the finisher to migrated forms when form_to_database is
  installed (powermail stored every mail).

Tested with form_to_database 6.1 (TYPO3 14.3): results module, CSV export, saving forms in the
form editor (its field history is kept in the rendering options of the form) and the
combination with the double opt-in.

## How it works

EXT:form stores database forms as one JSON blob in `form_definition.configuration`. Form Plus
decorates the core `DatabaseStorageAdapter` and stores the definition as records instead:

| Table | Content |
| --- | --- |
| `form_definition` (core) | head record: identifier, label, permissions, references – unchanged; `configuration` keeps a complete copy of the default language definition |
| `tx_formplus_element` | one row per element incl. the form itself (type `Form`) and the steps: identifier, type, the translatable texts, the element settings; everything else as JSON (`configuration`, `validators`, `variants`) |
| `tx_formplus_option` | options of select, radio and checkbox elements (value, label) |
| `tx_formplus_message` | custom validation error messages (code, message) |
| `tx_formplus_finisher` | finishers (identifier, subject, message, text after submitting of the double opt-in, remaining options as JSON) |

* Reads prefer the records and overlay the translation of the requested language (frontend
  only; the form editor always works on the default language). Compiled forms are cached
  (`brain_form_plus` cache, flushed on every change of the records and on "flush all caches").
* Saving in the form editor synchronises the records via DataHandler. Elements are matched by
  identifier, options by value, messages by code and finishers by identifier and position, so
  translations of unchanged records survive edits. Elements removed in the editor lose their
  translations.
* `form_definition.configuration` is kept as a **copy** of the default language definition
  (written by the form editor and, after changes in the list module or the translation editor,
  by a DataHandler hook). It is only read for forms that have no records yet and keeps the forms
  working with the core storage alone, e.g. after uninstalling Form Plus (translations are then
  no longer applied).
* Forms created before Form Plus was installed are served from the JSON column until they are
  saved in the form editor or converted:

```bash
# JSON blob => records (all forms or --uid=…), --dry-run shows what would happen
vendor/bin/typo3 form-plus:convert
# normalize records written by older versions (element settings into their columns)
vendor/bin/typo3 form-plus:convert --resave
# refresh the JSON copy and remove the records, e.g. before uninstalling
vendor/bin/typo3 form-plus:convert --to-json
```

## Extension configuration

* `storagePid` (default `0`): page uid (usually a system folder) where the records of forms
  created in the form editor are stored. `0` = root level. Once a form has records, later saves
  keep them on that page.
* `migrateToPowermailPage` (default `1`): records of forms migrated by `brain_powermail2form`
  are stored on the page of the original powermail form (e.g. the folder holding the powermail
  fields), so the editors who could maintain the powermail form can translate the new one.
  Set to `0` to use `storagePid` for migrated forms as well.

TYPO3 keeps `form_definition` records on the root level regardless.

Mails and uploads:

* `mailSenderAddress`, `mailSenderName` (default empty): if an address is set, **every** mail of
  the email finishers and of the double opt-in is sent from it, whatever the form or an editor
  in the plugin configured – to comply with SPF/DMARC, or to use a test address in a
  development context (`$GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['brain_form_plus']['mailSenderAddress']`
  in `additional.php`). The sender configured in the form becomes the reply-to address unless
  the finisher has one.
* `uploadMaxFileSize` (default empty): maximum size of uploaded files, e.g. `20M`, for every
  file and image upload element that has no "file size" validator of its own.

## powermail migration

When [`brainappeal/brain-powermail2form`](https://github.com/BrainAppeal/brain-powermail2form)
is installed, localized powermail records (field titles,
placeholders, descriptions, option labels, mandatory texts, page titles, submit button labels
and localized plugin mail texts) are migrated automatically as translations of the new form
(`PowermailTranslationListener` listening to `AfterFormMigratedEvent`). The powermail field
settings mandatory, CSS class and autocomplete are migrated into the element settings. powermail
plugins with double opt-in get the `DoubleOptIn` finisher.

## Limitations

* The form editor edits the default language only; translations are maintained in the
  translation editor or the list module.
* Non-string default values (e.g. multi select defaults) and all other structural properties
  are not translatable.
* Form editor labels of the autocomplete editor are copies of the TCA labels
  (`locallang_form_editor.xlf`), because form editor labels cannot reference other translation
  files.

## Development

Run from the root of a TYPO3 project that has the extension in `packages/brain_form_plus`:

```bash
vendor/bin/phpunit -c packages/brain_form_plus/phpunit.xml
vendor/bin/phpstan analyse -c .phpstan.neon packages/brain_form_plus
```

Integration notes:

* Form set `Configuration/Form/FormPlus/config.yaml` (priority 100): replaces the core
  autocomplete editor (`editors.600`) by `Inspector-AutocompleteEditor` and sets its core
  `selectOptions` to `null` – form sets are merged with `array_replace_recursive` and the save
  validation of the form editor would otherwise only accept the core's token subset. Adds the
  CSS class editors (`650`, form `310`, steps `450`) and the form autocomplete editor (`320`).
* The inspector editor is rendered by the additional view model module
  `Resources/Public/JavaScript/backend/form-editor/view-model.js` (event
  `view/inspector/editor/insert/perform`), partial
  `Resources/Private/Backend/Partials/FormEditor/Inspector/AutocompleteEditor.fluid.html`.
* Translation editor: route `form_plus_translate` (`TranslateController::indexAction`, data from
  `Translation\TranslationEditorData`), AJAX route `form_plus_translate_save`
  (`TranslationWriter::storeAll()`: localizes missing records, then one DataHandler run with
  `l10n_state` `custom` for filled and `parent` for emptied fields), JavaScript
  `Resources/Public/JavaScript/backend/translation-editor.js` (Lit).

## License

Form Plus is free software, licensed under the GNU General Public License, version 2 or (at your
option) any later version. See [LICENSE.txt](LICENSE.txt).

Developed by [Brain Appeal GmbH](https://www.brain-appeal.com). Bug reports and pull requests
are welcome in the [issue tracker](https://github.com/BrainAppeal/brain-form-plus/issues).
