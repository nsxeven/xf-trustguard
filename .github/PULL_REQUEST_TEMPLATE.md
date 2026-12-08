## What this changes

<!-- One or two sentences. Link the issue: "Fixes #123". -->

## Type

- [ ] Bug fix
- [ ] New check (signal)
- [ ] Option or default change
- [ ] Admin page or template
- [ ] Docs only

## Checklist

- [ ] `php tests/run.php` passes (or `npm test` in `tools/phpwasm/`)
- [ ] `python tools/check_php72.py` reports no problems
- [ ] New or changed behaviour has tests (for a new check: one that fires, one that must not)
- [ ] `_data/` was rebuilt with `python tools/build_data.py`, not edited by hand
- [ ] No message text, raw URLs or IPs are stored
- [ ] Nothing new runs over the network while a member posts
- [ ] `CHANGELOG.md` and the docs are updated if behaviour or options changed

## Tested on

- [ ] Unit tests only
- [ ] XenForo 2.2.x test board (version: )
- [ ] XenForo 2.3.x test board (version: )

## Notes for reviewers

<!-- Anything that needs a closer look, or VERIFY.md items this touches. -->
