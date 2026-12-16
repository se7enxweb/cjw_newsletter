-- cjw_newsletter 5.2.0 -> 5.3.0, MySQL / MariaDB
--
-- Sending brake: the kind of a bounce on a send item (cjwnl_edition_send_item.bounce_kind) and the table of brake
-- events (cjwnl_send_brake). Send report: the claim column of the report mail after a send
-- (cjwnl_edition_send.report_sent).
-- Run it once: it has no IF NOT EXISTS and fails on a database that has it already.

ALTER TABLE cjwnl_edition_send_item ADD COLUMN bounce_kind varchar(16) NOT NULL DEFAULT '';

CREATE TABLE cjwnl_send_brake (
  id int(11) NOT NULL AUTO_INCREMENT,
  edition_send_id int(11) NOT NULL DEFAULT '0',
  kind varchar(16) NOT NULL DEFAULT '',
  rate_text varchar(16) NOT NULL DEFAULT '',
  threshold_text varchar(16) NOT NULL DEFAULT '',
  sent_count int(11) NOT NULL DEFAULT '0',
  event_count int(11) NOT NULL DEFAULT '0',
  window_start int(11) NOT NULL DEFAULT '0',
  tripped int(11) NOT NULL DEFAULT '0',
  alerted int(11) NOT NULL DEFAULT '0',
  resumed int(11) NOT NULL DEFAULT '0',
  resumed_by int(11) NOT NULL DEFAULT '0',
  note varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY ( id ),
  KEY cjwnl_send_brake__edition_send_id ( edition_send_id )
) ENGINE=InnoDB;

ALTER TABLE cjwnl_edition_send ADD COLUMN report_sent int(11) NOT NULL DEFAULT '0';
