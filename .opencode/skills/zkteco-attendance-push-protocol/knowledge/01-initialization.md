# 01 - Initialization Information Exchange (Section 5)

The client sends configuration information to the server; the server replies with its own
configuration information. Only when the client obtains the server configuration is the exchange
successful. **This must succeed before any other function can be used.**

Source pages 19-25.

## Client request

```
GET /iclock/cdata?SN=${SerialNumber}&options=all&pushver=${XXX}&DeviceType=${XXX}&language=${XXX}&pushcommkey=${XXX}
Host: ${ServerIP}:${ServerPort}
```

| Item | Value |
| --- | --- |
| HTTP request method | `GET` |
| URI | `/iclock/cdata` |
| HTTP protocol version | `1.1` |

### Client configuration information

| Parameter | Required/Optional | Description |
| --- | --- | --- |
| `SN` | Required | Client's serial number. |
| `options` | Required | Obtain server configuration parameters; only value `all` is currently available. |
| `pushver` | Optional | Latest Push protocol version the device supports (≥ 2.2.14). See Appendix 6. |
| `DeviceType` | - | Lets the software determine which protocol the device uses: `att` = standard attendance protocol; `pid` / `ins` = personal identification protocol / information screen protocol. |
| `language` | Optional | Cipher-text information used by the client. See Appendix 2. |
| `pushcommkey` | Optional | Cipher-text binding client and server; lets software decide whether the device is authorized. Value differs per device; needed only if the server supports it. |
| Host header field | Required | - |
| Other header fields | Optional | - |

## Server response

```
HTTP/1.1 200 OK
Date: ${XXX}
Content-Length: ${XXX}
...

GET OPTION FROM:
${SerialNumber}${LF}${XXX}Stamp=${XXX}${LF}ErrorDelay=${XXX}${LF}Delay=${XXX}${LF}TransTimes=${XXX}${LF}TransInterval=${XXX}${LF}TransFlag=${XXX}${LF}TimeZone=${XXX}${LF}Realtime=${XXX}${LF}Encrypt=${XXX}${LF}ServerVer=${XXX}${LF}PushProtVer=${XXX}${LF}PushOptionsFlag=${XXX}${LF}PushOptions=${XXX}
```

The first line must be exactly `GET OPTION FROM: ${SerialNumber}`, with `${LF}` separating
configuration entries `key=value`. `${SerialNumber}` is the serial number of the requesting client.

### Timestamp markers (`${XXX}Stamp`)

Each `${XXX}Stamp` is the latest timestamp at which that data type was uploaded. Supported data types:

| `${XXX}Stamp` | Data type |
| --- | --- |
| `ATTLOG` | Attendance record |
| `OPERLOG` | Operation log |
| `ATTPHOTO` | Attendance photo |
| `BIODATA` | Unified Templates |
| `IDCARD` | Identity card information |
| `ERRORLOG` | Error log |

Purpose:

- The client uploads the corresponding timestamp mark with the data.
- The server records the mark.
- On reboot the client re-runs initialization exchange and the server returns the marks, realizing
  **resume from breakpoint**.

Flaw: time modification is permitted and time changes are uncertain, so the client may not correctly
determine which data was uploaded.

Server use: only to force a full re-upload — when the server needs all corresponding data reuploaded,
it sets the mark to `0` (see *Check Data Update* in `07-get-commands.md`).

Client side: new-framework firmware does not use a timestamp as an upload cut-off point, but still
sends timestamp marks for compatibility with older servers. It only implements re-upload when the
mark is `0`, so the server need not distinguish whether the client discarded a timestamp.

### Scheduling and data-set parameters

