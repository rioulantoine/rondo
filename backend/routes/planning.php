<?php
use Rondo\{App, Clock, Planning, Team};

// Planning d'équipe. Écriture : responsable ou permission « planning ». Lecture employé : ses créneaux publiés.

function planning_editor(): bool
{
    $p = App::person();
    return $p['owner'] || in_array('planning', $p['perms'], true);
}

function planning_week_param(): string
{
    $w = (string) (Flight::request()->query['semaine'] ?? '');
    return Planning::weekStart(preg_match('/^\d{4}-\d{2}-\d{2}$/', $w) ? $w : Clock::today());
}

/** Valide et normalise un créneau envoyé par le navigateur. */
function planning_shift(array $b, string $code): array
{
    $staff = trim((string) ($b['staff'] ?? ''));
    $names = array_column(Team::all(App::store(), $code), 'name');
    if (!in_array($staff, $names, true)) App::fail(422, 'Choisis une personne de l\'équipe.');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($b['date'] ?? ''))) App::fail(422, 'Date invalide.');
    foreach (['start', 'end'] as $k) if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) ($b[$k] ?? ''))) App::fail(422, 'Indique les heures de début et de fin.');
    if ($b['start'] === $b['end']) App::fail(422, 'Le début et la fin sont identiques.');
    return [
        'staff' => $staff, 'date' => $b['date'], 'start' => $b['start'], 'end' => $b['end'],
        'space' => in_array($b['space'] ?? '', ['cuisine', 'salle', 'bar'], true) ? $b['space'] : '',
        'note' => mb_substr(trim((string) ($b['note'] ?? '')), 0, 200),
    ];
}

Flight::route('GET /api/planning', function () {
    $code = App::code();
    $p = App::person();
    $s = App::store();
    $week = planning_week_param();
    $shifts = Planning::week($s, $code, $week);
    $record = $s->get("config:$code:planningPublish") ?: [];
    $status = Planning::publishStatus($record, $week, $shifts);
    if (planning_editor()) {
        Flight::json([
            'editor' => true, 'week' => $week, 'days' => Planning::days($week), 'shifts' => $shifts, 'status' => $status,
            'team' => array_map(fn($m) => ['id' => $m['id'], 'name' => $m['name'], 'postes' => $m['postes'], 'weeklyHours' => $m['weeklyHours'] ?? null], Team::all($s, $code)),
            'alerts' => Planning::legalAlerts($shifts),
        ]);
        return;
    }
    Flight::json([
        'editor' => false, 'week' => $week, 'days' => Planning::days($week), 'status' => ['published' => $status['published']],
        'shifts' => $status['published'] ? array_values(array_filter($shifts, fn($sh) => $sh['staff'] === $p['name'])) : [],
    ]);
});

Flight::route('POST /api/planning/creneaux', function () {
    $code = App::code();
    if (!planning_editor()) App::fail(403, 'Réservé à qui gère le planning.');
    $sh = ['id' => App::id()] + planning_shift(App::body(), $code);
    App::store()->mutate(Planning::key($code, substr($sh['date'], 0, 7)), fn($l) => [...$l, $sh], []);
    Flight::json(['shift' => $sh], 201);
});

