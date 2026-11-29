<?php

use App\Enums\Peranan;
use App\Livewire\ButiranProjek;
use App\Livewire\SenaraiBayaran;
use App\Livewire\SenaraiBelanja;
use App\Models\Belanja;
use App\Models\Projek;
use App\Support\HuraiSuara;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo('2026-11-29 10:00');
    $this->s = syarikatBaru();
    semasa()->tetapkan($this->s);
    $this->a = Projek::factory()->create(['kod' => 'PRJ-01', 'nama' => 'Alumglass Taman Melati', 'klien' => 'EN. ALI']);
    $this->b = Projek::factory()->create(['kod' => 'PRJ-03', 'nama' => 'Bina banglo Kuantan', 'klien' => 'PN. SITI']);
    $this->k = $this->a->tambahKerja(['nama' => 'Pasang alumglass bilik air Seremban', 'nilai' => 250]);
    $this->projek = Projek::with('kerja')->get();
    $this->kat = collect(config('dyno.kategori_lalai'));
});

function dengar($t, string $konteks = 'auto'): array
{
    return HuraiSuara::hurai($t, $konteks, test()->projek, test()->kat);
}

it('amaun: digit, RM, koma, ribu, k, perkataan', function (string $ayat, ?string $jangka) {
    expect(HuraiSuara::amaun(' '.$ayat.' '))->toBe($jangka);
})->with([
    ['beli simen 250 ringgit', '250.00'],
    ['RM 1,250.50 untuk cat', '1250.50'],
    ['terima 2 ribu', '2000.00'],
    ['1.5k upah', '1500.00'],
    ['seribu lima ratus', '1500.00'],
    ['dua ratus lima puluh ringgit', '250.00'],
    ['projek 3 beli paku 45', '45.00'],
    ['dua belas ribu', '12000.00'],
    ['tiada angka', null],
]);

it('perbelanjaan: kategori, projek dari nama, penerima, kaedah, semalam', function () {
    $r = dengar('Beli simen 250 ringgit projek alumglass taman melati kedai Ah Seng tunai semalam');
    expect($r)->toMatchArray([
        'jenis' => 'belanja', 'amaun' => '250.00', 'projek_id' => $this->a->id, 'kategori' => 'Material',
        'penerima' => 'KEDAI AH SENG', 'kaedah' => 'Tunai', 'tarikh' => '2026-11-28',
    ]);
});

it('bayaran: jenis dari ayat, kod projek, pembayar, deposit, transfer', function () {
    $r = dengar('Terima deposit 1.5 ribu daripada Encik Ahmad projek PRJ 3 transfer');
    expect($r)->toMatchArray([
        'jenis' => 'bayaran', 'amaun' => '1500.00', 'projek_id' => $this->b->id, 'pembayar' => 'ENCIK AHMAD',
        'jenis_bayaran' => 'Deposit', 'kaedah' => 'Pindahan Bank', 'tarikh' => '2026-11-29',
    ]);
});

it('kerja dikenal pasti dari nama kerja; konteks halaman menang', function () {
    $r = dengar('upah tukang 300 bilik air seremban', 'belanja');
    expect($r)->toMatchArray(['projek_id' => $this->a->id, 'kerja_id' => $this->k->id, 'kategori' => 'Upah pekerja', 'amaun' => '300.00']);

    // Nama pembayar = klien projek → projek itu dipilih
    expect(dengar('bayar 400 daripada Puan Siti', 'bayaran'))->toMatchArray(['jenis' => 'bayaran', 'pembayar' => 'PUAN SITI', 'projek_id' => $this->b->id]);
    expect(dengar('bayar 400 daripada Encik Zul', 'bayaran'))->toMatchArray(['projek_id' => null, 'pembayar' => 'ENCIK ZUL']);
});

it('butang suara: perbelanjaan diisi, tidak disimpan sehingga pengguna tekan Simpan', function () {
    $pemilik = ahli($this->s, Peranan::Pemilik);
    $lw = Livewire::actingAs($pemilik)->test(SenaraiBelanja::class)
        ->assertSee('Cakap')
        ->call('suara', 'beli simen 250 ringgit projek alumglass taman melati kedai Ah Seng')
        ->assertSet('borangBuka', true)->assertSet('bl.amaun', '250.00')->assertSet('bl.projek_id', $this->a->id)
        ->assertSet('bl.kategori', 'Material')->assertSet('bl.penerima', 'KEDAI AH SENG')->assertSee('Didengar');
    expect(Belanja::count())->toBe(0);

    $lw->call('simpan')->assertHasNoErrors()->assertSet('dengar', null);
    expect(Belanja::sole())->kategori->toBe('Material')->penerima->toBe('KEDAI AH SENG');
});

it('butang suara: bayaran di halaman Pembayaran dan di halaman projek (bayaran / belanja diteka)', function () {
    $pemilik = ahli($this->s, Peranan::Pemilik);
    Livewire::actingAs($pemilik)->test(SenaraiBayaran::class)
        ->call('suara', 'terima 1500 daripada Encik Ahmad projek PRJ 3 tunai')
        ->assertSet('b.projek_id', $this->b->id)->assertSet('b.amaun', '1500.00')->assertSet('b.pembayar', 'ENCIK AHMAD')
        ->assertSet('b.kaedah', 'Tunai');

    $lw = Livewire::actingAs($pemilik)->test(ButiranProjek::class, ['projek' => $this->a])
        ->call('suara', 'terima deposit 200 daripada Encik Ali')
        ->assertSet('rekod', 'bayaran')->assertSet('b.jenis', 'Deposit')->assertSet('b.amaun', '200.00')
        ->call('suara', 'upah tukang 300 bilik air seremban')
        ->assertSet('rekod', 'belanja')->assertSet('bl.kerja_id', $this->k->id)->assertSet('bl.kategori', 'Upah pekerja');
});

it('butang suara: akauntan tidak boleh rekod', function () {
    $akauntan = ahli($this->s, Peranan::Akauntan);
    Livewire::actingAs($akauntan)->test(ButiranProjek::class, ['projek' => $this->a])
        ->assertDontSee('Cakap')->call('suara', 'beli simen 10')->assertForbidden();
});
