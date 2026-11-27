CREATE TABLE tx_formplus_element (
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
	css_class varchar(255) DEFAULT '' NOT NULL,
	mandatory smallint unsigned DEFAULT '0' NOT NULL,
	autocomplete_token varchar(30) DEFAULT '' NOT NULL,
	autocomplete_section varchar(100) DEFAULT '' NOT NULL,
	autocomplete_type varchar(10) DEFAULT '' NOT NULL,
	autocomplete_purpose varchar(10) DEFAULT '' NOT NULL,

	KEY form_definition (form_definition),
	KEY parent (parent),
	KEY language (l10n_parent,sys_language_uid)
);

CREATE TABLE tx_formplus_option (
	element int(11) unsigned DEFAULT '0' NOT NULL,
	sorting int(11) unsigned DEFAULT '0' NOT NULL,
	value text,
	label text,

	KEY element (element),
	KEY language (l10n_parent,sys_language_uid)
);

CREATE TABLE tx_formplus_message (
	element int(11) unsigned DEFAULT '0' NOT NULL,
	sorting int(11) unsigned DEFAULT '0' NOT NULL,
	message text,

	KEY element (element),
	KEY language (l10n_parent,sys_language_uid)
);

CREATE TABLE tx_formplus_finisher (
	form_definition int(11) unsigned DEFAULT '0' NOT NULL,
	sorting int(11) unsigned DEFAULT '0' NOT NULL,
	subject text,
	message mediumtext,
	pending_message mediumtext,

	KEY form_definition (form_definition),
	KEY language (l10n_parent,sys_language_uid)
);

#
# Double opt-in: submissions waiting for confirmation (finisher "DoubleOptIn")
#
CREATE TABLE tx_formplus_optin (
	form_identifier varchar(255) DEFAULT '' NOT NULL,
	form_persistence_identifier varchar(255) DEFAULT '' NOT NULL,
	token_hash varchar(64) DEFAULT '' NOT NULL,
	email varchar(255) DEFAULT '' NOT NULL,
	form_values mediumtext,
	valid_until bigint(20) DEFAULT '0' NOT NULL,
	confirmed bigint(20) DEFAULT '0' NOT NULL,

	KEY token_hash (token_hash),
	KEY cleanup (confirmed,valid_until)
);
