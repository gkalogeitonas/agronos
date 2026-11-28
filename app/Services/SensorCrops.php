<?php

namespace App\Services;

use App\Enums\SensorType;
use App\Models\Planting;
use App\Models\Sensor;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Works out what a sensor's readings are about (ADR-0010). A sensor has no crop of its own: it takes its zone's
 * current planting, otherwise its farm's current whole-farm planting, otherwise none. A diagnostic sensor and
 * a sensor whose device is on no farm have none.
 *
 * The result is set on each sensor as its `currentPlanting` relation (with `crop` loaded, or null), which
 * SensorResource exposes as `crop`. A set of sensors costs a fixed number of queries.
 */
class SensorCrops
{
    public const RELATION = 'currentPlanting';

    /**
     * @param  Collection<int, Sensor>|Sensor  $sensors
     */
    public function load(Collection|Sensor $sensors, ?CarbonInterface $today = null): void
    {
        $sensors = $sensors instanceof Sensor ? new Collection([$sensors]) : $sensors;

        if ($sensors->isEmpty()) {
            return;
        }

        $sensors->loadMissing('device:id,farm_id');

        $placed = $sensors->filter(fn (Sensor $sensor): bool => $this->farmIdOf($sensor) !== null
            && SensorType::tryFrom((string) $sensor->type)?->isFarmRelevant() === true);

        $plantings = $placed->isEmpty() ? new Collection : $this->currentPlantings($placed, $today ?? now()->startOfDay());

        $sensors->each(function (Sensor $sensor) use ($placed, $plantings): void {
            $planting = null;

            if ($placed->contains($sensor)) {
                $onFarm = $plantings->where('farm_id', $this->farmIdOf($sensor));
                $planting = ($sensor->zone_id !== null ? $onFarm->firstWhere('zone_id', $sensor->zone_id) : null)
                    ?? $onFarm->firstWhere('zone_id', null);
            }

            $sensor->setRelation(self::RELATION, $planting);
        });
    }

    /**
     * The current plantings of the sensors' farms as a whole and of their zones, with their crops.
     *
     * @param  Collection<int, Sensor>  $sensors
     * @return Collection<int, Planting>
     */
    private function currentPlantings(Collection $sensors, CarbonInterface $today): Collection
    {
        $farmIds = $sensors->map(fn (Sensor $sensor): ?int => $this->farmIdOf($sensor))->unique()->values()->all();
        $zoneIds = $sensors->pluck('zone_id')->filter()->unique()->values()->all();

        return Planting::allTenants()
            ->whereIn('farm_id', $farmIds)
            ->where(fn (Builder $query) => $query->whereNull('zone_id')->orWhereIn('zone_id', $zoneIds))
            ->currentOn($today)
            ->with(['crop' => fn ($query) => $query->withoutGlobalScopes()->select(['id', 'name'])])
            ->get(['id', 'farm_id', 'zone_id', 'crop_id', 'variety']);
    }

    private function farmIdOf(Sensor $sensor): ?int
    {
        return $sensor->device?->farm_id;
    }
}
