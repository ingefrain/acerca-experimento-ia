<?php

namespace App\Services;

use App\Models\SmartLink;
use Carbon\CarbonImmutable;

class SmartLinkStatistics
{
    public function forLink(SmartLink $link, string $group = 'day'): array
    {
        $timezone = config('acerca.timezone', 'America/Mexico_City');
        $end = CarbonImmutable::now($timezone);
        $start = $end->startOfDay()->subDays(29);
        $buckets = [];
        for ($date = $start; $date <= $end; $date = $date->addDay()) {
            $key = match ($group) {
                'week' => $date->startOfWeek()->toDateString(),
                'month' => $date->startOfMonth()->toDateString(),
                default => $date->toDateString(),
            };
            $buckets[$key] ??= ['label' => $date->format('d/m'), 'count' => 0];
        }
        $origins = ['QR' => 0, 'NFC' => 0, 'No identificado' => 0];
        $devices = ['Móvil' => 0, 'Escritorio' => 0, 'Desconocido' => 0];
        $unavailable = 0;
        foreach ($link->analyticsEvents()->where('event_type', 'visit')
            ->whereBetween('created_at', [$start->utc(), $end->utc()])->cursor() as $event) {
            if (($event->metadata['resolution'] ?? null) === 'temporarily_unavailable') {
                $unavailable++;
                continue;
            }
            $date = CarbonImmutable::parse($event->created_at)->setTimezone($timezone);
            $key = match ($group) {
                'week' => $date->startOfWeek()->toDateString(),
                'month' => $date->startOfMonth()->toDateString(),
                default => $date->toDateString(),
            };
            $buckets[$key]['count']++;
            $origin = match ($event->source) { 'qr' => 'QR', 'nfc' => 'NFC', default => 'No identificado' };
            $origins[$origin]++;
            $agent = $event->user_agent ?? '';
            $device = preg_match('/bot|crawler|spider/i', $agent) ? 'Desconocido'
                : (preg_match('/mobile|android|iphone|ipad|tablet/i', $agent) ? 'Móvil'
                : (preg_match('/windows|macintosh|linux|cros/i', $agent) ? 'Escritorio' : 'Desconocido'));
            $devices[$device]++;
        }
        return ['buckets' => array_values($buckets), 'origins' => $origins, 'devices' => $devices,
            'total' => array_sum($origins), 'unavailable' => $unavailable, 'group' => $group];
    }
}
