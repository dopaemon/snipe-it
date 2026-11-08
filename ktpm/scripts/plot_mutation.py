"""Vẽ biểu đồ số mutant bị giết theo từng bộ ca từ ktpm/results/mutation.tsv.

Xuất ktpm/docs/figures/mutation-score.svg (không cần thư viện ngoài).
Chạy: python3 ktpm/scripts/plot_mutation.py
"""

import csv
from pathlib import Path

KTPM = Path(__file__).parents[1]
CASES = KTPM / "cases"
OUT = KTPM / "docs" / "figures" / "mutation-score.svg"
SUITES = [("m1", "2way"), ("m1", "3way"), ("m1", "random"), ("m1", "neg2way"), ("m1", "neg3way"),
          ("m2", "2way"), ("m2", "3way"), ("m2", "random"), ("m2", "full")]
BAR, INK, MUTED, GRID, SURFACE = "#2a78d6", "#0b0b0b", "#52514e", "#e1e0d9", "#fcfcfb"


def main() -> None:
    rows = list(csv.DictReader((KTPM / "results" / "mutation.tsv").open(encoding="utf-8"), delimiter="\t"))
    data = []
    for model, suite in SUITES:
        mutants = [r for r in rows if r["model"].lower() == model]
        killed = sum(r[suite] == "X" for r in mutants)
        cases = sum(1 for _ in (CASES / f"{model}_{suite}.tsv").open()) - 1
        data.append((f"{model.upper()} {suite} ({cases} ca)", killed, len(mutants)))

    width, left, top, row_h = 720, 190, 56, 30
    plot_w = width - left - 70
    height = top + row_h * len(data) + 40
    most = max(total for *_, total in data)
    x = lambda v: left + plot_w * v / most

    svg = [f'<svg xmlns="http://www.w3.org/2000/svg" width="{width}" height="{height}" '
           f'font-family="Helvetica, Arial, sans-serif" font-size="13">',
           f'<rect width="100%" height="100%" fill="{SURFACE}"/>',
           f'<text x="16" y="24" font-size="16" font-weight="bold" fill="{INK}">Số mutant bị phát hiện theo bộ ca</text>',
           f'<text x="16" y="44" fill="{MUTED}">M1 có 6 mutant, M2 có 5 (MU10 là mutant tương đương, không bộ nào giết được)</text>']
    for v in range(most + 1):
        svg.append(f'<line x1="{x(v):.1f}" y1="{top - 6}" x2="{x(v):.1f}" y2="{top + row_h * len(data)}" stroke="{GRID}"/>')
        svg.append(f'<text x="{x(v):.1f}" y="{top + row_h * len(data) + 18}" fill="{MUTED}" text-anchor="middle">{v}</text>')
    for i, (label, killed, total) in enumerate(data):
        y = top + i * row_h
        svg.append(f'<text x="{left - 10}" y="{y + 18}" fill="{INK}" text-anchor="end">{label}</text>')
        svg.append(f'<rect x="{left}" y="{y + 5}" width="{x(killed) - left:.1f}" height="{row_h - 12}" rx="2" fill="{BAR}">'
                   f'<title>{label}: {killed}/{total} mutant</title></rect>')
        svg.append(f'<text x="{x(killed) + 6:.1f}" y="{y + 18}" fill="{MUTED}">{killed}/{total}</text>')
    svg.append("</svg>")
    OUT.write_text("\n".join(svg) + "\n", encoding="utf-8")
    print(OUT)


if __name__ == "__main__":
    main()
