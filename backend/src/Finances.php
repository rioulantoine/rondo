<?php
namespace Rondo;

final class Finances
{
    /**
     * Répartition des pourboires au prorata des minutes pointées (règle v1), en centimes exacts :
     * l'écart d'arrondi va à la plus grosse part, la somme distribuée égale toujours le total.
     * @param array<string,int> $minutesByName
     */
    public static function tipSplit(array $minutesByName, float $total): array
    {
        $minutesByName = array_filter($minutesByName, fn($m) => $m > 0);
        $sum = array_sum($minutesByName);
        if ($sum <= 0 || $total <= 0) return [];
        $cents = (int) round($total * 100);
        ksort($minutesByName);
        $rows = [];
        foreach ($minutesByName as $name => $min) {
            $rows[] = ['employeeName' => $name, 'minutes' => $min, 'share' => $min / $sum, 'cents' => intdiv($cents * $min, $sum)];
        }
        $gap = $cents - array_sum(array_column($rows, 'cents'));
        usort($rows, fn($a, $b) => $b['minutes'] <=> $a['minutes']);
        for ($i = 0; $gap > 0; $i = ($i + 1) % count($rows), $gap--) $rows[$i]['cents']++;
        usort($rows, fn($a, $b) => strcmp($a['employeeName'], $b['employeeName']));
        return array_map(fn($r) => ['employeeName' => $r['employeeName'], 'minutes' => $r['minutes'], 'share' => $r['share'], 'amount' => round($r['cents'] / 100, 2)], $rows);
    }

    /** Minutes travaillées par personne entre deux dates incluses, d'après le pointage. */
    public static function workedByName(Store $s, string $code, array $team, string $from, string $to): array
    {
        $events = [];
        for ($m = substr($from, 0, 7); $m <= substr($to, 0, 7); $m = (new \DateTimeImmutable("$m-01"))->modify('+1 month')->format('Y-m')) {
            array_push($events, ...($s->get(Pointage::key($code, $m)) ?: []));
        }
        $out = [];
        foreach ($team as $member) {
            $total = 0;
            for ($d = new \DateTimeImmutable($from); $d->format('Y-m-d') <= $to; $d = $d->modify('+1 day')) {
                $day = Pointage::dayEvents($events, $member['id'], $d->format('Y-m-d'));
                if ($day) $total += Pointage::daySummary($day)['workedMin'];
            }
            $out[$member['name']] = $total;
        }
        return $out;
    }

    /** Nombre de jours d'une période [start, end] compris dans le mois AAAA-MM. */
    public static function daysInMonth(string $start, string $end, string $month): int
    {
        $a = max($start, "$month-01");
        $b = min($end, (new \DateTimeImmutable("$month-01"))->modify('last day of this month')->format('Y-m-d'));
        return $a > $b ? 0 : (new \DateTimeImmutable($a))->diff(new \DateTimeImmutable($b))->days + 1;
    }
}
