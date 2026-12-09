# Unattached Media Manager — working notes

## 1. What this plugin is

- **WP.org name:** Unattached Media Manager
- **Folder / slug / text-domain:** `unattached-media-manager`
- **PHP class prefix:** `UNMAM_` (constants `UNMAM_*`). Older identifiers `mui_*` / `mui-*` and `aioms_*` still exist on purpose — see mines.
- **GitHub:** https://github.com/sungraizfaryad/unattached-media-manager
- **WP.org:** https://wordpress.org/plugins/unattached-media-manager/
- **Current release:** 1.4.1 (shipped 2026-12-09, SVN r3855185, tag r3855194): settings after uninstall, Where Used panel, uninstall cleanup, multisite network activation.

WordPress only marks media as "attached" when it was uploaded through the post editor. Anything added via ACF, Gutenberg blocks, page builders, widgets, theme options, shortcodes, SEO plugins, WooCommerce, or custom tables shows as "Unattached", which makes the native Unattached filter unreliable. This plugin scans the whole site for where media is actually used, attaches used files to their parent posts so the native filter works again, and surfaces genuinely unused media for safe cleanup (trash, restore, delete, with full history and revert).

**The asymmetry that governs every decision here:** over-reporting usage is an annoyance, under-reporting usage gets someone's live files deleted. When a change could go either way, choose the direction that keeps more media marked as used.

## 2. Repo layout

- **Canonical repo, the only one that matters:** `~/Local Sites/plugins/unattached-media-manager/`. All commits, tags and the WP.org deploy happen here. Releases are tagged on `main`.
- **There is no longer a separate test install.** Older notes described one under `~/Local Sites/media-usage-inspector/`; it no longer exists. Edit the canonical repo directly and `rsync` into a test site to try it.
- **Test site is FLP:** `~/Local Sites/flp/app/public/wp-content/plugins/unattached-media-manager/`. See `dev/TESTING.md`.
- **Deploy:** `~/Local Sites/plugins/deploy.sh` exports canonical git HEAD to plugins.svn.wordpress.org. Full guide in `~/Local Sites/plugins/DEPLOY.md`. `.wordpress-org/` assets live in the canonical repo only.
- **`dev/`** holds the test harness and roadmap. It is in `.svnignore` and never ships.

Sync to the test site (mirrors what deploy ships):

```bash
rsync -a --delete \
  --exclude '.git' --exclude '.DS_Store' --exclude '.wordpress-org' --exclude 'dev' \
  --exclude 'CLAUDE.md' --exclude 'progress.md' --exclude 'README.md' \
  --exclude '.svnignore' --exclude '.gitignore' --exclude '_unmam_*.php' \
  ~/Local\ Sites/plugins/unattached-media-manager/ \
  ~/Local\ Sites/flp/app/public/wp-content/plugins/unattached-media-manager/
```

## 3. Don't trip these mines

**Settings**

- **Mixed prefixes are intentional.** Renamed All-in-One Media Solution (`aioms_*`) to Media Usage Inspector (`mui_*`) to Unattached Media Manager (`unmam_*`). Option keys, CSS classes, postmeta keys and DB table names deliberately kept old prefixes so existing installs keep working. Do NOT rename them. The live tables are `wp_unmam_media_references` and `wp_unmam_scan_progress`; the marked-safe postmeta key is `_mui_marked_safe`.
- **Form field name must match the save handler.** 1.0.7 silently dropped every setting because the form used `name="mui_..."` while `save_settings()` read `$_POST['unmam_...']`.
- **`save_settings()` rebuilds the whole option from a literal array** and calls `update_option()`, it does not merge. Any settings key not listed in that array is destroyed on every save. `scan_post_types_known` is in there for exactly this reason; anything new must be too.
- **`scan_post_types_known` semantics.** It records which post types have already been *offered* to the admin, which is what separates "never seen this type" from "the admin turned it off". On first run, when the key is absent, it must be seeded with the **current candidate set**, never with the admin's selection. Seeding it from the selection reads every deliberately unticked type as brand new and switches them all back on.

**The scan pipeline**

