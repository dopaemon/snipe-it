#!/usr/bin/env bash
# run_pairwise_tests.sh – sinh bộ ca bằng PICT rồi chạy harness PHPUnit cho từng bộ.
# Kết quả JUnit XML và tóm tắt ghi vào ktpm/results/.
# Dùng: [KTPM_RESULTS=ktpm/results] bash ktpm/scripts/run_pairwise_tests.sh [2way 3way random full]
set -euo pipefail
cd "$(dirname "$0")/../.."

SUITES=("${@:-2way 3way random neg2way neg3way}")
read -r -a SUITES <<< "${SUITES[*]}"
RESULTS="${KTPM_RESULTS:-ktpm/results}"
mkdir -p "$RESULTS"
rm -f "$RESULTS/summary.txt"

python3 ktpm/models/generate_suites.py | tee "$RESULTS/coverage.txt"

for suite in "${SUITES[@]}"; do
    for pair in m1:CreateAssetPairwiseTest m2:CheckoutPermissionPairwiseTest m3:AssetIndexFilterPairwiseTest; do
        model="${pair%%:*}" test="${pair#*:}"
        [ -f "ktpm/cases/${model}_${suite}.tsv" ] || continue
        out="$RESULTS/${test}_${suite}"
        start=$(date +%s)
        KTPM_SUITE="$suite" vendor/bin/phpunit "tests/Feature/Ktpm/${test}.php" \
            --log-junit "${out}.xml" > "${out}.log" 2>&1 || true
        echo "${suite} ${test}: $(grep -E '^(OK|Tests:)' "${out}.log" | tail -1) ($(( $(date +%s) - start ))s)" \
            | tee -a "$RESULTS/summary.txt"
    done
done
