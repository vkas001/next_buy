# 06 - Uploading Data (Section 11)

Which data is uploaded automatically is set on the server (see `TransFlag` in
`01-initialization.md`). Source pages 36-82.

Common response body for uploads: `OK: ${XXX}` where `${XXX}` is the number of successfully processed
records, or an error description. Attendance photo uploads reply plain `OK`.

## 11.1 Uploading mode

Three modes:

- **Realtime uploading** — supported by default; controlled by `Realtime`.
- **Interval uploading** — interval set by `TransInterval`.
- **Timed uploading** — timing set by `TransTimes`.

Note: if realtime is supported, interval and timed mode do not work.

## 11.2 Uploading Attendance Record

`table=ATTLOG`.

```
POST /iclock/cdata?SN=${SerialNumber}&table=ATTLOG&Stamp=${XXX} HTTP/1.1
Host: ${ServerIP}:${ServerPort}
Content-Length: ${XXX}
```

Request entity — one record per line, records joined by `${LF}`:

```
${Pin}${HT}${Time}${HT}${Status}${HT}${Verify}${HT}${Workcode}${HT}${Reserved1}${HT}${Reserved2}${HT}MaskFlag${HT}Temperature${HT}ConvTemperature
```

| Field | Description |
| --- | --- |
| `${Pin}` | User ID (e.g. `1452`). |
| `${Time}` | Verification time, format `XXXX-XX-XX XX:XX:XX` (e.g. `2015-07-29 11:11:11`). |
| `${Status}` | Attendance status. |
| `${Verify}` | Verification mode (Appendix 7). |
| `${Workcode}` | Work code. |
| `${Reserved1}`, `${Reserved2}` | Reserved. |
| `MaskFlag` | `0` or `1`; `1` = wearing a mask. |
| `Temperature` | Temperature with a decimal point, e.g. `36.2`. |
| `ConvTemperature` | Temperature with a decimal point. If the server does not send `IRTempUnitTrans`, the unit follows the `IRTempUnit` parameter. |

Server response: `OK: ${XXX}` (number of records successfully processed), or an error description.

### Example

Request body:

```
1452  2015-07-30 15:16:28  0  1  0  0  0
1452  2015-07-30 15:16:29  0  1  0  0  0
...
```

Response: `OK: 9`

## 11.3 Uploading Attendance Photo

Requires the server's `PushProtVer` ≥ 2.2.14. `table=ATTPHOTO`. URIs: `/iclock/fdata` or
`/iclock/cdata`.

```
POST /iclock/cdata?SN=${SerialNumber}&table=ATTPHOTO&Stamp=${XXX} HTTP/1.1
```

Request entity (single record only — multiple records are not supported):

```
PIN=${XXX}${LF}SN=${SerialNumber}${LF}size=${XXX}${LF}CMD=uploadphoto${NUL}${BinaryData}
```

| Field | Description |
| --- | --- |
| `PIN` | Attendance photo filename; currently only `jpg` is supported. |
| `SN` | Serial number of the client. |
| `size` | Original size of the attendance photo. |
| `${BinaryData}` | Binary dataflow of the original attendance photo. |

Server response: `OK`.

Example filename: `PIN=20150731103012-123.jpg`.

## 11.4 Uploading Operation Record

Requires `PushProtVer` ≥ 2.2.14. `table=OPERLOG`.

```
POST /iclock/cdata?SN=${SerialNumber}&table=OPERLOG&Stamp=${XXX} HTTP/1.1
```

Request entity, records joined by `${LF}`:

```
OPLOG${SP}${OpType}${HT}${OpWho}${HT}${OpTime}${HT}${Value1}${HT}${Value2}${HT}${Value3}${HT}${Reserved}
```

| Field | Description |
| --- | --- |
| `${OpType}` | Operation code. See `reference/operation-codes.md` (Appendix 3). |
| `${OpWho}` | Operator. |
| `${OpTime}` | Operation time. |
| `${Value1}`-`${Value3}` | Operands 1-3. See Appendix 4. |
| `${Reserved}` | Reserved. |

Server response: `OK: ${XXX}`.

Example: `OPLOG 4 14 2015-07-30 10:22:34 166 0 0 0 0` -> `OK: 1`.

## 11.5 Uploading User Information