Flight::route('PUT /api/planning/creneaux/@id', function (string $id) {
    $code = App::code();
    if (!planning_editor()) App::fail(403, 'Réservé à qui gère le planning.');
    $b = App::body();
    $from = (string) ($b['fromDate'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) App::fail(422, 'Date d\'origine manquante.');
    $sh = ['id' => $id] + planning_shift($b, $code);
    $s = App::store();
    $found = false;
    $sameMonth = substr($from, 0, 7) === substr($sh['date'], 0, 7);
    $s->mutate(Planning::key($code, substr($from, 0, 7)), function ($l) use ($id, $sh, $sameMonth, &$found) {
        $out = [];
        foreach ($l as $x) {
            if ($x['id'] !== $id) { $out[] = $x; continue; }
            $found = true;
            if ($sameMonth) $out[] = $sh;
        }
        return $out;
    }, []);
    if (!$found) App::fail(404, 'Créneau introuvable.');
    if (!$sameMonth) $s->mutate(Planning::key($code, substr($sh['date'], 0, 7)), fn($l) => [...$l, $sh], []);
    Flight::json(['shift' => $sh]);
});

Flight::route('DELETE /api/planning/creneaux/@id', function (string $id) {
    $code = App::code();
    if (!planning_editor()) App::fail(403, 'Réservé à qui gère le planning.');
    $date = (string) (Flight::request()->query['date'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) App::fail(422, 'Date manquante.');
    App::store()->mutate(Planning::key($code, substr($date, 0, 7)), fn($l) => array_values(array_filter($l, fn($x) => $x['id'] !== $id)), []);
    Flight::json(['ok' => true]);
});

Flight::route('POST /api/planning/publication', function () {
    $code = App::code();
    $p = App::person();
    if (!planning_editor()) App::fail(403, 'Réservé à qui gère le planning.');
    $week = planning_week_param();
    $s = App::store();
    $snapshot = Planning::snapshot(Planning::week($s, $code, $week));
    $s->mutate("config:$code:planningPublish", function ($rec) use ($week, $snapshot, $p) {
        $rec = (array) $rec;
        $rec[$week] = ['publishedAt' => Clock::iso(), 'publishedBy' => $p['name'], 'snapshot' => $snapshot ?: (object) []];
        return $rec;
    }, []);
    // shortcut: les notices « ton planning a changé » (planningNotices v1) ne sont pas encore envoyées
    Flight::json(['status' => ['published' => true, 'upToDate' => true, 'publishedAt' => Clock::iso(), 'publishedBy' => $p['name']]]);
});

// ---------- modèle de semaine et génération (format v1) ----------

Flight::route('GET /api/planning/modele', function () {
    $code = App::code();
    if (!planning_editor()) App::fail(403, 'Réservé à qui gère le planning.');
    Flight::json(['template' => Planning::template(App::store(), $code), 'spaces' => Planning::TEMPLATE_SPACES, 'periods' => Planning::TEMPLATE_PERIODS]);
});

Flight::route('PUT /api/planning/modele', function () {
    $code = App::code();
    if (!planning_editor()) App::fail(403, 'Réservé à qui gère le planning.');
    $in = (array) (App::body()['template'] ?? []);
    $hm = fn($v) => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $v) ? $v : null;
    $tpl = [];
    for ($i = 0; $i < 7; $i++) {
        $d = (array) ($in[$i] ?? []);
        $tpl[$i] = ['closed' => !empty($d['closed'])];
        foreach (array_keys(Planning::TEMPLATE_SPACES) as $sk) foreach (array_keys(Planning::TEMPLATE_PERIODS) as $pk) {
            $c = (array) ($d[$sk][$pk] ?? []);
            $start = $hm($c['start'] ?? null); $end = $hm($c['end'] ?? null);
            if (!$start || !$end) App::fail(422, 'Chaque créneau du modèle a une heure de début et de fin.');
            $tpl[$i][$sk][$pk] = ['start' => $start, 'end' => $end, 'count' => max(0, min(20, (int) ($c['count'] ?? 0)))];
        }
    }
    App::store()->set("config:$code:planning:template", $tpl);
    Flight::json(['template' => $tpl]);
});

Flight::route('POST /api/planning/generation', function () {
    $code = App::code();
    if (!planning_editor()) App::fail(403, 'Réservé à qui gère le planning.');
    $week = planning_week_param();
    $s = App::store();
    $r = Planning::generate(Planning::template($s, $code), $week, Team::all($s, $code));
    $days = Planning::days($week);
    // la semaine est remplacée : les créneaux existants de ces 7 jours laissent la place aux créneaux générés
    foreach (array_unique([substr($days[0], 0, 7), substr($days[6], 0, 7)]) as $m) {
        $s->mutate(Planning::key($code, $m), fn($l) => [
            ...array_values(array_filter($l, fn($x) => !in_array($x['date'] ?? '', $days, true))),
            ...array_values(array_filter($r['shifts'], fn($x) => substr($x['date'], 0, 7) === $m)),
        ], []);
    }
    Flight::json(['count' => count($r['shifts']), 'warnings' => $r['warnings']]);
});

// ---------- échanges de créneaux (format v1 : config:{code}:shiftSwaps) ----------

function swaps_validator(): bool
{
    $p = App::person();
    return $p['owner'] || in_array('validateSwaps', $p['perms'], true);
}

/** Créneaux publiés à venir d'une personne (sur deux mois). */
function swaps_upcoming(Rondo\Store $s, string $code, string $name): array
{
    $from = Clock::today();
    return Planning::myShifts($s, $code, $name, $from, Clock::now()->modify('+40 days')->format('Y-m-d'));
}

Flight::route('GET /api/echanges', function () {
    $code = App::code();
    $p = App::person();
    $s = App::store();
    $all = $s->get("config:$code:shiftSwaps") ?: [];
    $validator = swaps_validator();
    $colleagues = [];
    if (!$p['owner']) foreach (Team::all($s, $code) as $m) if ($m['name'] !== $p['name']) $colleagues[] = ['name' => $m['name'], 'shifts' => swaps_upcoming($s, $code, $m['name'])];
    Flight::json([
        'me' => $p['name'], 'validator' => $validator,
        'mine' => $p['owner'] ? [] : swaps_upcoming($s, $code, $p['name']),
        'colleagues' => $colleagues,
        'swaps' => array_values(array_filter($all, fn($x) => $validator || $x['requesterName'] === $p['name'] || $x['targetName'] === $p['name'])),
    ]);
});

Flight::route('POST /api/echanges', function () {
    $code = App::code();
    $p = App::person();
    if ($p['owner']) App::fail(403, 'Le responsable modifie directement le planning.');
    $b = App::body();
    $s = App::store();
    $mine = current(array_filter(swaps_upcoming($s, $code, $p['name']), fn($x) => $x['id'] === ($b['requesterShiftId'] ?? null)));
    if (!$mine) App::fail(422, 'Choisis un de tes créneaux à venir.');
    $target = (string) ($b['targetName'] ?? '');
    if ($target === $p['name'] || !in_array($target, array_column(Team::all($s, $code), 'name'), true)) App::fail(422, 'Choisis un collègue.');
    $theirs = ($b['targetShiftId'] ?? '') ? current(array_filter(swaps_upcoming($s, $code, $target), fn($x) => $x['id'] === $b['targetShiftId'])) : null;
    if (($b['targetShiftId'] ?? '') && !$theirs) App::fail(422, 'Ce créneau du collègue n’est plus disponible.');
    $swap = ['id' => App::id('swap'), 'requesterName' => $p['name'], 'requesterShiftId' => $mine['id'], 'requesterDate' => $mine['date'], 'requesterStart' => $mine['start'], 'requesterEnd' => $mine['end'],
        'targetName' => $target, 'targetShiftId' => $theirs['id'] ?? null, 'targetDate' => $theirs['date'] ?? null, 'targetStart' => $theirs['start'] ?? null, 'targetEnd' => $theirs['end'] ?? null,
        'status' => 'pending_target', 'createdAt' => Clock::iso()];
    $s->mutate("config:$code:shiftSwaps", fn($l) => [...$l, $swap], []);
    Flight::json(['swap' => $swap], 201);
});

/** Étape 2 (le collègue répond) et étape 3 (un responsable valide), puis échange dans le planning. */
Flight::route('POST /api/echanges/@id/@step', function (string $id, string $step) {
    $code = App::code();
    $p = App::person();
    $s = App::store();
    $yes = !empty(App::body()['accept']);
    $done = null;
    $s->mutate("config:$code:shiftSwaps", function ($l) use ($id, $step, $yes, $p, &$done) {
        foreach ($l as &$x) {
            if ($x['id'] !== $id) continue;
            if ($step === 'reponse' && $x['status'] === 'pending_target' && $x['targetName'] === $p['name']) {
                $x['status'] = $yes ? 'pending_validation' : 'declined_by_target';
                $x['targetRespondedAt'] = Clock::iso();
                $done = $x;
            } elseif ($step === 'validation' && $x['status'] === 'pending_validation' && swaps_validator()) {
                $x['status'] = $yes ? 'approved' : 'rejected';
                $x['validatedAt'] = Clock::iso();
                $x['validatedBy'] = $p['name'];
                if ($p['owner']) $x['ownerAckAt'] = Clock::iso();
                $done = $x;
            }
        }
        return $l;
    }, []);
    if (!$done) App::fail(409, 'Cet échange n’attend pas ta réponse.');
    if ($done['status'] === 'approved') {
        foreach ([[$done['requesterDate'], $done['requesterShiftId'], $done['targetName']], [$done['targetDate'], $done['targetShiftId'], $done['requesterName']]] as [$date, $sid, $to]) {
            if (!$sid) continue;
            $s->mutate(Planning::key($code, substr($date, 0, 7)), fn($l) => array_map(fn($sh) => $sh['id'] === $sid ? ['staff' => $to] + $sh : $sh, $l), []);
        }
    }
    Flight::json(['swap' => $done]);
});
