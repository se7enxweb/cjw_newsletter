-- cjw_newsletter: the newsletter tables on Microsoft SQL Server and Azure SQL.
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

CREATE TABLE cjwnl_ab_test (
  id INT IDENTITY(1,1) NOT NULL,
  edition_send_id INT CONSTRAINT [DF_cjwnl_ab_test_edition_send_id] DEFAULT 0 NOT NULL,
  status SMALLINT CONSTRAINT [DF_cjwnl_ab_test_status] DEFAULT 0 NOT NULL,
  sample_percent INT CONSTRAINT [DF_cjwnl_ab_test_sample_percent] DEFAULT 10 NOT NULL,
  variant_count INT CONSTRAINT [DF_cjwnl_ab_test_variant_count] DEFAULT 2 NOT NULL,
  criterion NVARCHAR(20) CONSTRAINT [DF_cjwnl_ab_test_criterion] DEFAULT N'open' NOT NULL,
  wait_seconds INT CONSTRAINT [DF_cjwnl_ab_test_wait_seconds] DEFAULT 14400 NOT NULL,
  winner_variant_id INT CONSTRAINT [DF_cjwnl_ab_test_winner_variant_id] DEFAULT 0 NOT NULL,
  samples_sent INT CONSTRAINT [DF_cjwnl_ab_test_samples_sent] DEFAULT 0 NOT NULL,
  decided INT CONSTRAINT [DF_cjwnl_ab_test_decided] DEFAULT 0 NOT NULL,
  created INT CONSTRAINT [DF_cjwnl_ab_test_created] DEFAULT 0 NOT NULL,
  modified INT CONSTRAINT [DF_cjwnl_ab_test_modified] DEFAULT 0 NOT NULL
);
ALTER TABLE cjwnl_ab_test ADD CONSTRAINT [PK_cjwnl_ab_test] PRIMARY KEY (id);
CREATE UNIQUE INDEX [cjwnl_ab_test_send] ON cjwnl_ab_test (edition_send_id);
CREATE INDEX [cjwnl_ab_test_status] ON cjwnl_ab_test (status);

CREATE TABLE cjwnl_ab_variant (
  id INT IDENTITY(1,1) NOT NULL,
  ab_test_id INT CONSTRAINT [DF_cjwnl_ab_variant_ab_test_id] DEFAULT 0 NOT NULL,
  variant_key NVARCHAR(10) CONSTRAINT [DF_cjwnl_ab_variant_variant_key] DEFAULT N'' NOT NULL,
  subject NVARCHAR(255) CONSTRAINT [DF_cjwnl_ab_variant_subject] DEFAULT N'' NOT NULL,
  item_count INT CONSTRAINT [DF_cjwnl_ab_variant_item_count] DEFAULT 0 NOT NULL,
  open_count INT CONSTRAINT [DF_cjwnl_ab_variant_open_count] DEFAULT 0 NOT NULL,
  click_count INT CONSTRAINT [DF_cjwnl_ab_variant_click_count] DEFAULT 0 NOT NULL,
  created INT CONSTRAINT [DF_cjwnl_ab_variant_created] DEFAULT 0 NOT NULL,
  origin NVARCHAR(10) CONSTRAINT [DF_cjwnl_ab_variant_origin] DEFAULT N'person' NOT NULL
);
ALTER TABLE cjwnl_ab_variant ADD CONSTRAINT [PK_cjwnl_ab_variant] PRIMARY KEY (id);
CREATE UNIQUE INDEX [cjwnl_ab_variant_test] ON cjwnl_ab_variant (ab_test_id, variant_key);

CREATE TABLE cjwnl_approval (
  id INT IDENTITY(1,1) NOT NULL,
  edition_contentobject_id INT CONSTRAINT [DF_cjwnl_approval_edition_contentobject_id] DEFAULT 0 NOT NULL,
  edition_contentobject_version INT CONSTRAINT [DF_cjwnl_approval_edition_contentobject_version] DEFAULT 0 NOT NULL,
  list_contentobject_id INT CONSTRAINT [DF_cjwnl_approval_list_contentobject_id] DEFAULT 0 NOT NULL,
  collaboration_item_id INT CONSTRAINT [DF_cjwnl_approval_collaboration_item_id] DEFAULT 0 NOT NULL,
  status SMALLINT CONSTRAINT [DF_cjwnl_approval_status] DEFAULT 0 NOT NULL,
  requested_by INT CONSTRAINT [DF_cjwnl_approval_requested_by] DEFAULT 0 NOT NULL,
  requested INT CONSTRAINT [DF_cjwnl_approval_requested] DEFAULT 0 NOT NULL,
  decided_by INT CONSTRAINT [DF_cjwnl_approval_decided_by] DEFAULT 0 NOT NULL,
  decided INT CONSTRAINT [DF_cjwnl_approval_decided] DEFAULT 0 NOT NULL,
  comment NVARCHAR(MAX) CONSTRAINT [DF_cjwnl_approval_comment] DEFAULT NULL NULL
);
ALTER TABLE cjwnl_approval ADD CONSTRAINT [PK_cjwnl_approval] PRIMARY KEY (id);
CREATE INDEX [cjwnl_approval_edition] ON cjwnl_approval (edition_contentobject_id, edition_contentobject_version);
CREATE INDEX [cjwnl_approval_collaboration] ON cjwnl_approval (collaboration_item_id);

CREATE TABLE cjwnl_article_pool (
  id INT IDENTITY(1,1) NOT NULL,
  list_contentobject_id INT CONSTRAINT [DF_cjwnl_article_pool_list_contentobject_id] DEFAULT 0 NOT NULL,
  name NVARCHAR(255) CONSTRAINT [DF_cjwnl_article_pool_name] DEFAULT N'' NOT NULL,
  is_default SMALLINT CONSTRAINT [DF_cjwnl_article_pool_is_default] DEFAULT 0 NOT NULL,
  parent_node_id_array_string NVARCHAR(255) CONSTRAINT [DF_cjwnl_article_pool_parent_node_id_array_string] DEFAULT N'' NOT NULL,
  class_identifier_array_string NVARCHAR(255) CONSTRAINT [DF_cjwnl_article_pool_class_identifier_array_string] DEFAULT N'' NOT NULL,
  section_id_array_string NVARCHAR(255) CONSTRAINT [DF_cjwnl_article_pool_section_id_array_string] DEFAULT N'' NOT NULL,
  tag_id_array_string NVARCHAR(255) CONSTRAINT [DF_cjwnl_article_pool_tag_id_array_string] DEFAULT N'' NOT NULL,
  state_id_array_string NVARCHAR(255) CONSTRAINT [DF_cjwnl_article_pool_state_id_array_string] DEFAULT N'' NOT NULL,
  max_age_days INT CONSTRAINT [DF_cjwnl_article_pool_max_age_days] DEFAULT 0 NOT NULL,
  max_items INT CONSTRAINT [DF_cjwnl_article_pool_max_items] DEFAULT 10 NOT NULL,
  sort_by NVARCHAR(50) CONSTRAINT [DF_cjwnl_article_pool_sort_by] DEFAULT N'published' NOT NULL,
  filter_data NVARCHAR(MAX) CONSTRAINT [DF_cjwnl_article_pool_filter_data] DEFAULT NULL NULL,
  creator_contentobject_id INT CONSTRAINT [DF_cjwnl_article_pool_creator_contentobject_id] DEFAULT 0 NOT NULL,
  created INT CONSTRAINT [DF_cjwnl_article_pool_created] DEFAULT 0 NOT NULL,
  modified INT CONSTRAINT [DF_cjwnl_article_pool_modified] DEFAULT 0 NOT NULL
);
ALTER TABLE cjwnl_article_pool ADD CONSTRAINT [PK_cjwnl_article_pool] PRIMARY KEY (id);
CREATE INDEX [cjwnl_article_pool_list] ON cjwnl_article_pool (list_contentobject_id);

CREATE TABLE cjwnl_blacklist_item (
  id INT IDENTITY(1,1) NOT NULL,
  email_hash NVARCHAR(255) CONSTRAINT [DF_cjwnl_blacklist_item_email_hash] DEFAULT NULL NULL,
  email NVARCHAR(255) CONSTRAINT [DF_cjwnl_blacklist_item_email] DEFAULT NULL NULL,
  newsletter_user_id INT CONSTRAINT [DF_cjwnl_blacklist_item_newsletter_user_id] DEFAULT 0 NOT NULL,
  created INT CONSTRAINT [DF_cjwnl_blacklist_item_created] DEFAULT NULL NULL,
  creator_contentobject_id INT CONSTRAINT [DF_cjwnl_blacklist_item_creator_contentobject_id] DEFAULT NULL NULL,
  note NVARCHAR(MAX) NULL
);
ALTER TABLE cjwnl_blacklist_item ADD CONSTRAINT [PK_cjwnl_blacklist_item] PRIMARY KEY (id);
CREATE INDEX [cjwnewsletter_user_id] ON cjwnl_blacklist_item (newsletter_user_id);

