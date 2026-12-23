<?php

namespace Tests\Feature;

use PHPUnit\Framework\TestCase;
use Tests\Support\ApiClient;

/**
 * Registrasi akun baru (URS 1.1). Akun baru statusnya "Pending" sampai
 * diaktivasi Administrator -- jadi abis submit, percobaan auto-login internal
 * bakal ditolak dengan pesan "not active", itu justru tandanya sukses
 * (row ke-insert), bukan gagal.
 *
 * Round 19 Agustus 2026: form registrasi TIDAK LAGI ngasih pilihan role --
 * selalu dipaksa Operator Produksi (role_id 5) di server (IndexController::register()),
 * gak peduli value apa yang dikirim lewat request yang dimanipulasi. Naikkan
 * role dilakukan superadmin manual
 * lewat menu Users setelah akun diaktivasi. Dites dengan tetap ngirim role_id
 * 1/2/3 (simulasi percobaan tampering) untuk buktiin server-side override-nya
 * jalan, bukan cuma UI yang disembunyiin.
 */
class RegistrationTest extends TestCase
{
    public static function roleIdProvider(): array
    {
        return array(
            'coba kirim administrator (role 1)' => array(1),
            'coba kirim manager (role 2)' => array(2),
            'coba kirim supervisor (role 3)' => array(3),
			'kirim staff (role 4)' => array(4),
			'kirim operator (role 5)' => array(5),
        );
    }

    /** @dataProvider roleIdProvider */
    public function test_registrasi_akun_baru_sukses_tapi_belum_aktif(int $roleId): void
    {
        $anon = new ApiClient();
        $username = $this->randomNikUsername();

        $resp = $anon->postWithCsrfFrom('index/register', 'index/register', array(
            'nama' => "Test PHPUnit Registration role $roleId",
            'email' => $username . '@example.test',
            'username' => $username,
            'area' => 'Filling',
            'mesin' => 'SIG',
            'password' => 'TestPU@1',
            'confirm_password' => 'TestPU@1',
            'user_role_id' => (string) $roleId,
            'pict' => 'uploads/photos/dummy.png',
        ));

        $body = (string) $resp->getBody();
		$this->assertStringContainsString('menunggu aktivasi oleh administrator', strtolower($body), "role $roleId: registrasi harusnya sukses insert row tapi status Pending (belum bisa login)");

		// Cari akun test ini & pastikan role_id-nya KEPAKSA jadi 5 (Operator),
        // gak peduli role_id apa yang dikirim di form -- baru hapus.
        $admin = (new ApiClient())->loginAs('administrator');
        $list = (string) $admin->get('users?search=' . $username)->getBody();
        if (preg_match('#/users/view/(\d+)#', $list, $m)) {
            $view = (string) $admin->get('users/view/' . $m[1])->getBody();
			$this->assertStringContainsString('data-value="5"', $view, "role $roleId yang dikirim harusnya diabaikan server, akun baru harus selalu jadi role_id 5 (Operator Produksi)");
            $admin->deleteWithCsrf('users/view/' . $m[1], 'users/delete/' . $m[1]);
        }
    }

    public function test_username_bukan_format_nik_ditolak(): void
    {
        $anon = new ApiClient();
        // NIK boleh campur huruf+angka (format pabrik: 1-3 huruf prefix + 7-8 digit),
        // yang TETAP ditolak itu karakter non-alfanumerik (mis. tanda baca) atau
        // yang lebih dari 30 karakter.
        $username = 'AB-' . substr((string) time(), -7);

        $resp = $anon->postWithCsrfFrom('index/register', 'index/register', array(
            'nama' => 'Test PHPUnit Invalid NIK',
            'email' => strtolower(str_replace('-', '', $username)) . '@example.test',
            'username' => $username,
            'area' => 'Filling',
            'mesin' => 'SIG',
            'password' => 'TestPU@1',
            'confirm_password' => 'TestPU@1',
            'user_role_id' => '4',
            'pict' => 'uploads/photos/dummy.png',
        ));

        $body = (string) $resp->getBody();
        $this->assertStringContainsString('NIK', $body, 'Username dengan karakter non-alfanumerik harusnya ditolak dengan pesan format NIK, bukan sukses register');
		$this->assertStringNotContainsString('menunggu aktivasi oleh administrator', strtolower($body), 'Registrasi dengan username invalid harusnya GAGAL, bukan sukses insert row');
    }

