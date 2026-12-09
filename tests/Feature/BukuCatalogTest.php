<?php

namespace Tests\Feature;

use App\Models\Buku;
use App\Models\Kategori;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BukuCatalogTest extends TestCase
{
    use RefreshDatabase;

    private function seedCatalog(): array
    {
        $pemrograman = Kategori::create(['nama' => 'Pemrograman']);
        $basisData = Kategori::create(['nama' => 'Basis Data']);

        $bk1 = Buku::create([
            'kode' => 'BK001',
            'judul' => 'Dasar PHP',
            'kategori_id' => $pemrograman->id,
        ]);

        $bk2 = Buku::create([
            'kode' => 'BK002',
            'judul' => 'Belajar Laravel',
            'kategori_id' => $pemrograman->id,
        ]);

        return [$pemrograman, $basisData, $bk1, $bk2];
    }

    public function test_pembaca_cari_laravel_hanya_menampilkan_bk002_tanpa_kolom_aksi(): void
    {
        $this->seedCatalog();
        $pembaca = User::factory()->create(['role' => 'pembaca']);

        $response = $this->actingAs($pembaca)->get('/buku?cari=Laravel');

        $response->assertOk()
            ->assertSee('BK002')
            ->assertSee('Belajar Laravel')
            ->assertDontSee('BK001')
            ->assertDontSee('Dasar PHP')
            ->assertDontSee('<th>Aksi</th>', false)
            ->assertDontSee('Tambah Buku')
            ->assertDontSee('Ubah')
            ->assertDontSee('Hapus');
    }

    public function test_admin_cari_laravel_hanya_menampilkan_bk002_dengan_kolom_aksi(): void
    {
        $this->seedCatalog();
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->get('/buku?cari=Laravel');

        $response->assertOk()
            ->assertSee('BK002')
            ->assertSee('Belajar Laravel')
            ->assertDontSee('BK001')
            ->assertSee('<th>Aksi</th>', false)
            ->assertSee('Tambah Buku')
            ->assertSee('Ubah')
            ->assertSee('Hapus');
    }

    public function test_filter_kategori_menampilkan_buku_sesuai_kategori(): void
    {
        [$pemrograman, $basisData] = $this->seedCatalog();
        $pembaca = User::factory()->create(['role' => 'pembaca']);

        $this->actingAs($pembaca)
            ->get('/buku?kategori_id='.$pemrograman->id)
            ->assertOk()
            ->assertSee('BK001')
            ->assertSee('BK002');

        $this->actingAs($pembaca)
            ->get('/buku?kategori_id='.$basisData->id)
            ->assertOk()
            ->assertDontSee('BK001')
            ->assertDontSee('BK002')
            ->assertSee('Buku tidak ditemukan.');
    }

    public function test_cari_kosong_menampilkan_semua_buku_tanpa_error(): void
    {
        $this->seedCatalog();
        $pembaca = User::factory()->create(['role' => 'pembaca']);

        $this->actingAs($pembaca)
            ->get('/buku?cari=')
            ->assertOk()
            ->assertSessionHasNoErrors()
            ->assertSee('BK001')
            ->assertSee('BK002');
    }

    public function test_pencarian_tidak_cocok_menampilkan_pesan_kosong(): void
    {
        $this->seedCatalog();
        $admin = User::factory()->create(['role' => 'admin']);
        $pembaca = User::factory()->create(['role' => 'pembaca']);

        $this->actingAs($admin)
            ->get('/buku?cari=TidakAda')
            ->assertOk()
            ->assertSee('Buku tidak ditemukan.')
            ->assertSee('colspan="4"', false);

        $this->actingAs($pembaca)
            ->get('/buku?cari=TidakAda')
            ->assertOk()
            ->assertSee('Buku tidak ditemukan.')
            ->assertSee('colspan="3"', false);
    }

    public function test_pencarian_karakter_html_di_escape_oleh_blade(): void
    {
        $this->seedCatalog();
        $pembaca = User::factory()->create(['role' => 'pembaca']);

        $response = $this->actingAs($pembaca)->get('/buku?cari='.urlencode('<b>'));

        $response->assertOk()
            ->assertSee('value="&lt;b&gt;"', false)
            ->assertDontSee('value="<b>"', false)
            ->assertSee('Buku tidak ditemukan.');
    }

    public function test_input_filter_tidak_valid_ditolak_validasi_tanpa_error_500(): void
    {
        $this->seedCatalog();
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->from('/buku')
            ->followingRedirects()
            ->get('/buku?cari='.str_repeat('a', 101))
            ->assertOk()
            ->assertSee('The cari field must not be greater than 100 characters.');

        $this->actingAs($admin)
            ->from('/buku')
            ->followingRedirects()
            ->get('/buku?kategori_id=999')
            ->assertOk()
            ->assertSee('The selected kategori id is invalid.');
    }

    public function test_pembaca_ditolak_403_pada_seluruh_route_tulis(): void
    {
        [$pemrograman, , $bk1] = $this->seedCatalog();
        $pembaca = User::factory()->create(['role' => 'pembaca']);

        $this->actingAs($pembaca)->get('/buku/create')->assertForbidden();

        $this->actingAs($pembaca)->post('/buku', [
            'kode' => 'BK999',
            'judul' => 'Buku Ilegal',
            'kategori_id' => $pemrograman->id,
        ])->assertForbidden();

        $this->actingAs($pembaca)->get("/buku/{$bk1->id}/edit")->assertForbidden();

        $this->actingAs($pembaca)->put("/buku/{$bk1->id}", [
            'kode' => 'BK001',
            'judul' => 'Diubah Pembaca',
            'kategori_id' => $pemrograman->id,
        ])->assertForbidden();

        $this->actingAs($pembaca)->delete("/buku/{$bk1->id}")->assertForbidden();

        $this->assertDatabaseCount('bukus', 2);
        $this->assertDatabaseHas('bukus', ['id' => $bk1->id, 'judul' => 'Dasar PHP']);
    }

    public function test_admin_dapat_crud_dan_kode_duplikat_ditolak(): void
    {
        [$pemrograman, $basisData, $bk1, $bk2] = $this->seedCatalog();
        $admin = User::factory()->create(['role' => 'admin']);

        // Kode duplikat ditolak validasi unique
        $this->actingAs($admin)
            ->from('/buku/create')
            ->post('/buku', [
                'kode' => 'BK001',
                'judul' => 'Duplikat PHP',
                'kategori_id' => $pemrograman->id,
            ])
            ->assertRedirect('/buku/create')
            ->assertSessionHasErrors('kode');

        $this->assertDatabaseCount('bukus', 2);

        // Tambah buku valid
        $this->actingAs($admin)
            ->post('/buku', [
                'kode' => 'BK003',
                'judul' => 'SQL Lanjut',
                'kategori_id' => $basisData->id,
            ])
            ->assertRedirect(route('buku.index'))
            ->assertSessionHas('status', 'Buku ditambahkan.');

        $bk3 = Buku::where('kode', 'BK003')->firstOrFail();

        // Ubah buku valid
        $this->actingAs($admin)
            ->put("/buku/{$bk3->id}", [
                'kode' => 'BK003',
                'judul' => 'SQL Lanjut Edisi 2',
                'kategori_id' => $basisData->id,
            ])
            ->assertRedirect(route('buku.index'))
            ->assertSessionHas('status', 'Buku diperbarui.');

        $this->assertDatabaseHas('bukus', ['id' => $bk3->id, 'judul' => 'SQL Lanjut Edisi 2']);

        // Hapus buku uji: buku hilang, kategori tetap ada
        $this->actingAs($admin)
            ->delete("/buku/{$bk3->id}")
            ->assertRedirect(route('buku.index'))
            ->assertSessionHas('status', 'Buku dihapus.');

        $this->assertDatabaseMissing('bukus', ['id' => $bk3->id]);
        $this->assertDatabaseHas('kategoris', ['id' => $basisData->id, 'nama' => 'Basis Data']);
        $this->assertDatabaseHas('bukus', ['id' => $bk1->id]);
        $this->assertDatabaseHas('bukus', ['id' => $bk2->id]);
    }

    public function test_tamu_diarahkan_ke_login_saat_mengakses_buku(): void
    {
        $this->get('/buku?cari=Laravel')->assertRedirectToRoute('login');
    }
}
