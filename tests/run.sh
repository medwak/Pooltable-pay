#!/usr/bin/env bash
# Simulates Safaricom and the table device against a local server.
# Needs a running PostgreSQL and an EMPTY database: TEST_DB, TEST_USER, TEST_PASS
set -u
cd "$(dirname "$0")/.."
DB=${TEST_DB:-poolpay_test}; U=${TEST_USER:-poolpay}; P=${TEST_PASS:-poolpay}
export PGPASSWORD=$P
sql() { psql -qtA -h 127.0.0.1 -U "$U" -d "$DB" -c "$1"; }
psql -q -h 127.0.0.1 -U "$U" -d "$DB" -v ON_ERROR_STOP=1 -f sql/schema.sql || exit 1

TMP=$(mktemp -d)
HASH=$(php -r 'echo password_hash("secret123", PASSWORD_DEFAULT);')
cat > "$TMP/env" <<E
DB_DSN="pgsql:host=127.0.0.1;dbname=$DB"
DB_USER=$U
DB_PASS=$P
HOOK_SECRET=testsecret
ADMIN_HASH='$HASH'
E
POOLPAY_ENV="$TMP/env" php -S 127.0.0.1:8099 -t public >"$TMP/server.log" 2>&1 &
trap 'kill $!' EXIT
sleep 1
B=http://127.0.0.1:8099
fail=0
check() { if [[ "$2" == *"$3"* ]]; then echo "ok   $1"; else echo "FAIL $1: $2"; fail=1; fi; }
hook() { curl -s -X POST "$B/hooks/$1.php?k=testsecret" -d "$2"; }
dev() { curl -s -X POST "$B/api/device.php" -H 'X-Table: T1' -H "X-Key: ${3:-devkey}" -d "$1"; }

sql "INSERT INTO pool_tables (code,name,price,device_key,shortcode) VALUES ('T1','Front',20,'devkey','555111')"

check "fake hook refused" "$(curl -s -X POST "$B/hooks/confirm.php?k=wrong" -d '{}')" forbidden
check "bad device key refused" "$(dev '{}' x nope)" unauthorised
check "unknown account rejected" "$(hook validate '{"BillRefNumber":"ZZ","TransAmount":"20"}')" C2B00012
check "underpay rejected" "$(hook validate '{"BillRefNumber":"t1","TransAmount":"5"}')" C2B00013
check "valid accepted" "$(hook validate '{"BillRefNumber":"t1","TransAmount":"20"}')" '"ResultCode":"0"'

PAY='{"TransID":"ABC1","TransAmount":"40.00","BillRefNumber":"T1"}'
hook confirm "$PAY" >/dev/null; hook confirm "$PAY" >/dev/null
check "duplicate credited once" "$(dev '{}')" '"credits":2'
check "release" "$(dev '{"request_id":"r1"}')" '"credits":1,"price":20,"locked":false,"released":true'
check "retry not charged twice" "$(dev '{"request_id":"r1"}')" '"credits":1,"price":20,"locked":false,"released":true'
dev '{"request_id":"r2"}' >/dev/null
check "no credit, no balls" "$(dev '{"request_id":"r3"}')" '"released":false'

sql "INSERT INTO stk_requests (checkout_id,table_id,phone,amount) VALUES ('ws1',1,'254700000000',20)"
hook confirm '{"TransID":"STK1","TransAmount":"20","BillRefNumber":"??"}' >/dev/null
STK='{"Body":{"stkCallback":{"CheckoutRequestID":"ws1","ResultCode":0,"CallbackMetadata":{"Item":[{"Name":"Amount","Value":20},{"Name":"MpesaReceiptNumber","Value":"STK1"}]}}}}'
hook stk "$STK" >/dev/null; hook stk "$STK" >/dev/null
check "C2B then STK credited once" "$(dev '{}')" '"credits":1'

hook confirm '{"TransID":"TILL1","TransAmount":"20","BusinessShortCode":"555111"}' >/dev/null
check "till payment matched" "$(dev '{}')" '"credits":2'
dev '{"tamper":true}' >/dev/null; dev '{"tamper":true}' >/dev/null
check "one tamper alert" "$(sql "SELECT count(*) FROM events WHERE kind='tamper'")" 1
sql "UPDATE pool_tables SET locked = true"
check "locked table holds" "$(dev '{"request_id":"r4"}')" '"released":false'

J="$TMP/jar"
csrf() { curl -s -c "$J" -b "$J" $B/index.php | grep -o 'name="csrf" value="[a-f0-9]*"' | head -1 | grep -o '[a-f0-9]\{32\}'; }
post() { curl -s -c "$J" -b "$J" $B/index.php --data-urlencode "csrf=$(csrf)" "$@" >/dev/null; }
post -d action=login -d password=secret123
check "dashboard login" "$(curl -s -c "$J" -b "$J" $B/index.php)" "Recent payments"
post -d action=add -d code=T2 -d name=Back -d price=30 -d shortcode=
check "add table" "$(curl -s -c "$J" -b "$J" $B/index.php)" "Device key"
check "player page" "$(curl -s "$B/pay.php?t=t2")" "KSh 30 per game"
check "no PHP errors" "$(grep -ciE 'warning|fatal|error:' "$TMP/server.log")" 0
exit $fail
