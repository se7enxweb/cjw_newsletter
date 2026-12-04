-- cjw_newsletter: the newsletter tables on Oracle (extension ezoracle).
-- Generated from share/db_schema.dba by bin/php/dbschema.php --write-files with the kernel's
-- schema handler of the engine; do not edit by hand. A new installation creates the same tables from
-- share/db_schema.dba; this file is for a database administrator who creates them by hand.
-- Tables: cjwnl_ab_test, cjwnl_ab_variant, cjwnl_approval, cjwnl_article_pool, cjwnl_blacklist_item, cjwnl_edition,
--   cjwnl_edition_article, cjwnl_edition_layout, cjwnl_edition_send, cjwnl_edition_send_item,
--   cjwnl_edition_send_output, cjwnl_import, cjwnl_import_mapping, cjwnl_interest, cjwnl_link, cjwnl_link_click,
--   cjwnl_list, cjwnl_mailbox, cjwnl_mailbox_item, cjwnl_mailin_address, cjwnl_mailin_message,
--   cjwnl_migration_log, cjwnl_open, cjwnl_schedule, cjwnl_schedule_log, cjwnl_send_batch, cjwnl_sms_code,
--   cjwnl_sms_inbound, cjwnl_sms_message, cjwnl_stat_total, cjwnl_subscription, cjwnl_test_group, cjwnl_segment,
--   cjwnl_throttle_state, cjwnl_user, cjwnl_user_interest, cjwnl_series, cjwnl_series_step, cjwnl_series_member,
--   cjwnl_send_brake

BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_cjwnl_ab_test';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/

