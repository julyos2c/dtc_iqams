@props(['access' => null])

@php
    $tones = [
        'emerald' => 'text-emerald-700',
        'amber' => 'text-amber-700',
        'red' => 'text-red-700',
        'sky' => 'text-sky-700',
        'slate' => 'text-slate-500',
    ];
@endphp

@if ($access && $access['key'] !== 'active' && $access['key'] !== 'disabled')
    <span class="mt-1 block text-xs font-medium {{ $tones[$access['tone']] ?? 'text-slate-600' }}" data-account-access="{{ $access['key'] }}">{{ $access['label'] }}</span>
@endif
@if ($access && $access['delivery_label'])
    <span class="mt-0.5 block text-[11px] {{ $tones[$access['delivery_tone']] ?? 'text-slate-500' }}" data-email-delivery="{{ $access['delivery'] }}"
        title="Email status: {{ $access['delivery_label'] }} ({{ $access['delivery_at'] }}). Accepted by the mail server does not guarantee inbox delivery.">
        Email: {{ $access['delivery_label'] }} · {{ $access['delivery_at'] }}
    </span>
@endif
