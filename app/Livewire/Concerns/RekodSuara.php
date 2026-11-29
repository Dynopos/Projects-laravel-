<?php

namespace App\Livewire\Concerns;

use App\Models\KategoriBelanja;
use App\Models\Projek;
use App\Support\HuraiSuara;
use Illuminate\Support\Collection;

/**
 * Butang 🎤: ayat yang dicakap → borang bayaran / perbelanjaan yang sudah diisi.
 * Tidak menyimpan apa-apa — pengguna semak dan tekan Simpan sendiri.
 */
trait RekodSuara
{
    /** Ayat terakhir yang didengar, dipapar di atas borang supaya pengguna boleh semak. */
    public ?string $dengar = null;

    /** @param Collection<int, Projek> $projek projek yang pengguna boleh rekod */
    protected function huraiSuara(string $teks, string $konteks, Collection $projek): array
    {
        $teks = mb_substr(trim($teks), 0, 500);
        $this->dengar = $teks;

        return HuraiSuara::hurai($teks, in_array($konteks, ['bayaran', 'belanja'], true) ? $konteks : 'auto',
            $projek->loadMissing('kerja:id,projek_id,syarikat_id,nama'), KategoriBelanja::orderBy('susunan')->pluck('nama'));
    }

    /** Isi medan yang dikenal pasti sahaja; selebihnya kekal nilai lalai borang. */
    protected static function isi(array $borang, array $nilai): array
    {
        return [...$borang, ...array_filter($nilai, fn ($v) => $v !== null && $v !== '')];
    }
}