- **`UNMAM_Scanner::get_active_scan_types()` is the single source of truth** for the step chain. It feeds the WP-CLI loop, the background processor's chain advance and `calculate_overall_progress()`. A new scan type must go through it, and must be appended conditionally so installs that do not opt in keep the pipeline they have. Hardcoding a step count hangs the scan in an infinite batch loop.
- **A multi-batch step must return `running` until genuinely done.** Both the CLI loop and `process_batch()` only advance when a step reports `completed`.
- **A resumable step must rewind when re-entered.** `scan_options()` rewinds its cursor when the stored status is already `completed`. Without that, a rescan not started with a reset sweeps nothing at all, an option edited to point at a different image is never re-read, the old reference lingers so that file still looks used, and the newly referenced file looks unused. This shipped broken briefly during 1.2.0 development and was caught in review.
- **`index_options()` must loop to completion.** It is the "this changed, recheck it now" entry point used on ACF options saves. Its first batch clears the previous option references, so stopping after one batch drops references held further down `wp_options`.
- **The three hardcoded scan-type lists are gone as of 1.3.0.** `wp unmam status`, the REST `/scan/batch` `enum` and `UNMAM_Scanner::get_scan_status()` all read `get_active_scan_types()` now. Keep it that way; each had already drifted and was missing `custom_tables`, so a REST caller could not run that step at all.

**Reference correctness**

- **Never treat a bare number as an attachment ID.** Validate with `UNMAM_Database::is_attachment_id()`. The Meta Box parser did not, and indexed prices, user IDs and order statuses as media. Half the Meta Box references on the test site were junk.
- **IDs lifted out of markup are untrusted.** `wp-image-{ID}` classes and `data-id` attributes survive content being copied between sites. Validate, then fall through to resolving the `src` URL rather than giving up.
- **Filename matching must be anchored to a path boundary.** `url_to_attachment_id()`'s fallback once matched any `_wp_attached_file` *ending* in the filename, so `A.png` matched `termmeta.png` and credited the wrong attachment. It now matches the whole basename. Keep the CDN and changed-domain cases working.
- **Only URLs may be matched on an arbitrary key name.** Numeric IDs stay gated on known key names. A URL into uploads is unambiguous; a bare number is not.

**Terms (1.3.0)**

- **Term rows must use `context_type` `term_meta` or `term_acf`, never `postmeta` or `acf`.** `replace_single_reference()` branches on `context_type` alone, so reusing the post strings makes it call `get_post_meta()` / `update_post_meta()` with a term id as the post id.
- **Never delete term rows on `source_type = 'term'` alone.** The WooCommerce parser writes category thumbnails as `term` / `woocommerce` during the options step. The batch reset clears each context separately with `delete_references_by_source_and_context()`, and `index_term()` uses `delete_references_by_source_in_contexts()`. Both are scoped deliberately.
- **`index_term()` bails when the taxonomy is not selected**, mirroring `index_post()`. Without that guard a batch scan deletes what a term save just created.
- **`scan_taxonomies` is on by default**, seeded for fresh installs and on upgrade. `scan_taxonomies_known` follows the `scan_post_types_known` rule exactly: seed it from the current candidate set, never from the admin's selection.
- **Terms are never auto-attached.** A term is not a post.
- Known limit: a pre-4.2 shared `term_id` present in two selected taxonomies can straddle a batch boundary and lose the second row. Accepted; split terms have been the default since 2015.

**Design content (1.3.3)**

- `custom_css`, `wp_template`, `wp_template_part` and `wp_global_styles` are scanned as ordinary post types. `unmam_design_post_types()` is the one list; it is a plain function because activation builds default settings before classes load.
- Rows are `source_type` `post`, so every place that excludes design posts does it by post type: `index_post()` (no auto-attach, deleted-theme skip) and `UNMAM_Database::design_source_clause()` in the four attach queries plus the used-but-unattached count in `get_statistics()`. A new attach query needs the clause too.
- Put the clause in a variable and interpolate it. Concatenating `self::design_source_clause()` into the SQL raises a Plugin Check `NotPrepared` error per use.
- A design post whose theme is not installed is skipped after its rows are cleared. An unknown theme counts as installed.
- Edit links only for the active theme: core builds template edit links from `get_stylesheet()`.
- `UNMAM_Design_Parser` only reads `custom_css` and `wp_global_styles`. Templates and parts go through the content and block parsers.
- `extract_from_text( $text, true )` also matches root- and protocol-relative upload URLs. The design parser passes `true`; the file scan asks for the same through `find_candidates()` options.

