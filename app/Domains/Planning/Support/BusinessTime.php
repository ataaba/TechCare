<?php

namespace App\Domains\Planning\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** Temps compté pendant les horaires d'ouverture. Sans horaires définis : temps calendaire. */
class BusinessTime
{
    private const DAYS = ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];

    /** Deux ans : au-delà, les horaires sont forcément mal réglés. */
    private const MAX_DAYS = 730;

    /** @param  array<string, array{string, string}>  $hours  ouverture et fermeture par jour, heure locale */
    public function __construct(private array $hours, private string $timezone) {}

    public function add(CarbonInterface $start, int $minutes): CarbonImmutable
    {
        $at = CarbonImmutable::instance($start)->setTimezone($this->timezone);

        if ($this->hours === []) {
            return $at->addMinutes($minutes)->utc();
        }

        for ($i = 0; $i < self::MAX_DAYS; $i++) {
            if ($window = $this->window($at)) {
                $from = $at->max($window[0]);
                $open = max(0, (int) $from->diffInMinutes($window[1]));

                if ($minutes <= $open) {
                    return $from->addMinutes($minutes)->utc();
                }

                $minutes -= $open;
            }

            $at = $at->addDay()->startOfDay();
        }

        return $at->utc();
    }

    public function between(CarbonInterface $from, CarbonInterface $to): int
    {
        $start = CarbonImmutable::instance($from)->setTimezone($this->timezone);
        $end = CarbonImmutable::instance($to)->setTimezone($this->timezone);

        if ($this->hours === []) {
            return max(0, (int) $start->diffInMinutes($end));
        }

        $total = 0;

        for ($day = $start->startOfDay(), $i = 0; $day <= $end && $i < self::MAX_DAYS; $day = $day->addDay(), $i++) {
            if ($window = $this->window($day)) {
                $total += max(0, (int) $start->max($window[0])->diffInMinutes($end->min($window[1])));
            }
        }

        return $total;
    }

    /** @return array{CarbonImmutable, CarbonImmutable}|null */
    private function window(CarbonImmutable $day): ?array
    {
        $hours = $this->hours[self::DAYS[$day->dayOfWeekIso - 1]] ?? null;

        return $hours === null ? null : [$day->setTimeFromTimeString($hours[0]), $day->setTimeFromTimeString($hours[1])];
    }
}