Requires `PushProtVer` ≥ 2.2.14. (The source URL uses `table=OPERLOG` in the template; the record
tag distinguishes the data.) Records joined by `${LF}`:

```
USER${SP}PIN=${XXX}${HT}Name=${XXX}${HT}Pri=${XXX}${HT}Passwd=${XXX}${HT}Card=${XXX}${HT}Grp=${XXX}${HT}TZ=${XXX}${HT}Verify=${XXX}${HT}ViceCard=${XXX}
```

| Field | Description |
| --- | --- |
| `Name` | User name; GB2312 when Chinese, UTF-8 for other languages. |
| `Card` | Main card number. Two formats: (a) hexadecimal `[%02x%02x%02x%02x]`, e.g. `Card=[15CD5B07]`; (b) string, e.g. `Card=123456789`. |
| `TZ` | Time-period usage, 16-digit `XXXXXXXXXXXXXXXX`: digits 1-4 = group time period used; 5-8 = personal time period 1; 9-12 = personal time period 2; 13-16 = personal time period 3. E.g. `0000000000000000` = group period; `0001000200000000` = personal period 1 using period number 2; `0001000200010000` = personal period 1 using period 2 and personal period 2 using period 1. |
| `Verify` | User verification mode; absent/null/`-1` = use group verification (0 if no access group); otherwise see Appendix 7. |
| `ViceCard` | Secondary card number, string, e.g. `ViceCard=123456789`. |

Server response: `OK: ${XXX}`.

## 11.6 Uploading Identity Card Information (personal identification protocol only)

Requires `PushProtVer` ≥ 2.3.0. `table=IDCARD`. `Stamp` is not used. Records joined by `${LF}`:

```
IDCARD${SP}PIN=${XXX}${HT}SNNum=${XXX}${HT}IDNum=${XXX}${HT}DNNum=${XXX}${HT}Name=${XXX}${HT}Gender=${XXX}${HT}Nation=${XXX}${HT}Birthday=${XXX}${HT}ValidInfo=${XXX}${HT}Address=${XXX}${HT}AdditionalInfo=${XXX}${HT}Issuer=${XXX}${HT}Photo=${XXX}${HT}FPTemplate1=${XXX}${HT}FPTemplate2=${XXX}${HT}Reserve=${XXX}${HT}Notice=${XXX}
```

| Field | Description |
| --- | --- |
| `PIN` | User ID; `0` if the user's info is not bound to the identity card. |
| `SNNum` | Physical card number of identity card. |
| `IDNum` | Citizen ID number. |
| `DNNum` | Identity card serial number (card body management number). |
| `Name` | ID name, UTF-8. |
| `Gender` | `1` = male, `2` = female. |
| `Nation` | Ethnic code. `0` decoding error, `1` Han, `2` Mongol, `3` Hui, `4` Tibetan, `5` Uighur, `6` Miao, `7` Yi, `8` Zhuang, `9` Buyi, `10` Korean, `11` Manchu, `12` Dong, `13` Yao, `14` Bai, `15` Tujia, `16` Hani, `17` Kazakh, `18` Dai, `19` Li, `20` Lisu, `21` Wa, `22` She, `23` Gaoshan, `24` Lahu, `25` Shui, `26` Dongxiang, `27` Naxi, `28` Jingpo, `29` Kirghiz, `30` Du, `31` Daur, `32` Mulam, `33` Qiang, `34` Blang, `35` Salar, `36` Maonan, `37` Gelao, `38` Xibe, `39` Achang, `40` Pumi, `41` Tajik, `42` Nu, `43` Uzbek, `44` Russian, `45` Evenki, `46` De'ang, `47` Bonan, `48` Yugur, `49` Gin, `50` Tatar, `51` Drung, `52` Oroqin, `53` Hezhen, `54` Menba, `55` Lhoba, `56` Jino, `57` coding error, `97` other, `98` foreign origin. |
| `Birthday` | Date of birth, `yyyyMMdd`. |
| `ValidInfo` | Validity start + end date, `yyyyMMddyyyyMMdd`. |
| `Address` | Address, UTF-8. |
| `AdditionalInfo` | Machine-readable appended address, UTF-8. |
| `Issuer` | Issuing authority, UTF-8. |
| `Photo` | Photo stored by the identity card, encrypted and converted to base64. |
| `FPTemplate1` / `FPTemplate2` | Fingerprint characteristic data, base64. |
| `Reserve` | Reserve field. |
| `Notice` | Note information, UTF-8. |