**Files (1.4.0)**

- File rows are `source_type` `file`, `source_id` 0, `context_type` `theme_file`, `plugin_file` or `mu_plugin_file`. `context_key` is the component key and the relative path joined by `|` (`theme:genesis-block-theme|style.css`), because a stylesheet slug can contain `/`. Never attached: the attach queries need `source_type = 'post'` and the files step never calls `auto_attach_media()`.
- `context_key` and `reference_value` come from disk bytes, and `wpdb::insert()` refuses invalid UTF-8 or an over-long key. `UNMAM_File_Scanner::write_reference()` is the only place a file row is written: it cleans both values, shortens the key from the middle, and retries once under a hashed key so the image is still credited.
- **The `files` step rewinds in `UNMAM_Scanner::full_scan()` and never on `completed`.** This is the one exception to "a resumable step must rewind when re-entered". The browser batch endpoint takes no lock while the minute cron keeps running, so a late duplicate batch can arrive after the last one wrote `completed`. Rewinding there wipes every file row, reads one batch and leaves the scan marked complete. `full_scan()` always resets the row, so a rescan without `--reset` still re-reads every file.
- **The walker compares with `strcmp()` and `===` only.** PHP compares two numeric strings as numbers, so `'9' < '10'` is true while `strcmp()` puts `10` first, and a loose comparison skips folder `9` whole. Names are cast to `(string)` and never used as array keys, where numeric names turn into ints. Relative paths are built by joining `scandir()` names with `/`, never from `realpath()`, which gives backslashes on Windows. `walk()` returns `last`, the final entry it consumed, and a walk that stopped on the entry budget resumes after it.
- Pass state is one option, `unmam_file_scan_state`, with the component list stored in it so a plugin installed mid-pass cannot shift positions. Attempts are counted per position at batch start: on the third attempt (`MAX_ATTEMPTS`) the file the batch would start with is skipped and reported as stopped, on the fifth (`MAX_COMPONENT_ATTEMPTS`) the rest of that component is. The position is saved after every file and on every move to the next component, so the count survives a boundary. The three file options are in `uninstall.php`; a new option name goes there too.
- **Replace Media re-indexes instead of moving rows.** There is no blanket `UPDATE ... SET attachment_id`. After a real run it calls `index_post()` per changed post, `index_term()` per term and `index_options()` once, so rows from sources it could not change, files included, stay on the old image. File rows are never written: `replace_single_reference()` returns "Not changed, edit this file by hand: {component}: {path}".
- **Permission checks live in the AJAX handlers, per item, never in `UNMAM_Attachment_Manager`.** WP-CLI runs as user 0 and the manager has to keep working there. Every handler on upload.php and in the media modal checks `edit_post` (or `delete_post`) on each attachment, and `edit_post` on the target post for attach. Items that fail are skipped and reported. Replace Media needs `manage_options`, the same as its REST route. The plugin page's trash, restore and delete handlers keep `delete_posts` and add a per-item `delete_post`.
- **`UNMAM_File_Scanner::can_see_details()`** is `activate_plugins`, or WP-CLI as user 0. Only those users get theme and plugin names and paths in Where Used, the usage AJAX response and Replace Media errors. Everyone else gets "Theme or plugin file". `ajax_get_usage()` itself needs `upload_files` plus `edit_post` on the attachment.
- No edit or view link for a file row. Many hosts disable the file editor, and a link into live code invites a broken site.

**Where Used panel (1.4.1)**

- One renderer: `UNMAM_Media_Modal::add_usage_field()` through `attachment_fields_to_edit`. Core puts it in every media modal, the grid library's details and the attachment edit screen. Before 1.4.1 `media-modal.js` appended a second panel to the grid modal, so it showed twice. Don't add another.
- `media-modal.js` only handles the panel's Mark as Safe buttons, with `unmamMediaModal.nonce` (`unmam_media_modal_nonce`). The old handler lived in `admin.js`, sent the admin nonce and got a 403 on every click. It loads through `admin_enqueue_scripts` (attachment edit screen, which never calls `wp_enqueue_media()`) and the `wp_enqueue_media` action (everything else).
- `class-unmam-media-modal.php` is loaded on every request, not only in admin, because front-end page builders open the media modal too.
- Core's `AttachmentCompat` view caches the panel HTML on the model, so after a toggle the script refetches the model or a reopened modal shows the old state.
- The panel needs `edit_post` on the attachment, the same as `ajax_get_usage()`.

