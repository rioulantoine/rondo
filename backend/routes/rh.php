<?php
use Rondo\{App, Clock, Team};

// Ressources humaines, formats v1 : incidents (renvois, mises à pied), absences justifiées, absences non justifiées.
// Écriture : permission « incidents » ou « absences » (ou responsable). Chaque salarié lit ses propres fiches.

const RH_LISTS = ['incidents' => 'incidents', 'absences' => 'absences', 'non-justifiees' => 'unexcusedAbsences'];
const INCIDENT_REASONS = ['Tenue non conforme', 'Retard répété', 'Comportement', 'Autre'];
const ABSENCE_CATEGORIES = ['Maladie', 'Congé exceptionnel', 'Autre'];

function rh_can(string $list): array
{
    return App::can($list === 'incidents' ? 'incidents' : 'absences');
}

function rh_signature(mixed $s, string $who): string
{
    if (!is_string($s) || !str_starts_with($s, 'data:image/png;base64,') || strlen($s) > 80000) App::fail(422, "Signature $who manquante.");
    return $s;
}

function rh_date(mixed $d, string $what): string
{
    if (!is_string($d) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) App::fail(422, "Indique $what.");
    return $d;
}

/** Fiches lisibles par la personne connectée : tout pour qui gère, les siennes pour les autres. */
Flight::route('GET /api/rh', function () {
    $code = App::code();
    $p = App::person();
    $s = App::store();
    $manage = ['incidents' => $p['owner'] || in_array('incidents', $p['perms'], true), 'absences' => $p['owner'] || in_array('absences', $p['perms'], true)];
    $out = [];
    foreach (RH_LISTS as $k => $key) {
        $list = $s->get("config:$code:$key") ?: [];
        $mine = !$manage[$k === 'incidents' ? 'incidents' : 'absences'];
        $out[$k] = array_values(array_filter($list, fn($r) => !$mine || ($r['employeeName'] ?? null) === $p['name']));
    }
    Flight::json($out + [
        'manage' => $manage,
        'team' => $manage['incidents'] || $manage['absences'] ? array_column(Team::all($s, $code), 'name') : [],
        'reasons' => INCIDENT_REASONS, 'categories' => ABSENCE_CATEGORIES,
    ]);
});

/** Le salarié a consulté ses fiches (point rouge de la v1). */
Flight::route('POST /api/rh/vu', function () {
    $code = App::code();
    $p = App::person();
    foreach (RH_LISTS as $key) {
        App::store()->mutate("config:$code:$key", fn($l) => array_map(fn($r) => ($r['employeeName'] ?? null) === $p['name'] && empty($r['employeeViewedAt']) ? $r + ['employeeViewedAt' => Clock::iso()] : $r, $l), []);
    }
    Flight::json(['ok' => true]);
});

Flight::route('POST /api/rh/@list', function (string $list) {
    if (!isset(RH_LISTS[$list])) App::fail(404, 'Registre inconnu.');
    $code = App::code();
    $p = rh_can($list);
    $b = App::body();
    $s = App::store();
    $name = (string) ($b['employeeName'] ?? '');
    if (!in_array($name, array_column(Team::all($s, $code), 'name'), true)) App::fail(422, 'Choisis un employé.');
    $details = mb_substr(trim((string) ($b['details'] ?? '')), 0, 1000);
    $base = ['employeeName' => $name, 'details' => $details, 'createdAt' => Clock::iso(), 'createdBy' => $p['name'],
        'responsableSignature' => rh_signature($b['responsableSignature'] ?? null, 'du responsable'), 'responsableSignedAt' => Clock::iso()];

    if ($list === 'incidents') {
        $date = rh_date($b['date'] ?? null, 'la date');
        $end = ($b['endDate'] ?? '') === '' ? '' : rh_date($b['endDate'], 'la date de fin');
        if ($end !== '' && $end < $date) App::fail(422, 'La date de fin ne peut pas précéder la date du renvoi.');
        if (!in_array($b['reasonCategory'] ?? '', INCIDENT_REASONS, true)) App::fail(422, 'Choisis un motif.');
        if ($details === '') App::fail(422, 'Décris ce qui s’est passé.');
        $rec = ['id' => App::id('inc'), 'date' => $date, 'time' => preg_match('/^\d{2}:\d{2}$/', (string) ($b['time'] ?? '')) ? $b['time'] : '',
            'reasonCategory' => $b['reasonCategory'], 'endDate' => $end, 'endTime' => '',
            'employeeSignature' => rh_signature($b['employeeSignature'] ?? null, 'de l’employé'), 'employeeSignedAt' => Clock::iso()] + $base;
    } else {
        $start = rh_date($b['startDate'] ?? null, 'le début');
        $end = rh_date($b['endDate'] ?? null, 'la fin');
        if ($end < $start) App::fail(422, 'La date de fin ne peut pas précéder le début.');
        if ($list === 'non-justifiees') {
            if ($details === '') App::fail(422, 'Décris les circonstances.');
            $rec = ['id' => App::id('uabs'), 'startDate' => $start, 'endDate' => $end, 'category' => 'Absence non justifiée'] + $base;
        } else {
            if (!in_array($b['category'] ?? '', ABSENCE_CATEGORIES, true)) App::fail(422, 'Choisis un motif.');
            $rec = ['id' => App::id('abs'), 'startDate' => $start, 'endDate' => $end, 'category' => $b['category'], 'hasJustificatif' => false] + $base;
            $file = $b['justificatif'] ?? null;
            if ($file) {
                $data = (string) ($file['dataUrl'] ?? '');
                if (!preg_match('#^data:(image/(jpeg|png|webp)|application/pdf);base64,#', $data) || strlen($data) > 900000) App::fail(422, 'Justificatif illisible ou trop lourd (PDF ou photo, 650 Ko au plus).');
                $meta = ['fileName' => mb_substr((string) ($file['fileName'] ?? 'justificatif'), 0, 120), 'mimeType' => explode(';', substr($data, 5))[0], 'uploadedAt' => Clock::iso()];
                $s->set("config:$code:absenceJustificatif:{$rec['id']}", $meta + ['dataUrl' => $data]);
                $rec['hasJustificatif'] = true;
                $rec['justificatifMeta'] = $meta;
            }
        }
    }
    $s->mutate("config:$code:" . RH_LISTS[$list], fn($l) => [...$l, $rec], []);
    Flight::json(['record' => $rec], 201);
});

Flight::route('GET /api/rh/justificatif/@id', function (string $id) {
    $code = App::code();
    $p = App::person();
    $s = App::store();
    $abs = current(array_filter($s->get("config:$code:absences") ?: [], fn($a) => $a['id'] === $id));
    if (!$abs) App::fail(404, 'Absence introuvable.');
    if ($abs['employeeName'] !== $p['name']) App::can('absences');
    Flight::json($s->get("config:$code:absenceJustificatif:$id") ?: App::fail(404, 'Pas de justificatif.'));
});
