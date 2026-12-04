-- cjw_newsletter 5.2.0 -> 5.3.0, PostgreSQL
--
-- Sending brake: the kind of a bounce on a send item (cjwnl_edition_send_item.bounce_kind) and the table of brake
-- events (cjwnl_send_brake). Send report: the claim column of the report mail after a send
-- (cjwnl_edition_send.report_sent).
-- Run it once: it has no IF NOT EXISTS and fails on a database that has it already.

ALTER TABLE cjwnl_edition_send_item ADD COLUMN bounce_kind character varying(16) DEFAULT ''::character varying NOT NULL;

CREATE SEQUENCE cjwnl_send_brake_id_seq
  START 1
  INCREMENT 1
  MAXVALUE 9223372036854775807
  MINVALUE 1
  CACHE 1;
CREATE TABLE cjwnl_send_brake (
  id integer DEFAULT nextval('cjwnl_send_brake_id_seq'::text) NOT NULL,
  edition_send_id integer DEFAULT 0 NOT NULL,
  kind character varying(16) DEFAULT ''::character varying NOT NULL,
  rate_text character varying(16) DEFAULT ''::character varying NOT NULL,
  threshold_text character varying(16) DEFAULT ''::character varying NOT NULL,
  sent_count integer DEFAULT 0 NOT NULL,
  event_count integer DEFAULT 0 NOT NULL,
  window_start integer DEFAULT 0 NOT NULL,
  tripped integer DEFAULT 0 NOT NULL,
  alerted integer DEFAULT 0 NOT NULL,
  resumed integer DEFAULT 0 NOT NULL,
  resumed_by integer DEFAULT 0 NOT NULL,
  note character varying(255) DEFAULT ''::character varying NOT NULL
);
CREATE INDEX cjwnl_send_brake__edition_send_id ON cjwnl_send_brake USING btree ( edition_send_id );
ALTER TABLE ONLY cjwnl_send_brake ADD CONSTRAINT cjwnl_send_brake_pkey PRIMARY KEY ( id );

ALTER TABLE cjwnl_edition_send ADD COLUMN report_sent integer DEFAULT 0 NOT NULL;
