<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function index(): View
    {
        return view('settings.index', [
            'settings' => AppSetting::scheduleConfig(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'campus_name' => ['required', 'string', 'max:120'],
            'schedule_open_early_minutes' => ['required', 'integer', 'between:0,120'],
            'schedule_late_minutes' => ['required', 'integer', 'between:0,120'],
            'schedule_checkout_early_minutes' => ['required', 'integer', 'between:0,120'],
            'schedule_checkout_grace_minutes' => ['required', 'integer', 'between:0,180'],
            'schedule_cooldown_seconds' => ['required', 'integer', 'between:0,600'],
        ]);

        AppSetting::setMany($validated);

        return back()->with('success', 'Pengaturan jadwal absensi berhasil disimpan.');
    }
}
