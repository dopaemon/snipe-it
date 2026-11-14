<?php

namespace Tests\Feature\Ktpm;

use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\Category;
use App\Models\Company;
use App\Models\Location;
use App\Models\Manufacturer;
use App\Models\Statuslabel;
use App\Models\Supplier;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProvidesPictCases;
use Tests\TestCase;

/**
 * Model M3 (ktpm/models/m3.pict): GET /api/v1/hardware filters driven by a PICT suite.
 *
 * A fixed fixture of 18 assets is built per case. The expected result set and the
 * expected sort key of every asset are computed from the fixture description alone,
 * then compared to the API's ids, total and row order.
 */
class AssetIndexFilterPairwiseTest extends TestCase
{
    use ProvidesPictCases;

    private const KINDS = [
        // kind => [status, assigned, requestable, deleted, tag has KTPMX, category C1]
        'rtd' => ['rtd', false, true, false, true, true],
        'dep' => ['rtd', true, false, false, false, false],
        'pen' => ['pending', false, false, false, false, true],
        'arc' => ['archived', false, false, false, true, false],
        'brk' => ['broken', false, false, false, false, true],
        'del' => ['rtd', false, false, true, true, false],
    ];

    public static function m3Cases(): array
    {
        return self::pictCases('m3');
    }

    /**
     * Expected visibility of one fixture asset, derived from the documented filter semantics.
     *
     * @param  array<string, string>  $case
     * @param  array{company: ?string, status: string, assigned: bool, requestable: bool, deleted: bool, tagged: bool, c1: bool}  $asset
     */
    public static function expectListed(array $case, array $asset): bool
    {
        if ($case['VaiTro'] !== 'Superuser' && $case['FMCS'] === 'Bat'
            && ! ($asset['company'] === 'A' || ($asset['company'] === null && $case['Floater'] === 'Bat'))) {
            return false;
        }

        if ($asset['deleted'] !== ($case['LoaiTrangThai'] === 'Deleted')) {
            return false;
        }

        $statusTypeMatches = match ($case['LoaiTrangThai']) {
            'Khong' => $asset['status'] !== 'archived' || $case['HienLuuTru'] === 'Bat' || $case['StatusId'] !== 'Khong',
            'RTD' => $asset['status'] === 'rtd' && ! $asset['assigned'],
            'Deployed' => $asset['assigned'],
            'Pending' => $asset['status'] === 'pending',
            'Archived' => $asset['status'] === 'archived',
            'Undeployable' => $asset['status'] === 'broken',
            'Requestable' => $asset['status'] === 'rtd' && $asset['requestable'],
            'Deleted' => true,
        };

        return $statusTypeMatches
            && match ($case['StatusId']) {
                'Khong' => true,
                'Pending' => $asset['status'] === 'pending',
                'Archived' => $asset['status'] === 'archived',
            }
        && ($case['LocCongTy'] === 'Khong' || $asset['company'] === $case['LocCongTy'])
        && match ($case['TimKiem']) {
            'Khong' => true,
            'TheoTag', 'JsonTag' => $asset['tagged'],
            'TheoNguoiDung', 'JsonNguoiGiu' => $asset['assigned'],
            'KhongKhop' => false,
            'JsonPhuDinhTag' => ! $asset['tagged'],
            'JsonChuaGiao' => ! $asset['assigned'],
            'JsonPhuDinhCongTy' => $asset['company'] !== 'B',
            'JsonHoac' => $asset['tagged'] || $asset['assigned'],
        }
        && ($case['DanhMuc'] === 'Khong' || $asset['c1']);
    }

