#
# Tables and columns are created by TYPO3 from the TCA (Configuration/TCA/). This file only
# adds what the TCA cannot express: indexes and columns without a matching TCA type.
#

CREATE TABLE tx_formplus_element (
	# select with itemsProcFunc: TYPO3 would create a long text column
	autocomplete_token varchar(30) DEFAULT '' NOT NULL,

	KEY form_definition (form_definition),
	KEY parent_element (parent)
);

CREATE TABLE tx_formplus_option (
	KEY element (element)
);

CREATE TABLE tx_formplus_message (
	KEY element (element)
);

CREATE TABLE tx_formplus_finisher (
	KEY form_definition (form_definition)
);

#
# Double opt-in: submissions waiting for confirmation (finisher "DoubleOptIn")
#
CREATE TABLE tx_formplus_optin (
	# SHA-256 hash of the token of the confirmation link (TCA type passthrough)
	token_hash varchar(64) DEFAULT '' NOT NULL,

	KEY token_hash (token_hash),
	KEY cleanup (confirmed,valid_until)
);