**Multisite (1.4.1)**

- Network activation runs `unmam_activate_plugin()` on one site only. Every other site gets its tables and hourly event from `unmam_maybe_setup_site()` on `plugins_loaded`, keyed on a missing `unmam_db_version` (tables) and a missing `unmam_background_scan` event. It does nothing unless we're in `active_sitewide_plugins`, so single sites and per-site activation are untouched. Never loop every site at activation: a big network times out.
- Lazy setup writes no `unmam_settings`; `get_setting()` reads the defaults, the same as a fresh site.
- Network deactivation clears our events on every site except one that also has us in its own `active_plugins`. Skipped past `wp_is_large_network()`; uninstall clears them.
- `unmam_drop_site_tables()` on `wpmu_drop_tables` drops our three tables when a subsite is deleted. Build names with `get_blog_prefix()`: `UNMAM_History` caches its table name with the first prefix it saw, so never call `create_tables()` in a `switch_to_blog()` loop.
- `get_sites()` defaults to 100. Pass `'number' => 0` anywhere every site matters.

**Replace Media**

- Anything saved through `wp_insert_post()`, `update_post_meta()` or `update_term_meta()` must be `wp_slash()`ed. They unslash their input, and without it every backslash in content and JSON meta was lost before 1.3.3.
- `replace_in_meta()` never instantiates classes when unserializing, and leaves a value holding an object untouched.
- `wp-image-{ID}` replacement is anchored. A plain `str_replace()` turned `wp-image-123` into `wp-image-<new>3` when replacing 12.

**Reference extraction**

- **`UNMAM_Reference_Extractor` is the only copy of the "find media in a text blob" regex.** The custom-table parser, the meta parser's last-resort branch and the ACF text-field bucket all call it, and so does the file scan, through `find_candidates()`. Do not write a fourth copy.
- **`UNMAM_Meta_Parser::looks_like_media_url()` returns true for any string merely containing `/wp-content/uploads/`**, including a whole blob of markup, which `url_to_attachment_id()` cannot resolve. So the URL branch only returns early when it actually produced a reference; otherwise it falls through to the extractor. Restoring the unconditional return makes every WYSIWYG value held in meta silently unscannable. This was caught in review, not in testing.
- **`url_to_attachment_id()` takes a second argument, `$allow_filename_fallback`.** Its last-resort filename match has no host check, so a URL on someone else's site that shares a basename with one of ours credits the wrong file. The ACF `url` / `link` / `oembed` / `icon_picker` fields pass `UNMAM_Database::url_points_at_this_site()` because they hold whatever URL an editor typed. Every other caller keeps the default `true`, which is the pre-1.3.0 behaviour. `url_points_at_this_site()` deliberately fails open: same host, no host, or an uploads path anywhere in the URL all count as ours, so CDNs and changed domains still resolve.
- **That fix is partial, and knowingly so.** ACF stores a `link` field as a serialized array with a `url` key, and `UNMAM_Meta_Parser::parse_complex_value()` matches `url` keys with the fallback still enabled, so the same external URL is credited again through the `term_meta` / `postmeta` row. Closing that means gating the shared resolver for all post meta on every install, which is the under-reporting direction and needs its own release. `dev/fixture/acf-seed.php` asserts the ACF path is 0 and prints the meta path as a known bypass.
- **Also accepted:** the generic meta parser treats a bare numeric meta value as an attachment ID whenever it resolves to a real attachment, on any key name. Pre-existing for postmeta, now reachable for term meta too. Gating it to a known-key allowlist would drop genuine references from the many plugins that use their own key names. See `dev/ROADMAP.md`.

**WooCommerce**