CREATE TABLE cjwnl_edition (
  contentobject_attribute_id INT CONSTRAINT [DF_cjwnl_edition_contentobject_attribute_id] DEFAULT 0 NOT NULL,
  contentobject_attribute_version INT CONSTRAINT [DF_cjwnl_edition_contentobject_attribute_version] DEFAULT 0 NOT NULL,
  contentobject_id INT CONSTRAINT [DF_cjwnl_edition_contentobject_id] DEFAULT 0 NOT NULL,
  contentclass_id INT CONSTRAINT [DF_cjwnl_edition_contentclass_id] DEFAULT 0 NOT NULL
);
ALTER TABLE cjwnl_edition ADD CONSTRAINT [PK_cjwnl_edition] PRIMARY KEY (contentobject_attribute_id, contentobject_attribute_version);
CREATE INDEX [contentobject_attribute_id] ON cjwnl_edition (contentobject_attribute_id);
CREATE INDEX [contentobject_attribute_version] ON cjwnl_edition (contentobject_attribute_version);
CREATE INDEX [contentobject_id] ON cjwnl_edition (contentobject_id);

CREATE TABLE cjwnl_edition_article (
  id INT IDENTITY(1,1) NOT NULL,
  edition_contentobject_id INT CONSTRAINT [DF_cjwnl_edition_article_edition_contentobject_id] DEFAULT 0 NOT NULL,
  contentobject_id INT CONSTRAINT [DF_cjwnl_edition_article_contentobject_id] DEFAULT 0 NOT NULL,
  article_pool_id INT CONSTRAINT [DF_cjwnl_edition_article_article_pool_id] DEFAULT 0 NOT NULL,
  position INT CONSTRAINT [DF_cjwnl_edition_article_position] DEFAULT 0 NOT NULL,
  added_by SMALLINT CONSTRAINT [DF_cjwnl_edition_article_added_by] DEFAULT 0 NOT NULL,
  creator_contentobject_id INT CONSTRAINT [DF_cjwnl_edition_article_creator_contentobject_id] DEFAULT 0 NOT NULL,
  created INT CONSTRAINT [DF_cjwnl_edition_article_created] DEFAULT 0 NOT NULL
);
ALTER TABLE cjwnl_edition_article ADD CONSTRAINT [PK_cjwnl_edition_article] PRIMARY KEY (id);
CREATE UNIQUE INDEX [cjwnl_edition_article_edition] ON cjwnl_edition_article (edition_contentobject_id, contentobject_id);
CREATE INDEX [cjwnl_edition_article_object] ON cjwnl_edition_article (contentobject_id);

CREATE TABLE cjwnl_edition_layout (
  id INT IDENTITY(1,1) NOT NULL,
  contentobject_id INT CONSTRAINT [DF_cjwnl_edition_layout_contentobject_id] DEFAULT 0 NOT NULL,
  layout_id INT CONSTRAINT [DF_cjwnl_edition_layout_layout_id] DEFAULT 0 NOT NULL,
  created INT CONSTRAINT [DF_cjwnl_edition_layout_created] DEFAULT 0 NOT NULL,
  creator_id INT CONSTRAINT [DF_cjwnl_edition_layout_creator_id] DEFAULT 0 NOT NULL
);
ALTER TABLE cjwnl_edition_layout ADD CONSTRAINT [PK_cjwnl_edition_layout] PRIMARY KEY (id);
CREATE UNIQUE INDEX [cjwnl_edition_layout_object] ON cjwnl_edition_layout (contentobject_id);
CREATE INDEX [cjwnl_edition_layout_layout] ON cjwnl_edition_layout (layout_id);

CREATE TABLE cjwnl_edition_send (
  id INT IDENTITY(1,1) NOT NULL,
  list_contentobject_id INT CONSTRAINT [DF_cjwnl_edition_send_list_contentobject_id] DEFAULT 0 NOT NULL,
  list_contentobject_version INT CONSTRAINT [DF_cjwnl_edition_send_list_contentobject_version] DEFAULT 0 NOT NULL,
  list_is_virtual SMALLINT CONSTRAINT [DF_cjwnl_edition_send_list_is_virtual] DEFAULT 0 NOT NULL,
  edition_contentobject_id INT CONSTRAINT [DF_cjwnl_edition_send_edition_contentobject_id] DEFAULT 0 NOT NULL,
  edition_contentobject_version INT CONSTRAINT [DF_cjwnl_edition_send_edition_contentobject_version] DEFAULT 0 NOT NULL,
  created INT CONSTRAINT [DF_cjwnl_edition_send_created] DEFAULT 0 NOT NULL,
  status SMALLINT CONSTRAINT [DF_cjwnl_edition_send_status] DEFAULT 0 NOT NULL,
  siteaccess NVARCHAR(50) CONSTRAINT [DF_cjwnl_edition_send_siteaccess] DEFAULT N'' NOT NULL,
  output_format_array_string NVARCHAR(50) CONSTRAINT [DF_cjwnl_edition_send_output_format_array_string] DEFAULT N'' NOT NULL,
  creator_id INT CONSTRAINT [DF_cjwnl_edition_send_creator_id] DEFAULT 0 NOT NULL,
  mailqueue_created INT CONSTRAINT [DF_cjwnl_edition_send_mailqueue_created] DEFAULT 0 NOT NULL,
  mailqueue_process_scheduled INT CONSTRAINT [DF_cjwnl_edition_send_mailqueue_process_scheduled] DEFAULT NULL NULL,
  mailqueue_process_started INT CONSTRAINT [DF_cjwnl_edition_send_mailqueue_process_started] DEFAULT 0 NOT NULL,
  mailqueue_process_finished INT CONSTRAINT [DF_cjwnl_edition_send_mailqueue_process_finished] DEFAULT 0 NOT NULL,
  mailqueue_process_aborted INT CONSTRAINT [DF_cjwnl_edition_send_mailqueue_process_aborted] DEFAULT 0 NOT NULL,
  output_xml NVARCHAR(MAX) NOT NULL,
  hash NVARCHAR(255) CONSTRAINT [DF_cjwnl_edition_send_hash] DEFAULT N'' NOT NULL,
  email_sender NVARCHAR(255) CONSTRAINT [DF_cjwnl_edition_send_email_sender] DEFAULT N'' NOT NULL,
  email_reply_to NVARCHAR(255) CONSTRAINT [DF_cjwnl_edition_send_email_reply_to] DEFAULT N'' NOT NULL,
  email_return_path NVARCHAR(255) CONSTRAINT [DF_cjwnl_edition_send_email_return_path] DEFAULT N'' NOT NULL,
  email_sender_name NVARCHAR(255) CONSTRAINT [DF_cjwnl_edition_send_email_sender_name] DEFAULT N'' NOT NULL,
  personalize_content SMALLINT CONSTRAINT [DF_cjwnl_edition_send_personalize_content] DEFAULT 0 NOT NULL,
  skin_name NVARCHAR(255) CONSTRAINT [DF_cjwnl_edition_send_skin_name] DEFAULT N'' NOT NULL,
  channel NVARCHAR(20) CONSTRAINT [DF_cjwnl_edition_send_channel] DEFAULT N'email' NOT NULL,
  schedule_id INT CONSTRAINT [DF_cjwnl_edition_send_schedule_id] DEFAULT 0 NOT NULL,
  tracking_mode SMALLINT CONSTRAINT [DF_cjwnl_edition_send_tracking_mode] DEFAULT 0 NOT NULL,
  ab_test_id INT CONSTRAINT [DF_cjwnl_edition_send_ab_test_id] DEFAULT 0 NOT NULL,
  test_group_id INT CONSTRAINT [DF_cjwnl_edition_send_test_group_id] DEFAULT 0 NOT NULL,
  throttle_transport NVARCHAR(50) CONSTRAINT [DF_cjwnl_edition_send_throttle_transport] DEFAULT N'' NOT NULL,
  segment_id INT CONSTRAINT [DF_cjwnl_edition_send_segment_id] DEFAULT 0 NOT NULL,
  series_step_id INT CONSTRAINT [DF_cjwnl_edition_send_series_step_id] DEFAULT 0 NOT NULL,
  report_sent INT CONSTRAINT [DF_cjwnl_edition_send_report_sent] DEFAULT 0 NOT NULL
);
ALTER TABLE cjwnl_edition_send ADD CONSTRAINT [PK_cjwnl_edition_send] PRIMARY KEY (id);
CREATE INDEX [edition_contentobject_id] ON cjwnl_edition_send (edition_contentobject_id);
CREATE INDEX [edition_contentobject_version] ON cjwnl_edition_send (edition_contentobject_version);
CREATE INDEX [list_contentobject_id] ON cjwnl_edition_send (list_contentobject_id);

