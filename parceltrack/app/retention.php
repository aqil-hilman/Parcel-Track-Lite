<?php
declare(strict_types=1);

/**
 * P3 Personal Data: recipient details are anonymised and proof photos deleted
 * 12 months after delivery. Shared by the Admin dashboard button, the daily automatic
 * run (free hosting has no cron jobs) and the command-line script.
 *
 * @return array{eligible:int, anonymised:int}
 */
function run_retention(bool $apply, ?int $onlyParcelId = null, ?int $actorId = null): array
{
    $sql = 'SELECT id FROM parcels WHERE delivered_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 12 MONTH) AND anonymised_at IS NULL';
    $candidates = query($sql . ($onlyParcelId ? ' AND id=?' : ''), $onlyParcelId ? [$onlyParcelId] : [])->fetchAll();
    $done = 0;
    if ($apply) {
        foreach ($candidates as $candidate) {
            db()->beginTransaction();
            try {
                $parcel = query($sql . ' AND id=? FOR UPDATE', [$candidate['id']])->fetch();
                if (!$parcel) { db()->rollBack(); continue; }
                $photos = query('SELECT proof_photo_key FROM status_history WHERE parcel_id=? AND proof_photo_key IS NOT NULL', [$parcel['id']])->fetchAll();
                query("UPDATE parcels SET recipient_name='Anonymised', recipient_phone='', recipient_address='Anonymised under the retention policy', anonymised_at=UTC_TIMESTAMP() WHERE id=?", [$parcel['id']]);
                query('UPDATE status_history SET proof_photo_key=NULL WHERE parcel_id=?', [$parcel['id']]);
                audit('recipient_data_anonymised', 'success', $actorId, (int) $parcel['id']);
                db()->commit();
            } catch (Throwable $error) { db()->rollBack(); throw $error; }
            // Files are removed after the commit so a failed transaction never loses a photo it still references.
            foreach ($photos as $photo) {
                if (preg_match('/^[a-f0-9]{48}\.(jpg|png)$/D', (string) $photo['proof_photo_key'])) {
                    $file = APP_ROOT . '/storage/proofs/' . $photo['proof_photo_key'];
                    if (is_file($file)) { @unlink($file); }
                }
            }
            $done++;
        }
        query('DELETE FROM rate_limits WHERE window_started < ?', [time() - 86400]);
        @file_put_contents(retention_state_file(), (string) time(), LOCK_EX);
    }
    return ['eligible' => count($candidates), 'anonymised' => $done];
}

function retention_state_file(): string { return APP_ROOT . '/storage/state/retention-last-run'; }

function retention_last_run(): ?int
{
    $value = @file_get_contents(retention_state_file());
    return $value !== false && ctype_digit(trim($value)) ? (int) trim($value) : null;
}

/** Runs at most once every 24 hours, triggered by an Admin visit because cron is not available. */
function run_retention_if_due(int $actorId): void
{
    $last = retention_last_run();
    if ($last === null || $last < time() - 86400) {
        run_retention(true, null, $actorId);
    }
}
