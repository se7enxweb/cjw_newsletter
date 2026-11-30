# Update files for Microsoft SQL Server and Azure SQL

A database on Microsoft SQL Server and Azure SQL is brought from one cjw_newsletter release to a newer one by the files of this directory:
`<x.y>/dbupdate-<from>-to-<to>.sql`, where `<x.y>` is the line of the target release `<to>`.

The files start at **4.3.3** (the baseline of this engine): there is none before it. A site on Microsoft SQL Server and Azure SQL with an older
release installs the newsletter tables fresh from `share/db_schema.dba`.

`php extension/cjw_newsletter/bin/php/dbschema.php -s <siteaccess> --update --from=<the site's release>` lists the
files a database runs, `--apply` runs them. The layout, the file format and the CI that proves every file are in
[doc/databases.md](../../../doc/databases.md).
