@props(['teks'])
@if($teks)
  <div class="didengar" role="status"><b>🎤 Didengar:</b> “{{ $teks }}” <span>— semak medan di bawah, betulkan jika perlu, kemudian tekan Simpan.</span></div>
@endif
