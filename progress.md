_Last updated: 2026-12-09._
_Mines and architecture in CLAUDE.md. Next release in `dev/ROADMAP.md`. Forum threads in `dev/SUPPORT.md`._

## Where things stand

**1.4.0 is live** (WP.org SVN r3818095, GitHub `main`, tag `1.4.0`, released 2026-11-23), 300+ installs.
**1.4.1 is built and tested** on `fix/1.4.1`, uncommitted. Release OK'd. ACF and multisite tests passed 2026-12-09; the network activation gap they found is fixed in 1.4.1 (his choice) and retested.

## Done

- 1.4.0: theme and plugin file scanning, Replace Media re-index, per-item permission checks. Shipped.
- 2026-12-09: real 1.3.3 > 1.4.0 update test on FLP; findings became 1.4.1.
- 1.4.1: settings merge defaults and are never created on read (the half-written record after an uninstall); activation fills gaps in an existing record; our own delete no longer sets `unmam_files_changed_at`; media-modal.js guard; status Completed with no files row when idle; status box INDEX UP TO DATE after a CLI scan; dashboard unused card matches the Unused tab.
- 1.4.1 round 2 (Sungraiz asked for it): one Where Used panel, working Mark as Safe in every media modal, panel only for users who can edit the image, uninstall clears lock/key options and one-off jobs, no leftover when WP-CLI uninstalls ours with another plugin.
- 1.4.1 retested on FLP: updates from 1.4.0 and a real 1.3.3, fresh zip install, every uninstall path, settings shapes, roles, popups in six places, full fixture suite, Plugin Check same as 1.4.0, error log clean.
- 1.4.1 round 3: `wp unmam status` wording (Paused / Not finished / Not started), ACF fixture 0 of 15, multisite on a throwaway network (defaults without writing, per-site scan and settings, uninstall clears every site). FLP DB restored, 1.4.0 back on FLP.
- 1.4.1 round 4: network activation now sets up every site on its first request, subsite delete drops our tables, network deactivate clears events per site, uninstall past 100 sites. Tested on a 105-site throwaway network and a single site.

## Decisions

- Files step rewinds in `full_scan()`, never on `completed`. Options and terms still have that race: ROADMAP.
- Gal's "Beyond the media library" (orphan files on disk) is NOT file scanning.
- Sungraiz: Where Used fix goes in 1.4.1; Tested up to stays 7.1; test every use case before release.

## Next

1. 1.4.1 release: commit on `fix/1.4.1`, merge to main, push, tag, deploy per `~/Local Sites/plugins/DEPLOY.md`.
2. Gemini23: Sungraiz posts the backticked `EMPTY_TRASH_DAYS` follow-up himself (drafted 2026-12-09).
3. Other forum replies (he drafts): Gal orphan files, kreativelabs, Ade.
4. After 1.4.1: pass token for late batches, multisite `changed_at` as a site option, refused count in the upload.php bulk notice, drop the dead bulk handlers.
5. `CHANGELOG.md` ships but stops at 1.1.1; readme.txt is the real changelog. Backfill or drop it.
Key files: `unattached-media-manager.php` (`get_setting()`, activation), `includes/class-unmam-scanner.php`, `includes/admin/class-unmam-admin.php`, `assets/js/media-modal.js`.
