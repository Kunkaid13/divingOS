<?php

declare(strict_types=1);

namespace DivingOS\Core\Support;

/**
 * Pure date-math moon phase (brief §6: "Moon phase where available" — this
 * makes it always available, no external provider needed, unlike
 * Tides/Weather which do need one later).
 */
final class MoonPhase
{
    private const SYNODIC_MONTH_DAYS = 29.53058867;
    private const KNOWN_NEW_MOON = '2000-01-06 18:14:00';

    /** @return array{phase: string, illumination_percent: int} */
    public static function forDate(\DateTimeInterface $date): array
    {
        $knownNewMoon = new \DateTimeImmutable(self::KNOWN_NEW_MOON, new \DateTimeZone('UTC'));
        $target = \DateTimeImmutable::createFromInterface($date)
            ->setTime(12, 0)
            ->setTimezone(new \DateTimeZone('UTC'));

        $daysSince = ($target->getTimestamp() - $knownNewMoon->getTimestamp()) / 86400;
        $age = fmod($daysSince, self::SYNODIC_MONTH_DAYS);
        if ($age < 0) {
            $age += self::SYNODIC_MONTH_DAYS;
        }
        $fraction = $age / self::SYNODIC_MONTH_DAYS;
        $illumination = (int) round((1 - cos(2 * M_PI * $fraction)) / 2 * 100);

        return [
            'phase' => self::nameFor($fraction),
            'illumination_percent' => $illumination,
        ];
    }

    private static function nameFor(float $fraction): string
    {
        return match (true) {
            $fraction < 0.0625, $fraction >= 0.9375 => 'New Moon',
            $fraction < 0.1875 => 'Waxing Crescent',
            $fraction < 0.3125 => 'First Quarter',
            $fraction < 0.4375 => 'Waxing Gibbous',
            $fraction < 0.5625 => 'Full Moon',
            $fraction < 0.6875 => 'Waning Gibbous',
            $fraction < 0.8125 => 'Last Quarter',
            default => 'Waning Crescent',
        };
    }
}
