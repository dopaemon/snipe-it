<?php

namespace Tests\Feature\Ktpm;

use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\Statuslabel;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Defect D1 found by the M1 pairwise suite: the web create form checks out a
 * new asset even when its status is not deployable. The API path
 * (StoreAssetRequest) rejects the same input with asset_not_deployable.
 */
class NondeployableCheckoutOnCreateTest extends TestCase
{
    public static function nondeployableStatuses(): array
    {
        return [
            'pending' => ['pending'],
            'archived' => ['archived'],
            'undeployable' => ['broken'],
        ];
    }

    #[DataProvider('nondeployableStatuses')]
    public function test_web_create_refuses_checkout_to_nondeployable_status(string $state)
    {
        $target = User::factory()->create();

        $this->actingAs(User::factory()->superuser()->create())
            ->post(route('hardware.store'), [
                'asset_tags' => [1 => 'D1-WEB'],
                'model_id' => AssetModel::factory()->create()->id,
                'status_id' => Statuslabel::factory()->{$state}()->create()->id,
                'checkout_to_type' => 'user',
                'assigned_user' => $target->id,
            ])
            ->assertSessionHasErrors('status_id');

        $this->assertDatabaseMissing('assets', ['asset_tag' => 'D1-WEB']);
    }

    #[DataProvider('nondeployableStatuses')]
    public function test_api_create_refuses_checkout_to_nondeployable_status(string $state)
    {
        $this->actingAsForApi(User::factory()->superuser()->create())
            ->postJson(route('api.assets.store'), [
                'asset_tag' => 'D1-API',
                'model_id' => AssetModel::factory()->create()->id,
                'status_id' => Statuslabel::factory()->{$state}()->create()->id,
                'assigned_user' => User::factory()->create()->id,
            ])
            ->assertStatusMessageIs('error');

        $this->assertFalse(Asset::where('asset_tag', 'D1-API')->exists());
    }
}
