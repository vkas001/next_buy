# -*- coding: utf-8 -*-
"""Convert the ZKTeco 'Attendance PUSH Communication Protocol' PDF to Markdown.

Layout facts measured from the file (Scribd export: page raster + text layer):
  running header  y~22                     -> dropped
  running footer  y~704                    -> dropped
  body text       9.6pt  font1
  table body      9.6/8.7pt font1  +  8.2/9.2pt font9/11 (code-ish values)
  table header    8.2pt font2  or  9.2pt font3
  captions        9.2pt  font3
  code samples    8.2 / 9.2pt  font9 / font11
  bullets         3.4pt  font7  (glyph only)
  headings        16.5 & 14.8 h1 / 13.1 h2 / 12.3 h2 / 11.6 h3
Tables carry no ruling lines, so they are recovered from column geometry:
y-bands -> cells -> runs of rows sharing a column layout -> row grid.

Paths are derived from this file's location, so the skill folder is portable:
    source/Attendance-PUSH-Communication-Protocol-20240712-1.pdf  (input)
    reference/full-protocol.md                                    (output)
    figures/                                                      (extracted images)
"""
import os
import re
import sys

import pymupdf as fitz

SKILL = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
PDF = os.path.join(SKILL, "source",
                   "Attendance-PUSH-Communication-Protocol-20240712-1.pdf")
OUT = os.path.join(SKILL, "reference", "full-protocol.md")
FIGDIR = os.path.join(SKILL, "figures")
# relative link prefix used inside OUT to reach FIGDIR, e.g. "../figures"
FIGLINK = os.path.relpath(FIGDIR, os.path.dirname(OUT)).replace("\\", "/")

TOP, BOT = 40.0, 693.0
CELL_GAP = 10.0       # x-gap that separates two cells inside one y-band
COL_GAP = 14.0        # x-gap that separates two table columns
SIG_TOL = 45.0        # x tolerance when comparing two row signatures
CODE_FONTS = {"font9", "font11"}
BULLET_FONTS = {"font7"}
HEADINGS = {"h1": 2, "h2": 3, "h3": 4}
ORD_RE = re.compile(r"^(\d+)[.)]\s*(.*)$")
FIG_MIN_H = 58.0
FULL_WIDTH = 450.0    # a body line ending past this x is a paragraph's last line


# --------------------------------------------------------------------------- utils
def norm(s):
    s = s.replace("\u00a0", " ")
    return re.sub(r"[ \t]+", " ", s).strip()


def cluster(vals, gap):
    out = []
    for v in sorted(vals):
        if out and v - out[-1][-1] <= gap:
            out[-1].append(v)
        else:
            out.append([v])
    return [sum(c) / len(c) for c in out]


def ink_fraction(page, rect, dpi=60):
    """Fraction of *real* ink; light greys (227 watermark, 242 band) excluded."""
    if rect.height <= 0 or rect.width <= 0:
        return 0.0
    pix = page.get_pixmap(dpi=dpi, clip=rect)
    s, n = pix.samples, pix.n
    if not s:
        return 0.0
    return sum(1 for k in range(0, len(s), n) if s[k] < 200) / (pix.width * pix.height)


def ink_extent(page, y_start, step, limit):
    """Walk from y_start in `step` direction while ink is present."""
    y, last, miss = y_start, y_start, 0
    while last + step <= limit and miss < 3:
        y = last + step
        if ink_fraction(page, fitz.Rect(46, min(last, y), 478, max(last, y))) > 0.006:
            y, miss = y, 0
        else:
            miss += 1
        last = y
    return last


# --------------------------------------------------------------------------- lines
class L:
    __slots__ = ("x0", "y0", "x1", "y1", "spans")

    def __init__(self, bbox, spans):
        self.x0, self.y0, self.x1, self.y1 = bbox
        spans.sort(key=lambda s: s[3])
        self.spans = spans

    @property
    def text(self):
        return norm("".join(s[0] for s in self.spans))

    @property
    def size(self):
        return max(s[1] for s in self.spans)

    @property
    def fonts(self):
        return {s[2] for s in self.spans}

    @property
    def ymid(self):
        return (self.y0 + self.y1) / 2


