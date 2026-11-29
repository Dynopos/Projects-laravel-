@props(['contoh' => 'beli simen 250 ringgit projek alumglass'])
{{-- Cakap → $wire.suara(teks) → borang diisi untuk disemak. Pengecaman suara pelayar (ms-MY); tiada = taip. --}}
<button type="button" class="btn suara" x-data="suaraDyno(@js($contoh))" x-on:click="mula()" :class="{ 'dengar': dengar }"
  :aria-pressed="dengar.toString()" title="Rekod dengan suara">
  <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0014 0M12 18v3"/></svg>
  <span x-text="dengar ? 'Mendengar… tekan untuk henti' : 'Cakap'">Cakap</span>
</button>
