<?php

namespace App\Console\Commands;

use App\Models\BelanjaUmum;
use App\Models\Projek;
use App\Models\Syarikat;
use App\Observers\CatatAktiviti;
use App\Support\SyarikatSemasa;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Ruang demo di produksi: demo.<DYNO_DOMAIN> dengan data pembinaan rekaan dan empat
 * akaun (pemilik, pengurus, staf, akauntan @demo.test). Untuk tunjuk kepada bakal pelanggan.
 *
 *   php artisan dyno:demo                       # cipta / tetapkan kata laluan baharu (rawak)
 *   php artisan dyno:demo --kata-laluan=Demo2026! --set-semula   # padam data demo & isi semula
 */
class SyarikatDemo extends Command
{
    protected $signature = 'dyno:demo
        {--kata-laluan= : Kata laluan untuk keempat-empat akaun demo (min 8 aksara). Kosong = rawak}
        {--set-semula : Padam semua projek & perbelanjaan umum demo, kemudian isi semula data asal}';

    protected $description = 'Cipta atau set semula ruang demo (demo.<domain>) dengan akaun demo';

    public function handle(SyarikatSemasa $semasa): int
    {
        $kata = (string) ($this->option('kata-laluan') ?: Str::password(12, symbols: false));
        if (mb_strlen($kata) < 8 || strtolower($kata) === 'password') {
            $this->error('Kata laluan mesti sekurang-kurangnya 8 aksara dan bukan "password".');

            return self::FAILURE;
        }

        if ($this->option('set-semula')) {
            $semasa->tanpaSkop(function () use ($semasa) {
                if ($s = Syarikat::where('subdomain', 'demo')->first()) {
                    // Sebagai syarikat demo (log & RLS), tanpa satu log bagi setiap rekod.
                    $semasa->sebagai($s, fn () => CatatAktiviti::senyap(function () {
                        Projek::query()->get()->each->delete();     // bayaran, belanja, kerja ikut cascade
                        BelanjaUmum::query()->delete();
                    }));
                    $this->line('Data demo lama dipadam.');
                }
            });
        }

        $seeder = app(DatabaseSeeder::class);
        $seeder->kataLaluan = $kata;
        $seeder->run();

        $s = $semasa->tanpaSkop(fn () => Syarikat::where('subdomain', 'demo')->sole());
        $this->info('Ruang demo sedia: '.$s->url('/masuk'));
        $this->line('');
        $this->table(['Peranan', 'E-mel', 'Kata laluan'], [
            ['Pemilik', 'pemilik@demo.test', $kata], ['Pengurus', 'pengurus@demo.test', $kata],
            ['Staf', 'staf@demo.test', $kata], ['Akauntan', 'akauntan@demo.test', $kata],
        ]);

        return self::SUCCESS;
    }
}