- **A variable product is not itself downloadable; its variations are.** `is_downloadable()` on the parent returns false, so a parent-only downloads check misses every file sold through a variation. That shipped from the start and was found by @galbaras in 1.3.1. `collect_downloads()` is shared by the parent and variation paths so they cannot drift again.
- **Iterate variations with `get_children()`, never `get_available_variations()`.** The latter returns only purchasable, visible variations, so media on a disabled, hidden or out-of-stock variation looked unused. It also builds a full display array per variation, which is far more work than reading the ids.
- `product_variation` is registered `public => false, show_ui => false`, so it is not a scannable post type and the generic meta parser never sees `_downloadable_files` on variations. The WooCommerce parser is the only thing that covers them.
- Variation references are credited to the **parent product** id, so Where Used links somewhere editable.
- Testing WooCommerce needs `wc_downloads_approved_directories_mode` set to `disabled`, or `set_downloads()` rejects any file outside an approved directory.

**Non-post reference sources**

- `custom_table` rows, and any future `term` or file rows, are **never auto-attached**. A table row, a term and a file are not posts.
- **Four places assume a reference's source is a post**: `class-unmam-media-modal.php` twice, the REST controller and the WP-CLI `usage` command. 1.2.0 guarded them on `source_type`, so they no longer render a wrong post title, but each still needs a real branch to display anything useful for a new source type.
- **`UNMAM_Attachment_Manager::replace_single_reference()` branches on `context_type` only** and then calls `get_post_meta()` / `update_post_meta()` on `source_id`. Any new source type needs a branch or an explicit bail there, or Replace Media reads and writes the wrong table silently.
- **Cleanup must be scoped by source type *and* context type.** The WooCommerce parser writes category thumbnails as `term` rows during the options step, so a bare `source_type = 'term'` delete would wipe them. Use `UNMAM_Database::delete_references_by_source_and_context()`.

**Releases**

- **`UNMAM_VERSION` drifts.** Bump the header `Version:`, readme `Stable tag:` and the `UNMAM_VERSION` constant together.
- **Custom-table scanning is SQL-identifier sensitive.** Identifiers cannot be bound with `prepare()`, so `UNMAM_Custom_Table_Parser` validates every one against the live schema (SHOW TABLES whitelist, prefix guard, character filter, text columns only) before interpolation. Never relax that.
- **`uninstall.php` intentionally does NOT revert `post_parent` changes.** By design. It also needs any new option name added to its cleanup list.
- **The plugin is still loaded after `uninstall.php` runs** when WP-CLI uninstalls it in one step (`plugin uninstall --deactivate`, or with other plugins in the same command). Any hook that writes then leaves a record behind. `get_setting()` never creates `unmam_settings`; `uninstall.php` defines `UNMAM_UNINSTALLED` and `mark_changed()` checks it. One-off cron events carry an id, so uninstall clears them with `wp_unschedule_hook()`.
- **deploy.sh prints a harmless `svn: E125001 ... tags/<ver>/trunk does not exist`.** The tag is already created by then. Verify with `svn ls .../tags/`.
- **WordPress trash is not a file operation.** Trashing changes `post_status` only; the file stays on disk and images keep rendering. Core also empties the trash on a schedule after `EMPTY_TRASH_DAYS`, which does delete the files. With that constant at 0 the trash is disabled entirely and `wp_trash_post()` falls through to a force delete, which is why `trash_attachment()` refuses in that case.

## 4. Architecture map

Core (`includes/`):
- `class-unmam-database.php` — 2 of the 3 custom tables (`wp_unmam_media_references`, `wp_unmam_scan_progress`), reference insert/dedupe, unused queries, statistics, `url_to_attachment_id()`, `is_attachment_id()`, trash/restore/delete. The third table, attachment history, is created by `UNMAM_History::create_table()`, which `create_tables()` calls.
- `class-unmam-scanner.php` — parser registry, scan pipeline, `get_active_scan_types()`, batch and completion logic.
- `class-unmam-background-processor.php` — cron, loopback and frontend AJAX dispatch, process lock, chain advance.
- `class-unmam-job-queue.php` — single-job queue for bulk trash/restore/delete/attach/revert/empty-trash. Empty item list means "everything" for attach, trash, restore and revert.
- `class-unmam-attachment-manager.php` — attach/detach, reference replacement, delete guards.
- `class-unmam-history.php` — change log with one-click revert.
- `class-unmam-resource-monitor.php` — adaptive batch sizing.
- `class-unmam-reference-extractor.php` — the single copy of media-in-text extraction (`wp-image-{ID}` classes and upload URLs) plus the `looks_extractable()` pre-filter. `find_candidates()` finds, `extract_from_text()` finds then resolves.
- `class-unmam-file-walker.php`: the 1.4.0 directory walk: `scandir()` per folder, `strcmp()` order, symlink and depth guards, a resumable cursor, and the list of files it could not read.
- `class-unmam-file-scanner.php`: the `files` scan step: component list (themes, plugin folders and files, mu-plugins), piece reader, rows, skipped list, the two notices, `describe()` for Where Used, `can_see_details()`.

