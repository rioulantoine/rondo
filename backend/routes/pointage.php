<?php
use Rondo\{App, Clock, Planning, Pointage, Team};

// Badgeuse. L'heure retenue est celle du serveur ; le PIN est vérifié à chaque badgeage.

const KIOSK_COOKIE = 'rondo_kiosk';

/** Appareil déclaré « tablette du restaurant » par le responsable (cookie vérifié côté serveur). */
function is_kiosk(string $code): bool
{
    $token = $_COOKIE[KIOSK_COOKIE] ?? '';
    if ($token === '') return false;
    $hash = hash('sha256', $token);
    foreach (App::store()->get("config:$code:kioskDevices", []) ?: [] as $d) if (hash_equals($d['hash'], $hash)) return true;
    return false;
}

Flight::route('GET /api/pointage', function () {
    $code = App::code();
    App::person();
    $s = App::store();
    $events = $s->get(Pointage::key($code, Clock::month()), []) ?: [];
    $members = array_map(function ($m) use ($events) {
        $day = Pointage::dayEvents($events, $m['id'], Clock::today());
        $arrival = current(array_filter($day, fn($e) => $e['type'] === 'arrivee'));
        return ['id' => $m['id'], 'name' => $m['name'], 'photo' => $m['photoThumb'] ?? null, 'forfaitJour' => !empty($m['forfaitJour']),
            'status' => Pointage::status($day), 'since' => $day ? end($day)['ts'] : null, 'arrivedAt' => $arrival['ts'] ?? null];
    }, Team::all($s, $code));
    $settings = $s->get("config:$code:pointageSettings") ?: ['pauseEnabled' => false];
    Flight::json(['kiosk' => is_kiosk($code), 'pauseEnabled' => !empty($settings['pauseEnabled']), 'members' => $members, 'serverTime' => Clock::iso()]);
});

Flight::route('POST /api/pointage', function () {
    $code = App::code();
    App::person();
    $b = App::body();
    $s = App::store();
    $memberId = (string) ($b['memberId'] ?? '');
    $member = Team::find($s, $code, $memberId);
    if (!$member) App::fail(404, 'Personne introuvable.');

    $kiosk = is_kiosk($code);
    if (!$kiosk && empty($member['canBadgeFromPersonalDevice'])) {
        App::fail(403, 'Le pointage se fait sur la tablette du restaurant. Le responsable peut t\'autoriser à pointer depuis ton téléphone.');
    }
    $r = Team::verifyPin($s, $code, $memberId, (string) ($b['pin'] ?? ''));
    if (!empty($r['locked'])) App::fail(423, 'Trop d\'essais. Réessaie dans quelques minutes.');
    if (!$r['ok']) Flight::jsonHalt(['error' => 'Code incorrect.', 'code' => 'pin'], 401);

    $settings = $s->get("config:$code:pointageSettings") ?: [];
    $type = (string) ($b['type'] ?? '');
    if (in_array($type, ['pause', 'pause_debut', 'pause_fin'], true) && empty($settings['pauseEnabled'])) App::fail(422, 'Le pointage des pauses est désactivé.');
    $signature = (string) ($b['signature'] ?? '');
    if ($signature !== '' && (!str_starts_with($signature, 'data:image/') || strlen($signature) > 60000)) App::fail(422, 'Signature illisible, recommence.');

    $rec = $s->get("restaurant:$code") ?: [];
    // badgeage fait hors connexion : l'heure de l'appareil est retenue si elle date de moins de 12 h
    $at = null;
    if (!empty($b['clientTs'])) {
        try { $at = (new DateTimeImmutable((string) $b['clientTs']))->setTimezone(new DateTimeZone('Europe/Paris')); } catch (Exception) { App::fail(422, 'Heure de badgeage illisible.'); }
        $age = Clock::now()->getTimestamp() - $at->getTimestamp();
        if ($age < -120 || $age > 12 * 3600) App::fail(422, 'Ce badgeage hors connexion est trop ancien, demande au responsable de le saisir.');
    }
    $month = ($at ?? Clock::now())->format('Y-m');
    $shifts = $s->get("log:$code:planning:$month", []) ?: [];
    $error = null;
    $event = null;
    // contrôle et ajout dans la même écriture protégée : deux badgeages simultanés ne se perdent pas
    $s->mutate(Pointage::key($code, $month), function ($events) use ($member, $type, $shifts, $b, $rec, $signature, $at, &$error, &$event) {
        $e = Pointage::build($events, $member, $type, $shifts, [
            'justification' => $b['justification'] ?? '', 'lat' => $b['lat'] ?? null, 'lng' => $b['lng'] ?? null,
            'restaurantLocation' => $rec['location'] ?? null, 'signature' => $signature,
        ] + ($at ? ['at' => $at] : []));
        if (isset($e['error'])) { $error = $e; return $events; }
        $event = $e;
        return [...$events, $e];
    }, []);
    if ($error) Flight::jsonHalt(['error' => $error['message'], 'code' => $error['error']], 422);
    unset($event['signature']);
    Flight::json(['event' => $event, 'label' => Pointage::TYPES[$event['type']]], 201);
});

