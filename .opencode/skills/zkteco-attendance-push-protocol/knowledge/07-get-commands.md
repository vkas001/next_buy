# 07 - Get Command (Section 12)

If the server needs to operate the equipment, it generates a command, waits until the device
initiates a request, then sends the command. Command execution results are returned per
`08-command-reply.md`. Source pages 83-140.

## Polling

```
GET /iclock/getrequest?SN=${SerialNumber}
Host: ${ServerIP}:${ServerPort}
```

Server response when no commands: `OK`. When a command is sent, the response entity is one or more
`CmdRecord`s joined by `${LF}`:

```
C:${CmdID}:${CmdDesc}${SP}${XXX}
```

- `${CmdID}` is generated randomly by the server (numbers and letters, **length ≤ 16 digits**) and
  must be echoed back in the reply.
- `${CmdDesc}` is the command description. Data commands use the unified description `DATA` (detailed
  in 12.1); control commands have their own descriptions.

## Command description reference

| `${CmdDesc}` | Category | Reply `CMD=` |
| --- | --- | --- |
| `DATA UPDATE <TableName>` | Data | `DATA` |
| `DATA DELETE <TableName>` | Data | `DATA` |
| `DATA QUERY <TableName>` | Data | `DATA` |
| `CLEAR LOG` / `PHOTO` / `DATA` / `BIODATA` | Clear | `CLEAR_LOG` / `CLEAR_PHOTO` / `CLEAR_DATA` / `CLEAR_BIODATA` |
| `CHECK` | Check | `CHECK` |
| `LOG` | Check | `LOG` |
| `VERIFY SUM ATTLOG ...` | Check | `VERIFY SUM` |
| `SET OPTION key=value` | Config | `SET OPTION` |
| `RELOAD OPTIONS` | Config | `RELOAD OPTIONS` |
| `INFO` | Config | `INFO` |
| `GetFile <FilePath>` | File | `GetFile` |
| `PutFile <URL>\t<FilePath>` | File | `PutFile` |
| `ENROLL_FP ...` | Remote enrollment | `ENROLL_FP` |
| `ENROLL_MF ...` | Remote enrollment | `ENROLL_MF` |
| `ENROLL_BIO ...` | Remote enrollment | `ENROLL_BIO` |
| `REBOOT` | Control | `REBOOT` |
| `AC_UNLOCK` | Control | `AC_UNLOCK` |
| `AC_UNALARM` | Control | `AC_UNALARM` |
| `SHELL <SystemCmd>` | Other | `Shell` |
| `UPGRADE ...` | Other | `UPGRADE` |

## 12.1 DATA Command

`C:${CmdID}:DATA${SP}<OP>${SP}${TableName}${SP}${DataRecord}` where `<OP>` is `UPDATE`, `DELETE`
or `QUERY`. Reply for all: `ID=${XXX}&Return=${XXX}&CMD=DATA`.

### 12.1.1 UPDATE Subcommand

Add or modify data depending on whether matching data already exists on the client.

`C:${CmdID}:DATA${SP}UPDATE${SP}${TableName}${SP}${DataRecord}`

#### 12.1.1.1 User Information (table `USERINFO`)

```
C:${CmdID}:DATA UPDATE USERINFO PIN=${XXX}${HT}Name=${XXX}${HT}Pri=${XXX}${HT}Passwd=${XXX}${HT}Card=${XXX}${HT}Grp=${XXX}${HT}TZ=${XXX}${HT}Verify=${XXX}${HT}ViceCard=${XXX}${HT}Phone=${XXX}${HT}Gender=${XXX}${HT}Nation=${XXX}${HT}IDNum=${XXX}
```

| Field | Description |
| --- | --- |
| `PIN` | User ID. |
| `Name` | GB2312 for Chinese, UTF-8 otherwise. |
| `Pri` | Privilege: `0` normal, `2` registrar, `6` administrator, `10` user-defined, `14` super administrator. |
| `Passwd` | Password. |
| `Card` | Card number, hex `[%02x%02x%02x%02x]` or string. |
| `Grp` | Group, default group 1. |
| `TZ` | Time-period usage (16 digits, see 11.5). |
| `Verify` | Verification mode; absent/null/`-1` = group verification; otherwise Appendix 7. |
| `ViceCard` | Secondary card number, string. |
| `StartDatetime` | Validity start date, `YYYYMMDD`. |
| `EndDatetime` | Validity end date, `YYYYMMDD`. |

