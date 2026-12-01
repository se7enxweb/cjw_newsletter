-- cjw_newsletter 4.3.3 -> 4.3.4, Microsoft SQL Server and Azure SQL
--
-- Two columns of cjwnl_mailbox: the IMAP folder to read and the folder processed messages are moved to (empty: INBOX,
-- no move). Run it once: it has no IF NOT EXISTS and fails on a database that has it already.

ALTER TABLE cjwnl_mailbox ADD imap_folder NVARCHAR(255) CONSTRAINT [DF_cjwnl_mailbox_imap_folder] DEFAULT N'' NOT NULL;
ALTER TABLE cjwnl_mailbox ADD processed_folder NVARCHAR(255) CONSTRAINT [DF_cjwnl_mailbox_processed_folder] DEFAULT N'' NOT NULL;