Flight::route('POST /api/pointage/tablette', function () {
    $code = App::code();
    App::owner();
    $token = bin2hex(random_bytes(32));
    App::store()->mutate("config:$code:kioskDevices", fn($l) => [...$l, ['hash' => hash('sha256', $token), 'createdAt' => Clock::iso()]], []);
    setcookie(KIOSK_COOKIE, $token, ['expires' => time() + 400 * 86400, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
    Flight::json(['kiosk' => true]);
});

Flight::route('DELETE /api/pointage/tablette', function () {
    App::code();
    setcookie(KIOSK_COOKIE, '', ['expires' => 1, 'path' => '/']);
    Flight::json(['kiosk' => false]);
});


// ---------- feuilles d'heures (format v1 : pointageSignatures:week-{lundi}, archivedTimesheets) ----------

function sheet_week(): string
{
    $w = (string) (Flight::request()->query['semaine'] ?? App::body()['semaine'] ?? '');
    return Planning::weekStart(preg_match('/^\d{4}-\d{2}-\d{2}$/', $w) ? $w : Clock::today());
}

/** Récapitulatif d'une semaine pour une ou toutes les personnes. */
function sheet_summary(Rondo\Store $s, string $code, string $week, ?string $only = null): array
{
    $days = Planning::days($week);
    $events = [];
    foreach (array_unique([substr($days[0], 0, 7), substr($days[6], 0, 7)]) as $m) array_push($events, ...($s->get(Pointage::key($code, $m)) ?: []));
    $sigs = $s->get("config:$code:pointageSignatures:week-$week") ?: [];
    $out = [];
    foreach (Team::all($s, $code) as $m) {
        if ($only !== null && $m['name'] !== $only) continue;
        $rows = [];
        $total = 0;
        foreach ($days as $d) {
            $de = Pointage::dayEvents($events, $m['id'], $d);
            if (!$de) continue;
            $sum = Pointage::daySummary($de);
            $total += $sum['workedMin'];
            $rows[] = ['date' => $d, 'events' => array_map(fn($e) => array_intersect_key($e, array_flip(['id', 'type', 'ts', 'offline', 'offSchedule', 'originalTs', 'correctedBy', 'distanceMeters'])), $de)] + $sum;
        }
        $sig = $sigs[$m['name']] ?? [];
        $out[] = ['id' => $m['id'], 'name' => $m['name'], 'photo' => $m['photoThumb'] ?? null, 'weeklyHours' => $m['weeklyHours'] ?? null, 'days' => $rows, 'totalMin' => $total,
            'signature' => array_intersect_key($sig, array_flip(['requestedAt', 'signedAt', 'dataUrl', 'responsableSignedAt', 'responsableDataUrl', 'responsableSignedBy']))];
    }
    return $out;
}

function week_label(string $week): string
{
    $end = (new DateTimeImmutable($week))->modify('+6 days');
    return 'Semaine du ' . (new DateTimeImmutable($week))->format('d/m') . ' au ' . $end->format('d/m/Y');
}

Flight::route('GET /api/feuilles', function () {
    $code = App::code();
    App::owner();
    $week = sheet_week();
    Flight::json(['week' => $week, 'label' => week_label($week), 'people' => sheet_summary(App::store(), $code, $week)]);
});

/** Correction de l'heure d'un pointage par le responsable ; l'heure d'origine est conservée. */
Flight::route('PATCH /api/pointage/@id', function (string $id) {
    $code = App::code();
    $p = App::owner();
    $b = App::body();
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) ($b['time'] ?? '')) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($b['date'] ?? ''))) App::fail(422, 'Heure invalide.');
    $ts = Clock::iso(new DateTimeImmutable("{$b['date']} {$b['time']}", new DateTimeZone('Europe/Paris')));
    $found = false;
    App::store()->mutate(Pointage::key($code, substr($b['date'], 0, 7)), function ($l) use ($id, $ts, $p, &$found) {
        foreach ($l as &$e) if ($e['id'] === $id) { $e['originalTs'] ??= $e['ts']; $e['ts'] = $ts; $e['correctedAt'] = Clock::iso(); $e['correctedBy'] = $p['name']; $found = true; }
        return $l;
    }, []);
    if (!$found) App::fail(404, 'Pointage introuvable.');
    Flight::json(['ok' => true]);
});

