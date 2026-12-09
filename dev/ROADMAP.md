# Roadmap

Written after shipping 1.2.0 on 2026-09-05. Both remaining pieces have been designed and
adversarially reviewed already; this is the surviving conclusion, not a fresh guess.

---

## 1.3.0 — Terms scanning (BUILT, NOT TESTED)

Implemented on `feature/1.3.0-terms`. The design that was actually built is
`dev/specs/2026-09-06-terms-scanning-design.md`, which supersedes the plan that used to sit
here. Two things changed from that plan during implementation:

- **Terms scanning ships on by default**, not opt-in. Opt-in recreates the class of bug 1.2.0
  fixed for post types: a silent gap for anyone who never opens Settings.
- **The meta parser gained a text-extraction fallback**, so a WYSIWYG value in term meta is
  found even with ACF absent. Review then found the fallback was unreachable, because
  `looks_like_media_url()` claimed the whole markup blob and returned early. Fixed by only
  returning early when the URL branch actually produced a reference.

All three "things that will bite" were handled and verified by review: the cleanup collision
with the WooCommerce term rows, Replace Media's context-type-only branching, and the five
Where Used renderers. See CLAUDE.md section 3.

**Nothing has been tested against FLP yet.** That is the next task. `dev/TESTING.md` has the
plan, including copying ACF Pro in, since FLP does not have it.

### Deferred out of 1.3.0, deliberately

- **External URLs, partially fixed.** `url_to_attachment_id()`'s filename fallback has no host
  check, so a link to someone else's `banner.jpg` credits ours. 1.3.0 gates it for the ACF
  `url` / `link` / `oembed` / `icon_picker` fields via `url_points_at_this_site()`, which
  still allows same-host, host-relative and any-host-with-an-uploads-path URLs so CDNs and
  moved domains keep resolving.
  **It is bypassed and testing proved it.** ACF stores a `link` as a serialized array with a
  `url` key, so `UNMAM_Meta_Parser::parse_complex_value()` credits the same external URL again
  through the `term_meta` row. Closing it properly means gating the fallback for all post meta
  on every install. That is the under-reporting direction, it changes what counts as used for
  existing sites, and 1.3.0 already moves that number a lot, so it would muddy attribution if
  anyone reports a problem. Own release, own changelog line, own test pass.
- The generic meta parser treats a bare numeric meta value as an attachment ID on any key
  name, not just known ones, whenever it resolves to a real attachment. This contradicts the
  "numeric IDs stay gated on known key names" rule that the options parser follows, and term
  meta now reaches it too. Tightening it would drop genuine references from every plugin that
  uses its own key names, so it needs its own release and its own testing, not a bundled fix.

---

## 1.3.3 — Design content scanning (SHIPPED 2026-11-22, SVN r3816797)

Additional CSS, edited Site Editor templates and parts, and Site Editor styles are scanned, plus
two Replace Media fixes (backslash stripping, `wp-image-12` matching `wp-image-123`).
Spec: `dev/specs/2026-11-22-design-content-scanning-design.md`.

---

## 1.4.1: fixes from the 2026-12-09 post-release test, plus multisite (SHIPPED 2026-12-09, SVN r3855185)

On branch `fix/1.4.1`. Every item below is fixed except the loopback one, which is a TESTING.md
note. Tested on FLP 2026-12-09: the whole fixture suite at failures 0 (base check 7 of 7, unused
152), a one-step `uninstall --deactivate` leaves nothing, the exact 1.4.0 leftover record heals on
activation (17 keys, switches on, 358/152/784), a partial record heals on read, a deleted record
stays deleted through page loads and cron, two reads write nothing, our own delete doesn't set
`unmam_files_changed_at` while another plugin's still does, a missing files row reads Completed
when idle and Running while a background scan runs. Headless walk: card 152 = Unused tab 152,
INDEX UP TO DATE after a CLI scan, no page errors on list-mode library, post edit or attachment
edit, grid modal still shows Where Used. Error log clean. Plugin Check identical to 1.4.0.

Second round, at Sungraiz's request: fixed, then everything above retested plus updates from
1.4.0 and a real 1.3.3, a fresh zip install, every uninstall path, roles, and the popup in the grid,
post editor, attachment screen, Customizer, Site Editor and a front-end builder.

- Where Used showed twice in the grid modal, and the server panel's Mark as Safe never worked:
  `admin.js` sent the admin nonce (403) and nothing loaded a handler on post screens. One
  renderer now; `media-modal.js` only wires the buttons. See CLAUDE.md "Where Used panel".
- `wp plugin uninstall` given UNMAM and then another plugin left `unmam_files_changed_at`.
  uninstall.php now also drops `unmam_process_lock`, `unmam_process_key` and the one-off index
  events.
- `wp unmam status` said Running for a stopped or never-started scan. The CLI now prints
  Completed, Running, Paused, Not finished or Not started. Display only: the REST and JSON
  `overall.status` is still `completed` / `running`. A stop clears the progress rows, so a
  stopped scan reads Not started; an interrupted CLI scan reads Not finished.