#### 12.1.1.2 Identity Card Information (table `IDCARD`, personal identification protocol only)

```
C:${CmdID}:DATA UPDATE IDCARD PIN=${XXX}${HT}SNNum=${XXX}${HT}IDNum=${XXX}${HT}DNNum=${XXX}${HT}Name=${XXX}${HT}Gender=${XXX}${HT}Nation=${XXX}${HT}Birthday=${XXX}${HT}ValidInfo=${XXX}${HT}Address=${XXX}${HT}AdditionalInfo=${XXX}${HT}Issuer=${XXX}${HT}Photo=${XXX}${HT}FPTemplate1=${XXX}${HT}FPTemplate2=${XXX}${HT}Reserve=${XXX}${HT}Notice=${XXX}
```

Field meanings are the same as 11.6.

#### 12.1.1.3 Fingerprint Template (table `FINGERTMP`)

```
C:${CmdID}:DATA UPDATE FINGERTMP PIN=${XXX}${HT}FID=${XXX}${HT}Size=${XXX}${HT}Valid=${XXX}${HT}TMP=${XXX}
```

`FID` = finger 0-9. `Valid`: `0` invalid, `1` normal, `3` duress. Base64-encode the raw template.
Note: this command is for fingerprint algorithm version **≤ 10.0**.

#### 12.1.1.4 Face Template (table `FACE`)

```
C:${CmdID}:DATA UPDATE FACE PIN=${XXX}${HT}FID=${XXX}${HT}Valid=${XXX}${HT}Size=${XXX}${HT}TMP=${XXX}
```

`FID` = face template number, from 0. `Valid`: `0` invalid, `1` normal. Base64-encode the raw template.

#### 12.1.1.5 Finger Vein Template (table `FVEIN`)

```
C:${CmdID}:DATA UPDATE FVEIN Pin=${XXX}${HT}FID=${XXX}${HT}Index=${XXX}${HT}Valid=${XXX}${HT}Size=${XXX}${HT}Tmp=${XXX}
```

`FID` 0-9; `Index` 0-2; `Valid`: `0` invalid, `1` normal; base64-encode raw template.

#### 12.1.1.6 Unified Templates (table `BIODATA`)

```
C:${CmdID}:DATA UPDATE BIODATA Pin=${XXX}${HT}No=${XXX}${HT}Index=${XXX}${HT}Valid=${XXX}${HT}Duress=${XXX}${HT}Type=${XXX}${HT}MajorVer=${XXX}${HT}MinorVer=${XXX}${HT}Format=${XXX}${HT}Tmp=${XXX}
```

Field meanings are the same as 11.12.

#### 12.1.1.7 User Photo (table `USERPIC`)

```
C:${CmdID}:DATA UPDATE USERPIC PIN=${XXX}${HT}Size=${XXX}${HT}Content=${XXX}
```

`Size` = length after base64 coding; `Content` = base64 of the original binary photo.

#### 12.1.1.8 Comparison Photo (table `BIOPHOTO`, visible light devices only)

```
C:${CmdID}:DATA UPDATE BIOPHOTO PIN=${XXX}${HT}Type=${XXX}${HT}No=${XXX}${HT}Index=${XXX}${HT}Size=${XXX}${HT}Content=${XXX}${HT}Format=${XXX}${HT}Url=${XXX}${HT}PostBackTmpFlag=${XXX}
```

| Field | Description |
| --- | --- |
| `Type` | Biometric type (same value set as 11.15). |
| `No`, `Index`, `Size`, `Content` | Same semantics as 11.15. |
| `Url` | Server file storage address; currently only JPG. Relative path of the occasion is sent directly. |
| `Format` | `0` = base64 mode, `1` = url mode. |
| `PostBackTmpFlag` | Whether to return template data after image conversion: `0` not required, `1` required. If absent, not required by default. |

#### 12.1.1.9 Short Message (table `SMS`)

