Home recent changes and full change history

Run with the project dependencies installed:
  php -d extension=pdo_sqlite -d extension=mbstring tests/HomeHistory/HistoryTest.php
  php -d extension=pdo_sqlite tests/HomeHistory/InstallationTest.php
  node tests/HomeHistory/browser.cjs
  php -d extension=pdo_sqlite -d extension=sqlite3 -d extension=mbstring tests/HomeHistory/Benchmark.php

SMARTY_TEST_ROOT can point to an isolated Smarty 5 installation. PHP_BINARY
and CRM_TEST_BROWSER can select the PHP/Chromium executables for the browser
test. The scale benchmark creates a large synthetic SQLite file in the system
temporary directory and writes its measured results to build/.

The PHP checks run the actual history model and installer with translated
MySQL index hints, a real SQLite database and isolated module/record/field
permission fixtures. They use the actual runtime controller base and the real
Smarty templates. The unchanged native DateTimeField class is loaded without
its application bootstrap. No production database or data is used.

Checks cover indexed seek construction, required indexes and online-only DDL,
console/php-cgi detection, current-user rights, hidden fields and references,
comment deduplication, lazy details, safe text, actor vs assignment, malformed
filters, opaque user/context-bound cursors, snapshots, expired pages, large
runs of inaccessible entries, saved preferences and widget ownership.

Browser checks use the actual legacy jQuery, jQuery UI, AppConnector, widget
factory, slimScroll and new production JavaScript with real Smarty-rendered
German/English HTML. Only endpoint replies and application surroundings are
isolated. They verify lazy detail requests, grouping, filters, queued requests,
pagination, empty/error states, XSS-safe rendering, widget scope, refresh and
the footer inside the real scrollbar. Both mobile layouts are also checked.

Benchmark results are synthetic SQLite measurements with simplified permission
models, not MySQL/MariaDB latency or real-user ACL measurements. Examine query
plans and actual latency on the target server after preparing the indexes.

Installation checks execute the fresh-install SQL from the base schema and
both ModTracker manifest/schema definitions against isolated SQLite tables,
verify all six index roles and compare the shipped ModTracker 1.7 archive
with its sources. They also execute the actual db_update.php package-update
function in isolation, checking missing-index preparation, repeated updates,
failure reporting and retry. The ordinary PHP bootstrap and Composer are not
run, and no production configuration or database is loaded.
