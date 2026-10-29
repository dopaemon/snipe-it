"""Sinh bộ ca chính thức cho M1, M2 bằng PICT và đo độ phủ t-way.

Với mỗi mô hình xuất ra ktpm/cases/:
  <m>_2way.tsv    pict <m>.pict            (pairwise)
  <m>_3way.tsv    pict <m>.pict /o:3
  <m>_full.tsv    pict <m>.pict /o:<số tham số>  (toàn bộ tổ hợp hợp lệ)
  <m>_random.tsv  lấy ngẫu nhiên từ _full, cùng số ca với _2way, seed cố định
  <m>_neg2way.tsv, <m>_neg3way.tsv  từ <m>neg.pict (giá trị âm ~), nếu file có

Chạy: python3 ktpm/models/generate_suites.py   (cần lệnh `pict` trong PATH)
"""

import random
import subprocess
from itertools import combinations
from pathlib import Path

HERE = Path(__file__).parent
OUT = HERE.parent / "cases"
SEED = 20261128


def pict(model: Path, order: int) -> list[str]:
    out = subprocess.run(["pict", str(model), f"/o:{order}"], check=True, capture_output=True, text=True).stdout
    return out.strip().splitlines()


def tuples(rows: list[list[str]], t: int) -> set:
    return {tuple((i, r[i]) for i in idx) for r in rows for idx in combinations(range(len(r)), t)}


def coverage(suite: list[list[str]], full: list[list[str]], t: int) -> str:
    need = tuples(full, t)
    return f"{len(tuples(suite, t) & need)}/{len(need)}"


def main() -> None:
    OUT.mkdir(exist_ok=True)
    for name in ("m1", "m2"):
        model = HERE / f"{name}.pict"
        header, *pairwise = pict(model, 2)
        full = pict(model, header.count("\t") + 1)[1:]
        suites = {
            "2way": pairwise,
            "3way": pict(model, 3)[1:],
            "full": full,
        }
        suites["random"] = random.Random(SEED).sample(full, len(suites["2way"]))
        negative = HERE / f"{name}neg.pict"
        if negative.exists():
            suites["neg2way"] = [l.replace("~", "") for l in pict(negative, 2)[1:]]
            suites["neg3way"] = [l.replace("~", "") for l in pict(negative, 3)[1:]]

        for suite, lines in suites.items():
            (OUT / f"{name}_{suite}.tsv").write_text("\n".join([header, *lines]) + "\n", encoding="utf-8")

        rows = {k: [l.split("\t") for l in v] for k, v in suites.items()}
        for suite, r in rows.items():
            print(f"{name.upper()} {suite:7} {len(r):5} ca | "
                  f"phủ 2-way {coverage(r, rows['full'], 2):9} | 3-way {coverage(r, rows['full'], 3)}")


if __name__ == "__main__":
    main()