```
C:${CmdID}:DATA UPDATE SMS MSG=${XXX}${HT}TAG=${XXX}${HT}UID=${XXX}${HT}MIN=${XXX}${HT}StartTime=${XXX}
```

| Field | Description |
| --- | --- |
| `MSG` | Message content up to 320 bytes; GB2312/UTF-8. |
| `TAG` | `253` public, `254` user, `255` reserved. |
| `UID` | Message number, integer only. |
| `MIN` | Valid duration, minutes. |
| `StartTime` | Effective start time `XXXX-XX-XX XX:XX:XX`. |

#### 12.1.1.10 Personal Short Message User List (table `USER_SMS`)

```
C:${CmdID}:DATA UPDATE USER_SMS PIN=${XXX}${HT}UID=${XXX}
```

`UID` = message number (integer only).

#### 12.1.1.11 Publicity Picture (table `ADPIC`)

```
C:${CmdID}:DATA UPDATE ADPIC Index=${XXX}${HT}Size=${XXX}${HT}Extension=${XXX}${HT}Content=${XXX}
```

`Index` image index, `Size` image size, `Extension` image extension, `Content` base64 encoding.

#### 12.1.1.12 Work Code (table `WORKCODE`)

```
C:${CmdID}:DATA UPDATE WORKCODE PIN=${XXX}${HT}CODE=${XXX}${HT}NAME=${XXX}
```

`PIN` working code index, `CODE` working code, `NAME` working code name.

#### 12.1.1.13 Shortcut Key (table `ShortcutKey`)

```
C:${CmdID}:DATA UPDATE ShortcutKey KeyID=${XXX}${HT}KeyFun=${XXX}${HT}StatusCode=${XXX}${HT}ShowName=${XXX}${HT}AutoState=${XXX}${HT}AutoTime=${XXX}${HT}Sun=${XXX}${HT}Mon=${XXX}${HT}Tue=${XXX}${HT}Wed=${XXX}${HT}Thu=${XXX}${HT}Fri=${XXX}${HT}Sat=${XXX}
```

`KeyID`: 1-8 = F1-F8. `KeyFun`: `0` undefined, `1` state key, `2` work code, `3` short message,
`4` help, `5` check attendance record, `6` check final attendance record. `AutoTime` holds automatic
switching times, e.g. `08:00;09:00;10:00;11:00;12:00;13:00;14:00`.

#### 12.1.1.14 Access Group (table `AccGroup`)

```
C:${CmdID}:DATA UPDATE AccGroup ID=${XXX}${HT}Verify=${XXX}${HT}ValidHoliday=${XXX}${HT}TZ=${XXX}
```

`ID` = access group number. `Verify` = group verification mode, default 0 (Appendix 7).
`ValidHoliday` = valid for holidays, 0-1. `TZ` format `1;0;0` (period 1, period 2, period 3).

#### 12.1.1.15 Access Time Periods (table `AccTimeZone`)

```
C:${CmdID}:DATA UPDATE AccTimeZone UID=${XXX}${HT}SunStart=${XXX}${HT}SunEnd=${XXX}${HT}MonStart=${XXX}${HT}MonEnd=${XXX}${HT}TuesStart=${XXX}${HT}TuesEnd=${XXX}${HT}WedStart=${XXX}${HT}WedEnd=${XXX}${HT}ThursStart=${XXX}${HT}ThursEnd=${XXX}${HT}FriStart=${XXX}${HT}FriEnd=${XXX}${HT}SatStart=${XXX}${HT}SatEnd=${XXX}
```

`UID` = time period number. Times like `1159` = 11:59, `2359` = 23:59.

#### 12.1.1.16 Access Holiday (table `AccHoliday`)

```
C:${CmdID}:DATA UPDATE AccHoliday UID=${XXX}${HT}HolidayName=${XXX}${HT}StartDate=${XXX}${HT}EndDate=${XXX}${HT}TimeZone=${XXX}
```

`StartDate` `1123` = November 23; `EndDate` `1125` = November 25; `TimeZone` = time period number.

#### 12.1.1.17 Access Combined Verification (table `AccUnLockComb`)

```
C:${CmdID}:DATA UPDATE AccUnLockComb UID=${XXX}${HT}Group1=${XXX}${HT}Group2=${XXX}${HT}Group3=${XXX}${HT}Group4=${XXX}${HT}Group5=${XXX}
```

