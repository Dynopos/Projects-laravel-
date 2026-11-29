<?php

namespace App\Support;

use App\Models\Projek;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Tukar ayat yang dicakap (Web Speech API, ms-MY) kepada medan borang bayaran / perbelanjaan.
 *
 *   "beli simen 250 ringgit projek alumglass kedai Ah Seng"   → belanja, Material, 250, projek, penerima
 *   "terima 1.5 ribu daripada Encik Ali projek PRJ-03 tunai"  → bayaran, 1500, pembayar, kaedah
 *
 * Berasaskan peraturan — tiada AI, tiada kunci API. Hasil SENTIASA disemak pengguna dalam
 * borang sebelum disimpan; medan yang tidak dapat dikenal pasti dibiarkan kosong.
 */
class HuraiSuara
{
    /** Kata kunci → kategori lalai syarikat (dipadan dengan nama kategori sebenar jika wujud). */
    private const KATEGORI = [
        'Material' => ['simen', 'besi', 'pasir', 'batu', 'bata', 'kayu', 'cat', 'jubin', 'tile', 'paip', 'wayar', 'kaca', 'aluminium', 'alumglass', 'bahan', 'material', 'konkrit', 'zink', 'skru', 'paku', 'plywood', 'gypsum'],
        'Upah pekerja' => ['upah', 'gaji', 'pekerja', 'tukang', 'buruh', 'kontrak kerja'],
        'Subkontraktor' => ['subkon', 'sub kon', 'subkontraktor', 'kontraktor kecil'],
        'Pengangkutan' => ['minyak', 'petrol', 'diesel', 'lori', 'tol', 'hantar', 'pengangkutan', 'transport', 'grab', 'parking'],
        'Peralatan' => ['sewa', 'mesin', 'alat', 'peralatan', 'jentera', 'kren', 'scaffold', 'perancah', 'genset'],
    ];

    private const KATA_BAYARAN = '/\b(terima|diterima|dapat|masuk|deposit|bayaran (?:dari|daripada)|klien bayar|customer bayar|pelanggan bayar|bayar (?:dari|daripada))\b/u';

    private const KATA_BELANJA = '/\b(beli|belanja|keluar|bayar (?:kepada|ke|kat|upah|gaji|sewa|minyak)|kos|perbelanjaan)\b/u';

    /**
     * @param  'auto'|'bayaran'|'belanja'  $konteks  halaman asal; 'auto' = teka dari ayat
     * @param  Collection<int, Projek>  $projek  projek yang pengguna boleh rekod
     * @param  Collection<int, string>  $kategori  nama kategori perbelanjaan syarikat
     * @return array{jenis: string, amaun: ?string, projek_id: ?int, kerja_id: ?int, kategori: ?string, pembayar: ?string, penerima: ?string, kaedah: ?string, tarikh: string, jenis_bayaran: ?string, nota: string}
     */
    public static function hurai(string $teks, string $konteks, Collection $projek, Collection $kategori): array
    {
        $asal = trim(preg_replace('/\s+/u', ' ', $teks));
        $t = ' '.mb_strtolower($asal).' ';

        $jenis = match (true) {
            $konteks !== 'auto' => $konteks,
            (bool) preg_match(self::KATA_BAYARAN, $t) => 'bayaran',
            default => 'belanja',
        };

        [$p, $kerja] = self::projek($t, $projek);

        return [
            'jenis' => $jenis,
            'amaun' => self::amaun($t),
            'projek_id' => $p?->id,
            'kerja_id' => $kerja,
            'kategori' => $jenis === 'belanja' ? self::kategori($t, $kategori) : null,
            'pembayar' => $jenis === 'bayaran' ? self::nama($asal, ['daripada', 'dari']) : null,
            'penerima' => $jenis === 'belanja' ? self::nama($asal, ['kepada', 'kat kedai', 'di kedai', 'kedai', 'dari kedai', 'daripada', 'dari']) : null,
            'kaedah' => self::kaedah($t),
            'tarikh' => self::tarikh($t),
            'jenis_bayaran' => $jenis === 'bayaran' ? self::jenisBayaran($t) : null,
            'nota' => Str::limit($asal, 500, ''),
        ];
    }

