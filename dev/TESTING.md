# Testing this plugin

There are no automated tests. Everything is verified by hand against a Local by Flywheel
site. This folder holds the harness used for the 1.2.0 release so it does not have to be
rebuilt from scratch each time.

`dev/` is listed in `.svnignore`, so nothing here ships to WordPress.org.

## How to test a fix

- Reproduce the bug on FLP before fixing it, with control cases that already pass, so a green
  result proves the fix and not a broken test.
- Check the other direction too: the fix must not invent references (empty product, off-site
  URL, unrelated post type). See CLAUDE.md on over- versus under-reporting.
- Snapshot rows, not counts, before installing or seeding anything (section below).
- Put FLP back afterwards: restore the database if the test changed real data, sync `main`'s
  build back, compare against the baseline, stop the site.
- Before a release, test every use case Sungraiz could hit, not only the one that changed.
  The checklist is "Things worth testing every release" plus `dev/RELEASE.md`.

## Helper scripts

All read their paths from `dev/flp-env.sh`.

| Script | What it does |
|---|---|
| `dev/flp-site.sh start\|stop` | Starts or stops FLP through Local's GraphQL API. Leave FLP stopped when done. |
| `dev/flpwp.sh` | WP-CLI on FLP (Local's PHP, the MySQL socket, 1024M). |
| `dev/flp-mysql.sh` | Local's `mysql` client on FLP's server, credentials read at run time and never printed. |
| `dev/scratch-wp.sh` | Throwaway single or multisite installs in their own database. See "Throwaway installs". |
| `dev/plugin-check.php` | Lets Plugin Check run without activating it. See the last section. |

## Test site

FLP (`~/Local Sites/flp/`) is the site used. It is a real site with ~510 attachments, ~8000
posts, Meta Box (bundled inside easy-real-estate) and Yoast active, which is far more useful
than an empty install. Its database is `local`.

Baseline since 1.4.0 (2026-12-09): 510 attachments, 358 referenced, 152 unused, 784 references,
nothing in trash. 1.3.3 on the same data: 270 / 240 / 554. `dev/fixture/check.php` reports the
unused count; diff against this after a test.

Background scans barely move on FLP. Over https the loopback request fails on Local, so batches
only run from the minute cron, one at a time (15 posts a batch in low mode). 1.3.3 is the same;
it's the environment. Finish a scan from WP-CLI with `dev/flpwp.sh unmam scan --reset`.

The admin is https only: WPS Hide Login 404s wp-admin over http. Log in with
`https://flp.local/?localwp_auto_login=36`.

**Browser.** The Playwright MCP server is not set up headless, and Sungraiz doesn't want a
browser window jumping to the front. Ask before using it. For a hidden browser, write a node
script that imports `~/.claude/tools/wporg-forum/node_modules/playwright-core/index.mjs`,
launches `{ channel: 'chrome', headless: true }` and opens pages with
`ignoreHTTPSErrors: true`, then visit the auto-login URL first. Or skip the browser entirely,
see "Admin UI without a browser".

**Error log** is `~/Local Sites/flp/logs/php/error.log`. Note its size before a test and read
only what was added. The RealHomes theme logs `wp_realhomes_saved_searches ... can't have a
default value` on most admin loads; that's the theme, not us.

**ACF is NOT installed on FLP**, despite what older notes said. The ACF code paths have to be
tested by copying ACF Pro in from another Local site for the run:

```bash
cp -R ~/Local\ Sites/kka/app/public/wp-content/plugins/advanced-custom-fields-pro \
      ~/Local\ Sites/flp/app/public/wp-content/plugins/
cp dev/fixture/unmam-acf-harness.php ~/Local\ Sites/flp/app/public/wp-content/mu-plugins/
dev/flpwp.sh plugin activate advanced-custom-fields-pro
dev/flpwp.sh eval-file dev/fixture/acf-seed.php     # expects 0 failures
dev/flpwp.sh plugin deactivate advanced-custom-fields-pro
dev/flpwp.sh plugin delete advanced-custom-fields-pro
rm ~/Local\ Sites/flp/app/public/wp-content/mu-plugins/unmam-acf-harness.php
```

If kka is gone, find another copy with
`ls -d ~/Local\ Sites/*/app/public/wp-content/plugins/advanced-custom-fields-pro`.
Run `dev/fixture/unmam-test-harness.php` and `seed.php` first, as in "The fixture" below.

ACF leaves `acf_first_activated_version` and `acf_site_health` behind, sometimes two update
transients too. Check with `option_name LIKE '%acf%'` and delete what's there after removing the
plugin. Registering the field groups locally means there is nothing in `wp_posts` to clean up.
`teardown.php` removes the ACF test images too.

`acf-seed.php` covers every media-bearing field type plus two URL cases that must not regress:
a link to an external file sharing a basename with one of ours (must not be credited through
the ACF path) and one of our files served from a CDN host (must still resolve).

**Never touch its real media.** Create throwaway attachments with a recognisable prefix and
delete them afterwards.

## Throwaway installs (multisite, clean single site)

There is no multisite Local site, and FLP is never a clean install. `dev/scratch-wp.sh` builds
either in a scratch folder with its own database on FLP's MySQL server, using FLP's WordPress
core and this repo's plugin. FLP must be running. Never use `local` as the database name; the
script refuses.

```bash
S=<session scratchpad>
dev/scratch-wp.sh make "$S/ms" unmam_ms_test multisite      # prints the main URL
dev/scratch-wp.sh wp "$S/ms" site create --slug=sub1 --email=x@example.invalid
dev/scratch-wp.sh wp "$S/ms" plugin activate unattached-media-manager --network
URL=http://scratch-unmam-ms-test.test/sub1/ dev/scratch-wp.sh wp "$S/ms" unmam status
dev/scratch-wp.sh state unmam_ms_test     # per site: our tables, cron, options
dev/scratch-wp.sh drop "$S/ms" unmam_ms_test
```

- Subsites set themselves up on their first request (CLAUDE.md "Multisite"). Any command with
  the subsite's URL counts; `xargs -P 6` over `wp site list --field=url` sets up a hundred in
  seconds.
- `wp_insert_site()` in a loop inside one `wp eval` makes 100 sites in a few seconds;
  `wp site create` one by one is far slower. Over 100 sites is the test for anything that
  calls `get_sites()`, which stops at 100 by default.
- WP-CLI's `plugin uninstall --deactivate` on a network-active plugin leaves it in
  `active_sitewide_plugins`. That's WP-CLI. Put the folder back and the plugin is network-active
  again with no activation hook run, which is a handy test of the first-request setup.
- Plant leftovers before an uninstall test: one-off `unmam_index_single_post` /
  `_term` events, `unmam_process_lock`, `unmam_process_key`, `unmam_files_changed_at`, a
  `unmam_` transient and a `_mui_marked_safe` meta, on more than one site.
- The admin class only loads in admin requests. To drive `save_settings()` from WP-CLI,
  `require_once` the admin class file, set `$_POST`, and call it through `ReflectionMethod`.

## WP-CLI

`dev/flpwp.sh` wraps wp-cli with the Local MySQL socket and a raised memory limit. The run
id lives in `dev/flp-env.sh`; it changes if the site is recreated in Local. Find the new one:

```bash
RUN="$HOME/Library/Application Support/Local/run"
for d in "$RUN"/*/; do grep -rqs "flp" "$d/conf" 2>/dev/null && echo "$d"; done
```

512M is not enough once WooCommerce is installed; the wrapper uses 1024M.

zsh doesn't split `$var` into words. Use `${=var}` when a variable holds several arguments.

## Backing up and restoring FLP's database

Back up before any test that changes real data (an update test, WooCommerce, anything that
deletes). Keep the dump in the session scratchpad, never in the repo.

```bash
PATH="$HOME/Library/Application Support/Local/lightning-services/mysql-8.4.0+2/bin/darwin-arm64/bin:$PATH" \
  dev/flpwp.sh db export "$S/flp-before.sql" \
  --socket="$HOME/Library/Application Support/Local/run/8-CWukao6/mysql/mysqld.sock"
dev/flp-mysql.sh local < "$S/flp-before.sql"     # restore; wp db import fails on the socket
```

A dump only drops and recreates the tables it contains. After a restore, list tables that
aren't in the dump (`grep -o '^CREATE TABLE \`[^\`]*\`'` on the dump against `SHOW TABLES`) and
deal with any a plugin created during the test. Then sync `main`'s build back:
`git archive main | tar -x -C <tmp>` and the rsync from CLAUDE.md with `<tmp>/` as the source.