Server response: `OK: ${XXX}`.

## 11.7 Uploading Identity Card Attendance Record (personal identification protocol only)

Requires `PushProtVer` ≥ 2.4.0. `table=ATTLOG`.

```
${Type}${Pin}${HT}${Time}${HT}${Status}${HT}${Verify}${HT}${Workcode}${HT}${Reserved1}${HT}${Reserved2}${HT}${IDNum}${HT}
```

| Field | Description |
| --- | --- |
| `Type` | Record type: `0` = Attendance, `1` = Verification. |
| `IDNum` | ID number. |

Other content is defined in accordance with the attendance agreement. `Status`: `0` success,
`1` failure, `2` blacklist. Verification values include fingerprint, and fingerprint + face.

Server response: `OK: ${XXX}`.

## 11.8 Uploading Identity Card Attendance Photo (personal identification protocol only)

Requires `PushProtVer` ≥ 2.4.0. `table=ATTPHOTO`.

```
PIN=${XXX}${LF}SN=${SerialNumber}${LF}size=${XXX}${LF}CMD=uploadphoto${NUL}${BinaryData}
```

Filename format: `time - photo type - User ID - id number.jpg`.

Photo type: `0` attendance successful photo, `1` attendance failed photo, `2` blacklist photo,
`3` verification successful photo, `4` verification failed photo.

Server response: `OK: ${XXX}`.

## 11.9 Uploading Fingerprint Template

Requires `PushProtVer` ≥ 2.2.14. Records joined by `${LF}`:

```
FP${SP}PIN=${XXX}${HT}FID=${XXX}${HT}Size=${XXX}${HT}Valid=${XXX}${HT}TMP=${XXX}
```

| Field | Description |
| --- | --- |
| `FID` | Finger number, 0-9. |
| `Size` | Length after base64 coding of the fingerprint template. |
| `Valid` | Template validity: `0` invalid, `1` normal, `3` duress. |
| `TMP` | Base64-encoded original binary fingerprint template. |

Server response: `OK: ${XXX}`.

## 11.10 Uploading Face Template

Requires `PushProtVer` ≥ 2.2.14. Records joined by `${LF}`:

```
FACE${SP}PIN=${XXX}${HT}FID=${XXX}${HT}SIZE=${XXX}${HT}VALID=${XXX}${HT}TMP=${XXX}
```

| Field | Description |
| --- | --- |
| `FID` | Face template number, from 0. |
| `SIZE` | Length after base64 coding of the face template. |
| `VALID` | `0` invalid, `1` normal. |
| `TMP` | When a face template is transmitted, **sixteen bytes (of random content) must be prepended** to the original binary face template before base64 coding. |

Server response: `OK: ${XXX}`.

## 11.11 Uploading Finger Vein Template

Requires `PushProtVer` ≥ 2.2.14. Records joined by `${LF}`:

```
FVEIN${SP}Pin=${XXX}${HT}FID=${XXX}${HT}Index=${XXX}${HT}Size=${XXX}${HT}Valid=${XXX}${HT}Tmp=${XXX}
```

| Field | Description |
| --- | --- |
| `FID` | Finger number, 0-9. |
| `Index` | Number of the finger vein template for one finger, 0-2. |
| `SIZE` | Length after base64 coding of the finger vein template binary data. |
| `Valid` | `0` invalid template, `1` normal template. |
| `Tmp` | Base64 encoding of the original binary finger vein template. |

Server response: `OK: ${XXX}`.

## 11.12 Uploading Unified Templates

Requires `PushProtVer` ≥ 2.2.14. `table=BIODATA`. A unified format is used for uploading/downloading
new biometric templates; `Type` identifies the biometric type. Applies to palm templates among others.

```
BIODATA${SP}Pin=${XXX}${HT}No=${XXX}${HT}Index=${XXX}${HT}Valid=${XXX}${HT}Duress=${XXX}${HT}Type=${XXX}${HT}MajorVer=${XXX}${HT}MinorVer=${XXX}${HT}Format=${XXX}${HT}Tmp=${XXX}
```

