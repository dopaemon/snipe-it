"""Đọc JUnit XML trong ktpm/results/ và in bảng metrics cho báo cáo phần G.

Mỗi ca lỗi được quy về "lớp lỗi" theo tổ hợp tham số kích hoạt nó, nhờ đó so
được bộ nào phát hiện bao nhiêu lớp lỗi (không chỉ bao nhiêu ca đỏ).

Chạy: python3 ktpm/scripts/analyze_results.py [thư mục kết quả]

Trên GitHub Actions (có biến GITHUB_STEP_SUMMARY) script ghi thêm bảng Markdown
vào trang tóm tắt và một annotation cho mỗi lớp lỗi.

KTPM_KNOWN liệt kê các defect đã biết (vd "D1 D2"). Khi đặt biến này, ca đỏ thuộc
defect đã biết chỉ là cảnh báo; mã thoát là 1 khi có ca đỏ chưa phân loại hoặc khi
một defect đã biết không còn bị phát hiện (bộ ca yếu đi hoặc mã đã đổi). Không đặt
biến thì mọi ca đỏ đều làm mã thoát là 1.
"""

import os
import re
import sys
import xml.etree.ElementTree as ET
from pathlib import Path

RESULTS = Path(sys.argv[1]) if len(sys.argv) > 1 else Path(__file__).parents[1] / "results"
TESTS = {"m1": "CreateAssetPairwiseTest", "m2": "CheckoutPermissionPairwiseTest", "m3": "AssetIndexFilterPairwiseTest"}
HEADERS = {
    "m1": "Company Model Status Checkout Location Supplier Cost Tag".split(),
    "m2": "VaiTro FMCS CongTy LoaiDT Dich".split(),
    "m3": "VaiTro FMCS Floater HienLuuTru LoaiTrangThai StatusId LocCongTy TimKiem DanhMuc DoiTuongGiu SapXep".split(),
}


def defect_class(model: str, case: dict) -> str:
    if model == "m1" and case["Status"] != "Deployable" and case["Checkout"] != "Khong":
        return "D1: tạo tài sản trạng thái không deployable kèm checkout không bị chặn"
    if model == "m3" and case["SapXep"] == "assigned_to" and case["DoiTuongGiu"] == "Location":
        return "D2: sắp xếp theo người giữ dùng tên user trùng id với location"
    return "khác: " + ",".join(case.values())


def load(model: str, suite: str):
    path = RESULTS / f"{TESTS[model]}_{suite}.xml"
    if not path.exists() or path.stat().st_size == 0:
        return None
    cases = ET.parse(path).getroot().iter("testcase")
    total, failed = 0, []
    for tc in cases:
        total += 1
        if tc.find("failure") is not None or tc.find("error") is not None:
            label = re.search(r"#\d+ ([^\"]*)", tc.get("name")).group(1)
            failed.append(dict(zip(HEADERS[model], label.split(","))))
    return total, failed


def main() -> int:
    print(f"{'Mô hình':8}{'Bộ':8}{'Số ca':>7}{'Ca lỗi':>8}  Lớp lỗi phát hiện")
    rows, found = [], {}
    for model in TESTS:
        for suite in ("2way", "3way", "random", "neg2way", "neg3way", "full"):
            res = load(model, suite)
            if res is None:
                continue
            total, failed = res
            classes = sorted({defect_class(model, c) for c in failed})
            for c in failed:
                found.setdefault(defect_class(model, c), []).append(f"{model.upper()} {suite}")
            rows.append((model.upper(), suite, total, len(failed), "; ".join(classes) or "-"))
            print(f"{model.upper():8}{suite:8}{total:7}{len(failed):8}  {rows[-1][4]}")

    if os.environ.get("GITHUB_STEP_SUMMARY"):
        with open(os.environ["GITHUB_STEP_SUMMARY"], "a", encoding="utf-8") as out:
            out.write("## Kết quả kiểm thử tổ hợp\n\n| Mô hình | Bộ | Số ca | Ca đỏ | Lớp lỗi |\n|---|---|---|---|---|\n")
            out.writelines(f"| {m} | {s} | {t} | {f} | {c} |\n" for m, s, t, f, c in rows)

    known = os.environ.get("KTPM_KNOWN", "").split()
    bad = False
    for defect, where in found.items():
        # Lớp "khác" là ca đỏ chưa phân loại: lỗi mới hoặc oracle sai, cần người xem.
        code = defect.split(":")[0]
        level = "warning" if code in known else "error"
        bad |= level == "error"
        print(f"::{level} title={code}::{defect} ({len(where)} ca, bộ {', '.join(sorted(set(where)))})")
    for code in known:
        if not any(d.split(":")[0] == code for d in found):
            bad = True
            print(f"::error title={code} không còn bị phát hiện::bộ ca không còn bắt được {code}: kiểm tra mô hình/harness, hoặc mã đã sửa lỗi thì bỏ {code} khỏi KTPM_KNOWN")
    return 1 if bad else 0


if __name__ == "__main__":
    sys.exit(main())