    /** "250", "RM 1,250.50", "2 ribu", "1.5k", "seribu", "dua ribu lima ratus" → "2500.00" */
    public static function amaun(string $t): ?string
    {
        $t = str_replace(['rm ', 'rm'], ' ', $t);
        $nombor = ['satu' => 1, 'se' => 1, 'dua' => 2, 'tiga' => 3, 'empat' => 4, 'lima' => 5, 'enam' => 6, 'tujuh' => 7, 'lapan' => 8, 'sembilan' => 9, 'sepuluh' => 10];

        // Angka digit, pilihan dengan pengganda: "2 ribu", "1.5k", "3 juta", "2,500"
        if (preg_match_all('/(\d[\d,]*(?:\.\d+)?)\s*(ribu|k\b|juta|ratus)?/u', $t, $m, PREG_SET_ORDER)) {
            $terbaik = null;
            foreach ($m as $x) {
                $n = (float) str_replace(',', '', $x[1]);
                $n *= match ($x[2] ?? '') {
                    'ribu', 'k' => 1000, 'juta' => 1000000, 'ratus' => 100, default => 1
                };
                // Langkau nombor projek ("projek 3", "prj-03") dan tarikh ("10/11")
                $sebelum = mb_substr($t, max(0, mb_strpos($t, $x[0]) - 8), 8);
                if (preg_match('/(projek|prj|kerja|no\.?|unit|lot)[\s-]*$/u', $sebelum) || $n <= 0) {
                    continue;
                }
                $terbaik = max($terbaik ?? 0, $n);
            }
            if ($terbaik) {
                return number_format($terbaik, 2, '.', '');
            }
        }

        // Perkataan: "seribu lima ratus", "dua ratus lima puluh", "dua belas ribu"
        $jumlah = $kumpul = $digit = 0;
        $ada = false;
        foreach (preg_split('/\s+/u', preg_replace('/\b(se)(ribu|ratus|puluh|belas)\b/u', 'satu $2', $t)) as $w) {
            if (isset($nombor[$w])) {
                $digit += $nombor[$w];
                $ada = true;
            } elseif ($w === 'belas') {
                $kumpul += $digit + 10;
                $digit = 0;
            } elseif ($w === 'puluh') {
                $kumpul += $digit * 10;
                $digit = 0;
            } elseif ($w === 'ratus') {
                $kumpul += max(1, $digit) * 100;
                $digit = 0;
            } elseif ($w === 'ribu') {
                $jumlah += max(1, $kumpul + $digit) * 1000;
                $kumpul = $digit = 0;
            }
        }
        $jumlah += $kumpul + $digit;

        return $ada && $jumlah > 0 ? number_format($jumlah, 2, '.', '') : null;
    }

    /** @return array{0: ?Projek, 1: ?int} projek + kerja (jika nama kerja disebut) */
    private static function projek(string $t, Collection $projek): array
    {
        // Kod: "prj 03", "PRJ-3", "fsg 1", "projek nombor 3"
        foreach ($projek as $p) {
            if (preg_match('/^([a-z]+)-?0*(\d+)$/i', $p->kod, $k)
                && preg_match('/\b'.preg_quote(mb_strtolower($k[1]), '/').'[\s-]*0*'.$k[2].'\b/u', $t)) {
                return [$p, self::kerja($t, $p)];
            }
        }
        if (preg_match('/\bprojek (?:nombor |no\.? )?0*(\d+)\b/u', $t, $m)) {
            $p = $projek->first(fn ($p) => preg_match('/0*'.$m[1].'$/', $p->kod));
            if ($p) {
                return [$p, self::kerja($t, $p)];
            }
        }

        // Nama: projek yang paling banyak perkataan penting (≥ 4 huruf) disebut
        $terbaik = null;
        $skor = 0;
        foreach ($projek as $p) {
            $s = self::skorNama($t, $p->nama.' '.$p->klien) + 2 * $p->kerja->sum(fn ($k) => self::skorNama($t, $k->nama));
            if ($s > $skor) {
                [$terbaik, $skor] = [$p, $s];
            }
        }

        return $terbaik ? [$terbaik, self::kerja($t, $terbaik)] : [null, null];
    }

