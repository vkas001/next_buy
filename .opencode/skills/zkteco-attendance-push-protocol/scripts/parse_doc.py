#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""Re-extract protocol sections from the ZKTeco PUSH PDF into Markdown.

The curated files under ``knowledge/`` and ``reference/`` are the primary
reference for the skill.  This script regenerates a raw, page-accurate dump from
the source PDF so a detail can always be checked against the original.

Usage (from the skill root or scripts/ directory):

    python scripts/parse_doc.py                     # write raw dumps to ./build
    python scripts/parse_doc.py --list              # show the section map
    python scripts/parse_doc.py --out build          # same as default
    python scripts/parse_doc.py --out knowledge      # overwrite curated files
    python scripts/parse_doc.py --pdf C:\\path\\protocol.pdf

Requires ``pymupdf`` (``pip install pymupdf``).  The source PDF is bundled with
this skill at ``source/Attendance-PUSH-Communication-Protocol-20240712-1.pdf``
and is found automatically; ``--pdf`` overrides the lookup.

Page ranges below are 1-based inclusive PDF pages, matching the document's own
page markers (the ``<!-- pN -->`` comments in the converted Markdown).
"""
from __future__ import annotations

import argparse
import re
import sys
from pathlib import Path

try:  # pymupdf ships both import names depending on version
    import pymupdf as fitz  # type: ignore
except ImportError:  # pragma: no cover
    try:
        import fitz  # type: ignore
    except ImportError:
        sys.stderr.write(
            "error: pymupdf is required (pip install pymupdf)\n")
        raise SystemExit(2)

SKILL_ROOT = Path(__file__).resolve().parent.parent
DEFAULT_PDF_NAMES = (
    "Attendance-PUSH-Communication-Protocol-20240712-1.pdf",
)
TOP_MARGIN = 40.0     # drop running headers above this y
BOTTOM_MARGIN = 693.0  # drop running footers below this y
PAGE_NUM_RE = re.compile(r"^\s*\d{1,3}\s*$")

# out file, title, list of (start_page, end_page) 1-based inclusive
EXTRACT = [
    ("knowledge/00-overview.md",
     "Overview, Encoding, HTTP, Definitions, Functions, Process (Sections 1-4)",
     [(12, 18)]),
    ("knowledge/01-initialization.md",
     "Initialization Information Exchange (Section 5)",
     [(19, 25)]),
    ("knowledge/02-encryption.md",
     "Exchange of Public Keys / Factors (Sections 6-7) + Appendix 8",
     [(26, 27), (155, 158)]),
    ("knowledge/03-push-config.md",
     "Pushing Configuration Information (Section 8)",
     [(28, 31)]),
    ("knowledge/04-update-info.md",
     "Uploading Update Information (Section 9)",
     [(32, 33)]),
    ("knowledge/05-heartbeat.md",
     "Heartbeat (Section 10)",
     [(34, 35)]),
    ("knowledge/06-uploading-data.md",
     "Uploading Data (Section 11)",
     [(36, 82)]),
    ("knowledge/07-get-commands.md",
     "Get Command (Section 12)",
     [(83, 140)]),
    ("knowledge/08-command-reply.md",
     "Command Reply (Section 13)",
     [(141, 143)]),
    ("knowledge/09-remote-attendance.md",
     "Remote Attendance (Section 14)",
     [(144, 145)]),
    ("knowledge/10-appendices.md",
     "Appendices (source pages 146-161)",
     [(146, 148), (152, 154), (159, 161)]),
    ("reference/error-codes.md",
     "Error Codes (Appendix 1 + Appendix 9)",
     [(146, 146), (159, 159)]),
    ("reference/language-codes.md",
     "Language Codes (Appendix 2)",
     [(147, 148)]),
    ("reference/operation-codes.md",
     "Operation Codes (Appendix 3-5)",
     [(148, 152)]),
    ("reference/verification-modes.md",
     "Verification Modes (Appendix 7)",
     [(154, 155)]),
    ("reference/biometric-types.md",
     "Biometric Type Index Definition (Appendix 10)",
     [(160, 161)]),
]


def find_pdf(explicit: str | None) -> Path:
    if explicit:
        p = Path(explicit)
        if not p.is_file():
            raise SystemExit(f"error: PDF not found: {p}")
        return p
    search_dirs = [
        SKILL_ROOT / "source",   # bundled with the skill
        SKILL_ROOT / "reference",
        SKILL_ROOT,
        SKILL_ROOT.parent,       # legacy: PDF kept next to the skill folder
        Path.cwd(),
    ]
    seen: set[Path] = set()
    for d in search_dirs:
        if d in seen:
            continue
        seen.add(d)
        for name in DEFAULT_PDF_NAMES:
            p = d / name
            if p.is_file():
                return p
    raise SystemExit(
        "error: source PDF not found. Pass --pdf <path>.\n"
        f"       looked in: {', '.join(str(d) for d in seen)}")


def norm(s: str) -> str:
    return re.sub(r"[ \t]+", " ", s.replace("\u00a0", " ")).strip()


def page_text(page) -> list[str]:
    """Return cleaned text lines for one page (running header/footer dropped)."""
    out: list[str] = []
    for block in page.get_text("dict")["blocks"]:
        if block.get("type"):
            continue
        for line in block.get("lines", []):
            y0 = line["bbox"][1]
            if not (TOP_MARGIN <= y0 <= BOTTOM_MARGIN):
                continue
            spans = [s["text"] for s in line.get("spans", []) if s["text"].strip()]
            text = norm("".join(spans))
            if not text or PAGE_NUM_RE.match(text):
                continue
            out.append(text)
    return out


def extract_range(doc, start: int, end: int) -> list[str]:
    lines = []
    for pno in range(start - 1, end):  # 1-based -> 0-based
        lines.append(f"<!-- pdf page {pno + 1} -->")
        lines.extend(page_text(doc[pno]))
        lines.append("")
    return lines


def render(doc, out_rel: str, title: str, ranges: list[tuple[int, int]]) -> str:
    body = [f"# {title}", "",
            f"> Raw extraction from the source PDF. Pages: "
            f"{', '.join(f'{a}-{b}' for a, b in ranges)}.", ""]
    for a, b in ranges:
        body.extend(extract_range(doc, a, b))
    text = "\n".join(body)
    return re.sub(r"\n{3,}", "\n\n", text).rstrip() + "\n"


def main(argv: list[str] | None = None) -> int:
    ap = argparse.ArgumentParser(description=__doc__,
                                 formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("--pdf", help="path to the source PDF")
    ap.add_argument("--out", default="build",
                    help="output directory (default: ./build)")
    ap.add_argument("--list", action="store_true",
                    help="print the section map and exit")
    args = ap.parse_args(argv)

    if args.list:
        for out, title, ranges in EXTRACT:
            pages = ", ".join(f"{a}-{b}" for a, b in ranges)
            print(f"{out:<38} pages {pages:<16} {title}")
        return 0

    pdf = find_pdf(args.pdf)
    out_root = Path(args.out)
    if not out_root.is_absolute():
        out_root = SKILL_ROOT / out_root
    doc = fitz.open(pdf)
    print(f"source: {pdf} ({doc.page_count} pages)")
    for out_rel, title, ranges in EXTRACT:
        dest = out_root / out_rel
        dest.parent.mkdir(parents=True, exist_ok=True)
        dest.write_text(render(doc, out_rel, title, ranges), encoding="utf-8", newline="\n")
        print(f"wrote  {dest.relative_to(out_root.parent) if out_root.parent in dest.parents else dest}")
    print(f"done: {len(EXTRACT)} sections -> {out_root}")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
