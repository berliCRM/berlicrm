berliCRM Home history file update 1.0
12 December 2026 -- core only

BEHAVIOR
Replaces the existing Home History rendering with Recent changes, keeping
existing widget IDs and positions. The compact widget shows at most eight
events from the last seven days. Open all changes opens the full view:
  index.php?module=Home&view=ActivityHistory

Filters cover dates, module, actor, event type, record assignment and readable
text. Actor and assignment are separate. One save groups its readable field
changes. Detailed old/new values load only on expansion, with fresh access
checks. Existing module, record, field and reference permissions apply.
Filters and cursors are stored per PHP session; no new application table is
needed. Comments appear once by creation time and show current saved text;
later comment edits are not separate feed events. Deleted/inaccessible records
are omitted. This is not a guaranteed complete audit log. Text excerpts are
bounded and explicitly marked when shortened.

FRESH INSTALLATION
Use the complete current CRM source tree and its ordinary installer. This
file update alone is not a standalone CRM installer. Required history indexes
are now part of the base schema and the shipped ModTracker 1.7 module package;
they are created with their tables, without a subsequent large index build.
Both copies of the ModTracker table definitions are kept in sync, and
packages/vtiger/mandatory/ModTracker.zip is rebuilt and verified from source.

UPDATING AN EXISTING CORE INSTALLATION
1. Back up the files listed in FILES.txt and the database using your normal
   process. Merge local customizations before replacing shared core files.
2. Copy the payload into the CRM root, preserving paths, including db_update.php,
   schema/, pkg/, packages/, include/, tools/, languages/, layouts/ and modules/.
   The two HTML handbooks are updated German/English documentation.
3. Run db_update.php as usual. It now automatically prepares missing history
   indexes after reconciling module packages, even on an already current CRM
   release. The existing result card includes 'Home history indexes ready.'.
   Only three lines were added to db_update.php; its existing package-update
   error handling stops the update if index preparation fails.
4. Reload Home with Ctrl+F5 and renew the normal Smarty template cache if
   required by your installation. Add Recent changes if History was absent.

OPTIONAL CONSOLE PREPARATION / REPAIR / CHECK
A separate console run is not required for the normal update workflow. For a
long first build or targeted repair, first copy include/utils/HomeHistory.php
and tools/update-home-history.php and run from the CRM root:
  php tools/update-home-history.php
Then apply the complete file update and run db_update.php as usual. Existing
equivalent indexes are reused, so the browser update does not rebuild them.
Use the same PHP executable and OS user as cron. Direct php-cgi is supported
with the SAME detection as vtigercron.php, including invocation without STDIN,
STDOUT/STDERR constants or argv. HTTP requests to this separate tool are
rejected; normal browser execution of db_update.php remains supported.

Read-only verification, on new or existing installations:
  php tools/update-home-history.php --check
Direct php-cgi without argv can use your existing cron style:
  QUERY_STRING=check=1 /path/to/php-cgi -q tools/update-home-history.php
All six required index roles must show an index name, not MISSING.

INDEX BUILD ON A LARGE DATABASE
The helper reuses equivalent index prefixes and only adds missing indexes.
Required roles:
  vtiger_modtracker_basic: changedon,id; module,changedon,id; whodid,changedon,id
  vtiger_modtracker_detail: id (usually already present and reused)
  vtiger_crmentity: setype,createdtime,crmid;
                    setype,smownerid,createdtime,crmid

Missing indexes on a table are grouped in one ALTER TABLE with explicit
ALGORITHM=INPLACE, LOCK=NONE. The tool does not silently fall back to a blocking
table copy. Unsupported online DDL fails and must be planned with your DBA.
Even online builds consume I/O, CPU, temporary/index storage and can briefly
need metadata locks. Schedule the initial build appropriately for 5M+ rows;
the 30-second lock-wait setting bounds waiting, not the overall build time.
PHP's execution limit is lifted during a missing-index build. Independent
web server/proxy request time limits may still apply; the optional console
path uses the same index preparation without depending on a browser request.
No history entries are changed or deleted. Existing equivalent indexes are
accepted regardless of their names. Re-running the tool is safe.

Official online-DDL references:
https://dev.mysql.com/doc/refman/8.0/en/innodb-online-ddl.html
https://mariadb.com/docs/server/server-usage/storage-engines/innodb/innodb-online-ddl/innodb-online-ddl-operations-with-the-inplace-alter-algorithm

LARGE-HISTORY READER
There is no global COUNT and no growing OFFSET. Queries use ordered indexed
seeks by time and ID. Actor/module selections use suitable prefix indexes.
Tracker and comment candidates are merged into one chronological stream.
Each seek returns at most 100 candidates; each request processes at most 500.
There is also a cooperative 350-ms processing budget, checked between events;
this cannot interrupt an individual database query and is not a response-time
guarantee. Sparse searches can return a continuation rather than block.
The full page displays at most 20 readable events. Old/new values are not
fetched for ordinary summary pages. Expansion fetches one event. Search uses
only permitted values and bounded text excerpts. Index metadata alone is
cached for 15 minutes; event contents and permission decisions are not cached
across requests. Cursors are opaque server-side state, user/filter/context
bound, expire after one hour and retain initial source ID ceilings for stable
back/forward navigation. New events appear after refresh/applying filters.

VALIDATION AND LIMITS
136 PHP/Smarty checks, 41 installation/update checks and 68 browser checks
passed. The existing 84 report
widget checks, 655 report security checks and updater maintenance checks also
passed. PHP 8.3 was used locally. SQL/index/permission checks use isolated SQLite and
permission fixtures; browser checks use the real legacy jQuery, jQuery UI,
AppConnector, widget factory, slimScroll, Smarty templates and new JS.
The console updater was also exercised with actual php-cgi, without CLI
constants/argv, using an isolated fake database; simulated HTTP was rejected.
A synthetic 5,200,009-event SQLite fixture confirms ordered index seeks and
bounded sparse searches. It does NOT measure production MySQL/MariaDB latency,
real permission-query cost, index-build duration or concurrency on your host.
Inspect actual query plans/latency on your server after index preparation.

The update ZIP excludes tests, fixtures, example design pages, credentials,
vendor dependencies, benchmark databases and unrelated working-tree changes.
FILES.txt and SHA256SUMS.txt identify its exact source payload. Test sources
are in tests/HomeHistory in core. Both complete handbooks are v10-911-001-021,
with filter/access examples and separate fresh-install/update instructions.