Third round, same day: ACF Pro copied in, `acf-seed.php` 0 failures of 15, and the same rows
after a full batch scan (13 `term_acf`, 1 post `acf`), `check.php` 7 of 7, unused 152. With
`unmam_settings` deleted, ACF fields were still read and the record was not recreated. Multisite
on a throwaway network in its own database: a subsite with no record reads 17 default keys and
writes nothing, a per-site activated subsite scans (1 used, 1 unused), settings saved on one site
leave the others alone, and uninstall cleared tables, options, transients, one-off events and
`_mui_marked_safe` on every site, both after deactivating and in one step while network-active.
Plugin Check identical to 1.4.0 again.

That test found network activation only set up the main site: `unmam_activate_plugin()` runs
once, so subsites had no tables and every query there failed. Same in every release. Sungraiz
chose to fix it in 1.4.1. Each site now sets itself up on its first request; see CLAUDE.md
"Multisite". Also: deleting a subsite drops our tables (`wpmu_drop_tables`), network
deactivation clears our events on every site, and `uninstall.php` passes `'number' => 0` so it
reaches past 100 sites. Readme FAQ now says multisite works per site.

Tested on throwaway installs in their own databases: network activation sets up only the main
site, the first request to a subsite sets it up (tables, hourly event, no settings record, no
errors) and its scan works (1 used, 1 unused, nothing on the main site), settings stay per site,
a site created after activation sets up on first use, deleting a set-up subsite leaves no tables,
network deactivation clears the hourly event everywhere except a site with its own activation,
reactivation brings the event back without rebuilding tables, and a one-step uninstall while
network-active leaves nothing. With 105 sites: all 105 set up on first use, network deactivation
left no hourly event, uninstall left nothing on any site. Single site: activate, scan,
deactivate, reactivate and uninstall behave as before. On FLP: status Completed, front page and
wp-cron 200, nothing new in the error log, Plugin Check identical to 1.4.0.

Left for later:

- Plugin Check flags `outdated_tested_upto_header`: readme says 7.1, WordPress 7.2 is out. 1.4.0
  gets the same error. FLP is still on 7.1.
- Network deactivation doesn't clear one-off `unmam_index_single_*` events, same as on a single
  site. They fire once with no handler; uninstall clears them.

Found by updating a real 1.3.3 install on FLP to the live 1.4.0 from the Plugins screen, then
walking the admin in a headless browser. The update itself was clean: settings, trash and old
results kept, 0 images joined the unused list, 88 left it, same numbers as before release.

- **Half-written settings survive an uninstall. Fix this first.** `get_setting()` runs its lazy
  migrations and saves even when `unmam_settings` doesn't exist, and every request reaches it
  through `cron_schedules` > `UNMAM_Job_Queue::add_cron_interval()` > `get_resource_mode()`.
  Once uninstall.php has deleted the option, any request that still has the plugin loaded
  (WP-CLI `plugin uninstall --deactivate`, or a page load already in flight) writes back a record
  with only the lazy keys. A later reinstall's `add_option()` is then a no-op. The scanner reads
  its switches with `! empty()`, so post content, featured images, blocks, ACF, widgets and
  options are all skipped, while the settings screen shows them ticked (`?? true`). On FLP that
  listed 339 of 510 as unused instead of 152. 1.3.3 does the same. Fix: `get_setting()` merges
  the defaults and never creates the option, the scanner uses the screen's defaults, and
  activation merges defaults into a record that already exists. Dashboard deactivate-then-delete
  is clean (two requests, plugin not loaded for the second).
- `deleted_plugin` > `UNMAM_File_Scanner::mark_changed()` also fires when UNMAM itself is
  deleted in the same request, leaving `unmam_files_changed_at` behind. Skip our own basename.
- `media-modal.js` calls `.extend` on `wp.media.view.Attachment.Details.TwoColumn`, which only
  exists in grid mode. Uncaught error on the list-mode Media Library and every post edit screen.
  Pre-existing, needs a guard.
- After the update, `wp unmam status` and the REST status say "Running" at 100% until the first
  files step runs, because there is no `files` progress row yet. Cosmetic.
- The status box says NOT INDEXED after a WP-CLI scan; CLI scans never touch the job state.
  Pre-existing.
- The dashboard card counts trashed media as unused (152) and the Unused tab doesn't (151).
  Pre-existing.
- On Local over https the loopback fails, so background mode crawls at one batch a minute
  (15 posts in low mode). Same in 1.3.3. Environment, not code; note it in TESTING.md.

---

## 1.4.0 — Filesystem scanning (SHIPPED 2026-11-23, SVN r3818095)

