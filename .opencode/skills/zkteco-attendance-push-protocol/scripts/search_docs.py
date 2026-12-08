#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""Grep the ZKTeco PUSH protocol knowledge base and reference tables.

Searches every ``.md`` file under ``knowledge/`` and ``reference/`` and prints
matching lines with optional surrounding context.  The large converted manual
``reference/full-protocol.md`` is skipped by default; pass ``--raw`` to include
it.  Stdlib only.

Usage:

    python scripts/search_docs.py TransFlag
    python scripts/search_docs.py "MultiBioDataSupport" -C 2
    python scripts/search_docs.py "PutFile" --regex
    python scripts/search_docs.py "0x1F" --files
    python scripts/search_docs.py ENROLL_BIO -i -n 3
    python scripts/search_docs.py "StartTime" --raw
    python scripts/search_docs.py "StartTime" --path knowledge/07-get-commands.md

Exit code is 0 when at least one file matched, 1 otherwise.
"""
from __future__ import annotations

import argparse
import re
import sys
from pathlib import Path

SKILL_ROOT = Path(__file__).resolve().parent.parent
SEARCH_DIRS = [SKILL_ROOT / "knowledge", SKILL_ROOT / "reference"]
RAW_FILE_NAME = "full-protocol.md"


def iter_files(path_filter: str | None, include_raw: bool) -> list[Path]:
    def keep(p: Path) -> bool:
        return include_raw or p.name != RAW_FILE_NAME

    files: list[Path] = []
    if path_filter:
        target = Path(path_filter)
        if not target.is_absolute():
            target = SKILL_ROOT / target
        if target.is_file():
            return [target]
        files.extend(p for p in sorted(target.rglob("*.md")) if keep(p))
        return files
    for d in SEARCH_DIRS:
        if d.is_dir():
            files.extend(p for p in sorted(d.rglob("*.md")) if keep(p))
    return files


def main(argv: list[str] | None = None) -> int:
    ap = argparse.ArgumentParser(
        description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("query", help="text or regex to search for")
    ap.add_argument("-i", "--ignore-case", action="store_true",
                    help="case-insensitive match")
    ap.add_argument("-C", "--context", type=int, default=0,
                    help="lines of context around each match")
    ap.add_argument("-n", "--max", type=int, default=200,
                    help="stop after this many matching lines (default 200)")
    ap.add_argument("--regex", action="store_true",
                    help="treat the query as a regular expression")
    ap.add_argument("--files", action="store_true",
                    help="print only the names of matching files")
    ap.add_argument("--raw", action="store_true",
                    help="also search reference/full-protocol.md (skipped by default)")
    ap.add_argument("--path", dest="path_filter",
                    help="restrict search to a file or directory")
    args = ap.parse_args(argv)

    flags = re.IGNORECASE if args.ignore_case else 0
    if args.regex:
        try:
            pattern = re.compile(args.query, flags)
        except re.error as exc:
            sys.stderr.write(f"error: bad regex: {exc}\n")
            return 2
    else:
        pattern = re.compile(re.escape(args.query), flags)

    files = iter_files(args.path_filter, args.raw)
    if not files:
        sys.stderr.write("error: no markdown files found to search\n")
        return 2

    total = 0
    matched_files: list[Path] = []
    for path in files:
        try:
            lines = path.read_text(encoding="utf-8").splitlines()
        except OSError as exc:
            sys.stderr.write(f"warn: cannot read {path}: {exc}\n")
            continue
        hits = [i for i, ln in enumerate(lines) if pattern.search(ln)]
        if not hits:
            continue
        matched_files.append(path)
        if args.files:
            print(path.relative_to(SKILL_ROOT))
            continue
        rel = path.relative_to(SKILL_ROOT)
        for i in hits:
            if total >= args.max:
                print(f"... stopped after {args.max} matches")
                break
            if args.context:
                start = max(0, i - args.context)
                end = min(len(lines), i + args.context + 1)
                for j in range(start, end):
                    mark = ":" if j == i else "-"
                    print(f"{rel}{mark}{j + 1}{mark} {lines[j]}")
                print("--")
            else:
                print(f"{rel}:{i + 1}: {lines[i]}")
            total += 1
        if total >= args.max:
            break

    if not matched_files:
        return 1
    if args.files:
        print(f"({len(matched_files)} file(s))")
    else:
        print(f"({total} match(es) in {len(matched_files)} file(s))")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
