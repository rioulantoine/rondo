<?php
use Rondo\{App, Clock, Firestore};

// Couleurs du restaurant, sauvegardes, export complet, durée de conservation (formats v1). Responsable seulement.

const BACKUP_RETENTION = 10;

function fs_store(): Firestore
{
    $s = App::store();
    if (!$s instanceof Firestore) App::fail(501, 'Disponible seulement avec la base Firestore.');
    return $s;
}

/** Clés HACCP plus anciennes que la durée de conservation (jamais la paie, le pointage, le planning ni les réservations). */
function haccp_expired(array $keys, string $code, int $years): array
{
    $cutoff = Clock::now()->modify("-$years years")->format('Y-m');
    return array_values(array_filter($keys, fn($k) => preg_match('/^log:' . preg_quote($code, '/') . ':(cuisine|salle|bar):(temp|tasks|trace|photos|taskdefs):(\d{4}-\d{2})/', $k, $m) && $m[3] < $cutoff));
}

/** Copie brute de toutes les données sous backup:{code}:{stamp}:…, comme la v1 ; garde les 10 dernières. */
function backup_create(string $code, string $stamp): int
{
    $fs = fs_store();
    $docs = $fs->rawGetMany([...$fs->indexKeys($code), "restaurant:$code"]);
    $copies = [];
    foreach ($docs as $k => $fields) $copies["backup:$code:$stamp:$k"] = $fields;
    $copies["backupManifest:$code:$stamp"] = ['keys' => ['arrayValue' => ['values' => array_map(fn($k) => ['stringValue' => $k], array_keys($docs))]], 'createdAt' => ['stringValue' => Clock::iso()]];
    $fs->rawWriteMany($copies);
    $dropped = [];
    $fs->mutate("restaurant:$code", function ($rec) use ($stamp, &$dropped) {
        $dates = array_values(array_filter($rec['backupDates'] ?? [], fn($d) => $d !== $stamp));
        array_unshift($dates, $stamp);
        $dropped = array_slice($dates, BACKUP_RETENTION);
        $rec['backupDates'] = array_slice($dates, 0, BACKUP_RETENTION);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $stamp)) $rec['lastBackupDate'] = $stamp;
        return $rec;
    }, []);
    foreach ($dropped as $old) backup_delete($code, $old, false);
    return count($docs);
}

function backup_keys(string $code, string $stamp): array
{
    $m = fs_store()->rawGetMany(["backupManifest:$code:$stamp"])["backupManifest:$code:$stamp"] ?? null;
    if (!$m) App::fail(404, 'Sauvegarde introuvable.');
    return array_column($m['keys']['arrayValue']['values'] ?? [], 'stringValue');
}

function backup_delete(string $code, string $stamp, bool $updateRecord = true): void
{
    $fs = fs_store();
    $del = ["backupManifest:$code:$stamp" => null];
    foreach (backup_keys($code, $stamp) as $k) $del["backup:$code:$stamp:$k"] = null;
    $fs->rawWriteMany($del);
    if ($updateRecord) $fs->mutate("restaurant:$code", fn($rec) => ['backupDates' => array_values(array_diff($rec['backupDates'] ?? [], [$stamp]))] + $rec, []);
}

function stamp_param(string $stamp): string
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}(-[a-z]+)?$/', $stamp)) App::fail(422, 'Sauvegarde invalide.');
    return $stamp;
}

Flight::route('GET /api/donnees', function () {
    $code = App::code();
    App::owner();
    $fs = fs_store();
    $rec = $fs->get("restaurant:$code") ?: [];
    $years = $rec['haccpRetentionYears'] ?? null;
    Flight::json(['backups' => $rec['backupDates'] ?? [], 'lastBackupDate' => $rec['lastBackupDate'] ?? null, 'retentionYears' => $years,
        'expiredCount' => $years ? count(haccp_expired($fs->indexKeys($code), $code, (int) $years)) : 0]);
});

Flight::route('POST /api/donnees/sauvegarde', function () {
    $code = App::code();
    App::owner();
    $auto = !empty(App::body()['auto']);
    $rec = fs_store()->get("restaurant:$code") ?: [];
    // automatique : une par jour au plus, au premier passage du responsable (règle v1)
    if ($auto && ($rec['lastBackupDate'] ?? null) === Clock::today()) { Flight::json(['skipped' => true]); return; }
    Flight::json(['count' => backup_create($code, Clock::today()), 'stamp' => Clock::today()]);
});