## The fixture

`dev/fixture/` reproduces every known scanner gap at once.

| File | Purpose |
|---|---|
| `unmam-test-harness.php` | mu-plugin registering a public CPT, a `show_ui`-only CPT (Bricks-shaped) and a taxonomy |
| `seed.php` | Creates media, posts, terms, an oddly-named option and a theme CSS file referencing an upload |
| `check.php` | Prints a pass/fail table of which gaps are detected, plus orphan rows and the unused count |
| `teardown.php` | Removes everything the seed created |

```bash
cp dev/fixture/unmam-test-harness.php ~/Local\ Sites/flp/app/public/wp-content/mu-plugins/
dev/flpwp.sh eval-file dev/fixture/seed.php
dev/flpwp.sh unmam scan --reset --batch-size=200
dev/flpwp.sh eval-file dev/fixture/check.php
dev/flpwp.sh eval-file dev/fixture/teardown.php
rm ~/Local\ Sites/flp/app/public/wp-content/mu-plugins/unmam-test-harness.php
```

As of 1.2.0, `check.php` shows 3 of 7 detected. The 4 undetected are the 3 term cases and the
theme CSS case.

As of 1.3.0 it showed 6 of 7. `termmeta`, `termwysiwyg` and `termthumb` must all pass with ACF
absent, because the generic meta parser reads raw term meta and its last-resort branch reads
the WYSIWYG markup.

