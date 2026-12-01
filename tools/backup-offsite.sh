#!/bin/sh
# backup-offsite — copia i backup fuori dal server, su uno storage S3 (o
# qualunque destinazione conosciuta da rclone).
#
# I dump e gli zip dei file caricati stanno in writable/backups, cioè sullo
# stesso disco che dovrebbero salvare: se il server si perde, si perdono anche
# loro. Questo script li copia altrove e controlla che siano arrivati.
#
# Configurazione, in writable/cron-runner.conf (non versionato):
#
#   OFFSITE_REMOTE="nome-remoto:cartella"   # obbligatoria
#   OFFSITE_KEEP_DAYS=90                    # facoltativa: 0 o vuota = tiene tutto
#
# Le credenziali NON stanno qui: le tiene rclone nel suo file di
# configurazione, nella home dell'utente del sito (`rclone config`). Il dump
# contiene i dati fiscali in chiaro, quindi conviene un remoto cifrato (crypt)
# sopra quello S3.
#
# Si copia, non si sincronizza: la rotazione locale tiene 14 copie, e una
# sincronizzazione cancellerebbe lontano ciò che si è cancellato qui.
#
# Uso: tools/backup-offsite.sh   (lo lancia anche tools/cron-runner.sh)

set -eu

APP_DIR=$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)
CONF="${APP_DIR}/writable/cron-runner.conf"
# shellcheck disable=SC1090
[ -f "$CONF" ] && . "$CONF"

BACKUP_DIR="${APP_DIR}/writable/backups"
STATE_DIR="${APP_DIR}/writable/cron"
RCLONE_BIN="${RCLONE_BIN:-rclone}"
OFFSITE_REMOTE="${OFFSITE_REMOTE:-}"
OFFSITE_KEEP_DAYS="${OFFSITE_KEEP_DAYS:-0}"

die() {
    printf 'backup-offsite: %s\n' "$*" >&2
    exit 1
}

[ -n "$OFFSITE_REMOTE" ] || die "manca OFFSITE_REMOTE in writable/cron-runner.conf"
command -v "$RCLONE_BIN" >/dev/null 2>&1 || die "rclone non è nel PATH"
case "$OFFSITE_KEEP_DAYS" in
    *[!0-9]*) die "OFFSITE_KEEP_DAYS deve essere un numero di giorni" ;;
esac

# Da qui la pagina "Stato del sistema" sa che la copia è prevista, e può dire
# quando smette di riuscire.
mkdir -p "$STATE_DIR"
: > "${STATE_DIR}/offsite.configured"

# Senza dump da copiare un'uscita riuscita direbbe una cosa falsa.
ls "$BACKUP_DIR"/backup_* >/dev/null 2>&1 || die "nessun dump in writable/backups"

# Gli stessi filtri per copia, controllo e pulizia: solo i nostri archivi.
only() {
    "$RCLONE_BIN" "$@" --include 'backup_*' --include 'files_*.zip'
}

only copy "$BACKUP_DIR" "$OFFSITE_REMOTE" --transfers 2 --retries 3 \
    || die "copia non riuscita verso $OFFSITE_REMOTE"

# La copia dice di essere andata bene; il controllo guarda che ogni file locale
# ci sia davvero, con la stessa dimensione.
only check "$BACKUP_DIR" "$OFFSITE_REMOTE" --one-way --size-only \
    || die "controllo non superato: i file su $OFFSITE_REMOTE non corrispondono"

# La pulizia viene dopo: si toglie il vecchio solo quando il nuovo è al sicuro.
if [ "$OFFSITE_KEEP_DAYS" -gt 0 ]; then
    only delete "$OFFSITE_REMOTE" --min-age "${OFFSITE_KEEP_DAYS}d" \
        || die "copia riuscita, ma la pulizia dei file più vecchi di $OFFSITE_KEEP_DAYS giorni è fallita"
fi

date +%s > "${STATE_DIR}/offsite.last"
printf 'Copia fuori dal server riuscita (%s file locali) su %s\n' \
    "$(ls "$BACKUP_DIR" | grep -cE '^(backup_|files_.*\.zip)')" "$OFFSITE_REMOTE"