def page_lines(page):
    out = []
    for blk in page.get_text("dict")["blocks"]:
        if blk["type"]:
            continue
        for ln in blk["lines"]:
            if not (TOP <= ln["bbox"][1] <= BOT):
                continue
            spans = [(s["text"], round(s["size"], 1), s["font"], s["bbox"][0], s["bbox"][2])
                     for s in ln["spans"] if s["text"].strip()]
            if spans and (t := norm("".join(s[0] for s in spans))):
                out.append(L(ln["bbox"], spans))
    out.sort(key=lambda l: (round(l.y0, 1), l.x0))
    return out


def ybands(lines, tol=3.5):
    bands = []
    for l in lines:
        if bands and abs(bands[-1][0].y0 - l.y0) <= tol:
            bands[-1].append(l)
        else:
            bands.append([l])
    for b in bands:
        b.sort(key=lambda l: l.x0)
    return bands


def band_text(band):
    return norm(" ".join(l.text for l in sorted(band, key=lambda l: l.x0) if l.text))


def band_cells(band):
    """Split one y-band into cells separated by a horizontal gap."""
    cells, cur = [], [band[0]]
    for l in band[1:]:
        if l.x0 - cur[-1].x1 > CELL_GAP:
            cells.append(cur)
            cur = [l]
        else:
            cur.append(l)
    cells.append(cur)
    return cells


# --------------------------------------------------------------------------- roles
def line_kind(l):
    sz, fn = l.size, l.fonts
    if sz < 4.5 or fn & BULLET_FONTS:
        return "bullet"
    if sz >= 13.5:
        return "h1"
    if 12.0 <= sz < 13.5:
        return "h2"
    if 11.0 <= sz < 12.0:
        return "h3"
    if "font3" in fn and 8.8 <= sz < 9.5:
        return "cap"
    if fn == {"font2"} and sz < 8.6:
        return "cellhead"
    if fn <= CODE_FONTS:
        return "code"
    return "body"


def head_level(band):
    kinds = [line_kind(l) for l in band]
    for k in ("h1", "h2", "h3"):
        if k in kinds:
            return HEADINGS[k]
    return None


# --------------------------------------------------------------------------- tables
def cell_text(lines):
    txt = norm(" ".join(l.text for l in sorted(lines, key=lambda l: l.x0) if l.text))
    fonts = set()
    for l in lines:
        fonts |= l.fonts
    return txt, fonts


def cell_box(lines):
    return min(l.x0 for l in lines), max(l.x1 for l in lines)