CREATE TABLE cjwnl_edition_send_item (
  id INT IDENTITY(1,1) NOT NULL,
  edition_send_id INT CONSTRAINT [DF_cjwnl_edition_send_item_edition_send_id] DEFAULT 0 NOT NULL,
  newsletter_user_id INT CONSTRAINT [DF_cjwnl_edition_send_item_newsletter_user_id] DEFAULT 0 NOT NULL,
  output_format_id SMALLINT CONSTRAINT [DF_cjwnl_edition_send_item_output_format_id] DEFAULT 0 NOT NULL,
  subscription_id INT CONSTRAINT [DF_cjwnl_edition_send_item_subscription_id] DEFAULT 0 NOT NULL,
  created INT CONSTRAINT [DF_cjwnl_edition_send_item_created] DEFAULT 0 NOT NULL,
  processed INT CONSTRAINT [DF_cjwnl_edition_send_item_processed] DEFAULT 0 NOT NULL,
  status SMALLINT CONSTRAINT [DF_cjwnl_edition_send_item_status] DEFAULT 0 NOT NULL,
  hash NVARCHAR(255) CONSTRAINT [DF_cjwnl_edition_send_item_hash] DEFAULT N'' NOT NULL,
  bounced INT CONSTRAINT [DF_cjwnl_edition_send_item_bounced] DEFAULT 0 NOT NULL,
  retry_count SMALLINT CONSTRAINT [DF_cjwnl_edition_send_item_retry_count] DEFAULT 0 NOT NULL,
  next_retry INT CONSTRAINT [DF_cjwnl_edition_send_item_next_retry] DEFAULT 0 NOT NULL,
  batch_id INT CONSTRAINT [DF_cjwnl_edition_send_item_batch_id] DEFAULT 0 NOT NULL,
  language NVARCHAR(20) CONSTRAINT [DF_cjwnl_edition_send_item_language] DEFAULT N'' NOT NULL,
  ab_variant_id INT CONSTRAINT [DF_cjwnl_edition_send_item_ab_variant_id] DEFAULT 0 NOT NULL,
  first_opened INT CONSTRAINT [DF_cjwnl_edition_send_item_first_opened] DEFAULT 0 NOT NULL,
  open_count INT CONSTRAINT [DF_cjwnl_edition_send_item_open_count] DEFAULT 0 NOT NULL,
  click_count INT CONSTRAINT [DF_cjwnl_edition_send_item_click_count] DEFAULT 0 NOT NULL,
  person_tracking SMALLINT CONSTRAINT [DF_cjwnl_edition_send_item_person_tracking] DEFAULT 0 NOT NULL,
  bounce_kind NVARCHAR(16) CONSTRAINT [DF_cjwnl_edition_send_item_bounce_kind] DEFAULT N'' NOT NULL
);
ALTER TABLE cjwnl_edition_send_item ADD CONSTRAINT [PK_cjwnl_edition_send_item] PRIMARY KEY (id);
CREATE INDEX [edition_send_id] ON cjwnl_edition_send_item (edition_send_id);
CREATE INDEX [newsletter_user_id] ON cjwnl_edition_send_item (newsletter_user_id);
CREATE INDEX [subscription_id] ON cjwnl_edition_send_item (subscription_id);

CREATE TABLE cjwnl_edition_send_output (
  id INT IDENTITY(1,1) NOT NULL,
  edition_send_id INT CONSTRAINT [DF_cjwnl_edition_send_output_edition_send_id] DEFAULT 0 NOT NULL,
  language NVARCHAR(20) CONSTRAINT [DF_cjwnl_edition_send_output_language] DEFAULT N'' NOT NULL,
  output_xml NVARCHAR(MAX) CONSTRAINT [DF_cjwnl_edition_send_output_output_xml] DEFAULT NULL NULL,
  created INT CONSTRAINT [DF_cjwnl_edition_send_output_created] DEFAULT 0 NOT NULL
);
ALTER TABLE cjwnl_edition_send_output ADD CONSTRAINT [PK_cjwnl_edition_send_output] PRIMARY KEY (id);
CREATE UNIQUE INDEX [cjwnl_edition_send_output_lang] ON cjwnl_edition_send_output (edition_send_id, language);

CREATE TABLE cjwnl_import (
  id INT IDENTITY(1,1) NOT NULL,
  type NVARCHAR(255) CONSTRAINT [DF_cjwnl_import_type] DEFAULT N'' NOT NULL,
  list_contentobject_id INT CONSTRAINT [DF_cjwnl_import_list_contentobject_id] DEFAULT NULL NULL,
  created INT CONSTRAINT [DF_cjwnl_import_created] DEFAULT NULL NULL,
  creator_contentobject_id NVARCHAR(45) CONSTRAINT [DF_cjwnl_import_creator_contentobject_id] DEFAULT NULL NULL,
  note NVARCHAR(MAX) NULL,
  data_text NVARCHAR(MAX) NOT NULL,
  remote_id NVARCHAR(255) CONSTRAINT [DF_cjwnl_import_remote_id] DEFAULT N'' NOT NULL,
  data_xml NVARCHAR(MAX) NOT NULL,
  imported INT CONSTRAINT [DF_cjwnl_import_imported] DEFAULT 0 NOT NULL,
  imported_user_count INT CONSTRAINT [DF_cjwnl_import_imported_user_count] DEFAULT 0 NOT NULL,
  imported_subscription_count INT CONSTRAINT [DF_cjwnl_import_imported_subscription_count] DEFAULT 0 NOT NULL,
  mapping_id INT CONSTRAINT [DF_cjwnl_import_mapping_id] DEFAULT 0 NOT NULL,
  is_dry_run SMALLINT CONSTRAINT [DF_cjwnl_import_is_dry_run] DEFAULT 0 NOT NULL,
  consent_source NVARCHAR(100) CONSTRAINT [DF_cjwnl_import_consent_source] DEFAULT N'' NOT NULL,
  status SMALLINT CONSTRAINT [DF_cjwnl_import_status] DEFAULT 0 NOT NULL,
  skipped_count INT CONSTRAINT [DF_cjwnl_import_skipped_count] DEFAULT 0 NOT NULL,
  error_count INT CONSTRAINT [DF_cjwnl_import_error_count] DEFAULT 0 NOT NULL
);
ALTER TABLE cjwnl_import ADD CONSTRAINT [PK_cjwnl_import] PRIMARY KEY (id);

CREATE TABLE cjwnl_import_mapping (
  id INT IDENTITY(1,1) NOT NULL,
  name NVARCHAR(255) CONSTRAINT [DF_cjwnl_import_mapping_name] DEFAULT N'' NOT NULL,
  list_contentobject_id INT CONSTRAINT [DF_cjwnl_import_mapping_list_contentobject_id] DEFAULT 0 NOT NULL,
  mapping NVARCHAR(MAX) CONSTRAINT [DF_cjwnl_import_mapping_mapping] DEFAULT NULL NULL,
  delimiter NVARCHAR(5) CONSTRAINT [DF_cjwnl_import_mapping_delimiter] DEFAULT N';' NOT NULL,
  has_header SMALLINT CONSTRAINT [DF_cjwnl_import_mapping_has_header] DEFAULT 1 NOT NULL,
  encoding NVARCHAR(20) CONSTRAINT [DF_cjwnl_import_mapping_encoding] DEFAULT N'UTF-8' NOT NULL,
  consent_source NVARCHAR(100) CONSTRAINT [DF_cjwnl_import_mapping_consent_source] DEFAULT N'' NOT NULL,
  creator_contentobject_id INT CONSTRAINT [DF_cjwnl_import_mapping_creator_contentobject_id] DEFAULT 0 NOT NULL,
  created INT CONSTRAINT [DF_cjwnl_import_mapping_created] DEFAULT 0 NOT NULL,
  modified INT CONSTRAINT [DF_cjwnl_import_mapping_modified] DEFAULT 0 NOT NULL
);
ALTER TABLE cjwnl_import_mapping ADD CONSTRAINT [PK_cjwnl_import_mapping] PRIMARY KEY (id);
CREATE INDEX [cjwnl_import_mapping_list] ON cjwnl_import_mapping (list_contentobject_id);

CREATE TABLE cjwnl_interest (
  id INT IDENTITY(1,1) NOT NULL,
  list_contentobject_id INT CONSTRAINT [DF_cjwnl_interest_list_contentobject_id] DEFAULT 0 NOT NULL,
  identifier NVARCHAR(100) CONSTRAINT [DF_cjwnl_interest_identifier] DEFAULT N'' NOT NULL,
  name NVARCHAR(255) CONSTRAINT [DF_cjwnl_interest_name] DEFAULT N'' NOT NULL,
  source NVARCHAR(20) CONSTRAINT [DF_cjwnl_interest_source] DEFAULT N'topic' NOT NULL,
  eztags_id INT CONSTRAINT [DF_cjwnl_interest_eztags_id] DEFAULT 0 NOT NULL,
  priority INT CONSTRAINT [DF_cjwnl_interest_priority] DEFAULT 0 NOT NULL,
  is_active SMALLINT CONSTRAINT [DF_cjwnl_interest_is_active] DEFAULT 1 NOT NULL,
  created INT CONSTRAINT [DF_cjwnl_interest_created] DEFAULT 0 NOT NULL,
  modified INT CONSTRAINT [DF_cjwnl_interest_modified] DEFAULT 0 NOT NULL
);
ALTER TABLE cjwnl_interest ADD CONSTRAINT [PK_cjwnl_interest] PRIMARY KEY (id);
CREATE UNIQUE INDEX [cjwnl_interest_identifier] ON cjwnl_interest (list_contentobject_id, identifier);

