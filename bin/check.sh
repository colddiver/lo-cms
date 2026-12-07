#!/usr/bin/env bash
# Everything that has to pass before a push: what CI used to run, here instead, where the result is
# seen. The pre-push hook (.githooks/pre-push) calls it; it also runs by hand.
#
#   1. composer check: tests on in-memory SQLite, phpcs, PHPStan, translations, help manual
#   2. the tests again on MariaDB, so database portability is checked, not assumed
#
# The MariaDB run uses LOCMS_MARIADB_TEST_URL, or else the clone's `git config locms.mariadbTestUrl`
# (mysql://user:pass@host/locms_test?encoding=utf8mb4). The database is dropped and created again on each run (its name must end in _test): the
# test bootstrap's reset of an existing schema fails on MariaDB once a migration is added. Where no
# MariaDB answers, step 2 is reported as not run and the script fails, unless SKIP_MARIADB=1 says
# that is expected.
set -uo pipefail
cd "$(git rev-parse --show-toplevel)" || exit 1

URL="${LOCMS_MARIADB_TEST_URL:-$(git config --get locms.mariadbTestUrl || true)}"
FAILED=()

step() {
    local label="$1"; shift
    printf '\n\033[1m── %s\033[0m\n' "$label"
    "$@" || FAILED+=("$label")
}

# Creates the database named in the URL afresh. Fails when the server can't be reached, or when the
# name does not end in _test.
mariadb_ready() {
    php -r '
        $u = parse_url($argv[1]);
        $db = ltrim($u["path"] ?? "", "/");
        if (!preg_match("/^[A-Za-z0-9_]+_test$/", $db)) {
            fwrite(STDERR, "The MariaDB test database name must end in _test, not \"$db\".\n");
            exit(1);
        }
        try {
            $pdo = new PDO("mysql:host={$u["host"]};port=" . ($u["port"] ?? 3306),
                urldecode($u["user"] ?? ""), urldecode($u["pass"] ?? ""), [PDO::ATTR_TIMEOUT => 3]);
            $pdo->exec("DROP DATABASE IF EXISTS `$db`");
            $pdo->exec("CREATE DATABASE `$db` CHARACTER SET utf8mb4");
        } catch (Throwable $e) {
            fwrite(STDERR, "No MariaDB at {$u["host"]}: {$e->getMessage()}\n");
            exit(1);
        }' "$URL"
}

mariadb_tests() {
    if [ "${SKIP_MARIADB:-}" = "1" ]; then
        echo "Skipped (SKIP_MARIADB=1)."
        return 0
    fi
    if [ -z "$URL" ]; then
        echo "No MariaDB test database: set LOCMS_MARIADB_TEST_URL or git config locms.mariadbTestUrl, or SKIP_MARIADB=1 where there is none."
        return 1
    fi
    mariadb_ready || { echo "Set LOCMS_MARIADB_TEST_URL, or SKIP_MARIADB=1 where there is none."; return 1; }
    DATABASE_TEST_URL="$URL" vendor/bin/phpunit --colors=always
}

step 'composer check (SQLite tests, phpcs, PHPStan, translations, help manual)' composer check
step 'Tests on MariaDB' mariadb_tests

printf '\n'
if [ ${#FAILED[@]} -eq 0 ]; then
    printf '\033[32mbin/check.sh: everything passed.\033[0m\n'
    exit 0
fi
printf '\033[31mbin/check.sh: %d step(s) failed:\033[0m\n' "${#FAILED[@]}"
printf '  - %s\n' "${FAILED[@]}"
exit 1