def build_grid(bands):
    """Build a row/column grid for one table run.

    Columns are clustered by cell centre-x (Scribd centres header text over the
    column, so centre alignment survives header/body disagreement).  The sparsest
    column (fewest cells) provides the row anchors; every cell is then assigned to
    the nearest anchor row by vertical centre.
    """
    allc = []
    for i, b in enumerate(bands):
        for c in band_cells(b):
            txt, fonts = cell_text(c)
            if not txt:
                continue
            x0, x1 = cell_box(c)
            ymid = (min(l.y0 for l in c) + max(l.y1 for l in c)) / 2
            allc.append((i, (x0 + x1) / 2, ymid, txt, fonts))
    if not allc:
        return [], set(), []
    colx = cluster([c[1] for c in allc], 26.0)
    ncol = len(colx)
    colcells = [[] for _ in range(ncol)]
    for c in allc:
        colcells[min(range(ncol), key=lambda j: abs(colx[j] - c[1]))].append(c)
    counts = [len(cc) for cc in colcells]
    med = sorted(counts)[(len(counts) - 1) // 2]
    freq = {}
    for n in counts:
        freq[n] = freq.get(n, 0) + 1
    target = max(freq.items(), key=lambda kv: (kv[1], -abs(kv[0] - med)))[0]
    if target < 2:
        return [], set(), []
    key = min((k for k in range(ncol) if counts[k] == target), default=0)
    rows = sorted(colcells[key], key=lambda c: c[2])
    rowy = [c[2] for c in rows]
    grid = [[("", set(), 0) for _ in range(ncol)] for _ in range(len(rows))]
    consumed = set()
    for k in range(ncol):
        for c in colcells[k]:
            ri = min(range(len(rows)), key=lambda j: abs(rowy[j] - c[2]))
            cur = grid[ri][k]
            grid[ri][k] = (norm(cur[0] + " " + c[3]) if cur[0] else c[3],
                           cur[1] | c[4], cur[2] + 1)
            consumed.add(c[0])
    unplaced = [band_text(bands[i]) for i in range(len(bands)) if i not in consumed]
    return grid, consumed, unplaced


def render_cell(payload):
    txt, fonts, _ = payload
    if not txt:
        return ""
    t = "`" + txt + "`" if fonts and fonts <= CODE_FONTS else txt
    return t.replace("|", "\\|")


def render_table(grid):
    if len(grid) < 2 or not grid[0]:
        return None
    ncol = len(grid[0])
    row0_hdr = sum(1 for c in grid[0] if c[0]) >= 2 \
        and all((not c[0]) or c[1] <= {"font2", "font3"} for c in grid[0])
    keep = [c for c in range(ncol) if any(row[c][0] for row in grid)]
    # drop columns that only occur in a header row (centred header artefacts)
    if row0_hdr:
        keep = [c for c in keep if sum(1 for r in range(1, len(grid)) if grid[r][c][0]) > 0]
    if len(keep) < 2:
        return None
    hdr = None
    if row0_hdr:
        hdr = [render_cell(grid[0][c]) for c in keep]
    elif len(grid) >= 3 and all(grid[0][c][0] for c in keep) \
            and all(len(grid[0][c][0]) < 45 for c in keep):
        hdr = [render_cell(grid[0][c]) for c in keep]
    start = 1 if hdr is not None else 0
    body = [[render_cell(grid[r][c]) for c in keep] for r in range(start, len(grid))]
    body = [r for r in body if any(r)]
    if not body:
        return None
    out = []
    if hdr:
        out.append("| " + " | ".join(hdr) + " |")
    out.append("| " + " | ".join(["---"] * len(keep)) + " |")
    out += ["| " + " | ".join(r) + " |" for r in body]
    return "\n".join(out)


def extract_tables(bands):
    """-> ({first_band_index: md}, {first_band_index: [extra]}, consumed_set)"""
    isrow = [len(band_cells(b)) >= 2 for b in bands]
    if not any(isrow):
        return {}, {}, set()

    def absorbable(b):
        if len(band_cells(b)) != 1 or min(l.x0 for l in b) < 70:
            return False
        return not any(line_kind(l) in ("cap", "cellhead", "h1", "h2", "h3", "bullet")
                       for l in b)

    runs, cur = [], None

    def close():
        nonlocal cur
        if cur and sum(1 for k in cur["idx"] if isrow[k]) >= 2:
            runs.append(cur)
        cur = None

    for i in range(len(bands)):
        y = bands[i][0].y0
        if cur is None:
            if isrow[i]:
                cur = {"idx": [i], "last": y}
            continue
        if y - cur["last"] > 25.0:
            close()
            if isrow[i]:
                cur = {"idx": [i], "last": y}
        elif isrow[i]:
            cur["idx"].append(i)
            cur["last"] = y
        elif absorbable(bands[i]):
            cur["idx"].append(i)
            cur["last"] = y
        else:
            close()
    close()

    claimed = set()
    for run in runs:
        idxs = run["idx"]
        while idxs:
            j = idxs[0] - 1
            if j < 0 or j in claimed:
                break
            b = bands[j]
            if not absorbable(b) or bands[idxs[0]][0].y0 - b[0].y0 > 25.0:
                break
            idxs.insert(0, j)
        run["idx"] = idxs
        claimed |= set(idxs)

    tables, extras, consumed = {}, {}, set()
    for run in runs:
        idxs = run["idx"]
        grid, used, unplaced = build_grid([bands[i] for i in idxs])
        md = render_table(grid)
        if not md:
            continue
        consumed |= {idxs[j] for j in used}
        tables[idxs[0]] = md
        if unplaced:
            extras[idxs[0]] = unplaced
    return tables, extras, consumed


# --------------------------------------------------------------------------- figures
def find_figures(page, outdir, counter):
    ys = sorted((l.y0, l.y1) for l in page_lines(page))
    spans, prev = [], 60.0
    for y0, y1 in ys:
        if y0 - prev > FIG_MIN_H:
            spans.append((prev, y0 - 4))
        prev = max(prev, y1)
    if 688 - prev > FIG_MIN_H:
        spans.append((prev + 4, 688))
    figs = []
    for a, b in spans:
        if b - a < FIG_MIN_H:
            continue
        top = ink_extent(page, a, -6, 0) if a > 60 else a
        top = min(a, ink_extent(page, a, -6, 0) if a > 66 else a)
        bot = ink_extent(page, b, 6, 692) if b < 688 else b
        bot = max(b, bot)
        if bot - top < FIG_MIN_H:
            continue
        if ink_fraction(page, fitz.Rect(46, top, 478, bot)) < 0.012:
            continue
        counter[0] += 1
        name = f"figure-{counter[0]:02d}-p{page.number + 1}.png"
        page.get_pixmap(dpi=170, clip=fitz.Rect(46, top, 478, bot)).save(
            os.path.join(outdir, name))
        figs.append((top, bot, name))
    return figs


# --------------------------------------------------------------------------- page text
def is_list_start(band):
    if any(line_kind(l) == "bullet" for l in band):
        return True
    l = band[0]
    return bool(ORD_RE.match(band_text(band))) and l.x0 < 82


def render_body_block(bands, i, n, table_idx):
    """Merge body bands into paragraph / list-item blocks. Returns (out, next_i)."""
    out, first = [], bands[i]
    x0 = min(l.x0 for l in first)
    bulleted = any(line_kind(l) == "bullet" for l in first)
    m = ORD_RE.match(band_text(first))
    numbered = bool(m) and first[0].x0 < 82
    buf = [band_text(first)]
    j = i + 1
    while j < n:
        if j in table_idx:
            break
        b = bands[j]
        if any(line_kind(l) in HEADINGS for l in b) or line_kind(b[0]) in ("cap", "cellhead", "code"):
            break
        if b[0].y0 - bands[j - 1][0].y0 > 17.0:
            break
        if is_list_start(b):
            break
        if not bulleted and abs(min(l.x0 for l in b) - x0) > 3:
            break
        buf.append(band_text(b))
        j += 1
        if max(l.x1 for l in b) >= FULL_WIDTH:
            break

    if bulleted:
        it = ORD_RE.match(" ".join(buf))
        if it:
            out.append(f"{it.group(1)}. {it.group(2)}")
        else:
            out.append("- " + " ".join(buf))
    elif numbered:
        out.append((f"{m.group(1)}. {m.group(2)} " + " ".join(buf[1:])).strip())
    else:
        out.append(" ".join(buf))
    return out, j


def build_page(page, figs):
    bands = ybands(page_lines(page))
    tables, extras, consumed = extract_tables(bands)
    out, i, n, done = [], 0, len(bands), set()
    while i < n:
        for a, b, name in figs:
            if a - 2 <= bands[i][0].y0 <= b + 2 and name not in done:
                out.append(f"![Figure]({FIGLINK}/{name})")
                done.add(name)
        if i in tables:
            out.extend(extras.get(i, ()))
            out.append(tables[i])
            i += 1
            continue
        if i in consumed:
            i += 1
            continue
        band = bands[i]
        if all(line_kind(l) == "bullet" for l in band):
            i += 1
            continue
        lvl = head_level(band)
        if lvl:
            out.append("#" * lvl + " " + band_text(band))
            i += 1
            continue
        kinds = [line_kind(l) for l in band]
        if "code" in kinds and "body" not in kinds:
            x0 = min(l.x0 for l in band)
            lines, j = [], i
            while j < n and j not in consumed and j not in tables:
                b = bands[j]
                if any(line_kind(l) != "code" for l in b) \
                        or abs(min(l.x0 for l in b) - x0) > 4 \
                        or (j > i and b[0].y0 - bands[j - 1][0].y0 > 17.0):
                    break
                txt = " ".join(l.text for l in sorted(b, key=lambda l: l.x0))
                if lines and max(l.x1 for l in bands[j - 1]) >= 445.0:
                    lines[-1] += txt
                else:
                    lines.append(txt)
                j += 1
            out.append("```\n" + "\n".join(lines) + "\n```")
            i = j
            continue
        if all(k in ("cap", "cellhead") for k in kinds):
            for l in sorted(band, key=lambda l: l.x0):
                t = l.text
                out.append(f"**{t}**" if t else "")
            i += 1
            continue
        if i in extras:
            out.extend(extras[i])
        block, i = render_body_block(bands, i, n, tables)
        out.extend(block)
    return out


# --------------------------------------------------------------------------- main
def render_toc(page):
    out = ["## Table of Contents", ""]
    for band in ybands(page_lines(page)):
        t = band_text(band)
        if not t or t.lower().startswith("table of contents"):
            continue
        m = re.match(r"^(.*?)\s*[\.\u2026]{3,}\s*(\d+)\s*$", t)
        if not m:
            continue
        head, pgno = m.group(1).strip(), m.group(2)
        mm = re.match(r"^((?:\d+\.)*\d+)\s+(.*)$", head)
        if mm:
            num, title, depth = mm.group(1), mm.group(2), min(mm.group(1).count("."), 3)
        else:
            mm = re.match(r"^(APPENDIX\s+\d+)\s*(.*)$", head)
            if not mm or not mm.group(2):
                continue
            num, title, depth = mm.group(1), mm.group(2), 0
        out.append(f"{'    ' * depth}- {num} {title} ... p. {pgno}")
    return out


def main():
    doc = fitz.open(PDF)
    os.makedirs(FIGDIR, exist_ok=True)
    counter = [0]
    figs = {p.number: ([] if p.number in (0, 161) else find_figures(p, FIGDIR, counter))
            for p in doc}
    if "--figs-only" in sys.argv:
        print("figures:", counter[0])
        return

    md = ["# Attendance PUSH Communication Protocol", "",
          "**PUSH SDK** &mdash; Attendance PUSH Communication Protocol", "",
          "| Item | Value |", "| --- | --- |",
          "| Date | July 2024 |", "| Software Version | 2.4.2 |",
          "| Doc Version | 4.8 |", "| Language | English |", "",
          "> Thank you for choosing our product. Please read the instructions carefully "
          "before operation. Follow these instructions to ensure that the product is "
          "functioning properly. The images shown in this manual are for illustrative "
          "purposes only.", "",
          "> For further details, please visit our company's website: "
          "[www.zkteco.com](http://www.zkteco.com)", ""]

    for pno in range(doc.page_count):
        if pno == 0:
            continue
        md.append(f"<!-- p{pno + 1} -->")
        if pno in (8, 9, 10):
            md += render_toc(doc[pno])
        elif pno == 161:
            md.append("## ZKTeco")
            for band in ybands(page_lines(doc[pno])):
                t = band_text(band)
                if t:
                    md += [t, ""]
        else:
            md += build_page(doc[pno], figs[pno])
        md.append("")

    text = re.sub(r"\n{3,}", "\n\n", "\n".join(md))
    with open(OUT, "w", encoding="utf-8", newline="\n") as f:
        f.write(text)
    print("wrote", OUT, "| figures:", counter[0], "| chars:", len(text))


if __name__ == "__main__":
    main()
