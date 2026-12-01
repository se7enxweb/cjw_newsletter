-- cjw_newsletter 5.1.0 -> 5.2.0, SQLite
--
-- Layout editions: cjwnl_edition_layout links an edition object to the mail layout it is composed of.
-- Run it once: it has no IF NOT EXISTS and fails on a database that has it already.

CREATE TABLE cjwnl_edition_layout (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  contentobject_id INTEGER(11) NOT NULL DEFAULT '0',
  layout_id INTEGER(11) NOT NULL DEFAULT '0',
  created INTEGER(11) NOT NULL DEFAULT '0',
  creator_id INTEGER(11) NOT NULL DEFAULT '0'
);
CREATE UNIQUE INDEX cjwnl_edition_layout_object ON cjwnl_edition_layout ( contentobject_id );
CREATE INDEX cjwnl_edition_layout_layout ON cjwnl_edition_layout ( layout_id );