Each `GroupN` = group number of people (from person information).

#### 12.1.1.18 Blacklist of Identity Card Issued (table `BLACKLIST`, personal ID protocol only)

```
C:${CmdID}:DATA UPDATE BLACKLIST IDNum=${XXX}${HT}Name=${XXX}${HT}Gender=${XXX}${HT}Nation=${XXX}
```

#### 12.1.1.19 Whitelist of Identity Card Issued (table `WHITELIST`, personal ID protocol only)

```
C:${CmdID}:DATA UPDATE WHITELIST IDNum=${XXX}${HT}Name=${XXX}${HT}Gender=${XXX}${HT}Nation=${XXX}${HT}StartDate=${XXX}${HT}EndDate=${XXX}
```

`StartDate` / `EndDate` format `XXXX-XX-XX XX:XX:XX` (e.g. `2021-06-17 00:00:00`).

### 12.1.2 DELETE Subcommand

`C:${CmdID}:DATA${SP}DELETE${SP}${TableName}${SP}${DataRecord}`

| Table | Command | Notes |
| --- | --- | --- |
| `USERINFO` | `... DELETE USERINFO PIN=${XXX}` | Deletes the user plus fingerprint template, face template and user photo. |
| `FINGERTMP` | `... DELETE FINGERTMP PIN=${XXX}` or `... PIN=${XXX}${HT}FID=${XXX}` | PIN only deletes all fingerprints of the user; FID selects one (0-9). |
| `FACE` | `... DELETE FACE PIN=${XXX}` | Deletes the user's face template. |
| `FVEIN` | `... DELETE FVEIN Pin=${XXX}` or `... Pin=${XXX}${HT}FID=${XXX}` | FID 0-9. |
| `BIODATA` | `... DELETE BIODATA Pin=${XXX}` / `...${HT}Type=${XXX}` / `...${HT}Type=${XXX}${HT}No=${XXX}` | Progressive narrowing. |
| `USERPIC` | `... DELETE USERPIC PIN=${XXX}` | Deletes the user photo. |
| `BIOPHOTO` | `... DELETE BIOPHOTO PIN=${XXX}${SP}Type=${XXX}` | Visible light devices only; Type per Appendix 10. |
| `SMS` | `... DELETE SMS UID=${XXX}` | Integer UID. |
| `WORKCODE` | `... DELETE WORKCODE CODE=${XXX}` | Working code. |
| `ADPIC` | `... DELETE ADPIC Index=${XXX}` | Image index. |
| `BLACKLIST` | `... DELETE BLACKLIST IDNum=${XXX}` | Personal ID protocol only. |
| `WHITELIST` | `... DELETE WHITELIST IDNum=${XXX}` | Personal ID protocol only. |

### 12.1.3 QUERY Subcommand

`C:${CmdID}:DATA${SP}QUERY${SP}${TableName}${SP}${DataRecord}`

| Table | Command | Result |
| --- | --- | --- |
| `ATTLOG` | `... QUERY ATTLOG StartTime=${XXX}${HT}EndTime=${XXX}` | Attendance records in the period (uploaded per 11.2). |
| `ATTPHOTO` | `... QUERY ATTPHOTO StartTime=${XXX}${HT}EndTime=${XXX}` | Attendance photos in the period (uploaded per 11.3). |
| `USERINFO` | `... QUERY USERINFO PIN=${XXX}` | Basic info of the user (uploaded per 11.5). |
| `FINGERTMP` | `... QUERY FINGERTMP PIN=${XXX}${HT}FingerID=${XXX}` | Fingerprint template info; PIN only = all templates (uploaded per 11.9). |
| `BIODATA` | `... QUERY BIODATA Type=${XXX}` / `...${HT}PIN=${XXX}` / `...${HT}PIN=${XXX}${HT}No=${XXX}` | Unified template info; Type only = all of that type (uploaded per 11.12). |

`StartTime` / `EndTime` format `XXXX-XX-XX XX:XX:XX`.

## 12.2 CLEAR Command

