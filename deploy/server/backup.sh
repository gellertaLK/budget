#!/usr/bin/env bash
# Database backup of Budget.
#   backup.sh pre-deploy  plain dump in /srv/backups/budget/pre-deploy, newest 5 kept
#   backup.sh nightly     plain dump kept 7 days locally, plus an age-encrypted copy
#                         uploaded to Cloudflare R2 when /etc/gellerta/backup.env exists
set -euo pipefail

kind=${1:?usage: backup.sh pre-deploy|nightly}
root=/srv/backups/budget
compose() { docker compose -f /srv/budget/deploy/budget/compose.yml "$@"; }

if [ -z "$(compose ps -q --status running postgres 2>/dev/null)" ]; then
    echo "postgres is not running, no backup taken"
    exit 0
fi

stamp=$(date -u +%Y%m%dT%H%M%SZ)
umask 077
case "$kind" in
    pre-deploy)
        file="$root/pre-deploy/$stamp.dump"
        compose exec -T postgres sh -c 'pg_dump -U "$POSTGRES_USER" -d "$POSTGRES_DB" -Fc' > "$file"
        # shellcheck disable=SC2012 # file names are UTC timestamps
        ls -1t "$root"/pre-deploy/*.dump | tail -n +6 | xargs -r rm -f
        echo "pre-deploy backup: $file"
        ;;
    nightly)
        file="$root/nightly/$stamp.dump"
        compose exec -T postgres sh -c 'pg_dump -U "$POSTGRES_USER" -d "$POSTGRES_DB" -Fc' > "$file"
        find "$root/nightly" -name '*.dump' -mtime +7 -delete
        echo "nightly backup: $file"
        if [ ! -f /etc/gellerta/backup.env ] || [ ! -f /etc/gellerta/backup-recipient.txt ]; then
            echo "off-site upload not configured yet, skipped"
            exit 0
        fi
        set -a
        # shellcheck source=/dev/null
        . /etc/gellerta/backup.env
        set +a
        age -R /etc/gellerta/backup-recipient.txt -o "$file.age" "$file"
        # --s3-no-head: R2 answers 501 to the post-upload check of older rclone versions.
        rclone copyto --s3-no-head "$file.age" "r2:${R2_BUCKET}/budget/$stamp.dump.age"
        rm -f "$file.age"
        echo "uploaded to r2:${R2_BUCKET}/budget/$stamp.dump.age"
        ;;
    *)
        echo "unknown kind: $kind" >&2
        exit 2
        ;;
esac