CREATE TABLE cjwnl_link (
  id INT IDENTITY(1,1) NOT NULL,
  edition_send_id INT CONSTRAINT [DF_cjwnl_link_edition_send_id] DEFAULT 0 NOT NULL,
  url_hash NVARCHAR(64) CONSTRAINT [DF_cjwnl_link_url_hash] DEFAULT N'' NOT NULL,
  url NVARCHAR(MAX) CONSTRAINT [DF_cjwnl_link_url] DEFAULT NULL NULL,
  contentobject_id INT CONSTRAINT [DF_cjwnl_link_contentobject_id] DEFAULT 0 NOT NULL,
  position INT CONSTRAINT [DF_cjwnl_link_position] DEFAULT 0 NOT NULL,
  click_count INT CONSTRAINT [DF_cjwnl_link_click_count] DEFAULT 0 NOT NULL,
  created INT CONSTRAINT [DF_cjwnl_link_created] DEFAULT 0 NOT NULL
);
ALTER TABLE cjwnl_link ADD CONSTRAINT [PK_cjwnl_link] PRIMARY KEY (id);
CREATE UNIQUE INDEX [cjwnl_link_send_url] ON cjwnl_link (edition_send_id, url_hash);
CREATE INDEX [cjwnl_link_object] ON cjwnl_link (contentobject_id);

CREATE TABLE cjwnl_link_click (
  id INT IDENTITY(1,1) NOT NULL,
  link_id INT CONSTRAINT [DF_cjwnl_link_click_link_id] DEFAULT 0 NOT NULL,
  edition_send_item_id INT CONSTRAINT [DF_cjwnl_link_click_edition_send_item_id] DEFAULT 0 NOT NULL,
  created INT CONSTRAINT [DF_cjwnl_link_click_created] DEFAULT 0 NOT NULL
);
ALTER TABLE cjwnl_link_click ADD CONSTRAINT [PK_cjwnl_link_click] PRIMARY KEY (id);
CREATE INDEX [cjwnl_link_click_link] ON cjwnl_link_click (link_id);
CREATE INDEX [cjwnl_link_click_item] ON cjwnl_link_click (edition_send_item_id);
CREATE INDEX [cjwnl_link_click_created] ON cjwnl_link_click (created);

CREATE TABLE cjwnl_list (
  contentobject_attribute_id INT CONSTRAINT [DF_cjwnl_list_contentobject_attribute_id] DEFAULT 0 NOT NULL,
  contentobject_attribute_version INT CONSTRAINT [DF_cjwnl_list_contentobject_attribute_version] DEFAULT 0 NOT NULL,
  contentobject_id INT CONSTRAINT [DF_cjwnl_list_contentobject_id] DEFAULT 0 NOT NULL,
  contentclass_id INT CONSTRAINT [DF_cjwnl_list_contentclass_id] DEFAULT 0 NOT NULL,
  main_siteaccess NVARCHAR(255) CONSTRAINT [DF_cjwnl_list_main_siteaccess] DEFAULT N'' NOT NULL,
  siteaccess_array_string NVARCHAR(255) CONSTRAINT [DF_cjwnl_list_siteaccess_array_string] DEFAULT N'' NOT NULL,
  output_format_array_string NVARCHAR(255) CONSTRAINT [DF_cjwnl_list_output_format_array_string] DEFAULT N'' NOT NULL,
  email_sender_name NVARCHAR(255) CONSTRAINT [DF_cjwnl_list_email_sender_name] DEFAULT N'' NOT NULL,
  email_sender NVARCHAR(255) CONSTRAINT [DF_cjwnl_list_email_sender] DEFAULT N'' NOT NULL,
  email_reply_to NVARCHAR(255) CONSTRAINT [DF_cjwnl_list_email_reply_to] DEFAULT N'' NOT NULL,
  email_return_path NVARCHAR(255) CONSTRAINT [DF_cjwnl_list_email_return_path] DEFAULT N'' NOT NULL,
  email_receiver_test NVARCHAR(255) CONSTRAINT [DF_cjwnl_list_email_receiver_test] DEFAULT N'' NOT NULL,
  auto_approve_registered_user SMALLINT CONSTRAINT [DF_cjwnl_list_auto_approve_registered_user] DEFAULT 0 NOT NULL,
  skin_name NVARCHAR(255) CONSTRAINT [DF_cjwnl_list_skin_name] DEFAULT N'default' NOT NULL,
  personalize_content SMALLINT CONSTRAINT [DF_cjwnl_list_personalize_content] DEFAULT 0 NOT NULL,
  user_data_fields NVARCHAR(MAX) NOT NULL,
  is_virtual SMALLINT CONSTRAINT [DF_cjwnl_list_is_virtual] DEFAULT 0 NOT NULL,
  virtual_filter NVARCHAR(MAX) NOT NULL,
  skin_name_array_string NVARCHAR(255) CONSTRAINT [DF_cjwnl_list_skin_name_array_string] DEFAULT N'' NOT NULL,
  main_language NVARCHAR(20) CONSTRAINT [DF_cjwnl_list_main_language] DEFAULT N'' NOT NULL,
  language_array_string NVARCHAR(255) CONSTRAINT [DF_cjwnl_list_language_array_string] DEFAULT N'' NOT NULL,
  interest_source NVARCHAR(20) CONSTRAINT [DF_cjwnl_list_interest_source] DEFAULT N'' NOT NULL,
  approval_required SMALLINT CONSTRAINT [DF_cjwnl_list_approval_required] DEFAULT 0 NOT NULL,
  article_pool_id INT CONSTRAINT [DF_cjwnl_list_article_pool_id] DEFAULT 0 NOT NULL,
  tracking_mode SMALLINT CONSTRAINT [DF_cjwnl_list_tracking_mode] DEFAULT 0 NOT NULL,
  sms_enabled SMALLINT CONSTRAINT [DF_cjwnl_list_sms_enabled] DEFAULT 0 NOT NULL,
  sms_sender NVARCHAR(50) CONSTRAINT [DF_cjwnl_list_sms_sender] DEFAULT N'' NOT NULL
);
ALTER TABLE cjwnl_list ADD CONSTRAINT [PK_cjwnl_list] PRIMARY KEY (contentobject_attribute_id, contentobject_attribute_version);
CREATE INDEX [contentobject_attribute_id] ON cjwnl_list (contentobject_attribute_id);
CREATE INDEX [contentobject_attribute_version] ON cjwnl_list (contentobject_attribute_version);
CREATE INDEX [contentobject_id] ON cjwnl_list (contentobject_id);

CREATE TABLE cjwnl_mailbox (
  id INT IDENTITY(1,1) NOT NULL,
  email NVARCHAR(255) CONSTRAINT [DF_cjwnl_mailbox_email] DEFAULT NULL NULL,
  server NVARCHAR(255) CONSTRAINT [DF_cjwnl_mailbox_server] DEFAULT NULL NULL,
  port INT CONSTRAINT [DF_cjwnl_mailbox_port] DEFAULT NULL NULL,
  user_name NVARCHAR(255) CONSTRAINT [DF_cjwnl_mailbox_user_name] DEFAULT NULL NULL,
  password NVARCHAR(255) CONSTRAINT [DF_cjwnl_mailbox_password] DEFAULT NULL NULL,
  type NVARCHAR(10) CONSTRAINT [DF_cjwnl_mailbox_type] DEFAULT N'imap' NULL,
  delete_mails_from_server SMALLINT CONSTRAINT [DF_cjwnl_mailbox_delete_mails_from_server] DEFAULT 0 NOT NULL,
  is_ssl SMALLINT CONSTRAINT [DF_cjwnl_mailbox_is_ssl] DEFAULT 0 NOT NULL,
  is_activated SMALLINT CONSTRAINT [DF_cjwnl_mailbox_is_activated] DEFAULT 1 NULL,
  last_server_connect INT CONSTRAINT [DF_cjwnl_mailbox_last_server_connect] DEFAULT NULL NULL,
  imap_folder NVARCHAR(255) CONSTRAINT [DF_cjwnl_mailbox_imap_folder] DEFAULT N'' NOT NULL,
  processed_folder NVARCHAR(255) CONSTRAINT [DF_cjwnl_mailbox_processed_folder] DEFAULT N'' NOT NULL
);
ALTER TABLE cjwnl_mailbox ADD CONSTRAINT [PK_cjwnl_mailbox] PRIMARY KEY (id);

