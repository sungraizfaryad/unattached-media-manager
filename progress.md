_Last updated: 2026-12-09._
_Mines, architecture and working rules in CLAUDE.md. Next release in `dev/ROADMAP.md`. Testing in `dev/TESTING.md`, releasing in `dev/RELEASE.md`, forum threads in `dev/SUPPORT.md`._

## Where things stand

**1.4.1 is live** (WP.org SVN r3855185, tag r3855194, GitHub `main`, tag `1.4.1`, released 2026-12-09), 300+ installs.

## Done

- 1.4.0: theme and plugin file scanning, Replace Media re-index, per-item permission checks.
- 2026-12-09: real 1.3.3 > 1.4.0 update test on FLP; findings became 1.4.1.
- 1.4.1: settings merge defaults and are never created on read; activation fills gaps; one Where Used panel with working Mark as Safe; uninstall clears lock/key options and one-off jobs; `wp unmam status` says Paused / Not finished / Not started; network activation sets up each site on first request, subsite delete drops our tables, uninstall reaches past 100 sites.
- 1.4.1 tested: FLP fixture suite, updates from 1.4.0 and 1.3.3, every uninstall path, roles, popups in six places, ACF fixture 0 of 15, throwaway networks up to 105 sites, single site, Plugin Check same as 1.4.0. FLP DB restored, 1.4.0 left on FLP, FLP stopped.
- 2026-12-09: everything known about the plugin moved into this repo (Sungraiz asked). New `dev/RELEASE.md`, helper scripts `dev/flp-site.sh`, `dev/flp-mysql.sh`, `dev/scratch-wp.sh` (all tested), `dev/flp-env.sh` holds the paths. Cloud memory is now only a pointer here.

## Decisions

- Files step rewinds in `full_scan()`, never on `completed`. Options and terms still have that race: ROADMAP.
- Gal's "Beyond the media library" (orphan files on disk) is NOT file scanning.
- Sungraiz: Tested up to stays 7.1 for 1.4.1; test every use case before release; network activation fixed in 1.4.1, not deferred.
- Multisite subsites set up lazily on `plugins_loaded`, never by looping sites at activation.

## Next

1. Gemini23: Sungraiz posts the backticked `EMPTY_TRASH_DAYS` follow-up himself (drafted 2026-12-09).
2. Other forum replies (he drafts): Gal orphan files, kreativelabs, Ade.
3. ROADMAP "Smaller things": options bare-number over-report, unescaped `LIKE` in uninstall, history table name cache on multisite, late-batch race.
4. Also: pass token for late batches, multisite `changed_at` as a site option, refused count in the upload.php bulk notice, drop the dead bulk handlers, Tested up to 7.2.
5. `CHANGELOG.md` ships but stops at 1.1.1; readme.txt is the real changelog. Backfill or drop it.
Key files: `unattached-media-manager.php` (activation, `unmam_maybe_setup_site()`, `get_setting()`), `includes/class-unmam-scanner.php`, `includes/admin/class-unmam-admin.php`, `uninstall.php`.
