# 10 - Appendices

Index of the protocol appendices. The lookup tables with the widest use have dedicated files in
`../reference/`; the remaining appendices are reproduced here.

| Appendix | Title | Where |
| --- | --- | --- |
| 1 | Error codes | `../reference/error-codes.md` |
| 2 | Language codes | `../reference/language-codes.md` |
| 3 | Operation codes | `../reference/operation-codes.md` |
| 4 | Operation objects | `../reference/operation-codes.md` |
| 5 | Alarm reasons | below |
| 6 | Protocol version rules | below |
| 7 | Verification modes | `../reference/verification-modes.md` |
| 8 | Data encryption key exchange scheme | `02-encryption.md` |
| 9 | Error code generation rules | below (and `../reference/error-codes.md`) |
| 10 | Biometric type index definition | `../reference/biometric-types.md` |

## Appendix 5 - Alarm reasons

| Alarm reason | Meaning |
| --- | --- |
| 50 | Door Close Detected |
| 51 | Door Open Detected |
| 53 | Out Door Button |
| 54 | Door Broken Accidentally |
| 55 | Machine Been Broken |
| 58 | Try Invalid Verification |
| 65535 | Alarm Cancelled |

## Appendix 6 - Protocol version rules

Released protocol versions: **2.2.14**, **2.3.0**, **2.4.0**, **2.4.1**.
Encryption protocol version: **2.4.0 and above**.

### Device end

The device pushes the protocol version it currently uses via:

```
GET /iclock/cdata?SN=${SerialNumber}&options=all&pushver=${XXX}&language=${XXX}&pushcommkey=${XXX}
```

The server returns the released protocol version it uses for this request as
`PushProtVer=${XXX}`. If `PushProtVer` is not returned, the server's default protocol version is
**2.2.14**. The device interacts with the lower version of (current push version, server version).

### Server side

The server learns the device's push protocol version from the same request. If there is no `pushver`
field, the device is assumed to use **2.2.14** by default. The server returns its own version as
`PushProtVer=${XXX}` and interacts with the lower version of (software version, device-uploaded
version).

## Appendix 9 - Error code generation and values

| Error code | Description |
| --- | --- |
| `00000000` | Succeed |
| `D01E0001` | Face detection failed |
| `D01E0002` | Face occlusion |
| `D01E0003` | Lack of clarity |
| `D01E0004` | Face angle is too big |
| `D01E0005` | Live detection failed |
| `D01E0006` | Extraction template failed |

Error codes are generated as **generator + module + type + error value**.

- **Error generator (1st char):** `D` = error code returned by the device; `S` = error code returned
  by the software.
- **Module (2nd-3rd chars), device end:** `01` PUSH communication module, `02` template processing
  module, `03` hardware interaction module, `04` PULL communication module, `05` offline
  communication module, `06` data transfer module, `07` licensing service module.
  Software-side modules: undetermined.
- **Type (4th char):** `E` = ERROR.
- **Error value (5th-8th chars):** integer data.

## Appendix 10 - Biometric type index definition

| Index | Type |
| --- | --- |
| 0 | Common |
| 1 | Fingerprint |
| 2 | Near-infrared face |
| 3 | Voiceprint |
| 4 | Iris |
| 5 | Retina |
| 6 | Palmprint |
| 7 | Finger vein |
| 8 | Palm vein |
| 9 | Visible light face |
| 10 | Visible light palm |

- Types 1-8 belong to near-infrared; types 9-10 belong to visible light.
- `MultiBioPhotoSupport`: bit string, `0` not supported / `1` supported, e.g.
  `0:1:1:0:0:0:0:0:0:0:0` = fingerprint photo and near-infrared face photo.
- `MultiBioDataSupport`: same encoding for templates.
- `MultiBioVersion`: `0` not supported, non-`0` = supported version number.
- `MaxMultiBioDataCount`: non-`0` = supported maximum template capacity.
- `MaxMultiBioPhotoCount`: non-`0` = supported maximum photo capacity.
- `MultiBioDataCount`: current number of bio-templates.
- `MultiBioPhotoCount`: current number of biometric photos.

See `../reference/biometric-types.md` for the full parameter descriptions.

## Figures referenced by the source

| Figure | Topic |
| --- | --- |
| `figure-06-p157.png`, `figure-07-p157.png` | Encryption compatibility Case 1 / Case 2 |
| `figure-04-p125.png` | GetFile reply |
| `figure-05-p130.png` | Enroll card number |
