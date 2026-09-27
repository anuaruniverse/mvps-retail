<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeZone;

final class AnalyticsPeriod
{
    public readonly CarbonImmutable $start;

    public readonly CarbonImmutable $end;

    public readonly int $days;

    public readonly CarbonImmutable $asOf;

    public function __construct(public readonly string $from, public readonly string $to, public readonly string $timezone, public readonly ?int $store = null, ?CarbonImmutable $asOf = null)
    {
        $this->start = CarbonImmutable::parse($from, $timezone)->startOfDay()->utc();
        $this->end = CarbonImmutable::parse($to, $timezone)->startOfDay()->addDay()->utc();
        $this->days = (int) CarbonImmutable::parse($from, $timezone)->diffInDays(CarbonImmutable::parse($to, $timezone)) + 1;
        $this->asOf = $asOf ?? CarbonImmutable::now('UTC');
    }

    public function previous(): self
    {
        $from = CarbonImmutable::parse($this->from, $this->timezone)->subDays($this->days);
        $to = CarbonImmutable::parse($this->from, $this->timezone)->subDay();

        return new self($from->toDateString(), $to->toDateString(), $this->timezone, $this->store, $this->asOf);
    }

    public function query(): array
    {
        return ['from' => $this->from, 'to' => $this->to, 'store' => $this->store];
    }

    // No MySQL timezone tables required. PHP supplies historical offset transitions.
    public function dayExpression(string $driver): string
    {
        $transitions = (new DateTimeZone($this->timezone))->getTransitions($this->start->timestamp, $this->end->timestamp);
        $date = fn (int $offset) => $driver === 'sqlite' ? "DATE(event_at, '".$offset." seconds')" : 'DATE(DATE_ADD(event_at, INTERVAL '.$offset.' SECOND))';
        if (! $transitions) {
            return $date($this->start->setTimezone($this->timezone)->offset);
        }
        $expr = 'CASE ';
        $offset = (int) $transitions[0]['offset'];
        foreach (array_slice($transitions, 1) as $transition) {
            $boundary = CarbonImmutable::createFromTimestampUTC($transition['ts'])->format('Y-m-d H:i:s');
            $expr .= "WHEN event_at < '".$boundary."' THEN ".$date($offset).' ';
            $offset = (int) $transition['offset'];
        }

        return count($transitions) > 1 ? $expr.'ELSE '.$date($offset).' END' : $date($offset);
    }
}
