<?php
use Rondo\{App, Clock, Finances, Haccp, Pointage, Team};

// Pourboires (format v1 : config:{code}:tipDistributions), export pour la comptable, tendances.

function fin_dates(array $b): array
{
    $from = (string) ($b['startDate'] ?? '');
    $to = (string) ($b['endDate'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) || $to < $from) App::fail(422, 'Période invalide.');
    if ((new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days > 62) App::fail(422, 'Deux mois au plus par répartition.');
    return [$from, $to];
}

/** Calcul (sans enregistrer) : minutes de chacun et répartition, recalculées côté serveur. */
function tip_compute(array $b): array
{
    $code = App::code();
    [$from, $to] = fin_dates($b);
    $total = (float) ($b['totalAmount'] ?? 0);
    if ($total <= 0 || $total > 100000) App::fail(422, 'Indique le montant collecté.');
    $team = Team::all(App::store(), $code);
    $minutes = Finances::workedByName(App::store(), $code, $team, $from, $to);
    $names = array_values(array_intersect(array_keys($minutes), (array) ($b['names'] ?? [])));
    return ['startDate' => $from, 'endDate' => $to, 'totalAmount' => round($total, 2), 'minutes' => $minutes,
        'suggested' => array_values(array_map(fn($m) => $m['name'], array_filter($team, fn($m) => array_intersect(['salle', 'bar'], $m['postes'])))),
        'distribution' => Finances::tipSplit(array_intersect_key($minutes, array_flip($names)), $total)];
}

Flight::route('POST /api/pourboires/calcul', function () {
    App::owner();
    Flight::json(tip_compute(App::body()));
});

Flight::route('POST /api/pourboires', function () {
    $code = App::code();
    $p = App::owner();
    $c = tip_compute(App::body());
    if (!$c['distribution']) App::fail(422, 'Personne de sélectionné n’a pointé sur la période.');
    $dist = ['id' => App::id('tip'), 'startDate' => $c['startDate'], 'endDate' => $c['endDate'], 'totalAmount' => $c['totalAmount'],
        'distribution' => $c['distribution'], 'createdAt' => Clock::iso(), 'createdBy' => $p['name']];
    App::store()->mutate("config:$code:tipDistributions", fn($l) => [...$l, $dist], []);
    Flight::json(['distribution' => $dist], 201);
});

/** Historique pour le responsable, ses propres parts pour un salarié. */
Flight::route('GET /api/pourboires', function () {
    $code = App::code();
    $p = App::person();
    $list = App::store()->get("config:$code:tipDistributions") ?: [];
    usort($list, fn($a, $b) => strcmp($b['endDate'], $a['endDate']));
    if (!$p['owner']) {
        $list = array_values(array_filter(array_map(function ($d) use ($p) {
            $mine = current(array_filter($d['distribution'], fn($x) => $x['employeeName'] === $p['name']));
            return $mine ? ['id' => $d['id'], 'startDate' => $d['startDate'], 'endDate' => $d['endDate'], 'mine' => $mine] : null;
        }, $list)));
    }
    Flight::json(['owner' => $p['owner'], 'distributions' => $list]);
});

/** Récapitulatif mensuel pour la comptable : heures, incidents, absences. */
Flight::route('GET /api/export-comptable', function () {
    $code = App::code();
    App::owner();
    $month = (string) (Flight::request()->query['mois'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}$/', $month)) $month = Clock::now()->modify('first day of last month')->format('Y-m');
    $s = App::store();
    $team = Team::all($s, $code);
    $last = (new DateTimeImmutable("$month-01"))->modify('last day of this month')->format('Y-m-d');
    $minutes = Finances::workedByName($s, $code, $team, "$month-01", $last);
    $incidents = $s->get("config:$code:incidents") ?: [];
    $abs = $s->get("config:$code:absences") ?: [];
    $unjust = $s->get("config:$code:unexcusedAbsences") ?: [];
    $rows = [];
    foreach ($team as $m) {
        $n = $m['name'];
        $absDays = fn($l) => array_sum(array_map(fn($a) => $a['employeeName'] === $n ? Finances::daysInMonth($a['startDate'], $a['endDate'], $month) : 0, $l));
        $rows[] = [
            'name' => $n, 'contract' => $m['contractType'] ?? '', 'weeklyHours' => $m['weeklyHours'] ?? null, 'workedMin' => $minutes[$n] ?? 0,
            'incidents' => array_values(array_map(fn($i) => ['date' => $i['date'], 'endDate' => $i['endDate'] ?? '', 'reason' => $i['reasonCategory'] ?? ''],
                array_filter($incidents, fn($i) => $i['employeeName'] === $n && Finances::daysInMonth($i['date'], ($i['endDate'] ?? '') ?: $i['date'], $month) > 0))),
            'justifiedDays' => $absDays($abs), 'unjustifiedDays' => $absDays($unjust),
        ];
    }
    Flight::json(['month' => $month, 'rows' => $rows]);
});

/** Tendances : conformité des températures (6 mois), tâches faites (14 jours), absences (6 mois). */
Flight::route('GET /api/tendances', function () {
    $code = App::code();
    App::owner();
    $s = App::store();
    $now = Clock::now();
    $months = array_map(fn($i) => $now->modify("first day of -$i month")->format('Y-m'), range(5, 0));
    $temps = $absence = [];
    $abs = [...($s->get("config:$code:absences") ?: []), ...($s->get("config:$code:unexcusedAbsences") ?: [])];
    foreach ($months as $m) {
        $all = [];
        foreach (array_keys(Haccp::SPACES) as $sp) array_push($all, ...($s->get("log:$code:$sp:temp:$m") ?: []));
        $temps[] = ['month' => $m, 'count' => count($all), 'ok' => count(array_filter($all, fn($e) => !empty($e['ok'])))];
        $absence[] = ['month' => $m, 'days' => array_sum(array_map(fn($a) => Finances::daysInMonth($a['startDate'], $a['endDate'], $m), $abs))];
    }
    $tasks = [];
    for ($i = 13; $i >= 0; $i--) {
        $d = $now->modify("-$i days")->format('Y-m-d');
        $done = $total = 0;
        foreach (array_keys(Haccp::SPACES) as $sp) {
            $total += count(Haccp::tasks($s, $code, $sp));
            $done += count(array_filter((array) ($s->get("log:$code:$sp:tasks:$d") ?: []), fn($t) => !empty($t['done'])));
        }
        $tasks[] = ['date' => $d, 'done' => $done, 'total' => $total];
    }
    Flight::json(['temps' => $temps, 'tasks' => $tasks, 'absence' => $absence]);
});
