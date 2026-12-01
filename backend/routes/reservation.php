<?php
use Rondo\{App, Clock, Customers, Mailer, RateLimit, Reservation, Team};

// ---------- page publique : aucune session, aucune coordonnée renvoyée ----------

function public_code(string $code): string
{
    $code = Team::slugify($code);
    if (!$code || !App::anon()->get("restaurant:$code")) App::fail(404, 'Établissement introuvable.');
    return $code;
}

function resa_config(Rondo\Store $s, string $code): array
{
    $rec = $s->get("restaurant:$code") ?: [];
    return ($s->get(Reservation::key($code, 'config')) ?: []) + Reservation::defaultConfig($rec['name'] ?? $code);
}

Flight::route('GET /api/public/@code', function (string $code) {
    $code = public_code($code);
    $s = App::anon();
    $c = resa_config($s, $code);
    Flight::json(['code' => $code, 'name' => $c['name'], 'maxPartySize' => (int) $c['maxPartySize'], 'today' => Clock::today(), 'theme' => $s->get(Reservation::key($code, 'theme'))]);
});

Flight::route('GET /api/public/@code/disponibilites', function (string $code) {
    $code = public_code($code);
    $q = Flight::request()->query;
    $date = (string) ($q['date'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) App::fail(422, 'Date invalide.');
    $s = App::anon();
    $slots = Reservation::availability(resa_config($s, $code), $s->get(Reservation::key($code, 'tables')) ?: [], $s->get(Reservation::key($code, 'availability')) ?: [], $date, max(1, (int) ($q['party'] ?? 2)));
    Flight::json(['date' => $date, 'slots' => $slots]);
});

Flight::route('POST /api/public/@code/reservations', function (string $code) {
    $code = public_code($code);
    if (!RateLimit::hit('resa:' . ($_SERVER['REMOTE_ADDR'] ?? '?'), 5, 3600)) App::fail(429, 'Trop de réservations depuis cet appareil. Appelle le restaurant.');
    $b = App::body();
    if (!empty($b['website'])) App::fail(422, 'Réservation refusée.'); // champ piège invisible pour les robots
    $s = App::anon();
    $config = resa_config($s, $code);
    $resa = Reservation::build($b, $config);
    if (isset($resa['error'])) App::fail(422, $resa['error']);
    $left = current(array_filter(Reservation::availability($config, $s->get(Reservation::key($code, 'tables')) ?: [], $s->get(Reservation::key($code, 'availability')) ?: [], $resa['date'], $resa['party']), fn($x) => $x['slot'] === $resa['slot']));
    if (!$left || $left['count'] < 1) App::fail(409, 'Ce créneau vient d\'être pris. Choisis-en un autre.');
    $s->mutate(Reservation::key($code, 'reservations'), fn($l) => [...$l, $resa], []);
    $s->mutate(Reservation::key($code, 'availability'), fn($l) => [...$l, Reservation::light($resa)], []);
    // e-mails EmailJS (mêmes modèles et paramètres que la v1) ; un échec n'annule jamais la réservation
    $origin = $_SERVER['HTTP_ORIGIN'] ?? ((!empty($_SERVER['HTTPS']) ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost'));
    $when = (new IntlDateFormatter('fr_FR', IntlDateFormatter::FULL, IntlDateFormatter::NONE, 'Europe/Paris', null, 'EEEE d MMMM'))->format(new DateTimeImmutable($resa['date'] . ' 12:00'));
    Mailer::send($config, (string) ($config['emailjsTemplateId'] ?? ''), ['to_email' => $resa['email'], 'to_name' => $resa['name'], 'restaurant_name' => $config['name'],
        'resa_date' => $when, 'resa_time' => $resa['slot'], 'resa_party' => (string) $resa['party'], 'cancel_link' => "$origin/r/$code?annuler={$resa['cancelToken']}"]);
    if (!empty($config['notifyEmail'])) Mailer::send($config, (string) ($config['emailjsNotifyTemplateId'] ?? ''), ['to_email' => $config['notifyEmail'], 'resa_name' => $resa['name'],
        'resa_date' => $when, 'resa_time' => $resa['slot'], 'resa_party' => (string) $resa['party'], 'resa_phone' => $resa['phone'], 'resa_email' => $resa['email']]);
    Flight::json(['id' => $resa['id'], 'date' => $resa['date'], 'slot' => $resa['slot'], 'party' => $resa['party'], 'cancelToken' => $resa['cancelToken']], 201);
});

Flight::route('POST /api/public/@code/annulation', function (string $code) {
    $code = public_code($code);
    $token = (string) (App::body()['token'] ?? '');
    if (strlen($token) < 8) App::fail(422, 'Lien d\'annulation invalide.');
    $s = App::anon();
    $found = null;
    $s->mutate(Reservation::key($code, 'reservations'), function ($l) use ($token, &$found) {
        foreach ($l as &$r) {
            // jeton v2, ou identifiant pour les liens déjà envoyés par la v1
            $match = isset($r['cancelToken']) ? hash_equals($r['cancelToken'], $token) : $r['id'] === $token;
            if ($match) { $found = $r; if ($r['status'] === 'confirmee') { $r['status'] = 'annulee'; $r['cancelledAt'] = (int) (microtime(true) * 1000); } }
        }
        return $l;
    }, []);
    if (!$found) App::fail(404, 'Cette réservation n\'existe plus.');
    if ($found['status'] === 'confirmee') $s->mutate(Reservation::key($code, 'availability'), fn($l) => array_map(fn($r) => $r['id'] === $found['id'] ? ['status' => 'annulee'] + $r : $r, $l), []);
    Flight::json(['date' => $found['date'], 'slot' => $found['slot'], 'alreadyCancelled' => $found['status'] === 'annulee']);
});

// ---------- espace pro (permission « reservation ») ----------

Flight::route('GET /api/reservations', function () {
    $code = App::code();
    App::can('reservation');
    $date = (string) (Flight::request()->query['date'] ?? Clock::today());
    $s = App::store();
    $all = $s->get(Reservation::key($code, 'reservations')) ?: [];
    $day = array_values(array_filter($all, fn($r) => $r['date'] === $date));
    usort($day, fn($a, $b) => strcmp($a['slot'], $b['slot']));
    $config = resa_config($s, $code);
    Flight::json([
        'date' => $date, 'config' => $config, 'statuses' => Reservation::STATUSES,
        'reservations' => array_map(fn($r) => array_diff_key($r, ['cancelToken' => 1]), $day),
        'unseen' => count(array_filter($all, fn($r) => empty($r['staffSeen']) && $r['date'] >= Clock::today())),
        'slots' => Reservation::allSlots($config),
    ]);
});

Flight::route('POST /api/reservations', function () {
    $code = App::code();
    App::can('reservation');
    $s = App::store();
    $b = App::body() + ['email' => 'sur-place@rondo.invalid'];
    $resa = Reservation::build($b, ['maxPartySize' => 60] + resa_config($s, $code));
    if (isset($resa['error'])) App::fail(422, $resa['error']);
    $resa['staffSeen'] = true;
    $resa['notes'] = $resa['notes'] ?: 'Ajout manuel';
    $s->mutate(Reservation::key($code, 'reservations'), fn($l) => [...$l, $resa], []);
    $s->mutate(Reservation::key($code, 'availability'), fn($l) => [...$l, Reservation::light($resa)], []);
    Flight::json(['reservation' => $resa], 201);
});

Flight::route('PATCH /api/reservations/@id', function (string $id) {
    $code = App::code();
    App::can('reservation');
    $status = (string) (App::body()['status'] ?? '');
    if (!isset(Reservation::STATUSES[$status])) App::fail(422, 'Statut inconnu.');
    $s = App::store();
    $found = false;
    $s->mutate(Reservation::key($code, 'reservations'), function ($l) use ($id, $status, &$found) {
        foreach ($l as &$r) if ($r['id'] === $id) { $r['status'] = $status; $r['staffSeen'] = true; $found = true; }
        return $l;
    }, []);
    if (!$found) App::fail(404, 'Réservation introuvable.');
    $s->mutate(Reservation::key($code, 'availability'), fn($l) => array_map(fn($r) => $r['id'] === $id ? ['status' => $status] + $r : $r, $l), []);
    Flight::json(['ok' => true]);
});

Flight::route('POST /api/reservations/vues', function () {
    $code = App::code();
    App::can('reservation');
    App::store()->mutate(Reservation::key($code, 'reservations'), fn($l) => array_map(fn($r) => ['staffSeen' => true] + $r, $l), []);
    Flight::json(['ok' => true]);
});


// ---------- fichier client et fidélité ----------

/** Rattache aux fiches clients les réservations qui n'en ont pas encore (comme la v1 à l'ouverture de l'espace pro). */
function resa_sync_customers(Rondo\Store $s, string $code): array
{
    $customers = $s->get(Reservation::key($code, 'customers')) ?: [];
    $changed = false;
    $s->mutate(Reservation::key($code, 'reservations'), function ($l) use (&$customers, &$changed) {
        foreach ($l as &$r) if (empty($r['customerId'])) { $r['customerId'] = Customers::link($customers, $r, ($r['notes'] ?? '') === 'Ajout manuel' ? 'staff' : 'online'); $changed = true; }
        return $l;
    }, []);
    if ($changed) $s->set(Reservation::key($code, 'customers'), $customers);
    return $customers;
}

Flight::route('GET /api/clients', function () {
    $code = App::code();
    App::can('reservation');
    $s = App::store();
    $cfg = resa_config($s, $code);
    $list = array_map(fn($c) => $c + ['loyalty' => Customers::loyalty($c, $cfg['loyalty'] ?? null)], resa_sync_customers($s, $code));
    usort($list, fn($a, $b) => strcmp($b['lastVisitAt'] ?? '', $a['lastVisitAt'] ?? ''));
    $history = [];
    foreach ($s->get(Reservation::key($code, 'reservations')) ?: [] as $r) if (!empty($r['customerId'])) $history[$r['customerId']][] = ['date' => $r['date'], 'slot' => $r['slot'], 'party' => $r['party'], 'status' => $r['status']];
    Flight::json(['customers' => $list, 'history' => $history]);
});

Flight::route('PATCH /api/clients/@id', function (string $id) {
    $code = App::code();
    App::can('reservation');
    $b = App::body();
    $found = false;
    App::store()->mutate(Reservation::key($code, 'customers'), function ($l) use ($id, $b, &$found) {
        foreach ($l as &$c) if ($c['id'] === $id) {
            $found = true;
            if (isset($b['notes'])) $c['notes'] = mb_substr(trim((string) $b['notes']), 0, 500);
            if (!empty($b['redeem'])) $c['loyaltyRedeemed'] = ($c['loyaltyRedeemed'] ?? 0) + 1;
            $c['updatedAt'] = Clock::iso();
        }
        return $l;
    }, []);
    if (!$found) App::fail(404, 'Client introuvable.');
    Flight::json(['ok' => true]);
});

// ---------- plan de salle (format v1 : reservation:{code}:tables) ----------

function resa_default_tables(): array
{
    $t = [];
    $n = 1;
    foreach (range(0, 4) as $row) foreach (range(0, 5) as $col) {
        $t[] = ['id' => "t-s$n", 'number' => "S$n", 'zone' => 'salle', 'seats' => [2, 2, 4, 4, 4, 6][($row + $col) % 6], 'shape' => $n % 3 === 0 ? 'circle' : 'square', 'x' => 10 + $col * 16, 'y' => 14 + $row * 20];
        $n++;
    }
    $n = 1;
    foreach (range(0, 2) as $row) foreach (range(0, 4) as $col) {
        $t[] = ['id' => "t-t$n", 'number' => "T$n", 'zone' => 'terrasse', 'seats' => [2, 4, 2, 4, 6][($row + $col) % 5], 'shape' => $n % 2 === 0 ? 'circle' : 'square', 'x' => 10 + $col * 19, 'y' => 18 + $row * 30];
        $n++;
    }
    return $t;
}

Flight::route('GET /api/salle', function () {
    $code = App::code();
    App::can('reservation');
    $s = App::store();
    $date = (string) (Flight::request()->query['date'] ?? Clock::today());
    $cfg = resa_config($s, $code);
    $day = array_values(array_filter($s->get(Reservation::key($code, 'reservations')) ?: [], fn($r) => $r['date'] === $date && $r['status'] !== 'annulee'));
    Flight::json(['tables' => $s->get(Reservation::key($code, 'tables')) ?: resa_default_tables(), 'zones' => $cfg['zones'], 'duration' => (int) $cfg['reservationDurationMin'],
        'reservations' => array_map(fn($r) => array_intersect_key($r, array_flip(['id', 'slot', 'party', 'name', 'status', 'tableIds', 'tableId', 'notes'])), $day)]);
});

Flight::route('PUT /api/salle/tables', function () {
    $code = App::code();
    App::can('reservation');
    $zones = array_column(resa_config(App::store(), $code)['zones'], 'id');
    $out = [];
    foreach ((array) (App::body()['tables'] ?? []) as $t) {
        $num = mb_substr(trim((string) ($t['number'] ?? '')), 0, 10);
        if ($num === '') App::fail(422, 'Chaque table a un numéro.');
        $out[] = ['id' => (string) ($t['id'] ?? '') ?: App::id('t'), 'number' => $num, 'zone' => in_array($t['zone'] ?? '', $zones, true) ? $t['zone'] : $zones[0],
            'seats' => max(1, min(30, (int) ($t['seats'] ?? 2))), 'shape' => ($t['shape'] ?? '') === 'circle' ? 'circle' : 'square',
            'x' => max(0, min(95, (float) ($t['x'] ?? 10))), 'y' => max(0, min(95, (float) ($t['y'] ?? 10)))];
    }
    App::store()->set(Reservation::key($code, 'tables'), $out);
    Flight::json(['tables' => $out]);
});

Flight::route('PATCH /api/reservations/@id/tables', function (string $id) {
    $code = App::code();
    App::can('reservation');
    $ids = array_values(array_map('strval', (array) (App::body()['tableIds'] ?? [])));
    $s = App::store();
    $found = false;
    $s->mutate(Reservation::key($code, 'reservations'), function ($l) use ($id, $ids, &$found) {
        foreach ($l as &$r) if ($r['id'] === $id) { $r['tableIds'] = $ids; unset($r['tableId']); $found = true; }
        return $l;
    }, []);
    if (!$found) App::fail(404, 'Réservation introuvable.');
    $s->mutate(Reservation::key($code, 'availability'), fn($l) => array_map(fn($r) => $r['id'] === $id ? ['tableIds' => $ids] + $r : $r, $l), []);
    Flight::json(['ok' => true]);
});

// ---------- statistiques et réglages ----------

Flight::route('GET /api/reservations/stats', function () {
    $code = App::code();
    App::can('reservation');
    $q = Flight::request()->query;
    $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($q['au'] ?? '')) ? $q['au'] : Clock::today();
    $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($q['du'] ?? '')) ? $q['du'] : (new DateTimeImmutable($to))->modify('-29 days')->format('Y-m-d');
    $list = array_filter(App::store()->get(Reservation::key($code, 'reservations')) ?: [], fn($r) => $r['date'] >= $from && $r['date'] <= $to);
    $by = fn($st) => count(array_filter($list, fn($r) => $r['status'] === $st));
    $weekdays = array_fill(0, 7, 0);
    foreach ($list as $r) if ($r['status'] !== 'annulee') $weekdays[(int) (new DateTimeImmutable($r['date']))->format('N') - 1] += $r['party'];
    Flight::json(['from' => $from, 'to' => $to, 'total' => count($list), 'covers' => array_sum(array_map(fn($r) => $r['status'] === 'annulee' ? 0 : $r['party'], $list)),
        'arrived' => $by('arrivee'), 'noshow' => $by('noshow'), 'cancelled' => $by('annulee'), 'confirmed' => $by('confirmee'),
        'online' => count(array_filter($list, fn($r) => ($r['notes'] ?? '') !== 'Ajout manuel')), 'coversByWeekday' => $weekdays]);
});

Flight::route('PUT /api/reservations/reglages', function () {
    $code = App::code();
    App::can('reservation');
    $b = App::body();
    $s = App::store();
    $hm = fn($v) => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $v) ? $v : null;
    $windows = [];
    foreach ((array) ($b['serviceWindows'] ?? []) as $w) {
        if (!$hm($w['start'] ?? '') || !$hm($w['end'] ?? '') || $w['end'] <= $w['start']) App::fail(422, 'Chaque service a une heure de début avant l’heure de fin.');
        $windows[] = ['id' => (string) ($w['id'] ?? '') ?: App::id('sw'), 'label' => mb_substr(trim((string) ($w['label'] ?? 'Service')), 0, 40), 'start' => $w['start'], 'end' => $w['end']];
    }
    if (!$windows) App::fail(422, 'Garde au moins un service.');
    $closed = [];
    foreach ((array) ($b['closedSlots'] ?? []) as $date => $slots) if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $date)) $closed[$date] = array_values(array_filter((array) $slots, $hm));
    $email = trim((string) ($b['notifyEmail'] ?? ''));
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) App::fail(422, 'Adresse de notification invalide.');
    $loyalty = (array) ($b['loyalty'] ?? []);
    $cfg = [
        'name' => mb_substr(trim((string) ($b['name'] ?? '')), 0, 80) ?: resa_config($s, $code)['name'],
        'serviceWindows' => $windows, 'closedSlots' => $closed ?: (object) [],
        'slotMax' => (object) array_filter(array_map('intval', (array) ($b['slotMax'] ?? [])), fn($v, $k) => $hm($k) !== null && $v >= 0, ARRAY_FILTER_USE_BOTH),
        'zones' => resa_config($s, $code)['zones'],
        'maxPartySize' => max(1, min(60, (int) ($b['maxPartySize'] ?? 12))), 'reservationDurationMin' => max(30, min(300, (int) ($b['reservationDurationMin'] ?? 90))),
        'loyalty' => ['enabled' => !empty($loyalty['enabled']), 'visitsRequired' => max(1, min(50, (int) ($loyalty['visitsRequired'] ?? 10))), 'reward' => mb_substr(trim((string) ($loyalty['reward'] ?? '')), 0, 120)],
        'notifyEmail' => $email,
    ];
    // pas de clé privée : ce document est lisible par la page publique de réservation (comme en v1)
    foreach (['emailjsServiceId', 'emailjsTemplateId', 'emailjsNotifyTemplateId', 'emailjsPublicKey'] as $k) $cfg[$k] = mb_substr(trim((string) ($b[$k] ?? '')), 0, 80);
    $s->set(Reservation::key($code, 'config'), $cfg);
    Flight::json(['config' => $cfg]);
});
