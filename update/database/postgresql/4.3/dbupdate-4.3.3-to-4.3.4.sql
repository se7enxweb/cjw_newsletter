-- cjw_newsletter 4.3.3 -> 4.3.4, PostgreSQL
--
-- Two columns of cjwnl_mailbox: the IMAP folder to read and the folder processed messages are moved to (empty: INBOX,
-- no move). Run it once: it has no IF NOT EXISTS and fails on a database that has it already.

ALTER TABLE cjwnl_mailbox ADD COLUMN imap_folder character varying(255) DEFAULT ''::character varying NOT NULL;
ALTER TABLE cjwnl_mailbox ADD COLUMN processed_folder character varying(255) DEFAULT ''::character varying NOT NULL;
