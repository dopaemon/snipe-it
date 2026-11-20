"""Đánh giá khả năng phát hiện lỗi của từng bộ ca bằng mutation testing.

Mỗi mutant là một lỗi cài cố ý (một phép thay chuỗi trong mã Snipe-IT). Với mỗi
mutant, chạy harness M1/M2 bằng từng bộ ca; bộ nào có ít nhất một ca đỏ là đã
"giết" được mutant. Mutant không bộ nào giết được nghĩa là lỗi đó nằm ngoài tầm
của mô hình + oracle, dù chạy lại bao nhiêu lần.

Mutation cần mã nền xanh, nên script tạm áp các bản sửa đề xuất trong
ktpm/de_xuat_sua/ (D1, D2) rồi gỡ ra khi xong; mã ứng dụng trong repo vẫn là bản
pin. Script sửa file tại chỗ rồi khôi phục, nên chỉ chạy trên cây làm việc sạch
(hoặc trong một bản sao). Chạy: python3 ktpm/scripts/mutation_test.py
"""

import os
import subprocess
import time
from pathlib import Path

ROOT = Path(__file__).parents[2]
OUT = ROOT / "ktpm" / "results" / "mutation.tsv"
PATCHES = sorted(str(p) for p in (ROOT / "ktpm" / "de_xuat_sua").glob("*.patch"))
SUITES = {"m1": ["2way", "3way", "random", "neg2way", "neg3way"], "m2": ["2way", "3way", "random", "full"]}
COLUMNS = ["2way", "3way", "random", "neg2way", "neg3way", "full"]
TESTS = {"m1": "CreateAssetPairwiseTest", "m2": "CheckoutPermissionPairwiseTest"}

# (mã, mô hình, file, chuỗi gốc, chuỗi đột biến, mô tả)
MUTANTS = [
    ("MU01", "m1", "app/Http/Requests/CreateMultipleAssetRequest.php",
     "$modelRules['status_id'][] = new AssetCannotBeCheckedOutToNondeployableStatus;", "",
     "Bỏ kiểm tra trạng thái deployable khi tạo kèm checkout (chính là D1)"),
    ("MU02", "m1", "app/Models/Asset.php",
     "'purchase_cost' => ['nullable', 'numeric', 'gte:0',", "'purchase_cost' => ['nullable', 'numeric', 'gte:-1000',",
     "Cho phép giá mua âm"),
    ("MU03", "m1", "app/Models/Company.php",
     "if ($submittedId && ! empty($userCompanyIds)) {", "if (false) {",
     "Không chặn gán tài sản cho công ty khác, âm thầm đổi về công ty của actor"),
    ("MU04", "m1", "app/Rules/AssetCannotBeCheckedOutToNondeployableStatus.php",
     "getStatuslabelType()!='deployable'", "getStatuslabelType()=='archived'",
     "Chỉ chặn Archived, bỏ sót Pending và Undeployable"),
    ("MU05", "m1", "app/Http/Controllers/Assets/AssetsController.php",
     "if (isset($target)) {", "if (false) {",
     "Tạo tài sản nhưng không thực hiện checkout"),
    ("MU06", "m1", "app/Http/Controllers/Assets/AssetsController.php",
     "$asset->supplier_id = request('supplier_id', null);",
     "$asset->supplier_id = ($a > 1 && request('rtd_location_id')) ? null : request('supplier_id', null);",
     "Mất nhà cung cấp khi tạo nhiều tag có Location (tương tác Tag x Location x Supplier)"),
    ("MU07", "m2", "app/Models/Traits/CompanyableTrait.php",
     "return $target->canReceiveFromCompany((int) $this->company_id);", "return true;",
     "Bỏ kiểm tra công ty khi đích là User"),
    ("MU08", "m2", "app/Models/Traits/CompanyableTrait.php",
     "if (! $settings->full_multiple_companies_support) {", "if (true) {",
     "canCheckoutTo luôn coi như FMCS tắt"),
    ("MU09", "m2", "app/Policies/CheckoutablePermissionsPolicy.php",
     "return $user->hasAccess($this->columnName().'.checkout');", "return true;",
     "Policy checkout luôn cho phép"),
    ("MU10", "m2", "app/Models/Traits/CompanyableTrait.php",
     "if ($target instanceof Location && ! $settings->scope_locations_fmcs) {", "if ($target instanceof Location) {",
     "Bỏ điều kiện scope_locations_fmcs (mutant tương đương khi cấu hình mặc định)"),
    ("MU11", "m2", "app/Models/Traits/CompanyableTrait.php",
     "$settings = Setting::getSettings();\n\n        if (! $settings->full_multiple_companies_support) {",
     "$settings = Setting::getSettings();\n\n        if ($this instanceof \\App\\Models\\License && $target instanceof \\App\\Models\\Asset) {\n"
     "            return true;\n        }\n\n        if (! $settings->full_multiple_companies_support) {",
     "License checkout sang Asset bỏ qua FMCS (cần Superuser x FMCS bật x khác công ty x License x Asset)"),
]


def run(model: str, suite: str) -> bool:
    """True nếu bộ ca đỏ (giết được mutant)."""
    env = {**os.environ, "KTPM_SUITE": suite}
    proc = subprocess.run(["vendor/bin/phpunit", f"tests/Feature/Ktpm/{TESTS[model]}.php", "--stop-on-defect"],
                          cwd=ROOT, env=env, capture_output=True)
    return proc.returncode != 0


def main() -> None:
    subprocess.run(["git", "apply", *PATCHES], cwd=ROOT, check=True)
    try:
        mutate()
    finally:
        subprocess.run(["git", "apply", "-R", *PATCHES], cwd=ROOT, check=True)


def mutate() -> None:
    for model, suites in SUITES.items():
        assert not any(run(model, s) for s in suites), f"Bản gốc phải xanh trước khi chạy mutation ({model})"

    lines = ["mutant\tmodel\t" + "\t".join(COLUMNS) + "\tmô tả"]
    for code, model, rel, old, new, desc in MUTANTS:
        path = ROOT / rel
        original = path.read_text()
        assert original.count(old) == 1, f"{code}: không tìm thấy duy nhất chuỗi gốc trong {rel}"
        path.write_text(original.replace(old, new))
        try:
            start = time.time()
            killed = {s: run(model, s) for s in SUITES[model]}
        finally:
            path.write_text(original)
        cells = ["X" if killed.get(s) else ("-" if s in killed else "") for s in COLUMNS]
        lines.append("\t".join([code, model.upper(), *cells, desc]))
        print(lines[-1], f"({time.time() - start:.0f}s)", flush=True)

    OUT.write_text("\n".join(lines) + "\n", encoding="utf-8")


if __name__ == "__main__":
    main()