| Function | Command | Reply `CMD=` |
| --- | --- | --- |
| Clear attendance record | `C:${CmdID}:CLEAR${SP}LOG` | `CLEAR_LOG` |
| Clear attendance photo | `C:${CmdID}:CLEAR${SP}PHOTO` | `CLEAR_PHOTO` |
| Clear all data | `C:${CmdID}:CLEAR${SP}DATA` | `CLEAR_DATA` |
| Clear unified template | `C:${CmdID}:CLEAR${SP}BIODATA` | `CLEAR_BIODATA` |

## 12.3 Check Command

| Function | Command | Reply `CMD=` |
| --- | --- | --- |
| Checking data update | `C:${CmdID}:CHECK` | `CHECK` |
| Checking and transmitting new data | `C:${CmdID}:LOG` | `LOG` |
| Automatically verifying attendance data | `C:${CmdID}:VERIFY${SP}SUM${SP}ATTLOG${SP}StartTime=${XXX}${HT}EndTime=${XXX}` | `VERIFY SUM` |

- `CHECK`: the client reads configuration from the server and re-uploads data based on the
  timestamp; only the server resetting the timestamp to `0` is supported.
- `LOG`: the client immediately checks for new data and transmits it.
- `VERIFY SUM` reply adds `&StartTime=${XXX}&EndTime=${XXX}&AttlogSum=${XXX}`, where `AttlogSum` is
  the total attendance records in the period.

## 12.4 Configuring Option Command

| Function | Command | Reply `CMD=` |
| --- | --- | --- |
| Setting the client option | `C:${CmdID}:SET${SP}OPTION${SP}${Key}=${Value}` | `SET OPTION` |
| Refreshing the client options | `C:${CmdID}:RELOAD${SP}OPTIONS` | `RELOAD OPTIONS` |
| Sending client information to server | `C:${CmdID}:INFO` | `INFO` |

`SET OPTION` sets a single key=value configuration. `INFO` reply is
`CMD=INFO${LF}${Key}=${Value}${LF}...`.

## 12.5 File Command

### 12.5.1 Getting a file in the client

```
C:${CmdID}:GetFile${SP}${FilePath}
```

Reply:

```
ID=${XXX}${LF}SN=${SerialNumber}${LF}FILENAME=${XXX}${LF}CMD=GetFile${LF}Return=${XXX}${LF}Content=${BinaryData}
```

`Return` = size of returned file; `Content` = binary dataflow.

### 12.5.2 Sending a file to the client

**Function 1** — download and save:

```
C:${CmdID}:PutFile${SP}${URL}${HT}${FilePath}
```

The equipment downloads the file from the server. A downloaded `.tgz` is auto-decompressed to the
specified `FilePath` directory or `/mnt/mtdblock` if none is specified. If the URL starts with
`http://` it is treated as a complete URL; otherwise the server's `/iclock/` prefix is appended.

Examples:

- `PutFile file/fw/X938/main.tgz main.tgz` -> downloads `/iclock/file/fw/X938/main.tgz`, decompresses
  `main.tgz` into `/mnt/mtdblock`.
- `PutFile file/fw/X938/main.tgz /mnt/` -> decompresses into `/mnt/`.
- `PutFile file/fw/X938/ssruser.dat /mnt/mtdblock/ssruser.dat` -> keeps the file at that path.

Reply: `ID=${XXX}${LF}Return=${XXX}${LF}CMD=PutFile`.

**Function 2** — download with an action:

```
C:${CmdID}:PutFile${SP}${URL}${HT}${FilePath}${HT}Action=${Value}
```

- `Action=SyncData`: overwrite device data of the same type with the downloaded files. Requires
  `TableName` and `RecordCount`:
  `C:${CmdID}:PutFile${SP}${URL}${HT}${FilePath}${HT}Action=SyncData${HT}TableName=${Value}${HT}RecordCount=${Value}`.
  `TableName` values: `USERINFO`, `FINGERTMP`, `FACE`. Reply `CMD=PutFile`; for `Action=SyncData`
  an error code `n > 0` means `n` commands processed successfully.
- `Action=AppendData`: append downloaded data to the device:
  `C:${CmdID}:PutFile${SP}${URL}${HT}${FilePath}${HT}Action=AppendData`. The compressed package
  contains distributed data commands, e.g. `C:123:DATA UPDATE USERINFO PIN=1 ...`.