Flight::route('POST /api/donnees/restauration', function () {
    $code = App::code();
    App::owner();
    $stamp = stamp_param((string) (App::body()['stamp'] ?? ''));
    $keys = backup_keys($code, $stamp);
    // filet : l'état actuel est sauvegardé avant d'être remplacé
    backup_create($code, Clock::today() . '-avant');
    $fs = fs_store();
    $docs = $fs->rawGetMany(array_map(fn($k) => "backup:$code:$stamp:$k", $keys));
    $restore = [];
    foreach ($docs as $k => $fields) $restore[substr($k, strlen("backup:$code:$stamp:"))] = $fields;
    $current = $fs->get("restaurant:$code") ?: [];
    $fs->rawWriteMany($restore);
    // la fiche restaurée ne doit pas effacer la liste des sauvegardes, dont celle faite juste avant
    $fs->mutate("restaurant:$code", fn($rec) => ['backupDates' => $current['backupDates'] ?? [], 'lastBackupDate' => $current['lastBackupDate'] ?? null] + $rec, []);
    Flight::json(['restored' => count($restore), 'safety' => Clock::today() . '-avant']);
});

Flight::route('DELETE /api/donnees/sauvegarde/@stamp', function (string $stamp) {
    $code = App::code();
    App::owner();
    backup_delete($code, stamp_param($stamp));
    Flight::json(['ok' => true]);
});

/** Export complet de toutes les données de l'établissement, en JSON lisible. */
Flight::route('GET /api/donnees/export', function () {
    $code = App::code();
    App::owner();
    $fs = fs_store();
    $data = [];
    foreach ($fs->rawGetMany([...$fs->indexKeys($code), "restaurant:$code"]) as $k => $fields) {
        $data[$k] = isset($fields['value']['stringValue']) ? json_decode($fields['value']['stringValue'], true) : null;
    }
    ksort($data);
    Flight::json(['etablissement' => $code, 'exporteLe' => Clock::iso(), 'donnees' => $data]);
});

Flight::route('PUT /api/donnees/conservation', function () {
    $code = App::code();
    App::owner();
    $y = App::body()['years'] ?? null;
    if ($y !== null && !in_array((int) $y, [1, 2, 3, 5], true)) App::fail(422, 'Choisis 1, 2, 3 ou 5 ans, ou une durée illimitée.');
    fs_store()->mutate("restaurant:$code", fn($rec) => ['haccpRetentionYears' => $y === null ? null : (int) $y] + $rec, []);
    Flight::json(['ok' => true]);
});

/** Purge manuelle et définitive des registres HACCP plus anciens que la durée choisie. */
Flight::route('POST /api/donnees/purge', function () {
    $code = App::code();
    App::owner();
    $fs = fs_store();
    $years = ($fs->get("restaurant:$code") ?: [])['haccpRetentionYears'] ?? null;
    if (!$years) App::fail(422, 'La conservation est illimitée : rien à supprimer.');
    $keys = haccp_expired($fs->indexKeys($code), $code, (int) $years);
    $fs->rawWriteMany(array_fill_keys($keys, null));
    $fs->unindex($code, $keys);
    Flight::json(['deleted' => count($keys)]);
});

// ---------- couleurs du restaurant (format v1 : reservation:{code}:theme, copie dans la fiche) ----------

Flight::route('PUT /api/reglages/couleurs', function () {
    $code = App::code();
    App::owner();
    $b = App::body();
    $hex = fn($v) => is_string($v) && preg_match('/^#[0-9a-fA-F]{6}$/', $v) ? strtoupper($v) : null;
    $theme = empty($b['reset']) ? ['primary' => $hex($b['primary'] ?? '') ?? App::fail(422, 'Couleur principale invalide.'), 'bg' => $hex($b['bg'] ?? '') ?? '#FFFFFF',
        'preset' => is_string($b['preset'] ?? null) ? mb_substr($b['preset'], 0, 40) : null, 'updatedAt' => Clock::iso()] : null;
    $s = App::store();
    $s->set("reservation:$code:theme", $theme);
    $s->mutate("restaurant:$code", function ($rec) use ($theme) {
        if ($theme) $rec['theme'] = $theme; else unset($rec['theme']);
        return $rec;
    }, []);
    Flight::json(['theme' => $theme]);
});