    public static function nikLengthProvider(): array
    {
        return array(
            '11 karakter (format lama)' => array(str_repeat('1', 11), true),
            '15 karakter' => array('K' . str_repeat('2', 14), true),
            '20 karakter' => array(str_repeat('A1', 10), true),
            '30 karakter (batas maksimal)' => array(str_repeat('9', 30), true),
            '31 karakter (lewat batas)' => array(str_repeat('9', 31), false),
            'ada tanda hubung' => array('AB-1234567', false),
            'ada spasi' => array('AB 1234567', false),
            'kosong' => array('', false),
        );
    }

    /** @dataProvider nikLengthProvider */
    public function test_validasi_panjang_nik_sampai_30_karakter(string $username, bool $expected): void
    {
        require_once __DIR__ . '/../../helpers/Functions.php';
        $this->assertSame($expected, is_valid_nik_username($username));
    }

    public function test_registrasi_nik_15_digit_diterima(): void
    {
        $anon = new ApiClient();
        $username = 'K' . str_pad((string) random_int(0, 99999999999999), 14, '0', STR_PAD_LEFT);

        $resp = $anon->postWithCsrfFrom('index/register', 'index/register', array(
            'nama' => 'Test PHPUnit NIK 15 digit',
            'email' => strtolower($username) . '@example.test',
            'username' => $username,
            'area' => 'Filling',
            'mesin' => 'SIG',
            'password' => 'TestPU@1',
            'confirm_password' => 'TestPU@1',
            'user_role_id' => '5',
            'pict' => 'uploads/photos/dummy.png',
        ));
        $body = (string) $resp->getBody();
        $this->assertStringContainsString('menunggu aktivasi oleh administrator', strtolower($body), 'NIK 15 karakter harusnya diterima setelah batas dinaikkan ke 30');

        $admin = (new ApiClient())->loginAs('administrator');
        $list = (string) $admin->get('users?search=' . urlencode($username))->getBody();
        if (preg_match('#/users/view/(\d+)#', $list, $m)) {
            $admin->deleteWithCsrf('users/view/' . $m[1], 'users/delete/' . $m[1]);
        }
    }

    public function test_registrasi_nik_31_karakter_ditolak(): void
    {
        $anon = new ApiClient();
        $username = str_pad((string) random_int(0, 999999999), 31, '7', STR_PAD_LEFT);

        $resp = $anon->postWithCsrfFrom('index/register', 'index/register', array(
            'nama' => 'Test PHPUnit NIK 31 karakter',
            'email' => $username . '@example.test',
            'username' => $username,
            'area' => 'Filling',
            'mesin' => 'SIG',
            'password' => 'TestPU@1',
            'confirm_password' => 'TestPU@1',
            'user_role_id' => '5',
            'pict' => 'uploads/photos/dummy.png',
        ));
        $body = (string) $resp->getBody();
        $this->assertStringContainsString('maksimal 30 karakter', $body);
        $this->assertStringNotContainsString('menunggu aktivasi oleh administrator', strtolower($body));
    }

    private function randomNikUsername(): string
    {
        // Angka 11 digit -- valid juga di bawah regex alfanumerik baru (digit
        // adalah subset alfanumerik). Generate dari random biar gak collision antar test.
        return str_pad((string) random_int(0, 99999999999), 11, '0', STR_PAD_LEFT);
    }
}
