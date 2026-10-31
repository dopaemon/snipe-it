<?php

namespace Tests\Feature\Ktpm;

use App\Models\Accessory;
use App\Models\Asset;
use App\Models\Company;
use App\Models\Component;
use App\Models\Consumable;
use App\Models\License;
use App\Models\Location;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProvidesPictCases;
use Tests\TestCase;

/**
 * Model M2 (ktpm/models/m2.pict): checkout permission across role, FMCS,
 * company, item type and target, driven by a PICT suite through the web routes.
 */
class CheckoutPermissionPairwiseTest extends TestCase
{
    use ProvidesPictCases;

    public static function m2Cases(): array
    {
        return self::pictCases('m2');
    }

    /**
     * Expected outcome derived from the spec, not from the code under test.
     *
     * @param  array<string, string>  $case
     */
    public static function expectCheckedOut(array $case): bool
    {
        if ($case['VaiTro'] === 'UserKhongQuyen') {
            return false;
        }

        if ($case['FMCS'] === 'Tat' || $case['CongTy'] === 'CungCongTy') {
            return true;
        }

        // A non-superuser cannot even see an item of another company. A superuser
        // can, and CompanyableTrait::canCheckoutTo() exempts Location targets
        // while scope_locations_fmcs is off (the default).
        return $case['VaiTro'] === 'Superuser' && $case['Dich'] === 'Location';
    }

    #[DataProvider('m2Cases')]
    public function test_checkout_matches_oracle(array $case)
    {
        if ($case['FMCS'] === 'Bat') {
            $this->settings->enableMultipleFullCompanySupport();
        }

        [$companyA, $companyB] = Company::factory()->count(2)->create();
        $itemCompany = $case['CongTy'] === 'CungCongTy' ? $companyA : $companyB;

        $actor = match ($case['VaiTro']) {
            'Superuser' => User::factory()->superuser()->forCompany($companyA)->create(),
            'AdminCoQuyen' => User::factory()->checkoutAssets()->checkoutLicenses()->checkoutAccessories()
                ->checkoutConsumables()->checkoutComponents()->forCompany($companyA)->create(),
            'UserKhongQuyen' => User::factory()->forCompany($companyA)->create(),
        };

        $target = match ($case['Dich']) {
            'User' => User::factory()->forCompany($companyA)->create(),
            'Location' => Location::factory()->create(['company_id' => $companyA->id]),
            'Asset' => Asset::factory()->for($companyA)->create(),
        };
        $type = strtolower($case['Dich']);

        [$item, $route, $payload] = match ($case['LoaiDT']) {
            'Asset' => [$asset = Asset::factory()->for($itemCompany)->create(), route('hardware.checkout.store', $asset),
                ['checkout_to_type' => $type, "assigned_{$type}" => $target->id]],
            'License' => [$license = License::factory()->create(['company_id' => $itemCompany->id]), route('licenses.checkout', $license),
                ['checkout_to_type' => $type, "assigned_{$type}" => $target->id]],
            'Accessory' => [$accessory = Accessory::factory()->create(['company_id' => $itemCompany->id, 'qty' => 5]), route('accessories.checkout.store', $accessory),
                ['checkout_to_type' => $type, "assigned_{$type}" => $target->id, 'checkout_qty' => 1]],
            'Consumable' => [$consumable = Consumable::factory()->create(['company_id' => $itemCompany->id]), route('consumables.checkout.store', $consumable),
                ['assigned_user' => $target->id]],
            'Component' => [$component = Component::factory()->create(['company_id' => $itemCompany->id]), route('components.checkout.store', $component),
                ['asset_id' => $target->id, 'assigned_qty' => 1]],
        };

        $this->actingAs($actor)->post($route, $payload + ['redirect_option' => 'index']);

        $this->assertSame(
            self::expectCheckedOut($case),
            $this->isCheckedOutTo($item, $target),
            self::expectCheckedOut($case) ? 'Oracle expects checkout to succeed.' : 'Oracle expects checkout to be refused.'
        );
    }

    private function isCheckedOutTo($item, $target): bool
    {
        $item = $item::withoutGlobalScopes()->find($item->id);

        return match ($item::class) {
            Asset::class => $item->assigned_to === $target->id && $item->assigned_type === $target::class,
            License::class => $item->licenseseats()->where($target instanceof Asset ? 'asset_id' : 'assigned_to', $target->id)->exists(),
            Accessory::class => $item->checkouts()->where('assigned_type', $target::class)->where('assigned_to', $target->id)->exists(),
            Consumable::class => $item->users()->where('users.id', $target->id)->exists(),
            Component::class => $item->assets()->where('assets.id', $target->id)->exists(),
        };
    }
}
