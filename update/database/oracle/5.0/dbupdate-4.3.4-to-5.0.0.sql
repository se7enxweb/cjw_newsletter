-- cjw_newsletter 4.3.4 -> 5.0.0, Oracle (extension ezoracle)
--
-- Sign-up consent: cjwnl_subscription.consent_version and cjwnl_subscription.consent_channel.
-- Run it once: it has no IF NOT EXISTS and fails on a database that has it already.
-- Oracle stores '' as NULL, so the columns are nullable here (as a new installation creates them).

ALTER TABLE cjwnl_subscription ADD consent_version VARCHAR2(64);
ALTER TABLE cjwnl_subscription ADD consent_channel VARCHAR2(16);
