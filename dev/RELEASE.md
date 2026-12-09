# Releasing

How 1.4.1 went out on 2026-12-09, as a checklist. The deploy script itself is documented in
`~/Local Sites/plugins/DEPLOY.md`; this is the plugin-specific order around it.

Nothing here happens without Sungraiz's yes: commit, push, tag and deploy each need it, and a
yes for one release doesn't carry to the next. If testing turns up something new, tell him
before shipping, even if the release was already approved.

## Before

1. Work on a branch (`fix/X.Y.Z` or `feature/...`), never on `main`.
2. Version in three places, all equal: the `Version:` header and `UNMAM_VERSION` in
   `unattached-media-manager.php`, and `Stable tag:` in `readme.txt`. `Tested up to:` only when
   Sungraiz says (it stayed 7.1 for 1.4.1 although 7.2 was out).
3. `readme.txt`: a changelog entry written for site owners, plain words, the important fix in
   bold first. Add an Upgrade Notice if users need to do something (run a full scan, etc.).
   Update any FAQ the change makes wrong. `CHANGELOG.md` stops at 1.1.1; readme.txt is the real one.
4. Lint every PHP file with Local's PHP:
   `find . -name '*.php' -not -path './.git/*' -not -path './dev/*' -print0 | xargs -0 -n1 "$PHP" -l`
   (`$PHP` from `dev/flp-env.sh`).
5. Test per `dev/TESTING.md`: the fixture suite, "Things worth testing every release", and
   whatever the release touched. Error log clean.
6. Plugin Check on the new build, then on the previous tag, and diff the counts per code.
7. Put FLP back: restore the database if a test changed it, sync `main`'s build, stop FLP.
8. Update `CLAUDE.md` (new mines), `dev/ROADMAP.md` (what shipped, what's left), `progress.md`.

## Ship

```bash
cd ~/Local\ Sites/plugins/unattached-media-manager
git config user.name; git config user.email   # must be Sungraiz's personal identity, not a client's
git add -u && git add <new files>               # not `git add -A`; check `git status` first
git commit                                      # "Release X.Y.Z: <summary>" + Co-Authored-By line
git checkout main && git merge --ff-only fix/X.Y.Z
git tag -a X.Y.Z -m "X.Y.Z - <summary>"         # annotated, like every earlier tag
git push origin main && git push origin X.Y.Z
cd ~/Local\ Sites/plugins && rm -rf /tmp/unattached-media-manager
printf 'unattached-media-manager\n\n\n\n\n\n\ny\n' | ./deploy.sh > <scratchpad>/deploy.log 2>&1
```

Run the deploy in the background. It exports git `HEAD`, so be on `main`. It ends with a
harmless `svn: E125001 ... tags/X.Y.Z/trunk does not exist` and then `*** FIN ***`. It
commits three revisions: trunk, assets, tag. `.svnignore` keeps `dev/`, `CLAUDE.md`,
`progress.md` and `README.md` out of SVN; `deploy.sh` ignores `.distignore`.

## Verify

```bash
B=https://plugins.svn.wordpress.org/unattached-media-manager
svn ls $B/tags/ | tail -3
svn cat $B/tags/X.Y.Z/readme.txt | grep -E '^Stable tag|^Tested up to'
svn cat $B/trunk/unattached-media-manager.php | grep -E "Version:|UNMAM_VERSION'"
svn ls -R $B/tags/X.Y.Z/ | grep -E '^dev/|CLAUDE|progress|README\.md|superpowers|\.git'   # must print nothing
```

The plugin page lags 5 to 15 minutes; update notices reach sites within about 12 hours.

## After

1. Record the SVN revisions in `CLAUDE.md` ("Current release"), the ROADMAP heading and
   `progress.md`, commit as "Progress: X.Y.Z released", push `main`.
2. Fast-forward the release branch to `main` or leave it; old branches are kept.
3. Forum threads the release answers: draft replies in `dev/SUPPORT.md`. Read and post with
   the `wporg-forum` skill, and never post without Sungraiz's OK on the exact text. Some replies
   he posts himself.

## Released versions

| Version | Date | SVN trunk revision |
|---|---|---|
| 1.4.1 | 2026-12-09 | r3855185 (tag r3855194) |
| 1.4.0 | 2026-11-23 | r3818095 |
| 1.3.3 | 2026-11-22 | r3816797 |