    #[DataProvider('m3Cases')]
    public function test_asset_index_matches_oracle(array $case)
    {
        $this->settings->set([
            'full_multiple_companies_support' => $case['FMCS'] === 'Bat' ? 1 : 0,
            'null_company_is_floater' => $case['Floater'] === 'Bat' ? 1 : 0,
            'show_archived_in_list' => $case['HienLuuTru'] === 'Bat' ? 1 : 0,
        ]);

        $companies = [
            'A' => Company::factory()->create(['name' => 'KTPM Cong ty A']),
            'B' => Company::factory()->create(['name' => 'KTPM Cong ty B']),
        ];
        $statuses = [
            'rtd' => Statuslabel::factory()->readyToDeploy()->create(['name' => 'M3 Ready']),
            'pending' => Statuslabel::factory()->pending()->create(['name' => 'M3 Pending']),
            'archived' => Statuslabel::factory()->archived()->create(['name' => 'M3 Archived']),
            'broken' => Statuslabel::factory()->create(['name' => 'M3 Broken']),
        ];
        $c1 = Category::factory()->assetLaptopCategory()->create(['name' => 'M3 Danh muc 1']);
        $models = [];
        foreach ([true => 1, false => 2] as $inC1 => $n) {
            $models[$inC1] = AssetModel::factory()->create([
                'name' => "M3 Model {$n}",
                'category_id' => $inC1 ? $c1->id : Category::factory()->assetLaptopCategory()->create(['name' => 'M3 Danh muc 2'])->id,
                'manufacturer_id' => Manufacturer::factory()->create(['name' => "M3 Hang {$n}"])->id,
            ]);
        }
        $location = Location::factory()->create(['company_id' => null]);
        $supplier = Supplier::factory()->create();

        // Company A's deployed asset is always held by a user; B's and the null company's
        // by DoiTuongGiu. The holder location gets an id no user has, so that sorting by
        // the users table instead of the real assignee cannot pass by coincidence.
        $holders = ['user' => User::factory()->forCompany($companies['A'])->create(['first_name' => 'Mai', 'last_name' => 'Qzxuill'])];
        $holders['location'] = $case['DoiTuongGiu'] === 'Location'
            ? Location::factory()->create(['id' => 990001, 'name' => 'Qzxuill Kho', 'company_id' => null])
            : $holders['user'];
        $holderNames = [User::class => 'Mai Qzxuill', Location::class => 'Qzxuill Kho'];
        $sortKeys = [];

        $expected = [];
        foreach (['A', 'B', null] as $company) {
            foreach (self::KINDS as $kind => [$status, $assigned, $requestable, $deleted, $tagged, $inC1]) {
                $holder = $company === 'A' ? $holders['user'] : $holders['location'];
                $asset = Asset::factory()->create([
                    'asset_tag' => ($tagged ? 'KTPMX-' : 'M3-').$kind.'-'.($company ?? 'N'),
                    'company_id' => $company ? $companies[$company]->id : null,
                    'status_id' => $statuses[$status]->id,
                    'model_id' => $models[$inC1]->id,
                    'rtd_location_id' => $location->id,
                    'supplier_id' => $supplier->id,
                    'requestable' => $requestable,
                    'assigned_to' => $assigned ? $holder->id : null,
                    'assigned_type' => $assigned ? $holder::class : null,
                ]);
                $sortKeys[$asset->id] = [
                    'status' => $statuses[$status]->name,
                    'model' => $models[$inC1]->name,
                    'category' => $models[$inC1]->category->name,
                    'manufacturer' => $models[$inC1]->manufacturer->name,
                    'company' => $company ? $companies[$company]->name : null,
                    'assigned_to' => $assigned ? $holderNames[$holder::class] : null,
                    'location' => null,
                ];
                if ($deleted) {
                    $asset->delete();
                }

                $listed = self::expectListed($case, [
                    'company' => $company, 'status' => $status, 'assigned' => $assigned,
                    'requestable' => $requestable, 'deleted' => $deleted, 'tagged' => $tagged, 'c1' => $inC1,
                ]);
                if ($listed) {
                    $expected[] = $asset->id;
                }
            }
        }

        $actor = $case['VaiTro'] === 'Superuser'
            ? User::factory()->superuser()->create()
            : User::factory()->viewAssets()->forCompany($companies['A'])->create();

        $query = array_filter([
            'limit' => 100,
            'status_type' => $case['LoaiTrangThai'] === 'Khong' ? null : $case['LoaiTrangThai'],
            'status_id' => $case['StatusId'] === 'Khong' ? null : $statuses[strtolower($case['StatusId'])]->id,
            'company_id' => $case['LocCongTy'] === 'Khong' ? null : $companies[$case['LocCongTy']]->id,
            'search' => ['TheoTag' => 'KTPMX', 'TheoNguoiDung' => 'Qzxuill', 'KhongKhop' => 'Khongcogi987'][$case['TimKiem']] ?? null,
            'filter' => [
                'JsonTag' => '{"asset_tag":"KTPMX"}',
                'JsonPhuDinhTag' => '{"asset_tag":"!KTPMX"}',
                'JsonNguoiGiu' => '{"assigned_to":"Qzxuill"}',
                'JsonChuaGiao' => '{"assigned_to":"is:null"}',
                'JsonPhuDinhCongTy' => '{"company":"!KTPM Cong ty B"}',
                'JsonHoac' => '{"asset_tag":"KTPMX","assigned_to":"Qzxuill"}',
            ][$case['TimKiem']] ?? null,
            'filter_operator' => $case['TimKiem'] === 'JsonHoac' ? 'or' : null,
            'category_id' => $case['DanhMuc'] === 'C1' ? $c1->id : null,
            'sort' => $case['SapXep'] === 'MacDinh' ? null : $case['SapXep'],
            'order' => 'asc',
        ]);

        $response = $this->actingAsForApi($actor)->getJson(route('api.assets.index', $query))->assertOk();

        $actual = array_column($response->json('rows'), 'id');

        if ($case['SapXep'] !== 'MacDinh') {
            // Ascending, nulls first (MySQL and SQLite both order NULL first for ASC).
            $keys = array_map(fn ($id) => $sortKeys[$id][$case['SapXep']] ?? null, $actual);
            $sorted = $keys;
            usort($sorted, fn ($a, $b) => [$a !== null, (string) $a] <=> [$b !== null, (string) $b]);
            $this->assertSame($sorted, $keys, "Rows are not ordered by {$case['SapXep']} asc.");
        }

        sort($actual);
        sort($expected);
        $this->assertEquals($expected, $actual, 'Returned asset ids differ from oracle.');
        $this->assertEquals(count($expected), $response->json('total'), 'Reported total differs from oracle.');
    }
}