## 12.6 Remote Enrollment Command

| Function | Command | Reply `CMD=` |
| --- | --- | --- |
| Enrolling user fingerprint | `C:${CmdID}:ENROLL_FP${SP}PIN=${XXX}${HT}FID=${XXX}${HT}RETRY=${XXX}${HT}OVERWRITE=${XXX}` | `ENROLL_FP` |
| Enrolling card number | `C:${CmdID}:ENROLL_MF PIN=${XXX}${HT}RETRY=${XXX}` | `ENROLL_MF` |
| Enrolling face/palm (unified templates) | `ENROLL_BIO TYPE=${XXX}${HT}PIN=${XXX}${HT}CardNo=${XXX}${HT}RETRY=${XXX}${HT}OVERWRITE=${XXX}` | `ENROLL_BIO` |

- `ENROLL_FP`: `FID` = fingerprint number; `RETRY` = retries if enrollment fails; `OVERWRITE`:
  `0` do not overwrite existing fingerprint (return error), `1` overwrite.
- `ENROLL_MF` example: `C:123:ENROLL_MF PIN=408\tRETRY=3`.
- `ENROLL_BIO` `TYPE` values: `0` general, `1` fingerprint, `2` face, `3` voice, `4` iris,
  `5` retina, `6` palm vein, `7` finger vein, `8` palm print, `9` visible light face.
  `OVERWRITE`: `0` do not overwrite, `1` overwrite.

## 12.7 Control Command

| Function | Command | Reply `CMD=` |
| --- | --- | --- |
| Rebooting the client | `C:${CmdID}:REBOOT` | `REBOOT` |
| Output door unlocking signal | `C:${CmdID}:AC_UNLOCK` | `AC_UNLOCK` |
| Cancel alarm signal output | `C:${CmdID}:AC_UNALARM` | `AC_UNALARM` |

## 12.8 Other Commands

### 12.8.1 Executing the system command

```
C:${CmdID}:SHELL${SP}${SystemCmd}
```

Reply:

```
ID=${XXX}${LF}SN=${SerialNumber}${LF}Return=${XXX}${LF}CMD=Shell${LF}FILENAME=shellout.txt${LF}Content=${XXX}
```

`Return` = return value of the system command; `Content` = output content.

### 12.8.2 Online Update

**Method 1** (server-converted base64 firmware; client converts to binary and names it `emfw.cfg`):

```
C:${CmdID}:UPGRADE${SP}checksum=${XXX},url=${URL},size=${XXX}
GET /iclock/file?SN=${SerialNumber}&url=${URL} HTTP/1.1
ID=${CmdID}&Return=${XXX}&CMD=UPGRADE
```

`checksum` = MD5 checksum; `url` = download resource address (upgrade file name `emfw.cfg`);
`size` = original file size.

**Method 2** (direct file, no format conversion):

```
C:${CmdID}:UPGRADE${SP}type=1,checksum=${XXX},size=${XXX},url=${URL}
```

`type=1` means get the upgrade file from the URL (only 1 is supported for now).

**Method 3** (subcontracted pull, HTTP Range protocol):

```
C:${CmdID}:UPGRADE${SP}checksum=${XXX},size=${XXX},url=${URL},supportsubcontracting=${XXX}
GET ${URL} HTTP/1.1
```

- `supportsubcontracting`: whether the software supports the subcontracting protocol
  (`0` not supported, `1` supported).
- The device specifies `RANGE` in the HTTP header to pull a byte range; the software returns that
  range. The device pulls 1 MB per request by default (max 1 MB memory).

### 12.8.3 Background Verification

After fingerprint/face verification succeeds on the device, the personnel number is pushed to the
backend, which returns whether verification is allowed.

```
POST /iclock/cdata?SN=${SerialNumber}&type=PostVerifyData HTTP/1.1
Host: ${ServerIP}:${ServerPort}
${PostData}
```

Parameter config: `PostSelfDefineDataType=PostVerifyData`. Server response body: `OK`.

## Reply format recap

Every DATA reply: `ID=${XXX}&Return=${XXX}&CMD=DATA`. Other commands reply with their own `CMD=`
value (see the tables above). Multiple reply records are joined by `${LF}`.
