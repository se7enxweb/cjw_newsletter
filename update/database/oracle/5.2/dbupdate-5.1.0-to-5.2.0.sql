-- cjw_newsletter 5.1.0 -> 5.2.0, Oracle (extension ezoracle)
--
-- Layout editions: cjwnl_edition_layout links an edition object to the mail layout it is composed of.
-- Run it once: it has no IF NOT EXISTS and fails on a database that has it already.

CREATE TABLE cjwnl_edition_layout (
  contentobject_id INTEGER DEFAULT 0 NOT NULL,
  layout_id INTEGER DEFAULT 0 NOT NULL,
  created INTEGER DEFAULT 0 NOT NULL,
  creator_id INTEGER DEFAULT 0 NOT NULL,
  PRIMARY KEY ( contentobject_id )
);

CREATE INDEX cjwnl_edition_layout_layout ON cjwnl_edition_layout ( layout_id );
