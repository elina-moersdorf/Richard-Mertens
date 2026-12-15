#!/usr/bin/env bash
# Prüft kontakt.php vor dem Hochladen: beide Formulare, Pflichtfelder, Anhang.
# Der Mailversand ist nachgestellt – es geht keine echte E-Mail raus.
set -euo pipefail
tmp=$(mktemp -d)
printf '#!/bin/sh\ncat > %s/mail.txt\n' "$tmp" > "$tmp/sendmail"
chmod +x "$tmp/sendmail"

php -l kontakt.php
php -d sendmail_path="$tmp/sendmail" -d display_errors=1 -S 127.0.0.1:8099 > "$tmp/server.log" 2>&1 &
trap 'kill %1 2>/dev/null || true' EXIT
for _ in $(seq 20); do curl -s -o /dev/null http://127.0.0.1:8099/robots.txt && break; sleep 0.3; done

send() { rm -f "$tmp/mail.txt"; curl -s -H 'Accept: application/json' "$@" http://127.0.0.1:8099/kontakt.php; }
expect() { case "$2" in *"$1"*) ;; *) echo "FEHLER: erwartet »$1«, erhalten: $2"; cat "$tmp/server.log"; exit 1 ;; esac; }

printf '%%PDF-1.4\n%%%%EOF\n' > "$tmp/test.pdf"

# 1. Kontaktformular
out=$(send -F name=Test -F email=test@example.org -F anliegen=Scheidung -F message=Hallo)
expect '"sent":true' "$out"
expect 'Anliegen: Scheidung' "$(cat "$tmp/mail.txt")"

# 2. Scheidungsformular mit Anhang
out=$(send -F formular=scheidung -F vorname=Jörg -F nachname=Müller -F email=test@example.org \
  -F p_vorname=Eva -F p_nachname=Test -F netto=2400 -F p_netto=2000 -F schwanger=Nein \
  -F 'kontaktweg[]=E-Mail' -F 'kontaktweg[]=Post' -F message=Hallo -F "anhang[]=@$tmp/test.pdf")
expect '"sent":true' "$out"
mail=$(cat "$tmp/mail.txt")
expect 'Reply-To: test@example.org' "$mail"
subject=$(python3 -c 'import sys, email, email.policy; print(email.message_from_binary_file(open(sys.argv[1], "rb"), policy=email.policy.default)["subject"])' "$tmp/mail.txt")
expect 'Neues Scheidungsformular: Jörg Müller' "$subject"
expect 'EINKOMMEN UND REGELUNGEN' "$mail"
expect 'Monatliches Nettoeinkommen Ehepartner: 2000' "$mail"
expect 'Gewünschter Kontaktweg: E-Mail, Post' "$mail"
expect 'filename="test.pdf"' "$mail"

# 3. Pflichtfeld fehlt
out=$(send -F formular=scheidung -F vorname=Max -F email=test@example.org)
expect '"success":false' "$out"
[ ! -f "$tmp/mail.txt" ] || { echo 'FEHLER: Mail trotz fehlender Pflichtfelder'; exit 1; }

if grep -E 'Warning|Notice|Deprecated|Fatal' "$tmp/server.log"; then exit 1; fi
echo 'kontakt.php: alle Prüfungen bestanden'
