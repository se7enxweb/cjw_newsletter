-- cjw_newsletter 5.1.0 -> 5.2.0, MySQL / MariaDB
--
-- Layout editions: cjwnl_edition_layout links an edition object to the mail layout it is composed of.
-- Run it once: it has no IF NOT EXISTS and fails on a database that has it already.

CREATE TABLE cjwnl_edition_layout (
  contentobject_id int(11) NOT NULL DEFAULT '0',
  layout_id int(11) NOT NULL DEFAULT '0',
  created int(11) NOT NULL DEFAULT '0',
  creator_id int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY ( contentobject_id ),
  KEY cjwnl_edition_layout_layout ( layout_id )
) ENGINE=InnoDB;
