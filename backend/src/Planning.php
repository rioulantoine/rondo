<?php
namespace Rondo;

/** Planning (format v1 : `log:{code}:planning:{AAAA-MM}`, publication par semaine). */
final class Planning
{
    public static function key(string $code, string $month): string
    {
        return "log:$code:planning:$month";
    }

    /** Lundi de la semaine (AAAA-MM-JJ), clé de publication de la v1. */
    public static function weekStart(string $date): string
    {
        $d = new \DateTimeImmutable($date);
        return $d->modify('-' . ((int) $d->format('N') - 1) . ' days')->format('Y-m-d');
    }

    public static function isPublished(array $publishRecord, string $date): bool
    {
        return isset($publishRecord[self::weekStart($date)]);
    }

    /** Créneaux publiés d'une personne entre deux dates incluses, triés. */
    public static function myShifts(Store $s, string $code, string $name, string $from, string $to): array
    {
        $publish = $s->get("config:$code:planningPublish") ?: [];
        $months = array_unique([substr($from, 0, 7), substr($to, 0, 7)]);
        $out = [];
        foreach ($months as $m) {
            foreach ($s->get(self::key($code, $m)) ?: [] as $sh) {
                if (($sh['staff'] ?? null) === $name && $sh['date'] >= $from && $sh['date'] <= $to && self::isPublished($publish, $sh['date'])) $out[] = $sh;
            }
        }
        usort($out, fn($a, $b) => strcmp($a['date'] . ($a['start'] ?? ''), $b['date'] . ($b['start'] ?? '')));
        return $out;
    }

    const MAX_DAILY_MIN = 10 * 60;  // L3121-18
    const MAX_WEEKLY_MIN = 48 * 60; // L3121-20
    const MIN_REST_MIN = 11 * 60;   // L3131-1

    private static function toMin(string $hhmm): int
    {
        [$h, $m] = array_map('intval', explode(':', $hhmm));
        return $h * 60 + $m;
    }

    /** [début, fin] en minutes depuis minuit du jour du créneau (fin > 24 h si à cheval sur minuit). */
    public static function span(array $sh): array
    {
        $start = self::toMin($sh['start']);
        $end = empty($sh['end']) ? $start + 8 * 60 : self::toMin($sh['end']);
        if ($end <= $start) $end += 24 * 60;
        return [$start, $end];
    }

    public static function days(string $weekStart): array
    {
        return array_map(fn($i) => (new \DateTimeImmutable($weekStart))->modify("+$i days")->format('Y-m-d'), range(0, 6));
    }

    /** Créneaux de la semaine (lus sur un ou deux mois). */
    public static function week(Store $s, string $code, string $weekStart): array
    {
        $days = self::days($weekStart);
        $out = [];
        foreach (array_unique([substr($days[0], 0, 7), substr($days[6], 0, 7)]) as $m) {
            foreach ($s->get(self::key($code, $m)) ?: [] as $sh) if (in_array($sh['date'] ?? '', $days, true)) $out[] = $sh;
        }
        usort($out, fn($a, $b) => strcmp($a['date'] . ($a['start'] ?? ''), $b['date'] . ($b['start'] ?? '')));
        return $out;
    }

    /** Instantané identique à la v1 : par personne, « date|début|fin|note » triés. */
    public static function snapshot(array $weekShifts): array
    {
        $by = [];
        foreach ($weekShifts as $sh) $by[$sh['staff']][] = "{$sh['date']}|" . ($sh['start'] ?? '') . '|' . ($sh['end'] ?? '') . '|' . ($sh['note'] ?? '');
        foreach ($by as &$l) sort($l);
        ksort($by);
        return $by;
    }

    public static function publishStatus(array $record, string $weekStart, array $weekShifts): array
    {
        $rec = $record[$weekStart] ?? null;
        if (!$rec) return ['published' => false, 'upToDate' => false];
        $snap = $rec['snapshot'] ?? [];
        ksort($snap);
        return ['published' => true, 'upToDate' => self::snapshot($weekShifts) == $snap, 'publishedAt' => $rec['publishedAt'] ?? null, 'publishedBy' => $rec['publishedBy'] ?? null];
    }

