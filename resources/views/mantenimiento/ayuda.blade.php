{{-- Ayuda "¿Qué es esto?": qué es, por qué se pide y de dónde sale (norma o ley). Sin datos no muestra nada inventado. --}}
@if(($que ?? '') !== '' || ($porque ?? '') !== '' || ($fuente ?? '') !== '')
<details class="small text-body-secondary mt-1 ayuda-mant"><summary class="text-primary" style="cursor:pointer"><i class="bi bi-question-circle"></i> ¿Qué es esto?</summary>
<div class="border-start border-3 border-info ps-2 mt-1">@if($que ?? '')<div><strong>Qué es:</strong> {{ $que }}</div>@endif @if($porque ?? '')<div><strong>Por qué se pide:</strong> {{ $porque }}</div>@endif @if($fuente ?? '')<div><strong>Fuente:</strong> {{ $fuente }}</div>@endif</div></details>
@endif
