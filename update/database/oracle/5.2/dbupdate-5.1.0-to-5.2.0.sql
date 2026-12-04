-- cjw_newsletter 5.1.0 -> 5.2.0, Oracle (extension ezoracle)
--
-- Layout editions: cjwnl_edition_layout links an edition object to the mail layout it is composed of.
-- Run it once: it has no IF NOT EXISTS and fails on a database that has it already.

BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_cjwnl_edition_layout';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/

CREATE TABLE cjwnl_edition_layout (
  id INTEGER NOT NULL,
  contentobject_id INTEGER DEFAULT 0 NOT NULL,
  layout_id INTEGER DEFAULT 0 NOT NULL,
  created INTEGER DEFAULT 0 NOT NULL,
  creator_id INTEGER DEFAULT 0 NOT NULL,
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER cjwnl_edition_layout_id_tr
BEFORE INSERT ON cjwnl_edition_layout FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_cjwnl_edition_layout.nextval INTO :new.id FROM dual;
END;
/

CREATE UNIQUE INDEX cjwnl_edition_layout_object ON cjwnl_edition_layout ( contentobject_id );
CREATE INDEX cjwnl_edition_layout_layout ON cjwnl_edition_layout ( layout_id );
