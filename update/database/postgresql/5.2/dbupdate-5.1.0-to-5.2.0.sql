-- cjw_newsletter 5.1.0 -> 5.2.0, PostgreSQL
--
-- Layout editions: cjwnl_edition_layout links an edition object to the mail layout it is composed of.
-- Run it once: it has no IF NOT EXISTS and fails on a database that has it already.

CREATE TABLE cjwnl_edition_layout (
  contentobject_id integer DEFAULT 0 NOT NULL,
  layout_id integer DEFAULT 0 NOT NULL,
  created integer DEFAULT 0 NOT NULL,
  creator_id integer DEFAULT 0 NOT NULL
);
CREATE INDEX cjwnl_edition_layout_layout ON cjwnl_edition_layout USING btree ( layout_id );
ALTER TABLE ONLY cjwnl_edition_layout ADD CONSTRAINT cjwnl_edition_layout_pkey PRIMARY KEY ( contentobject_id );
