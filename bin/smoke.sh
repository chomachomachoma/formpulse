#!/usr/bin/env bash
#
# FormPulse activation / integration smoke test.
#
# Usage: bin/smoke.sh [/path/to/wp-root]
#
# Verifies: clean activation, 4 tables, 2 cron events, site 200, no fatals in
# debug.log, and REST permission gating (401 unauthenticated).

set -uo pipefail

WP_PATH="${1:-/var/www/hermesdev}"
WP() { wp --path="$WP_PATH" "$@"; }

FAIL=0
pass() { printf '  \033[32mPASS\033[0m %s\n' "$1"; }
fail() { printf '  \033[31mFAIL\033[0m %s\n' "$1"; FAIL=1; }

echo "== FormPulse smoke test =="
echo "WP path: $WP_PATH"

# --- 1. Ensure WP_DEBUG so fatals surface in debug.log ---
if [ "$(WP config get WP_DEBUG 2>/dev/null)" != "1" ]; then
	WP config set WP_DEBUG true --raw >/dev/null 2>&1
fi
DEBUG_LOG="$WP_PATH/wp-content/debug.log"
: > "$DEBUG_LOG" 2>/dev/null || true

# --- 2. Activate ---
if WP plugin activate formpulse >/dev/null 2>&1; then
	pass "plugin activates"
else
	fail "plugin activation"
fi

# --- 3. Tables ---
TABLE_COUNT="$(WP db query "SHOW TABLES LIKE '%gf_formpulse_%'" --skip-column-names 2>/dev/null | grep -c gf_formpulse_)"
if [ "$TABLE_COUNT" -eq 4 ]; then
	pass "4 gf_formpulse_ tables present"
else
	fail "expected 4 tables, found $TABLE_COUNT"
fi

# --- 4. Cron events ---
CRON_COUNT="$(WP cron event list --fields=hook --format=csv 2>/dev/null | grep -c '^formpulse_')"
if [ "$CRON_COUNT" -eq 2 ]; then
	pass "2 formpulse cron events scheduled"
else
	fail "expected 2 cron events, found $CRON_COUNT"
fi

# --- 5. Site returns 200 ---
SITE_URL="$(WP option get siteurl 2>/dev/null)"
HTTP="$(curl -sS -o /dev/null -w '%{http_code}' "$SITE_URL" 2>/dev/null)"
if [ "$HTTP" = "200" ]; then
	pass "site returns 200"
else
	fail "site returned HTTP $HTTP"
fi

# --- 6. REST permission gating ---
FUNNEL="$(curl -sS -o /dev/null -w '%{http_code}' "$SITE_URL/wp-json/formpulse/v1/stats/funnel?form_id=1" 2>/dev/null)"
if [ "$FUNNEL" = "401" ] || [ "$FUNNEL" = "403" ]; then
	pass "stats route gated (HTTP $FUNNEL unauthenticated)"
else
	fail "stats route not gated (HTTP $FUNNEL)"
fi

EVENT="$(curl -sS -o /dev/null -w '%{http_code}' -X POST "$SITE_URL/wp-json/formpulse/v1/event" \
	-H 'Content-Type: application/json' -d '{"session_id":"smoke1234","form_id":1,"type":"view"}' 2>/dev/null)"
if [ "$EVENT" = "401" ] || [ "$EVENT" = "403" ]; then
	pass "write route requires nonce (HTTP $EVENT)"
else
	fail "write route not gated (HTTP $EVENT)"
fi

# --- 7. No FormPulse fatals in debug.log ---
if [ -f "$DEBUG_LOG" ] && grep -iE 'formpulse' "$DEBUG_LOG" | grep -iqE 'fatal|uncaught'; then
	fail "FormPulse fatal found in debug.log"
	grep -iE 'formpulse' "$DEBUG_LOG" | grep -iE 'fatal|uncaught' | head -3
else
	pass "no FormPulse fatals in debug.log"
fi

echo
if [ "$FAIL" -eq 0 ]; then
	echo -e "\033[32mSMOKE OK\033[0m"
	exit 0
fi
echo -e "\033[31mSMOKE FAILED\033[0m"
exit 1
