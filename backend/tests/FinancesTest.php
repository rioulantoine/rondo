<?php
use PHPUnit\Framework\TestCase;
use Rondo\Finances;

class FinancesTest extends TestCase
{
    public function testLaSommeDistribueeEgaleToujoursLeTotal(): void
    {
        // trois parts égales de 100 € : 33,33 + 33,33 + 33,34
        $r = Finances::tipSplit(['Léa' => 300, 'Tom' => 300, 'Hugo' => 300], 100);
        $this->assertSame(100.0, round(array_sum(array_column($r, 'amount')), 2));
        $this->assertSame([33.34, 33.33, 33.33], array_column($r, 'amount')); // trié par nom : Hugo, Léa, Tom
        foreach ([[[1 => 7, 2 => 11, 3 => 13], 97.31], [[1 => 1, 2 => 1000], 0.07]] as [$m, $t]) {
            $this->assertSame((int) round($t * 100), (int) round(array_sum(array_column(Finances::tipSplit($m, $t), 'amount')) * 100));
        }
    }

    public function testProrataDesMinutesEtCasLimites(): void
    {
        $r = Finances::tipSplit(['Léa' => 600, 'Tom' => 200, 'Hugo' => 0], 80);
        $this->assertSame(['Léa' => 60.0, 'Tom' => 20.0], array_column($r, 'amount', 'employeeName'));
        $this->assertSame([], Finances::tipSplit(['Léa' => 0], 50));
        $this->assertSame([], Finances::tipSplit(['Léa' => 60], 0));
    }

    public function testJoursDuneAbsenceDansUnMois(): void
    {
        $this->assertSame(3, Finances::daysInMonth('2026-11-28', '2026-12-05', '2026-11'));
        $this->assertSame(5, Finances::daysInMonth('2026-11-28', '2026-12-05', '2026-12'));
        $this->assertSame(0, Finances::daysInMonth('2026-10-01', '2026-10-03', '2026-11'));
    }
}
