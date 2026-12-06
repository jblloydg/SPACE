# Test tools

| Tool | What it proves | Run |
|---|---|---|
| `callgraph.php` | Every function is reachable from an entry point (routes, `public/index.php`, CLI scripts); no call to a missing function | `php tests/tools/callgraph.php .` |
| `coverage/` | Which functions actually run during the tests (needs the **pcov** PHP extension) | see below |

Coverage run (Linux/macOS; on XAMPP install pcov first or skip this):

```
php -d pcov.enabled=1 -d pcov.directory=$PWD -S 127.0.0.1:8000 -t public tests/tools/coverage/router.php &
for t in api_smoke_test be2_scheduling_test be2_wiring_test web_pages_test integrations_test real_drivers_test; do
  php database/migrate.php --fresh --seed && php tests/$t.php
done
php -d pcov.enabled=1 -d pcov.directory=$PWD -d auto_prepend_file=tests/tools/coverage/prepend.php tests/state_machine_test.php
php tests/tools/coverage/report.php .
```

Results of the Dec 6 run are in `docs/WIRING.md`.