    /**
     * Alertes du droit du travail général (non HCR, à faire valider par un expert) :
     * plus de 10 h dans la journée, plus de 48 h dans la semaine, moins de 11 h de repos.
     */
    public static function legalAlerts(array $weekShifts): array
    {
        $alerts = [];
        $byStaff = [];
        foreach ($weekShifts as $sh) if (!empty($sh['start'])) $byStaff[$sh['staff']][] = $sh;
        foreach ($byStaff as $staff => $list) {
            $perDay = [];
            $total = 0;
            $intervals = [];
            foreach ($list as $sh) {
                [$a, $b] = self::span($sh);
                $perDay[$sh['date']] = ($perDay[$sh['date']] ?? 0) + $b - $a;
                $total += $b - $a;
                $base = (new \DateTimeImmutable($sh['date']))->getTimestamp() / 60;
                $intervals[] = [$base + $a, $base + $b, $sh['date']];
            }
            foreach ($perDay as $date => $min) if ($min > self::MAX_DAILY_MIN) $alerts[] = ['staff' => $staff, 'date' => $date, 'rule' => 'daily', 'message' => "$staff : " . self::h($min) . " le " . self::d($date) . " (max 10 h)."];
            if ($total > self::MAX_WEEKLY_MIN) $alerts[] = ['staff' => $staff, 'date' => null, 'rule' => 'weekly', 'message' => "$staff : " . self::h($total) . ' sur la semaine (max 48 h).'];
            usort($intervals, fn($x, $y) => $x[0] <=> $y[0]);
            // repos quotidien : entre la fin la plus tardive d'une journée et le premier créneau de la suivante
            $lastEnd = null;
            $lastDate = null;
            foreach ($intervals as [$start, $end, $date]) {
                if ($lastDate !== null && $date !== $lastDate && $start - $lastEnd < self::MIN_REST_MIN) {
                    $alerts[] = ['staff' => $staff, 'date' => $date, 'rule' => 'rest', 'message' => "$staff : " . self::h(max(0, (int) ($start - $lastEnd))) . ' de repos avant le ' . self::d($date) . ' (min 11 h).'];
                }
                if ($date !== $lastDate) { $lastDate = $date; $lastEnd = $end; } else $lastEnd = max($lastEnd, $end);
            }
        }
        return $alerts;
    }

    private static function h(int $min): string
    {
        return intdiv($min, 60) . ' h' . ($min % 60 ? sprintf('%02d', $min % 60) : '');
    }

    private static function d(string $date): string
    {
        return (new \DateTimeImmutable($date))->format('d/m');
    }

    const TEMPLATE_SPACES = ['cuisine' => 'Cuisine', 'salle' => 'Salle', 'bar' => 'Bar'];
    const TEMPLATE_PERIODS = ['matin' => 'Avant service du matin', 'midi' => 'Après le service du midi', 'soir' => 'Avant fermeture'];

    /** Journée type de la v1 (config:{code}:planning:template, index 0 = lundi). */
    public static function defaultDay(): array
    {
        return [
            'closed' => false,
            'cuisine' => ['matin' => ['start' => '08:00', 'end' => '11:30', 'count' => 2], 'midi' => ['start' => '11:30', 'end' => '16:00', 'count' => 3], 'soir' => ['start' => '16:00', 'end' => '23:00', 'count' => 2]],
            'salle' => ['matin' => ['start' => '09:00', 'end' => '12:00', 'count' => 1], 'midi' => ['start' => '12:00', 'end' => '16:00', 'count' => 3], 'soir' => ['start' => '18:00', 'end' => '23:30', 'count' => 3]],
            'bar' => ['matin' => ['start' => '10:00', 'end' => '12:00', 'count' => 1], 'midi' => ['start' => '12:00', 'end' => '17:00', 'count' => 2], 'soir' => ['start' => '17:00', 'end' => '23:59', 'count' => 2]],
        ];
    }

    public static function template(Store $s, string $code): array
    {
        $tpl = $s->get("config:$code:planning:template") ?: [];
        $out = [];
        for ($i = 0; $i < 7; $i++) $out[$i] = $tpl[$i] ?? $tpl[(string) $i] ?? self::defaultDay();
        return $out;
    }

