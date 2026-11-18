<?php

namespace Tests\Feature\Ktpm;

use App\Models\Asset;
use App\Models\Location;
use App\Models\User;
use Tests\TestCase;

/**
 * Reproduces defect D2 (found by model M3; red on the pinned code, see ktpm/de_xuat_sua/D2.patch): sorting the asset list by
 * "Checked out to" must order by the name that column shows, whatever the
 * assignee type is, not by whichever user happens to share the assignee's id.
 */
class SortAssetsByAssignedToTest extends TestCase
{
    public function test_sort_by_assigned_to_uses_the_assignee_name_for_every_assignee_type()
    {
        $user = User::factory()->create(['first_name' => 'Mai', 'last_name' => 'Qzxuill']);
        // Ids no user has, as happens whenever there are more locations/assets than users.
        $location = Location::factory()->create(['id' => 990001, 'name' => 'Zeta Kho']);
        $targetAsset = Asset::factory()->create(['id' => 990002, 'name' => 'Beta May', 'asset_tag' => 'D2-TARGET']);

        Asset::factory()->create(['asset_tag' => 'D2-NONE']);
        Asset::factory()->assignedToUser($user)->create(['asset_tag' => 'D2-USER']);
        Asset::factory()->create(['asset_tag' => 'D2-LOCATION', 'assigned_to' => $location->id, 'assigned_type' => Location::class]);
        Asset::factory()->create(['asset_tag' => 'D2-ASSET', 'assigned_to' => $targetAsset->id, 'assigned_type' => Asset::class]);

        // Expected by displayed name: (none) < "Beta May" < "Mai Qzxuill" < "Zeta Kho".
        $ascending = ['D2-NONE', 'D2-ASSET', 'D2-USER', 'D2-LOCATION'];

        foreach (['asc' => $ascending, 'desc' => array_reverse($ascending)] as $order => $expected) {
            $tags = collect($this->actingAsForApi(User::factory()->superuser()->create())
                ->getJson(route('api.assets.index', ['sort' => 'assigned_to', 'order' => $order]))
                ->assertOk()
                ->json('rows'))
                ->pluck('asset_tag')
                ->filter(fn ($tag) => in_array($tag, $expected))
                ->values()
                ->all();

            $this->assertSame($expected, $tags, "Assets are not ordered by assignee name ({$order}).");
        }
    }

    public function test_sort_by_jobtitle_ignores_users_that_only_share_the_assignee_id()
    {
        $location = Location::factory()->create(['id' => 990003, 'name' => 'Kho']);
        User::factory()->create(['id' => 990003, 'jobtitle' => 'Zzz trung id']);
        $user = User::factory()->create(['jobtitle' => 'Ke toan']);

        Asset::factory()->create(['asset_tag' => 'D2-LOCATION', 'assigned_to' => $location->id, 'assigned_type' => Location::class]);
        Asset::factory()->assignedToUser($user)->create(['asset_tag' => 'D2-USER']);

        $tags = collect($this->actingAsForApi(User::factory()->superuser()->create())
            ->getJson(route('api.assets.index', ['sort' => 'jobtitle', 'order' => 'desc']))
            ->assertOk()
            ->json('rows'))
            ->pluck('asset_tag')
            ->filter(fn ($tag) => str_starts_with($tag, 'D2-'))
            ->values()
            ->all();

        // A location has no job title, so it sorts with the unassigned rows, after "Ke toan".
        $this->assertSame(['D2-USER', 'D2-LOCATION'], $tags);
    }
}
