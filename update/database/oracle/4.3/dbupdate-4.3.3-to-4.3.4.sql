-- cjw_newsletter 4.3.3 -> 4.3.4, Oracle (extension ezoracle)
--
-- Two columns of cjwnl_mailbox: the IMAP folder to read and the folder processed messages are moved to (empty: INBOX,
-- no move). Run it once: it has no IF NOT EXISTS and fails on a database that has it already.
-- Oracle stores '' as NULL, so the columns are nullable here (as a new installation creates them).

ALTER TABLE cjwnl_mailbox ADD imap_folder VARCHAR2(255);
ALTER TABLE cjwnl_mailbox ADD processed_folder VARCHAR2(255);