Built on `feature/1.4.0-file-scanning` and tested on FLP. The design
that was built is `dev/specs/2026-11-22-file-scanning-design.md`, which supersedes the outline
that used to sit here: a one-theme-or-plugin-at-a-time walk with a cursor instead of a stored
manifest, so there are no sharded options to clean up. The plan is
`dev/plans/2026-11-22-file-scanning.md`.

**Why:** the plugin could not see media referenced from files, only from the database. Raised
by @adeqx and @galbaras. Most themes build image URLs in code, which a text scan cannot see.
The changelog and readme say so plainly.

The same release fixes Replace Media moving rows it could not change, puts permission checks on
the usage lookup and on every media action (Replace Media is administrators only), and adds the
`scan_files` setting, on by default.

---

## Designed and deferred: don't build without asking Sungraiz

- **No front-end code, for now.** An admin-only front-end badge, a render-time usage observer
  and server access-log parsing were all designed during 1.3.0 and deferred. The plugin has no
  public-facing footprint, and adding one is a change in the kind of risk it carries for every
  install. (Recorded in `progress.md` in Sept 2026; restored here 2026-12-09 after it dropped
  out of the notes.)
- **Gal's move-aside file quarantine** (SUPPORT.md, his Thread 3): deferred for the same reason,
  plus the desync bugs Media Cleaner still has with its version of it. Finding orphan files on
  disk ("Beyond the media library") depends on it, because deleting a file with no attachment is
  permanent.
- **Accepted over-reports**, both because the fix under-reports: the hostless filename fallback
  in `url_to_attachment_id()`, and bare numeric meta values on any key name (CLAUDE.md,
  "Reference extraction"). The options version of the second is in the list below.

---

## Smaller things, good filler alongside a release

- Four pre-existing `WordPress.DB.PreparedSQL.NotPrepared` Plugin Check errors, present since
  well before 1.2.0: three in `get_unused_attachments_detailed()`
  (`class-unmam-database.php` 555, 557, 571) and one in
  `class-unmam-custom-table-parser.php:157`. All four are dynamically built SQL with the
  values bound separately, which is why they were left alone.
- **Options and terms steps have the late-batch race the files step avoids.** `scan_options()`
  and `scan_terms_batch()` rewind their cursor when the stored status is `completed`. The browser
  batch endpoint takes no lock while the minute cron keeps running, so a late duplicate batch
  after the last one finished rewinds the step and re-reads from the start. Their first batch is
  cheap to redo, so it was left. The fix is the one the files step uses: rewind in `full_scan()`.
- The generic options scan credits any option whose whole value is a number that happens to be
  an attachment ID, on any option name. On a fresh single site core's `thread_comments_depth`
  (5) marked attachment 5 as used. Over-reporting, the safe direction, and it only bites low IDs.
  Same accepted trade-off as the meta parser's bare-number rule; a fix would gate it to known
  option names.
- `uninstall.php` deletes postmeta with `LIKE '_mui_%'` and `'_unmam_%'` unescaped, and `_` is a
  wildcard, so a third-party key like `xmuiy...` would go too. Use `$wpdb->esc_like()`.
- Multisite: `UNMAM_History` caches its table name statically, so code that runs our scanner
  inside another plugin's `switch_to_blog()` writes history to the wrong site's table.
- The media grid's Where Used panel shows source post titles without an `edit_post` check on each
  source post. 1.4.0 checks the attachment, not the posts it is used in.
- The admin page heading still reads "All-in-One Media Solution", the plugin's original name.
  User visible, unlike the internal prefixes, which are deliberate.
- `unmam_bulk_delete_unused` is registered but nothing in the admin JS calls it.
- The REST `/scan/batch` `type` arg declares an `enum` but no `validate_callback`, and
  WordPress only enforces `enum` when one is present. So an unknown type is accepted and
  falls through `run_batch()`'s `default:` case to a no-op that reports `running` forever.
  Pre-existing, harmless (the endpoint is admin-only), cosmetic to fix: add
  `'validate_callback' => 'rest_validate_request_arg'`.

---

## Open forum threads

| Who | Issue | Status |
|---|---|---|
| @adeqx | Trashed media still rendering; restore was painful | Answered. Restore All, toolbar order and page size shipped in 1.2.0. **Not yet told that theme/CSS references are still unhandled**, which may be his actual cause. Tell him before he re-tests. |
| @galbaras | WooCommerce variation downloads reported unused | Confirmed and fixed in 1.3.1. He supplied a reproduction snippet. Also fixed images on hidden/disabled variations, found while verifying. |
| @galbaras | ACF fields on WooCommerce product categories | Diagnosis confirmed by him. He re-tested 1.2.0 against an SEO Macroscope crawl and found the unused list accurate, but still with the `wp_termmeta` workaround in place. 1.3.0 is built, not yet tested. Tell him when the entry can be removed. |
| @kreativelabs | Bricks Builder templates not scanned | Diagnosed as the post-type snapshot plus `public`-only filtering, both fixed in 1.2.0. **Unverified**, he never confirmed. Ask whether 1.2.0 fixes it. |
