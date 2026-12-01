-- cjw_newsletter 5.1.0 -> 5.2.0, Microsoft SQL Server and Azure SQL
--
-- Layout editions: cjwnl_edition_layout links an edition object to the mail layout it is composed of.
-- Run it once: it has no IF NOT EXISTS and fails on a database that has it already.

CREATE TABLE cjwnl_edition_layout (
  id INT IDENTITY(1,1) NOT NULL,
  contentobject_id INT CONSTRAINT [DF_cjwnl_edition_layout_contentobject_id] DEFAULT 0 NOT NULL,
  layout_id INT CONSTRAINT [DF_cjwnl_edition_layout_layout_id] DEFAULT 0 NOT NULL,
  created INT CONSTRAINT [DF_cjwnl_edition_layout_created] DEFAULT 0 NOT NULL,
  creator_id INT CONSTRAINT [DF_cjwnl_edition_layout_creator_id] DEFAULT 0 NOT NULL
);
ALTER TABLE cjwnl_edition_layout ADD CONSTRAINT [PK_cjwnl_edition_layout] PRIMARY KEY (id);
CREATE UNIQUE INDEX [cjwnl_edition_layout_object] ON cjwnl_edition_layout (contentobject_id);
CREATE INDEX [cjwnl_edition_layout_layout] ON cjwnl_edition_layout (layout_id);
