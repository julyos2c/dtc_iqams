<x-student-layout title="Account Settings">
    <div class="space-y-6">
        <section class="border border-slate-200 bg-white p-6">
            <div class="mb-5 flex items-center gap-3"><span class="grid h-10 w-10 place-items-center rounded-xl bg-teal-100 text-teal-800"><x-heroicon-o-lock-closed class="h-5 w-5" /></span><div><h2 class="font-sans font-semibold">Change password</h2><p class="mt-1 text-sm text-slate-500">Confirm your current password before choosing a new one.</p></div></div>
            <form method="POST" action="{{ route('student.password') }}" class="mt-6 space-y-4">@csrf @method('PUT')
                <x-password-input id="current_password" name="current_password" label="Current password"
                    autocomplete="current-password" required :error-messages="$errors->passwordUpdate->get('current_password')"
                    class="mt-1 rounded-xl border-slate-300" />
                <x-password-input id="password" name="password" label="New password"
                    autocomplete="new-password" required :error-messages="$errors->passwordUpdate->get('password')"
                    class="mt-1 rounded-xl border-slate-300" />
                <x-password-input id="password_confirmation" name="password_confirmation" label="Confirm new password"
                    autocomplete="new-password" required class="mt-1 rounded-xl border-slate-300" />
                <button class="rounded-lg bg-teal-700 px-5 py-2.5 text-sm font-semibold text-white">Change
                    password</button>
            </form>
        </section>
        <section class="border border-slate-200 bg-white p-6"><div class="mb-5 flex items-center gap-3"><span class="grid h-10 w-10 place-items-center rounded-xl bg-teal-100 text-teal-800"><x-heroicon-o-bell-alert class="h-5 w-5" /></span><div><h2 class="font-sans font-semibold">Notification preferences</h2><p class="mt-1 text-sm text-slate-500">Choose which account updates you receive.</p></div></div><x-notification-preferences /></section>
    </div>
</x-student-layout>
