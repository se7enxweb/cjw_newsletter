-- cjw_newsletter 5.2.0 -> 5.3.0, Oracle (extension ezoracle)
--
-- Sending brake: the kind of a bounce on a send item (cjwnl_edition_send_item.bounce_kind) and the table of brake
-- events (cjwnl_send_brake). Send report: the claim column of the report mail after a send
-- (cjwnl_edition_send.report_sent).
-- Run it once: it has no IF NOT EXISTS and fails on a database that has it already.

ALTER TABLE cjwnl_edition_send_item ADD bounce_kind VARCHAR2(16);

BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_cjwnl_send_brake';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/

CREATE TABLE cjwnl_send_brake (
  id INTEGER NOT NULL,
  edition_send_id INTEGER DEFAULT 0 NOT NULL,
  kind VARCHAR2(16),
  rate_text VARCHAR2(16),
  threshold_text VARCHAR2(16),
  sent_count INTEGER DEFAULT 0 NOT NULL,
  event_count INTEGER DEFAULT 0 NOT NULL,
  window_start INTEGER DEFAULT 0 NOT NULL,
  tripped INTEGER DEFAULT 0 NOT NULL,
  alerted INTEGER DEFAULT 0 NOT NULL,
  resumed INTEGER DEFAULT 0 NOT NULL,
  resumed_by INTEGER DEFAULT 0 NOT NULL,
  note VARCHAR2(255),
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER cjwnl_send_brake_id_tr
BEFORE INSERT ON cjwnl_send_brake FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_cjwnl_send_brake.nextval INTO :new.id FROM dual;
END;
/

CREATE INDEX cjwnl_send_brake__edit_e2a92_i ON cjwnl_send_brake ( edition_send_id );

ALTER TABLE cjwnl_edition_send ADD report_sent INTEGER DEFAULT 0 NOT NULL;
