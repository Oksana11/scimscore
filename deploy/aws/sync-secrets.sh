#!/usr/bin/env bash
# Pulls credentials from AWS Secrets Manager into .env (no passwords typed by hand).
# Needs: AWS CLI, an EC2 instance role allowed `secretsmanager:GetSecretValue` on the secret,
# and SECRETS_ID=<secret name or ARN> in .env. The secret is a JSON object, e.g.
#   {"DB_PASSWORD":"…","MAIL_PASSWORD":"…"}
# Only keys from ALLOWED are written; values never appear in the output.
# Optional DB_SECRETS_ID=<RDS secret> in .env: its "username"/"password" become DB_USERNAME/DB_PASSWORD
# (the format of RDS-managed secrets), e.g. scimscore/dev/rds.
set -euo pipefail
umask 027

APP="${APP:-/var/www/scimscore}"
PHP="${PHP:-/usr/bin/php8.3}"
ENV="$APP/.env"
ALLOWED="DB_PASSWORD DB_USERNAME MAIL_PASSWORD APP_KEY BLIND_INDEX_KEY AUDIT_HMAC_KEY"

env_value() { grep -E "^$1=" "$ENV" | tail -n1 | cut -d= -f2- | tr -d '"' || true; }

SECRETS_ID="$(env_value SECRETS_ID)"
DB_SECRETS_ID="$(env_value DB_SECRETS_ID)"
if [ -z "$SECRETS_ID" ] && [ -z "$DB_SECRETS_ID" ]; then
    echo "SECRETS_ID is not set in .env — skipping Secrets Manager."
    exit 0
fi
REGION="${AWS_REGION:-il-central-1}"

TMP="$(mktemp "$APP/.env.XXXXXX")"
trap 'rm -f "$TMP"' EXIT
cp "$ENV" "$TMP"

# write_keys <json> "<json key>:<env key> …"
write_keys() {
    local JSON="$1" PAIR JKEY KEY VALUE
    for PAIR in $2; do
        JKEY="${PAIR%%:*}"; KEY="${PAIR##*:}"
        VALUE="$(printf '%s' "$JSON" | "$PHP" -r '$d = json_decode(stream_get_contents(STDIN), true); echo is_array($d) && isset($d[$argv[1]]) && is_scalar($d[$argv[1]]) ? $d[$argv[1]] : "";' "$JKEY")"
        [ -z "$VALUE" ] && continue
        case "$VALUE" in *$'\n'*|*'"'*|*'\'*|*'$'*) echo "Refusing $KEY: value contains a newline, quote, backslash or $ (not safe in .env)." >&2; exit 1;; esac
        if grep -qE "^$KEY=" "$TMP"; then
            # Replace the line without passing the value through sed patterns.
            KEY="$KEY" VALUE="$VALUE" "$PHP" -r '$f=$argv[1]; $k=getenv("KEY"); $v=getenv("VALUE");
                $lines = file($f); foreach ($lines as &$l) { if (str_starts_with($l, "$k=")) { $l = "$k=\"$v\"\n"; } }
                file_put_contents($f, implode("", $lines));' "$TMP"
        else
            printf '%s="%s"\n' "$KEY" "$VALUE" >> "$TMP"
        fi
        echo "  $KEY ← Secrets Manager"
    done
}

if [ -n "$SECRETS_ID" ]; then
    JSON="$(aws secretsmanager get-secret-value --region "$REGION" --secret-id "$SECRETS_ID" --query SecretString --output text)"
    PAIRS=""; for K in $ALLOWED; do PAIRS="$PAIRS $K:$K"; done
    write_keys "$JSON" "$PAIRS"
fi
if [ -n "$DB_SECRETS_ID" ]; then
    JSON="$(aws secretsmanager get-secret-value --region "$REGION" --secret-id "$DB_SECRETS_ID" --query SecretString --output text)"
    write_keys "$JSON" "username:DB_USERNAME password:DB_PASSWORD"
fi
unset JSON

# ubuntu is not in the www-data group, so changing the group needs sudo. Fail loudly:
# a .env that php-fpm cannot read takes the site down at the next cache clear.
sudo chown "$(id -un)":www-data "$TMP"
chmod 640 "$TMP"
mv "$TMP" "$ENV"
trap - EXIT
echo "Secrets synced from ${SECRETS_ID:-} ${DB_SECRETS_ID:-}."