CREATE TABLE cjwnl_ab_test (
  id INTEGER NOT NULL,
  edition_send_id INTEGER DEFAULT 0 NOT NULL,
  status INTEGER DEFAULT 0 NOT NULL,
  sample_percent INTEGER DEFAULT 10 NOT NULL,
  variant_count INTEGER DEFAULT 2 NOT NULL,
  criterion VARCHAR2(20) DEFAULT 'open',
  wait_seconds INTEGER DEFAULT 14400 NOT NULL,
  winner_variant_id INTEGER DEFAULT 0 NOT NULL,
  samples_sent INTEGER DEFAULT 0 NOT NULL,
  decided INTEGER DEFAULT 0 NOT NULL,
  created INTEGER DEFAULT 0 NOT NULL,
  modified INTEGER DEFAULT 0 NOT NULL,
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER cjwnl_ab_test_id_tr
BEFORE INSERT ON cjwnl_ab_test FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_cjwnl_ab_test.nextval INTO :new.id FROM dual;
END;
/

CREATE UNIQUE INDEX cjwnl_ab_test_send ON cjwnl_ab_test ( edition_send_id );


CREATE INDEX cjwnl_ab_test_status ON cjwnl_ab_test ( status );




BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_cjwnl_ab_variant';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/

CREATE TABLE cjwnl_ab_variant (
  id INTEGER NOT NULL,
  ab_test_id INTEGER DEFAULT 0 NOT NULL,
  variant_key VARCHAR2(10),
  subject VARCHAR2(255),
  item_count INTEGER DEFAULT 0 NOT NULL,
  open_count INTEGER DEFAULT 0 NOT NULL,
  click_count INTEGER DEFAULT 0 NOT NULL,
  created INTEGER DEFAULT 0 NOT NULL,
  origin VARCHAR2(10) DEFAULT 'person',
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER cjwnl_ab_variant_id_tr
BEFORE INSERT ON cjwnl_ab_variant FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_cjwnl_ab_variant.nextval INTO :new.id FROM dual;
END;
/

CREATE UNIQUE INDEX cjwnl_ab_variant_test ON cjwnl_ab_variant ( ab_test_id, variant_key );




BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_cjwnl_approval';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/

CREATE TABLE cjwnl_approval (
  id INTEGER NOT NULL,
  edition_contentobject_id INTEGER DEFAULT 0 NOT NULL,
  edition_contentobject_version INTEGER DEFAULT 0 NOT NULL,
  list_contentobject_id INTEGER DEFAULT 0 NOT NULL,
  collaboration_item_id INTEGER DEFAULT 0 NOT NULL,
  status INTEGER DEFAULT 0 NOT NULL,
  requested_by INTEGER DEFAULT 0 NOT NULL,
  requested INTEGER DEFAULT 0 NOT NULL,
  decided_by INTEGER DEFAULT 0 NOT NULL,
  decided INTEGER DEFAULT 0 NOT NULL,
  "COMMENT" CLOB,
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER cjwnl_approval_id_tr
BEFORE INSERT ON cjwnl_approval FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_cjwnl_approval.nextval INTO :new.id FROM dual;
END;
/

CREATE INDEX cjwnl_approval_collaboration ON cjwnl_approval ( collaboration_item_id );


CREATE INDEX cjwnl_approval_edition ON cjwnl_approval ( edition_contentobject_id, edition_contentobject_version );




BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_cjwnl_article_pool';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/

CREATE TABLE cjwnl_article_pool (
  id INTEGER NOT NULL,
  list_contentobject_id INTEGER DEFAULT 0 NOT NULL,
  name VARCHAR2(255),
  is_default INTEGER DEFAULT 0 NOT NULL,
  parent_node_id_array_string VARCHAR2(255),
  class_identifier_array_string VARCHAR2(255),
  section_id_array_string VARCHAR2(255),
  tag_id_array_string VARCHAR2(255),
  state_id_array_string VARCHAR2(255),
  max_age_days INTEGER DEFAULT 0 NOT NULL,
  max_items INTEGER DEFAULT 10 NOT NULL,
  sort_by VARCHAR2(50) DEFAULT 'published',
  filter_data CLOB,
  creator_contentobject_id INTEGER DEFAULT 0 NOT NULL,
  created INTEGER DEFAULT 0 NOT NULL,
  modified INTEGER DEFAULT 0 NOT NULL,
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER cjwnl_article_pool_id_tr
BEFORE INSERT ON cjwnl_article_pool FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_cjwnl_article_pool.nextval INTO :new.id FROM dual;
END;
/

CREATE INDEX cjwnl_article_pool_list ON cjwnl_article_pool ( list_contentobject_id );




BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_cjwnl_blacklist_item';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/

CREATE TABLE cjwnl_blacklist_item (
  id INTEGER NOT NULL,
  email_hash VARCHAR2(255),
  email VARCHAR2(255),
  newsletter_user_id INTEGER DEFAULT 0 NOT NULL,
  created INTEGER,
  creator_contentobject_id INTEGER,
  note CLOB,
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER cjwnl_blacklist_item_id_tr
BEFORE INSERT ON cjwnl_blacklist_item FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_cjwnl_blacklist_item.nextval INTO :new.id FROM dual;
END;
/

CREATE INDEX cjwnewsletter_user_id ON cjwnl_blacklist_item ( newsletter_user_id );





CREATE TABLE cjwnl_edition (
  contentobject_attribute_id INTEGER DEFAULT 0 NOT NULL,
  contentobject_attribute_version INTEGER DEFAULT 0 NOT NULL,
  contentobject_id INTEGER DEFAULT 0 NOT NULL,
  contentclass_id INTEGER DEFAULT 0 NOT NULL,
  PRIMARY KEY ( contentobject_attribute_id, contentobject_attribute_version )
);


CREATE INDEX cjwnl_edition_contento_7cd94_i ON cjwnl_edition ( contentobject_attribute_version );


CREATE INDEX cjwnl_edition_contento_7d6b1_i ON cjwnl_edition ( contentobject_attribute_id );


CREATE INDEX cjwnl_edition_contentobject_id ON cjwnl_edition ( contentobject_id );




BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_cjwnl_edition_article';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/

CREATE TABLE cjwnl_edition_article (
  id INTEGER NOT NULL,
  edition_contentobject_id INTEGER DEFAULT 0 NOT NULL,
  contentobject_id INTEGER DEFAULT 0 NOT NULL,
  article_pool_id INTEGER DEFAULT 0 NOT NULL,
  position INTEGER DEFAULT 0 NOT NULL,
  added_by INTEGER DEFAULT 0 NOT NULL,
  creator_contentobject_id INTEGER DEFAULT 0 NOT NULL,
  created INTEGER DEFAULT 0 NOT NULL,
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER cjwnl_edition_article_id_tr
BEFORE INSERT ON cjwnl_edition_article FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_cjwnl_edition_article.nextval INTO :new.id FROM dual;
END;
/

CREATE UNIQUE INDEX cjwnl_edition_article_edition ON cjwnl_edition_article ( edition_contentobject_id, contentobject_id );


CREATE INDEX cjwnl_edition_article_object ON cjwnl_edition_article ( contentobject_id );




BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_cjwnl_edition_layout';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/

CREATE TABLE cjwnl_edition_layout (
  id INTEGER NOT NULL,
  contentobject_id INTEGER DEFAULT 0 NOT NULL,
  layout_id INTEGER DEFAULT 0 NOT NULL,
  created INTEGER DEFAULT 0 NOT NULL,
  creator_id INTEGER DEFAULT 0 NOT NULL,
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER cjwnl_edition_layout_id_tr
BEFORE INSERT ON cjwnl_edition_layout FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_cjwnl_edition_layout.nextval INTO :new.id FROM dual;
END;
/

CREATE INDEX cjwnl_edition_layout_layout ON cjwnl_edition_layout ( layout_id );


CREATE UNIQUE INDEX cjwnl_edition_layout_object ON cjwnl_edition_layout ( contentobject_id );




BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_cjwnl_edition_send';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/

CREATE TABLE cjwnl_edition_send (
  id INTEGER NOT NULL,
  list_contentobject_id INTEGER DEFAULT 0 NOT NULL,
  list_contentobject_version INTEGER DEFAULT 0 NOT NULL,
  list_is_virtual INTEGER DEFAULT 0 NOT NULL,
  edition_contentobject_id INTEGER DEFAULT 0 NOT NULL,
  edition_contentobject_version INTEGER DEFAULT 0 NOT NULL,
  created INTEGER DEFAULT 0 NOT NULL,
  status INTEGER DEFAULT 0 NOT NULL,
  siteaccess VARCHAR2(50),
  output_format_array_string VARCHAR2(50),
  creator_id INTEGER DEFAULT 0 NOT NULL,
  mailqueue_created INTEGER DEFAULT 0 NOT NULL,
  mailqueue_process_scheduled INTEGER,
  mailqueue_process_started INTEGER DEFAULT 0 NOT NULL,
  mailqueue_process_finished INTEGER DEFAULT 0 NOT NULL,
  mailqueue_process_aborted INTEGER DEFAULT 0 NOT NULL,
  output_xml CLOB,
  hash VARCHAR2(255),
  email_sender VARCHAR2(255),
  email_reply_to VARCHAR2(255),
  email_return_path VARCHAR2(255),
  email_sender_name VARCHAR2(255),
  personalize_content INTEGER DEFAULT 0 NOT NULL,
  skin_name VARCHAR2(255),
  channel VARCHAR2(20) DEFAULT 'email',
  schedule_id INTEGER DEFAULT 0 NOT NULL,
  tracking_mode INTEGER DEFAULT 0 NOT NULL,
  ab_test_id INTEGER DEFAULT 0 NOT NULL,
  test_group_id INTEGER DEFAULT 0 NOT NULL,
  throttle_transport VARCHAR2(50),
  segment_id INTEGER DEFAULT 0 NOT NULL,
  series_step_id INTEGER DEFAULT 0 NOT NULL,
  report_sent INTEGER DEFAULT 0 NOT NULL,
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER cjwnl_edition_send_id_tr
BEFORE INSERT ON cjwnl_edition_send FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_cjwnl_edition_send.nextval INTO :new.id FROM dual;
END;
/

CREATE INDEX cjwnl_edition_send_lis_c9f6f_i ON cjwnl_edition_send ( list_contentobject_id );


CREATE INDEX edition_contentobject_id ON cjwnl_edition_send ( edition_contentobject_id );


CREATE INDEX edition_contentobject_version ON cjwnl_edition_send ( edition_contentobject_version );




BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_cjwnl_edition_send_item';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/

CREATE TABLE cjwnl_edition_send_item (
  id INTEGER NOT NULL,
  edition_send_id INTEGER DEFAULT 0 NOT NULL,
  newsletter_user_id INTEGER DEFAULT 0 NOT NULL,
  output_format_id INTEGER DEFAULT 0 NOT NULL,
  subscription_id INTEGER DEFAULT 0 NOT NULL,
  created INTEGER DEFAULT 0 NOT NULL,
  processed INTEGER DEFAULT 0 NOT NULL,
  status INTEGER DEFAULT 0 NOT NULL,
  hash VARCHAR2(255),
  bounced INTEGER DEFAULT 0 NOT NULL,
  retry_count INTEGER DEFAULT 0 NOT NULL,
  next_retry INTEGER DEFAULT 0 NOT NULL,
  batch_id INTEGER DEFAULT 0 NOT NULL,
  language VARCHAR2(20),
  ab_variant_id INTEGER DEFAULT 0 NOT NULL,
  first_opened INTEGER DEFAULT 0 NOT NULL,
  open_count INTEGER DEFAULT 0 NOT NULL,
  click_count INTEGER DEFAULT 0 NOT NULL,
  person_tracking INTEGER DEFAULT 0 NOT NULL,
  bounce_kind VARCHAR2(16),
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER cjwnl_edition_send_item_id_tr
BEFORE INSERT ON cjwnl_edition_send_item FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_cjwnl_edition_send_item.nextval INTO :new.id FROM dual;
END;
/

CREATE INDEX cjwnl_edition_send_ite_12aaa_i ON cjwnl_edition_send_item ( edition_send_id );


CREATE INDEX cjwnl_edition_send_ite_d7e3e_i ON cjwnl_edition_send_item ( newsletter_user_id );


CREATE INDEX subscription_id ON cjwnl_edition_send_item ( subscription_id );




BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_cjwnl_edition_send_output';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/

CREATE TABLE cjwnl_edition_send_output (
  id INTEGER NOT NULL,
  edition_send_id INTEGER DEFAULT 0 NOT NULL,
  language VARCHAR2(20),
  output_xml CLOB,
  created INTEGER DEFAULT 0 NOT NULL,
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER cjwnl_edition_send_ou_54719_tr
BEFORE INSERT ON cjwnl_edition_send_output FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_cjwnl_edition_send_output.nextval INTO :new.id FROM dual;
END;
/

CREATE UNIQUE INDEX cjwnl_edition_send_output_lang ON cjwnl_edition_send_output ( edition_send_id, language );




BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_cjwnl_import';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/

CREATE TABLE cjwnl_import (
  id INTEGER NOT NULL,
  type VARCHAR2(255),
  list_contentobject_id INTEGER,
  created INTEGER,
  creator_contentobject_id VARCHAR2(45),
  note CLOB,
  data_text CLOB,
  remote_id VARCHAR2(255),
  data_xml CLOB,
  imported INTEGER DEFAULT 0 NOT NULL,
  imported_user_count INTEGER DEFAULT 0 NOT NULL,
  imported_subscription_count INTEGER DEFAULT 0 NOT NULL,
  mapping_id INTEGER DEFAULT 0 NOT NULL,
  is_dry_run INTEGER DEFAULT 0 NOT NULL,
  consent_source VARCHAR2(100),
  status INTEGER DEFAULT 0 NOT NULL,
  skipped_count INTEGER DEFAULT 0 NOT NULL,
  error_count INTEGER DEFAULT 0 NOT NULL,
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER cjwnl_import_id_tr
BEFORE INSERT ON cjwnl_import FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_cjwnl_import.nextval INTO :new.id FROM dual;
END;
/





BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_cjwnl_import_mapping';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/

CREATE TABLE cjwnl_import_mapping (
  id INTEGER NOT NULL,
  name VARCHAR2(255),
  list_contentobject_id INTEGER DEFAULT 0 NOT NULL,
  mapping CLOB,
  delimiter VARCHAR2(5) DEFAULT ';',
  has_header INTEGER DEFAULT 1 NOT NULL,
  encoding VARCHAR2(20) DEFAULT 'UTF-8',
  consent_source VARCHAR2(100),
  creator_contentobject_id INTEGER DEFAULT 0 NOT NULL,
  created INTEGER DEFAULT 0 NOT NULL,
  modified INTEGER DEFAULT 0 NOT NULL,
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER cjwnl_import_mapping_id_tr
BEFORE INSERT ON cjwnl_import_mapping FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_cjwnl_import_mapping.nextval INTO :new.id FROM dual;
END;
/

CREATE INDEX cjwnl_import_mapping_list ON cjwnl_import_mapping ( list_contentobject_id );




BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_cjwnl_interest';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/

CREATE TABLE cjwnl_interest (
  id INTEGER NOT NULL,
  list_contentobject_id INTEGER DEFAULT 0 NOT NULL,
  identifier VARCHAR2(100),
  name VARCHAR2(255),
  source VARCHAR2(20) DEFAULT 'topic',
  eztags_id INTEGER DEFAULT 0 NOT NULL,
  priority INTEGER DEFAULT 0 NOT NULL,
  is_active INTEGER DEFAULT 1 NOT NULL,
  created INTEGER DEFAULT 0 NOT NULL,
  modified INTEGER DEFAULT 0 NOT NULL,
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER cjwnl_interest_id_tr
BEFORE INSERT ON cjwnl_interest FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_cjwnl_interest.nextval INTO :new.id FROM dual;
END;
/

CREATE UNIQUE INDEX cjwnl_interest_identifier ON cjwnl_interest ( list_contentobject_id, identifier );




BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_cjwnl_link';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/

CREATE TABLE cjwnl_link (
  id INTEGER NOT NULL,
  edition_send_id INTEGER DEFAULT 0 NOT NULL,
  url_hash VARCHAR2(64),
  url CLOB,
  contentobject_id INTEGER DEFAULT 0 NOT NULL,
  position INTEGER DEFAULT 0 NOT NULL,
  click_count INTEGER DEFAULT 0 NOT NULL,
  created INTEGER DEFAULT 0 NOT NULL,
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER cjwnl_link_id_tr
BEFORE INSERT ON cjwnl_link FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_cjwnl_link.nextval INTO :new.id FROM dual;
END;
/

CREATE INDEX cjwnl_link_object ON cjwnl_link ( contentobject_id );


CREATE UNIQUE INDEX cjwnl_link_send_url ON cjwnl_link ( edition_send_id, url_hash );




BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_cjwnl_link_click';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/

CREATE TABLE cjwnl_link_click (
  id INTEGER NOT NULL,
  link_id INTEGER DEFAULT 0 NOT NULL,
  edition_send_item_id INTEGER DEFAULT 0 NOT NULL,
  created INTEGER DEFAULT 0 NOT NULL,
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER cjwnl_link_click_id_tr
BEFORE INSERT ON cjwnl_link_click FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_cjwnl_link_click.nextval INTO :new.id FROM dual;
END;
/

CREATE INDEX cjwnl_link_click_created ON cjwnl_link_click ( created );


CREATE INDEX cjwnl_link_click_item ON cjwnl_link_click ( edition_send_item_id );


CREATE INDEX cjwnl_link_click_link ON cjwnl_link_click ( link_id );





CREATE TABLE cjwnl_list (
  contentobject_attribute_id INTEGER DEFAULT 0 NOT NULL,
  contentobject_attribute_version INTEGER DEFAULT 0 NOT NULL,
  contentobject_id INTEGER DEFAULT 0 NOT NULL,
  contentclass_id INTEGER DEFAULT 0 NOT NULL,
  main_siteaccess VARCHAR2(255),
  siteaccess_array_string VARCHAR2(255),
  output_format_array_string VARCHAR2(255),
  email_sender_name VARCHAR2(255),
  email_sender VARCHAR2(255),
  email_reply_to VARCHAR2(255),
  email_return_path VARCHAR2(255),
  email_receiver_test VARCHAR2(255),
  auto_approve_registered_user INTEGER DEFAULT 0 NOT NULL,
  skin_name VARCHAR2(255) DEFAULT 'default',
  personalize_content INTEGER DEFAULT 0 NOT NULL,
  user_data_fields CLOB,
  is_virtual INTEGER DEFAULT 0 NOT NULL,
  virtual_filter CLOB,
  skin_name_array_string VARCHAR2(255),
  main_language VARCHAR2(20),
  language_array_string VARCHAR2(255),
  interest_source VARCHAR2(20),
  approval_required INTEGER DEFAULT 0 NOT NULL,
  article_pool_id INTEGER DEFAULT 0 NOT NULL,
  tracking_mode INTEGER DEFAULT 0 NOT NULL,
  sms_enabled INTEGER DEFAULT 0 NOT NULL,
  sms_sender VARCHAR2(50),
  PRIMARY KEY ( contentobject_attribute_id, contentobject_attribute_version )
);


CREATE INDEX cjwnl_list_contentobje_6102b_i ON cjwnl_list ( contentobject_attribute_version );


CREATE INDEX cjwnl_list_contentobje_8954c_i ON cjwnl_list ( contentobject_attribute_id );


CREATE INDEX cjwnl_list_contentobject_id ON cjwnl_list ( contentobject_id );




BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_cjwnl_mailbox';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/

CREATE TABLE cjwnl_mailbox (
  id INTEGER NOT NULL,
  email VARCHAR2(255),
  server VARCHAR2(255),
  port INTEGER,
  user_name VARCHAR2(255),
  password VARCHAR2(255),
  type VARCHAR2(10) DEFAULT 'imap',
  delete_mails_from_server INTEGER DEFAULT 0 NOT NULL,
  is_ssl INTEGER DEFAULT 0 NOT NULL,
  is_activated INTEGER DEFAULT 1,
  last_server_connect INTEGER,
  imap_folder VARCHAR2(255),
  processed_folder VARCHAR2(255),
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER cjwnl_mailbox_id_tr
BEFORE INSERT ON cjwnl_mailbox FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_cjwnl_mailbox.nextval INTO :new.id FROM dual;
END;
/





BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_cjwnl_mailbox_item';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/

CREATE TABLE cjwnl_mailbox_item (
  id INTEGER NOT NULL,
  mailbox_id INTEGER,
  message_id INTEGER,
  message_identifier VARCHAR2(50),
  message_size INTEGER DEFAULT 0 NOT NULL,
  created INTEGER,
  processed INTEGER,
  bounce_code VARCHAR2(255),
  email_from VARCHAR2(255),
  email_to VARCHAR2(255),
  email_subject VARCHAR2(255),
  email_send_date INTEGER,
  edition_send_id INTEGER,
  edition_send_item_id INTEGER DEFAULT 0 NOT NULL,
  newsletter_user_id INTEGER,
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER cjwnl_mailbox_item_id_tr
BEFORE INSERT ON cjwnl_mailbox_item FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_cjwnl_mailbox_item.nextval INTO :new.id FROM dual;
END;
/

CREATE INDEX cjwnl_mailbox_item_edi_22c87_i ON cjwnl_mailbox_item ( edition_send_id );


CREATE INDEX cjwnl_mailbox_item_new_f8f86_i ON cjwnl_mailbox_item ( newsletter_user_id );


CREATE INDEX mailbox_id ON cjwnl_mailbox_item ( mailbox_id );




BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_cjwnl_mailin_address';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/

CREATE TABLE cjwnl_mailin_address (
  id INTEGER NOT NULL,
  list_contentobject_id INTEGER DEFAULT 0 NOT NULL,
  email VARCHAR2(255),
  plus_tag VARCHAR2(100),
  action VARCHAR2(20) DEFAULT 'both',
  mailbox_id INTEGER DEFAULT 0 NOT NULL,
  is_active INTEGER DEFAULT 1 NOT NULL,
  created INTEGER DEFAULT 0 NOT NULL,
  modified INTEGER DEFAULT 0 NOT NULL,
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER cjwnl_mailin_address_id_tr
BEFORE INSERT ON cjwnl_mailin_address FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_cjwnl_mailin_address.nextval INTO :new.id FROM dual;
END;
/

CREATE UNIQUE INDEX cjwnl_mailin_address_email ON cjwnl_mailin_address ( email, plus_tag );


CREATE INDEX cjwnl_mailin_address_list ON cjwnl_mailin_address ( list_contentobject_id );




BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_cjwnl_mailin_message';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/

CREATE TABLE cjwnl_mailin_message (
  id INTEGER NOT NULL,
  mailin_address_id INTEGER DEFAULT 0 NOT NULL,
  message_identifier VARCHAR2(255),
  email_from VARCHAR2(255),
  action VARCHAR2(20),
  status INTEGER DEFAULT 0 NOT NULL,
  pending_token VARCHAR2(64),
  newsletter_user_id INTEGER DEFAULT 0 NOT NULL,
  note CLOB,
  created INTEGER DEFAULT 0 NOT NULL,
  processed INTEGER DEFAULT 0 NOT NULL,
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER cjwnl_mailin_message_id_tr
BEFORE INSERT ON cjwnl_mailin_message FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_cjwnl_mailin_message.nextval INTO :new.id FROM dual;
END;
/

CREATE INDEX cjwnl_mailin_message_ident ON cjwnl_mailin_message ( message_identifier );


CREATE INDEX cjwnl_mailin_message_status ON cjwnl_mailin_message ( status, created );




BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_cjwnl_migration_log';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/

CREATE TABLE cjwnl_migration_log (
  id INTEGER NOT NULL,
  run_id VARCHAR2(40),
  source_table VARCHAR2(100),
  source_id VARCHAR2(100),
  target_table VARCHAR2(100),
  target_id INTEGER DEFAULT 0 NOT NULL,
  action VARCHAR2(20),
  is_dry_run INTEGER DEFAULT 0 NOT NULL,
  message CLOB,
  created INTEGER DEFAULT 0 NOT NULL,
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER cjwnl_migration_log_id_tr
BEFORE INSERT ON cjwnl_migration_log FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_cjwnl_migration_log.nextval INTO :new.id FROM dual;
END;
/

CREATE INDEX cjwnl_migration_log_run ON cjwnl_migration_log ( run_id );


CREATE INDEX cjwnl_migration_log_source ON cjwnl_migration_log ( source_table, source_id );




BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_cjwnl_open';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/

CREATE TABLE cjwnl_open (
  id INTEGER NOT NULL,
  edition_send_id INTEGER DEFAULT 0 NOT NULL,
  edition_send_item_id INTEGER DEFAULT 0 NOT NULL,
  created INTEGER DEFAULT 0 NOT NULL,
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER cjwnl_open_id_tr
BEFORE INSERT ON cjwnl_open FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_cjwnl_open.nextval INTO :new.id FROM dual;
END;
/

CREATE INDEX cjwnl_open_created ON cjwnl_open ( created );


CREATE INDEX cjwnl_open_item ON cjwnl_open ( edition_send_item_id );


CREATE INDEX cjwnl_open_send ON cjwnl_open ( edition_send_id );




BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_cjwnl_schedule';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/

CREATE TABLE cjwnl_schedule (
  id INTEGER NOT NULL,
  list_contentobject_id INTEGER DEFAULT 0 NOT NULL,
  "MODE" VARCHAR2(20) DEFAULT 'latest',
  template_edition_contentobject_id INTEGER DEFAULT 0 NOT NULL,
  recurrence_type VARCHAR2(1) DEFAULT 'w',
  recurrence_value VARCHAR2(255),
  send_time INTEGER DEFAULT 0 NOT NULL,
  timezone VARCHAR2(64),
  auto_fill INTEGER DEFAULT 0 NOT NULL,
  article_pool_id INTEGER DEFAULT 0 NOT NULL,
  skip_if_empty INTEGER DEFAULT 1 NOT NULL,
  condition_handler VARCHAR2(255),
  next_run INTEGER DEFAULT 0 NOT NULL,
  last_run INTEGER DEFAULT 0 NOT NULL,
  last_edition_send_id INTEGER DEFAULT 0 NOT NULL,
  last_result VARCHAR2(50),
  status INTEGER DEFAULT 0 NOT NULL,
  creator_contentobject_id INTEGER DEFAULT 0 NOT NULL,
  created INTEGER DEFAULT 0 NOT NULL,
  modified INTEGER DEFAULT 0 NOT NULL,
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER cjwnl_schedule_id_tr
BEFORE INSERT ON cjwnl_schedule FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_cjwnl_schedule.nextval INTO :new.id FROM dual;
END;
/

CREATE INDEX cjwnl_schedule_due ON cjwnl_schedule ( status, next_run );


CREATE INDEX cjwnl_schedule_list ON cjwnl_schedule ( list_contentobject_id );




BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_cjwnl_schedule_log';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/

CREATE TABLE cjwnl_schedule_log (
  id INTEGER NOT NULL,
  schedule_id INTEGER DEFAULT 0 NOT NULL,
  run_at INTEGER DEFAULT 0 NOT NULL,
  result VARCHAR2(20),
  edition_contentobject_id INTEGER DEFAULT 0 NOT NULL,
  edition_send_id INTEGER DEFAULT 0 NOT NULL,
  article_count INTEGER DEFAULT 0 NOT NULL,
  message CLOB,
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER cjwnl_schedule_log_id_tr
BEFORE INSERT ON cjwnl_schedule_log FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_cjwnl_schedule_log.nextval INTO :new.id FROM dual;
END;
/

CREATE INDEX cjwnl_schedule_log_schedule ON cjwnl_schedule_log ( schedule_id, run_at );




BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_cjwnl_send_batch';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/

CREATE TABLE cjwnl_send_batch (
  id INTEGER NOT NULL,
  edition_send_id INTEGER DEFAULT 0 NOT NULL,
  channel VARCHAR2(20) DEFAULT 'email',
  batch_number INTEGER DEFAULT 0 NOT NULL,
  item_count INTEGER DEFAULT 0 NOT NULL,
  sent_count INTEGER DEFAULT 0 NOT NULL,
  failed_count INTEGER DEFAULT 0 NOT NULL,
  last_item_id INTEGER DEFAULT 0 NOT NULL,
  status INTEGER DEFAULT 0 NOT NULL,
  created INTEGER DEFAULT 0 NOT NULL,
  started INTEGER DEFAULT 0 NOT NULL,
  finished INTEGER DEFAULT 0 NOT NULL,
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER cjwnl_send_batch_id_tr
BEFORE INSERT ON cjwnl_send_batch FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_cjwnl_send_batch.nextval INTO :new.id FROM dual;
END;
/

CREATE INDEX cjwnl_send_batch_send ON cjwnl_send_batch ( edition_send_id, status );




BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_cjwnl_sms_code';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/

CREATE TABLE cjwnl_sms_code (
  id INTEGER NOT NULL,
  newsletter_user_id INTEGER DEFAULT 0 NOT NULL,
  phone_number VARCHAR2(50),
  code_hash VARCHAR2(64),
  purpose VARCHAR2(20) DEFAULT 'confirm',
  attempts INTEGER DEFAULT 0 NOT NULL,
  expires INTEGER DEFAULT 0 NOT NULL,
  used INTEGER DEFAULT 0 NOT NULL,
  created INTEGER DEFAULT 0 NOT NULL,
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER cjwnl_sms_code_id_tr
BEFORE INSERT ON cjwnl_sms_code FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_cjwnl_sms_code.nextval INTO :new.id FROM dual;
END;
/

CREATE INDEX cjwnl_sms_code_user ON cjwnl_sms_code ( newsletter_user_id, purpose );




BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_cjwnl_sms_inbound';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/

CREATE TABLE cjwnl_sms_inbound (
  id INTEGER NOT NULL,
  phone_number VARCHAR2(50),
  keyword VARCHAR2(50),
  body CLOB,
  newsletter_user_id INTEGER DEFAULT 0 NOT NULL,
  action VARCHAR2(20),
  provider_message_id VARCHAR2(255),
  created INTEGER DEFAULT 0 NOT NULL,
  processed INTEGER DEFAULT 0 NOT NULL,
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER cjwnl_sms_inbound_id_tr
BEFORE INSERT ON cjwnl_sms_inbound FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_cjwnl_sms_inbound.nextval INTO :new.id FROM dual;
END;
/

CREATE INDEX cjwnl_sms_inbound_phone ON cjwnl_sms_inbound ( phone_number );




BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_cjwnl_sms_message';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/

CREATE TABLE cjwnl_sms_message (
  id INTEGER NOT NULL,
  edition_send_id INTEGER DEFAULT 0 NOT NULL,
  newsletter_user_id INTEGER DEFAULT 0 NOT NULL,
  phone_number VARCHAR2(50),
  body CLOB,
  status INTEGER DEFAULT 0 NOT NULL,
  transport VARCHAR2(50),
  provider_message_id VARCHAR2(255),
  error CLOB,
  batch_id INTEGER DEFAULT 0 NOT NULL,
  created INTEGER DEFAULT 0 NOT NULL,
  processed INTEGER DEFAULT 0 NOT NULL,
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER cjwnl_sms_message_id_tr
BEFORE INSERT ON cjwnl_sms_message FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_cjwnl_sms_message.nextval INTO :new.id FROM dual;
END;
/

CREATE INDEX cjwnl_sms_message_send ON cjwnl_sms_message ( edition_send_id, status );


CREATE INDEX cjwnl_sms_message_user ON cjwnl_sms_message ( newsletter_user_id );




BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_cjwnl_stat_total';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/

CREATE TABLE cjwnl_stat_total (
  id INTEGER NOT NULL,
  edition_send_id INTEGER DEFAULT 0 NOT NULL,
  link_id INTEGER DEFAULT 0 NOT NULL,
  stat_type VARCHAR2(20),
  stat_day INTEGER DEFAULT 0 NOT NULL,
  total INTEGER DEFAULT 0 NOT NULL,
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER cjwnl_stat_total_id_tr
BEFORE INSERT ON cjwnl_stat_total FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_cjwnl_stat_total.nextval INTO :new.id FROM dual;
END;
/

CREATE INDEX cjwnl_stat_total_day ON cjwnl_stat_total ( stat_type, stat_day );


CREATE UNIQUE INDEX cjwnl_stat_total_key ON cjwnl_stat_total ( edition_send_id, link_id, stat_type, stat_day );




BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_cjwnl_subscription';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/

CREATE TABLE cjwnl_subscription (
  id INTEGER NOT NULL,
  list_contentobject_id INTEGER DEFAULT 0 NOT NULL,
  newsletter_user_id INTEGER,
  hash VARCHAR2(255),
  status INTEGER DEFAULT 0 NOT NULL,
  output_format_array_string VARCHAR2(255),
  creator_contentobject_id INTEGER DEFAULT 0 NOT NULL,
  created INTEGER DEFAULT 0 NOT NULL,
  modifier_contentobject_id INTEGER DEFAULT 0 NOT NULL,
  modified INTEGER DEFAULT 0 NOT NULL,
  confirmed INTEGER DEFAULT 0 NOT NULL,
  approved INTEGER DEFAULT 0 NOT NULL,
  removed INTEGER DEFAULT 0 NOT NULL,
  remote_id VARCHAR2(255),
  import_id INTEGER DEFAULT 0 NOT NULL,
  consent_version VARCHAR2(64),
  consent_channel VARCHAR2(16),
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER cjwnl_subscription_id_tr
BEFORE INSERT ON cjwnl_subscription FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_cjwnl_subscription.nextval INTO :new.id FROM dual;
END;
/

CREATE INDEX cjwnl_subscription_import_id ON cjwnl_subscription ( import_id );


CREATE INDEX cjwnl_subscription_lis_6189c_i ON cjwnl_subscription ( list_contentobject_id );


CREATE INDEX cjwnl_subscription_new_f8c0f_i ON cjwnl_subscription ( newsletter_user_id );




BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_cjwnl_test_group';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/

CREATE TABLE cjwnl_test_group (
  id INTEGER NOT NULL,
  list_contentobject_id INTEGER DEFAULT 0 NOT NULL,
  name VARCHAR2(255),
  email_list CLOB,
  creator_contentobject_id INTEGER DEFAULT 0 NOT NULL,
  created INTEGER DEFAULT 0 NOT NULL,
  modified INTEGER DEFAULT 0 NOT NULL,
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER cjwnl_test_group_id_tr
BEFORE INSERT ON cjwnl_test_group FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_cjwnl_test_group.nextval INTO :new.id FROM dual;
END;
/

CREATE INDEX cjwnl_test_group_list ON cjwnl_test_group ( list_contentobject_id );




BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_cjwnl_segment';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/

CREATE TABLE cjwnl_segment (
  id INTEGER NOT NULL,
  list_contentobject_id INTEGER DEFAULT 0 NOT NULL,
  name VARCHAR2(255),
  match_mode VARCHAR2(3) DEFAULT 'all',
  conditions CLOB,
  creator_contentobject_id INTEGER DEFAULT 0 NOT NULL,
  created INTEGER DEFAULT 0 NOT NULL,
  modified INTEGER DEFAULT 0 NOT NULL,
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER cjwnl_segment_id_tr
BEFORE INSERT ON cjwnl_segment FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_cjwnl_segment.nextval INTO :new.id FROM dual;
END;
/

CREATE INDEX cjwnl_segment_list ON cjwnl_segment ( list_contentobject_id );




BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_cjwnl_throttle_state';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/

CREATE TABLE cjwnl_throttle_state (
  id INTEGER NOT NULL,
  transport VARCHAR2(50),
  window_type VARCHAR2(10) DEFAULT 'minute',
  window_start INTEGER DEFAULT 0 NOT NULL,
  sent_count INTEGER DEFAULT 0 NOT NULL,
  paused_until INTEGER DEFAULT 0 NOT NULL,
  modified INTEGER DEFAULT 0 NOT NULL,
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER cjwnl_throttle_state_id_tr
BEFORE INSERT ON cjwnl_throttle_state FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_cjwnl_throttle_state.nextval INTO :new.id FROM dual;
END;
/

CREATE UNIQUE INDEX cjwnl_throttle_state_window ON cjwnl_throttle_state ( transport, window_type );




BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_cjwnl_user';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/

CREATE TABLE cjwnl_user (
  id INTEGER NOT NULL,
  email VARCHAR2(255),
  salutation INTEGER,
  first_name VARCHAR2(255),
  last_name VARCHAR2(255),
  organisation VARCHAR2(255),
  birthday VARCHAR2(10),
  data_xml CLOB,
  hash VARCHAR2(255),
  ez_user_id INTEGER,
  status INTEGER DEFAULT 0 NOT NULL,
  creator_contentobject_id INTEGER DEFAULT 0 NOT NULL,
  created INTEGER DEFAULT 0 NOT NULL,
  modified INTEGER DEFAULT 0 NOT NULL,
  modifier_contentobject_id INTEGER DEFAULT 0 NOT NULL,
  confirmed INTEGER DEFAULT 0 NOT NULL,
  removed INTEGER DEFAULT 0 NOT NULL,
  bounced INTEGER DEFAULT 0 NOT NULL,
  blacklisted INTEGER DEFAULT 0 NOT NULL,
  note CLOB,
  external_user_id INTEGER,
  remote_id VARCHAR2(255),
  import_id INTEGER,
  bounce_count INTEGER DEFAULT 0,
  data_text CLOB,
  custom_data_text_1 VARCHAR2(255),
  custom_data_text_2 VARCHAR2(255),
  custom_data_text_3 VARCHAR2(255),
  custom_data_text_4 VARCHAR2(255),
  language VARCHAR2(20),
  soft_bounce_count INTEGER DEFAULT 0 NOT NULL,
  last_bounce INTEGER DEFAULT 0 NOT NULL,
  phone_number VARCHAR2(50),
  phone_status INTEGER DEFAULT 0 NOT NULL,
  phone_confirmed INTEGER DEFAULT 0 NOT NULL,
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER cjwnl_user_id_tr
BEFORE INSERT ON cjwnl_user FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_cjwnl_user.nextval INTO :new.id FROM dual;
END;
/

CREATE INDEX cjwnl_user_import_id ON cjwnl_user ( import_id );


CREATE INDEX ez_user_id ON cjwnl_user ( ez_user_id );




BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_cjwnl_user_interest';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/

CREATE TABLE cjwnl_user_interest (
  id INTEGER NOT NULL,
  newsletter_user_id INTEGER DEFAULT 0 NOT NULL,
  interest_id INTEGER DEFAULT 0 NOT NULL,
  created INTEGER DEFAULT 0 NOT NULL,
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER cjwnl_user_interest_id_tr
BEFORE INSERT ON cjwnl_user_interest FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_cjwnl_user_interest.nextval INTO :new.id FROM dual;
END;
/

CREATE INDEX cjwnl_user_interest_interest ON cjwnl_user_interest ( interest_id );


CREATE UNIQUE INDEX cjwnl_user_interest_pair ON cjwnl_user_interest ( newsletter_user_id, interest_id );




BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_cjwnl_series';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/

CREATE TABLE cjwnl_series (
  id INTEGER NOT NULL,
  list_contentobject_id INTEGER DEFAULT 0 NOT NULL,
  segment_id INTEGER DEFAULT 0 NOT NULL,
  status INTEGER DEFAULT 0 NOT NULL,
  creator_contentobject_id INTEGER DEFAULT 0 NOT NULL,
  created INTEGER DEFAULT 0 NOT NULL,
  modified INTEGER DEFAULT 0 NOT NULL,
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER cjwnl_series_id_tr
BEFORE INSERT ON cjwnl_series FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_cjwnl_series.nextval INTO :new.id FROM dual;
END;
/

CREATE UNIQUE INDEX cjwnl_series_list ON cjwnl_series ( list_contentobject_id );




BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_cjwnl_series_step';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/

CREATE TABLE cjwnl_series_step (
  id INTEGER NOT NULL,
  series_id INTEGER DEFAULT 0 NOT NULL,
  position INTEGER DEFAULT 0 NOT NULL,
  edition_contentobject_id INTEGER DEFAULT 0 NOT NULL,
  delay_days INTEGER DEFAULT 0 NOT NULL,
  created INTEGER DEFAULT 0 NOT NULL,
  modified INTEGER DEFAULT 0 NOT NULL,
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER cjwnl_series_step_id_tr
BEFORE INSERT ON cjwnl_series_step FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_cjwnl_series_step.nextval INTO :new.id FROM dual;
END;
/

CREATE UNIQUE INDEX cjwnl_series_step_pos ON cjwnl_series_step ( series_id, position );




BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_cjwnl_series_member';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/

CREATE TABLE cjwnl_series_member (
  id INTEGER NOT NULL,
  series_id INTEGER DEFAULT 0 NOT NULL,
  subscription_id INTEGER DEFAULT 0 NOT NULL,
  newsletter_user_id INTEGER DEFAULT 0 NOT NULL,
  entered INTEGER DEFAULT 0 NOT NULL,
  last_position INTEGER DEFAULT 0 NOT NULL,
  last_sent INTEGER DEFAULT 0 NOT NULL,
  pending_send_id INTEGER DEFAULT 0 NOT NULL,
  pending_position INTEGER DEFAULT 0 NOT NULL,
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER cjwnl_series_member_id_tr
BEFORE INSERT ON cjwnl_series_member FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_cjwnl_series_member.nextval INTO :new.id FROM dual;
END;
/

CREATE INDEX cjwnl_series_member_pending ON cjwnl_series_member ( pending_send_id );


CREATE UNIQUE INDEX cjwnl_series_member_sub ON cjwnl_series_member ( series_id, subscription_id );




BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_cjwnl_send_brake';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/

CREATE TABLE cjwnl_send_brake (
  id INTEGER NOT NULL,
  edition_send_id INTEGER DEFAULT 0 NOT NULL,
  kind VARCHAR2(16),
  rate_text VARCHAR2(16),
  threshold_text VARCHAR2(16),
  sent_count INTEGER DEFAULT 0 NOT NULL,
  event_count INTEGER DEFAULT 0 NOT NULL,
  window_start INTEGER DEFAULT 0 NOT NULL,
  tripped INTEGER DEFAULT 0 NOT NULL,
  alerted INTEGER DEFAULT 0 NOT NULL,
  resumed INTEGER DEFAULT 0 NOT NULL,
  resumed_by INTEGER DEFAULT 0 NOT NULL,
  note VARCHAR2(255),
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER cjwnl_send_brake_id_tr
BEFORE INSERT ON cjwnl_send_brake FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_cjwnl_send_brake.nextval INTO :new.id FROM dual;
END;
/

CREATE INDEX cjwnl_send_brake__edit_e2a92_i ON cjwnl_send_brake ( edition_send_id );