    private static function kerja(string $t, Projek $p): ?int
    {
        $k = $p->kerja->sortByDesc(fn ($k) => self::skorNama($t, $k->nama))->first();

        return $k && self::skorNama($t, $k->nama) > 0 ? $k->id : null;
    }

    private static function skorNama(string $t, string $nama): int
    {
        $abai = ['rumah', 'projek', 'kerja', 'pasang', 'tingkat', 'fasa', 'unit', 'encik', 'puan', 'sdn', 'bhd'];

        return collect(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($nama)))
            ->filter(fn ($w) => mb_strlen($w) >= 4 && ! in_array($w, $abai, true))
            ->unique()->filter(fn ($w) => str_contains($t, ' '.$w))->count();
    }

    private static function kategori(string $t, Collection $kategori): ?string
    {
        // Nama kategori syarikat disebut terus ("kategori elektrik", "elektrik")
        foreach ($kategori as $k) {
            if (str_contains($t, ' '.mb_strtolower($k).' ')) {
                return $k;
            }
        }
        foreach (self::KATEGORI as $nama => $kata) {
            foreach ($kata as $w) {
                if (preg_match('/\b'.preg_quote($w, '/').'/u', $t)) {
                    return $kategori->first(fn ($k) => mb_strtolower($k) === mb_strtolower($nama)) ?? ($kategori->contains($nama) ? $nama : null);
                }
            }
        }

        return null;
    }

    /** Nama selepas kata depan ("daripada Encik Ali", "kepada kedai Ah Seng") sehingga kata kunci seterusnya. */
    private static function nama(string $asal, array $depan): ?string
    {
        $henti = 'projek|prj|kerja|rm|ringgit|sebanyak|amaun|tunai|cash|transfer|online|cek|duitnow|fpx|semalam|kelmarin|hari ini|untuk|bagi|kategori|\d';
        foreach ($depan as $d) {
            if (preg_match('/\b'.$d.'\s+(.+?)(?=\s+(?:'.$henti.')\b|\s*[\d,.]|$)/iu', $asal, $m)) {
                $n = trim($m[1], ' ,.');
                if ($n !== '' && mb_strlen($n) <= 120) {
                    return mb_strtoupper(str_starts_with($d, 'kedai') || str_contains($d, 'kedai') ? 'KEDAI '.$n : $n);
                }
            }
        }

        return null;
    }

    private static function kaedah(string $t): ?string
    {
        return match (true) {
            (bool) preg_match('/\b(tunai|cash|duit kertas)\b/u', $t) => 'Tunai',
            (bool) preg_match('/\b(duitnow|duit now|qr)\b/u', $t) => 'DuitNow',
            (bool) preg_match('/\b(fpx)\b/u', $t) => 'FPX',
            (bool) preg_match('/\b(cek|cheque)\b/u', $t) => 'Cek',
            (bool) preg_match('/\b(transfer|pindahan|online|bank in|bank-in|banking)\b/u', $t) => 'Pindahan Bank',
            default => null,
        };
    }

    private static function tarikh(string $t): string
    {
        $h = CarbonImmutable::today();

        return (match (true) {
            str_contains($t, 'kelmarin') || str_contains($t, 'semalam lusa') => $h->subDays(2),
            str_contains($t, 'semalam') => $h->subDay(),
            default => $h,
        })->toDateString();
    }

    private static function jenisBayaran(string $t): ?string
    {
        return match (true) {
            (bool) preg_match('/\b(deposit|pendahuluan|advance)\b/u', $t) => 'Deposit',
            (bool) preg_match('/\b(akhir|final|baki|full|penuh)\b/u', $t) => 'Bayaran Akhir',
            (bool) preg_match('/\b(progres|progress)\b/u', $t) => 'Bayaran Progres',
            default => null,
        };
    }
}
