This module is a result of joint work of several community members initiated by yetiforce and dubwise as listed in the module headers. 
The following functions are provided to the CRM's global search function:

- search all content in all modules
- search selected content in all modules
- search all content in selected modules
- search selected content in selected modules

You may also decide what is displayed as search result.

Installation:
Use the Module Manager to install this module. Unfortunately, this module requires modifications of the CRM's core files. Therefore you have to copy the content of the /vtiger directory manually to finish the installation.
After installation the search is set to:
- search all content in all modules


Enjoy it.
crm-now GmbH

Version 3.15 adds an optional detailed results tab, opened from the normal global
search popup. It uses the same configured search and display fields, module order,
search limits and record-link target. Each module has its own table pagination.
Deploy the accompanying modules/Vtiger and layouts core files and language files
alongside the package; installing only Search.zip does not deploy all core changes.

Version 3.16 distributes the shared 100-result budget across matching modules in
rounds. Every eligible module is queried, so a large early module no longer hides
later modules. Only selected candidates are loaded as full records. Private or
unavailable records do not consume result places; configured module order remains.

Version 3.17 fixes blank labels in the small search popup when cached entity labels
are empty. Configured display fields take priority, with readable module name fields
as the fallback, including the ticket title shown as the default in Search settings.

Version 3.18 clarifies result-limit messages in German and English. Global results
are described as a shared total across matching modules. Single-module searches
and advanced-search previews have separate instructions matching their controls.

Version 3.19 shows module totals separately from loaded rows in the detailed view,
for example 1-7 of 110. Totals reuse the same filtered and permission-aware search
query. The small popup does not execute additional counts. Both search fields also
provide a one-click clear button that keeps focus and does not start a search.

Version 3.20 fixes the search input position in the CRM header by making its new
wrapper participate in the existing floated layout. Layout and clear-button
position are verified against the actual header template and CRM theme styles.

Version 3.21 adds an optional detailed-view button to rerun the search with highest
or lowest record IDs first. Sorting occurs before the candidate LIMIT, retains the
current term and module selection, and is preserved in module navigation. Default
searches and count aggregates do not gain an ORDER BY clause.

Version 3.22 changes the sort labels to Newest entries first / Oldest entries first
in German and English. A close button in the popup heading uses the standard CRM
modal dismissal and releases the background overlay and normal cleanup callbacks.

Version 3.23 gives selected-module searches real server-side pages of ten records.
Paging can reach every match beyond record 100, retaining the search text, module
and selected order. Only ten complete records and one lookahead ID are fetched per
request. Global overview and small-popup limits remain unchanged. Counts use the
full filtered query without ordering or page offsets. Out-of-range pages recover
to the last available page; changing search text or order restarts at page one.

Version 3.24 automatically sizes the header module selector for its longest label,
keeps Chosen and native select widths synchronized, prevents wrapped module names
and adds a six-pixel gap before the search field. Sizing is performed locally and
adds no server requests to the search.

Version 3.25 replaces full-page selected-module paging with Ajax fragment requests.
Only the results, counters and page controls are updated. The header, search form
and unsent edits stay in place. Loading feedback, retryable failures and browser
Back/Forward navigation are supported. The request uses existing authentication
and record permissions without rendering the surrounding page. Small-popup queries
are unchanged, and normal page links remain available as a fallback.

Version 3.26 also pages global overview tables through Ajax. Controls use the real
module total rather than the initially allocated subset. Only the chosen table
changes, retaining the other module tables and the overview URL. Smaller initial
slices continue without gaps; later pages contain up to ten records. Continuations
preserve global activation and label-only/search-all settings. Detailed-view
queries use stable ID ordering; small-popup performance and queries are unchanged.

Version 3.27 replaces visible Ajax loading text with an inline spinner in overview
tables and single-module results. The translated status remains available to
screen readers, and error messages remain visible as text.

Version 3.28 positions the spinner in the center of the module table heading,
outside normal layout flow, so paging controls and text stay in place during loading.

Version 3.29 opens the small results popup below the header search field without
flipping upward. Its scroll area fits the available viewport height.

Version 3.30 restores the established popup scroll height, removing the new
container-based calculation that could collapse the results area. The downward
opening position is retained. Browser checks exercise a populated popup through
the actual search caller and scrollbar plugin.

Version 3.31 decodes HTML5 entities in popup result labels before HTML escaping.
Apostrophes, including &apos; emitted by text UI types, now display as characters
instead of visible entity codes. Result text remains escaped, and reference-field
links are removed before decoding. No database changes are needed.

Version 3.32 shows whether each popup module has further matches. Exhausted ID
queries expose an exact total (for example, 50 of 80); capped queries show 49+
and a short "more matches" hint. Complete modules retain their displayed count.
The indicators reuse the existing LIMIT 101 queries and unconsumed candidate IDs;
there are no additional count queries, record loads, or database changes.

Version 3.33 makes the per-module "more matches" indicators open the detailed
results for that module in a new tab. The current search term is retained;
global-popup links also preserve global search settings. Link generation adds
no database queries or record loads.

Version 3.34 shows "7 of 100+" instead of "7+" when the bounded query confirms
at least 101 permitted matches for that module. Exact totals and clickable
further-results links remain available. Permission checks and known failed loads
are respected before claiming 100+. No additional queries or loads are needed.