CREATE TABLE cjwnl_mailbox_item (
  id INT IDENTITY(1,1) NOT NULL,
  mailbox_id INT CONSTRAINT [DF_cjwnl_mailbox_item_mailbox_id] DEFAULT NULL NULL,
  message_id INT CONSTRAINT [DF_cjwnl_mailbox_item_message_id] DEFAULT NULL NULL,
  message_identifier NVARCHAR(50) CONSTRAINT [DF_cjwnl_mailbox_item_message_identifier] DEFAULT NULL NULL,
  message_size INT CONSTRAINT [DF_cjwnl_mailbox_item_message_size] DEFAULT 0 NOT NULL,
  created INT CONSTRAINT [DF_cjwnl_mailbox_item_created] DEFAULT NULL NULL,
  processed INT CONSTRAINT [DF_cjwnl_mailbox_item_processed] DEFAULT NULL NULL,
  bounce_code NVARCHAR(255) CONSTRAINT [DF_cjwnl_mailbox_item_bounce_code] DEFAULT NULL NULL,
  email_from NVARCHAR(255) CONSTRAINT [DF_cjwnl_mailbox_item_email_from] DEFAULT NULL NULL,
  email_to NVARCHAR(255) CONSTRAINT [DF_cjwnl_mailbox_item_email_to] DEFAULT NULL NULL,
  email_subject NVARCHAR(255) CONSTRAINT [DF_cjwnl_mailbox_item_email_subject] DEFAULT NULL NULL,
  email_send_date INT CONSTRAINT [DF_cjwnl_mailbox_item_email_send_date] DEFAULT NULL NULL,
  edition_send_id INT CONSTRAINT [DF_cjwnl_mailbox_item_edition_send_id] DEFAULT NULL NULL,
  edition_send_item_id INT CONSTRAINT [DF_cjwnl_mailbox_item_edition_send_item_id] DEFAULT 0 NOT NULL,
  newsletter_user_id INT CONSTRAINT [DF_cjwnl_mailbox_item_newsletter_user_id] DEFAULT NULL NULL
);
ALTER TABLE cjwnl_mailbox_item ADD CONSTRAINT [PK_cjwnl_mailbox_item] PRIMARY KEY (id);
CREATE INDEX [edition_send_id] ON cjwnl_mailbox_item (edition_send_id);
CREATE INDEX [mailbox_id] ON cjwnl_mailbox_item (mailbox_id);
CREATE INDEX [newsletter_user_id] ON cjwnl_mailbox_item (newsletter_user_id);

CREATE TABLE cjwnl_mailin_address (
  id INT IDENTITY(1,1) NOT NULL,
  list_contentobject_id INT CONSTRAINT [DF_cjwnl_mailin_address_list_contentobject_id] DEFAULT 0 NOT NULL,
  email NVARCHAR(255) CONSTRAINT [DF_cjwnl_mailin_address_email] DEFAULT N'' NOT NULL,
  plus_tag NVARCHAR(100) CONSTRAINT [DF_cjwnl_mailin_address_plus_tag] DEFAULT N'' NOT NULL,
  action NVARCHAR(20) CONSTRAINT [DF_cjwnl_mailin_address_action] DEFAULT N'both' NOT NULL,
  mailbox_id INT CONSTRAINT [DF_cjwnl_mailin_address_mailbox_id] DEFAULT 0 NOT NULL,
  is_active SMALLINT CONSTRAINT [DF_cjwnl_mailin_address_is_active] DEFAULT 1 NOT NULL,
  created INT CONSTRAINT [DF_cjwnl_mailin_address_created] DEFAULT 0 NOT NULL,
  modified INT CONSTRAINT [DF_cjwnl_mailin_address_modified] DEFAULT 0 NOT NULL
);
ALTER TABLE cjwnl_mailin_address ADD CONSTRAINT [PK_cjwnl_mailin_address] PRIMARY KEY (id);
CREATE UNIQUE INDEX [cjwnl_mailin_address_email] ON cjwnl_mailin_address (email, plus_tag);
CREATE INDEX [cjwnl_mailin_address_list] ON cjwnl_mailin_address (list_contentobject_id);

CREATE TABLE cjwnl_mailin_message (
  id INT IDENTITY(1,1) NOT NULL,
  mailin_address_id INT CONSTRAINT [DF_cjwnl_mailin_message_mailin_address_id] DEFAULT 0 NOT NULL,
  message_identifier NVARCHAR(255) CONSTRAINT [DF_cjwnl_mailin_message_message_identifier] DEFAULT N'' NOT NULL,
  email_from NVARCHAR(255) CONSTRAINT [DF_cjwnl_mailin_message_email_from] DEFAULT N'' NOT NULL,
  action NVARCHAR(20) CONSTRAINT [DF_cjwnl_mailin_message_action] DEFAULT N'' NOT NULL,
  status SMALLINT CONSTRAINT [DF_cjwnl_mailin_message_status] DEFAULT 0 NOT NULL,
  pending_token NVARCHAR(64) CONSTRAINT [DF_cjwnl_mailin_message_pending_token] DEFAULT N'' NOT NULL,
  newsletter_user_id INT CONSTRAINT [DF_cjwnl_mailin_message_newsletter_user_id] DEFAULT 0 NOT NULL,
  note NVARCHAR(MAX) CONSTRAINT [DF_cjwnl_mailin_message_note] DEFAULT NULL NULL,
  created INT CONSTRAINT [DF_cjwnl_mailin_message_created] DEFAULT 0 NOT NULL,
  processed INT CONSTRAINT [DF_cjwnl_mailin_message_processed] DEFAULT 0 NOT NULL
);
ALTER TABLE cjwnl_mailin_message ADD CONSTRAINT [PK_cjwnl_mailin_message] PRIMARY KEY (id);
CREATE INDEX [cjwnl_mailin_message_ident] ON cjwnl_mailin_message (message_identifier);
CREATE INDEX [cjwnl_mailin_message_status] ON cjwnl_mailin_message (status, created);

CREATE TABLE cjwnl_migration_log (
  id INT IDENTITY(1,1) NOT NULL,
  run_id NVARCHAR(40) CONSTRAINT [DF_cjwnl_migration_log_run_id] DEFAULT N'' NOT NULL,
  source_table NVARCHAR(100) CONSTRAINT [DF_cjwnl_migration_log_source_table] DEFAULT N'' NOT NULL,
  source_id NVARCHAR(100) CONSTRAINT [DF_cjwnl_migration_log_source_id] DEFAULT N'' NOT NULL,
  target_table NVARCHAR(100) CONSTRAINT [DF_cjwnl_migration_log_target_table] DEFAULT N'' NOT NULL,
  target_id INT CONSTRAINT [DF_cjwnl_migration_log_target_id] DEFAULT 0 NOT NULL,
  action NVARCHAR(20) CONSTRAINT [DF_cjwnl_migration_log_action] DEFAULT N'' NOT NULL,
  is_dry_run SMALLINT CONSTRAINT [DF_cjwnl_migration_log_is_dry_run] DEFAULT 0 NOT NULL,
  message NVARCHAR(MAX) CONSTRAINT [DF_cjwnl_migration_log_message] DEFAULT NULL NULL,
  created INT CONSTRAINT [DF_cjwnl_migration_log_created] DEFAULT 0 NOT NULL
);
ALTER TABLE cjwnl_migration_log ADD CONSTRAINT [PK_cjwnl_migration_log] PRIMARY KEY (id);
CREATE INDEX [cjwnl_migration_log_run] ON cjwnl_migration_log (run_id);
CREATE INDEX [cjwnl_migration_log_source] ON cjwnl_migration_log (source_table, source_id);

CREATE TABLE cjwnl_open (
  id INT IDENTITY(1,1) NOT NULL,
  edition_send_id INT CONSTRAINT [DF_cjwnl_open_edition_send_id] DEFAULT 0 NOT NULL,
  edition_send_item_id INT CONSTRAINT [DF_cjwnl_open_edition_send_item_id] DEFAULT 0 NOT NULL,
  created INT CONSTRAINT [DF_cjwnl_open_created] DEFAULT 0 NOT NULL
);
ALTER TABLE cjwnl_open ADD CONSTRAINT [PK_cjwnl_open] PRIMARY KEY (id);
CREATE INDEX [cjwnl_open_send] ON cjwnl_open (edition_send_id);
CREATE INDEX [cjwnl_open_item] ON cjwnl_open (edition_send_item_id);
CREATE INDEX [cjwnl_open_created] ON cjwnl_open (created);

CREATE TABLE cjwnl_schedule (
  id INT IDENTITY(1,1) NOT NULL,
  list_contentobject_id INT CONSTRAINT [DF_cjwnl_schedule_list_contentobject_id] DEFAULT 0 NOT NULL,
  mode NVARCHAR(20) CONSTRAINT [DF_cjwnl_schedule_mode] DEFAULT N'latest' NOT NULL,
  template_edition_contentobject_id INT CONSTRAINT [DF_cjwnl_schedule_template_edition_contentobject_id] DEFAULT 0 NOT NULL,
  recurrence_type NVARCHAR(1) CONSTRAINT [DF_cjwnl_schedule_recurrence_type] DEFAULT N'w' NOT NULL,
  recurrence_value NVARCHAR(255) CONSTRAINT [DF_cjwnl_schedule_recurrence_value] DEFAULT N'' NOT NULL,
  send_time INT CONSTRAINT [DF_cjwnl_schedule_send_time] DEFAULT 0 NOT NULL,
  timezone NVARCHAR(64) CONSTRAINT [DF_cjwnl_schedule_timezone] DEFAULT N'' NOT NULL,
  auto_fill SMALLINT CONSTRAINT [DF_cjwnl_schedule_auto_fill] DEFAULT 0 NOT NULL,
  article_pool_id INT CONSTRAINT [DF_cjwnl_schedule_article_pool_id] DEFAULT 0 NOT NULL,
  skip_if_empty SMALLINT CONSTRAINT [DF_cjwnl_schedule_skip_if_empty] DEFAULT 1 NOT NULL,
  condition_handler NVARCHAR(255) CONSTRAINT [DF_cjwnl_schedule_condition_handler] DEFAULT N'' NOT NULL,
  next_run INT CONSTRAINT [DF_cjwnl_schedule_next_run] DEFAULT 0 NOT NULL,
  last_run INT CONSTRAINT [DF_cjwnl_schedule_last_run] DEFAULT 0 NOT NULL,
  last_edition_send_id INT CONSTRAINT [DF_cjwnl_schedule_last_edition_send_id] DEFAULT 0 NOT NULL,
  last_result NVARCHAR(50) CONSTRAINT [DF_cjwnl_schedule_last_result] DEFAULT N'' NOT NULL,
  status SMALLINT CONSTRAINT [DF_cjwnl_schedule_status] DEFAULT 0 NOT NULL,
  creator_contentobject_id INT CONSTRAINT [DF_cjwnl_schedule_creator_contentobject_id] DEFAULT 0 NOT NULL,
  created INT CONSTRAINT [DF_cjwnl_schedule_created] DEFAULT 0 NOT NULL,
  modified INT CONSTRAINT [DF_cjwnl_schedule_modified] DEFAULT 0 NOT NULL
);
ALTER TABLE cjwnl_schedule ADD CONSTRAINT [PK_cjwnl_schedule] PRIMARY KEY (id);
CREATE INDEX [cjwnl_schedule_due] ON cjwnl_schedule (status, next_run);
CREATE INDEX [cjwnl_schedule_list] ON cjwnl_schedule (list_contentobject_id);

