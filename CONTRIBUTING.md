# Contributing to TrustGuard

Thanks for helping. Reports from forum admins are as useful as code, especially results from real XenForo boards.

## Ways to help

- **Run it on a test board** and report what you find against [VERIFY.md](VERIFY.md). Nobody has run 0.1.0 on a real XenForo install yet, so this helps most. Please say which XenForo version (2.2.x or 2.3.x) and PHP version you used.
- **Report a false positive** with the false-positive template: what was flagged, which chips showed, and what you'd expect. Leave out member names and the links themselves.
- **Report a bug** with the bug template.
- **Suggest a check** with the feature request template. [ROADMAP.md](ROADMAP.md) lists what is already planned.
- **Send code.** See below.

Security problems go through [SECURITY.md](SECURITY.md), not public issues.

## Working on the code

The add-on lives in `src/addons/NSX/TrustGuard/`. The scoring logic in `Core/` and `Signal/` has no XenForo dependency and is tested in `tests/`. `Service/`, `Data/`, `Admin/` and `XF/` talk to XenForo.

### Tests

```
php tests/run.php
```

With PHPUnit installed you can also run `phpunit --bootstrap tests/bootstrap.php tests`. Without PHP, `tools/phpwasm/` runs the same tests and `php -l` inside php-wasm:

```
cd tools/phpwasm
npm install
npm test
npm run lint
```

`python tools/check_php72.py` scans for syntax newer than PHP 7.2.

### Building

```
python tools/build_data.py      # regenerate _data/*.xml from Settings and tools/options_spec.py
python tools/build_preview.py   # regenerate docs/preview/*.html
uv run --with playwright python tools/screenshot_preview.py [chrome.exe]   # PNG screenshots of the preview
python tools/build_release.py   # write dist/NSX-TrustGuard-<version>.zip
```

Never edit `_data/*.xml` by hand. Option defaults come from `Core/Settings.php` and labels from `tools/options_spec.py`.

### Adding a check

Follow [docs/ADDING_A_CHECK.md](docs/ADDING_A_CHECK.md): one class, one registry line, its settings.

## Code style

- One class per signal, one job per class. Adding or removing a signal should touch one file, one registry line and its options.
- PHP 7.2 compatible: no typed properties, arrow functions, `match`, named arguments or union types.
- Each file starts with a short header: what the file does and how it is used. Public methods get a one-line doc comment. Don't add comments that repeat the code.
- Plain names (`DormantBurst`, `holdLinksHours`). Options carry their unit in the label (points, hours, days).
- Keep work during posting cheap: string operations and a few indexed lookups. No network calls. Heavier work goes in cron or jobs.
- Store no message text or raw URLs or IPs. Use `Core\Hasher`.
- Fail open: if TrustGuard fails, the post goes through and the error is logged.

## Pull requests

1. Open an issue first for anything bigger than a small fix, so we can agree on the approach.
2. Keep each pull request to one change.
3. Add or update tests. Each signal needs a "fires" test and a "must not fire" test.
4. Run the tests, the PHP 7.2 check and `tools/build_data.py`.
5. Update `CHANGELOG.md` and the docs if behaviour or options change.
6. Fill in the pull request template.

## Conduct

This project follows the [Code of Conduct](CODE_OF_CONDUCT.md).

## Licence

By contributing you agree that your contribution is licensed under the MIT licence in [LICENSE](LICENSE).
