-- cjw_newsletter 5.1.0 -> 5.2.0, PostgreSQL
--
-- Layout editions: cjwnl_edition_layout links an edition object to the mail layout it is composed of.
-- Run it once: it has no IF NOT EXISTS and fails on a database that has it already.

CREATE SEQUENCE cjwnl_edition_layout_id_seq
  START 1
  INCREMENT 1
  MAXVALUE 9223372036854775807
  MINVALUE 1
  CACHE 1;
CREATE TABLE cjwnl_edition_layout (
  id integer DEFAULT nextval('cjwnl_edition_layout_id_seq'::text) NOT NULL,
  contentobject_id integer DEFAULT 0 NOT NULL,
  layout_id integer DEFAULT 0 NOT NULL,
  created integer DEFAULT 0 NOT NULL,
  creator_id integer DEFAULT 0 NOT NULL
);
CREATE UNIQUE INDEX cjwnl_edition_layout_object ON cjwnl_edition_layout USING btree ( contentobject_id );
CREATE INDEX cjwnl_edition_layout_layout ON cjwnl_edition_layout USING btree ( layout_id );
ALTER TABLE ONLY cjwnl_edition_layout ADD CONSTRAINT cjwnl_edition_layout_pkey PRIMARY KEY ( id );
