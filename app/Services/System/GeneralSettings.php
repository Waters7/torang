<?php

namespace App\Services\System;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Lab;
use App\Models\User;
use App\Services\PublicSite\PublicStatus;
use App\Services\SettingsService;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Validasi & simpan Pengaturan umum, lalu kosongkan cache halaman publik dan catat ke audit log.
 */
class GeneralSettings
{
    /** Nama field form → key pengaturan. */
    public const KEYS = [
        'institution_name' => 'identity.institution_name',
        'unit_name' => 'identity.unit_name',
        'head_name' => 'identity.head_name',
        'head_nip' => 'identity.head_nip',
        'helpdesk_whatsapp' => 'identity.helpdesk_whatsapp',
        'helpdesk_email' => 'identity.helpdesk_email',
        'service_hours' => 'identity.service_hours',
        'min_days_ahead' => 'bookings.min_days_ahead',
        'open_time' => 'bookings.open_time',
        'close_time' => 'bookings.close_time',
        'approver_roles' => 'bookings.approver_roles',
        'show_sunday' => 'bookings.show_sunday',
        'require_attachment' => 'bookings.require_attachment',
        'require_rules_agreement' => 'bookings.require_rules_agreement',
        'service_days' => 'reminders.service_days',
        'rotation_days' => 'wifi.rotation_days',
        'refresh_seconds' => 'public.refresh_seconds',
        'show_history_bars' => 'public.show_history_bars',
        'uptime_good_percent' => 'public.uptime_good_percent',
        'uptime_warning_percent' => 'public.uptime_warning_percent',
        'operating_days' => 'reports.cbt.operating_days',
        'sla_uptime_target' => 'reports.sla.uptime_target',
    ];

    /** Field form target penyelesaian OLA (jam) → prioritas tiket. */
    public const RESOLVE_FIELDS = [
        'ola_resolve_urgent_hours' => 'urgent',
        'ola_resolve_high_hours' => 'high',
        'ola_resolve_normal_hours' => 'normal',
        'ola_resolve_low_hours' => 'low',
    ];

    /**
     * Isi awal form: nilai pengaturan, dengan target OLA ditampilkan dalam jam.
     *
     * @return array<string, mixed>
     */
    public function formState(SettingsService $settings): array
    {
        $state = collect(self::KEYS)->map(fn (string $key): mixed => $settings->get($key))->all();
        // Tata tertib disimpan sebagai daftar, disunting sebagai teks satu aturan per baris.
        $state['lab_rules'] = implode("\n", (array) $settings->get('bookings.lab_rules'));
        $state['ola_response_hours'] = round((int) $settings->get('reports.ola.response_minutes') / 60, 2);
        $resolve = (array) $settings->get('reports.ola.resolve_minutes');

        foreach (self::RESOLVE_FIELDS as $field => $priority) {
            $state[$field] = round((int) ($resolve[$priority] ?? 0) / 60, 2);
        }

        return $state;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function save(array $input, User $actor): void
    {
        abort_unless($actor->is_active && $actor->can(Permission::SettingsManage->value), 403);

        $data = Validator::make($input, [
            'institution_name' => ['required', 'string', 'max:255'],
            'unit_name' => ['required', 'string', 'max:255'],
            'head_name' => ['nullable', 'string', 'max:255'],
            'head_nip' => ['nullable', 'regex:/^\d{18}$/'],
            'helpdesk_whatsapp' => ['nullable', 'regex:/^\+?[0-9]{8,15}$/'],
            'helpdesk_email' => ['nullable', 'email', 'max:255'],
            'service_hours' => ['required', 'string', 'max:255'],
            'min_days_ahead' => ['required', 'integer', 'between:0,365'],
            'open_time' => ['required', 'date_format:H:i'],
            'close_time' => ['required', 'date_format:H:i', 'after:open_time'],
            'approver_roles' => ['required', 'array', 'min:1'],
            'approver_roles.*' => [Rule::in(Role::values())],
            'show_sunday' => ['required', 'boolean'],
            'require_attachment' => ['required', 'boolean'],
            'require_rules_agreement' => ['required', 'boolean'],
            'lab_rules' => ['nullable', 'string', 'max:5000'],
            'service_days' => ['required', 'array', 'min:1'],
            'service_days.*' => ['integer', 'between:0,365', 'distinct'],
            'rotation_days' => ['required', 'integer', 'between:1,730'],
            'refresh_seconds' => ['required', 'integer', 'between:15,3600'],
            'show_history_bars' => ['required', 'boolean'],
            'uptime_good_percent' => ['required', 'numeric', 'between:0,100'],
            'uptime_warning_percent' => ['required', 'numeric', 'between:0,100', 'lt:uptime_good_percent'],
            'operating_days' => ['required', 'array', 'min:1'],
            'operating_days.*' => ['integer', 'between:1,7', 'distinct'],
            'sla_uptime_target' => ['required', 'numeric', 'between:50,100'],
            'ola_response_hours' => ['required', 'numeric', 'between:0.25,720'],
            ...collect(self::RESOLVE_FIELDS)->mapWithKeys(fn (string $priority, string $field): array => [
                $field => ['required', 'numeric', 'between:0.25,2160'],
            ])->all(),
        ], [], [
            'lab_rules' => 'tata tertib pemakaian Lab CBT',
            'sla_uptime_target' => 'target uptime SLA',
            'ola_response_hours' => 'target respons pertama',
            'ola_resolve_urgent_hours' => 'target selesai Mendesak',
            'ola_resolve_high_hours' => 'target selesai Tinggi',
            'ola_resolve_normal_hours' => 'target selesai Normal',
            'ola_resolve_low_hours' => 'target selesai Rendah',
        ])->validate();

        $values = [];

        foreach (self::KEYS as $field => $key) {
            $values[$key] = $data[$field] ?? '';
        }

        foreach (['reminders.service_days', 'reports.cbt.operating_days'] as $key) {
            $values[$key] = array_map('intval', $values[$key]);
        }

        $values['bookings.require_attachment'] = (bool) $data['require_attachment'];
        $values['bookings.require_rules_agreement'] = (bool) $data['require_rules_agreement'];
        $values['bookings.lab_rules'] = Lab::splitLines($data['lab_rules'] ?? null);

        // Target OLA diisi dalam jam, disimpan dalam menit.
        $values['reports.sla.uptime_target'] = (float) $data['sla_uptime_target'];
        $values['reports.ola.response_minutes'] = (int) round($data['ola_response_hours'] * 60);
        $values['reports.ola.resolve_minutes'] = collect(self::RESOLVE_FIELDS)
            ->mapWithKeys(fn (string $priority, string $field): array => [$priority => (int) round($data[$field] * 60)])
            ->all();

        app(SettingsService::class)->setMany($values);
        PublicStatus::flushCache();

        activity('settings')
            ->causedBy($actor)
            ->withProperties(['keys' => array_keys($values)])
            ->log('Pengaturan umum diperbarui');
    }
}
