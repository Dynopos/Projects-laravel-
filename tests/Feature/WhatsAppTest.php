<?php

use App\Enums\Peranan;
use App\Livewire\TetapanSyarikat;
use App\Models\Projek;
use App\Support\WhatsApp;
use Livewire\Livewire;

beforeEach(function () {
    $this->s = syarikatBaru(['nama' => 'FAIZ SUPIAN', 'sufiks' => ' GROUP']);
    semasa()->tetapkan($this->s);
    $this->pemilik = ahli($this->s, Peranan::Pemilik);
    $this->p = Projek::factory()->create(['kod' => 'FSG-01', 'nama' => 'Alumglass Taman Melati', 'klien' => 'EN. ALI', 'telefon' => '012-345 6789', 'nilai' => 650]);
    $this->b = $this->p->rekodBayaran($this->pemilik, ['jenis' => 'Deposit', 'amaun' => 400, 'tarikh' => '2026-11-20', 'kaedah' => 'Tunai']);
});

function teksWa(string $url): string
{
    parse_str(parse_url($url, PHP_URL_QUERY), $q);

    return $q['text'];
}

it('nombor Malaysia ditukar ke format antarabangsa', function (string $masuk, ?string $keluar) {
    expect(WhatsApp::nombor($masuk))->toBe($keluar);
})->with([['012-345 6789', '60123456789'], ['+60 11-2345 6789', '601123456789'], ['60198887777', '60198887777'], ['', null], ['123', null]]);

it('resit kepada klien: nombor projek, amaun, baki, nama syarikat', function () {
    $url = WhatsApp::resit($this->b, $this->p, $this->s, 40000, 65000);
    expect($url)->toStartWith('https://wa.me/60123456789?text=')
        ->and(teksWa($url))->toContain('Salam EN. ALI')->toContain('Deposit: *RM400.00*')->toContain('20/11/2026')
        ->toContain('Baki: *RM250.00*')->toContain('— FAIZ SUPIAN GROUP');
    expect(teksWa(WhatsApp::resit($this->b, $this->p, $this->s, 65000, 65000)))->toContain('dijelaskan sepenuhnya');
});

it('halaman projek & Pembayaran papar butang resit dan ingatkan baki kepada pengurusan', function () {
    $this->actingAs($this->pemilik)->get(urlSyarikat($this->s, '/projek/'.$this->p->id))
        ->assertSee('Ingatkan baki')->assertSee('https://wa.me/60123456789?text=', false);
    $this->actingAs($this->pemilik)->get(urlSyarikat($this->s, '/pembayaran'))
        ->assertSee('Hantar resit kepada klien melalui WhatsApp', false);
});

it('staf rekod bayaran Menunggu → butang maklumkan ke nombor WhatsApp pengurusan', function () {
    Livewire::actingAs($this->pemilik)->test(TetapanSyarikat::class)->set('maklumat.whatsapp', '019-888 7777')->call('simpanMaklumat')->assertHasNoErrors();
    expect($this->s->fresh()->whatsapp)->toBe('60198887777');

    $staf = ahli($this->s, Peranan::Staf, ['name' => 'Staf Ali']);
    semasa()->tetapkan($this->s->fresh());
    $this->p->tugaskan($staf);
    $m = $this->p->rekodBayaran($staf, ['jenis' => 'Bayaran Progres', 'amaun' => 250, 'pembayar' => 'PN. SITI']);

    $url = WhatsApp::maklum($m, $this->p, $this->s->fresh(), 'Staf Ali');
    expect($url)->toStartWith('https://wa.me/60198887777?text=')
        ->and(teksWa($url))->toContain('menunggu pengesahan')->toContain('RM250.00 daripada PN. SITI')->toContain('Staf Ali')->toContain('/projek/'.$this->p->id);

    $this->actingAs($staf)->get(urlSyarikat($this->s, '/projek/'.$this->p->id))
        ->assertSee('Maklumkan pengurusan melalui WhatsApp', false)->assertDontSee('Ingatkan baki');
});