**As of 1.4.0 it should show 7 of 7.** The file scan reads the fixture's theme CSS, so
`themecss` is found now. If a case that passed under 1.3.3 starts failing, that is a regression.

The fixture taxonomy `unmam_tax` is registered by the harness mu-plugin *after* settings were
first stored, so it also exercises the taxonomy reconciliation: it must be scanned without
anyone opening the Settings page.

## File scanning fixture (1.4.0)

Every script prints `ok <name>` / `FAIL <name>` lines and ends with `failures: N`. The
release gate is `failures: 0` from each one, in this order:

```bash
dev/flpwp.sh eval-file dev/fixture/files-unit.php            # extractor, walker, piece reader
dev/flpwp.sh eval-file dev/fixture/files-seed.php            # theme, plugin and mu-plugin files plus images
dev/flpwp.sh eval-file dev/fixture/files-check.php           # default: full pass, cursor cases
dev/flpwp.sh eval-file dev/fixture/files-check.php tiny      # 3 files, 50 entries, 1 second a batch
dev/flpwp.sh eval-file dev/fixture/files-check.php pause     # one unit per batch
dev/flpwp.sh eval-file dev/fixture/files-check.php settings  # scan_files on, off, off mid-pass, upgrade shape
dev/flpwp.sh eval-file dev/fixture/files-check.php display   # Where Used, who sees what, Replace Media
dev/flpwp.sh eval-file dev/fixture/files-check.php notices   # not scanned, changed, not read
dev/flpwp.sh eval-file dev/fixture/files-teardown.php
dev/flpwp.sh eval-file dev/fixture/replace-reindex.php       # Replace Media re-indexes, cleans up itself
dev/flpwp.sh eval-file dev/fixture/replace-slash.php         # cleans up itself
dev/flpwp.sh eval-file dev/fixture/perms-check.php           # cleans up itself
```

Then the design fixture (seed, check, teardown, and the batch path with `noindex`),
`design-upgrade-check.php`, and the main fixture above (harness mu-plugin, `seed.php`, a
`--reset` scan, `check.php`, `teardown.php`, remove the harness).

- The seed writes real files into FLP's themes, plugins and mu-plugins folders and never
  activates them. Everything it makes is recorded in the option `unmamfix_files`, and the
  teardown reads that. Fixture names start with `unmamfix` / `unmam-fixture`.
- Any `files-check.php` mode that edits, adds or deletes fixture files puts them back before it
  exits, and the teardown copes with paths that are already gone.