| Field | Description |
| --- | --- |
| `No` | Number of a specific biological individual, 0 by default. Fingerprints: 0-9 = little/ring/middle/index/thumb (left hand) then thumb/index/middle/ring/little (right hand). Finger vein: same as fingerprints. Face: 0. Iris: 0 = left eye, 1 = right eye. Palm: 0 = left hand, 1 = right hand. Visible light palm: 0 = left, 1 = right. |
| `Index` | Template number of a specific individual (e.g. multiple templates for one finger), from 0. |
| `Valid` | `0` invalid, `1` valid (default 1). |
| `Duress` | `0` no duress, `1` under duress (default 0). |
| `Type` | Biometric type: `0` universal, `1` fingerprint, `2` face, `3` voiceprint, `4` iris, `5` retina, `6` palmprint, `7` finger vein, `8` palm, `9` visible light face, `10` visible light palm. |
| `MajorVer` | Major algorithm version. |
| `MinorVer` | Minor algorithm version. |
| `Format` | Template format. Fingerprints: `0` ZK, `1` ISO, `2` ANSI. Finger vein/face/palms/visible light palm: `0` ZK. |
| `Tmp` | Template data; base64 encoding required for raw binary templates. |

Server response: `OK:${XXX}`.

Reference algorithm versions, e.g. fingerprint 10.3 -> major 10 minor 3. Face 9.0/10.3, finger vein
3.0/5.0, palm 1.0, visible light face 58.0/38.0, visible light palm 32.2.

## 11.13 Uploading User Photo

Requires `PushProtVer` ≥ 2.2.14. Records joined by `${LF}`:

```
USERPIC${SP}PIN=${XXX}${HT}FileName=${XXX}${HT}Size=${XXX}${HT}Content=${XXX}
```

| Field | Description |
| --- | --- |
| `FileName` | Filename of the user photo; only `jpg` currently supported. |
| `Size` | Length of the user photo after base64 coding. |
| `Content` | Base64 encoding of the original binary user photo. |

Server response: `OK:${XXX}`.

## 11.14 Uploading Data Packets

Requires `PushProtVer` ≥ 2.2.14.

```
POST /iclock/cdata?SN=${SerialNumber}&table=OPERLOG&ContentType=${Value} HTTP/1.1
```

`ContentType` currently supports `tgz` as the compressed format of data packets. Multiple entries
are connected with `${LF}` and then packaged (see the example of USER/FP records). Server response:
`OK:${XXX}`.

## 11.15 Uploading Comparison Photo (visible light devices only)

Requires `PushProtVer` ≥ 2.2.14. Records joined by `${LF}`:

```
BIOPHOTO${SP}PIN=${XXX}${HT}FileName=${XXX}${HT}Type=${XXX}${HT}No=${XXX}${HT}Index=${XXX}${HT}Size=${XXX}${HT}Content=${XXX}
```

| Field | Description |
| --- | --- |
| `FileName` | Filename of the biometric image; only `jpg` currently supported. |
| `Type` | Biometric type: `0` common, `1` fingerprint, `2` face, `3` vocal print, `4` iris, `5` retina, `6` palm print, `7` finger vein, `8` palm, `9` visible light face, `10` visible light palm. |
| `No` | Number of the specific type; default 0 (see Appendix 10 semantics). |
| `Index` | Number of the specific bio photo; multiple photos may be stored for one palm, counted from 0. |
| `Size` | Length of the biometric photo after base64 coding. |
| `Content` | Base64 encoding of the original binary biometric photo. |

Server response: `OK`.

## 11.16 Uploading Error Log

Requires `PushProtVer` ≥ 2.4.1. `table=ERRORLOG`. Records joined by `${LF}`:

```
ERRORLOG${SP}ErrCode=${XXX}${HT}ErrMsg=${XXX}${HT}DataOrigin=${XXX}${HT}CmdId=${XXX}${HT}Additional=${XXX}
```

| Field | Description |
| --- | --- |
| `ErrCode` | Error code; see Appendix 9 (`reference/error-codes.md`). |
| `ErrMsg` | Error message. |
| `DataOrigin` | Data source: `dev` = device data, `cmd` = software-sent data. |
| `CmdId` | Command number issued by the software. |
| `Additional` | Additional information (base64), native data format is JSON. |

Server response: `OK`.

Example:

```
ERRORLOG
ErrCode=D01E0001
ErrMsg=
DataOrigin=cmd
CmdId=123
Additional=
```
