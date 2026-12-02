#!/usr/bin/env sh
#
# Docker test matrix runner.
#
# The image is tagged psbits/<extension>-test, where <extension> comes from
# PSBITS_QA_EXTENSION (default: the repository directory name). The compose
# file lives next to the script in the psbits/qa package; ROOT_DIR and
# PSBITS_QA_EXTENSION are exported for it before every invocation.
#
# Usage:
#   sh .Build/vendor/psbits/qa/Resources/Testing/Scripts/runDockerTests.sh                     full Docker matrix
#   sh .Build/vendor/psbits/qa/Resources/Testing/Scripts/runDockerTests.sh <core-version> [--lowest] [--db sqlite|mysql|postgres]
#
# With no arguments it runs the full Docker matrix - the sqlite legs for
# 13.4 and 14.3 (each plus --lowest) plus mysql and postgres legs - using
# the images built by buildTestImages.sh (select the PHP version via
# PHP_VERSION before calling). With arguments it runs a single leg: --db
# mysql/postgres selects the matching compose service (tests-mysql /
# tests-postgres) which carries the database connection settings and starts
# the database container. All remaining arguments are forwarded to
# runTests.sh inside the container.
#
# A failed leg does not stop the matrix; every leg is announced and concluded
# with a banner, a summary table is printed at the end, and the script exits
# non-zero if any leg failed. Afterwards the compose project is torn down, so
# no database container keeps running, and the host Composer installation is
# restored (composer install --no-scripts): the legs resolve their
# dependencies in the bind-mounted repository, so without the restore the
# matrix PHP version - not the host's - would remain in .Build/vendor. The
# trap also covers interrupted runs; the named composer-home volume is kept.
#
set -eu

SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
REPO_ROOT="${PSBITS_QA_REPO_ROOT:-$(pwd)}"

cd "$REPO_ROOT"

# shellcheck source=/dev/null  # console.sh is linted separately (same directory)
. "$SCRIPT_DIR/console.sh"
# shellcheck source=/dev/null
. "$SCRIPT_DIR/preflight.sh"

export ROOT_DIR="$REPO_ROOT"
export PSBITS_QA_EXTENSION="${PSBITS_QA_EXTENSION:-$(basename "$REPO_ROOT")}"

# Check before installing the cleanup trap: a failed preparation must not even
# tear down containers belonging to an earlier run.
docker_preflight

# shellcheck source=/dev/null
. "$SCRIPT_DIR/runtime.sh"
prepare_test_runtime
export COMPOSE_PROJECT_NAME="${COMPOSE_PROJECT_NAME:-psbits-${PSBITS_QA_EXTENSION}-tests}"

compose() {
    docker compose -f "$SCRIPT_DIR/../Docker/docker-compose.yml" -p "$COMPOSE_PROJECT_NAME" "$@"
}

LEG_NO=0
LEG_TOTAL=8
RESULTS=''
FAILED=0

record_result() {
    case "$1" in
        PASSED) COLOR="$_C_GREEN" ;;
        *)      COLOR="$_C_RED" ;;
    esac
    RESULTS="${RESULTS}  ${COLOR}$1${_C_RESET}  $2
"
}

# "compose run --rm" removes the test container but leaves the database
# services running. Stop them (and the project network) after the run; the
# data lives on tmpfs, so nothing is lost.
cleanup() {
    if ! compose down > /dev/null 2>&1; then
        echo "Warning: could not stop the database containers (docker compose down failed)." >&2
    fi
}

print_summary() {
    [ -n "$RESULTS" ] || return 0
    banner "Matrix summary (docker)"
    printf '%s' "$RESULTS"
    if [ "$FAILED" -eq 0 ]; then
        printf '%sAll %s legs passed.%s\n' "$_C_GREEN" "$LEG_TOTAL" "$_C_RESET"
    else
        printf '%s%s of %s legs failed.%s\n' "$_C_RED" "$FAILED" "$LEG_TOTAL" "$_C_RESET"
    fi
}

