<?php

namespace Tests\Feature\Ktpm;

use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\Company;
use App\Models\CustomField;
use App\Models\CustomFieldset;
use App\Models\Location;
use App\Models\Statuslabel;
use App\Models\Supplier;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProvidesPictCases;
use Tests\TestCase;

/**
 * Model M1 (ktpm/models/m1.pict): POST /hardware driven by a PICT suite.
 *
 * The actor is a non-superuser with create + checkout permission in company A,
 * with full multiple company support enabled, so the Company parameter matters.
 */
class CreateAssetPairwiseTest extends TestCase
{
    use ProvidesPictCases;

    public static function m1Cases(): array
    {
        return self::pictCases('m1');
    }

    /**
     * Expected outcome derived from the spec, not from the code under test.
     *
     * @param  array<string, string>  $case
     */
    public static function expectAccepted(array $case): bool
    {
        return $case['Company'] !== 'CongTyKhac'
            && $case['Model'] !== 'FieldsetBatBuoc'
            && $case['Cost'] !== 'Am'
            && ($case['Status'] === 'Deployable' || $case['Checkout'] === 'Khong');
    }

    #[DataProvider('m1Cases')]
    public function test_create_asset_matches_oracle(array $case)
    {
        $this->settings->enableMultipleFullCompanySupport();

        [$companyA, $companyB] = Company::factory()->count(2)->create();
        $actor = User::factory()->createAssets()->checkoutAssets()->forCompany($companyA)->create();

        $status = match ($case['Status']) {
            'Deployable' => Statuslabel::factory()->readyToDeploy()->create(),
            'Pending' => Statuslabel::factory()->pending()->create(),
            'Archived' => Statuslabel::factory()->archived()->create(),
            'Undeployable' => Statuslabel::factory()->create(),
        };

        $model = AssetModel::factory()->create();
        if ($case['Model'] !== 'KhongFieldset') {
            $field = CustomField::factory()->create();
            $fieldset = CustomFieldset::factory()->create();
            $fieldset->fields()->attach($field, ['order' => 1, 'required' => $case['Model'] === 'FieldsetBatBuoc']);
            $model->update(['fieldset_id' => $fieldset->id]);
        }

        $tags = $case['Tag'] === 'Mot' ? [1 => 'M1-A'] : [1 => 'M1-A', 2 => 'M1-B'];
        $location = Location::factory()->create(['company_id' => null]);

        $payload = [
            'asset_tags' => $tags,
            'model_id' => $model->id,
            'status_id' => $status->id,
            'rtd_location_id' => $case['Location'] === 'CoGiaTri' ? $location->id : null,
            'supplier_id' => $case['Supplier'] === 'CoGiaTri' ? Supplier::factory()->create()->id : null,
            'purchase_cost' => ['Trong' => null, 'HopLe' => '1234.50', 'Am' => '-10'][$case['Cost']],
        ];

        if ($case['Company'] !== 'Trong') {
            $payload['company_id'] = $case['Company'] === 'CungCongTy' ? $companyA->id : $companyB->id;
        }

        $target = match ($case['Checkout']) {
            'Khong' => null,
            'User' => User::factory()->forCompany($companyA)->create(),
            'Location' => $location,
            'Asset' => Asset::factory()->for($companyA)->create(),
        };
        if ($target) {
            $type = strtolower($case['Checkout']);
            $payload['checkout_to_type'] = $type;
            $payload["assigned_{$type}"] = $target->id;
        }

        $response = $this->actingAs($actor)->post(route('hardware.store'), $payload);

        $created = Asset::withoutGlobalScopes()->whereIn('asset_tag', $tags)->get();

        if (! self::expectAccepted($case)) {
            $this->assertCount(0, $created, 'Oracle expects rejection but assets were created.');
            $response->assertSessionHasErrors();

            return;
        }

        $response->assertSessionHasNoErrors();
        $this->assertCount(count($tags), $created, 'Oracle expects every tag to be created.');

        foreach ($created as $asset) {
            $this->assertEquals($companyA->id, $asset->company_id);
            $this->assertEquals($payload['rtd_location_id'], $asset->rtd_location_id);
            $this->assertEquals($payload['supplier_id'], $asset->supplier_id);
            $this->assertEquals($target?->id, $asset->assigned_to);
            if ($target) {
                $this->assertEquals($target::class, $asset->assigned_type);
            }
        }
    }
}
