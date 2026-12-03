<?php

/*
|--------------------------------------------------------------------------
| Nilai default pengaturan aplikasi
|--------------------------------------------------------------------------
|
| Nilai di sini dipakai SettingsService bila key belum tersimpan di tabel
| `settings`, dan ditulis ke database oleh SettingsSeeder. Token rahasia
| (bot Telegram, gateway WhatsApp, captcha) tetap di .env, bukan di sini.
|
*/

return [

    'defaults' => [
        // Identitas
        'identity.institution_name' => 'Poltekkes Kemenkes Manado',
        'identity.unit_name' => 'UPT TIK',
        'identity.head_name' => '',
        'identity.head_nip' => '',
        // Jabatan struktural di DUK yang menjadi Kepala Unit; nama & NIP di atas diisi otomatis saat impor DUK.
        'identity.head_structural_position' => 'Kepala Unit Teknologi Informasi',
        'identity.helpdesk_whatsapp' => '',
        'identity.helpdesk_email' => '',
        'identity.service_hours' => 'Senin–Jumat, 07.30–16.00 WITA',

        // Booking Lab CBT
        'bookings.min_days_ahead' => 3,
        'bookings.open_time' => '07:30',
        'bookings.close_time' => '17:00',
        'bookings.approver_roles' => ['kepala_unit', 'super_admin'],
        'bookings.show_sunday' => false,
        // Form pengajuan publik: lampiran surat permohonan dan centang persetujuan tata tertib bisa dimatikan.
        'bookings.require_attachment' => true,
        'bookings.require_rules_agreement' => true,
        // Tata tertib umum pemakaian Lab CBT; aturan khusus tiap lab ada di kolom labs.usage_rules.
        'bookings.lab_rules' => [
            'Hadir tepat waktu dan melapor kepada petugas jaga sebelum kegiatan dimulai.',
            'Gunakan komputer hanya untuk kegiatan yang diajukan; jangan memasang aplikasi atau mengubah pengaturan komputer.',
            'Jangan mencabut, memindahkan, atau mengganti kabel dan perangkat tanpa izin petugas.',
            'Segera laporkan kerusakan atau kendala perangkat kepada petugas jaga atau melalui menu Lapor gangguan.',
            'Dilarang makan dan minum di dalam ruang lab.',
            'Jaga kebersihan lab: buang sampah pada tempatnya serta rapikan meja dan kursi setelah kegiatan selesai.',
        ],
        'reports.cbt.operating_days' => [1, 2, 3, 4, 5, 6],

        // Target layanan untuk laporan SLA/OLA dan Dashboard Eksekutif (menit, waktu kalender).
        'reports.sla.uptime_target' => 99.5,
        'reports.ola.response_minutes' => 240,
        'reports.ola.resolve_minutes' => ['urgent' => 240, 'high' => 480, 'normal' => 1440, 'low' => 4320],

        // Monitoring (null pada monitor = pakai nilai ini)
        'monitoring.interval_minutes' => 1,
        'monitoring.timeout_seconds' => 5,
        'monitoring.packet_count' => 3,
        'monitoring.failure_threshold' => 3,
        'monitoring.latency_warning_ms' => 150,
        'monitoring.response_warning_ms' => 2000,
        'monitoring.degraded_notify_after_minutes' => null,
        'monitoring.ssl_warning_days' => [30, 14, 7],
        'monitoring.retention_days' => 30,

        // Notifikasi
        'notifications.channels' => ['telegram', 'mail'],
        'notifications.telegram_group_chat_id' => '',
        'notifications.cooldown_minutes' => 15,

        // Pengingat hosting/VPS/domain (hari sebelum jatuh tempo)
        'reminders.service_days' => [30, 14, 7, 3, 1, 0],

        // WiFi
        'wifi.rotation_days' => 90,

        // Halaman publik
        'public.refresh_seconds' => 60,
        'public.show_history_bars' => true,
        'public.uptime_good_percent' => 99.5,
        'public.uptime_warning_percent' => 95,
        // Sakelar tampilan halaman depan (diatur dari dashboard). WiFi default tidak tampil.
        'public.show_networks' => true,
        'public.show_apps' => true,
        'public.show_wifi' => false,

        // Laporan UKOM (SPTJM)
        'reports.ukom.number_pattern' => 'PP.06.03/F.XXX.20/{seq:3}/{year}',
        'reports.ukom.letter_place' => 'Manado',
        'reports.ukom.signer_name' => '',
        'reports.ukom.signer_nip' => '',
        'reports.ukom.signer_position' => 'Koordinator CBT Poltekkes Kemenkes Manado',
        'reports.ukom.signer_label' => 'Koordinator CBT',
        'reports.ukom.signer_address_1' => 'Jl. R.W. Monginsidi, Malalayang Dua, Kecamatan Malalayang, Kota Manado,',
        'reports.ukom.signer_address_2' => 'Sulawesi Utara',
        'reports.ukom.responsible_role' => 'Penanggung Jawab Lokasi TUK/Koordinator CBT',
    ],

];