# The matrix legs run composer in the bind-mounted repository, so after the
# run the host .Build/vendor carries the matrix PHP version (default 8.4),
# not the host's. Restore the host installation from its lock file;
# --no-scripts keeps the repository's post-install scripts (npm install,
# qa sync) out of the test run. A failed restore does not mask the matrix
# result: it is reported, and composer install can be rerun manually.
#
# Before restoring, the vendor dir is wiped when its core major differs from
# the lock file's: composer loads composer plugins from the pre-install
# vendor state, so reusing a vendor dir whose class-alias-loader major
# differs from the target crashes the plugin mid-install (missing
# CaseSensitiveToken class) - the same guard runTests.sh applies before its
# update.
restore_host_install() {
    banner "Host installation (composer install --no-scripts)"

    # shellcheck disable=SC2016  # intentional: the $variables are expanded by PHP, not the shell
    INSTALLED_CORE="$(php -r '
        $file = ".Build/vendor/composer/installed.json";
        if (is_file($file)) {
            $data = json_decode(file_get_contents($file), true);
            $packages = is_array($data) ? ($data["packages"] ?? []) : [];
            foreach ($packages as $package) {
                if (($package["name"] ?? null) === "typo3/cms-core") {
                    /*
                     * Composer records versions with a leading "v" (v13.4.36);
                     * strip it so the major can be compared with the lock file.
                     */
                    echo ltrim($package["version"], "v");
                    break;
                }
            }
        }
    ')"
    # shellcheck disable=SC2016  # intentional: the $variables are expanded by PHP, not the shell
    LOCK_CORE="$(php -r '
        $file = "composer.lock";
        if (is_file($file)) {
            $data = json_decode(file_get_contents($file), true);
            $packages = is_array($data) ? array_merge($data["packages"] ?? [], $data["packages-dev"] ?? []) : [];
            foreach ($packages as $package) {
                if (($package["name"] ?? null) === "typo3/cms-core") {
                    echo ltrim($package["version"] ?? "", "v");
                    break;
                }
            }
        }
    ')"
    # A missing or foreign vendor dir is wiped; an empty read never matches,
    # so the wipe is the fallback.
    [ "${INSTALLED_CORE%%.*}" = "${LOCK_CORE%%.*}" ] || rm -rf .Build/vendor

    if ! composer install --no-scripts --no-interaction; then
        echo "Warning: could not restore the host Composer installation; run composer install manually." >&2
        return 1
    fi
}

on_exit() {
    STATUS=$?
    trap - EXIT
    cleanup
    print_summary
    if ! restore_host_install; then
        [ "$STATUS" -ne 0 ] || STATUS=1
    fi
    cleanup_test_runtime
    exit "$STATUS"
}
trap on_exit EXIT

# The test runner is addressed through the in-container package path; the
# repository is bind-mounted at /repo, which contains .Build.
run_leg() {
    SERVICE="$1"
    shift
    compose run --rm "$SERVICE" sh "/repo${SCRIPT_DIR#"$REPO_ROOT"}/runTests.sh" "$@"
}

if [ $# -eq 0 ]; then
    PHP_TAG="${PHP_VERSION:-8.4}"
    banner "Test matrix (docker) — PHP ${PHP_TAG} (image psbits/${PSBITS_QA_EXTENSION}-test:${PHP_TAG})"
    banner "Legs: 13.4/sqlite, 13.4-lowest/sqlite, 13.4/mysql, 13.4/postgres, 14.3/sqlite, 14.3-lowest/sqlite, 14.3/mysql, 14.3/postgres"

    run_matrix_leg() {
        SERVICE="$1"
        DESC="$2"
        shift 2
        LEG_NO=$((LEG_NO + 1))
        banner "Leg ${LEG_NO}/${LEG_TOTAL} — ${DESC}"
        if run_leg "$SERVICE" "$@"; then
            record_result "PASSED" "Leg ${LEG_NO}/${LEG_TOTAL} — ${DESC}"
            banner green "Leg ${LEG_NO}/${LEG_TOTAL} — PASSED"
        else
            record_result "FAILED" "Leg ${LEG_NO}/${LEG_TOTAL} — ${DESC}"
            FAILED=$((FAILED + 1))
            banner red "Leg ${LEG_NO}/${LEG_TOTAL} — FAILED"
        fi
    }

    run_matrix_leg tests          "TYPO3 13.4 / sqlite"           13.4
    run_matrix_leg tests          "TYPO3 13.4 (lowest) / sqlite"  13.4 --lowest
    run_matrix_leg tests-mysql    "TYPO3 13.4 / mysql"            13.4 --db mysql
    run_matrix_leg tests-postgres "TYPO3 13.4 / postgres"         13.4 --db postgres
    run_matrix_leg tests          "TYPO3 14.3 / sqlite"           14.3
    run_matrix_leg tests          "TYPO3 14.3 (lowest) / sqlite"  14.3 --lowest
    run_matrix_leg tests-mysql    "TYPO3 14.3 / mysql"            14.3 --db mysql
    run_matrix_leg tests-postgres "TYPO3 14.3 / postgres"         14.3 --db postgres
    exit "$FAILED"
fi

# Preserve the original arguments (space-joined; the accepted flags and
# values never contain spaces or glob characters) so the parse loop below
# can consume them without losing them for the forwarded run.
set -f
ARGS=''
for arg in "$@"; do
    ARGS="$ARGS $arg"
done
set +f

DB='sqlite'
# shellcheck disable=SC2086  # intentional: re-split the preserved argument list
set -- $ARGS
while [ $# -gt 0 ]; do
    case "$1" in
        --db)
            shift
            if [ $# -eq 0 ]; then
                echo "--db requires a value (sqlite, mysql or postgres)" >&2
                exit 1
            fi
            DB="$1"
            ;;
    esac
    shift
done

case "$DB" in
    mysql)    SERVICE='tests-mysql' ;;
    postgres) SERVICE='tests-postgres' ;;
    *)        SERVICE='tests' ;;
esac

# No exec here, so the EXIT trap (cleanup) still runs. The tokens are safe
# for word splitting (see above).
set -f
# shellcheck disable=SC2086  # intentional: forward the preserved argument list
run_leg "$SERVICE" $ARGS
