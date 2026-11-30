<section>
    <header>
        <h2 class="text-lg font-medium text-gray-900">
            {{ __('Profile Information') }}
        </h2>

        <p class="mt-1 text-sm text-gray-600">
            {{ __("Update your account's profile information and email address.") }}
        </p>
    </header>

    <form id="send-verification" method="post" action="{{ route('verification.send') }}">
        @csrf
    </form>

    <form method="post" action="{{ route('profile.update') }}" enctype="multipart/form-data" class="mt-6 space-y-6" data-offline-sync="profile.update,profile.avatar" data-offline-fields="name,email"
        data-offline-original='@json(['name' => $user->name, 'email' => $user->email])' data-offline-avatar-path="{{ $user->avatar_path }}">
        @csrf
        @method('patch')

        <div x-data="{ preview: @js($user->avatar_url), fallback: @js($user->avatar_url) }" class="flex items-center gap-4">
            <div class="grid h-20 w-20 shrink-0 place-items-center overflow-hidden rounded-full bg-indigo-100 text-2xl font-semibold text-indigo-700">
                <template x-if="preview"><img :src="preview" alt="Admin profile photo preview" class="h-full w-full object-cover"></template>
                <span x-show="!preview">{{ strtoupper(substr($user->name, 0, 1)) }}</span>
            </div>
            <div>
                <x-input-label for="avatar" value="Profile photo" />
                <input id="avatar" name="avatar" type="file" accept="image/jpeg,image/png,image/webp"
                    @change="const file = $event.target.files[0]; preview = file ? URL.createObjectURL(file) : fallback"
                    class="mt-1 block w-full text-sm text-gray-600 file:mr-3 file:rounded-md file:border-0 file:bg-indigo-50 file:px-3 file:py-2 file:font-medium file:text-indigo-700 hover:file:bg-indigo-100">
                <p class="mt-1 text-xs text-gray-500">JPG, PNG, or WebP, up to 2 MB.</p>
                <x-input-error class="mt-2" :messages="$errors->get('avatar')" />
            </div>
        </div>

        <div>
            <x-input-label for="name" :value="__('Name')" />
            <x-text-input id="name" name="name" type="text" class="mt-1 block w-full" :value="old('name', $user->name)" required autofocus autocomplete="name" />
            <x-input-error class="mt-2" :messages="$errors->get('name')" />
        </div>

        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" name="email" type="email" class="mt-1 block w-full" :value="old('email', $user->email)" required autocomplete="username" />
            <x-input-error class="mt-2" :messages="$errors->get('email')" />

            @if ($user instanceof \Illuminate\Contracts\Auth\MustVerifyEmail && ! $user->hasVerifiedEmail())
                <div>
                    <p class="text-sm mt-2 text-gray-800">
                        {{ __('Your email address is unverified.') }}

                        <button form="send-verification" class="underline text-sm text-gray-600 hover:text-gray-900 rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                            {{ __('Click here to re-send the verification email.') }}
                        </button>
                    </p>
                </div>
            @endif
        </div>

        <div class="flex items-center gap-4">
            <x-primary-button>{{ __('Save') }}</x-primary-button>
        </div>
    </form>
</section>
