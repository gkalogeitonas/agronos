<?php

use App\Models\Crop;
use App\Models\Device;
use App\Models\Farm;
use App\Models\Planting;
use App\Models\Sensor;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->farm = Farm::factory()->create(['user_id' => $this->user->id]);
    $this->zone = Zone::factory()->for($this->farm)->create();
    $this->device = Device::factory()->onFarm($this->farm)->create();
    actingAs($this->user);
});

it('shows the zone\'s current planting as the sensor\'s crop', function () {
    Planting::factory()->forZone($this->zone)->create([
        'farm_id' => $this->farm->id,
        'crop_id' => Crop::factory()->create(['name' => 'Tomato']),
        'variety' => 'Santorini',
    ]);
    $sensor = Sensor::factory()->create(['user_id' => $this->user->id, 'device_id' => $this->device->id, 'zone_id' => $this->zone->id, 'type' => 'moisture']);

    get(route('sensors.show', $sensor))
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Sensors/Show')
            ->where('sensor.crop', ['name' => 'Tomato', 'variety' => 'Santorini']));
});

dataset('sensor crops', [
    'the farm\'s whole-farm planting for a sensor in no zone' => [
        fn () => Planting::factory()->create(['farm_id' => $this->farm->id, 'crop_id' => Crop::factory()->create(['name' => 'Olive']), 'variety' => 'Koroneiki']),
        ['zone_id' => null],
        ['name' => 'Olive', 'variety' => 'Koroneiki'],
    ],
    'the farm\'s whole-farm planting for a zone with none' => [
        fn () => Planting::factory()->create(['farm_id' => $this->farm->id, 'crop_id' => Crop::factory()->create(['name' => 'Olive'])]),
        [],
        ['name' => 'Olive', 'variety' => null],
    ],
    'the zone\'s planting over the farm\'s' => [
        function () {
            Planting::factory()->create(['farm_id' => $this->farm->id, 'crop_id' => Crop::factory()->create(['name' => 'Olive'])]);
            Planting::factory()->forZone($this->zone)->create(['farm_id' => $this->farm->id, 'crop_id' => Crop::factory()->create(['name' => 'Lettuce'])]);
        },
        [],
        ['name' => 'Lettuce', 'variety' => null],
    ],
    'the farm\'s planting when the zone\'s ended' => [
        function () {
            Planting::factory()->create(['farm_id' => $this->farm->id, 'crop_id' => Crop::factory()->create(['name' => 'Olive'])]);
            Planting::factory()->forZone($this->zone)->ended()->create(['farm_id' => $this->farm->id]);
        },
        [],
        ['name' => 'Olive', 'variety' => null],
    ],
    'no crop when the only plantings ended or start later' => [
        function () {
            Planting::factory()->ended()->create(['farm_id' => $this->farm->id]);
            Planting::factory()->forZone($this->zone)->future()->create(['farm_id' => $this->farm->id]);
        },
        [],
        null,
    ],
    'no crop with no planting' => [fn () => null, [], null],
    'no crop for a sensor whose device is unassigned' => [
        fn () => Planting::factory()->create(['farm_id' => $this->farm->id]),
        fn () => ['zone_id' => null, 'device_id' => Device::factory()->create(['user_id' => $this->user->id])->id],
        null,
    ],
    'no crop for a diagnostic sensor' => [
        fn () => Planting::factory()->create(['farm_id' => $this->farm->id]),
        ['zone_id' => null, 'type' => 'battery'],
        null,
    ],
    'a crop the tenant added' => [
        fn () => Planting::factory()->create(['farm_id' => $this->farm->id, 'crop_id' => Crop::factory()->forTenant($this->user)->create(['name' => 'Mountain tea'])]),
        [],
        ['name' => 'Mountain tea', 'variety' => null],
    ],
]);

it('shows the sensor\'s crop on the sensor page', function (Closure $plant, array $sensorAttributes, ?array $expectedCrop) {
    $plant->call($this);
    $sensor = Sensor::factory()->create([
        'user_id' => $this->user->id,
        'device_id' => $this->device->id,
        'zone_id' => $this->zone->id,
        'type' => 'moisture',
        ...$sensorAttributes,
    ]);

    get(route('sensors.show', $sensor))
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Sensors/Show')
            ->where('sensor.crop', $expectedCrop));
})->with('sensor crops');

it('lists each sensor with its crop', function () {
    Planting::factory()->create(['farm_id' => $this->farm->id, 'crop_id' => Crop::factory()->create(['name' => 'Olive'])]);
    Planting::factory()->forZone($this->zone)->create(['farm_id' => $this->farm->id, 'crop_id' => Crop::factory()->create(['name' => 'Tomato']), 'variety' => 'Santorini']);
    Sensor::factory()->create(['user_id' => $this->user->id, 'device_id' => $this->device->id, 'zone_id' => $this->zone->id, 'type' => 'moisture', 'name' => 'A in zone']);
    Sensor::factory()->create(['user_id' => $this->user->id, 'device_id' => $this->device->id, 'type' => 'moisture', 'name' => 'B on farm']);
    Sensor::factory()->create(['user_id' => $this->user->id, 'device_id' => Device::factory()->create(['user_id' => $this->user->id]), 'type' => 'moisture', 'name' => 'C unassigned']);

    get(route('sensors.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Sensors/Index')
            ->where('sensors.0.crop', ['name' => 'Tomato', 'variety' => 'Santorini'])
            ->where('sensors.1.crop', ['name' => 'Olive', 'variety' => null])
            ->where('sensors.2.crop', null));
});

it('works out the sensors\' crops on the Sensors index without a query per sensor', function () {
    $countQueries = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        get(route('sensors.index'))->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    $addSensors = function (): void {
        $zone = Zone::factory()->for($this->farm)->create();
        Planting::factory()->forZone($zone)->create(['farm_id' => $this->farm->id]);
        Sensor::factory()->create(['user_id' => $this->user->id, 'device_id' => $this->device->id, 'zone_id' => $zone->id, 'type' => 'moisture']);
        Sensor::factory()->create(['user_id' => $this->user->id, 'device_id' => Device::factory()->onFarm(Farm::factory()->create(['user_id' => $this->user->id])), 'type' => 'moisture']);
    };
    Planting::factory()->create(['farm_id' => $this->farm->id]);
    $addSensors();
    $queriesForFewSensors = $countQueries();

    foreach (range(1, 5) as $ignored) {
        $addSensors();
    }

    expect($countQueries())->toBe($queriesForFewSensors);
});

it('lists the farm\'s sensors with their crops on the farm page', function () {
    Planting::factory()->create(['farm_id' => $this->farm->id, 'crop_id' => Crop::factory()->create(['name' => 'Olive'])]);
    Planting::factory()->forZone($this->zone)->create(['farm_id' => $this->farm->id, 'crop_id' => Crop::factory()->create(['name' => 'Tomato'])]);
    Sensor::factory()->create(['user_id' => $this->user->id, 'device_id' => $this->device->id, 'zone_id' => $this->zone->id, 'type' => 'moisture', 'name' => 'A in zone']);
    Sensor::factory()->create(['user_id' => $this->user->id, 'device_id' => $this->device->id, 'type' => 'moisture', 'name' => 'B on farm']);

    get(route('farms.show', $this->farm))
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Farms/Show')
            ->where('sensors.0.crop', ['name' => 'Tomato', 'variety' => null])
            ->where('sensors.0.zone.id', $this->zone->id)
            ->where('sensors.1.crop', ['name' => 'Olive', 'variety' => null]));
});