Flight::route('POST /api/feuilles/demande', function () {
    $code = App::code();
    App::owner();
    $week = sheet_week();
    $name = (string) (App::body()['name'] ?? '');
    $s = App::store();
    if (!in_array($name, array_column(Team::all($s, $code), 'name'), true)) App::fail(422, 'Personne introuvable.');
    $label = week_label($week);
    $s->mutate("config:$code:pointageSignatures:week-$week", function ($all) use ($name, $label) {
        $all = (array) $all;
        $all[$name] = ['requestedAt' => Clock::iso(), 'periodLabel' => $label] + ($all[$name] ?? []);
        return $all;
    }, []);
    $s->mutate(Team::key($code), fn($team) => array_map(fn($m) => ($m['name'] ?? '') === $name ? ['pendingSignatureRequest' => ['periodKey' => "week-$week", 'periodLabel' => $label, 'weekStart' => $week]] + $m : $m, $team), []);
    Flight::json(['ok' => true]);
});

/** La feuille que le salarié connecté doit signer, s'il y en a une. */
Flight::route('GET /api/feuilles/moi', function () {
    $code = App::code();
    $p = App::person();
    $m = Team::find(App::store(), $code, $p['id']);
    $req = $m['pendingSignatureRequest'] ?? null;
    if (!$req) { Flight::json(['pending' => null]); return; }
    $week = $req['weekStart'];
    Flight::json(['pending' => $req, 'week' => $week, 'label' => week_label($week), 'me' => sheet_summary(App::store(), $code, $week, $p['name'])[0] ?? null]);
});

Flight::route('POST /api/feuilles/signature', function () {
    $code = App::code();
    $p = App::person();
    $s = App::store();
    $m = Team::find($s, $code, $p['id']);
    $req = $m['pendingSignatureRequest'] ?? App::fail(409, 'Aucune feuille à signer.');
    $sig = (string) (App::body()['signature'] ?? '');
    if (!str_starts_with($sig, 'data:image/png;base64,') || strlen($sig) > 80000) App::fail(422, 'Signe pour valider ta feuille.');
    $week = $req['weekStart'];
    $sum = sheet_summary($s, $code, $week, $p['name'])[0];
    $s->mutate("config:$code:pointageSignatures:week-$week", function ($all) use ($p, $sig) {
        $all = (array) $all;
        $all[$p['name']] = ['dataUrl' => $sig, 'signedAt' => Clock::iso(), 'signedBy' => $p['name']] + ($all[$p['name']] ?? []);
        return $all;
    }, []);
    $s->mutate(Team::key($code), fn($team) => array_map(fn($x) => ($x['id'] ?? '') === $p['id'] ? ['pendingSignatureRequest' => null, 'signedPendingAck' => ['periodKey' => "week-$week", 'periodLabel' => $req['periodLabel'], 'signedAt' => Clock::iso()]] + $x : $x, $team), []);
    $s->mutate("config:$code:archivedTimesheets", fn($l) => [...$l, [
        'id' => App::id('arch'), 'employeeName' => $p['name'], 'periodKey' => "week-$week", 'periodLabel' => $req['periodLabel'],
        'signedAt' => Clock::iso(), 'signedBy' => $p['name'], 'totalMinutes' => $sum['totalMin'],
        'days' => array_map(fn($d) => ['date' => $d['date'], 'workedMin' => $d['workedMin'], 'first' => $d['first'], 'last' => $d['last']], $sum['days']),
        'signatureDataUrl' => $sig,
    ]], []);
    Flight::json(['ok' => true]);
});

Flight::route('POST /api/feuilles/contresignature', function () {
    $code = App::code();
    $p = App::owner();
    $b = App::body();
    $week = sheet_week();
    $sig = (string) ($b['signature'] ?? '');
    if (!str_starts_with($sig, 'data:image/png;base64,') || strlen($sig) > 80000) App::fail(422, 'Signature manquante.');
    $name = (string) ($b['name'] ?? '');
    $ok = false;
    $s = App::store();
    $s->mutate("config:$code:pointageSignatures:week-$week", function ($all) use ($name, $sig, $p, &$ok) {
        $all = (array) $all;
        if (!empty($all[$name]['signedAt'])) { $all[$name] = ['responsableDataUrl' => $sig, 'responsableSignedAt' => Clock::iso(), 'responsableSignedBy' => $p['name']] + $all[$name]; $ok = true; }
        return $all;
    }, []);
    if (!$ok) App::fail(409, 'Le salarié n’a pas encore signé cette feuille.');
    $s->mutate("config:$code:archivedTimesheets", fn($l) => array_map(fn($a) => $a['employeeName'] === $name && $a['periodKey'] === "week-$week" ? ['responsableSignedAt' => Clock::iso(), 'responsableSignedBy' => $p['name'], 'responsableSignatureDataUrl' => $sig] + $a : $a, $l), []);
    $s->mutate(Team::key($code), fn($team) => array_map(fn($x) => ($x['name'] ?? '') === $name ? ['signedPendingAck' => null] + $x : $x, $team), []);
    Flight::json(['ok' => true]);
});

Flight::route('GET /api/feuilles/archives', function () {
    $code = App::code();
    App::owner();
    $l = App::store()->get("config:$code:archivedTimesheets") ?: [];
    usort($l, fn($a, $b) => strcmp($b['signedAt'] ?? '', $a['signedAt'] ?? ''));
    Flight::json(['archives' => $l]);
});