Admin (`includes/admin/`): `class-unmam-admin.php` (5 tabs plus the settings save handler and the unscanned-post-types notice), `class-unmam-bulk-actions.php`, `class-unmam-media-modal.php`.

API/CLI: `includes/api/class-unmam-rest-controller.php` (namespace `unmam/v1`; the `/scan/batch` `type` enum reads `get_active_scan_types()`), `includes/cli/class-unmam-cli-commands.php` (`wp unmam ...`).

Parsers (`includes/parsers/`): content, block, acf, meta, options, widget, elementor, metabox, woocommerce, seo, custom-table.

Two also implement `UNMAM_Term_Parser_Interface` (`parse_term`), and `index_term()` calls only those: `UNMAM_Meta_Parser` for raw term meta and `UNMAM_ACF_Parser` for ACF fields on terms. It is a separate interface rather than a change to the existing one, so third-party parsers registered through the `unmam_parsers` filter keep working.

Eight implement `UNMAM_Parser_Interface` (`parse_post`, `get_name`) and are called per post by `index_post()`. **Three deliberately do not**, because they are not per-post, and a new one should only implement the interface if it really is:

- `UNMAM_Options_Parser` — site-wide, entry point `parse_options()`, driven by `scan_options()`.
- `UNMAM_Widget_Parser` — site-wide, driven by `scan_widgets()`.
- `UNMAM_Custom_Table_Parser` — driven by `scan_custom_tables()` with its own cursor.

Note `index_post()` skips anything that is not an instance of the interface, so giving one of those three a `parse_post()` without also implementing the interface would silently do nothing.

A parser may additionally define `parse_options()` for site-wide media, and `scan_options()` calls it on every parser that has one. That dispatch did not exist before 1.2.0, so the WooCommerce and SEO implementations were dead code for their whole life.

## 5. Testing and releasing

No automated tests. `dev/TESTING.md` covers the FLP test site, the helper scripts (start/stop FLP, WP-CLI, database restore, throwaway single and multisite installs), the fixtures, driving the admin without a browser, and the checks worth repeating every release. `dev/RELEASE.md` is the release checklist, from version bump to SVN verification, with past SVN revisions.

## 6. Working with Sungraiz

- He approves every commit, push, tag, deploy and forum post. Approval for one release doesn't carry to the next, and anything new found during testing goes back to him before shipping.
- Verify before any edit that changes what the scanner reports, matches or deletes. Check the claim against the code and real data, and watch for false positives as well as misses.
- Test every use case before a release, not only the changed one. He asked for this explicitly for 1.4.1.
- Don't rename the old `mui_` / `aioms_` identifiers for consistency (section 3). A real mismatch, like the 1.0.7 form field, is still a bug.
- Ideas he already deferred (front-end code, file quarantine, closing the accepted over-reports) are listed in `dev/ROADMAP.md` "Designed and deferred". Raise them with him; don't build them.
- Git identity for this repo is his personal one (`sungraizfaryad`). Check `git config user.name` and `user.email` before committing.
- Forum: `dev/SUPPORT.md` holds the threads and drafted replies. Read and post with the `wporg-forum` skill; never post without his OK on the exact text. Some replies he posts himself.
- Claude sessions for this plugin usually start in `~/Local Sites/media-usage-inspector/`, which is only the memory project's name. The code is here.

## 7. When in doubt

- Start here: this file, then `progress.md` (state and next steps), then `dev/ROADMAP.md` (what each release did and what's left, including the "Smaller things" list), then `dev/TESTING.md` and `dev/RELEASE.md` as needed.
- `dev/specs/` and `dev/plans/` hold the designs and build plans for 1.3.0 terms, 1.3.2 trash search, 1.3.3 design content and 1.4.0 file scanning.
- `wp-admin/` and `wp-includes/` are WordPress core. Never edit them, but do read them: several bugs here were only settled by reading core's own `post.php`, `functions.php` and `ms-site.php`.
