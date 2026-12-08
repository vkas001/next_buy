#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""Validate ZKTeco PUSH command records and command reply records.

Checks the structural shape of a ``CmdRecord`` (``C:<CmdID>:<CmdDesc> ...``)
or a reply record (``ID=..&Return=..&CMD=..``) against the protocol rules from
Sections 12-13 and the appendices.  Stdlib only.

Usage:

    python scripts/validate_command.py "C:123:DATA UPDATE USERINFO PIN=1\tName=A\tPri=0"
    python scripts/validate_command.py "C:9:CLEAR LOG"
    python scripts/validate_command.py "ID=fp7464&Return=0&CMD=DATA"
    python scripts/validate_command.py --json "C:1:DATA DELETE FACE PIN=2"

    # validate several records at once (one per line)
    python scripts/validate_command.py --file commands.txt

Exit code 0 = all valid, 1 = at least one error, 2 = usage/IO error.
"""
from __future__ import annotations

import argparse
import json
import re
import sys
from pathlib import Path

# --------------------------------------------------------------------------- data
KEY_RE = re.compile(r"([A-Za-z_][A-Za-z0-9_]*)=")

# CmdDesc values recognised by the protocol (first token of the command body).
SCALAR_CMDS = {
    "CHECK", "LOG", "REBOOT", "AC_UNLOCK", "AC_UNALARM", "INFO",
    "RELOAD", "SET", "VERIFY", "CLEAR", "GetFile", "PutFile",
    "ENROLL_FP", "ENROLL_MF", "ENROLL_BIO", "SHELL", "UPGRADE", "DATA",
}
NO_ARG_CMDS = {"CHECK", "LOG", "REBOOT", "AC_UNLOCK", "AC_UNALARM", "INFO"}

CLEAR_TARGETS = {"LOG", "PHOTO", "DATA", "BIODATA"}

# Per-operation tables and the keys each record must contain (case-insensitive).
# Only the indispensable keys are required; the rest are documented in 07-get-commands.md.
TABLES: dict[str, dict[str, set[str]]] = {
    "UPDATE": {
        "USERINFO": {"pin"},
        "IDCARD": {"snnum", "idnum"},
        "FINGERTMP": {"pin"},
        "FACE": {"pin"},
        "FVEIN": {"pin"},
        "BIODATA": {"pin", "type"},
        "USERPIC": {"pin"},
        "BIOPHOTO": {"pin", "type"},
        "SMS": {"msg", "uid"},
        "USER_SMS": {"pin", "uid"},
        "ADPIC": {"index"},
        "WORKCODE": {"code"},
        "SHORTCUTKEY": {"keyid"},
        "ACCGROUP": {"id"},
        "ACCTIMEZONE": {"uid"},
        "ACCHOLIDAY": {"uid"},
        "ACCUNLOCKCOMB": {"uid"},
        "BLACKLIST": {"idnum"},
        "WHITELIST": {"idnum"},
    },
    "DELETE": {
        "USERINFO": {"pin"},
        "FINGERTMP": {"pin"},
        "FACE": {"pin"},
        "FVEIN": {"pin"},
        "BIODATA": {"pin"},
        "USERPIC": {"pin"},
        "BIOPHOTO": {"pin", "type"},
        "SMS": {"uid"},
        "WORKCODE": {"code"},
        "ADPIC": {"index"},
        "BLACKLIST": {"idnum"},
        "WHITELIST": {"idnum"},
    },
    "QUERY": {
        "ATTLOG": {"starttime", "endtime"},
        "ATTPHOTO": {"starttime", "endtime"},
        "USERINFO": {"pin"},
        "FINGERTMP": {"pin"},
        "BIODATA": {"type"},
    },
}

KNOWN_REPLY_CMDS = {
    "DATA", "CLEAR_LOG", "CLEAR_PHOTO", "CLEAR_DATA", "CLEAR_BIODATA",
    "CHECK", "LOG", "VERIFY SUM", "SET OPTION", "RELOAD OPTIONS", "INFO",
    "GetFile", "PutFile", "ENROLL_FP", "ENROLL_MF", "ENROLL_BIO",
    "REBOOT", "AC_UNLOCK", "AC_UNALARM", "Shell", "UPGRADE",
}

MAX_CMD_ID = 16


def extract_keys(text: str) -> set[str]:
    return {m.group(1).lower() for m in KEY_RE.finditer(text)}


# --------------------------------------------------------------------------- validate
def validate_command(line: str) -> tuple[list[str], list[str]]:
    """Return (errors, warnings) for one CmdRecord line."""
    errors: list[str] = []
    warnings: list[str] = []
    text = line.strip()
    if not text:
        return ["empty command"], warnings

    cmd_id = None
    body = text
    m = re.match(r"^C:([^:]*):(.*)$", text, re.S)
    if m:
        cmd_id, body = m.group(1).strip(), m.group(2).strip()
        if not cmd_id:
            errors.append("C: prefix present but CmdID is empty")
        elif len(cmd_id) > MAX_CMD_ID:
            errors.append(f"CmdID '{cmd_id}' exceeds {MAX_CMD_ID} characters")
        elif not re.match(r"^[A-Za-z0-9]+$", cmd_id):
            warnings.append(f"CmdID '{cmd_id}' should be alphanumeric")
    else:
        warnings.append("no 'C:<CmdID>:' prefix (allowed only for ENROLL_BIO-style commands)")

    if not body:
        errors.append("command body is empty")
        return errors, warnings

    parts = body.split(None, 1)
    desc = parts[0]
    rest = parts[1] if len(parts) > 1 else ""

    if desc == "DATA":
        errors += _validate_data(rest)
    elif desc == "CLEAR":
        target = rest.split()[0].upper() if rest.split() else ""
        if target not in CLEAR_TARGETS:
            errors.append(f"CLEAR target '{target or '<missing>'}' not one of {sorted(CLEAR_TARGETS)}")
    elif desc == "VERIFY":
        if not rest.upper().startswith("SUM ATTLOG"):
            errors.append("VERIFY must be 'VERIFY SUM ATTLOG StartTime=.. EndTime=..'")
        keys = extract_keys(rest)
        for need in ("starttime", "endtime"):
            if need not in keys:
                errors.append(f"VERIFY SUM missing '{need}'")
    elif desc == "SET":
        if not rest.upper().startswith("OPTION"):
            errors.append("SET must be 'SET OPTION ${Key}=${Value}'")
        elif "=" not in rest:
            errors.append("SET OPTION requires a key=value pair")
    elif desc == "RELOAD":
        if rest.strip().upper() != "OPTIONS":
            errors.append("RELOAD must be 'RELOAD OPTIONS'")
    elif desc == "GetFile":
        if not rest.strip():
            errors.append("GetFile requires ${FilePath}")
    elif desc == "PutFile":
        errors += _validate_putfile(rest)
    elif desc == "UPGRADE":
        errors += _validate_upgrade(rest)
    elif desc == "ENROLL_FP":
        _require(rest, ("pin",), errors, "ENROLL_FP")
    elif desc == "ENROLL_MF":
        _require(rest, ("pin",), errors, "ENROLL_MF")
    elif desc == "ENROLL_BIO":
        _require(rest, ("type", "pin"), errors, "ENROLL_BIO")
    elif desc == "SHELL":
        if not rest.strip():
            errors.append("SHELL requires ${SystemCmd}")
    elif desc in NO_ARG_CMDS:
        if rest.strip():
            warnings.append(f"{desc} takes no arguments (got '{rest.strip()}')")
    elif desc in SCALAR_CMDS:
        pass
    else:
        errors.append(
            f"unknown CmdDesc '{desc}'. Known: {', '.join(sorted(SCALAR_CMDS))}")

    return errors, warnings


def _require(text: str, needed: tuple[str, ...], errors: list[str], name: str) -> None:
    keys = extract_keys(text)
    for key in needed:
        if key not in keys:
            errors.append(f"{name} missing required field '{key}'")


def _validate_data(rest: str) -> list[str]:
    errors: list[str] = []
    parts = rest.split(None, 2)
    if len(parts) < 2:
        return ["DATA requires '<OP> <TableName> <DataRecord>'"]
    op, table = parts[0].upper(), parts[1].upper()
    record = parts[2] if len(parts) > 2 else ""
    if op not in TABLES:
        errors.append(f"DATA subcommand '{op}' not one of {sorted(TABLES)}")
        return errors
    tables = TABLES[op]
    if table not in tables:
        errors.append(
            f"table '{table}' not valid for DATA {op}. Known: {', '.join(sorted(tables))}")
        return errors
    if not record.strip():
        errors.append(f"DATA {op} {table} has an empty DataRecord")
        return errors
    keys = extract_keys(record)
    missing = sorted(tables[table] - keys)
    if missing:
        errors.append(f"DATA {op} {table} missing required field(s): {', '.join(missing)}")
    return errors


def _validate_putfile(rest: str) -> list[str]:
    errors: list[str] = []
    # URL and FilePath are separated by HT; Action and its extras follow.
    fields = re.split(r"[\t]+", rest.strip())
    if len(fields) < 2 or not fields[0].strip() or not fields[1].strip():
        errors.append("PutFile requires '${URL}\\t${FilePath}'")
    kv = dict(re.findall(r"(Action|TableName|RecordCount)=([^\t]+)", rest))
    action = kv.get("Action", "").strip()
    if action and action not in ("SyncData", "AppendData"):
        errors.append(f"PutFile Action '{action}' must be SyncData or AppendData")
    if action == "SyncData":
        for need in ("TableName", "RecordCount"):
            if need not in kv:
                errors.append(f"PutFile Action=SyncData requires {need}")
        if kv.get("TableName") and kv["TableName"] not in ("USERINFO", "FINGERTMP", "FACE"):
            errors.append(f"PutFile TableName '{kv['TableName']}' not in USERINFO/FINGERTMP/FACE")
    return errors


def _validate_upgrade(rest: str) -> list[str]:
    errors: list[str] = []
    kv = extract_keys(rest)
    if "url" not in kv:
        errors.append("UPGRADE requires 'url='")
    if "checksum" not in kv:
        errors.append("UPGRADE requires 'checksum='")
    if "size" not in kv:
        errors.append("UPGRADE requires 'size='")
    if "type" in kv:
        m = re.search(r"type=([^\s,]+)", rest)
        if m and m.group(1) != "1":
            errors.append("UPGRADE type only supports the value 1")
    return errors


def validate_reply(line: str) -> tuple[list[str], list[str]]:
    errors: list[str] = []
    warnings: list[str] = []
    text = line.strip()
    if not text:
        return ["empty reply"], warnings
    kv: dict[str, str] = {}
    for chunk in text.split("&"):
        if "=" in chunk:
            key, _, val = chunk.partition("=")
            kv[key.strip()] = val.strip()
    for need in ("ID", "Return", "CMD"):
        if need not in kv:
            errors.append(f"reply missing '{need}'")
    cid = kv.get("ID", "")
    if cid and len(cid) > MAX_CMD_ID:
        errors.append(f"reply ID '{cid}' exceeds {MAX_CMD_ID} characters")
    ret = kv.get("Return")
    if ret is not None and not re.match(r"^-?\d+$", ret):
        errors.append(f"reply Return '{ret}' is not an integer")
    cmd = kv.get("CMD")
    if cmd and cmd not in KNOWN_REPLY_CMDS:
        warnings.append(f"unknown reply CMD '{cmd}'")
    return errors, warnings


def classify(line: str) -> str:
    text = line.strip()
    if text.startswith("C:"):
        return "command"
    if re.match(r"^ID=", text):
        return "reply"
    if "&CMD=" in text or re.match(r"^[A-Za-z_][A-Za-z0-9_]*=", text) and "Return=" in text:
        return "reply"
    return "command"  # best effort: treat as a CmdRecord


def validate(line: str) -> tuple[str, list[str], list[str]]:
    kind = classify(line)
    if kind == "reply":
        e, w = validate_reply(line)
    else:
        e, w = validate_command(line)
    return kind, e, w


# --------------------------------------------------------------------------- main
def main(argv: list[str] | None = None) -> int:
    ap = argparse.ArgumentParser(
        description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("records", nargs="*", help="command or reply record(s)")
    ap.add_argument("--file", help="read records from a file (one per line)")
    ap.add_argument("--json", action="store_true", help="emit JSON results")
    ap.add_argument("-q", "--quiet", action="store_true",
                    help="only print failures")
    args = ap.parse_args(argv)

    lines: list[str] = list(args.records)
    if args.file:
        try:
            lines += [ln for ln in Path(args.file).read_text(encoding="utf-8").splitlines()
                      if ln.strip()]
        except OSError as exc:
            sys.stderr.write(f"error: cannot read {args.file}: {exc}\n")
            return 2
    if not lines:
        ap.print_help()
        return 2

    results = []
    any_error = False
    for line in lines:
        kind, errors, warnings = validate(line)
        any_error = any_error or bool(errors)
        results.append({"record": line, "kind": kind,
                        "errors": errors, "warnings": warnings,
                        "valid": not errors})

    if args.json:
        print(json.dumps(results, indent=2))
        return 1 if any_error else 0

    for r in results:
        if r["valid"] and args.quiet:
            continue
        status = "OK" if r["valid"] else "INVALID"
        print(f"[{status}] ({r['kind']}) {r['record'][:100]}")
        for e in r["errors"]:
            print(f"    error:   {e}")
        for w in r["warnings"]:
            print(f"    warning: {w}")
    n_ok = sum(1 for r in results if r["valid"])
    print(f"{n_ok}/{len(results)} valid")
    return 1 if any_error else 0


if __name__ == "__main__":
    raise SystemExit(main())