| Parameter | Description |
| --- | --- |
| `ErrorDelay` | Interval for the client to reconnect after a networking failure. Recommended 30-300 s. |
| `Delay` | Interval for the client to connect when networking is normal (s), i.e. how often it calls *Get Command*. Recommended 2-60 s. Smaller = faster response but more server load. |
| `TransTimes` | Time(s) at which the client checks for and transmits new data (24-hour `hour:minute`, multiple separated by `;`, up to 10). E.g. `TransTimes=00:00;14:00`. |
| `TransInterval` | Interval (minutes) to check and transmit new data; `0` means no check. E.g. `TransInterval=1`. |
| `TransFlag` | Identifies which data the client auto-uploads. Two formats (below). |
| `TimeZone` | Server time zone for synchronization (integer; supports whole/half/quarter zones). `-12 < TimeZone < 12` = whole zone in hours (e.g. `4` = East 4). `TimeZone > 60` or `< -60` = half/quarter zone in minutes (e.g. `330` = half of East 5). |
| `Realtime` | `1` = transmit new records as soon as generated; `0` = transmit at `TransTimes`/`TransInterval`. |
| `Encrypt` | `1` = transmit data after encryption (communication-encryption occasions). |
| `EncryptFlag` | Identity of data encryption, e.g. `EncryptFlag = 10000000`. Bit 1 = attendance record. Only encryption of attendance records is supported; RC4 is used; only protocol version 2.3.0+ supports this. |
| `ServerVer` | Protocol version and time supported by the server; must be ≥ 2.2.14 for a newly developed server. |
| `PushProtVer` | The protocol version the server was developed against (see Appendix 6). |
| `PushOptionsFlag` | `0` = software does not support the device push-config parameter request; `1` = supported. Default (unset) = not supported. |
| `PushOptions` | Parameter list the software requires the device to push: `PushOptions=key1,key2,...,keyN`, e.g. `PushOptions=FingerFunOn,FaceFunOn`. |
| `ATTPHOTOBase64` | `1` = attendance photo is base64-encoded; otherwise not base64-encoded. |
| `MultiBioDataSupport` | Multi-modal biometric template support (bit string, `:`-separated, 0/1). E.g. `0:1:1:0:0:0:0:0:0:0` = fingerprint + near-infrared face templates. |
| `MultiBioPhotoSupport` | Multi-modal biometric photo support (bit string). E.g. `0:1:1:0:...` = fingerprint + near-infrared face photos. |
| `IRTempUnitTrans` | Unit of temperature upload (for `ATT_LOG.ConvTemperature`): `0` Celsius, `1` Fahrenheit. |
| `QRCodeDecryptType` | QR code decryption method: `1` = scheme 1 (today's date as key, AES256, fixed key); `2` = scheme 2 (random key, AES256, non-fixed key); `3` = scheme 3 (random key, RSA1024, non-fixed keys). |
| `QRCodeDecryptKey` | QR code key. |
| `SupportPing` | Server supports the ping protocol. When the device cannot send a get request during command processing, it keeps the heartbeat via Heartbeat. |

### TransFlag - Format I (bit per data type)

`TransFlag=1111000000`: each digit is a data type; `0` forbids auto-upload, `1` allows it.

| Digit | Data type |
| --- | --- |
| 1 | Attendance record |
| 2 | Operation log |
| 3 | Attendance photo |
| 4 | Enrolling a new fingerprint |
| 5 | Enrolling a new user |
| 6 | Fingerprint image |
| 7 | Changing user information |
| 8 | Changing a fingerprint |
| 9 | New enrolled face |
| 10 | User picture |
| 11 | Work code |
| 12 | Comparison photo |

### TransFlag - Format II (string names)

`TransFlag=TransData AttLog${HT}OpLog${HT}AttPhoto;`

| String | Data type |
| --- | --- |
| `AttLog` | Attendance log |
| `OpLog` | Operation log |
| `AttPhoto` | Attendance photo |
| `EnrollUser` | Enrolling a new user |
| `ChgUser` | Changing user information |
| `EnrollFP` | Enrolling a new fingerprint |
| `ChgFP` | Changing a fingerprint |
| `FPImag` | Fingerprint image |
| `FACE` | New enrolled face |
| `UserPic` | User picture |
| `WORKCODE` | Work code |
| `BioPhoto` | Comparison photo |

Development notes:

- New clients: support **both** formats. If the server sends format I all `0` (`TransFlag=0000000000`),
  only uploading attendance photos is supported.
- New servers: only format II needs to be supported.

## Example

Client request:

```
GET /iclock/cdata?SN=0316144680030&options=all&pushver=2.2.14&language=83&pushcommkey=4a9594af164f2b9779b59e8554b5df26 HTTP/1.1
Host: 58.250.50.81:8011
User-Agent: iClock Proxy/1.09
Connection: close
Accept: */*
```

Server response:

```
HTTP/1.1 200 OK
Server: nginx/1.6.0
Date: Fri, 03 Jul 2015 06:53:01 GMT
Content-Type: text/plain
Content-Length: 190
Connection: close
Pragma: no-cache
Cache-Control: no-store

GET OPTION FROM: 0316144680030
ATTLOGStamp=None
OPERLOGStamp=9999
ATTPHOTOStamp=None
ErrorDelay=30
Delay=10
TransTimes=00:00;14:05
TransInterval=1
TransFlag=TransData AttLog OpLog AttPhoto EnrollUser ChgUser EnrollFP ChgFP UserPic
TimeZone=8
Realtime=1
Encrypt=None
```
