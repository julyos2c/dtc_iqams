<?php

namespace App\Http\Controllers;

use App\Services\NotificationPreferences;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class NotificationPreferenceController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($user->isAdmin() && ! $request->routeIs('admin.notification-preferences'), 403);
        $keys = NotificationPreferences::optional($user)->keys();
        abort_if($keys->isEmpty(), 403);
        $data = $request->validate([
            'preferences' => ['required', 'array:'.$keys->implode(',')],
            'preferences.*' => ['required', 'boolean'],
            'user_id' => ['missing'],
        ]);
        $now = now();
        $rows = [];
        foreach ($data['preferences'] as $key => $enabled) {
            $rows[] = ['user_id' => $user->id, 'preference_key' => $key, 'enabled' => (bool) $enabled,
                'created_at' => $now, 'updated_at' => $now];
        }
        DB::table('notification_preferences')->upsert($rows, ['user_id', 'preference_key'], ['enabled', 'updated_at']);

        return back()->with('status', 'notification-preferences-saved');
    }
}