CREATE TABLE cjwnl_schedule_log (
  id INT IDENTITY(1,1) NOT NULL,
  schedule_id INT CONSTRAINT [DF_cjwnl_schedule_log_schedule_id] DEFAULT 0 NOT NULL,
  run_at INT CONSTRAINT [DF_cjwnl_schedule_log_run_at] DEFAULT 0 NOT NULL,
  result NVARCHAR(20) CONSTRAINT [DF_cjwnl_schedule_log_result] DEFAULT N'' NOT NULL,
  edition_contentobject_id INT CONSTRAINT [DF_cjwnl_schedule_log_edition_contentobject_id] DEFAULT 0 NOT NULL,
  edition_send_id INT CONSTRAINT [DF_cjwnl_schedule_log_edition_send_id] DEFAULT 0 NOT NULL,
  article_count INT CONSTRAINT [DF_cjwnl_schedule_log_article_count] DEFAULT 0 NOT NULL,
  message NVARCHAR(MAX) CONSTRAINT [DF_cjwnl_schedule_log_message] DEFAULT NULL NULL
);
ALTER TABLE cjwnl_schedule_log ADD CONSTRAINT [PK_cjwnl_schedule_log] PRIMARY KEY (id);
CREATE INDEX [cjwnl_schedule_log_schedule] ON cjwnl_schedule_log (schedule_id, run_at);

CREATE TABLE cjwnl_send_batch (
  id INT IDENTITY(1,1) NOT NULL,
  edition_send_id INT CONSTRAINT [DF_cjwnl_send_batch_edition_send_id] DEFAULT 0 NOT NULL,
  channel NVARCHAR(20) CONSTRAINT [DF_cjwnl_send_batch_channel] DEFAULT N'email' NOT NULL,
  batch_number INT CONSTRAINT [DF_cjwnl_send_batch_batch_number] DEFAULT 0 NOT NULL,
  item_count INT CONSTRAINT [DF_cjwnl_send_batch_item_count] DEFAULT 0 NOT NULL,
  sent_count INT CONSTRAINT [DF_cjwnl_send_batch_sent_count] DEFAULT 0 NOT NULL,
  failed_count INT CONSTRAINT [DF_cjwnl_send_batch_failed_count] DEFAULT 0 NOT NULL,
  last_item_id INT CONSTRAINT [DF_cjwnl_send_batch_last_item_id] DEFAULT 0 NOT NULL,
  status SMALLINT CONSTRAINT [DF_cjwnl_send_batch_status] DEFAULT 0 NOT NULL,
  created INT CONSTRAINT [DF_cjwnl_send_batch_created] DEFAULT 0 NOT NULL,
  started INT CONSTRAINT [DF_cjwnl_send_batch_started] DEFAULT 0 NOT NULL,
  finished INT CONSTRAINT [DF_cjwnl_send_batch_finished] DEFAULT 0 NOT NULL
);
ALTER TABLE cjwnl_send_batch ADD CONSTRAINT [PK_cjwnl_send_batch] PRIMARY KEY (id);
CREATE INDEX [cjwnl_send_batch_send] ON cjwnl_send_batch (edition_send_id, status);

CREATE TABLE cjwnl_sms_code (
  id INT IDENTITY(1,1) NOT NULL,
  newsletter_user_id INT CONSTRAINT [DF_cjwnl_sms_code_newsletter_user_id] DEFAULT 0 NOT NULL,
  phone_number NVARCHAR(50) CONSTRAINT [DF_cjwnl_sms_code_phone_number] DEFAULT N'' NOT NULL,
  code_hash NVARCHAR(64) CONSTRAINT [DF_cjwnl_sms_code_code_hash] DEFAULT N'' NOT NULL,
  purpose NVARCHAR(20) CONSTRAINT [DF_cjwnl_sms_code_purpose] DEFAULT N'confirm' NOT NULL,
  attempts SMALLINT CONSTRAINT [DF_cjwnl_sms_code_attempts] DEFAULT 0 NOT NULL,
  expires INT CONSTRAINT [DF_cjwnl_sms_code_expires] DEFAULT 0 NOT NULL,
  used INT CONSTRAINT [DF_cjwnl_sms_code_used] DEFAULT 0 NOT NULL,
  created INT CONSTRAINT [DF_cjwnl_sms_code_created] DEFAULT 0 NOT NULL
);
ALTER TABLE cjwnl_sms_code ADD CONSTRAINT [PK_cjwnl_sms_code] PRIMARY KEY (id);
CREATE INDEX [cjwnl_sms_code_user] ON cjwnl_sms_code (newsletter_user_id, purpose);

CREATE TABLE cjwnl_sms_inbound (
  id INT IDENTITY(1,1) NOT NULL,
  phone_number NVARCHAR(50) CONSTRAINT [DF_cjwnl_sms_inbound_phone_number] DEFAULT N'' NOT NULL,
  keyword NVARCHAR(50) CONSTRAINT [DF_cjwnl_sms_inbound_keyword] DEFAULT N'' NOT NULL,
  body NVARCHAR(MAX) CONSTRAINT [DF_cjwnl_sms_inbound_body] DEFAULT NULL NULL,
  newsletter_user_id INT CONSTRAINT [DF_cjwnl_sms_inbound_newsletter_user_id] DEFAULT 0 NOT NULL,
  action NVARCHAR(20) CONSTRAINT [DF_cjwnl_sms_inbound_action] DEFAULT N'' NOT NULL,
  provider_message_id NVARCHAR(255) CONSTRAINT [DF_cjwnl_sms_inbound_provider_message_id] DEFAULT N'' NOT NULL,
  created INT CONSTRAINT [DF_cjwnl_sms_inbound_created] DEFAULT 0 NOT NULL,
  processed INT CONSTRAINT [DF_cjwnl_sms_inbound_processed] DEFAULT 0 NOT NULL
);
ALTER TABLE cjwnl_sms_inbound ADD CONSTRAINT [PK_cjwnl_sms_inbound] PRIMARY KEY (id);
CREATE INDEX [cjwnl_sms_inbound_phone] ON cjwnl_sms_inbound (phone_number);

CREATE TABLE cjwnl_sms_message (
  id INT IDENTITY(1,1) NOT NULL,
  edition_send_id INT CONSTRAINT [DF_cjwnl_sms_message_edition_send_id] DEFAULT 0 NOT NULL,
  newsletter_user_id INT CONSTRAINT [DF_cjwnl_sms_message_newsletter_user_id] DEFAULT 0 NOT NULL,
  phone_number NVARCHAR(50) CONSTRAINT [DF_cjwnl_sms_message_phone_number] DEFAULT N'' NOT NULL,
  body NVARCHAR(MAX) CONSTRAINT [DF_cjwnl_sms_message_body] DEFAULT NULL NULL,
  status SMALLINT CONSTRAINT [DF_cjwnl_sms_message_status] DEFAULT 0 NOT NULL,
  transport NVARCHAR(50) CONSTRAINT [DF_cjwnl_sms_message_transport] DEFAULT N'' NOT NULL,
  provider_message_id NVARCHAR(255) CONSTRAINT [DF_cjwnl_sms_message_provider_message_id] DEFAULT N'' NOT NULL,
  error NVARCHAR(MAX) CONSTRAINT [DF_cjwnl_sms_message_error] DEFAULT NULL NULL,
  batch_id INT CONSTRAINT [DF_cjwnl_sms_message_batch_id] DEFAULT 0 NOT NULL,
  created INT CONSTRAINT [DF_cjwnl_sms_message_created] DEFAULT 0 NOT NULL,
  processed INT CONSTRAINT [DF_cjwnl_sms_message_processed] DEFAULT 0 NOT NULL
);
ALTER TABLE cjwnl_sms_message ADD CONSTRAINT [PK_cjwnl_sms_message] PRIMARY KEY (id);
CREATE INDEX [cjwnl_sms_message_send] ON cjwnl_sms_message (edition_send_id, status);
CREATE INDEX [cjwnl_sms_message_user] ON cjwnl_sms_message (newsletter_user_id);

