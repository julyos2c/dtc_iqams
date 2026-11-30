@php
    $user = auth()->user();
    $optional = \App\Services\NotificationPreferences::settings($user);
    $required = \App\Services\NotificationPreferences::required($user);
@endphp
<section aria-labelledby="notification-preferences" class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm sm:p-8">
    <h2 id="notification-preferences" class="text-lg font-semibold text-slate-900">Notification preferences</h2>
    <p class="mt-1 text-sm text-slate-600">{{ $optional->isEmpty() ? 'All notifications for your account are required.' : 'Choose which optional updates appear in your notification bell.' }}</p>
    @if ($optional->isNotEmpty())
        <form method="POST" action="{{ route($user->isAdmin() ? 'admin.notification-preferences' : 'notification-preferences') }}" class="mt-5">
            @csrf @method('PATCH')
            <fieldset class="space-y-2">
                <legend class="mb-2 text-sm font-semibold text-slate-900">Optional in-app notifications</legend>
                @foreach ($optional as $key => $option)
                    <label class="flex items-center gap-3 rounded-lg border border-slate-200 px-4 py-3 text-sm text-slate-800">
                        <input type="hidden" name="preferences[{{ $key }}]" value="0">
                        <input type="checkbox" name="preferences[{{ $key }}]" value="1" @checked($option['enabled']) class="rounded border-slate-300 text-teal-700 focus:ring-teal-600">
                        {{ $option['label'] }}
                    </label>
                @endforeach
            </fieldset>
            <x-input-error :messages="$errors->get('preferences')" class="mt-2" />
            <div class="mt-4"><x-primary-button>Save preferences</x-primary-button></div>
            @if (session('status') === 'notification-preferences-saved')
                <p role="status" class="mt-2 text-sm text-teal-700">Notification preferences saved.</p>
            @endif
        </form>
    @endif
    @foreach ($required as $group => $labels)
        <h3 class="mb-1 mt-5 text-sm font-semibold text-slate-900">{{ $group }}</h3>
        <ul class="divide-y divide-slate-100">
            @foreach ($labels as $label)
                <li class="flex items-center justify-between gap-4 py-2 text-sm text-slate-700">
                    <span>{{ $label }}</span><span class="text-xs font-medium text-slate-500">Required</span>
                </li>
            @endforeach
        </ul>
    @endforeach
</section>
