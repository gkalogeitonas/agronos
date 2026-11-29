<?php

use App\Models\Crop;
use App\Models\Farm;
use App\Models\Planting;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->farm = Farm::factory()->create(['user_id' => $this->user->id]);
    actingAs($this->user);
});

it('shows a farm\'s whole-farm and zone crops once each on the Overview', function () {
    $olive = Crop::factory()->create(['name' => 'Olive']);
    Planting::factory()->create(['farm_id' => $this->farm->id, 'crop_id' => $olive->id]);
    Planting::factory()->forZone(Zone::factory()->for($this->farm)->create())->create(['farm_id' => $this->farm->id, 'crop_id' => Crop::factory()->create(['name' => 'Tomato'])]);
    Planting::factory()->forZone(Zone::factory()->for($this->farm)->create())->create(['farm_id' => $this->farm->id, 'crop_id' => $olive->id]);

    get(route('dashboard'))
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Dashboard')
            ->where('farms.0.crops', ['Olive', 'Tomato']));
});

it('leaves ended and future plantings out of a farm\'s crops', function () {
    Planting::factory()->ended()->create(['farm_id' => $this->farm->id]);
    Planting::factory()->future()->forZone()->create(['farm_id' => $this->farm->id]);

    get(route('dashboard'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('farms.0.crops', []));
});

it('shows each farm\'s current crops on the Farms list', function () {
    Planting::factory()->create(['farm_id' => $this->farm->id, 'crop_id' => Crop::factory()->create(['name' => 'Vine'])]);
    Farm::factory()->create(['user_id' => $this->user->id, 'name' => 'Zz bare farm']);
    $this->farm->update(['name' => 'Aa planted farm']);

    get(route('farms.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Farms/Index')
            ->where('farms.0.crops', ['Vine'])
            ->where('farms.1.crops', []));
});

it('never shows another user\'s plantings', function (string $routeName) {
    Planting::factory()->create(['crop_id' => Crop::factory()->create(['name' => 'Almond'])]);
    Planting::factory()->create(['farm_id' => $this->farm->id, 'user_id' => User::factory()->create()->id, 'crop_id' => Crop::factory()->create(['name' => 'Fig'])]);

    get(route($routeName))
        ->assertInertia(fn (AssertableInertia $page) => $page->has('farms', 1)->where('farms.0.crops', []));
})->with(['dashboard', 'farms.index']);

it('works out the farms\' crops without a query per farm', function () {
    $countQueries = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        get(route('farms.index'))->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    $addPlantedFarm = function (): void {
        $farm = Farm::factory()->create(['user_id' => $this->user->id]);
        Planting::factory()->create(['farm_id' => $farm->id]);
        Planting::factory()->forZone()->create(['farm_id' => $farm->id]);
    };
    $addPlantedFarm();
    $queriesForFewFarms = $countQueries();

    foreach (range(1, 5) as $ignored) {
        $addPlantedFarm();
    }

    expect($countQueries())->toBe($queriesForFewFarms);
});