CREATE TABLE cjwnl_stat_total (
  id INT IDENTITY(1,1) NOT NULL,
  edition_send_id INT CONSTRAINT [DF_cjwnl_stat_total_edition_send_id] DEFAULT 0 NOT NULL,
  link_id INT CONSTRAINT [DF_cjwnl_stat_total_link_id] DEFAULT 0 NOT NULL,
  stat_type NVARCHAR(20) CONSTRAINT [DF_cjwnl_stat_total_stat_type] DEFAULT N'' NOT NULL,
  stat_day INT CONSTRAINT [DF_cjwnl_stat_total_stat_day] DEFAULT 0 NOT NULL,
  total INT CONSTRAINT [DF_cjwnl_stat_total_total] DEFAULT 0 NOT NULL
);
ALTER TABLE cjwnl_stat_total ADD CONSTRAINT [PK_cjwnl_stat_total] PRIMARY KEY (id);
CREATE UNIQUE INDEX [cjwnl_stat_total_key] ON cjwnl_stat_total (edition_send_id, link_id, stat_type, stat_day);
CREATE INDEX [cjwnl_stat_total_day] ON cjwnl_stat_total (stat_type, stat_day);

CREATE TABLE cjwnl_subscription (
  id INT IDENTITY(1,1) NOT NULL,
  list_contentobject_id INT CONSTRAINT [DF_cjwnl_subscription_list_contentobject_id] DEFAULT 0 NOT NULL,
  newsletter_user_id INT CONSTRAINT [DF_cjwnl_subscription_newsletter_user_id] DEFAULT NULL NULL,
  hash NVARCHAR(255) CONSTRAINT [DF_cjwnl_subscription_hash] DEFAULT N'' NOT NULL,
  status SMALLINT CONSTRAINT [DF_cjwnl_subscription_status] DEFAULT 0 NOT NULL,
  output_format_array_string NVARCHAR(255) CONSTRAINT [DF_cjwnl_subscription_output_format_array_string] DEFAULT N'' NOT NULL,
  creator_contentobject_id INT CONSTRAINT [DF_cjwnl_subscription_creator_contentobject_id] DEFAULT 0 NOT NULL,
  created INT CONSTRAINT [DF_cjwnl_subscription_created] DEFAULT 0 NOT NULL,
  modifier_contentobject_id INT CONSTRAINT [DF_cjwnl_subscription_modifier_contentobject_id] DEFAULT 0 NOT NULL,
  modified INT CONSTRAINT [DF_cjwnl_subscription_modified] DEFAULT 0 NOT NULL,
  confirmed INT CONSTRAINT [DF_cjwnl_subscription_confirmed] DEFAULT 0 NOT NULL,
  approved INT CONSTRAINT [DF_cjwnl_subscription_approved] DEFAULT 0 NOT NULL,
  removed INT CONSTRAINT [DF_cjwnl_subscription_removed] DEFAULT 0 NOT NULL,
  remote_id NVARCHAR(255) CONSTRAINT [DF_cjwnl_subscription_remote_id] DEFAULT N'' NOT NULL,
  import_id INT CONSTRAINT [DF_cjwnl_subscription_import_id] DEFAULT 0 NOT NULL,
  consent_version NVARCHAR(64) CONSTRAINT [DF_cjwnl_subscription_consent_version] DEFAULT N'' NOT NULL,
  consent_channel NVARCHAR(16) CONSTRAINT [DF_cjwnl_subscription_consent_channel] DEFAULT N'' NOT NULL
);
ALTER TABLE cjwnl_subscription ADD CONSTRAINT [PK_cjwnl_subscription] PRIMARY KEY (id);
CREATE INDEX [import_id] ON cjwnl_subscription (import_id);
CREATE INDEX [list_contentobject_id] ON cjwnl_subscription (list_contentobject_id);
CREATE INDEX [newsletter_user_id] ON cjwnl_subscription (newsletter_user_id);

CREATE TABLE cjwnl_test_group (
  id INT IDENTITY(1,1) NOT NULL,
  list_contentobject_id INT CONSTRAINT [DF_cjwnl_test_group_list_contentobject_id] DEFAULT 0 NOT NULL,
  name NVARCHAR(255) CONSTRAINT [DF_cjwnl_test_group_name] DEFAULT N'' NOT NULL,
  email_list NVARCHAR(MAX) CONSTRAINT [DF_cjwnl_test_group_email_list] DEFAULT NULL NULL,
  creator_contentobject_id INT CONSTRAINT [DF_cjwnl_test_group_creator_contentobject_id] DEFAULT 0 NOT NULL,
  created INT CONSTRAINT [DF_cjwnl_test_group_created] DEFAULT 0 NOT NULL,
  modified INT CONSTRAINT [DF_cjwnl_test_group_modified] DEFAULT 0 NOT NULL
);
ALTER TABLE cjwnl_test_group ADD CONSTRAINT [PK_cjwnl_test_group] PRIMARY KEY (id);
CREATE INDEX [cjwnl_test_group_list] ON cjwnl_test_group (list_contentobject_id);

CREATE TABLE cjwnl_segment (
  id INT IDENTITY(1,1) NOT NULL,
  list_contentobject_id INT CONSTRAINT [DF_cjwnl_segment_list_contentobject_id] DEFAULT 0 NOT NULL,
  name NVARCHAR(255) CONSTRAINT [DF_cjwnl_segment_name] DEFAULT N'' NOT NULL,
  match_mode NVARCHAR(3) CONSTRAINT [DF_cjwnl_segment_match_mode] DEFAULT N'all' NOT NULL,
  conditions NVARCHAR(MAX) CONSTRAINT [DF_cjwnl_segment_conditions] DEFAULT NULL NULL,
  creator_contentobject_id INT CONSTRAINT [DF_cjwnl_segment_creator_contentobject_id] DEFAULT 0 NOT NULL,
  created INT CONSTRAINT [DF_cjwnl_segment_created] DEFAULT 0 NOT NULL,
  modified INT CONSTRAINT [DF_cjwnl_segment_modified] DEFAULT 0 NOT NULL
);
ALTER TABLE cjwnl_segment ADD CONSTRAINT [PK_cjwnl_segment] PRIMARY KEY (id);
CREATE INDEX [cjwnl_segment_list] ON cjwnl_segment (list_contentobject_id);

CREATE TABLE cjwnl_throttle_state (
  id INT IDENTITY(1,1) NOT NULL,
  transport NVARCHAR(50) CONSTRAINT [DF_cjwnl_throttle_state_transport] DEFAULT N'' NOT NULL,
  window_type NVARCHAR(10) CONSTRAINT [DF_cjwnl_throttle_state_window_type] DEFAULT N'minute' NOT NULL,
  window_start INT CONSTRAINT [DF_cjwnl_throttle_state_window_start] DEFAULT 0 NOT NULL,
  sent_count INT CONSTRAINT [DF_cjwnl_throttle_state_sent_count] DEFAULT 0 NOT NULL,
  paused_until INT CONSTRAINT [DF_cjwnl_throttle_state_paused_until] DEFAULT 0 NOT NULL,
  modified INT CONSTRAINT [DF_cjwnl_throttle_state_modified] DEFAULT 0 NOT NULL
);
ALTER TABLE cjwnl_throttle_state ADD CONSTRAINT [PK_cjwnl_throttle_state] PRIMARY KEY (id);
CREATE UNIQUE INDEX [cjwnl_throttle_state_window] ON cjwnl_throttle_state (transport, window_type);

