-- cjw_newsletter 5.0.0 -> 5.1.0, MySQL / MariaDB
--
-- AI assist: cjwnl_ab_variant.origin records whether a tested subject was an AI proposal used unchanged (ai) or
-- written by a person (person, the value of every existing variant).
-- Run it once: it has no IF NOT EXISTS and fails on a database that has it already.

ALTER TABLE cjwnl_ab_variant ADD COLUMN origin varchar(10) NOT NULL DEFAULT 'person';
