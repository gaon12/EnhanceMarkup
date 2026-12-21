# Unit tests

Run one group with `php tests/run.php math` or pass several names separated by spaces.
Choose from `manifest`, `tags`, `validation`, `math`, `random`, `rendering`, `dates` and `markup`.
Omit the names to run every group after a change that affects all handlers.

The runner loads the local MediaWiki test doubles once and reports the total number of checks.
An unknown group exits with code 2. A failed check exits with code 1.
Keep tests for each group in its matching file under `tests/unit/`.