CREATE TABLE cjwnl_user (
  id INT IDENTITY(1,1) NOT NULL,
  email NVARCHAR(255) CONSTRAINT [DF_cjwnl_user_email] DEFAULT NULL NULL,
  salutation SMALLINT CONSTRAINT [DF_cjwnl_user_salutation] DEFAULT NULL NULL,
  first_name NVARCHAR(255) CONSTRAINT [DF_cjwnl_user_first_name] DEFAULT NULL NULL,
  last_name NVARCHAR(255) CONSTRAINT [DF_cjwnl_user_last_name] DEFAULT NULL NULL,
  organisation NVARCHAR(255) CONSTRAINT [DF_cjwnl_user_organisation] DEFAULT NULL NULL,
  birthday NVARCHAR(10) CONSTRAINT [DF_cjwnl_user_birthday] DEFAULT NULL NULL,
  data_xml NVARCHAR(MAX) NULL,
  hash NVARCHAR(255) CONSTRAINT [DF_cjwnl_user_hash] DEFAULT NULL NULL,
  ez_user_id INT CONSTRAINT [DF_cjwnl_user_ez_user_id] DEFAULT NULL NULL,
  status SMALLINT CONSTRAINT [DF_cjwnl_user_status] DEFAULT 0 NOT NULL,
  creator_contentobject_id INT CONSTRAINT [DF_cjwnl_user_creator_contentobject_id] DEFAULT 0 NOT NULL,
  created INT CONSTRAINT [DF_cjwnl_user_created] DEFAULT 0 NOT NULL,
  modified INT CONSTRAINT [DF_cjwnl_user_modified] DEFAULT 0 NOT NULL,
  modifier_contentobject_id INT CONSTRAINT [DF_cjwnl_user_modifier_contentobject_id] DEFAULT 0 NOT NULL,
  confirmed INT CONSTRAINT [DF_cjwnl_user_confirmed] DEFAULT 0 NOT NULL,
  removed INT CONSTRAINT [DF_cjwnl_user_removed] DEFAULT 0 NOT NULL,
  bounced INT CONSTRAINT [DF_cjwnl_user_bounced] DEFAULT 0 NOT NULL,
  blacklisted INT CONSTRAINT [DF_cjwnl_user_blacklisted] DEFAULT 0 NOT NULL,
  note NVARCHAR(MAX) NULL,
  external_user_id INT CONSTRAINT [DF_cjwnl_user_external_user_id] DEFAULT NULL NULL,
  remote_id NVARCHAR(255) CONSTRAINT [DF_cjwnl_user_remote_id] DEFAULT NULL NULL,
  import_id INT CONSTRAINT [DF_cjwnl_user_import_id] DEFAULT NULL NULL,
  bounce_count SMALLINT CONSTRAINT [DF_cjwnl_user_bounce_count] DEFAULT 0 NULL,
  data_text NVARCHAR(MAX) NULL,
  custom_data_text_1 NVARCHAR(255) CONSTRAINT [DF_cjwnl_user_custom_data_text_1] DEFAULT N'' NOT NULL,
  custom_data_text_2 NVARCHAR(255) CONSTRAINT [DF_cjwnl_user_custom_data_text_2] DEFAULT N'' NOT NULL,
  custom_data_text_3 NVARCHAR(255) CONSTRAINT [DF_cjwnl_user_custom_data_text_3] DEFAULT N'' NOT NULL,
  custom_data_text_4 NVARCHAR(255) CONSTRAINT [DF_cjwnl_user_custom_data_text_4] DEFAULT N'' NOT NULL,
  language NVARCHAR(20) CONSTRAINT [DF_cjwnl_user_language] DEFAULT N'' NOT NULL,
  soft_bounce_count SMALLINT CONSTRAINT [DF_cjwnl_user_soft_bounce_count] DEFAULT 0 NOT NULL,
  last_bounce INT CONSTRAINT [DF_cjwnl_user_last_bounce] DEFAULT 0 NOT NULL,
  phone_number NVARCHAR(50) CONSTRAINT [DF_cjwnl_user_phone_number] DEFAULT N'' NOT NULL,
  phone_status SMALLINT CONSTRAINT [DF_cjwnl_user_phone_status] DEFAULT 0 NOT NULL,
  phone_confirmed INT CONSTRAINT [DF_cjwnl_user_phone_confirmed] DEFAULT 0 NOT NULL
);
ALTER TABLE cjwnl_user ADD CONSTRAINT [PK_cjwnl_user] PRIMARY KEY (id);
CREATE INDEX [ez_user_id] ON cjwnl_user (ez_user_id);
CREATE INDEX [import_id] ON cjwnl_user (import_id);

CREATE TABLE cjwnl_user_interest (
  id INT IDENTITY(1,1) NOT NULL,
  newsletter_user_id INT CONSTRAINT [DF_cjwnl_user_interest_newsletter_user_id] DEFAULT 0 NOT NULL,
  interest_id INT CONSTRAINT [DF_cjwnl_user_interest_interest_id] DEFAULT 0 NOT NULL,
  created INT CONSTRAINT [DF_cjwnl_user_interest_created] DEFAULT 0 NOT NULL
);
ALTER TABLE cjwnl_user_interest ADD CONSTRAINT [PK_cjwnl_user_interest] PRIMARY KEY (id);
CREATE UNIQUE INDEX [cjwnl_user_interest_pair] ON cjwnl_user_interest (newsletter_user_id, interest_id);
CREATE INDEX [cjwnl_user_interest_interest] ON cjwnl_user_interest (interest_id);

CREATE TABLE cjwnl_series (
  id INT IDENTITY(1,1) NOT NULL,
  list_contentobject_id INT CONSTRAINT [DF_cjwnl_series_list_contentobject_id] DEFAULT 0 NOT NULL,
  segment_id INT CONSTRAINT [DF_cjwnl_series_segment_id] DEFAULT 0 NOT NULL,
  status INT CONSTRAINT [DF_cjwnl_series_status] DEFAULT 0 NOT NULL,
  creator_contentobject_id INT CONSTRAINT [DF_cjwnl_series_creator_contentobject_id] DEFAULT 0 NOT NULL,
  created INT CONSTRAINT [DF_cjwnl_series_created] DEFAULT 0 NOT NULL,
  modified INT CONSTRAINT [DF_cjwnl_series_modified] DEFAULT 0 NOT NULL
);
ALTER TABLE cjwnl_series ADD CONSTRAINT [PK_cjwnl_series] PRIMARY KEY (id);
CREATE UNIQUE INDEX [cjwnl_series_list] ON cjwnl_series (list_contentobject_id);

CREATE TABLE cjwnl_series_step (
  id INT IDENTITY(1,1) NOT NULL,
  series_id INT CONSTRAINT [DF_cjwnl_series_step_series_id] DEFAULT 0 NOT NULL,
  position INT CONSTRAINT [DF_cjwnl_series_step_position] DEFAULT 0 NOT NULL,
  edition_contentobject_id INT CONSTRAINT [DF_cjwnl_series_step_edition_contentobject_id] DEFAULT 0 NOT NULL,
  delay_days INT CONSTRAINT [DF_cjwnl_series_step_delay_days] DEFAULT 0 NOT NULL,
  created INT CONSTRAINT [DF_cjwnl_series_step_created] DEFAULT 0 NOT NULL,
  modified INT CONSTRAINT [DF_cjwnl_series_step_modified] DEFAULT 0 NOT NULL
);
ALTER TABLE cjwnl_series_step ADD CONSTRAINT [PK_cjwnl_series_step] PRIMARY KEY (id);
CREATE UNIQUE INDEX [cjwnl_series_step_pos] ON cjwnl_series_step (series_id, position);

CREATE TABLE cjwnl_series_member (
  id INT IDENTITY(1,1) NOT NULL,
  series_id INT CONSTRAINT [DF_cjwnl_series_member_series_id] DEFAULT 0 NOT NULL,
  subscription_id INT CONSTRAINT [DF_cjwnl_series_member_subscription_id] DEFAULT 0 NOT NULL,
  newsletter_user_id INT CONSTRAINT [DF_cjwnl_series_member_newsletter_user_id] DEFAULT 0 NOT NULL,
  entered INT CONSTRAINT [DF_cjwnl_series_member_entered] DEFAULT 0 NOT NULL,
  last_position INT CONSTRAINT [DF_cjwnl_series_member_last_position] DEFAULT 0 NOT NULL,
  last_sent INT CONSTRAINT [DF_cjwnl_series_member_last_sent] DEFAULT 0 NOT NULL,
  pending_send_id INT CONSTRAINT [DF_cjwnl_series_member_pending_send_id] DEFAULT 0 NOT NULL,
  pending_position INT CONSTRAINT [DF_cjwnl_series_member_pending_position] DEFAULT 0 NOT NULL
);
ALTER TABLE cjwnl_series_member ADD CONSTRAINT [PK_cjwnl_series_member] PRIMARY KEY (id);
CREATE UNIQUE INDEX [cjwnl_series_member_sub] ON cjwnl_series_member (series_id, subscription_id);
CREATE INDEX [cjwnl_series_member_pending] ON cjwnl_series_member (pending_send_id);

CREATE TABLE cjwnl_send_brake (
  id INT IDENTITY(1,1) NOT NULL,
  edition_send_id INT CONSTRAINT [DF_cjwnl_send_brake_edition_send_id] DEFAULT 0 NOT NULL,
  kind NVARCHAR(16) CONSTRAINT [DF_cjwnl_send_brake_kind] DEFAULT N'' NOT NULL,
  rate_text NVARCHAR(16) CONSTRAINT [DF_cjwnl_send_brake_rate_text] DEFAULT N'' NOT NULL,
  threshold_text NVARCHAR(16) CONSTRAINT [DF_cjwnl_send_brake_threshold_text] DEFAULT N'' NOT NULL,
  sent_count INT CONSTRAINT [DF_cjwnl_send_brake_sent_count] DEFAULT 0 NOT NULL,
  event_count INT CONSTRAINT [DF_cjwnl_send_brake_event_count] DEFAULT 0 NOT NULL,
  window_start INT CONSTRAINT [DF_cjwnl_send_brake_window_start] DEFAULT 0 NOT NULL,
  tripped INT CONSTRAINT [DF_cjwnl_send_brake_tripped] DEFAULT 0 NOT NULL,
  alerted INT CONSTRAINT [DF_cjwnl_send_brake_alerted] DEFAULT 0 NOT NULL,
  resumed INT CONSTRAINT [DF_cjwnl_send_brake_resumed] DEFAULT 0 NOT NULL,
  resumed_by INT CONSTRAINT [DF_cjwnl_send_brake_resumed_by] DEFAULT 0 NOT NULL,
  note NVARCHAR(255) CONSTRAINT [DF_cjwnl_send_brake_note] DEFAULT N'' NOT NULL
);
ALTER TABLE cjwnl_send_brake ADD CONSTRAINT [PK_cjwnl_send_brake] PRIMARY KEY (id);
CREATE INDEX [cjwnl_send_brake__edition_send_id] ON cjwnl_send_brake (edition_send_id);
