---
name: zkteco-attendance-push-protocol
description: Implementation and reference guide for the ZKTeco Attendance PUSH Communication Protocol (PUSH SDK, software 2.4.2, doc v4.8). Use when building, debugging, or integrating a server or device client that exchanges data over the HTTP /iclock/* endpoints — initialization exchange, push configuration, uploading attendance/user/biometric data, downloading and replying to commands, remote attendance, and communication encryption. Also covers ZKTeco error codes, operation codes, verification modes, language codes, and biometric type indices.
license: Protocol text (c) 2024 ZKTeco Co., Ltd. Reproduced from the vendor manual for interoperability reference.
---

# ZKTeco Attendance PUSH Communication Protocol

The Push protocol is a data protocol defined on top of HTTP (over TCP/IP) between a **server** and a
ZKTeco attendance/access-control **device**. The server defines the transmission format of data
(user information, biometric templates, attendance records) and a command format for controlling
devices. The **client (device) initiates every request**; the server answers or queues a command.

Wording used throughout this skill: the **client** is the device, the **server** is the backend
(WDMS, ZKECO, ZKNET, ZKBioSecurity 3.0, ESSL, or a third-party server).

## When to use this skill

Trigger it when a task involves any of:

- HTTP endpoints `/iclock/cdata`, `/iclock/fdata`, `/iclock/getrequest`, `/iclock/devicecmd`,
  `/iclock/exchange`, `/iclock/ping`, `/iclock/file`.
- Handshake strings like `GET OPTION FROM:`, `options=all`, `PushProtVer`, `TransFlag`,
  `ErrorDelay`, `Delay`, `TimeZone`, `Realtime`, `Encrypt`, `pushcommkey`.
- Uploading `ATTLOG`, `OPERLOG`, `ATTPHOTO`, `BIODATA`, `IDCARD`, `USERPIC`, `USERINFO`, `ERRORLOG`.
- Command records such as `C:<CmdID>:DATA UPDATE USERINFO ...`, `CLEAR LOG`, `ENROLL_BIO`,
  `PutFile`, `UPGRADE`, or reply records `ID=..&Return=..&CMD=..`.
- ZKTeco error codes, operation codes, verification modes, language numbers, or biometric `Type`
  indices.

Do **not** use it for ZKTeco SDKs that are not the Push protocol (e.g. PULL/ADMS pull-mode SDK),
unless the task explicitly references Push.

## Layout

```
zkteco-attendance-push-protocol/
├── SKILL.md                      # this file
├── knowledge/
│   ├── 00-overview.md            # Sections 1-4: encoding, HTTP, definitions, process, hybrid ID
│   ├── 01-initialization.md      # Section 5
│   ├── 02-encryption.md          # Sections 6-7 + Appendix 8
│   ├── 03-push-config.md         # Section 8
│   ├── 04-update-info.md         # Section 9
│   ├── 05-heartbeat.md           # Section 10
│   ├── 06-uploading-data.md      # Section 11 (11.1-11.16)
│   ├── 07-get-commands.md        # Section 12 (12.1-12.8)
│   ├── 08-command-reply.md       # Section 13
│   ├── 09-remote-attendance.md   # Section 14
│   └── 10-appendices.md          # Appendices index / Appendix 5 / 6 / 9
├── reference/
│   ├── error-codes.md            # Appendix 1 (+ Appendix 9 error generator)
│   ├── language-codes.md         # Appendix 2
│   ├── operation-codes.md        # Appendix 3-4 (+ Appendix 5)
│   ├── verification-modes.md     # Appendix 7
│   ├── biometric-types.md        # Appendix 10
│   └── full-protocol.md          # the full converted manual (source of truth)
├── source/
│   └── Attendance-PUSH-Communication-Protocol-20240712-1.pdf   # original manual
├── figures/                      # figures referenced by full-protocol.md
└── scripts/
    ├── parse_doc.py              # re-extract sections from the bundled PDF
    ├── pdf_to_markdown.py        # rebuild full-protocol.md + figures from the PDF
    ├── search_docs.py            # grep the knowledge base (+ full-protocol.md with --raw)
    └── validate_command.py       # validate CmdRecords and reply records
```

## Portability

This folder is **self-contained** and can be moved or copied anywhere. All paths resolve relative
to the skill root (the scripts derive their base from their own file location), and the source PDF
and figures travel with the folder. The only external requirement is the `pymupdf` package, needed
solely by `parse_doc.py` and `pdf_to_markdown.py`; `search_docs.py` and `validate_command.py` are
stdlib-only.

## Core model

1. **Handshake first.** The client must successfully complete *Initialization Information Exchange*
   (`GET /iclock/cdata?SN=..&options=all`) before any other function. See `knowledge/01-initialization.md`.
2. **Everything is `key=value`.** Data records are `key=value` pairs joined by `${HT}`; records are
   joined by `${LF}`; the request entity may begin with a table/record tag such as `USER`, `FP`,
   `FACE`, `FVEIN`, `BIODATA`, `BIOPHOTO`, `USERPIC`, `OPLOG`.
3. **Client polls for work.** The device calls `GET /iclock/getrequest?SN=..` (uploading update info
   multiplexes this same endpoint). The server either answers `OK` (no command) or returns one or
   more `CmdRecord`s.
4. **Every command is answered.** The client posts results to `POST /iclock/devicecmd?SN=..` as
   `ID=..&Return=..&CMD=..` (records joined by `${LF}`). `Return` semantics live in
   `reference/error-codes.md`.
5. **Version-gated features.** `pushver` (device) and `PushProtVer` (server) negotiate the protocol
   version; the two sides act on the **lowest** version. See `knowledge/10-appendices.md` (Appendix 6).
6. **Timestamps = resume markers.** `ATTLOGStamp`, `OPERLOGStamp`, `ATTPHOTOStamp`, `BIODATAStamp`,
   `IDCARDStamp`, `ERRORLOGStamp` let a rebooting device resume from a breakpoint. Setting a stamp
   to `0` forces a re-upload.

## Notation

Placeholders use `${...}` (e.g. `${SerialNumber}`, `${CmdID}`). Control characters:

| Token | Meaning |
| --- | --- |
| `${NUL}` | null byte `\0` |
| `${SP}` | space |
| `${LF}` | line feed `\n` |
| `${HT}` | horizontal tab `\t` |

## Workflows

### Add a new upload type on the server
1. Read the matching sub-section in `knowledge/06-uploading-data.md` (`table=...`, URI, record format).
2. Confirm the required `PushProtVer` version and `TransFlag` bit / string name
   (`knowledge/01-initialization.md`, section 5).
3. Implement a handler for `POST /iclock/cdata` keyed on `table`.
4. Return `OK: ${n}` where `n` is the number of successfully processed records (or an error text).

### Add / debug a device command
1. Find the sub-command in `knowledge/07-get-commands.md`.
2. Build the `CmdRecord`: `C:${CmdID}:${CmdDesc}${SP}...`; `${CmdID}` is server-generated, ≤ 16
   alphanumerics and must be echoed back.
3. Validate it with the script:
   `python scripts/validate_command.py "C:123:DATA UPDATE USERINFO PIN=1\tName=A\tPri=0"`.
4. Handle the reply per `knowledge/08-command-reply.md`.

### Integrate communication encryption
Follow `knowledge/02-encryption.md`: exchange public keys (`/iclock/exchange?type=publickey`), then
factors (`type=factors`), derive `sessionKey`, and honour `Encrypt`/`EncryptFlag` from the handshake.

## Scripts

```powershell
python scripts/search_docs.py "TransFlag" -C 2
python scripts/search_docs.py "PutFile" --regex
python scripts/search_docs.py "ENROLL_BIO" --raw              # include reference/full-protocol.md
python scripts/validate_command.py "C:123:DATA UPDATE USERINFO PIN=1`tName=Alice"
python scripts/parse_doc.py --out build          # re-extract sections from the bundled PDF
python scripts/pdf_to_markdown.py                # rebuild reference/full-protocol.md + figures/
```

- `parse_doc.py` and `pdf_to_markdown.py` need `pymupdf`; both find the bundled PDF at
  `source/Attendance-PUSH-Communication-Protocol-20240712-1.pdf` automatically (override with
  `--pdf` for `parse_doc.py`).
- `search_docs.py` and `validate_command.py` are dependency-free (stdlib only).
- `search_docs.py` searches the curated `knowledge/` + `reference/` files by default and skips the
  large `reference/full-protocol.md`; pass `--raw` to include it. The raw manual is the authority,
  the curated files are the summaries.

## Conventions when editing this skill

- Keep the source facts traceable: cite the section/appendix (`§12.1.1.1`, `Appendix 7`).
- The raw manual `reference/full-protocol.md` (and the source PDF) is the authority; the
  `knowledge/` and `reference/` files are curated summaries of it. Regenerate raw dumps with
  `scripts/parse_doc.py` if a detail is in doubt.
- Preserve literal spellings of protocol tokens (e.g. `AccTimeZone`, `ViceCard`, `VisilightFun`).
