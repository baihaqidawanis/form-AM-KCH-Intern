<?php

namespace Tests\Feature;

use PHPUnit\Framework\TestCase;
use Tests\Support\ApiClient;

require_once __DIR__ . '/../../helpers/AmMachineCatalog.php';
require_once __DIR__ . '/../../helpers/AmLeaderboard.php';

/**
 * Leaderboard AM: peringkat pelaksana per area dengan filter mingguan/bulanan.
 */
class LeaderboardTest extends TestCase
{
    public function test_leaderboard_bisa_diakses_semua_role(): void
    {
        foreach (array('administrator', 'manager', 'supervisor', 'operator') as $role) {
            $client = (new ApiClient())->loginAs($role);
            $resp = $client->get('leaderboard');
            $body = (string) $resp->getBody();
            $this->assertSame(200, $resp->getStatusCode(), "$role harusnya bisa buka Leaderboard");
            $this->assertStringContainsString('Leaderboard AM', $body);
            $this->assertStringNotContainsString('Fatal error', $body);
        }
    }

    public function test_menu_leaderboard_muncul_di_sidebar(): void
    {
        $client = (new ApiClient())->loginAs('operator');
        $body = (string) $client->get('home')->getBody();
        $this->assertStringContainsString('Leaderboard AM', $body);
    }

    public function test_filter_bulanan_dan_area_dirender(): void
    {
        $client = (new ApiClient())->loginAs('supervisor');
        $body = (string) $client->get('leaderboard?period=month&month=2026-11&area=Filling')->getBody();
        $this->assertStringContainsString('November 2026', $body);
        $this->assertMatchesRegularExpression('/<option value="Filling" selected>/', $body);
        $this->assertStringContainsString('type="month"', $body);
    }

    public function test_parameter_ngasal_tidak_bikin_error(): void
    {
        $client = (new ApiClient())->loginAs('operator');
        $resp = $client->get('leaderboard?period=year&week=abc&area=%3Cscript%3E&page=-3');
        $body = (string) $resp->getBody();
        $this->assertSame(200, $resp->getStatusCode());
        $this->assertStringNotContainsString('<script>alert', $body);
        $this->assertStringContainsString('type="week"', $body, 'Periode tidak dikenal kembali ke mingguan');
    }

    public function test_rentang_minggu_iso_senin_sampai_minggu(): void
    {
        $f = \AmLeaderboard::resolveFilters(array('period' => 'week', 'week' => '2026-W50'), '2026-12-09');
        $this->assertSame('2026-12-07', $f['start']);
        $this->assertSame('2026-12-13', $f['end']);
        $this->assertSame('2026-W49', $f['prev']);
        $this->assertTrue($f['is_current']);
    }

    public function test_rentang_bulan_dan_pergantian_tahun(): void
    {
        $f = \AmLeaderboard::resolveFilters(array('period' => 'month', 'month' => '2026-12'), '2026-12-09');
        $this->assertSame('2026-12-01', $f['start']);
        $this->assertSame('2026-12-31', $f['end']);
        $this->assertSame('2027-01', $f['next']);
        $this->assertSame('Desember 2026', $f['label']);

        $w = \AmLeaderboard::resolveFilters(array('period' => 'week', 'week' => '2026-W53'), '2026-12-09');
        $this->assertSame('2026-12-28', $w['start']);
        $this->assertSame('2027-W01', $w['next']);
    }

    public function test_area_tidak_dikenal_dianggap_semua_area(): void
    {
        $f = \AmLeaderboard::resolveFilters(array('area' => 'Gudang'), '2026-12-09');
        $this->assertSame('', $f['area']);
    }

    public function test_poin_sama_dapat_peringkat_sama(): void
    {
        $rows = \AmLeaderboard::assignRanks(array(
            array('points' => 9), array('points' => 7), array('points' => 7), array('points' => 3),
        ));
        $this->assertSame(array(1, 2, 2, 4), array_column($rows, 'rank'));
    }
}
