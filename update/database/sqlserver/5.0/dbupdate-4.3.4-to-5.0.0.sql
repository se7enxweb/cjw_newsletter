-- cjw_newsletter 4.3.4 -> 5.0.0, Microsoft SQL Server and Azure SQL
--
-- Sign-up consent: cjwnl_subscription.consent_version and cjwnl_subscription.consent_channel.
-- Run it once: it has no IF NOT EXISTS and fails on a database that has it already.

ALTER TABLE cjwnl_subscription ADD consent_version NVARCHAR(64) CONSTRAINT [DF_cjwnl_subscription_consent_version] DEFAULT N'' NOT NULL;
ALTER TABLE cjwnl_subscription ADD consent_channel NVARCHAR(16) CONSTRAINT [DF_cjwnl_subscription_consent_channel] DEFAULT N'' NOT NULL;
