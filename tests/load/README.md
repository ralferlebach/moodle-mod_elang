mod_elang — load, performance and restart tests
================================================

Everything here runs against a **disposable** site only: the PHPUnit test site,
a site the load workflows build on a GitHub runner, or one you set up for the
purpose. Nothing here is meant for a production site. The full description,
the profiles, the budgets and the measured baselines are in
`docs/dev/load-testing.md` (German).

Performance budgets (PHP, no web server)
----------------------------------------

`bench.php` drives the plugin's own entry points — the web-service functions
through core's `external_api`, the report and export classes, backup/restore
and the V1 migrator — against the initialised PHPUnit site, for a small
(50 cues) and a large (1000 cues x 2 gaps) activity, sequentially and with
concurrent learner processes. Per operation it records p50/p95/p99/max, errors,
reads/writes and peak memory, and compares them with `budgets.json`.

```
php mod/elang/tests/load/bench.php [--sizes=small,large] [--explain] [--json=FILE]
bash mod/elang/tests/load/test-bench-gate.sh      # the gate refuses every kind of breach
```

`--explain` plans every hot statement on a plugin table on the live database
(PostgreSQL with sequential scans disabled, MariaDB/MySQL `EXPLAIN FORMAT=JSON`)
and refuses one without a usable index. Exit 0 = all budgets met, 1 = breach,
2 = harness error.

Restart tests (PHPUnit)
-----------------------

`restart_test.php` and `restart_task_test.php` inject failures into the
database (a trigger), the File API (`fixtures/failing_file_system.php` through
`$CFG->alternative_file_system_class`) and the lock/task layer (a second process
holding the learner lock), and check rollback, lock release, retry and
idempotence. They run with the normal test suite.

HTTP load (k6 and JMeter)
-------------------------

`elang-read-endpoints.k6.js` and `elang-read-endpoints.jmx` measure a learner
session — content read plus the start of the medium — with the same profile
and the same expectations. In CI they are started by
`.github/workflows/load-k6.yml` / `load-jmeter.yml` through
`.github/scripts/load-site.sh`, which also keeps the web-service token out of
command lines, URLs and artefacts. `selftest-plans.sh k6|jmeter` proves both
plans against `stub_moodle.py` with a dummy token; `check_jtl.py` judges a
JMeter result file.

By hand, against a seeded disposable site (`seed_large.php` prints the values):

```
k6 run elang-read-endpoints.k6.js -e BASE_URL=<wwwroot> -e TOKEN_FILE=<0600 file> \
    -e VERSIONID=<id> -e EXPECTED_CUES=50 -e MEDIABYTES=<bytes> -e REQUIRE_MEDIUM=1
```

Pass the token as a file, never on the command line.

Ignored artefacts
-----------------

`*.jtl` result files are git-ignored; only the scripts and this README are
tracked.
