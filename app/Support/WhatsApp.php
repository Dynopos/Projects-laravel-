<?php

namespace App\Support;

use App\Models\Bayaran;
use App\Models\Projek;
use App\Models\Syarikat;

/**
 * Pautan "klik untuk WhatsApp" (wa.me) dengan mesej siap ditulis — tiada API, tiada kos.
 * Pengguna tekan butang → WhatsApp terbuka → semak → tekan Hantar sendiri.
 * Tanpa nombor sah: wa.me/?text= (pengguna pilih kenalan sendiri).
 */
class WhatsApp
{
    /** "012-345 6789" / "+60 12 345 6789" / "6012…" → "60123456789"; null jika tidak sah. */
    public static function nombor(?string $telefon): ?string
    {
        $n = preg_replace('/\D/', '', (string) $telefon);
        if (str_starts_with($n, '0')) {
            $n = '6'.$n;                          // nombor tempatan Malaysia
        }

        return strlen($n) >= 10 && strlen($n) <= 15 ? $n : null;
    }

    public static function pautan(?string $telefon, string $mesej): string
    {
        return 'https://wa.me/'.(self::nombor($telefon) ?? '').'?text='.rawurlencode($mesej);
    }

    /** Resit bayaran diterima → klien. Termasuk kedudukan kontrak terkini. */
    public static function resit(Bayaran $b, Projek $p, Syarikat $s, int $diterimaSen, int $nilaiSen): string
    {
        $kepada = $b->pembayar ?: $p->klien;
        $baki = max(0, $nilaiSen - $diterimaSen);
        $baris = [
            'Salam'.($kepada ? ' '.$kepada : '').',',
            '',
            'Terima kasih. Kami telah menerima bayaran berikut:',
            '• Projek: '.$p->nama.' ('.$p->kod.')',
            '• '.$b->jenis.': *'.Kiraan::rm(Kiraan::sen($b->amaun)).'*',
            '• Tarikh: '.($b->tarikh?->format('d/m/Y') ?? '-'),
        ];
        if ($b->kaedah || $b->ruj) {
            $baris[] = '• Kaedah: '.trim($b->kaedah.($b->ruj ? ' · '.$b->ruj : ''));
        }
        if ($nilaiSen > 0) {
            $baris[] = '';
            $baris[] = 'Jumlah diterima: '.Kiraan::rm($diterimaSen).' daripada '.Kiraan::rm($nilaiSen);
            $baris[] = $baki > 0 ? 'Baki: *'.Kiraan::rm($baki).'*' : 'Bayaran telah dijelaskan sepenuhnya. Terima kasih!';
        }
        $baris[] = '';
        $baris[] = '— '.$s->namaPenuh();

        return self::pautan($p->telefon, implode("\n", $baris));
    }

    /** Peringatan baki → klien. */
    public static function baki(Projek $p, Syarikat $s, int $diterimaSen, int $nilaiSen): string
    {
        return self::pautan($p->telefon, implode("\n", [
            'Salam'.($p->klien ? ' '.$p->klien : '').',',
            '',
            'Peringatan mesra untuk projek '.$p->nama.' ('.$p->kod.'):',
            '• Nilai kontrak: '.Kiraan::rm($nilaiSen),
            '• Telah dibayar: '.Kiraan::rm($diterimaSen),
            '• Baki: *'.Kiraan::rm(max(0, $nilaiSen - $diterimaSen)).'*',
            '',
            'Sila hubungi kami jika ada sebarang pertanyaan. Terima kasih.',
            '',
            '— '.$s->namaPenuh(),
        ]));
    }

    /** Bayaran Menunggu → pengurusan (nombor WhatsApp dalam Tetapan). */
    public static function maklum(Bayaran $b, Projek $p, Syarikat $s, ?string $oleh): string
    {
        return self::pautan($s->whatsapp, implode("\n", [
            '*Bayaran menunggu pengesahan*',
            '• Projek: '.$p->kod.' — '.$p->nama,
            '• '.$b->jenis.': '.Kiraan::rm(Kiraan::sen($b->amaun)).($b->pembayar ? ' daripada '.$b->pembayar : ''),
            '• Tarikh: '.($b->tarikh?->format('d/m/Y') ?? '-').($b->kaedah ? ' · '.$b->kaedah : '').($b->ruj ? ' · '.$b->ruj : ''),
            $oleh ? '• Direkod oleh: '.$oleh : '',
            '',
            'Sahkan di: '.$s->url('/projek/'.$p->id),
        ]));
    }
}