- The default mode allows 5,000 batches. `tiny` and `pause` allow 50,000 and fail if the scan
  position has not moved for 50 batches in a row.
- `files-check.php display` calls the manager directly for Replace Media, so it does not cover
  the AJAX permission checks. `perms-check.php` does: it makes two authors and an editor
  (`unmamfix_*` logins, `example.invalid` emails), a draft post and two images for each author
  per case, and runs every media AJAX handler as each of them (Replace Media, bulk delete,
  attach, detach, mark safe and unused, the upload.php bulk menu, the media modal, and the plugin
  page's trash, restore and delete). It impersonates an existing administrator in memory only.
  It needs no setup, removes everything it made in a `finally` block even on failure, and ends
  by asserting no user, post or file is left.
- `acf-seed.php` is not part of this run; it needs ACF copied in.

Real site, not a fixture: export the previous tag with `git archive`, sync it into FLP, scan with
`--reset`, and save `UNMAM_Database::get_all_unused_attachment_ids()`. Sync the new build, scan
again, and diff the two lists in both directions. Every image that left the list needs a
`wp unmam usage <id>` and a look at the named file. An image that entered the list is a
regression. On 1.4.0 the files step took 4.6 seconds in 37 batches over 7,356 entries; 88
images left the unused list (all in the active theme's `data/` and `tools/backups/` JSON) and
none entered.

## Design content fixture (1.3.3)

Needs a block theme active and `genesis-block-theme` installed but inactive (true on FLP).

```bash
dev/flpwp.sh eval-file dev/fixture/design-seed.php
dev/flpwp.sh eval-file dev/fixture/design-check.php          # indexes directly, auto-attach on
dev/flpwp.sh eval-file dev/fixture/design-teardown.php
dev/flpwp.sh eval-file dev/fixture/design-seed.php
dev/flpwp.sh unmam scan --reset --batch-size=200
dev/flpwp.sh eval-file dev/fixture/design-check.php noindex  # batch path
dev/flpwp.sh eval-file dev/fixture/design-teardown.php
dev/flpwp.sh eval-file dev/fixture/design-upgrade-check.php  # restores settings itself
dev/flpwp.sh eval-file dev/fixture/replace-slash.php         # cleans up itself
```

The seed appends to the active theme's Additional CSS and teardown restores it. The fixture global styles post is dated 2000 so a real one keeps winning core's newest-first lookup.

## Admin UI without a browser

Playwright is often unavailable. Generating a WordPress auth cookie is enough to fetch and
inspect admin HTML with curl, and it makes no changes to the site:

```bash
dev/flpwp.sh eval '$u=get_users(array("role"=>"administrator","number"=>1))[0]; $e=time()+3600;
echo COOKIEHASH."\n".wp_generate_auth_cookie($u->ID,$e,"logged_in")."\n".wp_generate_auth_cookie($u->ID,$e,"secure_auth")."\n";'
```

Write those into a cookie jar as `wordpress_logged_in_<HASH>` and `wordpress_sec_<HASH>`,
then `curl -sk -b jar https://flp.local/wp-admin/admin.php?page=unattached-media-manager`.
Delete the jar afterwards. The same cookies drive `admin-ajax.php`, which is how Restore All
was verified end to end; the nonce is in the `unmamAdmin` object in the page source.

## Snapshot before installing anything heavy

Counts are not enough. Snapshot the actual rows you might delete, or you cannot tell your own
debris from the site's content when cleaning up:

```bash
dev/flpwp.sh eval 'global $wpdb;
file_put_contents("/tmp/snap-pages.txt", implode("\n", $wpdb->get_col("SELECT CONCAT(ID,\"|\",post_name) FROM {$wpdb->posts} WHERE post_type=\"page\"")));
file_put_contents("/tmp/snap-tables.txt", implode("\n", $wpdb->get_col("SHOW TABLES")));
file_put_contents("/tmp/snap-options.txt", implode("\n", $wpdb->get_col("SELECT option_name FROM {$wpdb->options}")));'
```

Diff against those before deleting, and delete only what the diff says you added. Testing the
WooCommerce fix for 1.3.1 removed five pages (`cart`, `checkout`, `my-account`, `shop`,
`refund_returns`) that turned out to be leftovers from an earlier WooCommerce install on FLP,
not from that session. They were WooCommerce debris rather than site content, but only counts
had been recorded, so there was no way to know that before deleting.

Signs that a heavy plugin has been installed on FLP before: a `woocommerce-placeholder`
attachment, orphan `product_*` taxonomy terms, or WooCommerce's pages with no WooCommerce
active.

**WooCommerce specifics.** `set_downloads()` rejects any file outside an approved directory, so
set `wc_downloads_approved_directories_mode` to `disabled` before seeding downloadable
products. Activating WooCommerce through WP-CLI does not always run its full install routine,
so it may create no tables at all; diff `SHOW TABLES` rather than assuming.

## Things worth testing every release

- Upgrade path: set `unmam_settings` to a pre-release shape with a post type deliberately
  unticked, then read the settings back several times. It must stay unticked.
- Settings save round trip. `save_settings()` rebuilds the whole option, so any new key not
  listed there is silently lost on save. This has already shipped as a bug once, in 1.0.7.
- Scan chain: run `run_batch()` in a loop over `get_active_scan_types()` until every step
  reports `completed`, with a batch ceiling so a hang shows up as a failure rather than
  hanging the test. Drive it through `full_scan()`, not `run_batch()` alone, or the progress
  percentage is meaningless.
- Pause, resume and stop through `UNMAM_Background_Processor`, not the scanner directly.
  `pause_scan()` only acts when the processor state is `running`, which only `start_scan()`
  sets.
- Rescan without `--reset` after changing an existing option's value. This is where the
  options cursor bug lived.
- `EMPTY_TRASH_DAYS=0` must still refuse to trash. Pass it with wp-cli's `--exec` flag
  rather than editing `wp-config.php`.
- **Terms specifically, for 1.3.0:**
  - Rescan without `--reset` after changing a term meta value. The old reference must go and
    the new one must appear. This is the cursor-rewind rule.
  - `wp term meta update`, then run the scheduled event, then confirm the reference row. Then
    `wp term delete` and confirm the rows are gone.
  - Settings: untick a taxonomy, save, read the settings back several times. It must stay
    unticked. Then register a new taxonomy and confirm it is added automatically.
  - Parity with the workaround @galbaras is running: scan once with `wp_termmeta.meta_value`
    configured as a custom table, once with the native terms step, and diff the reference
    rows by attachment. The native step must credit every attachment the workaround credited.
  - Confirm the WooCommerce category-thumbnail rows (`source_type` `term`, `context_type`
    `woocommerce`) survive a terms scan, in both step orders.
  - `wp unmam usage <id>` on a term-only attachment must name the term, not a post.
- WordPress.org Plugin Check, compared against the previous release rather than read as an
  absolute. Install the previous tag as a second plugin folder and diff the error counts.
  4 pre-existing `NotPrepared` errors are expected: 3 in `get_unused_attachments_detailed()`
  and 1 in the custom-table parser.

## Plugin Check without activating it

Plugin Check 2.1.0 is installed but inactive on FLP. Its `cli.php` alone fatals on a missing
`WP_PLUGIN_CHECK_PLUGIN_DIR_PATH`, so `dev/plugin-check.php` defines the constants its main file
would, then loads `cli.php`. Sync the build into FLP first, then:

```bash
dev/flpwp.sh plugin check unattached-media-manager --require=dev/plugin-check.php \
  --format=csv --fields=file,line,type,code
```

Compare against the previous tag rather than reading the list cold: `git archive <tag>` into a
temp dir, sync that, run the same command, and diff the counts per code. 1.3.1 and 1.3.2 both
show 279 rows and the same four `PreparedSQL.NotPrepared` errors listed in `ROADMAP.md`. So
does 1.3.3. 1.4.0 adds no new error or warning against 1.3.3, and 1.4.1 matches 1.4.0 code for
code (the CSV is 278 lines including the per-file headers). The csv output groups rows under
`FILE:` lines, so count with
`awk -F, 'NR>1 && $4 ~ /\./ || $4 ~ /_/ {print $3","$4}' | grep -v '^type,code' | sort | uniq -c`.
