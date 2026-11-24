CREATE TABLE tx_formstorage_element (
	form_definition int(11) unsigned DEFAULT '0' NOT NULL,
	parent int(11) unsigned DEFAULT '0' NOT NULL,
	sorting int(11) unsigned DEFAULT '0' NOT NULL,
	label text,
	group_label text,
	default_value text,
	placeholder text,
	element_description text,
	text mediumtext,
	submit_button_label text,
	next_button_label text,
	previous_button_label text,

	KEY form_definition (form_definition),
	KEY parent (parent),
	KEY language (l10n_parent,sys_language_uid)
);

CREATE TABLE tx_formstorage_option (
	element int(11) unsigned DEFAULT '0' NOT NULL,
	sorting int(11) unsigned DEFAULT '0' NOT NULL,
	value text,
	label text,

	KEY element (element),
	KEY language (l10n_parent,sys_language_uid)
);

CREATE TABLE tx_formstorage_message (
	element int(11) unsigned DEFAULT '0' NOT NULL,
	sorting int(11) unsigned DEFAULT '0' NOT NULL,
	message text,

	KEY element (element),
	KEY language (l10n_parent,sys_language_uid)
);

CREATE TABLE tx_formstorage_finisher (
	form_definition int(11) unsigned DEFAULT '0' NOT NULL,
	sorting int(11) unsigned DEFAULT '0' NOT NULL,
	subject text,
	message mediumtext,

	KEY form_definition (form_definition),
	KEY language (l10n_parent,sys_language_uid)
);