    /**
     * Génère les créneaux d'une semaine à partir du modèle (algorithme de la v1).
     * @return array{shifts: array, warnings: string[]}
     */
    public static function generate(array $tpl, string $weekStart, array $team): array
    {
        $team = array_values(array_filter($team, fn($m) => !empty($m['postes'])));
        $weekly = $daily = $worked = $lastEnd = $busy = [];
        foreach ($team as $m) { $weekly[$m['name']] = 0; $worked[$m['name']] = []; $lastEnd[$m['name']] = null; }
        $shifts = $warnings = [];
        foreach (self::days($weekStart) as $i => $date) {
            $day = $tpl[$i] ?? self::defaultDay();
            if (!empty($day['closed'])) continue;
            foreach (self::TEMPLATE_PERIODS as $pk => $pLabel) {
                $qualified = false;
                foreach (self::TEMPLATE_SPACES as $sk => $sLabel) {
                    $conf = $day[$sk][$pk] ?? null;
                    if (!$conf || empty($conf['count'])) continue;
                    $pool = array_filter($team, fn($m) => in_array($sk, $m['postes'], true));
                    if (!$pool) { $warnings[] = "$sLabel, $pLabel le " . self::d($date) . " : personne n'a ce poste."; continue; }
                    [$a, $b] = self::span($conf);
                    $base = (new \DateTimeImmutable($date))->getTimestamp() / 60;
                    $start = $base + $a; $end = $base + $b; $dur = $b - $a;
                    $used = [];
                    for ($n = 0; $n < (int) $conf['count']; $n++) {
                        // règles strictes : jamais contournées, quitte à laisser le créneau vacant
                        $c = array_filter($pool, fn($m) => !in_array($m['name'], $used, true)
                            && !array_filter($busy[$m['name']][$date] ?? [], fn($iv) => $start < $iv[1] && $end > $iv[0])
                            && ($daily[$m['name']][$date] ?? 0) + $dur <= self::MAX_DAILY_MIN);
                        if (!$c) { $warnings[] = "$sLabel, $pLabel le " . self::d($date) . " : créneau non pourvu, personne de disponible."; break; }
                        // règles souples : préférées, contournées seulement s'il n'y a pas d'autre choix
                        foreach ([
                            fn($m) => $lastEnd[$m['name']] === null || $start - $lastEnd[$m['name']] >= self::MIN_REST_MIN,
                            fn($m) => $weekly[$m['name']] + $dur <= self::MAX_WEEKLY_MIN,
                            fn($m) => count($worked[$m['name']]) < 6 || in_array($date, $worked[$m['name']], true),
                        ] as $rule) { $f = array_filter($c, $rule); if ($f) $c = $f; }
                        usort($c, function ($x, $y) use ($pk, $qualified, $weekly) {
                            if (in_array($pk, ['matin', 'soir'], true) && !$qualified) {
                                $q = (in_array('ouvfer', $y['postes'], true) ? 1 : 0) - (in_array('ouvfer', $x['postes'], true) ? 1 : 0);
                                if ($q) return $q;
                            }
                            return $weekly[$x['name']] / (($x['weeklyHours'] ?? 0) ?: 35) <=> $weekly[$y['name']] / (($y['weeklyHours'] ?? 0) ?: 35);
                        });
                        $m = $c[0];
                        $name = $m['name'];
                        $restOk = $lastEnd[$name] === null || $start - $lastEnd[$name] >= self::MIN_REST_MIN;
                        $used[] = $name;
                        if (in_array('ouvfer', $m['postes'], true)) $qualified = true;
                        $shifts[] = ['id' => App::id('r'), 'staff' => $name, 'date' => $date, 'start' => $conf['start'], 'end' => $conf['end'], 'space' => $sk, 'note' => 'Généré automatiquement'];
                        $weekly[$name] += $dur;
                        $daily[$name][$date] = ($daily[$name][$date] ?? 0) + $dur;
                        if (!in_array($date, $worked[$name], true)) $worked[$name][] = $date;
                        $lastEnd[$name] = max($lastEnd[$name] ?? 0, $end);
                        $busy[$name][$date][] = [$start, $end];
                        if (!$restOk) $warnings[] = "$name : moins de 11 h de repos avant le créneau du " . self::d($date) . '.';
                        if ($weekly[$name] > self::MAX_WEEKLY_MIN) $warnings[] = "$name : plus de 48 h sur la semaine.";
                    }
                }
                if (in_array($pk, ['matin', 'soir'], true) && !$qualified && array_filter($shifts, fn($x) => $x['date'] === $date))
                    $warnings[] = self::d($date) . ', ' . mb_strtolower($pLabel) . " : personne d'ouverture et caisse prévu.";
            }
        }
        foreach ($team as $m) {
            if (empty($m['weeklyHours'])) continue;
            $h = $weekly[$m['name']] / 60;
            if ($h > $m['weeklyHours'] * 1.1) $warnings[] = sprintf('%s : %s h planifiées pour un contrat de %s h.', $m['name'], round($h, 1), $m['weeklyHours']);
        }
        return ['shifts' => $shifts, 'warnings' => array_values(array_unique($warnings))];
    }
}
