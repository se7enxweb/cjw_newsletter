-- cjw_newsletter 5.2.0 -> 5.3.0, Microsoft SQL Server and Azure SQL
--
-- Sending brake: the kind of a bounce on a send item (cjwnl_edition_send_item.bounce_kind) and the table of brake
-- events (cjwnl_send_brake). Send report: the claim column of the report mail after a send
-- (cjwnl_edition_send.report_sent).
-- Run it once: it has no IF NOT EXISTS and fails on a database that has it already.

ALTER TABLE cjwnl_edition_send_item ADD bounce_kind NVARCHAR(16) CONSTRAINT [DF_cjwnl_edition_send_item_bounce_kind] DEFAULT N'' NOT NULL;

CREATE TABLE cjwnl_send_brake (
  id INT IDENTITY(1,1) NOT NULL,
  edition_send_id INT CONSTRAINT [DF_cjwnl_send_brake_edition_send_id] DEFAULT 0 NOT NULL,
  kind NVARCHAR(16) CONSTRAINT [DF_cjwnl_send_brake_kind] DEFAULT N'' NOT NULL,
  rate_text NVARCHAR(16) CONSTRAINT [DF_cjwnl_send_brake_rate_text] DEFAULT N'' NOT NULL,
  threshold_text NVARCHAR(16) CONSTRAINT [DF_cjwnl_send_brake_threshold_text] DEFAULT N'' NOT NULL,
  sent_count INT CONSTRAINT [DF_cjwnl_send_brake_sent_count] DEFAULT 0 NOT NULL,
  event_count INT CONSTRAINT [DF_cjwnl_send_brake_event_count] DEFAULT 0 NOT NULL,
  window_start INT CONSTRAINT [DF_cjwnl_send_brake_window_start] DEFAULT 0 NOT NULL,
  tripped INT CONSTRAINT [DF_cjwnl_send_brake_tripped] DEFAULT 0 NOT NULL,
  alerted INT CONSTRAINT [DF_cjwnl_send_brake_alerted] DEFAULT 0 NOT NULL,
  resumed INT CONSTRAINT [DF_cjwnl_send_brake_resumed] DEFAULT 0 NOT NULL,
  resumed_by INT CONSTRAINT [DF_cjwnl_send_brake_resumed_by] DEFAULT 0 NOT NULL,
  note NVARCHAR(255) CONSTRAINT [DF_cjwnl_send_brake_note] DEFAULT N'' NOT NULL
);
ALTER TABLE cjwnl_send_brake ADD CONSTRAINT [PK_cjwnl_send_brake] PRIMARY KEY (id);
CREATE INDEX [cjwnl_send_brake__edition_send_id] ON cjwnl_send_brake (edition_send_id);

ALTER TABLE cjwnl_edition_send ADD report_sent INT CONSTRAINT [DF_cjwnl_edition_send_report_sent] DEFAULT 0 NOT NULL;
