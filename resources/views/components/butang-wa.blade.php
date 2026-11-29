@props(['href', 'label' => null, 'tajuk' => 'Hantar WhatsApp'])
{{-- Pautan wa.me (tiada API): buka WhatsApp dengan mesej siap ditulis; pengguna tekan Hantar sendiri. --}}
<a href="{{ $href }}" target="_blank" rel="noopener" title="{{ $tajuk }}" aria-label="{{ $tajuk }}" {{ $attributes->class([$label ? 'btn sm wa' : 'mini wa']) }}>
  <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20l1.3-3.9A8 8 0 1112 20a8 8 0 01-4.1-1.1L4 20z"/><path d="M9 9.5c0 3 2.5 5.5 5.5 5.5l1-1.6-2-1-1 .8a4 4 0 01-1.7-1.7l.8-1-1-2L9 9.5z"/></svg>
  @if($label)<span>{{ $label }}</span>@endif
</a>
