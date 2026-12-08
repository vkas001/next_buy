# 03 - Pushing Configuration Information (Section 8)

The device proactively pushes configuration information, which can be designated by the device or
the server (see `PushOptions` in Section 5). Any change to configuration information is proactively
pushed to the server. Source pages 28-31.

## Client request

```
POST /iclock/cdata?SN=${SerialNumber}&table=options
Host: ${ServerIP}:${ServerPort}
Content-Length: ${XXX}

${key}=${Value},${key}=${Value},${key}=${Value}...,${key}=${Value}
```

| Item | Value |
| --- | --- |
| HTTP request method | `POST` |
| URI | `/iclock/cdata` |
| HTTP protocol version | `1.1` |
| `table=options` | - |
| Host header field | Required |
| Other header fields | Optional |

## Configuration keys

| Key | Description |
| --- | --- |
| `FingerFunOn` | Fingerprint function on. |
| `FaceFunOn` | Face function on. |
| `UserPicURLFunOn` | Whether to use URL mode for user photo delivery. |
| `SubcontractingUpgradeFunOn` | Subcontract upgrade protocol function switch. |
| `IRTempDetectionFunOn` | Infrared temperature detection function on. |
| `MaskDetectionFunOn` | Mask detection function on. |
| `IsSupportQRcode` | `0` = QR code not supported; `1` = supported. |
| `QRCodeEnable` | Whether to enable the QR code function (`0` off, `1` on). |
| `QRCodeDecryptFunList` | Which decryption methods the device supports, by string position (left to right, from 0): position 0 = scheme 1, position 1 = scheme 2, position 2 = scheme 3 (`0` not supported, `1` supported). Cannot be modified in software; if not transmitted, not supported by default. E.g. `QRCodeDecryptFunList=101` = schemes 1 and 3. |

Schemes: (1) today's date as key, AES256, fixed key; (2) randomly generated key, AES256, non-fixed
key; (3) randomly generated key, RSA1024, non-fixed keys.

### Hybrid identification protocol keys

| Key | Description |
| --- | --- |
| `MultiBioDataSupport` | Multi-modal biometric template support, bit string separated by colons, `0` not supported / `1` supported. E.g. `0:1:1:0:0:0:0:0:0:0` = fingerprint + near-infrared face templates. |
| `MultiBioPhotoSupport` | Multi-modal biometric photo support, bit string. E.g. `0:1:1:0:...` = fingerprint + near-infrared face photos. |
| `MultiBioVersion` | Multi-modal biometric data version, bit string; `0` not supported, non-`0` = supported version number. E.g. `0:10:0:7:0:0:0:0:0:0` = fingerprint algorithm 10.0 and near-infrared face algorithm 7.0. |
| `MultiBioCount` | Current multi-modal biometric counts. E.g. `0:100:200:0:0:0:0:0:0:0` = 100 fingerprints, 200 near-infrared faces. |
| `MaxMultiBioDataCount` | Maximum number of multi-modal bio-templates. E.g. `0:10000:2000:0:...` = max 10000 fingerprint templates, 2000 near-infrared face templates. |
| `MaxMultiBioPhotoCount` | Maximum number of multi-modal biometric photos. E.g. `0:10000:2000:0:...` = max 10000 fingerprint photos, 2000 near-infrared face photos. |

## Server response

```
HTTP/1.1 200 OK
Content-Length: ${XXX}
...

OK
```

## Example

Client request:

```
POST /iclock/cdata?SN=0316144680030&table=options HTTP/1.1
Host: 58.250.50.81:8011
Content-Length: 26
User-Agent: iClock Proxy/1.09
Connection: close
Accept: */*

FingerFunOn=1,FaceFunOn=1
```

Server response:

```
HTTP/1.1 200 OK
Server: nginx/1.6.0
Date: Tue, 30 Jun 2015 01:24:26 GMT
Content-Type: text/plain
Content-Length: 2
Connection: close
Pragma: no-cache
Cache-Control: no-store

OK
```
