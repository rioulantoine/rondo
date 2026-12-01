<?php
use PHPUnit\Framework\TestCase;
use Rondo\{MemoryStore, Planning};

class PlanningTest extends TestCase
{
    public function testSemaineCommenceLeLundi(): void
    {
        $this->assertSame('2026-11-09', Planning::weekStart('2026-11-15')); // dimanche
        $this->assertSame('2026-11-16', Planning::weekStart('2026-11-16'));
    }

    public function testSeulsLesCreneauxPubliesSontVisibles(): void
    {
        $s = new MemoryStore();
        $s->data['log:r:planning:2026-11'] = [
            ['staff' => 'Léa', 'date' => '2026-11-15', 'start' => '09:00'],
            ['staff' => 'Léa', 'date' => '2026-11-16', 'start' => '09:00'],
            ['staff' => 'Tom', 'date' => '2026-11-15', 'start' => '18:00'],
        ];
        $s->data['config:r:planningPublish'] = ['2026-11-09' => ['publishedAt' => 'x']];
        $this->assertSame(['2026-11-15'], array_column(Planning::myShifts($s, 'r', 'Léa', '2026-11-01', '2026-11-30'), 'date'));
    }

    public function testAlertesLegales(): void
    {
        $sh = fn($date, $start, $end) => ['staff' => 'Tom', 'date' => $date, 'start' => $start, 'end' => $end];
        $alerts = Planning::legalAlerts([
            $sh('2026-11-16', '18:00', '01:00'),  // à cheval sur minuit
            $sh('2026-11-17', '09:00', '15:00'),  // 8 h de repos seulement
            $sh('2026-11-17', '18:00', '23:30'),  // coupure : 11 h 30 dans la journée
        ]);
        $this->assertSame(['daily', 'rest'], array_column($alerts, 'rule'));
        $this->assertSame('Tom : 8 h de repos avant le 17/11 (min 11 h).', $alerts[1]['message']);
    }

    public function testQuaranteHuitHeures(): void
    {
        $week = array_map(fn($d) => ['staff' => 'Léa', 'date' => "2026-11-$d", 'start' => '08:00', 'end' => '18:00'], [16, 17, 18, 19, 20]);
        $this->assertSame(['weekly'], array_column(Planning::legalAlerts($week), 'rule')); // 5 × 10 h = 50 h
        $this->assertSame([], Planning::legalAlerts(array_slice($week, 0, 4)));
    }

    public function testInstantaneDePublication(): void
    {
        $shifts = [['staff' => 'Léa', 'date' => '2026-11-16', 'start' => '09:00', 'end' => '15:00']];
        $rec = ['2026-11-16' => ['snapshot' => Planning::snapshot($shifts)]];
        $this->assertTrue(Planning::publishStatus($rec, '2026-11-16', $shifts)['upToDate']);
        $shifts[0]['end'] = '16:00';
        $this->assertFalse(Planning::publishStatus($rec, '2026-11-16', $shifts)['upToDate']);
    }

    public function testGenerationRespecteLesRegles(): void
    {
        $team = [
            ['name' => 'Léa', 'postes' => ['cuisine', 'ouvfer'], 'weeklyHours' => 35],
            ['name' => 'Hugo', 'postes' => ['cuisine'], 'weeklyHours' => 35],
            ['name' => 'Tom', 'postes' => ['bar'], 'weeklyHours' => 30],
        ];
        $day = ['closed' => false, 'cuisine' => ['matin' => ['start' => '08:00', 'end' => '12:00', 'count' => 1], 'soir' => ['start' => '18:00', 'end' => '23:00', 'count' => 1]],
            'bar' => ['soir' => ['start' => '18:00', 'end' => '23:59', 'count' => 2]]];
        $tpl = array_fill(0, 7, $day);
        $tpl[0] = ['closed' => true];
        $r = Planning::generate($tpl, '2026-11-30', $team);
        $this->assertNotEmpty($r['shifts']);
        $this->assertSame([], array_filter($r['shifts'], fn($s) => $s['date'] === '2026-11-30')); // lundi fermé
        foreach (['2026-12-01', '2026-12-02'] as $date) {
            // un seul barman pour deux postes demandés : le second reste vacant, signalé
            $this->assertCount(1, array_filter($r['shifts'], fn($s) => $s['date'] === $date && $s['space'] === 'bar'));
        }
        $this->assertNotEmpty(array_filter($r['warnings'], fn($w) => str_contains($w, 'non pourvu')));
        // jamais deux créneaux qui se chevauchent pour la même personne
        $by = [];
        foreach ($r['shifts'] as $s) $by[$s['staff'] . $s['date']][] = $s;
        foreach ($by as $list) $this->assertLessThanOrEqual(2, count($list));
        $this->assertSame([], array_filter(Planning::legalAlerts($r['shifts']), fn($a) => $a['rule'] === 'daily'));
        // Léa (ouverture et caisse) est choisie en priorité le matin
        $this->assertSame('Léa', current(array_filter($r['shifts'], fn($s) => $s['date'] === '2026-12-01' && $s['start'] === '08:00'))['staff']);
    }
}
